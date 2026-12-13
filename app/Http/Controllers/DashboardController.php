<?php

namespace App\Http\Controllers;

use App\Models\ManagedDatabase;
use App\Models\Website;
use App\Services\PanelPorts;
use App\Services\SystemInfo;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(SystemInfo $system): View|RedirectResponse
    {
        if (config('panel.enforce_ports') && PanelPorts::isAdminPort(request())) {
            return auth()->user()?->isAdmin()
                ? redirect()->away(PanelPorts::adminUrl(request(), '/admin'))
                : redirect()->away(PanelPorts::userUrl(request(), '/'));
        }

        $overview = $system->overview();
        $diskUsed = max(0, (float) $overview['disk_total'] - (float) $overview['disk_free']);
        $user = auth()->user();

        return view('dashboard', [
            'system' => $overview,
            'services' => $system->services(),
            'websiteCount' => Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))->count(),
            'databaseCount' => ManagedDatabase::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))->count(),
            'memoryPercent' => $this->percent((float) $overview['memory_used'], (float) $overview['memory_total']),
            'diskPercent' => $this->percent($diskUsed, (float) $overview['disk_total']),
            'diskUsed' => $diskUsed,
            'sections' => $this->sections(),
            'alerts' => cache('panel.alerts', ['checked_at' => null, 'items' => []]),
        ]);
    }

    /**
     * @return list<array{title: string, icon: string, tools: list<array{label: string, url: string, icon: string, external?: bool}>}>
     */
    private function sections(): array
    {
        $tools = [
            [
                'title' => 'Websites',
                'icon' => 'globe',
                'tools' => [
                    ['label' => 'Manage websites', 'url' => route('websites.index'), 'icon' => 'globe'],
                    ['label' => 'File manager', 'url' => route('files.index'), 'icon' => 'document'],
                    ['label' => 'WordPress', 'url' => route('wordpress.index'), 'icon' => 'document'],
                ],
            ],
            [
                'title' => 'Databases',
                'icon' => 'database',
                'tools' => [
                    ['label' => 'Manage databases', 'url' => route('databases.index'), 'icon' => 'database'],
                ],
            ],
            [
                'title' => 'Backups',
                'icon' => 'archive',
                'tools' => [
                    ['label' => 'Backup files', 'url' => route('backups.index'), 'icon' => 'archive'],
                    ['label' => 'Cron jobs', 'url' => route('cron.index'), 'icon' => 'clock'],
                ],
            ],
            [
                'title' => 'System',
                'icon' => 'server',
                'tools' => [
                    ['label' => 'Services', 'url' => route('services.index'), 'icon' => 'server'],
                ],
            ],
            [
                'title' => 'Account',
                'icon' => 'shield',
                'tools' => [
                    ['label' => 'Account overview', 'url' => route('account.show'), 'icon' => 'users'],
                    ['label' => 'FTP accounts', 'url' => route('ftp.index'), 'icon' => 'users'],
                    ['label' => 'Parked domains', 'url' => route('parked.index'), 'icon' => 'globe'],
                    ['label' => 'Security', 'url' => route('security.index'), 'icon' => 'shield'],
                ],
            ],
        ];

        if (is_file((string) config('panel.phpmyadmin_index'))) {
            $tools[1]['tools'][] = [
                'label' => 'phpMyAdmin',
                'url' => PanelPorts::userUrl(request(), '/phpmyadmin-signon'),
                'icon' => 'database',
                'external' => true,
            ];
        }

        if (auth()->user()?->isAdmin()) {
            $adminBase = PanelPorts::adminBase(request());
            $tools[3]['tools'][] = ['label' => 'System packages', 'url' => $adminBase.'/packages', 'icon' => 'box'];
            $tools[4]['tools'][] = ['label' => 'Accounts', 'url' => $adminBase.'/accounts', 'icon' => 'users'];
            $tools[4]['tools'][] = ['label' => 'Users', 'url' => $adminBase.'/users', 'icon' => 'users'];
            $tools[4]['tools'][] = ['label' => 'Admin panel', 'url' => $adminBase.'/admin', 'icon' => 'lock'];
            $tools[4]['tools'][] = ['label' => 'Activity log', 'url' => $adminBase.'/activity', 'icon' => 'list'];
        }

        return $tools;
    }

    private function percent(float $used, float $total): int
    {
        if ($total <= 0) {
            return 0;
        }

        return (int) min(100, round($used / $total * 100));
    }
}
