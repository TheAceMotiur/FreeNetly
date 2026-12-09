<?php

namespace App\Http\Controllers;

use App\Enums\FtpProtocol;
use App\Enums\ResourceStatus;
use App\Http\Requests\FtpAccountRequest;
use App\Models\ActivityLog;
use App\Models\FtpAccount;
use App\Services\AccountLimits;
use App\Services\StackManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class FtpAccountController extends Controller
{
    public function __construct(
        private readonly StackManager $stacks,
        private readonly AccountLimits $limits,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->currentUser($request);
        $accounts = FtpAccount::query()->visibleTo($user)->orderBy('username')->get();
        $protocols = $this->stacks->ftpProtocols();

        return Inertia::render('ftp/Index', [
            'accounts' => $accounts->map(fn (FtpAccount $account): array => [
                'id' => $account->id,
                'username' => $account->username,
                'homeDirectory' => $account->home_directory,
                'protocol' => $account->protocol->value,
                'protocolLabel' => $account->protocol->label(),
                'port' => $account->protocol->port(),
                'quotaMb' => $account->quota_mb,
                'status' => $account->status->value,
                'statusLabel' => $account->status->label(),
                'createdAt' => $account->created_at?->format('M j, Y'),
            ])->values(),
            'protocols' => $protocols,
            'stack' => $this->stacks->payload(),
            'totalQuotaMb' => (int) $accounts->sum('quota_mb'),
            'limit' => $this->limits->row($user, 'ftp_accounts'),
            'defaults' => [
                'protocol' => $protocols[0]['value'] ?? FtpProtocol::Ftps->value,
                'quotaMb' => 2048,
                'status' => ResourceStatus::Active->value,
            ],
        ]);
    }

    public function store(FtpAccountRequest $request): RedirectResponse
    {
        $user = $this->currentUser($request);

        $this->limits->ensure(
            $user,
            'ftp_accounts',
            'username',
            'This account reached its FTP limit. Ask the administrator for more.',
        );

        $generated = ! $request->filled('password');
        $password = $generated ? Str::password(18, symbols: true) : (string) $request->input('password');

        $account = FtpAccount::query()->create([
            ...$request->safe()->except('password'),
            'user_id' => $user->id,
            'password' => $password,
        ]);

        ActivityLog::record(
            'ftp.created',
            'FTP account '.$account->username.' was created.',
            $account,
            [],
            $user->email,
        );

        $response = to_route('ftp.index')
            ->with('success', 'FTP account '.$account->username.' was created over '.$account->protocol->label().'.');

        return $generated ? $response->with('secret', $password) : $response;
    }

    public function update(FtpAccountRequest $request, FtpAccount $ftpAccount): RedirectResponse
    {
        $user = $this->currentUser($request);
        abort_unless($ftpAccount->isVisibleTo($user), 403);

        $attributes = $request->safe()->except('password');

        if ($request->filled('password')) {
            $attributes['password'] = (string) $request->input('password');
        }

        $ftpAccount->update($attributes);

        ActivityLog::record(
            'ftp.updated',
            'FTP account '.$ftpAccount->username.' was updated.',
            $ftpAccount,
            [],
            $user->email,
        );

        return to_route('ftp.index')->with('success', 'FTP account '.$ftpAccount->username.' was updated.');
    }

    public function destroy(Request $request, FtpAccount $ftpAccount): RedirectResponse
    {
        $user = $this->currentUser($request);
        abort_unless($ftpAccount->isVisibleTo($user), 403);

        $username = $ftpAccount->username;
        $ftpAccount->delete();

        ActivityLog::record(
            'ftp.deleted',
            'FTP account '.$username.' was removed.',
            null,
            ['username' => $username],
            $user->email,
        );

        return to_route('ftp.index')->with('success', 'FTP account '.$username.' was removed.');
    }
}
