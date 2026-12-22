<?php

namespace App\Http\Controllers;

use App\Models\FtpAccount;
use App\Models\Website;
use App\Services\Audit;
use App\Services\FtpAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class FtpController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $websites = Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get();

        return view('ftp.index', [
            'accounts' => FtpAccount::with('website')
                ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->latest()
                ->get(),
            'websites' => $websites,
            'package' => $user->package,
        ]);
    }

    public function add(Request $request): View
    {
        $user = $request->user();
        $websites = Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get();
        $package = $user->package;
        $used = FtpAccount::where('user_id', $user->id)->count();

        return view('ftp.add', [
            'websites' => $websites,
            'package' => $package,
            'used' => $used,
            'limitReached' => $package !== null && $used >= $package->ftp_accounts,
        ]);
    }

    public function connections(Request $request, FtpAccounts $ftp): View
    {
        $user = $request->user();
        $accounts = FtpAccount::with('website')
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->get()
            ->keyBy('username');

        $error = null;
        $connections = [];

        try {
            $rows = $ftp->connections();
        } catch (RuntimeException $exception) {
            report($exception);
            $rows = [];
            $error = 'The FTP connections could not be read: '.$exception->getMessage();
        }

        foreach ($rows as $row) {
            $account = $accounts->get($row['username']);

            if (! $user->isAdmin() && $account === null) {
                continue;
            }

            $connections[] = $row + [
                'website' => $account?->website?->domain,
            ];
        }

        return view('ftp.connections', [
            'connections' => $connections,
            'error' => $error,
        ]);
    }

    public function store(Request $request, FtpAccounts $ftp): RedirectResponse
    {
        $user = $request->user();

        $request->merge([
            'username' => Str::lower(trim((string) $request->input('username'))),
        ]);

        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'username' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9][a-z0-9._-]*$/', 'not_regex:/^[0-9]+$/', 'unique:ftp_accounts,username'],
            'password' => ['nullable', 'string', 'min:8', 'max:64', 'regex:/^[^\r\n:]+$/'],
        ], [
            'username.max' => 'The FTP user name can have at most 32 characters.',
            'username.regex' => 'The FTP user name uses letters, numbers, dots, dashes or _ and starts with a letter or number.',
            'username.not_regex' => 'The FTP user name needs at least one letter.',
            'username.unique' => 'This FTP user name is already used. Pick another one.',
            'password.min' => 'The FTP password must have 8 to 64 characters.',
            'password.max' => 'The FTP password must have 8 to 64 characters.',
            'password.regex' => 'The FTP password cannot contain a colon (:) or line breaks.',
        ]);

        $website = Website::findOrFail($data['website_id']);
        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);

        $owner = $website->user ?? $user;
        $package = $owner->package;

        if ($package !== null && FtpAccount::where('user_id', $owner->id)->count() >= $package->ftp_accounts) {
            return back()->with('error', 'The package allows '.$package->ftp_accounts.' FTP accounts.');
        }

        try {
            $account = $ftp->create($owner, $website, $data['username'], $data['password'] ?? null);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The FTP account could not be created: '.$exception->getMessage());
        }

        Audit::log('ftp.create', 'Created FTP '.$account->username.' for '.$website->domain);

        return redirect()->route('ftp.index')
            ->with('status', 'The FTP account '.$account->username.' is ready.')
            ->with('ftp_login', [
                'username' => $account->username,
                'password' => $account->getAttribute('password'),
                'host' => $this->host($request),
            ]);
    }

    public function password(Request $request, FtpAccount $ftpAccount, FtpAccounts $ftp): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $ftpAccount->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'password' => ['nullable', 'string', 'min:8', 'max:64', 'regex:/^[^\r\n:]+$/'],
        ], [
            'password.min' => 'The FTP password must have 8 to 64 characters.',
            'password.max' => 'The FTP password must have 8 to 64 characters.',
            'password.regex' => 'The FTP password cannot contain a colon (:) or line breaks.',
        ]);

        try {
            $password = $ftp->resetPassword($ftpAccount, $data['password'] ?? null);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The FTP password could not be changed: '.$exception->getMessage());
        }

        Audit::log('ftp.password', 'Changed the password of '.$ftpAccount->username);

        return back()->with('status', 'The FTP password is changed. Copy it now: it is shown only once.')
            ->with('ftp_login', [
                'username' => $ftpAccount->username,
                'password' => $password,
                'host' => $this->host($request),
            ]);
    }

    public function destroy(Request $request, FtpAccount $ftpAccount, FtpAccounts $ftp): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $ftpAccount->user_id === $user->id, 403);

        try {
            $ftp->delete($ftpAccount);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The FTP account could not be removed: '.$exception->getMessage());
        }

        Audit::log('ftp.delete', 'Removed FTP '.$ftpAccount->username);

        return back()->with('status', 'The FTP account '.$ftpAccount->username.' is removed.');
    }

    public function disconnect(Request $request, int $pid, FtpAccounts $ftp): RedirectResponse
    {
        $user = $request->user();

        try {
            $rows = $ftp->connections();
        } catch (RuntimeException $exception) {
            report($exception);

            return redirect()->route('ftp.connections')
                ->with('error', 'The FTP connections could not be read: '.$exception->getMessage());
        }

        $login = null;

        foreach ($rows as $row) {
            if ($row['pid'] === $pid) {
                $login = $row['username'];
                break;
            }
        }

        if ($login === null) {
            return redirect()->route('ftp.connections')->with('error', 'That FTP connection is not open now.');
        }

        if (! $user->isAdmin()) {
            $account = FtpAccount::where('username', $login)->first();
            abort_unless($account !== null && $account->user_id === $user->id, 403);
        }

        try {
            $ftp->disconnect($pid);
        } catch (RuntimeException $exception) {
            report($exception);

            return redirect()->route('ftp.connections')
                ->with('error', 'The FTP connection could not be closed: '.$exception->getMessage());
        }

        Audit::log('ftp.disconnect', 'Closed FTP connection of '.$login);

        return redirect()->route('ftp.connections')
            ->with('status', 'The FTP connection of '.$login.' is closed.');
    }

    /**
     * The server address for the FTP login box. Use the IP address, not a
     * domain, so the login works before the DNS record is ready.
     */
    private function host(Request $request): string
    {
        $ip = trim((string) config('panel.dns_ip'));

        if ($ip === '') {
            $ip = (string) ($request->server('SERVER_ADDR') ?: '127.0.0.1');
        }

        return $ip;
    }
}
