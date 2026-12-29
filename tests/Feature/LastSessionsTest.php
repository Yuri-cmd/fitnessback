<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LastSessionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            '0001_01_01_000000_create_users_table',
            '0001_01_01_000001_create_cache_table',
            '2026_04_14_143141_create_routines_table',
            '2026_04_14_143144_create_routine_logs_table',
            '2026_04_14_154045_create_exercises_base_table',
            '2026_05_14_000001_create_workout_set_logs_table',
            '2026_05_22_173316_add_soft_deletes_to_users_table',
            '2026_05_19_000002_create_notification_settings_table',
            '2026_12_30_000001_add_reps_tracked_to_workout_set_logs',
            '2026_12_31_000001_add_training_and_weekly_features',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php"]);
        }
    }

    private function routineFor(User $user): int
    {
        return DB::table('routines')->insertGetId([
            'user_id' => $user->id, 'name' => 'Empuje', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_complete_stores_real_reps_and_last_sessions_returns_latest(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $routine = $this->routineFor($user);
        $bench = DB::table('exercises_base')->insertGetId(['name' => 'Press de banca', 'muscle_group' => 'Pecho']);

        // Sesión antigua.
        $this->postJson("/api/routines/{$routine}/complete", ['sets' => [
            ['exercise_id' => $bench, 'set_number' => 1, 'reps_done' => 8, 'weight_kg' => 55],
        ]])->assertOk();

        // Sesión reciente con reps reales.
        $this->postJson("/api/routines/{$routine}/complete", ['sets' => [
            ['exercise_id' => $bench, 'set_number' => 1, 'reps_done' => 12, 'reps_tracked' => true, 'weight_kg' => 60],
            ['exercise_id' => $bench, 'set_number' => 2, 'reps_done' => 11, 'reps_tracked' => true, 'weight_kg' => 60],
        ]])->assertOk();

        $res = $this->getJson("/api/exercises/last-sessions?ids[]={$bench}&ids[]=999")->assertOk();

        $res->assertJsonCount(1)
            ->assertJsonCount(2, "{$bench}.sets")
            ->assertJsonPath("{$bench}.sets.0.reps", 12)
            ->assertJsonPath("{$bench}.sets.0.reps_tracked", true)
            ->assertJsonPath("{$bench}.sets.1.weight_kg", 60);
        $this->assertNotNull($res->json("{$bench}.date"));
    }

    public function test_old_app_payload_is_marked_untracked_and_users_are_isolated(): void
    {
        $other = User::factory()->create();
        $bench = DB::table('exercises_base')->insertGetId(['name' => 'Press de banca']);
        Sanctum::actingAs($other);
        $this->postJson("/api/routines/{$this->routineFor($other)}/complete", ['sets' => [
            ['exercise_id' => $bench, 'set_number' => 1, 'reps_done' => 8, 'weight_kg' => 100],
        ]])->assertOk();
        $this->getJson("/api/exercises/last-sessions?ids[]={$bench}")
            ->assertJsonPath("{$bench}.sets.0.reps_tracked", false);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/exercises/last-sessions?ids[]={$bench}")->assertExactJson([]);
    }
}
