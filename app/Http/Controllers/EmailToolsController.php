<?php

namespace App\Http\Controllers;

use App\Models\DavShare;
use App\Models\DnsZone;
use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\MailDomain;
use App\Models\MailFilter;
use App\Models\MailFilterRule;
use App\Models\MailingList;
use App\Models\MailingListMember;
use App\Models\MailProtection;
use App\Models\PanelSetting;
use App\Models\User;
use App\Models\Website;
use App\Services\Audit;
use App\Services\MailAccounts;
use App\Services\MailFilters;
use App\Services\PanelHelper;
use App\Services\StorageUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use RuntimeException;

/**
 * The E-mail tools that cPanel shows on their own pages: forwarders, routing,
 * autoresponders, default address, mailing lists, delivery log, filters,
 * deliverability, importer, spam filters, encryption, BoxTrapper, calendars
 * and contacts, and disk usage.
 */
class EmailToolsController extends Controller
{
    /**
     * @return array{0: User, 1: bool, 2: string, 3: Collection<int, Website>, 4: string}
     */
    private function context(Request $request): array
    {
        $user = $request->user();
        $admin = $request->routeIs('admin.mail.*');
        $prefix = $admin ? 'admin.mail' : 'mail';
        $websites = Website::with('user')
            ->when(! $admin, fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get();

        return [$user, $admin, $prefix, $websites, $admin ? 'layouts.whm' : 'layouts.app'];
    }

    private function authorizeSite(Request $request, Website $website): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);
    }

    private function authorizeMailbox(Request $request, Mailbox $mailbox): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $mailbox->user_id === $user->id, 403);
    }

    // ------------------------------------------------------------------
    // Email Routing
    // ------------------------------------------------------------------

    public function routing(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);
        $routing = MailDomain::whereIn('website_id', $websites->pluck('id'))->pluck('routing', 'website_id');

        return view('mail.tools.routing', [
            'layout' => $layout,
            'prefix' => $prefix,
            'websites' => $websites,
            'routing' => $routing,
        ]);
    }

    public function saveRouting(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeSite($request, $website);

        $data = $request->validate([
            'routing' => ['required', 'in:local,remote'],
        ]);

        MailDomain::updateOrCreate(
            ['website_id' => $website->id],
            [
                'user_id' => $website->user_id,
                'domain' => $website->domain,
                'routing' => $data['routing'],
            ],
        );

        Audit::log('mail.routing', 'Set the mail routing of '.$website->domain.' to '.$data['routing']);

        return back()->with('status', $data['routing'] === 'local'
            ? 'This server now takes the mail for '.$website->domain.'.'
            : 'This server no longer takes the mail for '.$website->domain.'. The mail is handled by the server in the MX record.');
    }

    // ------------------------------------------------------------------
    // Forwarders
    // ------------------------------------------------------------------

    public function forwarders(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);
        $search = trim((string) $request->query('q', ''));

        $aliases = MailAlias::with(['website'])
            ->where('alias', 'not like', '@%')
            ->when(! $admin, fn ($query) => $query->where('user_id', $user->id))
            ->when($search !== '', function ($query) use ($search) {
                $needle = '%'.$search.'%';
                $query->where(fn ($inner) => $inner->where('alias', 'like', $needle)->orWhere('destination', 'like', $needle));
            })
            ->orderBy('alias')
            ->get();

        return view('mail.tools.forwarders', [
            'layout' => $layout,
            'prefix' => $prefix,
            'websites' => $websites,
            'aliases' => $aliases,
            'search' => $search,
            'package' => $admin ? null : $user->package,
        ]);
    }

    // ------------------------------------------------------------------
    // Autoresponders
    // ------------------------------------------------------------------

    public function autoresponders(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);

        $mailboxes = Mailbox::with('website')
            ->when(! $admin, fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('email')
            ->get();

        return view('mail.tools.autoresponders', [
            'layout' => $layout,
            'prefix' => $prefix,
            'mailboxes' => $mailboxes,
        ]);
    }

    // ------------------------------------------------------------------
    // Default Address (catch-all)
    // ------------------------------------------------------------------

    public function defaultAddress(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);

        $catchAll = MailAlias::where('alias', 'like', '@%')
            ->when(! $admin, fn ($query) => $query->where('user_id', $user->id))
            ->get()
            ->keyBy('alias');

        return view('mail.tools.default-address', [
            'layout' => $layout,
            'prefix' => $prefix,
            'websites' => $websites,
            'catchAll' => $catchAll,
        ]);
    }

    // ------------------------------------------------------------------
    // Mailing Lists
    // ------------------------------------------------------------------

    public function lists(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);

        $lists = MailingList::with(['website', 'members'])
            ->when(! $admin, fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('address')
            ->get();

        return view('mail.tools.lists', [
            'layout' => $layout,
            'prefix' => $prefix,
            'websites' => $websites,
            'lists' => $lists,
        ]);
    }

    public function listStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'local' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9]([a-z0-9._-]{0,30}[a-z0-9])?$/'],
        ]);

        $website = Website::findOrFail($data['website_id']);
        $this->authorizeSite($request, $website);

        $address = strtolower($data['local']).'@'.$website->domain;

        if (Mailbox::where('email', $address)->exists()
            || MailAlias::where('alias', $address)->exists()
            || MailingList::where('address', $address)->exists()) {
            return back()->withInput()->with('error', 'The address '.$address.' is already used.');
        }

        $list = MailingList::create([
            'website_id' => $website->id,
            'user_id' => $website->user_id ?? $request->user()->id,
            'address' => $address,
            'active' => true,
        ]);

        Audit::log('mail.list', 'Created mailing list '.$list->address);

        return back()->with('status', 'The mailing list '.$address.' is ready. Add its members below.');
    }

    public function listDestroy(Request $request, MailingList $list): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $list->user_id === $request->user()->id, 403);

        $address = $list->address;
        $list->delete();

        Audit::log('mail.list.delete', 'Removed mailing list '.$address);

        return back()->with('status', 'The mailing list '.$address.' is removed.');
    }

    public function listMemberStore(Request $request, MailingList $list): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $list->user_id === $request->user()->id, 403);

        $request->merge(['member' => strtolower(trim((string) $request->input('member')))]);

        $data = $request->validate([
            'member' => ['required', 'email', 'max:253'],
        ]);

        if ($list->members()->where('member', $data['member'])->exists()) {
            return back()->with('error', 'The address '.$data['member'].' is already in the list.');
        }

        MailingListMember::create(['mail_list_id' => $list->id, 'member' => $data['member']]);

        Audit::log('mail.list.member', 'Added '.$data['member'].' to mailing list '.$list->address);

        return back()->with('status', $data['member'].' is in the list '.$list->address.'.');
    }

    public function listMemberDestroy(Request $request, MailingListMember $member): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $member->list?->user_id === $user->id, 403);

        $address = $member->member;
        $member->delete();

        Audit::log('mail.list.member.delete', 'Removed '.$address.' from a mailing list');

        return back()->with('status', $address.' is removed from the list.');
    }

    // ------------------------------------------------------------------
    // Track Delivery
    // ------------------------------------------------------------------

    public function trackDelivery(Request $request, PanelHelper $helper): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);
        $domains = $websites->pluck('domain')->map(fn ($domain) => strtolower((string) $domain))->all();
        $lines = [];
        $problem = null;

        try {
            $text = $helper->run('mail:log');
        } catch (RuntimeException $exception) {
            report($exception);
            $text = '';
            $problem = 'The mail log cannot be read now.';
        }

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            foreach ($domains as $domain) {
                if (str_contains(strtolower($line), $domain)) {
                    $lines[] = $line;
                    break;
                }
            }
        }

        return view('mail.tools.track-delivery', [
            'layout' => $layout,
            'prefix' => $prefix,
            'domains' => $domains,
            'lines' => array_slice($lines, -150),
            'problem' => $problem,
        ]);
    }

    // ------------------------------------------------------------------
    // Global Email Filters and Email Filters
    // ------------------------------------------------------------------

    public function globalFilters(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);

        $rules = MailFilter::whereNull('mailbox_id')
            ->when(! $admin, fn ($query) => $query->where('user_id', $user->id))
            ->with('mailbox')
            ->orderBy('id')
            ->get();

        return view('mail.tools.filters', [
            'layout' => $layout,
            'prefix' => $prefix,
            'mode' => 'global',
            'rules' => $rules,
            'mailboxes' => collect(),
            'selected' => null,
        ]);
    }

    public function emailFilters(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);

        $mailboxes = Mailbox::whereNotNull('id')
            ->when(! $admin, fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('email')
            ->get();

        $selectedId = (int) $request->query('mailbox', 0);
        $selected = $mailboxes->firstWhere('id', $selectedId) ?? $mailboxes->first();

        $rules = MailFilter::where('mailbox_id', $selected?->id)
            ->when($selected === null, fn ($query) => $query->whereRaw('1 = 0'))
            ->orderBy('id')
            ->get();

        return view('mail.tools.filters', [
            'layout' => $layout,
            'prefix' => $prefix,
            'mode' => 'mailbox',
            'rules' => $rules,
            'mailboxes' => $mailboxes,
            'selected' => $selected,
        ]);
    }

    public function filtersStore(Request $request, MailFilters $filters): RedirectResponse
    {
        $request->merge([
            'value' => trim((string) $request->input('value')),
            'target' => trim((string) $request->input('target')),
        ]);

        $data = $request->validate([
            'mailbox_id' => ['nullable', 'integer', 'exists:mailboxes,id'],
            'field' => ['required', 'in:'.implode(',', MailFilter::FIELDS)],
            'operator' => ['required', 'in:'.implode(',', MailFilter::OPERATORS)],
            'value' => ['required', 'string', 'max:190'],
            'action' => ['required', 'in:'.implode(',', MailFilter::ACTIONS)],
            'target' => ['nullable', 'string', 'max:190'],
        ]);

        $mailbox = ! empty($data['mailbox_id']) ? Mailbox::find($data['mailbox_id']) : null;

        if ($mailbox !== null) {
            $this->authorizeMailbox($request, $mailbox);
        }

        $action = $data['action'];
        $target = $data['target'] ?? '';

        if ($action === 'move' && preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._-]{0,60}$/', $target) !== 1) {
            return back()->withInput()->with('error', 'Write a folder name with letters, numbers, spaces, dots, dashes or underscores.');
        }

        if ($action === 'redirect' && filter_var($target, FILTER_VALIDATE_EMAIL) === false) {
            return back()->withInput()->with('error', 'Use a full e-mail address to forward to.');
        }

        try {
            $filters->save($request->user(), $mailbox, [
                'field' => $data['field'],
                'operator' => $data['operator'],
                'value' => $data['value'],
                'action' => $action,
                'target' => $action === 'discard' ? null : $target,
            ]);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The filter was not saved: '.$exception->getMessage());
        }

        Audit::log('mail.filter', 'Saved a '.(string) $request->input('field').' filter');

        return redirect()
            ->route($this->prefixOf($request).($mailbox !== null ? '.email-filters' : '.global-filters'), array_filter(['mailbox' => $mailbox?->id]))
            ->with('status', 'The filter is saved.');
    }

    public function filtersDestroy(Request $request, MailFilter $filter, MailFilters $filters): RedirectResponse
    {
        $user = $request->user();
        $allowed = $user->isAdmin() || $filter->user_id === $user->id;

        if (! $allowed && $filter->mailbox_id !== null) {
            $allowed = $filter->mailbox?->user_id === $user->id;
        }

        abort_unless($allowed, 403);

        $mailboxId = $filter->mailbox_id;
        $filters->delete($filter);

        Audit::log('mail.filter.delete', 'Removed a mail filter');

        return redirect()
            ->route($this->prefixOf($request).($mailboxId !== null ? '.email-filters' : '.global-filters'), array_filter(['mailbox' => $mailboxId]))
            ->with('status', 'The filter is removed.');
    }

    // ------------------------------------------------------------------
    // Email Deliverability
    // ------------------------------------------------------------------

    public function deliverability(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);

        return view('mail.tools.deliverability', [
            'layout' => $layout,
            'prefix' => $prefix,
            'adminPanel' => $admin,
            'rows' => $this->deliverabilityRows($websites),
        ]);
    }

    // ------------------------------------------------------------------
    // Address Importer
    // ------------------------------------------------------------------

    public function addressImporter(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);

        return view('mail.tools.address-importer', [
            'layout' => $layout,
            'prefix' => $prefix,
            'websites' => $websites,
            'results' => session('import_results', []),
        ]);
    }

    public function addressImporterRun(Request $request, MailAccounts $mail): RedirectResponse
    {
        $data = $request->validate([
            'addresses' => ['required', 'string', 'max:20000'],
        ]);

        $user = $request->user();
        $admin = $request->routeIs('admin.mail.*');
        $websites = Website::with('user')->when(! $admin, fn ($query) => $query->where('user_id', $user->id))->get()->keyBy('domain');
        $results = [];
        $created = 0;

        foreach (preg_split('/\r\n|\r|\n/', trim($data['addresses'])) ?: [] as $number => $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $parts = str_contains($line, ',') ? str_getcsv($line, ',') : preg_split('/[\s;]+/', $line);
            $address = strtolower(trim((string) ($parts[0] ?? '')));
            $destination = strtolower(trim((string) ($parts[1] ?? '')));

            if ($address === '' || $destination === '' || filter_var($address, FILTER_VALIDATE_EMAIL) === false || filter_var($destination, FILTER_VALIDATE_EMAIL) === false) {
                $results[] = ['line' => $number + 1, 'text' => $line, 'ok' => false, 'message' => 'Use one address and one destination: alias@domain,destination@example.com'];

                continue;
            }

            [$local, $domain] = explode('@', $address, 2);
            $website = $websites->get($domain);

            if ($website === null) {
                $results[] = ['line' => $number + 1, 'text' => $line, 'ok' => false, 'message' => 'The domain '.$domain.' is not one of your websites.'];

                continue;
            }

            if (preg_match('/^[a-z0-9]([a-z0-9._-]{0,30}[a-z0-9])?$/', $local) !== 1) {
                $results[] = ['line' => $number + 1, 'text' => $line, 'ok' => false, 'message' => 'The address name is not valid.'];

                continue;
            }

            if (Mailbox::where('email', $address)->exists() || MailAlias::where('alias', $address)->exists()) {
                $results[] = ['line' => $number + 1, 'text' => $line, 'ok' => false, 'message' => 'The address '.$address.' is already used.'];

                continue;
            }

            $owner = $website->user ?? $user;
            $package = $owner->package;

            if ($package !== null && MailAlias::where('user_id', $owner->id)->count() >= $package->mail_aliases) {
                $results[] = ['line' => $number + 1, 'text' => $line, 'ok' => false, 'message' => 'The package alias limit is reached.'];

                continue;
            }

            try {
                $mail->addAlias($owner, $website, $local, $destination);
                $created++;
                $results[] = ['line' => $number + 1, 'text' => $line, 'ok' => true, 'message' => 'The forwarder '.$address.' is ready.'];
            } catch (RuntimeException $exception) {
                $results[] = ['line' => $number + 1, 'text' => $line, 'ok' => false, 'message' => $exception->getMessage()];
            }
        }

        Audit::log('mail.importer', 'Imported '.$created.' forwarder(s)');

        $flash = $created > 0
            ? $created.' forwarder(s) are added.'
            : 'No forwarder is added.';

        return back()
            ->with('import_results', $results)
            ->with($created > 0 ? 'status' : 'error', $flash);
    }

    // ------------------------------------------------------------------
    // Spam Filters
    // ------------------------------------------------------------------

    public function spamFilters(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);
        $ids = $websites->pluck('id');

        return view('mail.tools.spam-filters', [
            'layout' => $layout,
            'prefix' => $prefix,
            'websites' => $websites,
            'protections' => MailProtection::whereIn('website_id', $ids)->get()->keyBy('website_id'),
            'filterRules' => MailFilterRule::whereIn('website_id', $ids)->orderBy('kind')->orderBy('value')->get()->groupBy('website_id'),
        ]);
    }

    // ------------------------------------------------------------------
    // Encryption
    // ------------------------------------------------------------------

    public function encryption(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);

        return view('mail.tools.encryption', [
            'layout' => $layout,
            'prefix' => $prefix,
            'adminPanel' => $admin,
            'rows' => $this->deliverabilityRows($websites),
        ]);
    }

    // ------------------------------------------------------------------
    // BoxTrapper
    // ------------------------------------------------------------------

    public function boxtrapper(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);

        $mailboxes = Mailbox::with('website')
            ->when(! $admin, fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('email')
            ->get();

        return view('mail.tools.boxtrapper', [
            'layout' => $layout,
            'prefix' => $prefix,
            'mailboxes' => $mailboxes,
        ]);
    }

    public function boxtrapperSave(Request $request, Mailbox $mailbox, MailFilters $filters): RedirectResponse
    {
        $this->authorizeMailbox($request, $mailbox);

        $raw = (string) $request->input('senders', '');

        if (strlen($raw) > 5000) {
            return back()->withInput()->with('error', 'The sender list is too long.');
        }

        $clean = [];

        foreach (preg_split('/[\s,;]+/', strtolower($raw)) ?: [] as $row) {
            $row = ltrim(trim($row), '@');

            if ($row === '') {
                continue;
            }

            $isEmail = filter_var($row, FILTER_VALIDATE_EMAIL) !== false;
            $isDomain = preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/', $row) === 1;

            if (! $isEmail && ! $isDomain) {
                return back()->withInput()->with('error', 'Use e-mail addresses or domains in the sender list, for example friend@example.com or example.org.');
            }

            $clean[$row] = true;
        }

        $mailbox->update([
            'boxtrapper_enabled' => $request->boolean('enabled'),
            'boxtrapper_senders' => implode("\n", array_keys($clean)),
        ]);

        $filters->apply($mailbox);

        Audit::log('mail.boxtrapper', ($mailbox->boxtrapper_enabled ? 'Enabled' : 'Disabled').' BoxTrapper for '.$mailbox->email);

        return redirect()->route($this->prefixOf($request).'.boxtrapper')
            ->with('status', $mailbox->boxtrapper_enabled
                ? 'BoxTrapper is on for '.$mailbox->email.'. Mail from other senders goes to the BoxTrapper folder.'
                : 'BoxTrapper is off for '.$mailbox->email.'.');
    }

    // ------------------------------------------------------------------
    // Calendars and Contacts
    // ------------------------------------------------------------------

    public function calendarsConfig(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);

        $mailboxes = Mailbox::with('website')
            ->when(! $admin, fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('email')
            ->get();

        return view('mail.tools.calendars-config', [
            'layout' => $layout,
            'prefix' => $prefix,
            'adminPanel' => $admin,
            'mailboxes' => $mailboxes,
            'davUrl' => (string) PanelSetting::get('dav_url', ''),
        ]);
    }

    public function calendarsInstall(Request $request, PanelHelper $helper): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $host = $request->getHost();

        if (preg_match('/^[A-Za-z0-9.-]+$/', $host) !== 1) {
            return back()->with('error', 'The panel address is not valid for the calendar service.');
        }

        try {
            $output = $helper->runLong('dav:install', $host);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The calendar service was not installed: '.$exception->getMessage());
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($output)) ?: [];
        $url = trim((string) ($lines[0] ?? ''));

        if (! str_starts_with($url, 'http')) {
            $url = 'http://'.$host.'/dav';
        }

        PanelSetting::put('dav_url', rtrim($url, '/'));
        Audit::log('mail.dav.install', 'Installed the calendar and contacts service');

        return back()->with('status', 'The calendar and contacts service is ready at '.rtrim($url, '/').'.');
    }

    public function calendarsPassword(Request $request, Mailbox $mailbox, PanelHelper $helper): RedirectResponse
    {
        $this->authorizeMailbox($request, $mailbox);

        if ((string) PanelSetting::get('dav_url', '') === '') {
            return back()->with('error', 'The calendar service is not installed yet. An admin installs it first.');
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'min:12', 'max:64', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
        ]);

        try {
            $helper->runInput($data['password'], 'dav:password', $mailbox->email);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The calendar password was not saved: '.$exception->getMessage());
        }

        $mailbox->update(['dav_password' => $data['password']]);
        $this->syncDav($helper);

        Audit::log('mail.dav.password', 'Set the calendar password of '.$mailbox->email);

        return back()->with('status', 'The calendar password of '.$mailbox->email.' is saved. Use it to sign in to the calendar and contacts address.');
    }

    public function calendarsSharing(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);

        $mailboxes = Mailbox::when(! $admin, fn ($query) => $query->where('user_id', $user->id))->orderBy('email')->get();
        $emails = $mailboxes->pluck('email');
        $owners = $mailboxes->filter(fn (Mailbox $box) => $box->dav_password !== null)->pluck('email');

        $shares = DavShare::whereIn('owner_email', $owners->isEmpty() ? [''] : $owners->all())->orderBy('owner_email')->orderBy('collection')->get();

        return view('mail.tools.calendars-sharing', [
            'layout' => $layout,
            'prefix' => $prefix,
            'owners' => $owners,
            'emails' => $emails,
            'shares' => $shares,
            'davUrl' => (string) PanelSetting::get('dav_url', ''),
        ]);
    }

    public function calendarsShareStore(Request $request, PanelHelper $helper): RedirectResponse
    {
        $request->merge([
            'owner_email' => strtolower(trim((string) $request->input('owner_email'))),
            'grantee' => strtolower(trim((string) $request->input('grantee'))),
        ]);

        $data = $request->validate([
            'owner_email' => ['required', 'email', 'exists:mailboxes,email'],
            'collection' => ['required', 'in:'.implode(',', array_keys(DavShare::COLLECTIONS))],
            'grantee' => ['required', 'email', 'exists:mailboxes,email'],
            'access' => ['required', 'in:read,write'],
        ]);

        $owner = Mailbox::where('email', $data['owner_email'])->firstOrFail();
        $this->authorizeMailbox($request, $owner);

        if ($data['owner_email'] === $data['grantee']) {
            return back()->withInput()->with('error', 'Choose another mailbox to share with.');
        }

        $ownerMail = Mailbox::where('email', $data['grantee'])->first();

        if ($ownerMail === null) {
            return back()->withInput()->with('error', 'The mailbox '.$data['grantee'].' does not exist.');
        }

        DavShare::updateOrCreate(
            ['owner_email' => $data['owner_email'], 'collection' => $data['collection'], 'grantee' => $data['grantee']],
            ['user_id' => $owner->user_id, 'access' => $data['access']],
        );

        $this->syncDav($helper);

        Audit::log('mail.dav.share', 'Shared the '.$data['collection'].' of '.$data['owner_email'].' with '.$data['grantee']);

        return back()->with('status', 'The '.$data['collection'].' of '.$data['owner_email'].' is shared with '.$data['grantee'].'.');
    }

    public function calendarsShareDestroy(Request $request, DavShare $share, PanelHelper $helper): RedirectResponse
    {
        $owner = Mailbox::where('email', $share->owner_email)->first();
        abort_unless($request->user()->isAdmin() || $owner?->user_id === $request->user()->id, 403);

        $text = $share->collection.' of '.$share->owner_email.' with '.$share->grantee;
        $share->delete();
        $this->syncDav($helper);

        Audit::log('mail.dav.share.delete', 'Stopped sharing the '.$text);

        return back()->with('status', 'The calendar share is removed.');
    }

    public function calendarsManagement(Request $request): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);

        $mailboxes = Mailbox::with('website')
            ->when(! $admin, fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('email')
            ->get();

        $emails = $mailboxes->pluck('email')->all();
        $shares = DavShare::whereIn('owner_email', $emails)->orderBy('owner_email')->get()->groupBy('owner_email');
        $used = DavShare::whereIn('grantee', $emails)->orderBy('grantee')->get()->groupBy('grantee');

        return view('mail.tools.calendars-management', [
            'layout' => $layout,
            'prefix' => $prefix,
            'mailboxes' => $mailboxes,
            'shares' => $shares,
            'used' => $used,
            'davUrl' => (string) PanelSetting::get('dav_url', ''),
        ]);
    }

    // ------------------------------------------------------------------
    // Email Disk Usage
    // ------------------------------------------------------------------

    public function diskUsage(Request $request, StorageUsage $usage): View
    {
        [$user, $admin, $prefix, $websites, $layout] = $this->context($request);

        $mailboxes = Mailbox::with('website')
            ->when(! $admin, fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('email')
            ->get();

        $rows = [];

        foreach ($mailboxes as $mailbox) {
            $bytes = $usage->mailboxBytes((string) $mailbox->email);
            $rows[] = [
                'mailbox' => $mailbox,
                'bytes' => $bytes,
                'quota' => (int) $mailbox->quota_mb * 1024 * 1024,
            ];
        }

        usort($rows, fn (array $a, array $b) => $b['bytes'] <=> $a['bytes']);

        $domains = [];

        foreach ($rows as $row) {
            $domain = $row['mailbox']->website?->domain ?? 'removed';
            $domains[$domain] = ($domains[$domain] ?? 0) + $row['bytes'];
        }

        return view('mail.tools.disk-usage', [
            'layout' => $layout,
            'prefix' => $prefix,
            'rows' => $rows,
            'domains' => $domains,
            'total' => array_sum(array_column($rows, 'bytes')),
        ]);
    }

    // ------------------------------------------------------------------
    // Shared helpers
    // ------------------------------------------------------------------

    private function prefixOf(Request $request): string
    {
        return $request->routeIs('admin.mail.*') ? 'admin.mail' : 'mail';
    }

    /**
     * @return list<array{domain: string, zone: bool, mx: bool, spf: bool, dkim: bool, dmarc: bool}>
     */
    private function deliverabilityRows(Collection $websites): array
    {
        $zones = DnsZone::with('records')
            ->whereIn('domain', $websites->pluck('domain'))
            ->get()
            ->keyBy('domain');

        $rows = [];

        foreach ($websites as $website) {
            $zone = $zones->get($website->domain);
            $records = $zone?->records ?? collect();

            $rows[] = [
                'domain' => $website->domain,
                'zone' => $zone !== null,
                'mx' => $records->contains(fn ($record) => strtoupper((string) $record->type) === 'MX'),
                'spf' => $records->contains(fn ($record) => strtoupper((string) $record->type) === 'TXT' && str_starts_with(strtolower((string) $record->content), 'v=spf1')),
                'dkim' => $records->contains(fn ($record) => strtoupper((string) $record->type) === 'TXT' && str_contains(strtolower((string) $record->name), '_domainkey') && str_contains(strtolower((string) $record->content), 'v=dkim1')),
                'dmarc' => $records->contains(fn ($record) => strtoupper((string) $record->type) === 'TXT' && str_contains(strtolower((string) $record->content), 'v=dmarc1')),
            ];
        }

        return $rows;
    }

    /**
     * Write the Radicale rights file: every mailbox with a calendar password
     * owns its collections, and each share opens one collection to one mailbox.
     */
    private function syncDav(PanelHelper $helper): void
    {
        $owners = Mailbox::whereNotNull('dav_password')->orderBy('email')->pluck('email');
        $lines = [];

        foreach ($owners as $email) {
            $lines[] = 'own|'.$email;
        }

        foreach (DavShare::whereIn('owner_email', $owners->isEmpty() ? [''] : $owners->all())->orderBy('id')->get() as $share) {
            $lines[] = 'share|'.$share->owner_email.'|'.$share->collection.'|'.$share->grantee.'|'.$share->access;
        }

        try {
            $helper->runInput(implode("\n", $lines)."\n", 'dav:access');
        } catch (RuntimeException $exception) {
            report($exception);
        }
    }
}
