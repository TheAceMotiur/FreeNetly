<?php

namespace App\Http\Controllers;

use App\Models\Mailbox;
use App\Models\ManagedDatabase;
use App\Models\Website;
use App\Services\AccountUsage;
use App\Services\OwnerAlerts;
use App\Services\PanelPorts;
use App\Services\SystemInfo;
use App\Services\WebmailInstaller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(SystemInfo $system, AccountUsage $usage): View|RedirectResponse
    {
        if (config('panel.enforce_ports') && PanelPorts::isAdminPort(request())) {
            return auth()->user()?->isAdmin()
                ? redirect()->away(PanelPorts::adminUrl(request(), '/admin'))
                : redirect()->away(PanelPorts::userUrl(request(), '/'));
        }

        $overview = $system->overview();
        $services = $system->services();
        $user = auth()->user();
        $package = $user->package;
        $usageSummary = $usage->summary($user);
        $websiteCount = Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))->count();
        $databaseCount = ManagedDatabase::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))->count();
        $mailboxCount = Mailbox::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))->count();
        $primaryWebsite = Website::where('user_id', $user->id)->orderBy('id')->first();
        $sharedIp = trim((string) config('panel.dns_ip'));
        $sharedIp = $sharedIp !== ''
            ? $sharedIp
            : (string) (request()->server('SERVER_ADDR') ?: request()->ip());

        return view('dashboard', [
            'system' => $overview,
            'services' => $services,
            'servicesRunning' => count(array_filter($services, fn (array $service): bool => $service['active'])),
            'memoryPercent' => $this->percent((float) $overview['memory_used'], (float) $overview['memory_total']),
            'sections' => $this->sections(),
            'alerts' => cache('panel.alerts', ['checked_at' => null, 'items' => []]),
            'ownerAlerts' => OwnerAlerts::forUser($user),
            'account' => [
                'primary_domain' => $user->domain,
                'shared_ip' => $sharedIp,
                'home_directory' => $this->homeDirectory($user, $primaryWebsite),
                'last_login_ip' => $user->last_login_ip,
                'last_login_at' => $user->last_login_at,
            ],
            'stats' => $this->stats($user, $package, $usageSummary, $websiteCount, $databaseCount, $mailboxCount),
        ]);
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function stats($user, $package, array $usage, int $websiteCount, int $databaseCount, int $mailboxCount): array
    {
        $withLimit = fn (array $row): string => $package
            ? $row['used'].' / '.$row['limit']
            : $row['used'];

        return [
            ['label' => 'Websites', 'value' => (string) $websiteCount],
            ['label' => 'Addon domains', 'value' => $withLimit($usage['addon'])],
            ['label' => 'Alias domains', 'value' => $withLimit($usage['parked'])],
            ['label' => 'MySQL databases', 'value' => $package ? $databaseCount.' / '.$package->mysql_databases : (string) $databaseCount],
            ['label' => 'Mailboxes', 'value' => $package ? $mailboxCount.' / '.$package->mailboxes : (string) $mailboxCount],
            ['label' => 'FTP accounts', 'value' => $withLimit($usage['ftp'])],
            ['label' => 'Disk usage', 'value' => $package ? $usage['disk']['used'].' / '.$usage['disk']['limit'] : $usage['disk']['used'].' / ∞'],
            ['label' => 'Bandwidth', 'value' => $package ? $usage['bandwidth']['used'].' / '.$usage['bandwidth']['limit'] : $usage['bandwidth']['used'].' / ∞'],
        ];
    }

    private function homeDirectory($user, ?Website $primaryWebsite): string
    {
        if ($primaryWebsite?->document_root) {
            return $primaryWebsite->document_root;
        }

        if (filled($user->domain)) {
            return rtrim((string) config('panel.web_root'), '/').'/'.$user->domain.'/'.config('panel.document_root');
        }

        if ($user->isSystemUser()) {
            $pw = function_exists('posix_getpwnam') ? posix_getpwnam($user->system_username) : false;

            return is_array($pw) && filled($pw['dir'] ?? null)
                ? (string) $pw['dir']
                : '/home/'.$user->system_username;
        }

        return 'Not set';
    }

    /**
     * The tool groups follow the order of the cPanel home page.
     *
     * @return list<array{title: string, icon: string, tools: list<array{label: string, url: string, icon: string, external?: bool}>}>
     */
    private function sections(): array
    {
        $sections = [
            'email' => [
                'title' => 'E-mail',
                'icon' => 'mail',
                'tools' => [
                    ['label' => 'Email Accounts', 'url' => route('mail.index'), 'icon' => 'mail'],
                    ['label' => 'Forwarders', 'url' => route('mail.forwarders'), 'icon' => 'users'],
                    ['label' => 'Email Routing', 'url' => route('mail.routing'), 'icon' => 'server'],
                    ['label' => 'Autoresponders', 'url' => route('mail.autoresponders'), 'icon' => 'mail'],
                    ['label' => 'Default Address', 'url' => route('mail.default-address'), 'icon' => 'mail'],
                    ['label' => 'Mailing Lists', 'url' => route('mail.lists'), 'icon' => 'list'],
                    ['label' => 'Track Delivery', 'url' => route('mail.track-delivery'), 'icon' => 'chart'],
                    ['label' => 'Global Email Filters', 'url' => route('mail.global-filters'), 'icon' => 'shield'],
                    ['label' => 'Email Filters', 'url' => route('mail.email-filters'), 'icon' => 'shield'],
                    ['label' => 'Email Deliverability', 'url' => route('mail.deliverability'), 'icon' => 'globe'],
                    ['label' => 'Address Importer', 'url' => route('mail.address-importer'), 'icon' => 'folder'],
                    ['label' => 'Spam Filters', 'url' => route('mail.spam-filters'), 'icon' => 'shield'],
                    ['label' => 'Encryption', 'url' => route('mail.encryption'), 'icon' => 'lock'],
                    ['label' => 'BoxTrapper', 'url' => route('mail.boxtrapper'), 'icon' => 'box'],
                    ['label' => 'Calendars and Contacts Configuration', 'url' => route('mail.calendars-config'), 'icon' => 'clock'],
                    ['label' => 'Calendars and Contacts Sharing', 'url' => route('mail.calendars-sharing'), 'icon' => 'users'],
                    ['label' => 'Calendars and Contacts Management', 'url' => route('mail.calendars-management'), 'icon' => 'database'],
                    ['label' => 'Email Disk Usage', 'url' => route('mail.email-disk-usage'), 'icon' => 'chart'],
                ],
            ],
            'files' => [
                'title' => 'Files',
                'icon' => 'folder',
                'tools' => [
                    ['label' => 'File manager', 'url' => route('files.index'), 'icon' => 'folder'],
                    ['label' => 'Backups', 'url' => route('backups.index'), 'icon' => 'archive'],
                    ['label' => 'Cron jobs', 'url' => route('cron.index'), 'icon' => 'clock'],
                    ['label' => 'Disk usage', 'url' => route('account.show').'#usage', 'icon' => 'chart'],
                ],
            ],
            'ftp' => [
                'title' => 'FTP',
                'icon' => 'folder',
                'tools' => [
                    ['label' => 'Manage FTP', 'url' => route('ftp.index'), 'icon' => 'folder'],
                    ['label' => 'Add FTP Account', 'url' => route('ftp.add'), 'icon' => 'users'],
                    ['label' => 'FTP Connections', 'url' => route('ftp.connections'), 'icon' => 'server'],
                ],
            ],
            'databases' => [
                'title' => 'Database',
                'icon' => 'database',
                'tools' => [
                    ['label' => 'Databases', 'url' => route('databases.index'), 'icon' => 'database'],
                    ['label' => 'Database Wizard', 'url' => route('databases.wizard'), 'icon' => 'database'],
                    ['label' => 'Remote Database', 'url' => route('databases.remote'), 'icon' => 'server'],
                ],
            ],
            'domains' => [
                'title' => 'Domains',
                'icon' => 'globe',
                'tools' => [
                    ['label' => 'Manage Domains', 'url' => route('domains.index'), 'icon' => 'globe'],
                    ['label' => 'Add Domain', 'url' => route('domains.add'), 'icon' => 'globe'],
                    ['label' => 'Add Addon Domain', 'url' => route('domains.addon'), 'icon' => 'globe'],
                    ['label' => 'Subdomains', 'url' => route('subdomains.index'), 'icon' => 'globe'],
                    ['label' => 'Aliases', 'url' => route('aliases.index'), 'icon' => 'globe'],
                    ['label' => 'Redirects', 'url' => route('redirects.index'), 'icon' => 'globe'],
                    ['label' => 'DNS Zone Settings', 'url' => route('dns.index'), 'icon' => 'server'],
                    ['label' => 'Network Tools', 'url' => route('network-tools.index'), 'icon' => 'server'],
                    ['label' => 'Manage DNSSEC', 'url' => route('dnssec.index'), 'icon' => 'shield'],
                ],
            ],
            'websites' => [
                'title' => 'Websites',
                'icon' => 'document',
                'tools' => [
                    ['label' => 'Websites and HTTPS', 'url' => route('websites.index'), 'icon' => 'globe'],
                    ['label' => 'Git deployment', 'url' => route('git.index'), 'icon' => 'server'],
                    ['label' => 'WordPress', 'url' => route('wordpress.index'), 'icon' => 'document'],
                    ['label' => 'PHP selector', 'url' => route('php-selector.index'), 'icon' => 'document'],
                    ['label' => 'Malware scan and firewall', 'url' => route('websites.index'), 'icon' => 'shield'],
                ],
            ],
            'metrics' => [
                'title' => 'Metrics',
                'icon' => 'chart',
                'tools' => [
                    ['label' => 'Usage limits', 'url' => route('account.show').'#usage', 'icon' => 'chart'],
                    ['label' => 'Usage history', 'url' => route('account.show').'#history', 'icon' => 'list'],
                    ['label' => 'Services', 'url' => route('services.index'), 'icon' => 'server'],
                    ['label' => 'Activity log', 'url' => route('account.activity'), 'icon' => 'list'],
                ],
            ],
        ];

        $webmail = app(WebmailInstaller::class)->url();

        if ($webmail !== '') {
            $sections['email']['tools'][] = [
                'label' => 'Webmail (Roundcube)',
                'url' => $webmail,
                'icon' => 'globe',
                'external' => true,
            ];
        }

        if (is_file((string) config('panel.phpmyadmin_index'))) {
            $sections['databases']['tools'][] = [
                'label' => 'phpMyAdmin',
                'url' => PanelPorts::userUrl(request(), '/phpmyadmin-signon'),
                'icon' => 'database',
                'external' => true,
            ];
        }

        if (auth()->user()?->isReseller()) {
            $sections['reseller'] = [
                'title' => 'Reseller',
                'icon' => 'users',
                'tools' => [
                    ['label' => 'Reseller accounts', 'url' => route('reseller.index'), 'icon' => 'users'],
                ],
            ];
        }

        $sections['account'] = [
            'title' => 'Account',
            'icon' => 'shield',
            'tools' => [
                ['label' => 'Account overview', 'url' => route('account.show'), 'icon' => 'users'],
                ['label' => 'API tokens', 'url' => route('api-tokens.index'), 'icon' => 'lock'],
                ['label' => 'Security', 'url' => route('security.index'), 'icon' => 'shield'],
            ],
        ];

        if (auth()->user()?->isAdmin()) {
            $adminBase = PanelPorts::adminBase(request());
            $sections['administration'] = [
                'title' => 'Administration',
                'icon' => 'lock',
                'tools' => [
                    ['label' => 'Admin panel', 'url' => $adminBase.'/admin', 'icon' => 'lock'],
                    ['label' => 'System packages', 'url' => $adminBase.'/packages', 'icon' => 'box'],
                    ['label' => 'Accounts', 'url' => $adminBase.'/accounts', 'icon' => 'users'],
                    ['label' => 'Users', 'url' => $adminBase.'/users', 'icon' => 'users'],
                    ['label' => 'Activity log', 'url' => $adminBase.'/activity', 'icon' => 'list'],
                ],
            ];
        }

        return array_values($sections);
    }

    private function percent(float $used, float $total): int
    {
        if ($total <= 0) {
            return 0;
        }

        return (int) min(100, round($used / $total * 100));
    }
}
