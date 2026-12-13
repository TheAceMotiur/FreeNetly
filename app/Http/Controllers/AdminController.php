<?php

namespace App\Http\Controllers;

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
                'title' => 'Administration',
                'icon' => 'lock',
                'tools' => [
                    ['label' => 'Accounts', 'url' => route('accounts.index'), 'icon' => 'users'],
                    ['label' => 'Hosting packages', 'url' => route('hosting-packages.index'), 'icon' => 'box'],
                    ['label' => 'System packages', 'url' => route('packages.index'), 'icon' => 'box'],
                    ['label' => 'Services', 'url' => route('admin.services.index'), 'icon' => 'server'],
                    ['label' => 'Backups', 'url' => route('admin.backups.index'), 'icon' => 'archive'],
                    ['label' => 'Cron jobs', 'url' => route('admin.cron.index'), 'icon' => 'clock'],
                    ['label' => 'DNS zones', 'url' => route('admin.dns.index'), 'icon' => 'server'],
                    ['label' => 'E-mail', 'url' => route('admin.mail.index'), 'icon' => 'document'],
                    ['label' => 'Mail delivery', 'url' => route('admin.mail-delivery.index'), 'icon' => 'globe'],
                    ['label' => 'Panel update', 'url' => route('panel-update.index'), 'icon' => 'server'],
                    ['label' => 'Users', 'url' => route('users.index'), 'icon' => 'users'],
                    ['label' => 'Administrator security', 'url' => route('admin.security.index'), 'icon' => 'shield'],
                    ['label' => 'Firewall and bans', 'url' => route('admin.firewall.index'), 'icon' => 'shield'],
                    ['label' => 'Panel certificate', 'url' => route('admin.certificate.index'), 'icon' => 'lock'],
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
        ]);
    }
}
