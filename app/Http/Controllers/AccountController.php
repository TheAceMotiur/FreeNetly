<?php

namespace App\Http\Controllers;

use App\Models\HostingPackage;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountLifecycle;
use App\Services\AccountManager;
use App\Services\ApacheSites;
use App\Services\Audit;
use App\Services\DiskQuota;
use App\Services\PanelPorts;
use App\Support\Passwords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Throwable;

/**
 * Hosting accounts, shown in the admin panel (WHM side).
 */
class AccountController extends Controller
{
    public function index(DiskQuota $quota): View
    {
        $quotaStatus = ['fstype' => 'unknown', 'tools' => false, 'mounted' => false, 'active' => false];

        try {
            $quotaStatus = $quota->status();
        } catch (Throwable) {
            // The helper is not available on every machine.
        }

        return view('accounts.index', [
            'quota' => $quotaStatus,
            'accounts' => User::with('package')
                ->whereNotNull('domain')
                ->withCount(['websites', 'databases', 'ftpAccounts', 'parkedDomains'])
                ->orderBy('domain')
                ->get(),
            'packages' => HostingPackage::orderByDesc('is_default')->orderBy('name')->get(),
            'defaultPackage' => HostingPackage::default(),
        ]);
    }

    public function store(Request $request, AccountManager $accounts, ApacheSites $sites): RedirectResponse
    {
        $data = Validator::make($request->all(), [
            'domain' => ['required', 'string', 'max:253', 'regex:'.Website::DOMAIN_REGEX],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => Passwords::rules(),
            'package_id' => ['required', 'integer', 'exists:hosting_packages,id'],
        ])->validate();

        $domain = strtolower(trim($data['domain']));
        $email = strtolower(trim($data['email']));

        if (Website::where('domain', $domain)->exists() || $sites->exists($domain)) {
            return back()->withInput()->with('error', "The domain {$domain} already exists.");
        }

        $package = HostingPackage::findOrFail($data['package_id']);

        try {
            $user = $accounts->create($package, $domain, $data['name'], $email, $data['password']);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The account could not be created: '.$exception->getMessage());
        }

        return redirect()->route('accounts.index')
            ->with('status', "The account {$domain} is ready.")
            ->with('account_login', [
                'domain' => $user->domain,
                'email' => $user->email,
                'password' => $data['password'],
            ]);
    }

    public function suspend(Request $request, User $account, AccountLifecycle $lifecycle): RedirectResponse
    {
        $this->authorizeAccount($request, $account);
        $lifecycle->suspend($account);

        return back()->with('status', 'The account '.$account->domain.' is suspended.');
    }

    public function resume(Request $request, User $account, AccountLifecycle $lifecycle): RedirectResponse
    {
        $this->authorizeAccount($request, $account);
        $lifecycle->resume($account);

        return back()->with('status', 'The account '.$account->domain.' is active again.');
    }

    public function password(Request $request, User $account): RedirectResponse
    {
        $this->authorizeAccount($request, $account);

        $data = $request->validate([
            'password' => Passwords::rules(),
        ]);

        $account->update(['password' => $data['password'], 'must_change_password' => true]);

        return back()->with('status', 'The password of '.$account->email.' is changed.');
    }

    public function resetLink(Request $request, User $account): RedirectResponse
    {
        $this->authorizeAccount($request, $account);

        $token = Password::createToken($account);
        $path = route('password.reset', ['token' => $token, 'email' => $account->email], false);
        $url = PanelPorts::userUrl($request, $path);

        Audit::log('account.reset_link', 'Created a reset link for '.$account->email);

        return back()->with('status', 'Reset link for '.$account->email.': '.$url);
    }

    public function package(Request $request, User $account): RedirectResponse
    {
        $this->authorizeAccount($request, $account);

        $data = $request->validate([
            'package_id' => ['required', 'integer', 'exists:hosting_packages,id'],
        ]);

        $account->update(['package_id' => $data['package_id']]);

        return back()->with('status', 'The package of '.$account->domain.' is changed.');
    }

    public function terminate(Request $request, User $account, AccountLifecycle $lifecycle): RedirectResponse
    {
        $this->authorizeAccount($request, $account);
        $domain = $account->domain;
        $problems = $lifecycle->terminate($account);

        return redirect()->route('accounts.index')
            ->with('status', 'The account '.$domain.' is removed. Its files stay on disk.')
            ->with('problems', $problems);
    }

    private function authorizeAccount(Request $request, User $account): void
    {
        abort_unless($account->domain !== null && ! $account->isAdmin(), 404);
        abort_if($request->user()->is($account), 403);
    }
}
