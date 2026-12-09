<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AppInstall;
use App\Models\Website;
use App\Services\AppInstaller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WebsiteAppsController extends Controller
{
    public function __construct(private readonly AppInstaller $installer) {}

    public function store(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'app' => ['required', 'string', Rule::in(array_keys((array) config('panel.apps', [])))],
        ]);

        $install = $this->installer->install($website, $this->currentUser($request), (string) $data['app']);

        ActivityLog::record(
            'app.installed',
            $install->app.' was queued for '.$website->domain.'.',
            $website,
            [],
            $this->currentUser($request)->email,
        );

        return back()->with('success', $install->app.' install is queued. A root host runs the command, then the app is ready at the website address.');
    }

    public function destroy(Request $request, Website $website, AppInstall $install): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        abort_unless($install->website_id === $website->id, 404);

        $name = $install->app;
        $this->installer->remove($install);

        ActivityLog::record(
            'app.removed',
            $name.' was removed from '.$website->domain.'.',
            $website,
            [],
            $this->currentUser($request)->email,
        );

        return back()->with('success', $name.' was removed and the database was deleted.');
    }

    private function authorizeWebsite(Request $request, Website $website): void
    {
        abort_unless($website->isVisibleTo($this->currentUser($request)), 403);
    }
}
