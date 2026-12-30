<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\UsesAppDatabase;

class LastSessionsTest extends TestCase
{
    use UsesAppDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateApp();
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
