<?php

namespace Tests\Feature;

use App\Models\FcmToken;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\Messaging\ServerError;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\UsesAppDatabase;

/** Recorre el camino real: la tarea de cada minuto, los trabajos y el envío a Firebase (simulado). */
class NotificationsTest extends TestCase
{
    use UsesAppDatabase;

    /** Lima, UTC-5. */
    private const OFFSET = -300;

    /** @var array<int, array{token: string, type: string, title: string, body: string}> */
    private array $sent = [];

    private ?\Throwable $failure = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateApp();

        $messaging = $this->createMock(Messaging::class);
        $messaging->method('send')->willReturnCallback(function ($message) {
            if ($this->failure) throw $this->failure;
            $data = json_decode(json_encode($message), true);
            $this->sent[] = [
                'token' => $data['token'], 'type' => $data['data']['type'] ?? '',
                'title' => $data['notification']['title'], 'body' => $data['notification']['body'],
            ];

            return [];
        });
        $this->app->instance(Messaging::class, $messaging);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Sin avisos activos, para que cada prueba encienda solo el suyo. */
    private function user(array $settings = [], ?string $token = 'phone'): User
    {
        $user = User::factory()->create();
        NotificationSetting::create([
            'user_id' => $user->id, 'utc_offset' => self::OFFSET, 'water_reminder_times' => [],
            'workout_reminder_enabled' => false, 'water_reminder_enabled' => false,
            'morning_motivation_enabled' => false, 'evening_motivation_enabled' => false,
            'birthday_notification_enabled' => false, 'weigh_in_reminder_enabled' => false,
            'meal_reminder_enabled' => false, 'weekly_report_enabled' => false,
            'checkin_reminder_enabled' => false, ...$settings,
        ]);
        Sanctum::actingAs($user);
        if ($token) $this->postJson('/api/fcm-token', ['token' => $token])->assertSuccessful();

        return $user;
    }

    /** @return string[] Tipos enviados al ejecutar la tarea de ese minuto (hora de Lima). */
    private function sentAt(string $local): array
    {
        $this->sent = [];
        Carbon::setTestNow(Carbon::parse($local, 'America/Lima')->utc());
        $this->artisan('schedule:run')->assertSuccessful();

        return array_column($this->sent, 'type');
    }

    public function test_reminders_are_sent_without_a_queue_worker(): void
    {
        // Como en producción: si un trabajo fuera a la cola, nadie lo ejecutaría.
        config(['queue.default' => 'database']);
        $this->user(['workout_reminder_enabled' => true, 'workout_reminder_time' => '18:00']);

        $this->assertSame([], $this->sentAt('2026-12-28 17:59'));
        $this->assertSame(['workout_reminder'], $this->sentAt('2026-12-28 18:00'));
        $this->assertSame([], $this->sentAt('2026-12-28 18:01'));
    }

    public function test_phones_from_the_old_server_are_not_notified_until_they_register_here(): void
    {
        $user = $this->user(['workout_reminder_enabled' => true, 'workout_reminder_time' => '18:00'], null);
        DB::table('fcm_tokens')->insert(['user_id' => $user->id, 'token' => 'phone', 'platform' => 'ios']);
        $this->assertSame([], $this->sentAt('2026-12-28 18:00'));

        $this->postJson('/api/fcm-token', ['token' => 'phone'])->assertSuccessful();
        $this->assertSame(['workout_reminder'], $this->sentAt('2026-12-28 18:00'));
        $this->assertSame(1, FcmToken::count());
    }

    public function test_a_phone_belongs_to_the_last_account_that_used_it(): void
    {
        $first = $this->user();
        $second = $this->user();

        $this->assertSame(0, $first->fcmTokens()->count());
        $this->assertSame(1, $second->fcmTokens()->count());
    }

    public function test_only_dead_tokens_are_removed(): void
    {
        $this->user(['workout_reminder_enabled' => true, 'workout_reminder_time' => '18:00']);

        $this->failure = new ServerError('Firebase no responde');
        $this->sentAt('2026-12-28 18:00');
        $this->assertSame(1, FcmToken::count());

        $this->failure = new NotFound('Requested entity was not found.');
        $this->sentAt('2026-12-28 18:00');
        $this->assertSame(0, FcmToken::count());
    }

