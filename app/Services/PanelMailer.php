<?php

namespace App\Services;

use App\Jobs\SendPanelMail;
use App\Models\HostTask;
use App\Models\SslCertificate;
use App\Models\User;
use App\Models\Website;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * The panel's own mail: welcome note, password link and quota warning.
 *
 * Delivery uses the normal Laravel mailer. A failure is logged and does not
 * block the action that caused it, so a broken SMTP server cannot stop an
 * account from being made.
 */
class PanelMailer
{
    public function send(User $user, string $subject, string $body): bool
    {
        return $this->sendTo($user->email, $subject, $body, $user);
    }

    /**
     * Put one note on the queue, so a slow mail server does not hold the work
     * that made the note. The worker tries it three times.
     */
    public function queue(User $user, string $subject, string $body): void
    {
        SendPanelMail::dispatch($user->email, $subject, $body, $user->id);
    }

    /**
     * Send one note. A failed send is kept with its text, so the retry command
     * can try it again. A broken mail server never blocks the action that
     * made the note.
     */
    public function sendTo(string $to, string $subject, string $body, ?User $user = null, bool $recordFailure = true): bool
    {
        if (! (bool) config('panel.notifications.mail', true)) {
            return false;
        }

        try {
            Mail::raw($body, function (Message $message) use ($to, $subject, $user): void {
                $message->to($to)->subject($subject);

                $from = (string) config('mail.from.address', '');

                if ($from !== '') {
                    $message->from($from, $user instanceof User
                        ? $this->fromName($user)
                        : (string) config('mail.from.name', config('app.name')));
                }
            });

            return true;
        } catch (Throwable $exception) {
            report($exception);

            if ($recordFailure) {
                app(PanelEvents::class)->record('mail', 'failed', Str::limit($exception->getMessage(), 500, ''), [
                    'to' => $to,
                    'subject' => $subject,
                    'body' => $body,
                    'tries' => 0,
                ]);
            }

            return false;
        }
    }

    public function welcome(User $user): bool
    {
        $link = URL::temporarySignedRoute('password.setup', now()->addDays(3), ['user' => $user->id]);

        return $this->send($user, 'Your hosting account is ready', implode("\n", [
            'Hello '.$user->name.',',
            '',
            'An account was made for you.',
            'Sign-in name: '.($user->username ?: $user->email),
            'Panel: '.url('/login'),
            '',
            'Choose your password here: '.$link,
            'The link works for three days.',
            '',
            'If you did not expect this message, ignore it.',
        ]));
    }

    public function passwordLink(User $user, string $link): bool
    {
        return $this->send($user, 'Choose a new password', implode("\n", [
            'Hello '.$user->name.',',
            '',
            'Use this link to choose a new password: '.$link,
            'The link works for one hour and can be used one time.',
            '',
            'If you did not ask for this, ignore this message.',
        ]));
    }

    public function sslExpiry(User $user, Website $website, SslCertificate $certificate): bool
    {
        return $this->send($user, 'Certificate of '.$website->domain.' runs out', implode("\n", [
            'Hello '.$user->name.',',
            '',
            'The certificate of '.$website->domain.' ends on '.($certificate->expires_at?->format('M j, Y') ?? 'an unknown date').'.',
            'The panel asks for a new certificate every day. This note stops if that works.',
            '',
            url('/websites/'.$website->id.'/tools'),
        ]));
    }

    /**
     * A host step of this account did not finish. The account holder can open
     * the panel and read the reason; root can run it again.
     */
    public function hostTaskFailed(User $user, HostTask $task): bool
    {
        return $this->send($user, 'A server step did not finish', implode("\n", [
            'Hello '.$user->name.',', '',
            'This step did not finish: '.$task->label,
            'Kind: '.$task->kind,
            'Tries: '.$task->attempts,
            '',
            'The server said: '.Str::limit((string) $task->output, 600, '...'),
            '',
            'An administrator can run the step again from the panel.',
            url('/account'),
        ]));
    }

    /**
     * A scheduled step failed and needs an administrator.
     *
     * @param  array<int, string>  $lines
     */
    public function scheduleFailed(User $admin, array $lines): bool
    {
        return $this->send($admin, 'A scheduled step failed', implode("\n", [
            'Hello '.$admin->name.',', '',
            'These scheduled steps did not finish:', '',
            ...$lines,
            '',
            url('/admin/host-tasks'),
        ]));
    }

    public function trialEnded(User $user): bool
    {
        return $this->send($user, 'Your trial ended', implode("\n", [
            'Hello '.$user->name.',',
            '',
            'The trial of your hosting account ended, so the panel was suspended.',
            'Ask your provider to keep the account.',
            '',
            url('/'),
        ]));
    }

    public function winback(User $user): bool
    {
        return $this->send($user, 'We kept your hosting account', implode("\n", [
            'Hello '.$user->name.',',
            '',
            'Your hosting account is still here, with its files and mail.',
            'Ask your provider to switch it on again.',
            '',
            url('/'),
        ]));
    }

    /**
     * A reseller shows its own name on mail for its clients.
     */
    private function fromName(User $user): string
    {
        $parent = $user->parent;

        if ($parent !== null && filled($parent->company_name)) {
            return (string) $parent->company_name;
        }

        return (string) $user->company_name ?: (string) config('mail.from.name', config('app.name'));
    }

    /**
     * @param  array<string, array{used: int, limit: int, percent: int, state: string}>  $rows
     */
    public function limitWarning(User $user, array $rows): bool
    {
        $lines = ['Hello '.$user->name.',', '', 'These limits of your account need attention:'];

        foreach ($rows as $key => $row) {
            $lines[] = '- '.Str::headline($key).': '.$row['used'].' of '.$row['limit'].' used ('.$row['percent'].'%).';
        }

        $lines[] = '';
        $lines[] = 'Remove files or ask the administrator for more space.';
        $lines[] = url('/');

        return $this->send($user, 'Your hosting account is near a limit', implode("\n", $lines));
    }
}
