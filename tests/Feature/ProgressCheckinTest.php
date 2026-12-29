<?php

namespace Tests\Feature;

use App\Models\ProgressCheckin;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProgressCheckinTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            '0001_01_01_000000_create_users_table',
            '0001_01_01_000001_create_cache_table',
            '2026_04_14_143139_create_user_profiles_table',
            '2026_04_14_143140_create_weight_logs_table',
            '2026_04_14_143141_create_routines_table',
            '2026_04_14_143144_create_routine_logs_table',
            '2026_05_14_000002_add_logged_at_to_weight_logs_table',
            '2026_05_14_212618_add_extra_fields_to_user_profiles_table',
            '2026_05_22_173316_add_soft_deletes_to_users_table',
            '2026_12_29_000001_create_diet_tables',
            '2026_12_30_000003_create_progress_checkins_table',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php"]);
        }
        config(['services.gemini.key' => 'test-key', 'services.gemini.models' => 'm1']);
        Storage::fake('local');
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

    private function age(User $user, int $days): void
    {
        $user->progressCheckins()->first()->forceFill(['created_at' => now()->subDays($days)])->save();
    }

    public function test_first_checkin_is_a_baseline_without_score(): void
    {
        $user = $this->user();
        $this->fakeGemini($this->analysis());

        $this->send()->assertCreated()
            ->assertJsonPath('analysis.score', null)
            ->assertJsonMissingPath('front_path');

        $this->assertSame(79.5, (float) $user->profile()->first()->current_weight);
        $this->assertSame(1, $user->weightLogs()->count());
        $this->assertCount(3, Storage::disk('local')->allFiles("progress/{$user->id}"));
        $this->getJson('/api/progress/checkins')->assertJsonPath('can_check_in', false);
        $this->send()->assertStatus(409);
    }

    public function test_second_checkin_compares_six_photos_and_scores(): void
    {
        $user = $this->user();
        $this->fakeGemini($this->analysis());
        $this->send(80);
        $this->age($user, 7);

        $this->send(79.4)->assertCreated()
            ->assertJsonPath('analysis.score', 7)
            ->assertJsonPath('analysis.weight_change', -0.6)
            ->assertJsonPath('analysis.days_since_previous', 7);

        $last = Http::recorded()->last()[0];
        $this->assertCount(6, collect($last['contents'][0]['parts'])->filter(fn ($p) => isset($p['inlineData'])));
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

    public function test_checkin_survives_ai_outage_and_can_be_retried(): void
    {
        $this->user();
        $ok = ['candidates' => [['content' => ['parts' => [['text' => json_encode($this->analysis())]]]]]];
        Http::fake(['*' => Http::sequence()->push([], 503)->push($ok)]);

        $id = $this->send()->assertCreated()->assertJsonPath('analysis', null)->json('id');
        $this->postJson("/api/progress/checkins/{$id}/analyze")->assertOk()->assertJsonPath('analysis.summary', 'Buen avance.');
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
