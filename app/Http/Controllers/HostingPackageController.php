<?php

namespace App\Http\Controllers;

use App\Models\HostingPackage;
use App\Models\User;
use App\Services\Audit;
use App\Services\PackageFit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
        $data = $this->validated($request);

        $makeDefault = $request->boolean('is_default')
            || ! HostingPackage::where('is_default', true)->exists();

        if ($makeDefault) {
            HostingPackage::where('is_default', true)->update(['is_default' => false]);
        }

        $package = HostingPackage::create($data + [
            'is_default' => $makeDefault,
            'reseller_allowed' => $request->boolean('reseller_allowed'),
        ]);

        Audit::log('package.hosting.create', 'Created hosting package '.$package->name);

        return redirect()->route('hosting-packages.index')
            ->with('status', 'The package '.$package->name.' is ready.');
    }

    public function update(Request $request, HostingPackage $package, PackageFit $fit): RedirectResponse
    {
        $data = $this->validated($request, $package);

        // The new limits must still hold what the accounts already have.
        $draft = new HostingPackage($data);

        foreach (User::where('package_id', $package->id)->orderBy('domain')->get() as $account) {
            if ($problem = $fit->problem($account, $draft)) {
                return back()->with('error', 'The package cannot be smaller than the account '
                    .($account->domain ?: $account->email).' needs. '.$problem);
            }
        }

        $makeDefault = $request->boolean('is_default');

        if (! $makeDefault && $package->is_default && HostingPackage::where('is_default', true)->count() <= 1) {
            return back()->with('error', 'Keep one default package. Make another package the default first.');
        }

        if ($makeDefault) {
            HostingPackage::where('is_default', true)->update(['is_default' => false]);
        }

        $package->update($data + [
            'is_default' => $makeDefault,
            'reseller_allowed' => $request->boolean('reseller_allowed'),
        ]);

        Audit::log('package.hosting.update', 'Changed hosting package '.$package->name);

        return redirect()->route('hosting-packages.index')
            ->with('status', 'The package '.$package->name.' is saved.');
    }

    public function destroy(HostingPackage $package): RedirectResponse
    {
        if (User::where('package_id', $package->id)->exists()) {
            return back()->with('error', 'The package '.$package->name.' is in use. Move its accounts to another package first.');
        }

        if (HostingPackage::count() <= 1) {
            return back()->with('error', 'Keep the last package. Add another package before you remove this one.');
        }

        $name = $package->name;

        if ($package->is_default) {
            HostingPackage::where('id', '!=', $package->id)->orderBy('name')->first()?->update(['is_default' => true]);
        }

        $package->delete();

        Audit::log('package.hosting.delete', 'Deleted hosting package '.$name);

        return redirect()->route('hosting-packages.index')
            ->with('status', 'The package '.$name.' is removed.');
    }

    public function makeDefault(HostingPackage $package): RedirectResponse
    {
        HostingPackage::where('is_default', true)->update(['is_default' => false]);
        $package->update(['is_default' => true]);

        Audit::log('package.hosting.default', 'Made '.$package->name.' the default package');

        return redirect()->route('hosting-packages.index')
            ->with('status', 'The package '.$package->name.' is now the default.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?HostingPackage $package = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('hosting_packages', 'name')->ignore($package?->id)],
            'disk_mb' => ['required', 'integer', 'min:100', 'max:1048576'],
            'bandwidth_mb' => ['required', 'integer', 'min:1024', 'max:1048576'],
            'ftp_accounts' => ['required', 'integer', 'min:0', 'max:1000'],
            'mysql_databases' => ['required', 'integer', 'min:0', 'max:1000'],
            'addon_domains' => ['required', 'integer', 'min:0', 'max:1000'],
            'parked_domains' => ['required', 'integer', 'min:0', 'max:1000'],
            'mailboxes' => ['required', 'integer', 'min:0', 'max:1000'],
            'mail_aliases' => ['required', 'integer', 'min:0', 'max:1000'],
            'backups' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);
    }
}