    public function test_checkin_reminder_arrives_once_on_the_due_day(): void
    {
        $user = $this->user(['checkin_reminder_enabled' => true]);
        $user->progressCheckins()->create([
            'weight' => 80, 'front_path' => 'f', 'side_path' => 's', 'back_path' => 'b',
        ])->forceFill(['created_at' => Carbon::parse('2026-12-22 20:30', 'America/Lima')->utc()])->save();

        $this->assertSame([], $this->sentAt('2026-12-28 09:00'));
        $this->assertSame([], $this->sentAt('2026-12-29 08:59'));
        $this->assertSame(['progress_checkin'], $this->sentAt('2026-12-29 09:00'));
        $this->assertSame([], $this->sentAt('2026-12-30 09:00'));

        $this->putJson('/api/notification-settings', ['checkin_reminder_enabled' => false])->assertOk();
        $this->assertSame([], $this->sentAt('2026-12-29 09:00'));
    }

    public function test_birthday_greeting_uses_the_local_day(): void
    {
        $user = $this->user(['birthday_notification_enabled' => true]);
        $user->profile()->create([
            'height' => 175, 'current_weight' => 80, 'birth_date' => '1995-12-29',
            'gender' => 'male', 'activity_level' => 'moderately_active',
        ]);

        $this->assertSame([], $this->sentAt('2026-12-28 08:00'));
        $this->assertSame(['birthday_greeting'], $this->sentAt('2026-12-29 08:00'));
        $this->assertSame([], $this->sentAt('2026-12-29 09:00'));
    }

    public function test_greetings_use_the_name_with_a_capital_letter(): void
    {
        $user = $this->user([
            'morning_motivation_enabled' => true, 'morning_motivation_time' => '07:00',
            'evening_motivation_enabled' => true, 'evening_motivation_time' => '20:00',
            'birthday_notification_enabled' => true,
        ]);
        $user->update(['name' => 'yuri marroquín']);
        UserProfile::create(['user_id' => $user->id, 'birth_date' => '1990-01-06']);

        foreach (['07:00' => '¡Buenos días, Yuri! ', '08:00' => '¡Feliz cumpleaños, Yuri! ', '20:00' => ', Yuri! '] as $time => $greeting) {
            $this->sentAt("2027-01-06 {$time}");
            $this->assertCount(1, $this->sent, $time);
            $this->assertStringContainsString($greeting, $this->sent[0]['title']);
        }
    }

    public function test_rest_days_do_not_ask_to_train_or_threaten_the_streak(): void
    {
        $user = $this->user([
            'workout_reminder_enabled' => true, 'workout_reminder_time' => '18:00',
            'evening_motivation_enabled' => true, 'evening_motivation_time' => '21:00',
        ]);
        $routine = $user->routines()->create(['name' => 'R'])->id;
        Carbon::setTestNow(Carbon::parse('2026-12-28 10:00', 'America/Lima')->utc());
        $this->postJson("/api/routines/{$routine}/complete")->assertSuccessful();

        // Sin días elegidos solo se avisa que la pierde el último día que le queda.
        $this->sentAt('2026-12-29 18:00');
        $this->assertSame('Tu racha de 1 día te está esperando. ¡Un entrenamiento más y sigue creciendo! 🏆', $this->sent[0]['body']);
        $this->sentAt('2026-12-31 18:00');
        $this->assertStringStartsWith('¡No pierdas tu racha de 1 día!', $this->sent[0]['body']);

        // Con lunes, miércoles y viernes, el martes es de descanso.
        $this->putJson('/api/notification-settings', ['training_days' => [1, 3, 5]])->assertOk();
        $this->assertSame([], $this->sentAt('2026-12-29 18:00'));
        $this->assertSame(['evening_motivation'], $this->sentAt('2026-12-29 21:00'));
        $this->assertStringStartsWith('Hoy tocaba descansar', $this->sent[0]['body']);
        $this->assertSame(['workout_reminder'], $this->sentAt('2026-12-30 18:00'));
        $this->sentAt('2026-12-30 21:00');
        $this->assertStringStartsWith('El día aún no termina', $this->sent[0]['body']);
    }

