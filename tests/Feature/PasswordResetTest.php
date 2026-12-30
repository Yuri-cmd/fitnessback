<?php

namespace Tests\Feature;

use App\Mail\PasswordCodeMail;
use App\Models\User;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use Tests\UsesAppDatabase;

class PasswordResetTest extends TestCase
{
    use UsesAppDatabase;

    private const EMAIL = 'ana@example.com';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateApp();
        $this->user = User::factory()->create(['name' => 'ana torres', 'email' => self::EMAIL, 'password' => 'anterior123']);
        Mail::fake();
    }

    private function askCode(string $email = self::EMAIL)
    {
        return $this->postJson('/api/password/code', ['email' => $email]);
    }

    /** El último código que llegó por correo. */
    private function code(): string
    {
        return Mail::sent(PasswordCodeMail::class)->last()->code;
    }

    private function reset(string $code, string $password = 'nueva12345')
    {
        return $this->postJson('/api/password/reset', ['email' => self::EMAIL, 'code' => $code, 'password' => $password]);
    }

    private function login(string $password)
    {
        return $this->postJson('/api/login', ['email' => self::EMAIL, 'password' => $password]);
    }

    public function test_the_code_changes_the_password_and_signs_in(): void
    {
        $this->user->createToken('otro teléfono');
        DB::table('sessions')->insert(['id' => 'web', 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => 0]);

        $this->askCode()->assertOk();
        Mail::assertSent(PasswordCodeMail::class, function (PasswordCodeMail $mail) {
            $mail->assertHasSubject("{$mail->code} es tu código de Power Stack");
            $mail->assertSeeInHtml('Hola, Ana')->assertSeeInHtml($mail->code)->assertSeeInText($mail->code);

            return $mail->hasTo(self::EMAIL) && $mail->hasReplyTo('contacto@mdcm-solutions.com');
        });

        $token = $this->reset($this->code())->assertOk()->assertJsonPath('name', 'Ana Torres')->json('token');
        $this->assertSame(1, $this->user->tokens()->count(), 'las demás sesiones se cierran');
        $this->assertDatabaseCount('sessions', 0);
        $this->withToken($token)->getJson('/api/profile')->assertOk();

        $this->login('nueva12345')->assertOk();
        $this->login('anterior123')->assertUnprocessable();
    }

    public function test_a_code_works_only_once_and_only_the_last_one(): void
    {
        $this->askCode();
        $first = $this->code();
        $this->askCode();
        $second = $this->code();
        if ($first === $second) $this->markTestSkipped('Salió dos veces el mismo código.');

        $this->reset($first)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->reset($second)->assertOk();
        $this->reset($second, 'otra123456')->assertUnprocessable();
        $this->login('nueva12345')->assertOk();
    }

    public function test_the_code_expires(): void
    {
        $this->askCode();
        $this->travel(16)->minutes();
        $this->reset($this->code())->assertUnprocessable();

        $this->askCode();
        $this->travel(14)->minutes();
        $this->reset($this->code())->assertOk();
    }

    public function test_a_short_password_is_rejected_without_wasting_the_code(): void
    {
        $this->askCode();
        $this->reset($this->code(), 'corta')->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->reset($this->code())->assertOk();
    }

    public function test_it_does_not_reveal_whether_an_account_exists(): void
    {
        $known = $this->askCode()->assertOk()->json();
        $unknown = $this->askCode('nadie@example.com')->assertOk()->json();
        $this->assertSame($known, $unknown);
        Mail::assertSentCount(1);
    }

    public function test_guessing_the_code_is_limited_even_with_new_codes(): void
    {
        $this->askCode();
        $wrong = $this->code() === '000000' ? '000001' : '000000';
        for ($i = 0; $i < 10; $i++) {
            $this->reset($wrong)->assertUnprocessable();
        }
        $this->reset($this->code())->assertTooManyRequests();
        $this->askCode();
        $this->reset($this->code())->assertTooManyRequests();

        $this->travel(61)->minutes();
        $this->askCode();
        $this->reset($this->code())->assertOk();
    }

    public function test_only_three_codes_per_hour_reach_each_address(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->askCode()->assertOk();
        }
        $this->askCode()->assertTooManyRequests();
        $this->askCode('ANA@example.com')->assertTooManyRequests();
        $this->askCode('luis@example.com')->assertOk();
        Mail::assertSentCount(3);
    }

    public function test_it_says_so_when_mail_is_not_available(): void
    {
        config(['mail.default' => 'log']);
        $this->askCode()->assertServiceUnavailable()->assertJsonPath('message',
            'Ahora no podemos enviar correos. Escríbenos a contacto@mdcm-solutions.com y te ayudamos.');
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_a_failed_delivery_does_not_count_as_a_sent_code(): void
    {
        Mail::swap(new MailManager($this->app)); // El envío de verdad.
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        for ($i = 0; $i < 5; $i++) {
            $this->askCode()->assertServiceUnavailable();
        }
        Mail::fake();
        $this->askCode()->assertOk();
        $this->reset($this->code())->assertOk();
    }

    public function test_the_app_gets_the_limit_message_in_spanish(): void
    {
        foreach (range(1, 30) as $n) {
            $this->askCode("persona{$n}@example.com")->assertOk();
        }
        $this->askCode('persona31@example.com')->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJson(['message' => 'Demasiados intentos. Espera un momento y vuelve a intentarlo.']);
    }
}
