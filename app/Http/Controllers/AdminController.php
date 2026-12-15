<?php

namespace App\Http\Controllers;

use App\Models\DnsZone;
use App\Models\Mailbox;
use App\Models\User;
use App\Services\PanelPorts;
use App\Services\SystemInfo;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(SystemInfo $system): View
    {
        $overview = $system->overview();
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
                    ['label' => 'E-mail', 'url' => route('admin.mail.index'), 'icon' => 'document'],
                    ['label' => 'Mail delivery', 'url' => route('admin.mail-delivery.index'), 'icon' => 'globe'],
                ],
            ],
            [
                'title' => 'Server',
                'icon' => 'server',
                'tools' => [
                    ['label' => 'Services', 'url' => route('admin.services.index'), 'icon' => 'server'],
                    ['label' => 'PHP selector', 'url' => PanelPorts::userUrl(request(), '/php'), 'icon' => 'document'],
                    ['label' => 'Backups', 'url' => route('admin.backups.index'), 'icon' => 'archive'],
                    ['label' => 'Cron jobs', 'url' => route('admin.cron.index'), 'icon' => 'clock'],
                    ['label' => 'System packages', 'url' => route('packages.index'), 'icon' => 'box'],
                ],
            ],
            [
                'title' => 'System',
                'icon' => 'shield',
                'tools' => [
                    ['label' => 'Administrator security', 'url' => route('admin.security.index'), 'icon' => 'shield'],
                    ['label' => 'Firewall and bans', 'url' => route('admin.firewall.index'), 'icon' => 'shield'],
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
            $sections[] = [
                'title' => 'Tools',
                'icon' => 'database',
                'tools' => [
                    [
                        'label' => 'phpMyAdmin',
                        'url' => PanelPorts::userUrl(request(), '/phpmyadmin-signon'),
                        'icon' => 'database',
                        'external' => true,
                    ],
                ],
            ];
        }

        return view('admin.index', [
            'sections' => $sections,
            'system' => $overview,
            'services' => $system->services(),
            'alerts' => cache('panel.alerts', ['checked_at' => null, 'items' => []]),
            'accountCount' => User::whereNotNull('domain')->count(),
            'resellerCount' => User::where('is_reseller', true)->count(),
            'resellerAccounts' => User::whereNotNull('reseller_id')->count(),
            'dnsCount' => DnsZone::count(),
            'mailboxCount' => Mailbox::count(),
        ]);
    }
}
