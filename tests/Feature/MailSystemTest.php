<?php

namespace Tests\Feature;

use App\Support\PhpMailTransport;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class MailSystemTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $attributes = []): \App\Models\User
    {
        return \App\Models\User::create(array_merge([
            'name' => 'Test '.Str::random(4),
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => 'password',
            'email_verified_at' => now(),
            'role' => 'customer',
        ], $attributes));
    }

    public function test_php_mail_transport_is_registered_and_needs_no_smtp(): void
    {
        $mailer = Mail::mailer('phpmail');

        $this->assertSame('phpmail://', (string) $mailer->getSymfonyTransport());
        $this->assertSame('phpmail', config('mail.mailers.phpmail.transport'));
    }

    public function test_php_mail_transport_sends_message_with_headers_and_recipients(): void
    {
        $transport = new class extends PhpMailTransport
        {
            public array $sent = [];

            public bool $result = true;

            public bool $failWithParams = false;

            protected function deliver(string $to, string $subject, string $body, string $headers, string $params = ''): bool
            {
                $this->sent[] = compact('to', 'subject', 'body', 'headers', 'params');

                if (! $this->result || ($this->failWithParams && $params !== '')) {
                    $this->lastError = 'mail() failed in the test.';

                    return false;
                }

                return true;
            }
        };

        $email = (new Email)
            ->from('FreeNetly <shop@example.test>')
            ->to('Ann <ann@example.test>')
            ->cc('copy@example.test')
            ->bcc('hidden@example.test')
            ->replyTo('reply+5-abc@replies.example.test')
            ->subject('Your invoice is ready')
            ->text('Hello Ann, your invoice is ready.');

        $transport->send($email);

        $this->assertCount(1, $transport->sent);
        $sent = $transport->sent[0];

        // The To value goes as the first argument with the display name.
        // mail() builds the To: header, so the extra headers must not have one.
        $this->assertSame('Ann <ann@example.test>', $sent['to']);
        $this->assertFalse(str_starts_with($sent['headers'], 'To:'));
        $this->assertStringNotContainsString("\r\nTo:", $sent['headers']);

        // Subject goes as an argument, not in the headers.
        $this->assertSame('Your invoice is ready', $sent['subject']);
        $this->assertFalse(str_starts_with($sent['headers'], 'Subject:'));
        $this->assertStringNotContainsString("\r\nSubject:", $sent['headers']);

        $this->assertStringContainsString('From: FreeNetly <shop@example.test>', $sent['headers']);
        $this->assertStringContainsString('Reply-To: reply+5-abc@replies.example.test', $sent['headers']);
        $this->assertStringContainsString('Cc: copy@example.test', $sent['headers']);

        // The Bcc address comes from the envelope, not from the raw header.
        $this->assertStringContainsString('Bcc: hidden@example.test', $sent['headers']);
        $this->assertStringNotContainsString('ann@example.test', $sent['headers']);

        $this->assertStringContainsString('Hello Ann, your invoice is ready.', $sent['body']);
        $this->assertStringContainsString('shop@example.test', $sent['params']);

        // The -f flag failed: the transport tries again without it and works.
        $transport->result = true;
        $transport->failWithParams = true;
        $transport->send($email);
        $this->assertCount(3, $transport->sent);
        $this->assertSame('', $transport->sent[2]['params']);

        // A failed mail() call becomes a clear error.
        $transport->failWithParams = false;
        $transport->result = false;

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('mail() failed in the test.');

        $transport->send($email);
    }

    public function test_admin_can_select_php_mail_and_smtp_settings_stay_saved(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);

        $this->actingAs($admin);
        $this->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('PHP Mail')
            ->assertSee('Only used when the mailer is SMTP');

        $this->post(route('admin.settings.update'), [
            'mailer' => 'smtp',
            'host' => 'smtp.example.test',
            'port' => 587,
            'username' => 'mailer@example.test',
            'password' => 'smtp-secret',
            'encryption' => 'tls',
            'from_address' => 'hello@example.test',
            'from_name' => 'FreeNetly',
            'admin_email' => 'admin@example.test',
        ])->assertSessionHasNoErrors();

        // Switch to PHP Mail. The SMTP details must remain for later.
        $this->post(route('admin.settings.update'), [
            'mailer' => 'phpmail',
            'host' => 'smtp.example.test',
            'port' => 587,
            'username' => 'mailer@example.test',
            'encryption' => 'tls',
            'from_address' => 'hello@example.test',
            'from_name' => 'FreeNetly',
            'admin_email' => 'admin@example.test',
        ])->assertSessionHasNoErrors();

        $this->assertSame('phpmail', Settings::get('mail_mailer'));
        $this->assertSame('smtp.example.test', Settings::get('mail_host'));
        $this->assertSame('587', Settings::get('mail_port'));
        $this->assertSame('mailer@example.test', Settings::get('mail_username'));
        $this->assertSame('smtp-secret', Settings::get('mail_password'));
        $this->assertSame('tls', Settings::get('mail_encryption'));

        Settings::applyToConfig();
        $this->assertSame('phpmail', config('mail.default'));
        $this->assertSame('smtp.example.test', config('mail.mailers.smtp.host'));

        // The settings page shows PHP Mail as the saved choice.
        $this->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('value="phpmail" selected', false);

        // Unknown mailers are refused.
        $this->post(route('admin.settings.update'), [
            'mailer' => 'sendmail',
            'encryption' => 'tls',
        ])->assertSessionHasErrors('mailer');
    }
}
