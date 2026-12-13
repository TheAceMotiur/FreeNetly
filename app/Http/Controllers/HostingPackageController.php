<?php

namespace App\Http\Controllers;

use App\Models\HostingPackage;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HostingPackageController extends Controller
{
    public function index(): View
    {
        return view('hosting-packages.index', [
            'packages' => HostingPackage::orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', 'unique:hosting_packages,name'],
            'disk_mb' => ['required', 'integer', 'min:100', 'max:1048576'],
            'bandwidth_mb' => ['required', 'integer', 'min:1024', 'max:1048576'],
            'ftp_accounts' => ['required', 'integer', 'min:0', 'max:1000'],
            'mysql_databases' => ['required', 'integer', 'min:0', 'max:1000'],
            'addon_domains' => ['required', 'integer', 'min:0', 'max:1000'],
            'parked_domains' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);

        $makeDefault = $request->boolean('is_default');

        if ($makeDefault) {
            HostingPackage::where('is_default', true)->update(['is_default' => false]);
        }

        $package = HostingPackage::create($data + ['is_default' => $makeDefault]);

        Audit::log('package.hosting.create', 'Created hosting package '.$package->name);

        return redirect()->route('hosting-packages.index')
            ->with('status', 'The package '.$package->name.' is ready.');
    }

    public function makeDefault(HostingPackage $package): RedirectResponse
    {
        HostingPackage::where('is_default', true)->update(['is_default' => false]);
        $package->update(['is_default' => true]);

        Audit::log('package.hosting.default', 'Made '.$package->name.' the default package');

        return redirect()->route('hosting-packages.index')
            ->with('status', 'The package '.$package->name.' is now the default.');
    }
}
