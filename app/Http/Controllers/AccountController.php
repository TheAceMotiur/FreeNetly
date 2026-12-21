<?php

namespace App\Http\Controllers;

use App\Models\HostingPackage;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountLifecycle;
use App\Services\AccountMail;
use App\Services\AccountManager;
use App\Services\Audit;
use App\Services\AutoSsl;
use App\Services\DiskQuota;
use App\Services\DomainGuard;
use App\Services\PackageFit;
use App\Services\PanelPorts;
use App\Services\ResellerLimits;
use App\Support\Passwords;
use App\Support\Usernames;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Hosting accounts, shown in the admin panel (WHM side).
 */
class AccountController extends Controller
{
    public function index(Request $request, DiskQuota $quota): View
    {
        $quotaStatus = ['fstype' => 'unknown', 'tools' => false, 'mounted' => false, 'active' => false];

        try {
            $quotaStatus = $quota->status();
        } catch (Throwable) {
            // The helper is not available on every machine.
        }

        $resellerFilter = (string) $request->query('reseller', '');
        $search = trim((string) $request->query('q', ''));

        $accounts = User::with(['package', 'reseller', 'websites'])
            ->whereNotNull('domain')
            ->withCount(['websites', 'databases', 'ftpAccounts', 'parkedDomains', 'subAccounts']);

        if ($resellerFilter === 'none') {
            $accounts->whereNull('reseller_id');
        } elseif (ctype_digit($resellerFilter)) {
            $accounts->where('reseller_id', (int) $resellerFilter);
        }

        if ($search !== '') {
            $needle = '%'.$search.'%';

            $accounts->where(fn ($query) => $query
                ->where('domain', 'like', $needle)
                ->orWhere('email', 'like', $needle)
                ->orWhere('name', 'like', $needle));
        }

        return view('accounts.index', [
            'quota' => $quotaStatus,
            'accounts' => $accounts->orderBy('domain')->paginate(50)->withQueryString(),
            'packages' => HostingPackage::orderByDesc('is_default')->orderBy('name')->get(),
            'defaultPackage' => HostingPackage::default(),
            'resellers' => User::where('is_reseller', true)->orderBy('domain')->get(),
            'resellerFilter' => $resellerFilter,
            'search' => $search,
        ]);
    }

