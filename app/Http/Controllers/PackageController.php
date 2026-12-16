<?php

namespace App\Http\Controllers;

use App\Jobs\RunPanelTask;
use App\Models\PanelTask;
use App\Services\Audit;
use App\Services\PackageCatalog;
use App\Services\PanelHelper;
use App\Services\PhpExtensions;
use App\Services\PhpVersions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class PackageController extends Controller
{
    public function index(Request $request, PackageCatalog $catalog): View
    {
        $installed = $catalog->installed();
        $search = (string) $request->query('q', '');

        return view('packages.index', [
            'catalog' => $catalog->all(),
            'installedNames' => array_flip(array_column($installed, 'name')),
            'installed' => $catalog->installed($search),
            'search' => $search,
            'updates' => $catalog->updates(),
            'phpVersions' => PhpVersions::available(),
            'ioncubeVersion' => PhpExtensions::ioncubeVersion(),
            'tasks' => PanelTask::where('type', 'php-setup')->latest()->limit(5)->get(),
        ]);
    }

    /**
     * Queue the PHP versions and ionCube Loader setup. The queue worker runs
     * the apt and download work, so the page returns at once.
     */
    public function setupPhp(Request $request): RedirectResponse
    {
        if (PanelTask::where('type', 'php-setup')
            ->whereIn('status', [PanelTask::STATUS_QUEUED, PanelTask::STATUS_RUNNING])
            ->exists()) {
            return redirect()->route('packages.index')
                ->with('status', 'The PHP setup is already in the queue.');
        }

        $task = PanelTask::create([
            'user_id' => $request->user()?->id,
            'type' => 'php-setup',
            'status' => PanelTask::STATUS_QUEUED,
            'message' => 'Waiting to install the PHP versions and ionCube Loader.',
        ]);

        RunPanelTask::dispatch($task->id);

        Audit::log('package.php-setup', 'Queued the PHP versions and ionCube Loader setup');

        return redirect()->route('packages.index')
            ->with('status', 'The PHP setup is queued. This page shows the result when it is done.');
    }

    public function install(Request $request, PackageCatalog $catalog, PanelHelper $helper): RedirectResponse
    {
        $packages = $this->allowed($request, $catalog);

        if ($packages === []) {
            return back()->with('error', 'Choose at least one package from the list.');
        }

        try {
            $helper->runLong('pkg:install', ...$packages);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The package install failed: '.$exception->getMessage());
        }

        Audit::log('package.install', 'Installed: '.implode(', ', $packages));

        return redirect()->route('packages.index')
            ->with('status', 'Installed: '.implode(', ', $packages).'.');
    }

    public function remove(Request $request, PackageCatalog $catalog, PanelHelper $helper): RedirectResponse
    {
        $packages = $this->allowed($request, $catalog);

        if ($packages === []) {
            return back()->with('error', 'Choose at least one package from the list.');
        }

        try {
            $helper->runLong('pkg:remove', ...$packages);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The removal failed: '.$exception->getMessage());
        }

        Audit::log('package.remove', 'Removed: '.implode(', ', $packages));

        return redirect()->route('packages.index')
            ->with('status', 'Removed: '.implode(', ', $packages).'.');
    }

    public function refresh(PanelHelper $helper): RedirectResponse
    {
        try {
            $helper->runLong('pkg:refresh');
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'Could not refresh the package lists: '.$exception->getMessage());
        }

        Audit::log('package.refresh', 'Refreshed the apt package lists');

        return redirect()->route('packages.index')->with('status', 'The package lists are up to date.');
    }

    public function upgrade(PanelHelper $helper): RedirectResponse
    {
        try {
            $helper->runLong('pkg:upgrade');
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The update failed: '.$exception->getMessage());
        }

        Audit::log('package.upgrade', 'Installed system updates');

        return redirect()->route('packages.index')
            ->with('status', 'The updates are installed. Check the services if a site looks wrong.');
    }

    /**
     * Keep only names that are in the catalog, even if the form sends others.
     *
     * @return list<string>
     */
    private function allowed(Request $request, PackageCatalog $catalog): array
    {
        $request->validate([
            'packages' => ['required', 'array', 'min:1'],
            'packages.*' => ['string', 'distinct', 'max:60'],
        ]);

        $allowed = array_keys($catalog->all());
        $requested = array_map('strval', (array) $request->input('packages', []));

        return array_values(array_intersect($requested, $allowed));
    }
}
