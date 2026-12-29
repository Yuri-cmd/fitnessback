<?php

namespace Tests\Feature;

use App\Jobs\SendDailyRemindersJob;
use App\Jobs\SendWorkoutReminderJob;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Services\ExerciseCatalog;
use App\Services\NotificationService;
use App\Services\WeeklySummary;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrainingFeaturesTest extends TestCase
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
            '2026_04_14_154045_create_exercises_base_table',
            '2026_04_14_154257_create_routine_exercise_table',
            '2026_05_14_000001_create_workout_set_logs_table',
            '2026_05_14_182230_add_sort_order_to_routine_exercise_table',
            '2026_05_14_212618_add_extra_fields_to_user_profiles_table',
            '2026_05_16_100000_create_fcm_tokens_table',
            '2026_05_19_000001_create_user_streaks_table',
            '2026_05_19_000002_create_notification_settings_table',
            '2026_05_20_000001_add_motivation_fields_to_notification_settings_table',
            '2026_05_20_000002_create_notification_messages_table',
            '2026_05_20_000003_create_notification_types_table',
            '2026_05_22_173316_add_soft_deletes_to_users_table',
            '2026_05_23_000001_add_archived_at_to_routines_table',
            '2026_05_23_000002_add_warmup_fields_to_routine_exercise_table',
            '2026_05_29_000001_add_superset_group_to_routine_exercise',
            '2026_06_18_000001_add_rest_seconds_to_routine_exercise_table',
            '2026_12_29_000001_create_diet_tables',
            '2026_12_30_000001_add_reps_tracked_to_workout_set_logs',
            '2026_12_30_000002_add_adjustment_fields_to_diet_plans',
            '2026_12_31_000001_add_training_and_weekly_features',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php"]);
        }
        // La migración que agrega esta columna es exclusiva de MySQL.
        Schema::table('notification_messages', fn (Blueprint $t) => $t->unsignedBigInteger('notification_type_id')->nullable());
        config(['services.gemini.key' => 'test-key']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(array $settings = []): User
    {
        $user = User::factory()->create();
        NotificationSetting::create(['user_id' => $user->id, 'water_reminder_times' => ['09:00'], ...$settings]);
        DB::table('fcm_tokens')->insert(['user_id' => $user->id, 'token' => 't'.$user->id]);
        Sanctum::actingAs($user);

        return $user;
    }

    private function exercise(string $name, string $muscle = 'Pecho'): int
    {
        return DB::table('exercises_base')->insertGetId(['name' => $name, 'muscle_group' => $muscle]);
    }

    private function logSession(User $user, int $exercise, Carbon $at, float $weight, int $reps, ?int $rir = null): void
    {
        $routine = $user->routines()->firstOrCreate(['name' => 'R'])->id;
        $log = DB::table('routine_logs')->insertGetId(['user_id' => $user->id, 'routine_id' => $routine, 'completed_at' => $at]);
        DB::table('workout_set_logs')->insert([
            'user_id' => $user->id, 'routine_log_id' => $log, 'exercise_id' => $exercise, 'set_number' => 1,
            'reps_done' => $reps, 'reps_tracked' => true, 'rir' => $rir, 'weight_kg' => $weight, 'logged_at' => $at,
        ]);
    }

    /** @return string[] Tipos de notificación enviados. */
    private function sent(object $job): array
    {
        $types = [];
        $service = $this->createMock(NotificationService::class);
        $service->method('sendToUser')->willReturnCallback(function ($u, $t, $b, $data) use (&$types) {
            $types[] = $data['type'];
        });
        $job instanceof SendDailyRemindersJob
            ? $job->handle($service, app(WeeklySummary::class))
            : $job->handle($service);

        return $types;
    }

    public function test_catalog_hides_repeats_and_adds_technique_and_alternatives(): void
    {
        $user = $this->user();
        $bench = $this->exercise('Press de banca');
        $repeat = $this->exercise('Press de banca (2)');
        $machine = $this->exercise('Press en máquina');
        $calf = $this->exercise('Pantorrilla en prensa', 'Pantorrillas');

        $res = $this->getJson('/api/exercises')->assertOk()->assertJsonCount(3);
        $byId = collect($res->json())->keyBy('id');
        $this->assertArrayNotHasKey($repeat, $byId);
        $this->assertSame([$machine], $byId[$bench]['alternatives']);
        $this->assertSame('barbell', $byId[$bench]['equipment']);
        $this->assertNotEmpty($byId[$bench]['technique']['steps']);
        $this->assertSame('Piernas', $byId[$calf]['muscle_group']);

        // Si el usuario ya usa el repetido, lo sigue viendo.
        $this->logSession($user, $repeat, now(), 50, 8);
        $ids = collect($this->getJson('/api/exercises')->json())->pluck('id');
        $this->assertTrue($ids->contains($repeat));
        $this->assertFalse($ids->contains($bench));
    }

    public function test_every_program_exercise_has_technique(): void
    {
        foreach (config('programs') as $program) {
            foreach ($program['routines'] as $exercises) {
                foreach ($exercises as $e) {
                    $this->assertNotNull(ExerciseCatalog::pattern($e[0]), $e[0]);
                }
            }
        }
    }

    public function test_busy_machine_suggests_similar_movements(): void
    {
        $this->user();
        $press = $this->exercise('Prensa', 'Piernas');
        $this->exercise('Leg press 45°', 'Pierna');
        $squat = $this->exercise('Sentadilla', 'Piernas');
        $lunge = $this->exercise('Zancadas', 'Piernas');

        $byId = collect($this->getJson('/api/exercises')->json())->keyBy('id');
        $this->assertSame([$squat, $lunge], array_slice($byId[$press]['alternatives'], 0, 2));
    }

    public function test_program_creates_routines_once(): void
    {
        $user = $this->user();
        $squat = $this->exercise('Sentadilla', 'Piernas');

        $this->getJson('/api/training/programs')->assertOk()->assertJsonCount(3)->assertJsonPath('0.key', 'full_body');
        $this->postJson('/api/training/programs/full_body')->assertCreated()
            ->assertJsonCount(3, 'created')
            ->assertJsonPath('created.0.exercises.0.id', $squat)
            ->assertJsonPath('created.0.exercises.0.pivot.reps_max', 10)
            ->assertJsonPath('training_days', [1, 3, 5]);
        $this->postJson('/api/training/programs/full_body')->assertOk()->assertJsonCount(0, 'created');
        $this->assertSame(3, $user->routines()->count());
        $this->postJson('/api/training/programs/otro')->assertNotFound();
    }

    public function test_rir_is_saved_and_returned(): void
    {
        $user = $this->user();
        $bench = $this->exercise('Press de banca');
        $routine = $user->routines()->create(['name' => 'Empuje'])->id;

        $this->postJson("/api/routines/{$routine}/complete", ['sets' => [
            ['exercise_id' => $bench, 'set_number' => 1, 'reps_done' => 10, 'reps_tracked' => true, 'rir' => 2, 'weight_kg' => 60],
            ['exercise_id' => $bench, 'set_number' => 2, 'reps_done' => 9, 'reps_tracked' => true, 'weight_kg' => 60],
        ]])->assertOk();

        $this->getJson("/api/exercises/last-sessions?ids[]={$bench}")
            ->assertJsonPath("{$bench}.sets.0.rir", 2)
            ->assertJsonPath("{$bench}.sets.1.rir", null);
    }

    public function test_stall_suggests_deload_and_deload_weights_are_not_a_reference(): void
    {
        $user = $this->user();
        $bench = $this->exercise('Press de banca');
        foreach ([20, 16, 12, 8, 4] as $ago) {
            $this->logSession($user, $bench, now()->subDays($ago), 60, 8, 0);
        }

        $this->getJson('/api/training/status')->assertOk()
            ->assertJsonPath('suggest_deload', true)
            ->assertJsonPath('stalled.0.name', 'Press de banca');

        $this->postJson('/api/training/deload')->assertOk()
            ->assertJsonPath('deload_until', now()->addDays(6)->toDateString())
            ->assertJsonPath('suggest_deload', false);

        $this->logSession($user, $bench, now(), 50, 8, 3);
        $this->getJson("/api/exercises/last-sessions?ids[]={$bench}")->assertJsonPath("{$bench}.sets.0.weight_kg", 60);

        $this->deleteJson('/api/training/deload')->assertOk()
            ->assertJsonPath('deload_until', null)->assertJsonPath('suggest_deload', false);
    }

    public function test_progressing_exercise_is_not_stalled(): void
    {
        $user = $this->user();
        $bench = $this->exercise('Press de banca');
        foreach ([20, 16, 12, 8, 4] as $i => $ago) {
            $this->logSession($user, $bench, now()->subDays($ago), 60 + $i * 2.5, 8, 0);
        }

        $this->getJson('/api/training/status')->assertJsonPath('suggest_deload', false)->assertJsonCount(0, 'stalled');
    }

    private function meal(User $user, string $date, string $name = 'Avena con plátano')
    {
        return $user->mealLogs()->create([
            'meal_date' => $date, 'meal_type' => 'breakfast', 'name' => $name, 'calories' => 400, 'protein_g' => 15,
            'carbs_g' => 60, 'fat_g' => 9, 'items' => [], 'score' => 8, 'verdict' => 'good', 'feedback' => 'Bien',
        ]);
    }

    public function test_favorite_and_frequent_meals_are_logged_without_ai(): void
    {
        Http::preventStrayRequests();
        $user = $this->user();
        $meal = $this->meal($user, now()->subDays(2)->toDateString());
        $this->meal($user, now()->subDay()->toDateString());

        $this->getJson('/api/diet/quick-meals')->assertJsonCount(0, 'favorites')->assertJsonPath('frequent.0.times', 2);

        $favorite = $this->postJson('/api/diet/favorites', ['meal_id' => $meal->id])->assertCreated()->json('id');
        $this->postJson('/api/diet/favorites', ['meal_id' => $meal->id]);
        $this->getJson('/api/diet/quick-meals')->assertJsonCount(1, 'favorites')->assertJsonCount(0, 'frequent');

        // La favorita sobrevive aunque se borre la comida original.
        $meal->delete();
        $this->postJson('/api/diet/quick-meals', ['favorite_id' => $favorite, 'meal_type' => 'dinner'])->assertCreated()
            ->assertJsonPath('meal_type', 'dinner')->assertJsonPath('calories', 400);

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/diet/quick-meals', ['favorite_id' => $favorite, 'meal_type' => 'dinner'])->assertNotFound();
        $this->deleteJson("/api/diet/favorites/{$favorite}")->assertNotFound();
    }

    public function test_weekly_report_uses_last_week_and_is_generated_once(): void
    {
        // Lunes 02:00 UTC: en Perú todavía es domingo, así que la última semana completa es la anterior.
        Carbon::setTestNow('2027-01-11 02:00:00');
        $user = $this->user(['utc_offset' => -300]);
        $this->getJson('/api/reports/weekly')->assertJsonPath('week_start', '2026-12-28')->assertJsonPath('available', false);
        $this->postJson('/api/reports/weekly')->assertStatus(422);

        Carbon::setTestNow('2027-01-11 13:00:00');
        $bench = $this->exercise('Press de banca');
        $this->logSession($user, $bench, Carbon::parse('2027-01-11 01:00'), 60, 10, 2); // domingo 20:00 en Perú
        $this->logSession($user, $bench, Carbon::parse('2027-01-11 12:00'), 90, 10, 2); // ya es esta semana
        $this->meal($user, '2027-01-06');

        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode([
            'headline' => 'Buena semana', 'summary' => 'Ok', 'wins' => ['1 entrenamiento'],
            'adjustments' => array_fill(0, 5, ['area' => 'training', 'title' => 'Suma un día', 'detail' => 'x']),
        ])]]]]]])]);

        $this->getJson('/api/reports/weekly')->assertJsonPath('available', true)->assertJsonPath('report', null);
        $this->postJson('/api/reports/weekly')->assertCreated()
            ->assertJsonPath('week_start', '2027-01-04')
            ->assertJsonPath('stats.workouts', 1)
            ->assertJsonPath('stats.volume_kg', 600)
            ->assertJsonPath('stats.muscles.0.muscle', 'Pecho')
            ->assertJsonPath('stats.avg_calories', 400)
            ->assertJsonCount(3, 'analysis.adjustments');
        $this->postJson('/api/reports/weekly')->assertOk();
        Http::assertSentCount(1);
        $this->getJson('/api/reports/weekly')->assertJsonPath('report.analysis.headline', 'Buena semana')->assertJsonCount(0, 'history');
    }

    public function test_reminders_use_local_time_and_skip_what_is_done(): void
    {
        Carbon::setTestNow('2027-01-11 12:30:00'); // lunes 07:30 en Perú
        $user = $this->user(['utc_offset' => -300]);
        $this->assertSame(['weigh_in_reminder'], $this->sent(new SendDailyRemindersJob));
        DB::table('weight_logs')->insert(['user_id' => $user->id, 'weight' => 80, 'created_at' => now()->subDay()]);
        $this->assertSame([], $this->sent(new SendDailyRemindersJob));

        Carbon::setTestNow('2027-01-11 13:00:00');
        $this->assertSame(['weekly_report'], $this->sent(new SendDailyRemindersJob));

        // La comida solo se recuerda a quien usa la nutrición y no registró nada hoy.
        Carbon::setTestNow('2027-01-11 19:30:00');
        $this->assertSame([], $this->sent(new SendDailyRemindersJob));
        $this->meal($user, '2027-01-09');
        $this->assertSame(['meal_reminder'], $this->sent(new SendDailyRemindersJob));
        $this->meal($user, '2027-01-11');
        $this->assertSame([], $this->sent(new SendDailyRemindersJob));
    }

    public function test_workout_reminder_only_on_training_days(): void
    {
        Carbon::setTestNow('2027-01-12 01:00:00'); // lunes 20:00 en Perú, martes en UTC
        $user = $this->user(['utc_offset' => -300, 'workout_reminder_time' => '20:00', 'training_days' => [2]]);
        $this->assertSame([], $this->sent(new SendWorkoutReminderJob));

        $this->putJson('/api/notification-settings', ['training_days' => [1]])->assertOk()->assertJsonPath('training_days', [1]);
        $this->assertSame(['workout_reminder'], $this->sent(new SendWorkoutReminderJob));

        $this->logSession($user, $this->exercise('Prensa'), now()->subHours(3), 100, 10);
        $this->assertSame([], $this->sent(new SendWorkoutReminderJob));
    }

    public function test_settings_can_be_updated_before_they_exist(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->putJson('/api/notification-settings', ['utc_offset' => -300])->assertOk()
            ->assertJsonPath('utc_offset', -300)->assertJsonPath('meal_reminder_time', '14:30');
    }
}
