<?php

namespace Tests\Feature;

use App\Models\Achievement;
use App\Models\ExerciseBase;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Models\UserStreak;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\UsesAppDatabase;

/** Fechas en hora de Lima. El lunes 4 de enero de 2027 empieza la primera semana. */
class WorkoutStreakTest extends TestCase
{
    use UsesAppDatabase;

    private const MON_WED_FRI = [1, 3, 5];

    private int $userId;

    private int $routineId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateApp();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(?array $trainingDays = null, ?int $offset = -300): void
    {
        $user = User::factory()->create();
        NotificationSetting::create([
            'user_id' => $user->id, 'utc_offset' => $offset, 'training_days' => $trainingDays, 'water_reminder_times' => [],
        ]);
        $this->userId = $user->id;
        $this->routineId = $user->routines()->create(['name' => 'R'])->id;
    }

    /** Cambia la hora y vuelve a cargar al usuario, como en cada petición real. */
    private function at(string $local): static
    {
        Carbon::setTestNow(Carbon::parse($local, 'America/Lima')->utc());
        Sanctum::actingAs(User::findOrFail($this->userId));

        return $this;
    }

    private function train(string ...$locals): void
    {
        foreach ($locals as $local) {
            $this->at($local)->postJson("/api/routines/{$this->routineId}/complete")->assertSuccessful();
        }
    }

    private function streakAt(string $local): int
    {
        return $this->at($local)->getJson('/api/streaks')->assertOk()->json('workout_streak');
    }

    private function recoverUntilAt(string $local): ?string
    {
        return $this->at($local)->getJson('/api/streaks')->assertOk()->assertJsonStructure(['recover_until'])->json('recover_until');
    }

    private function import(string ...$locals): void
    {
        DB::table('routine_logs')->insert(array_map(fn ($local) => [
            'user_id' => $this->userId, 'routine_id' => $this->routineId,
            'completed_at' => Carbon::parse($local, 'America/Lima')->utc(),
        ], $locals));
    }

    public function test_rest_days_keep_the_streak_and_a_missed_workout_not_recovered_ends_it(): void
    {
        $this->user(self::MON_WED_FRI);

        $this->train('2027-01-04 20:00');
        $this->assertSame(1, $this->streakAt('2027-01-05 10:00'));
        $this->train('2027-01-06 20:00', '2027-01-08 20:00');
        $this->assertSame(3, $this->streakAt('2027-01-10 23:59'));
        $this->train('2027-01-11 20:00');
        $this->assertSame(4, $this->streakAt('2027-01-12 10:00'));

        // Falta el miércoles 13 y tampoco va el jueves: la pierde al llegar el viernes, que ya toca otro.
        $this->assertSame(4, $this->streakAt('2027-01-14 23:59'));
        $this->assertSame(0, $this->streakAt('2027-01-15 00:00'));
        $this->assertNull($this->recoverUntilAt('2027-01-15 00:00'));

        $this->train('2027-01-15 20:00');
        $this->getJson('/api/streaks')->assertJsonPath('workout_streak', 1)->assertJsonPath('best_workout_streak', 4)
            ->assertJsonPath('last_workout_date', '2027-01-15')->assertJsonPath('training_days', self::MON_WED_FRI);
    }

    public function test_a_missed_workout_can_be_recovered_before_the_next_one(): void
    {
        $this->user(self::MON_WED_FRI);
        $this->train('2027-01-04 20:00');
        $this->assertNull($this->recoverUntilAt('2027-01-05 10:00'));
        $this->assertNull($this->recoverUntilAt('2027-01-06 23:59')); // El miércoles todavía puede ir.

        // Se salta el miércoles y va el jueves.
        $this->assertSame('2027-01-07', $this->recoverUntilAt('2027-01-07 00:00'));
        $this->train('2027-01-07 20:00');
        $this->assertSame(2, $this->streakAt('2027-01-07 21:00'));
        $this->assertNull($this->recoverUntilAt('2027-01-07 21:00'));

        // Se salta el viernes: tiene todo el fin de semana. Recuperarlo no reemplaza al lunes.
        $this->assertSame('2027-01-10', $this->recoverUntilAt('2027-01-09 10:00'));
        $this->train('2027-01-10 20:00');
        $this->assertSame(3, $this->streakAt('2027-01-11 10:00'));
        $this->assertSame('2027-01-12', $this->recoverUntilAt('2027-01-12 10:00'));
        $this->assertSame(0, $this->streakAt('2027-01-13 00:00'));
    }