    public function test_a_missed_workout_is_reminded_only_on_the_last_day_to_recover_it(): void
    {
        $user = $this->user([
            'workout_reminder_enabled' => true, 'workout_reminder_time' => '18:00', 'training_days' => [1, 4],
            'evening_motivation_enabled' => true, 'evening_motivation_time' => '21:00',
        ]);
        $routine = $user->routines()->create(['name' => 'R'])->id;
        Carbon::setTestNow(Carbon::parse('2026-12-28 10:00', 'America/Lima')->utc());
        $this->postJson("/api/routines/{$routine}/complete")->assertSuccessful();

        $this->sentAt('2026-12-31 18:00');
        $this->assertStringStartsWith('¡No pierdas tu racha de 1 día!', $this->sent[0]['body']);

        // Se salta el jueves: viernes y sábado no se le insiste, y el domingo es el último día.
        $this->assertSame([], $this->sentAt('2027-01-01 18:00'));
        $this->assertSame(['evening_motivation'], $this->sentAt('2027-01-01 21:00'));
        $this->assertStringStartsWith('Hoy tocaba descansar', $this->sent[0]['body']);
        $this->assertSame(['workout_reminder'], $this->sentAt('2027-01-03 18:00'));
        $this->assertSame('Te faltó un entrenamiento y hoy es el último día para recuperarlo. ¡Entrena y mantén tu racha de 1 día!', $this->sent[0]['body']);
        $this->sentAt('2027-01-03 21:00');
        $this->assertStringStartsWith('El día aún no termina', $this->sent[0]['body']);

        // Si ya lo recuperó, no se le pide.
        Carbon::setTestNow(Carbon::parse('2027-01-03 10:00', 'America/Lima')->utc());
        $this->postJson("/api/routines/{$routine}/complete")->assertSuccessful();
        $this->assertSame([], $this->sentAt('2027-01-03 18:00'));
    }

    public function test_water_streak_closes_at_local_midnight_and_counts_each_day_once(): void
    {
        $user = $this->user(['water_goal_glasses' => 2]);
        $routine = $user->routines()->create(['name' => 'R'])->id;

        // Lunes 28 a las 20:00 en Lima: en UTC ya es martes.
        Carbon::setTestNow(Carbon::parse('2026-12-28 20:00', 'America/Lima')->utc());
        DB::table('routine_logs')->insert(['user_id' => $user->id, 'routine_id' => $routine, 'completed_at' => now()]);
        $this->postJson('/api/water-logs', ['glasses' => 2])->assertCreated()
            ->assertJsonPath('date', '2026-12-28')->assertJsonPath('goal_reached', true);
        $this->getJson('/api/workouts/weekly-progress')->assertJsonPath('1', true)->assertJsonPath('2', false);
        $this->getJson('/api/stats/activity-heatmap')->assertExactJson([['date' => '2026-12-28', 'count' => 1]]);

        $this->sentAt('2026-12-29 00:05');
        $this->sentAt('2026-12-29 00:05');
        $this->assertSame(1, $user->streak()->first()->water_streak);

        // Un día sin cumplir reinicia la racha y conserva la mejor marca.
        $this->sentAt('2026-12-30 00:05');
        $streak = $user->streak()->first();
        $this->assertSame([0, 1], [$streak->water_streak, $streak->best_water_streak]);
    }

    public function test_only_admins_can_notify_other_people(): void
    {
        $user = $this->user();
        $message = ['title' => 'Hola', 'body' => 'Mensaje'];

        $this->postJson('/api/notifications/broadcast', $message)->assertForbidden();
        $this->postJson('/api/notifications/send-to-user', $message + ['email' => $user->email])->assertForbidden();
        $this->postJson('/api/notifications/test', $message)->assertOk();
        $this->assertCount(1, $this->sent);

        config(['app.admin_user_ids' => [(string) $user->id]]);
        $this->postJson('/api/notifications/send-to-user', $message + ['email' => $user->email])->assertOk();
    }
}
