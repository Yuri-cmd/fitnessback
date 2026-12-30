<?php

namespace Tests\Feature;

use App\Models\NotificationSetting;
use App\Models\ProgressCheckin;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\UsesAppDatabase;

class ProgressCheckinTest extends TestCase
{
    use UsesAppDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateApp();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $birth = '1995-01-01'): User
    {
        $user = User::factory()->create();
        $user->profile()->create([
            'height' => 175, 'current_weight' => 80, 'birth_date' => $birth,
            'gender' => 'male', 'activity_level' => 'moderately_active',
        ]);
        Sanctum::actingAs($user);

        return $user;
    }

    private function fakeGemini(array $payload): void
    {
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($payload)]]]]]])]);
    }

    private function analysis(array $extra = []): array
    {
        return $extra + [
            'photos_ok' => true, 'photo_issue' => '', 'score' => 7, 'summary' => 'Buen avance.',
            'observations' => [['area' => 'Espalda', 'detail' => 'Más definida', 'trend' => 'better']],
            'next_steps' => ['Duerme 8 horas'],
        ];
    }

    private function send(float $weight = 79.5)
    {
        return $this->post('/api/progress/checkins', [
            'weight' => $weight,
            'front' => UploadedFile::fake()->image('f.jpg'),
            'side' => UploadedFile::fake()->image('s.jpg'),
            'back' => UploadedFile::fake()->image('b.jpg'),
        ], ['Accept' => 'application/json']);
    }

    public function test_first_checkin_is_the_baseline_and_sets_the_next_date(): void
    {
        $user = $this->user();
        $this->fakeGemini(['photos_ok' => true, 'photo_issue' => '']);

        $this->send()->assertCreated()
            ->assertJsonPath('analysis.score', null)
            ->assertJsonPath('analysis.observations', [])
            ->assertJsonMissingPath('front_path');

        $this->assertSame(79.5, (float) $user->profile()->first()->current_weight);
        $this->assertSame(1, $user->weightLogs()->count());
        $this->assertCount(3, Storage::disk('local')->allFiles("progress/{$user->id}"));
        // A la IA solo se le pregunta si las fotos sirven: no hay nada que calificar.
        $this->assertSame(['photos_ok', 'photo_issue'], Http::recorded()->last()[0]['generationConfig']['responseSchema']['required']);
    }

    public function test_next_checkin_opens_seven_local_days_later(): void
    {
        $user = $this->user();
        NotificationSetting::create(['user_id' => $user->id, 'water_reminder_times' => ['09:00'], 'utc_offset' => -300]);
        $this->fakeGemini($this->analysis());

        // Martes 22 a las 20:30 en Lima; en UTC ya es miércoles 23.
        Carbon::setTestNow('2026-12-23 01:30:00');
        $this->send(80)->assertCreated();
        $this->getJson('/api/progress/checkins')
            ->assertJsonPath('can_check_in', false)
            ->assertJsonPath('next_due_at', '2026-12-29T00:00:00-05:00');

        Carbon::setTestNow('2026-12-29 04:59:00');
        $this->send(79.4)->assertStatus(409)
            ->assertJsonPath('message', 'Tu próximo control es el martes 29 de diciembre. Si quieres repetir el último, bórralo primero.');

        Carbon::setTestNow('2026-12-29 05:01:00');
        $this->getJson('/api/progress/checkins')->assertJsonPath('can_check_in', true);
        $this->send(79.4)->assertCreated()
            ->assertJsonPath('analysis.score', 7)
            ->assertJsonPath('analysis.weight_change', -0.6)
            ->assertJsonPath('analysis.days_since_previous', 7);

        $last = Http::recorded()->last()[0];
        $this->assertCount(6, collect($last['contents'][0]['parts'])->filter(fn ($p) => isset($p['inlineData'])));
        // La cuenta vuelve a empezar desde el control más reciente.
        $this->getJson('/api/progress/checkins')->assertJsonPath('next_due_at', '2027-01-05T00:00:00-05:00');
    }

    public function test_minors_and_missing_birth_date_are_blocked(): void
    {
        Http::fake();
        $this->user(now()->subYears(16)->toDateString());
        $this->send()->assertStatus(403);
        $this->getJson('/api/progress/checkins')->assertJsonPath('blocked.code', 'minor');

        Sanctum::actingAs(User::factory()->create());
        $this->send()->assertStatus(403);
        Http::assertNothingSent();
    }

    public function test_bad_photos_are_not_kept(): void
    {
        $user = $this->user();
        $this->fakeGemini($this->analysis(['photos_ok' => false, 'photo_issue' => 'Repite la foto de lado.']));

        $this->send()->assertStatus(422)->assertJsonPath('message', 'Repite la foto de lado.');
        $this->assertSame(0, ProgressCheckin::count());
        $this->assertSame(0, $user->weightLogs()->count());
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_baseline_does_not_depend_on_the_ai(): void
    {
        $this->user();
        Http::fake(['*' => Http::response([], 503)]);

        $this->send()->assertCreated()
            ->assertJsonPath('analysis.score', null)
            ->assertJsonPath('analysis.photos_ok', true);
    }

    public function test_grade_survives_ai_outage_and_can_be_retried(): void
    {
        $this->user();
        $reply = fn (array $payload) => ['candidates' => [['content' => ['parts' => [['text' => json_encode($payload)]]]]]];
        Http::fake(['*' => Http::sequence()
            ->push($reply(['photos_ok' => true, 'photo_issue' => '']))
            ->push([], 503)
            ->push($reply($this->analysis()))]);

        $this->send(80)->assertCreated();
        Carbon::setTestNow(now()->addDays(7));
        $id = $this->send(79)->assertCreated()->assertJsonPath('analysis', null)->json('id');
        $this->postJson("/api/progress/checkins/{$id}/analyze")->assertOk()->assertJsonPath('analysis.score', 7);
    }

    public function test_photos_are_private_and_deleted_with_the_checkin(): void
    {
        $owner = $this->user();
        $this->fakeGemini($this->analysis());
        $id = $this->send()->json('id');
        $this->get("/api/progress/checkins/{$id}/photo/front")->assertOk();

        $this->user();
        $this->getJson("/api/progress/checkins/{$id}/photo/front")->assertNotFound();
        $this->deleteJson("/api/progress/checkins/{$id}")->assertNotFound();
        $this->postJson("/api/progress/checkins/{$id}/analyze")->assertNotFound();

        Sanctum::actingAs($owner);
        $this->deleteJson("/api/progress/checkins/{$id}")->assertOk();
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_reads_the_scale_without_storing_the_photo(): void
    {
        $this->user();
        $this->fakeGemini(['readable' => true, 'weight_kg' => 74.32]);
        $this->post('/api/progress/scale', ['photo' => UploadedFile::fake()->image('b.jpg')])
            ->assertOk()->assertJsonPath('weight', 74.3);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }
}