    public function test_consecutive_training_days_only_recover_on_the_rest_that_follows(): void
    {
        $this->user([1, 2, 3, 4, 5]);

        // Se salta el martes: el miércoles ya toca otro, así que no queda día para recuperarlo.
        $this->train('2027-01-04 20:00');
        $this->assertSame(1, $this->streakAt('2027-01-05 23:59'));
        $this->assertSame(0, $this->streakAt('2027-01-06 00:00'));

        // Se salta el viernes: lo recupera el fin de semana.
        $this->train('2027-01-06 20:00', '2027-01-07 20:00');
        $this->assertSame('2027-01-10', $this->recoverUntilAt('2027-01-09 10:00'));
        $this->train('2027-01-09 20:00', '2027-01-11 20:00');
        $this->assertSame(4, $this->streakAt('2027-01-11 21:00'));
    }

    public function test_extra_workouts_add_a_day_but_do_not_replace_the_next_one(): void
    {
        $this->user(self::MON_WED_FRI);

        $this->train('2027-01-04 08:00', '2027-01-04 20:00');
        $this->assertSame(1, $this->streakAt('2027-01-04 21:00'));
        $this->train('2027-01-05 20:00');
        $this->assertSame(2, $this->streakAt('2027-01-06 23:59'));
        $this->assertSame('2027-01-07', $this->recoverUntilAt('2027-01-07 10:00'));
        $this->assertSame(0, $this->streakAt('2027-01-08 00:00'));
    }

    public function test_without_chosen_days_it_survives_two_rest_days_in_a_row(): void
    {
        $this->user();

        $this->train('2027-01-07 20:00', '2027-01-08 20:00');
        $this->assertSame(2, $this->streakAt('2027-01-11 10:00'));
        $this->train('2027-01-11 20:00');
        $this->assertSame(3, $this->streakAt('2027-01-14 23:59'));
        $this->assertNull($this->recoverUntilAt('2027-01-14 23:59')); // Sin días elegidos no se saltó ninguno.
        $this->assertSame(0, $this->streakAt('2027-01-15 00:00'));
    }

    public function test_changing_the_training_days_does_not_judge_past_days(): void
    {
        $this->user([6]);
        $this->train('2027-01-09 10:00');

        // El miércoles pasa a entrenar de lunes a viernes: lunes y martes no cuentan como faltas.
        $this->at('2027-01-13 10:00')->putJson('/api/notification-settings', ['training_days' => [1, 2, 3, 4, 5]])->assertOk();
        $this->assertSame(1, $this->streakAt('2027-01-13 23:59'));
        $this->train('2027-01-13 23:59');
        $this->assertSame(2, $this->streakAt('2027-01-14 23:59'));
        $this->assertSame(0, $this->streakAt('2027-01-15 00:00'));
    }

    public function test_choosing_days_moves_the_next_workout_to_the_first_one_chosen(): void
    {
        $this->user();
        $this->train('2027-01-08 20:00');

        // Sin elegir, el lunes sería su último día. Con martes y jueves, el lunes es de descanso.
        $this->at('2027-01-10 10:00')->putJson('/api/notification-settings', ['training_days' => [2, 4]])->assertOk();
        $this->assertNull($this->recoverUntilAt('2027-01-12 23:59'));

        // Se salta el martes. Guardar otra vez los mismos días no alarga el plazo.
        $this->at('2027-01-13 10:00')->putJson('/api/notification-settings', ['training_days' => [2, 4]])->assertOk();
        $this->assertSame('2027-01-13', $this->recoverUntilAt('2027-01-13 10:00'));
        $this->assertSame(1, $this->streakAt('2027-01-13 23:59'));
        $this->assertSame(0, $this->streakAt('2027-01-14 00:00'));
    }

