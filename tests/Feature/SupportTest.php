<?php

namespace Tests\Feature;

use App\Mail\SupportMessageMail;
use App\Models\SupportMessage;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use Tests\UsesAppDatabase;

class SupportTest extends TestCase
{
    use UsesAppDatabase;

    private const MESSAGE = [
        'name' => 'Ana Torres', 'email' => 'ana@example.com', 'subject' => 'account',
        'message' => "No puedo entrar.\nMi contraseña <no> funciona.",
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateApp();
        Mail::fake();
    }

    private function write(array $changes = [])
    {
        return $this->from('/support')->post('/support', [...self::MESSAGE, ...$changes]);
    }

    /** La tarea de cada minuto, como en el servidor. */
    private function nextMinute(): void
    {
        $this->artisan('schedule:run')->assertSuccessful();
    }

    public function test_the_message_reaches_support_once_and_can_be_replied(): void
    {
        $this->write()->assertRedirect('/support')->assertSessionHas('support_sent');
        $this->nextMinute();
        $this->nextMinute();

        Mail::assertSentCount(1);
        Mail::assertSent(SupportMessageMail::class, function (SupportMessageMail $mail) {
            $mail->assertHasSubject('Soporte: Problema con mi cuenta');
            $mail->assertSeeInHtml("No puedo entrar.<br />\nMi contraseña &lt;no&gt; funciona.", false);
            $mail->assertSeeInText('Mi contraseña <no> funciona.');

            return $mail->hasTo('contacto@mdcm-solutions.com') && $mail->hasReplyTo('ana@example.com', 'Ana Torres');
        });
        $this->assertNotNull(SupportMessage::sole()->emailed_at);
    }

    public function test_messages_wait_until_mail_works(): void
    {
        config(['mail.default' => 'log']);
        $this->write();
        $this->nextMinute();
        $this->assertNull(SupportMessage::sole()->emailed_at);

        // El proveedor no responde.
        Mail::swap(new MailManager($this->app)); // El envío de verdad.
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $this->write(['name' => 'Luis']);
        $this->nextMinute();
        $this->assertSame(2, SupportMessage::whereNull('emailed_at')->count());

        Mail::fake();
        $this->nextMinute();
        Mail::assertSentCount(2);
        $this->assertSame(0, SupportMessage::whereNull('emailed_at')->count());
    }

    public function test_robots_and_incomplete_messages_are_not_saved(): void
    {
        $this->write(['website' => 'https://spam.example'])->assertSessionHas('support_sent');
        $this->write(['message' => 'hola'])->assertSessionHasErrors(['message' => 'Cuéntanos un poco más: al menos 10 caracteres.']);
        $this->write(['subject' => 'inventado'])->assertSessionHasErrors('subject');
        $this->write(['email' => ''])->assertSessionHasErrors(['email' => 'Completa todos los campos.']);
        $this->assertSame(0, SupportMessage::count());
    }

    public function test_the_page_lists_the_subjects_and_the_result(): void
    {
        $this->get('/support')->assertOk()->assertSee('Solicitud de eliminación de datos')->assertSee('name="website"', false);
        $this->followingRedirects()->write()->assertSee('Recibimos tu mensaje');
    }
}
