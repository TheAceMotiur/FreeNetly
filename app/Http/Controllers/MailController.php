<?php

namespace App\Http\Controllers;

use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\MailFilterRule;
use App\Models\MailProtection;
use App\Models\Website;
use App\Services\Audit;
use App\Services\MailAccounts;
use App\Services\MailAutoresponder;
use App\Services\MailProtectionService;
use App\Services\StorageUsage;
use App\Services\WebmailInstaller;
use App\Services\WebmailLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class MailController extends Controller
{
    public function index(Request $request, StorageUsage $usage): View
    {
        $user = $request->user();
        $admin = $request->routeIs('admin.mail.*');
        $search = trim((string) $request->query('q', ''));
        $scope = fn ($query) => $admin ? $query : $query->where('user_id', $user->id);

        $mailboxQuery = $scope(Mailbox::with(['website', 'user']))->orderBy('email');
        $aliasQuery = $scope(MailAlias::with(['website', 'user']))->orderBy('alias');

        if ($search !== '') {
            $needle = '%'.$search.'%';

            $mailboxQuery->where(function ($query) use ($needle, $admin) {
                $query->where('email', 'like', $needle)
                    ->orWhereHas('website', fn ($site) => $site->where('domain', 'like', $needle));

                if ($admin) {
                    $query->orWhereHas('user', fn ($owner) => $owner
                        ->where('email', 'like', $needle)
                        ->orWhere('domain', 'like', $needle));
                }
            });

            $aliasQuery->where(function ($query) use ($needle) {
                $query->where('alias', 'like', $needle)
                    ->orWhere('destination', 'like', $needle)
                    ->orWhereHas('website', fn ($site) => $site->where('domain', 'like', $needle));
            });
        }

        $mailboxes = $mailboxQuery->paginate(50)->withQueryString();

        // A mailbox can grow without limit on disk, so show the real size.
        $sizes = [];
        $total = 0;

        foreach ($mailboxes as $mailbox) {
            $bytes = $usage->mailboxBytes((string) $mailbox->email);
            $sizes[$mailbox->id] = $bytes;
            $total += $bytes;
        }

        $websites = $scope(Website::with('user'))->orderBy('domain')->get();
        $websiteIds = $websites->pluck('id');

        return view($admin ? 'admin.mail.index' : 'mail.index', [
            'mailboxes' => $mailboxes,
            'sizes' => $sizes,
            'totalBytes' => $total,
            'aliases' => $aliasQuery->get(),
            'websites' => $websites,
            'protections' => MailProtection::whereIn('website_id', $websiteIds)->get()->keyBy('website_id'),
            'filterRules' => MailFilterRule::whereIn('website_id', $websiteIds)->orderBy('kind')->orderBy('value')->get()->groupBy('website_id'),
            'package' => $admin ? null : $user->package,
            'prefix' => $admin ? 'admin.mail' : 'mail',
            'search' => $search,
            'webmail' => app(WebmailInstaller::class)->url(),
        ]);
    }

    public function store(Request $request, MailAccounts $mail): RedirectResponse
    {
        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'local' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9]([a-z0-9._-]{0,30}[a-z0-9])?$/'],
            'password' => ['required', 'string', 'min:12', 'max:64', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
            'quota_mb' => ['required', 'integer', 'min:128', 'max:10240'],
        ]);

        $website = Website::findOrFail($data['website_id']);
        $this->authorizeSite($request, $website);

        // An admin who adds a mailbox to an account gives it to that account.
        $owner = $website->user ?? $request->user();
        $package = $owner->package;

        if ($package !== null && Mailbox::where('user_id', $owner->id)->count() >= $package->mailboxes) {
            return back()->withInput()->with('error', 'The package allows '.$package->mailboxes.' mailboxes. Remove one first.');
        }

        $email = $data['local'].'@'.$website->domain;

        if (Mailbox::where('email', $email)->exists() || MailAlias::where('alias', $email)->exists()) {
            return back()->withInput()->with('error', 'The address '.$email.' is already used.');
        }

        try {
            $mailbox = $mail->create($owner, $website, $data['local'], $data['password'], $data['quota_mb']);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The mailbox could not be created: '.$exception->getMessage());
        }

        Audit::log('mail.create', 'Created mailbox '.$mailbox->email);

        return redirect()->route($this->indexRoute($request))
            ->with('status', 'The mailbox '.$email.' is ready. Use mail.'.$website->domain.' for IMAP and SMTP.');
    }

    public function toggle(Request $request, Mailbox $mailbox): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $mailbox->user_id === $request->user()->id, 403);

        $active = ! $mailbox->active;
        $mailbox->update(['active' => $active]);

        Audit::log('mail.toggle', ($active ? 'Enabled' : 'Disabled').' mailbox '.$mailbox->email);

        return redirect()->route($this->indexRoute($request))
            ->with('status', $active
                ? 'The mailbox '.$mailbox->email.' is on again. Mail delivery works.'
                : 'The mailbox '.$mailbox->email.' is off. New mail is not accepted for it. The mail stays.');
    }

    public function password(Request $request, Mailbox $mailbox, MailAccounts $mail): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $mailbox->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'password' => ['required', 'string', 'min:12', 'max:64', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
        ]);

        $mail->changePassword($mailbox, $data['password']);

        Audit::log('mail.password', 'Changed the password of '.$mailbox->email);

        return redirect()->route($this->indexRoute($request))
            ->with('status', 'The password of '.$mailbox->email.' is changed. Use it in your mail program now. The old mail stays.');
    }

    public function quota(Request $request, Mailbox $mailbox, MailAccounts $mail): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $mailbox->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'quota_mb' => ['required', 'integer', 'min:128', 'max:10240'],
        ]);

        $mail->changeQuota($mailbox, (int) $data['quota_mb']);

        Audit::log('mail.quota', 'Set the quota of '.$mailbox->email.' to '.$data['quota_mb'].' MB');

        return redirect()->route($this->indexRoute($request))
            ->with('status', 'The quota of '.$mailbox->email.' is now '.$data['quota_mb'].' MB. The mail stays.');
    }

    /**
     * Open Roundcube as this mailbox. The link holds a one-time code that
     * works for two minutes, so the visitor does not type a password.
     */
    public function webmail(
        Request $request,
        Mailbox $mailbox,
        WebmailLogin $login,
        WebmailInstaller $installer,
    ): RedirectResponse {
        abort_unless($request->user()->isAdmin() || $mailbox->user_id === $request->user()->id, 403);

        try {
            $link = $login->link($mailbox);
        } catch (RuntimeException $exception) {
            report($exception);
            $link = null;
        }

        if ($link === null) {
            return redirect()->route($this->indexRoute($request))
                ->with('error', $this->webmailProblem($mailbox, $installer));
        }

        Audit::log('mail.webmail', 'Opened webmail for '.$mailbox->email);

        return redirect()->away($link);
    }

    public function destroy(Request $request, Mailbox $mailbox, MailAccounts $mail): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $mailbox->user_id === $request->user()->id, 403);

        try {
            $mail->delete($mailbox);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The mailbox could not be removed: '.$exception->getMessage());
        }

        Audit::log('mail.delete', 'Removed mailbox '.$mailbox->email);

        return redirect()->route($this->indexRoute($request))->with('status', 'The mailbox '.$mailbox->email.' is removed.');
    }

    public function aliasStore(Request $request, MailAccounts $mail): RedirectResponse
    {
        $request->merge(['destination' => strtolower(trim((string) $request->input('destination')))]);

        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'local' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9]([a-z0-9._-]{0,30}[a-z0-9])?$/'],
            'destination' => ['required', 'email', 'max:253'],
        ]);

        $website = Website::findOrFail($data['website_id']);
        $this->authorizeSite($request, $website);

        $owner = $website->user ?? $request->user();
        $package = $owner->package;

        if ($package !== null && MailAlias::where('user_id', $owner->id)->count() >= $package->mail_aliases) {
            return back()->withInput()->with('error', 'The package allows '.$package->mail_aliases.' aliases. Remove one first.');
        }

        $alias = $data['local'].'@'.$website->domain;

        if (Mailbox::where('email', $alias)->exists() || MailAlias::where('alias', $alias)->exists()) {
            return back()->withInput()->with('error', 'The address '.$alias.' is already used.');
        }

        // An alias that points back to itself makes a mail loop.
        if ($this->aliasLoops($alias, $data['destination'])) {
            return back()->withInput()->with('error', 'The alias cannot point back to itself. Use another address.');
        }

        $mail->addAlias($owner, $website, $data['local'], $data['destination']);

        Audit::log('mail.alias', 'Added alias '.$alias.' to '.$data['destination']);

        return redirect()->route($this->backRoute($request))
            ->with('status', 'The alias '.$alias.' now goes to '.$data['destination'].'.');
    }

    /**
     * Every address of a domain that does not exist goes to one inbox.
     */
    public function catchAll(Request $request, MailAccounts $mail): RedirectResponse
    {
        $request->merge(['destination' => strtolower(trim((string) $request->input('destination')))]);

        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'destination' => ['required', 'email', 'max:253'],
        ]);

        $website = Website::findOrFail($data['website_id']);
        $this->authorizeSite($request, $website);

        if (Mailbox::where('email', '@'.$website->domain)->exists()) {
            return back()->with('error', 'The catch-all address is in use.');
        }

        $owner = $website->user ?? $request->user();
        $package = $owner->package;
        $existing = MailAlias::where('alias', '@'.$website->domain)->first();

        // Replacing a catch-all is free. A new row counts as an alias.
        if ($package !== null && $existing === null
            && MailAlias::where('user_id', $owner->id)->count() >= $package->mail_aliases) {
            return back()->with('error', 'The package allows '.$package->mail_aliases.' aliases. Remove one first.');
        }

        $mail->setCatchAll($website, $owner->id, $data['destination']);

        Audit::log('mail.catch-all', 'Set the catch-all of '.$website->domain.' to '.$data['destination']);

        return redirect()->route($this->backRoute($request))
            ->with('status', 'Every unknown address of '.$website->domain.' now goes to '.$data['destination'].'.');
    }

    public function catchAllDestroy(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $alias = '@'.$website->domain;
        $row = MailAlias::where('alias', $alias)->first();

        if ($row === null) {
            return back()->with('error', 'The domain '.$website->domain.' has no catch-all address.');
        }

        $row->delete();

        Audit::log('mail.catch-all.delete', 'Removed the catch-all of '.$website->domain);

        return redirect()->route($this->backRoute($request))
            ->with('status', 'The catch-all of '.$website->domain.' is off.');
    }

    public function aliasDestroy(Request $request, MailAlias $alias): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $alias->user_id === $request->user()->id, 403);

        $address = $alias->alias;
        $alias->delete();

        Audit::log('mail.alias.delete', 'Removed alias '.$address);

        return redirect()->route($this->backRoute($request))->with('status', 'The alias '.$address.' is removed.');
    }

    /**
     * Save the spam and virus policy of one mail domain.
     */
    public function protection(Request $request, Website $website, MailProtectionService $protection): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $data = $request->validate([
            'spam_score' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        try {
            $protection->save(
                $website,
                $request->boolean('enabled'),
                (int) $data['spam_score'],
                $request->boolean('virus_filter'),
            );
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The mail protection was not saved: '.$exception->getMessage());
        }

        Audit::log('mail.protection', 'Saved the mail protection of '.$website->domain);

        return redirect()->route($this->backRoute($request))
            ->with('status', 'The mail protection of '.$website->domain.' is saved.');
    }

    /**
     * Add one allow or block rule to a mail domain.
     */
    public function ruleStore(Request $request, Website $website, MailProtectionService $protection): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $request->merge(['value' => strtolower(trim((string) $request->input('value')))]);

        $data = $request->validate([
            'kind' => ['required', 'in:allow,block'],
            'value' => ['required', 'string', 'max:190'],
        ]);

        $value = $data['value'];
        $domain = ltrim($value, '@');
        $isEmail = filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
        $isDomain = preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/', $domain) === 1;

        if (! $isEmail && ! $isDomain) {
            return back()->withInput()->with('error', 'Use an e-mail address or a domain, for example bad@example.com or bad.example.');
        }

        try {
            $protection->addRule($website, (int) $request->user()->id, $data['kind'], ltrim($value, '*'));
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The rule was not saved: '.$exception->getMessage());
        }

        Audit::log('mail.protection.rule', 'Added a '.$data['kind'].' rule for '.$value.' on '.$website->domain);

        return redirect()->route($this->backRoute($request))->with('status', 'The rule is saved.');
    }

    public function ruleDestroy(Request $request, MailFilterRule $rule, MailProtectionService $protection): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $rule->website?->user_id === $user->id, 403);

        $value = $rule->value;

        try {
            $protection->deleteRule($rule);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The rule was not removed: '.$exception->getMessage());
        }

        Audit::log('mail.protection.rule.delete', 'Removed a rule for '.$value);

        return redirect()->route($this->backRoute($request))->with('status', 'The rule is removed.');
    }

    /**
     * Save the vacation message of a mailbox.
     */
    public function autoresponder(Request $request, Mailbox $mailbox, MailAutoresponder $autoresponder): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $mailbox->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:190'],
            'body' => ['nullable', 'string', 'max:2000'],
            'until' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        $enabled = $request->boolean('enabled');

        if ($enabled && trim((string) ($data['body'] ?? '')) === '') {
            return back()->withInput()->with('error', 'Write the text of the autoresponder first.');
        }

        try {
            $autoresponder->save(
                $mailbox,
                $enabled,
                (string) ($data['subject'] ?? ''),
                (string) ($data['body'] ?? ''),
                $data['until'] ?? null,
            );
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The autoresponder was not saved: '.$exception->getMessage());
        }

        Audit::log('mail.autoresponder', ($enabled ? 'Enabled' : 'Disabled').' the autoresponder of '.$mailbox->email);

        return redirect()->route($this->backRoute($request))
            ->with('status', $enabled
                ? 'The autoresponder of '.$mailbox->email.' is on.'
                : 'The autoresponder of '.$mailbox->email.' is off.');
    }

    private function indexRoute(Request $request): string
    {
        return $request->routeIs('admin.mail.*') ? 'admin.mail.index' : 'mail.index';
    }

    /**
     * Each form names its own page, so the visitor stays on that page after
     * a save. Without a page name the E-mail accounts page is used.
     */
    private function backRoute(Request $request): string
    {
        $prefix = $request->routeIs('admin.mail.*') ? 'admin.mail' : 'mail';
        $pages = ['forwarders', 'default-address', 'spam-filters', 'autoresponders'];
        $page = (string) $request->input('return', '');

        return $prefix.'.'.(in_array($page, $pages, true) ? $page : 'index');
    }

    /**
     * Say why the Webmail button cannot sign the mailbox in.
     */
    private function webmailProblem(Mailbox $mailbox, WebmailInstaller $installer): string
    {
        if ($installer->url() === '') {
            return 'Install Roundcube on the Mail delivery page first.';
        }

        if (! $mailbox->active) {
            return 'The mailbox '.$mailbox->email.' is off. Turn it on first.';
        }

        return 'Set a new password for '.$mailbox->email.' first. The panel needs it to sign in to webmail.';
    }

    private function authorizeSite(Request $request, Website $website): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);
    }

    /**
     * Follow the alias chain. It must not come back to the new address.
     */
    private function aliasLoops(string $alias, string $destination): bool
    {
        $seen = [strtolower($alias)];
        $next = strtolower($destination);

        for ($step = 0; $step < 10; $step++) {
            if (in_array($next, $seen, true)) {
                return true;
            }

            $row = MailAlias::where('alias', $next)->first();

            if ($row === null) {
                return false;
            }

            $seen[] = $next;
            $next = strtolower($row->destination);
        }

        return true;
    }
}
