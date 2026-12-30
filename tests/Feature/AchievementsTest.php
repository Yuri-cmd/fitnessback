<?php

namespace Tests\Feature;

use App\Models\NotificationSetting;
use App\Models\User;
use Database\Seeders\AchievementSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\UsesAppDatabase;

/** Fechas en hora de Lima. */
class AchievementsTest extends TestCase
{
    use UsesAppDatabase;

    private int $userId;

    private int $routineId;

    private int $exerciseId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateApp();
        $this->seed(AchievementSeeder::class);

        $user = User::factory()->create();
        NotificationSetting::create(['user_id' => $user->id, 'utc_offset' => -300, 'water_reminder_times' => []]);
        $this->userId = $user->id;
        $this->routineId = $user->routines()->create(['name' => 'R'])->id;
        $this->exerciseId = DB::table('exercises_base')->insertGetId(['name' => 'Prensa', 'muscle_group' => 'Piernas']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Cambia la hora y vuelve a cargar al usuario, como en cada petición real. */
    private function at(string $local): static
    {
        Carbon::setTestNow(Carbon::parse($local, 'America/Lima')->utc());
        Sanctum::actingAs(User::findOrFail($this->userId));

        return $this;
    }

    /** Entrena con esas series, todas de 10 repeticiones. */
    private function train(string $local, int $sets = 0, float $kg = 100): void
    {
        $this->at($local)->postJson("/api/routines/{$this->routineId}/complete", [
            'sets' => array_map(fn (int $n) => [
                'exercise_id' => $this->exerciseId, 'set_number' => $n, 'reps_done' => 10, 'reps_tracked' => true, 'weight_kg' => $kg,
            ], $sets ? range(1, $sets) : []),
        ])->assertSuccessful();
    }

    /** Cuatro vasos: un litro. */
    private function drinkLiter(string $local): void
    {
        $this->at($local)->postJson('/api/water-logs', ['glasses' => 4])->assertCreated();
    }

    private function list(string $local): array
    {
        return $this->at($local)->getJson('/api/achievements')->assertOk()->json();
    }

    /** @return string[] */
    private function earned(string $local): array
    {
        return collect($this->list($local))->whereNotNull('earned_at')->pluck('name')->all();
    }

    public function test_the_missing_ones_come_with_their_progress_closest_first(): void
    {
        $this->train('2027-01-04 20:00', 9, 80);
        $this->drinkLiter('2027-01-04 21:00');

        $list = $this->list('2027-01-04 22:00');
        $this->assertEquals([
            ['Principiante de Hierro', null, 1],
            ['Maestro del Volumen', 7200, 10000],
            ['Súper Hidratado', 1000, 2000],
            ['Consistencia Pura', 1, 7],
            ['Guerrero de Bronce', 1, 10],
            ['Guerrero de Plata', 1, 50],
            ['Guerrero de Oro', 1, 100],
        ], array_map(fn (array $a) => [$a['name'], $a['progress'], $a['threshold']], $list));

        // La fecha lleva su zona horaria, para que el teléfono muestre el día correcto.
        $this->assertSame('2027-01-05T03:00:00Z', $list[0]['earned_at']);
        $this->assertSame('session_volume', $list[1]['type']);
        $this->assertNull($list[1]['earned_at']);
    }

    public function test_streak_and_water_progress_start_over_but_the_heaviest_workout_stays(): void
    {
        $this->train('2027-01-04 20:00', 5);
        $this->train('2027-01-05 20:00', 2);
        $this->drinkLiter('2027-01-05 21:00');
        $progress = fn (string $local) => collect($this->list($local))->pluck('progress', 'type')
            ->only('streak', 'water_daily', 'session_volume')->sortKeys()->all();

        $this->assertEquals(['session_volume' => 5000, 'streak' => 2, 'water_daily' => 1000], $progress('2027-01-05 22:00'));
        $this->assertEquals(['session_volume' => 5000, 'streak' => 0, 'water_daily' => 0], $progress('2027-01-20 10:00'));
    }

    public function test_two_liters_count_even_if_the_list_is_opened_another_day(): void
    {
        // Un litro el lunes por la noche y otro el martes: en la hora del servidor es el mismo día.
        $this->drinkLiter('2027-01-04 20:00');
        $this->drinkLiter('2027-01-05 08:00');
        $this->assertSame([], $this->earned('2027-01-07 10:00'));

        // Dos litros el jueves, el segundo cuando en el servidor ya es viernes.
        $this->drinkLiter('2027-01-07 11:00');
        $this->drinkLiter('2027-01-07 23:30');
        $this->assertSame(['Súper Hidratado'], $this->earned('2027-01-09 10:00'));

        // El más reciente va primero.
        $this->train('2027-01-10 10:00');
        $this->assertSame(['Principiante de Hierro', 'Súper Hidratado'], $this->earned('2027-01-10 11:00'));
    }

    public function test_the_volume_achievement_needs_10000_kg_in_a_single_workout(): void
    {
        // Dos entrenamientos de 9 000 kg pasan de 10 000 juntos, pero ninguno solo.
        $this->train('2027-01-04 08:00', 9);
        $this->train('2027-01-04 20:00', 9);
        $this->assertNotContains('Maestro del Volumen', $this->earned('2027-01-04 21:00'));

        // Se otorga aunque después haya entrenado con menos.
        $this->train('2027-01-06 20:00', 10);
        $this->train('2027-01-08 20:00', 1);
        $this->assertContains('Maestro del Volumen', $this->earned('2027-01-08 21:00'));
    }
}
