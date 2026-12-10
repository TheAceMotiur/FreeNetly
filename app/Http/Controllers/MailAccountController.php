<?php

namespace App\Http\Controllers;

use App\Enums\ResourceStatus;
use App\Http\Requests\MailAccountRequest;
use App\Models\ActivityLog;
use App\Models\MailAccount;
use App\Models\MailDomain;
use App\Services\AccountLimits;
use App\Services\MailOps;
use App\Services\MailProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class MailAccountController extends Controller
{
    public function __construct(
        private readonly AccountLimits $limits,
        private readonly MailOps $ops,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->currentUser($request);
        $accounts = MailAccount::query()->visibleTo($user)->orderBy('email')->get();

        return Inertia::render('mail/Index', [
            'accounts' => $accounts->map(fn (MailAccount $account): array => [
                'id' => $account->id,
                'email' => $account->email,
                'domain' => $account->domain,
                'quotaMb' => $account->quota_mb,
                'forwardTo' => $account->forward_to,
                'forwarder' => (bool) $account->forwarder,
                'autoresponder' => $account->autoresponder,
                'autoresponderSubject' => $account->autoresponder_subject,
                'spamFilter' => $account->spam_filter,
                'usedMb' => $account->disk_used_mb,
                'percent' => $account->quota_mb > 0 ? (int) round($account->disk_used_mb / $account->quota_mb * 100) : 0,
                'checkedAt' => $account->usage_checked_at?->diffForHumans(),
                'status' => $account->status->value,
                'statusLabel' => $account->status->label(),
                'createdAt' => $account->created_at?->format('M j, Y'),
            ])->values(),
            'domains' => $accounts->pluck('domain')->unique()->values(),
            'totalQuotaMb' => (int) $accounts->sum('quota_mb'),
            'limit' => $this->limits->row($user, 'mailboxes'),
            'mailDomains' => MailDomain::query()
                ->where('user_id', $user->id)
                ->orderBy('domain')
                ->get()
                ->map(fn (MailDomain $domain): array => [
                    'domain' => $domain->domain,
                    'catchAll' => $domain->catch_all,
                ])->values(),
            'webmailUrl' => (string) config('panel.mail.webmail_url', ''),
            'ops' => $this->ops->payload($user),
            'defaults' => [
                'quotaMb' => 1024,
                'status' => ResourceStatus::Active->value,
            ],
        ]);
    }

    public function store(MailAccountRequest $request): RedirectResponse
    {
        $user = $this->currentUser($request);

        $this->limits->ensure(
            $user,
            'mailboxes',
            'email',
            'This account reached its mailbox limit. Ask the administrator for more.',
        );

        $generated = ! $request->filled('password') && ! $request->boolean('forwarder');
        $password = $generated ? Str::password(18, symbols: true) : (string) $request->input('password');
        $email = strtolower((string) $request->string('email'));

        $account = MailAccount::query()->create([
            ...$request->safe()->except('password'),
            'user_id' => $user->id,
            'email' => $email,
            'domain' => Str::afterLast($email, '@'),
            'password' => $password,
        ]);

        ActivityLog::record(
            'mail.created',
            'Mailbox '.$account->email.' was created.',
            $account,
            [],
            $user->email,
        );

        $response = to_route('mail.index')
            ->with('success', 'Mailbox '.$account->email.' was created.');

        return $generated ? $response->with('secret', $password) : $response;
    }

    public function update(MailAccountRequest $request, MailAccount $mailAccount): RedirectResponse
    {
        $user = $this->currentUser($request);
        abort_unless($mailAccount->isVisibleTo($user), 403);

        $attributes = $request->safe()->except('password');
        $attributes['email'] = strtolower((string) $request->string('email'));
        $attributes['domain'] = Str::afterLast($attributes['email'], '@');

        if ($request->filled('password')) {
            $attributes['password'] = (string) $request->input('password');
        }

        $mailAccount->update($attributes);

        ActivityLog::record(
            'mail.updated',
            'Mailbox '.$mailAccount->email.' was updated.',
            $mailAccount,
            [],
            $user->email,
        );

        return to_route('mail.index')->with('success', 'Mailbox '.$mailAccount->email.' was updated.');
    }

    /**
     * Write the Postfix and Dovecot maps for this account and queue the install.
     */
    public function apply(Request $request, MailProvisioner $mail): RedirectResponse
    {
        $user = $this->currentUser($request);

        if (! $user->mailAccounts()->exists()) {
            return back()->with('error', 'Create a mailbox before you apply the mail maps.');
        }

        $task = $mail->apply($user);

        ActivityLog::record(
            'mail.applied',
            'The mail maps of '.$user->email.' were written.',
            null,
            ['task' => $task->id],
            $user->email,
            $user->id,
        );

        return back()->with('success', 'Mail maps written. Host task #'.$task->id.' installs them and reloads Postfix and Dovecot on a root host.');
    }

    public function destroy(Request $request, MailAccount $mailAccount): RedirectResponse
    {
        $user = $this->currentUser($request);
        abort_unless($mailAccount->isVisibleTo($user), 403);

        $email = $mailAccount->email;
        $mailAccount->delete();

        ActivityLog::record(
            'mail.deleted',
            'Mailbox '.$email.' was deleted.',
            null,
            ['email' => $email],
            $user->email,
        );

        return to_route('mail.index')->with('success', 'Mailbox '.$email.' was deleted.');
    }
}
