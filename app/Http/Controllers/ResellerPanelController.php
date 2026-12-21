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
 * The reseller page in the user panel. A reseller makes and manages accounts
 * within the limits the admin set.
 */
class ResellerPanelController extends Controller
{
    public function index(Request $request, ResellerLimits $limits): View
    {
        $reseller = $request->user();

        return view('reseller.index', [
            'reseller' => $reseller,
            'subAccounts' => $reseller->subAccounts()
                ->with('package')
                ->withCount(['websites', 'databases', 'mailboxes', 'mailAliases'])
                ->orderBy('domain')
                ->get(),
            'packages' => HostingPackage::where('reseller_allowed', true)->orderBy('name')->get(),
            'remaining' => [
                'accounts' => $limits->remainingAccounts($reseller),
                'disk_mb' => $limits->remainingDiskMb($reseller),
                'bandwidth_mb' => $limits->remainingBandwidthMb($reseller),
            ],
        ]);
    }

    public function store(
        Request $request,
        AccountManager $accounts,
        DomainGuard $guard,
        ResellerLimits $limits,
        AccountMail $mail,
        AutoSsl $ssl,
    ): RedirectResponse {
        $reseller = $request->user();
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
            'username' => Usernames::normalize((string) $request->input('username')),
        ]);

        $data = Validator::make($request->all(), [
            'domain' => ['required', 'string', 'max:253', 'regex:'.Website::DOMAIN_REGEX],
            'username' => Usernames::rules(false),
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => Passwords::rules(),
            'package_id' => ['required', 'integer', 'exists:hosting_packages,id'],
            'https' => ['nullable', 'boolean'],
        ])->validate();

        $domain = strtolower(trim($data['domain']));
        $email = $data['email'];
        $package = HostingPackage::findOrFail($data['package_id']);

        if ($problem = $limits->newAccountError($reseller, $package)) {
            return back()->withInput()->with('error', $problem);
        }

        if ($problem = $guard->conflict($domain)) {
            return back()->withInput()->with('error', $problem);
        }

        try {
            $user = $accounts->create($package, $domain, $data['name'], $email, $data['password'], $reseller, $data['username'] ?? null);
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

        return redirect()->route('reseller.index')
            ->with('status', "The account {$domain} is ready. The owner logs in with {$user->email}.".$sslNote)
            ->with('account_login', [
                'domain' => $user->domain,
                'username' => $user->username,
                'email' => $user->email,
                'password' => $data['password'],
            ]);
    }

    public function suspend(Request $request, User $account, AccountLifecycle $lifecycle): RedirectResponse
    {
        $reseller = $request->user();
        $this->ownSubAccount($request, $account);

        $lifecycle->suspend($account);
        Audit::log('reseller.account.suspend', 'Suspended account '.$account->domain, $reseller->id);

        return back()->with('status', 'The account '.$account->domain.' is suspended.');
    }

    public function resume(Request $request, User $account, AccountLifecycle $lifecycle): RedirectResponse
    {
        $reseller = $request->user();
        $this->ownSubAccount($request, $account);

        $lifecycle->resume($account);
        Audit::log('reseller.account.resume', 'Resumed account '.$account->domain, $reseller->id);

        return back()->with('status', 'The account '.$account->domain.' is active again.');
    }

    public function password(Request $request, User $account, AccountMail $mail): RedirectResponse
    {
        $reseller = $request->user();
        $this->ownSubAccount($request, $account);

        $data = $request->validate([
            'password' => Passwords::rules(),
        ]);

        $account->update([
            'password' => $data['password'],
            'must_change_password' => true,
            'remember_token' => Str::random(60),
        ]);
        $mail->sendPasswordReset($account, $data['password']);
        Audit::log('reseller.account.password', 'Changed the password of '.$account->email, $reseller->id);

        return back()->with('status', 'The password of '.$account->email.' is changed.');
    }

    public function resetLink(Request $request, User $account): RedirectResponse
    {
        $reseller = $request->user();
        $this->ownSubAccount($request, $account);

        $token = Password::createToken($account);
        $path = route('password.reset', ['token' => $token, 'email' => $account->email], false);
        $url = PanelPorts::userUrl($request, $path);

        Audit::log('reseller.account.reset_link', 'Made a reset link for '.$account->email, $reseller->id);

        return back()->with('status', 'Reset link for '.$account->email.': '.$url);
    }

    public function package(Request $request, User $account, ResellerLimits $limits, PackageFit $fit): RedirectResponse
    {
        $reseller = $request->user();
        $this->ownSubAccount($request, $account);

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
        Audit::log(
            'reseller.account.package',
            'Moved account '.$account->domain.' to package '.$package->name,
            $reseller->id
        );

        return back()->with('status', 'The package of '.$account->domain.' is changed.');
    }

    public function destroy(Request $request, User $account, AccountLifecycle $lifecycle): RedirectResponse
    {
        $reseller = $request->user();
        $this->ownSubAccount($request, $account);

        if ($account->subAccounts()->exists()) {
            return back()->with('error', 'The account '.$account->domain.' owns other accounts. Ask the admin to remove it.');
        }

        $domain = $account->domain;
        $deleteFiles = $request->boolean('delete_files');
        $problems = $lifecycle->terminate($account, $deleteFiles);
        Audit::log('reseller.account.remove', 'Removed account '.$domain, $reseller->id);

        return back()
            ->with('status', 'The account '.$domain.' is removed. '
                .($deleteFiles ? 'Its site files are deleted.' : 'Its site files are archived.'))
            ->with('problems', $problems);
    }

    /**
     * Suspend, resume or remove several of this reseller's accounts.
     */
    public function bulk(Request $request, AccountLifecycle $lifecycle): RedirectResponse
    {
        $reseller = $request->user();

        $data = $request->validate([
            'action' => ['required', 'in:suspend,resume,terminate'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $accounts = User::where('reseller_id', $reseller->id)->whereIn('id', $data['ids'])->get();
        $deleteFiles = $request->boolean('delete_files');
        $done = 0;
        $problems = [];

        foreach ($accounts as $account) {
            try {
                if ($data['action'] === 'suspend') {
                    $lifecycle->suspend($account);
                } elseif ($data['action'] === 'resume') {
                    $lifecycle->resume($account);
                } else {
                    if ($account->subAccounts()->exists()) {
                        $problems[] = $account->domain.' owns other accounts. Ask the admin to remove it.';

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

        Audit::log('reseller.account.bulk', 'Bulk action '.$data['action'].' on '.$done.' account(s)', $reseller->id);

        $label = ['suspend' => 'suspended', 'resume' => 'resumed', 'terminate' => 'removed'][$data['action']];
        $text = $done.' account(s) are '.$label.'.';

        if ($data['action'] === 'terminate') {
            $text .= $deleteFiles ? ' Their site files are deleted.' : ' Their site files are archived.';
        }

        return back()
            ->with('status', $text)
            ->with('problems', $problems);
    }

    /**
     * The account must belong to this reseller.
     */
    private function ownSubAccount(Request $request, User $account): void
    {
        abort_unless($account->reseller_id !== null && $account->reseller_id === $request->user()->id, 404);
        abort_if($request->user()->is($account), 403);
    }
}
