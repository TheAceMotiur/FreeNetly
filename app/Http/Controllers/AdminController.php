<?php

namespace App\Http\Controllers;

use App\Models\DnsZone;
use App\Models\Mailbox;
use App\Models\User;
use App\Services\DiskQuota;
use App\Services\PanelPorts;
use App\Services\SystemInfo;
use App\Services\WebmailInstaller;
use Illuminate\View\View;
use Throwable;

class AdminController extends Controller
{
    public function index(SystemInfo $system, WebmailInstaller $webmail, DiskQuota $quota): View
    {
        $quotaActive = false;

        try {
            $quotaActive = (bool) ($quota->status()['active'] ?? false);
        } catch (Throwable) {
            $quotaActive = false;
        }

        $overview = $system->overview();
        $services = $system->services();
        $webmailUrl = $webmail->url();
        $sections = [
            [
                'title' => 'Accounts',
                'icon' => 'users',
                'tools' => [
                    ['label' => 'Accounts', 'url' => route('accounts.index'), 'icon' => 'users'],
                    ['label' => 'Resellers', 'url' => route('resellers.index'), 'icon' => 'users'],
                    ['label' => 'Panel users', 'url' => route('users.index'), 'icon' => 'users'],
                    ['label' => 'Hosting packages', 'url' => route('hosting-packages.index'), 'icon' => 'box'],
                ],
            ],
            [
                'title' => 'Domains and e-mail',
                'icon' => 'globe',
                'tools' => [
                    ['label' => 'DNS zones', 'url' => route('admin.dns.index'), 'icon' => 'server'],
                    ['label' => 'E-mail', 'url' => route('admin.mail.index'), 'icon' => 'mail'],
                    ['label' => 'Mail delivery', 'url' => route('admin.mail-delivery.index'), 'icon' => 'globe'],
                    $webmailUrl !== ''
                        ? ['label' => 'Webmail (Roundcube)', 'url' => $webmailUrl, 'icon' => 'mail', 'external' => true]
                        : ['label' => 'Webmail (Roundcube)', 'url' => route('admin.mail-delivery.index').'#webmail', 'icon' => 'mail'],
                ],
            ],
            [
                'title' => 'E-mail tools',
                'icon' => 'mail',
                'tools' => [
                    ['label' => 'Email Accounts', 'url' => route('admin.mail.index'), 'icon' => 'mail'],
                    ['label' => 'Forwarders', 'url' => route('admin.mail.forwarders'), 'icon' => 'users'],
                    ['label' => 'Email Routing', 'url' => route('admin.mail.routing'), 'icon' => 'server'],
                    ['label' => 'Autoresponders', 'url' => route('admin.mail.autoresponders'), 'icon' => 'mail'],
                    ['label' => 'Default Address', 'url' => route('admin.mail.default-address'), 'icon' => 'mail'],
                    ['label' => 'Mailing Lists', 'url' => route('admin.mail.lists'), 'icon' => 'list'],
                    ['label' => 'Track Delivery', 'url' => route('admin.mail.track-delivery'), 'icon' => 'chart'],
                    ['label' => 'Global Email Filters', 'url' => route('admin.mail.global-filters'), 'icon' => 'shield'],
                    ['label' => 'Email Filters', 'url' => route('admin.mail.email-filters'), 'icon' => 'shield'],
                    ['label' => 'Email Deliverability', 'url' => route('admin.mail.deliverability'), 'icon' => 'globe'],
                    ['label' => 'Address Importer', 'url' => route('admin.mail.address-importer'), 'icon' => 'folder'],
                    ['label' => 'Spam Filters', 'url' => route('admin.mail.spam-filters'), 'icon' => 'shield'],
                    ['label' => 'Encryption', 'url' => route('admin.mail.encryption'), 'icon' => 'lock'],
                    ['label' => 'BoxTrapper', 'url' => route('admin.mail.boxtrapper'), 'icon' => 'box'],
                    ['label' => 'Calendars and Contacts Configuration', 'url' => route('admin.mail.calendars-config'), 'icon' => 'clock'],
                    ['label' => 'Calendars and Contacts Sharing', 'url' => route('admin.mail.calendars-sharing'), 'icon' => 'users'],
                    ['label' => 'Calendars and Contacts Management', 'url' => route('admin.mail.calendars-management'), 'icon' => 'database'],
                    ['label' => 'Email Disk Usage', 'url' => route('admin.mail.email-disk-usage'), 'icon' => 'chart'],
                ],
            ],
            [
                'title' => 'Database',
                'icon' => 'database',
                'tools' => [
                    ['label' => 'Databases', 'url' => route('admin.databases.index'), 'icon' => 'database'],
                    ['label' => 'Database Wizard', 'url' => route('admin.databases.wizard'), 'icon' => 'database'],
                    ['label' => 'Remote Database', 'url' => route('admin.databases.remote'), 'icon' => 'server'],
                ],
            ],
            [
                'title' => 'Server',
                'icon' => 'server',
                'tools' => [
                    ['label' => 'Services', 'url' => route('admin.services.index'), 'icon' => 'server'],
                    ['label' => 'Terminal', 'url' => route('admin.terminal.index'), 'icon' => 'document'],
                    ['label' => 'PHP selector', 'url' => route('admin.php-selector.index'), 'icon' => 'document'],
                    ['label' => 'Backups', 'url' => route('admin.backups.index'), 'icon' => 'archive'],
                    ['label' => 'Cron jobs', 'url' => route('admin.cron.index'), 'icon' => 'clock'],
                    ['label' => 'Software packages', 'url' => route('packages.index'), 'icon' => 'box'],
                ],
            ],
            [
                'title' => 'Security',
                'icon' => 'shield',
                'tools' => [
                    ['label' => 'Administrator security', 'url' => route('admin.security.index'), 'icon' => 'shield'],
                    ['label' => 'Firewall and bans', 'url' => route('admin.firewall.index'), 'icon' => 'shield'],
                    ['label' => 'SSL / HTTPS', 'url' => route('admin.ssl.index'), 'icon' => 'lock'],
                    ['label' => 'Panel certificate', 'url' => route('admin.certificate.index'), 'icon' => 'lock'],
                    ['label' => 'API tokens', 'url' => route('admin.api.index'), 'icon' => 'lock'],
                ],
            ],
            [
                'title' => 'Maintenance',
                'icon' => 'list',
                'tools' => [
                    ['label' => 'Panel update', 'url' => route('panel-update.index'), 'icon' => 'server'],
                    ['label' => 'Slow tasks', 'url' => route('admin.tasks.index'), 'icon' => 'list'],
                    ['label' => 'Activity log', 'url' => route('activity.index'), 'icon' => 'list'],
                    ['label' => 'Panel log', 'url' => route('admin.logs'), 'icon' => 'document'],
                ],
            ],
        ];

        if (is_file((string) config('panel.phpmyadmin_index'))) {
            $sections[3]['tools'][] = [
                'label' => 'phpMyAdmin',
                'url' => PanelPorts::adminBase(request()).'/phpmyadmin-signon',
                'icon' => 'database',
                'external' => true,
            ];
        }

        $servicesRunning = count(array_filter($services, fn (array $service): bool => $service['active']));
        $accountCount = User::whereNotNull('domain')->count();
        $resellerCount = User::where('is_reseller', true)->count();
        $resellerAccounts = User::whereNotNull('reseller_id')->count();
        $dnsCount = DnsZone::count();
        $mailboxCount = Mailbox::count();

        return view('admin.index', [
            'sections' => $sections,
            'system' => $overview,
            'services' => $services,
            'servicesRunning' => $servicesRunning,
            'alerts' => cache('panel.alerts', ['checked_at' => null, 'items' => []]),
            'webmail' => $webmailUrl,
            'stats' => [
                ['label' => 'Accounts', 'value' => (string) $accountCount],
                ['label' => 'Resellers', 'value' => (string) $resellerCount],
                ['label' => 'Managed accounts', 'value' => (string) $resellerAccounts],
                ['label' => 'DNS zones', 'value' => (string) $dnsCount],
                ['label' => 'Mailboxes', 'value' => (string) $mailboxCount],
                ['label' => 'Webmail', 'value' => $webmailUrl !== '' ? 'Configured' : 'Not set'],
            ],
            'accountCount' => $accountCount,
            'resellerCount' => $resellerCount,
            'resellerAccounts' => $resellerAccounts,
            'dnsCount' => $dnsCount,
            'mailboxCount' => $mailboxCount,
            'quotaActive' => $quotaActive,
        ]);
    }
}
