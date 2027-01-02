<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DietTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Siempre en memoria: phpunit.xml no define base de pruebas y no se debe tocar la real.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        // Solo las migraciones necesarias (hay una antigua que es exclusiva de MySQL).
        foreach ([
            '0001_01_01_000000_create_users_table',
            '0001_01_01_000001_create_cache_table',
            '2026_04_14_143139_create_user_profiles_table',
            '2026_05_14_212618_add_extra_fields_to_user_profiles_table',
            '2026_05_22_173316_add_soft_deletes_to_users_table',
            '2026_12_29_000001_create_diet_tables',
            '2026_12_30_000002_add_adjustment_fields_to_diet_plans',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php"]);
        }
        config(['services.gemini.key' => 'test-key']);
        Storage::fake('local');
    }

    private function gemini(array $payload): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => json_encode($payload)]]]]]];
    }

    private function userWithProfile(): User
    {
        $user = User::factory()->create();
        $user->profile()->create([
            'height' => 175, 'current_weight' => 80, 'birth_date' => '1995-01-01',
            'gender' => 'male', 'activity_level' => 'moderately_active',
        ]);

        return $user;
    }

    public function test_plan_requires_a_complete_profile(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/diet/plan', ['goal' => 'lose', 'meals_per_day' => 4])
            ->assertStatus(422)
            ->assertJsonPath('missing_profile.0', 'height');
    }

    public function test_generates_a_plan_meal_analysis_and_day_summary(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push($this->gemini(['summary' => 'ok', 'days' => [], 'tips' => []]))
            ->push($this->gemini([
                'is_food' => true, 'name' => 'Pollo con arroz', 'items' => [], 'calories' => 650,
                'protein_g' => 45, 'carbs_g' => 70, 'fat_g' => 18, 'score' => 8,
                'verdict' => 'good', 'feedback' => 'Vas bien.',
            ])),
        ]);
        Sanctum::actingAs($this->userWithProfile());

        $this->postJson('/api/diet/plan', ['goal' => 'lose', 'meals_per_day' => 4])
            ->assertCreated()->assertJsonPath('plan.goal', 'lose');

        $id = $this->post('/api/diet/meals', [
            'photo' => UploadedFile::fake()->image('plato.jpg'),
            'meal_type' => 'lunch',
            'date' => '2026-12-29',
        ], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('has_photo', true)->json('id');

        $this->getJson('/api/diet/day?date=2026-12-29')
            ->assertOk()
            ->assertJsonPath('totals.calories', 650)
            ->assertJsonPath('week.6.calories', 650)
            ->assertJsonCount(1, 'meals');

        $this->get("/api/diet/meals/{$id}/photo")->assertOk();

        // Otro usuario no puede ver ni borrar la comida.
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/diet/meals/{$id}/photo")->assertNotFound();
        $this->deleteJson("/api/diet/meals/{$id}")->assertNotFound();
    }

    public function test_non_food_photo_is_not_saved(): void
    {
        Http::fake(['*' => Http::response($this->gemini(['is_food' => false]))]);
        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/diet/meals', [
            'photo' => UploadedFile::fake()->image('gato.jpg'),
            'meal_type' => 'snack',
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->assertDatabaseCount('meal_logs', 0);
    }

    public function test_falls_back_to_next_model_when_saturated(): void
    {
        config(['services.gemini.models' => 'modelo-a,modelo-b']);
        Http::fake([
            '*modelo-a*' => Http::response(['error' => ['message' => 'high demand']], 503),
            '*modelo-b*' => Http::response($this->gemini(['answer' => 'Vas bien', 'tips' => []])),
        ]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/diet/review', [])->assertOk()->assertJsonPath('answer', 'Vas bien');
    }

    public function test_a_model_that_hangs_leaves_time_for_the_next_one(): void
    {
        config(['services.gemini.models' => 'modelo-a,modelo-b']);
        Http::fake(function ($request, array $options) {
            $this->assertLessThanOrEqual(40, $options['timeout']);
            if (str_contains($request->url(), 'modelo-a')) {
                throw new ConnectionException('Operation timed out');
            }

            return Http::response($this->gemini(['answer' => 'Vas bien', 'tips' => []]));
        });
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/diet/review', [])->assertOk()->assertJsonPath('answer', 'Vas bien');
    }

    public function test_gemini_failure_returns_503(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'bad']], 400)]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/diet/review', [])->assertStatus(503);
    }
}
