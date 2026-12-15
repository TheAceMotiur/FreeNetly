<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\PackageCatalog;
use App\Services\PanelHelper;
use App\Services\SystemInfo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class ServiceController extends Controller
{
    public function index(Request $request, SystemInfo $system, PackageCatalog $catalog): View
    {
        return view($request->routeIs('admin.services.*') ? 'admin.services.index' : 'services.index', [
            'services' => $system->services(),
            'whitelist' => (array) config('panel.services'),
            'timezone' => (string) ($system->overview()['timezone'] ?? 'unknown'),
            'timezones' => $catalog->timezones(),
        ]);
    }

    public function timezone(Request $request, PanelHelper $helper): RedirectResponse
    {
        $data = $request->validate([
            'timezone' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z][A-Za-z0-9_+\-]*(\/[A-Za-z0-9_+\-]+)*$/'],
        ]);

        try {
            $helper->run('timezone:set', $data['timezone']);
        } catch (RuntimeException $exception) {
            report($exception);

            return redirect()->route($this->indexRoute($request))
                ->with('error', 'Could not change the timezone: '.$exception->getMessage());
        }

        Audit::log('system.timezone', 'Set the timezone to '.$data['timezone']);

        SystemInfo::forget();

        return redirect()->route($this->indexRoute($request))
            ->with('status', 'The timezone is now '.$data['timezone'].'.');
    }

    public function restart(Request $request, PanelHelper $helper): RedirectResponse
    {
        // A restart stops every site for a moment. Only the server admin may do it.
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'in:'.implode(',', (array) config('panel.services'))],
        ]);

        try {
            $helper->run('service:restart', $data['name']);
        } catch (RuntimeException $exception) {
            report($exception);

            return redirect()->route($this->indexRoute($request))
                ->with('error', "Could not restart {$data['name']}: ".$exception->getMessage());
        }

        Audit::log('service.restart', 'Restarted '.$data['name']);

        SystemInfo::forget();

        return redirect()->route($this->indexRoute($request))->with('status', "The service {$data['name']} was restarted.");
    }

    private function indexRoute(Request $request): string
    {
        return $request->routeIs('admin.services.*') ? 'admin.services.index' : 'services.index';
    }
}