    public function store(Request $request, AccountManager $accounts, DomainGuard $guard, AccountMail $mail, AutoSsl $ssl): RedirectResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
            'username' => Usernames::normalize((string) $request->input('username')),
        ]);

        $data = Validator::make($request->all(), [
            'domain' => ['required', 'string', 'max:253', 'regex:'.Website::DOMAIN_REGEX],
            'username' => Usernames::rules(),
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => Passwords::rules(),
            'package_id' => ['required', 'integer', 'exists:hosting_packages,id'],
            'https' => ['nullable', 'boolean'],
        ])->validate();

        $domain = strtolower(trim($data['domain']));
        $email = $data['email'];

        if ($problem = $guard->conflict($domain)) {
            return back()->withInput()->with('error', $problem);
        }

        $package = HostingPackage::findOrFail($data['package_id']);

        try {
            $user = $accounts->create($package, $domain, $data['name'], $email, $data['password'], null, $data['username']);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The account could not be created. Check the panel log for details.');
        }

        $mail->sendLogin($user, $data['password']);

        $sslNote = '';

        if ($request->boolean('https') && ($site = $user->websites()->where('domain', $domain)->first()) !== null) {
            $result = $ssl->website($site);
            $sslNote = $result['ok']
                ? ' HTTPS is on with a Let\'s Encrypt certificate.'
                : ' HTTPS is not on yet. '.$result['message'].' You can press Enable HTTPS on the site later.';
        }

        return redirect()->route('accounts.index')
            ->with('status', "The account {$domain} is ready.".$sslNote)
            ->with('account_login', [
                'domain' => $user->domain,
                'username' => $user->username,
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

    public function password(Request $request, User $account, AccountMail $mail): RedirectResponse
    {
        $this->authorizeAccount($request, $account);

        $data = $request->validate([
            'password' => Passwords::rules(),
        ]);

        $account->update([
            'password' => $data['password'],
            'must_change_password' => true,
            'remember_token' => Str::random(60),
        ]);

        $mail->sendPasswordReset($account, $data['password']);

        Audit::log('account.password', 'Set a new password for '.$account->email);

        return back()->with('status', 'The password of '.$account->email.' is changed.');
    }

    /**
     * Make a new password and send it to the owner by e-mail.
     */
    public function emailPassword(Request $request, User $account, AccountMail $mail): RedirectResponse
    {
        $this->authorizeAccount($request, $account);

        $password = Str::password(16, symbols: false);

        $account->update([
            'password' => $password,
            'must_change_password' => true,
            'remember_token' => Str::random(60),
        ]);

        $sent = $mail->sendPasswordReset($account, $password);

        Audit::log('account.password', 'Set a new password for '.$account->email.' and sent it by e-mail');

        return back()->with('status', $sent
            ? 'A new password is sent to '.$account->email.'.'
            : 'A new password is set for '.$account->email.'. Mail is not set up, so the password is: '.$password);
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

    public function package(Request $request, User $account, ResellerLimits $limits, PackageFit $fit): RedirectResponse
    {
        $this->authorizeAccount($request, $account);

        $data = $request->validate([
            'package_id' => ['required', 'integer', 'exists:hosting_packages,id'],
        ]);

        $package = HostingPackage::findOrFail($data['package_id']);

        if ($problem = $limits->packageChangeError($account, $package)) {
            return back()->with('error', $problem);
        }

        if ($problem = $fit->problem($account, $package)) {
            return back()->with('error', $problem);
        }

        $account->update(['package_id' => $package->id]);

        Audit::log('account.package', 'Changed the package of '.$account->domain.' to '.$package->name);

        return back()->with('status', 'The package of '.$account->domain.' is changed.');
    }

    public function terminate(Request $request, User $account, AccountLifecycle $lifecycle): RedirectResponse
    {
        $this->authorizeAccount($request, $account);

        $withAccounts = $request->boolean('with_accounts');
        $deleteFiles = $request->boolean('delete_files');

        if ($account->subAccounts()->exists() && ! $withAccounts) {
            return back()->with('error', 'The account '.$account->domain.' owns accounts. Remove them first, or use "Remove account and its accounts".');
        }

        $domain = $account->domain;
        $problems = [];
        $removed = 0;

        if ($withAccounts) {
            foreach ($account->subAccounts()->get() as $sub) {
                $problems = array_merge($problems, $lifecycle->terminate($sub, $deleteFiles));
                $removed++;
            }
        }

        $problems = array_merge($problems, $lifecycle->terminate($account, $deleteFiles));

        $text = 'The account '.$domain.' is removed. '
            .($deleteFiles ? 'Its site files are deleted.' : 'Its site files are archived.');

        if ($removed > 0) {
            $text = 'The account '.$domain.' and '.$removed.' accounts it owned are removed. '
                .($deleteFiles ? 'Their site files are deleted.' : 'Their site files are archived.');
        }

        return redirect()->route('accounts.index')
            ->with('status', $text)
            ->with('problems', $problems);
    }

    /**
     * Suspend, resume or remove several accounts in one action.
     */
    public function bulk(Request $request, AccountLifecycle $lifecycle): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:suspend,resume,terminate'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $accounts = User::whereIn('id', $data['ids'])
            ->whereNotNull('domain')
            ->where('role', '!=', 'admin')
            ->get();

        $deleteFiles = $request->boolean('delete_files');
        $done = 0;
        $problems = [];

        foreach ($accounts as $account) {
            if ($request->user()->is($account)) {
                continue;
            }

            try {
                if ($data['action'] === 'suspend') {
                    $lifecycle->suspend($account);
                } elseif ($data['action'] === 'resume') {
                    $lifecycle->resume($account);
                } else {
                    if ($account->subAccounts()->exists()) {
                        $problems[] = $account->domain.' owns other accounts. Remove them first.';

                        continue;
                    }

                    $problems = array_merge($problems, $lifecycle->terminate($account, $deleteFiles));
                }

                $done++;
            } catch (Throwable $exception) {
                report($exception);
                $problems[] = $account->domain.': '.$exception->getMessage();
            }
        }

        Audit::log('account.bulk', 'Bulk action '.$data['action'].' on '.$done.' account(s)');

        $label = ['suspend' => 'suspended', 'resume' => 'resumed', 'terminate' => 'removed'][$data['action']];
        $text = $done.' account(s) are '.$label.'.';

        if ($data['action'] === 'terminate') {
            $text .= $deleteFiles ? ' Their site files are deleted.' : ' Their site files are archived.';
        }

        return redirect()->route('accounts.index')
            ->with('status', $text)
            ->with('problems', $problems);
    }

    private function authorizeAccount(Request $request, User $account): void
    {
        abort_unless($account->domain !== null && ! $account->isAdmin(), 404);
        abort_if($request->user()->is($account), 403);
    }
}
