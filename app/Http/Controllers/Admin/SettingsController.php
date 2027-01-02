<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\FreeNetlyClient;
use App\Services\SpaceshipClient;
use App\Services\SubdomainHealth;
use App\Support\Activity;
use App\Support\Notifier;
use App\Support\Settings;
use App\Support\Subdomains;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

class SettingsController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.index', [
            'mail' => [
                'mailer' => Settings::get('mail_mailer', (string) config('mail.default')),
                'host' => Settings::get('mail_host', (string) config('mail.mailers.smtp.host')),
                'port' => Settings::get('mail_port', (string) config('mail.mailers.smtp.port')),
                'username' => Settings::get('mail_username', (string) config('mail.mailers.smtp.username')),
                'has_password' => Settings::get('mail_password') !== null,
                'encryption' => Settings::get('mail_encryption', 'tls'),
                'from_address' => Settings::get('mail_from_address', (string) config('mail.from.address')),
                'from_name' => Settings::get('mail_from_name', (string) config('mail.from.name')),
            ],
            'adminEmail' => Notifier::adminEmail(),
            'business' => [
                'name' => Settings::get('business_name', 'FreeNetly'),
                'address' => Settings::get('business_address', ''),
                'email' => Settings::get('business_email', (string) config('mail.from.address')),
                'tax_number' => Settings::get('business_tax_number', ''),
            ],
            'tax' => [
                'label' => Settings::get('tax_label', 'Tax'),
                'rate' => Settings::get('tax_rate', '0'),
            ],
            'referralReward' => Settings::get('referral_reward', '5'),
            'retentionOffer' => Settings::get('retention_offer_percent', '20'),
            'autoSuspend' => Settings::get('auto_suspend_overdue') === '1',
            'staffDigest' => Settings::get('staff_digest', '1') === '1',
            'sla' => [
                'high' => Settings::get('sla_hours_high', '8'),
                'normal' => Settings::get('sla_hours_normal', '24'),
                'low' => Settings::get('sla_hours_low', '48'),
            ],
            'subdomains' => [
                'enabled' => Subdomains::enabled(),
                'bases' => implode(', ', Subdomains::bases()),
                'hosting_ip' => Subdomains::hostingIp(),
                'limit_free' => (int) Settings::get('subdomain_limit_free', (string) config('subdomains.limit_free', 1)),
                'limit_paid' => (int) Settings::get('subdomain_limit_paid', (string) config('subdomains.limit_paid', 3)),
                'spaceship_key_set' => Settings::get('spaceship_api_key') !== null,
                'spaceship_secret_set' => Settings::get('spaceship_api_secret') !== null,
            ],
            'seo' => [
                'default_description' => Settings::get('seo_default_description', ''),
                'og_image' => Settings::get('seo_og_image', ''),
                'google_verification' => Settings::get('seo_google_verification', ''),
                'bing_verification' => Settings::get('seo_bing_verification', ''),
                'twitter_handle' => Settings::get('seo_twitter_handle', ''),
            ],
            'ads' => [
                'enabled' => Settings::get('adsense_enabled', '1') === '1',
                'publisher_id' => \App\Support\Ads::publisherId(),
                'slot_banner' => \App\Support\Ads::slot('banner'),
                'slot_in_article' => \App\Support\Ads::slot('in_article'),
                'slot_multiplex' => \App\Support\Ads::slot('multiplex'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mailer' => ['required', 'in:phpmail,smtp,log'],
            'host' => ['nullable', 'string', 'max:255'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:500'],
            'encryption' => ['required', 'in:none,tls,ssl'],
            'from_address' => ['nullable', 'email', 'max:190'],
            'from_name' => ['nullable', 'string', 'max:190'],
            'admin_email' => ['nullable', 'email', 'max:190'],
            'business_name' => ['nullable', 'string', 'max:150'],
            'business_address' => ['nullable', 'string', 'max:500'],
            'business_email' => ['nullable', 'email', 'max:190'],
            'business_tax_number' => ['nullable', 'string', 'max:80'],
            'tax_label' => ['nullable', 'string', 'max:30'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'referral_reward' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'auto_suspend_overdue' => ['nullable', 'boolean'],
        ]);

        Settings::set('mail_mailer', $data['mailer']);
        Settings::set('mail_host', (string) ($data['host'] ?? ''));
        Settings::set('mail_port', isset($data['port']) ? (string) $data['port'] : '');
        Settings::set('mail_username', (string) ($data['username'] ?? ''));

        if (trim((string) ($data['password'] ?? '')) !== '') {
            Settings::set('mail_password', (string) $data['password']);
        }

        Settings::set('mail_encryption', $data['encryption']);
        Settings::set('mail_from_address', (string) ($data['from_address'] ?? ''));
        Settings::set('mail_from_name', (string) ($data['from_name'] ?? ''));
        Settings::set('admin_email', (string) ($data['admin_email'] ?? ''));
        Activity::log('settings.updated', 'Email settings saved (mailer: '.$data['mailer'].').');

        return back()->with('status', 'Email settings saved.');
    }

    /**
     * Save only the business, tax and automation settings.
     */
    public function updateBusiness(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'business_name' => ['nullable', 'string', 'max:150'],
            'business_address' => ['nullable', 'string', 'max:500'],
            'business_email' => ['nullable', 'email', 'max:190'],
            'business_tax_number' => ['nullable', 'string', 'max:80'],
            'tax_label' => ['nullable', 'string', 'max:30'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'referral_reward' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'retention_offer_percent' => ['nullable', 'integer', 'min:0', 'max:90'],
            'auto_suspend_overdue' => ['nullable', 'boolean'],
            'staff_digest' => ['nullable', 'boolean'],
            'sla_hours_high' => ['nullable', 'integer', 'min:1', 'max:720'],
            'sla_hours_normal' => ['nullable', 'integer', 'min:1', 'max:720'],
            'sla_hours_low' => ['nullable', 'integer', 'min:1', 'max:720'],
        ]);

        $fields = ['business_name', 'business_address', 'business_email', 'business_tax_number', 'tax_label', 'tax_rate', 'referral_reward', 'auto_suspend_overdue', 'staff_digest'];
        $slaFields = ['sla_hours_high', 'sla_hours_normal', 'sla_hours_low'];
        $hasRetention = $request->has('retention_offer_percent');

        if ($request->hasAny($slaFields)) {
            $fields = array_merge($fields, $slaFields);
        }

        if ($hasRetention) {
            $fields[] = 'retention_offer_percent';
        }

        $old = [];

        foreach ($fields as $field) {
            if (in_array($field, ['auto_suspend_overdue', 'staff_digest'], true)) {
                $old[$field] = (Settings::get($field, $field === 'staff_digest' ? '1' : null) === '1') ? 'yes' : 'no';
            } elseif (in_array($field, $slaFields, true)) {
                $old[$field] = (string) Settings::get($field, (string) \App\Support\TicketSla::DEFAULTS[str_replace('sla_hours_', '', $field)]);
            } elseif ($field === 'retention_offer_percent') {
                $old[$field] = (string) Settings::get($field, '20');
            } else {
                $old[$field] = (string) Settings::get($field);
            }
        }

        $values = [
            'business_name' => (string) ($data['business_name'] ?? ''),
            'business_address' => (string) ($data['business_address'] ?? ''),
            'business_email' => (string) ($data['business_email'] ?? ''),
            'business_tax_number' => (string) ($data['business_tax_number'] ?? ''),
            'tax_label' => (string) ($data['tax_label'] ?? ''),
            'tax_rate' => isset($data['tax_rate']) ? (string) round((float) $data['tax_rate'], 2) : '',
            'referral_reward' => isset($data['referral_reward']) ? (string) round((float) $data['referral_reward'], 2) : '',
            'retention_offer_percent' => isset($data['retention_offer_percent']) && $data['retention_offer_percent'] !== ''
                ? (string) (int) $data['retention_offer_percent']
                : (string) (int) Settings::get('retention_offer_percent', '20'),
            'auto_suspend_overdue' => $request->boolean('auto_suspend_overdue') ? '1' : null,
            'staff_digest' => $request->boolean('staff_digest') ? '1' : null,
        ];

        foreach ($slaFields as $slaField) {
            $default = \App\Support\TicketSla::DEFAULTS[str_replace('sla_hours_', '', $slaField)];

            if (isset($data[$slaField]) && $data[$slaField] !== '') {
                $values[$slaField] = (string) (int) $data[$slaField];
            } else {
                $values[$slaField] = (string) (int) Settings::get($slaField, (string) $default);
            }
        }

        foreach ($values as $key => $value) {
            Settings::set($key, $value);
        }

        $new = $values;
        $new['auto_suspend_overdue'] = $values['auto_suspend_overdue'] === '1' ? 'yes' : 'no';
        $new['staff_digest'] = $values['staff_digest'] === '1' ? 'yes' : 'no';

        if (! $request->hasAny($slaFields)) {
            $old = array_diff_key($old, array_flip($slaFields));
            $new = array_diff_key($new, array_flip($slaFields));
        }

        if (! $hasRetention) {
            $old = array_diff_key($old, ['retention_offer_percent' => true]);
            $new = array_diff_key($new, ['retention_offer_percent' => true]);
        }

        Activity::log('settings.updated', 'Business, tax and automation settings saved.', [], Activity::changes($old, $new));

        return back()->with('status', 'Business and billing settings saved.');
    }

    /**
     * Save the free subdomain settings: the base domains and on/off.
     */
    public function updateSubdomains(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'bases' => ['required', 'string', 'max:1000'],
            'hosting_ip' => ['nullable', 'ip'],
            'limit_free' => ['nullable', 'integer', 'min:0', 'max:100'],
            'limit_paid' => ['nullable', 'integer', 'min:0', 'max:100'],
            'spaceship_api_key' => ['nullable', 'string', 'max:200'],
            'spaceship_api_secret' => ['nullable', 'string', 'max:200'],
        ], [
            'bases.required' => 'Add at least one domain, for example netly.im.',
            'hosting_ip.ip' => 'Enter an IP address like 66.29.148.193.',
        ]);

        $bases = [];

        foreach (preg_split('/[\s,]+/', strtolower(trim((string) $data['bases']))) ?: [] as $item) {
            $base = trim((string) $item, " .\t\n\r\0\x0B");

            if ($base === '') {
                continue;
            }

            if (! Subdomains::validBase($base)) {
                return back()->withInput()->withErrors(['bases' => $base.' is not a domain name. Use a name like netly.im, one per line or with commas.']);
            }

            $bases[] = $base;
        }

        $bases = array_values(array_unique($bases));

        if ($bases === []) {
            return back()->withInput()->withErrors(['bases' => 'Add at least one domain, for example netly.im.']);
        }

        $enabled = $request->boolean('enabled');

        Settings::set('subdomain_enabled', $enabled ? '1' : '0');
        Settings::set('subdomain_bases', implode(', ', $bases));
        Settings::set('subdomain_hosting_ip', trim((string) ($data['hosting_ip'] ?? '')));

        if ($request->has('limit_free')) {
            Settings::set('subdomain_limit_free', (string) (int) ($data['limit_free'] ?? 0));
        }

        if ($request->has('limit_paid')) {
            Settings::set('subdomain_limit_paid', (string) (int) ($data['limit_paid'] ?? 0));
        }

        if (trim((string) ($data['spaceship_api_key'] ?? '')) !== '') {
            Settings::set('spaceship_api_key', (string) $data['spaceship_api_key']);
        }

        if (trim((string) ($data['spaceship_api_secret'] ?? '')) !== '') {
            Settings::set('spaceship_api_secret', (string) $data['spaceship_api_secret']);
        }

        Activity::log('settings.updated', 'Free subdomain settings saved ('.implode(', ', $bases).', '.($enabled ? 'on' : 'off').').');

        return back()->with('status', 'Free subdomain settings saved.');
    }

    /**
     * Check that the wildcard DNS records point to the hosting server, that
     * HTTPS works for a random subdomain, and that the panels answer.
     */
    public function checkSubdomains(SubdomainHealth $health, FreeNetlyClient $freenetly): RedirectResponse
    {
        $checks = $health->checks($freenetly);
        $failed = array_values(array_filter($checks, fn (array $check) => ! $check['ok']));

        Activity::log('subdomains.checked', 'Free subdomain setup check: '.count($checks).' check(s), '.count($failed).' failed.', ['checks' => $checks]);

        $response = back()->with('subdomain_checks', $checks);

        return count($failed) === 0
            ? $response->with('status', 'All subdomain checks passed. Place one real order to confirm the panel accepts the subdomain.')
            : $response->with('error', count($failed).' subdomain check(s) failed. Read the details below and fix them.');
    }

    /**
     * Save the wildcard A record (host *, type A, value = hosting IP) for each
     * base domain through the Spaceship DNS API.
     */
    public function createWildcard(SpaceshipClient $spaceship): RedirectResponse
    {
        $bases = Subdomains::bases();
        $ip = Subdomains::hostingIp();

        if ($bases === []) {
            return back()->with('error', 'Add at least one base domain first.');
        }

        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return back()->with('error', 'Add the hosting server IP first and save.');
        }

        if (! $spaceship->configured()) {
            return back()->with('error', 'Add the Spaceship API key and secret first. The key needs the dnsrecords:write permission.');
        }

        $messages = [];
        $errors = [];

        foreach ($bases as $base) {
            try {
                $messages[] = $spaceship->addWildcardA($base, $ip);
            } catch (Throwable $exception) {
                $errors[] = $exception->getMessage();
            }
        }

        if ($messages !== []) {
            Activity::log('subdomains.wildcard_dns', 'Wildcard A record saved through Spaceship for: '.implode(', ', $bases).'.');
        }

        if ($errors !== []) {
            return back()->with('error', implode(' | ', $errors))->with('status', implode(' ', $messages));
        }

        return back()->with('status', implode(' ', $messages).' DNS can take a few minutes to update.');
    }

    /**
     * Save the search engine settings: default description, share image and
     * site verification codes.
     */
    public function updateSeo(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'seo_default_description' => ['nullable', 'string', 'max:300'],
            'seo_og_image' => ['nullable', 'string', 'max:500'],
            'seo_google_verification' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'seo_bing_verification' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'seo_twitter_handle' => ['nullable', 'string', 'max:50', 'regex:/^@?[A-Za-z0-9_]+$/'],
        ], [
            'seo_google_verification.regex' => 'Paste only the code value from the meta tag, not the full tag.',
            'seo_bing_verification.regex' => 'Paste only the code value from the meta tag, not the full tag.',
            'seo_twitter_handle.regex' => 'Use letters, numbers and underscores, like @freenetly.',
        ]);

        $image = trim((string) ($data['seo_og_image'] ?? ''));

        if ($image !== '' && ! preg_match('~^(https?://|/)~i', $image)) {
            return back()->withInput()->withErrors([
                'seo_og_image' => 'Use a full https address or a path that starts with a slash, like /images/share.png.',
            ]);
        }

        Settings::set('seo_default_description', (string) ($data['seo_default_description'] ?? ''));
        Settings::set('seo_og_image', $image);
        Settings::set('seo_google_verification', (string) ($data['seo_google_verification'] ?? ''));
        Settings::set('seo_bing_verification', (string) ($data['seo_bing_verification'] ?? ''));
        Settings::set('seo_twitter_handle', (string) ($data['seo_twitter_handle'] ?? ''));

        Activity::log('settings.updated', 'SEO settings saved.');

        return back()->with('status', 'SEO settings saved.');
    }

    /**
     * Save the Google AdSense settings: on/off, publisher ID and ad unit slots.
     */
    public function updateAds(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'publisher_id' => ['nullable', 'string', 'max:40'],
            'slot_banner' => ['nullable', 'string', 'max:30'],
            'slot_in_article' => ['nullable', 'string', 'max:30'],
            'slot_multiplex' => ['nullable', 'string', 'max:30'],
        ]);

        $publisher = strtolower(trim((string) ($data['publisher_id'] ?? '')));
        $publisher = preg_replace('/^ca-/', '', $publisher) ?? $publisher;

        if ($publisher !== '' && preg_match('/^(pub-)?\d{10,20}$/', $publisher) !== 1) {
            return back()->withInput()->withErrors(['publisher_id' => 'Paste the AdSense publisher ID, like ca-pub-1234567890123456.']);
        }

        if (preg_match('/^\d{10,20}$/', $publisher) === 1) {
            $publisher = 'pub-'.$publisher;
        }

        $slots = [];

        foreach (['banner', 'in_article', 'multiplex'] as $name) {
            $value = trim((string) ($data['slot_'.$name] ?? ''));

            if ($value !== '' && preg_match('/^\d{5,20}$/', $value) !== 1) {
                return back()->withInput()->withErrors(['slot_'.$name => 'Paste only the numbers of the ad unit slot ID.']);
            }

            $slots[$name] = $value;
        }

        // A dash means "turned off": it stops the config default from coming back.
        Settings::set('adsense_enabled', $request->boolean('enabled') ? '1' : '0');
        Settings::set('adsense_publisher_id', $publisher === '' ? '-' : $publisher);

        foreach ($slots as $name => $value) {
            Settings::set('adsense_slot_'.$name, $value === '' ? '-' : $value);
        }

        Activity::log('settings.updated', 'AdSense settings saved ('.($publisher === '' ? 'off' : $publisher).').');

        return back()->with('status', 'AdSense settings saved.');
    }

    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['nullable', 'email', 'max:190'],
        ]);

        $to = trim((string) ($data['to'] ?? '')) ?: Notifier::adminEmail();

        if ($to === '') {
            return back()->with('error', 'Add a recipient email first.');
        }

        try {
            Mail::raw('This is a test email from FreeNetly. Your email settings work.', function ($message) use ($to) {
                $message->to($to)->subject('FreeNetly test email');
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Test email failed: '.$exception->getMessage());
        }

        $hint = match (config('mail.default')) {
            'smtp' => 'Check the inbox.',
            'phpmail' => function_exists('mail')
                ? 'Check the inbox and the spam folder.'
                : 'PHP mail() is disabled on this server, so nothing was sent.',
            default => 'The log mailer is on, so the email was written to storage/logs/laravel.log.',
        };

        return back()->with('status', 'Test email sent to '.$to.'. '.$hint);
    }
}