    public function test_history_from_the_old_server_counts_in_local_days(): void
    {
        $this->user(offset: null);
        UserStreak::create(['user_id' => $this->userId, 'workout_streak' => 1, 'last_workout_date' => '2027-01-08']);
        $this->import('2027-01-04 20:00', '2027-01-05 20:00', '2027-01-07 20:00', '2027-01-08 20:00');

        // Sin hora local, las 20:00 de Lima ya son el día siguiente: se muestra, pero no se guarda.
        $this->at('2027-01-10 10:00')->getJson('/api/streaks')
            ->assertJsonPath('workout_streak', 4)->assertJsonPath('last_workout_date', '2027-01-09');
        $this->assertNull(UserStreak::firstOrFail()->workout_due_date);

        $this->putJson('/api/notification-settings', ['utc_offset' => -300])->assertOk();
        $this->at('2027-01-10 10:00')->getJson('/api/streaks')
            ->assertJsonPath('workout_streak', 4)->assertJsonPath('last_workout_date', '2027-01-08');
        $this->assertSame('2027-01-11', UserStreak::firstOrFail()->workout_due_date->toDateString());

        $this->train('2027-01-11 20:00');
        $this->assertSame(5, $this->streakAt('2027-01-11 21:00'));
    }

    public function test_the_streak_achievement_is_awarded_even_if_the_streak_ended(): void
    {
        $this->user(self::MON_WED_FRI);
        foreach ([['Siete', 'streak', 7], ['Ocho', 'streak', 8], ['Otro', 'desconocido', 1]] as [$name, $type, $threshold]) {
            Achievement::create(compact('name', 'type', 'threshold') + ['description' => '', 'icon' => '']);
        }

        $this->train('2027-01-04 20:00', '2027-01-06 20:00', '2027-01-08 20:00', '2027-01-11 20:00', '2027-01-13 20:00', '2027-01-15 20:00');
        $this->assertSame([], $this->getJson('/api/achievements')->assertOk()->json());
        $this->train('2027-01-18 20:00');

        $this->assertSame(0, $this->streakAt('2027-02-01 10:00'));
        foreach (range(1, 2) as $_) {
            $this->assertSame(['Siete'], array_column($this->getJson('/api/achievements')->json(), 'name'));
        }
    }

    public function test_the_volume_achievement_needs_10000_kg_in_a_single_workout(): void
    {
        $this->user();
        Achievement::create(['name' => 'Maestro del Volumen', 'type' => 'session_volume', 'threshold' => 10000, 'description' => '', 'icon' => '']);
        $exercise = ExerciseBase::create(['name' => 'Prensa', 'muscle_group' => 'Piernas'])->id;
        $train = fn (string $local, int $sets) => $this->at($local)->postJson("/api/routines/{$this->routineId}/complete", [
            'sets' => array_map(fn (int $n) => [
                'exercise_id' => $exercise, 'set_number' => $n, 'reps_done' => 10, 'reps_tracked' => true, 'weight_kg' => 100,
            ], range(1, $sets)),
        ])->assertSuccessful();
        $earned = fn () => array_column($this->getJson('/api/achievements')->assertOk()->json(), 'name');

        // Dos entrenamientos de 9 000 kg pasan de 10 000 juntos, pero ninguno solo.
        $train('2027-01-04 08:00', 9);
        $train('2027-01-04 20:00', 9);
        $this->assertSame([], $earned());

        // Se otorga aunque después haya entrenado con menos.
        $train('2027-01-06 20:00', 10);
        $train('2027-01-08 20:00', 1);
        $this->assertSame(['Maestro del Volumen'], $earned());
    }

    public function test_a_failing_streak_does_not_block_saving_the_workout(): void
    {
        $this->user();
        Schema::drop('user_streaks');

        $this->at('2027-01-04 20:00')->postJson("/api/routines/{$this->routineId}/complete")->assertSuccessful();
        $this->assertSame(1, DB::table('routine_logs')->count());
    }

    public function test_the_web_dashboard_shows_the_same_streak(): void
    {
        config(['view.compiled' => sys_get_temp_dir().'/fitnessback-test-views']);
        $this->user(self::MON_WED_FRI);
        $this->train('2027-01-04 20:00', '2027-01-06 20:00');

        $this->at('2027-01-07 10:00');
        $this->actingAs(User::findOrFail($this->userId), 'web')->get('/dashboard')->assertOk()->assertViewHas('streak', 2);
    }
}
