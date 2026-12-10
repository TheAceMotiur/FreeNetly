<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Services\Provisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Multi-server view: roles, worker install and a capacity read.
 */
class ProvisionController extends Controller
{
    public function __construct(private readonly Provisioner $provisioner) {}

    public function index(): Response
    {
        return Inertia::render('admin/Provision', [
            'servers' => $this->provisioner->overview(),
            'roles' => ['web', 'database', 'mail', 'dns', 'backup'],
        ]);
    }

    public function worker(Request $request, Server $server): RedirectResponse
    {
        $task = $this->provisioner->installWorker($server, $this->currentUser($request));

        return back()->with('success', 'Worker install queued on '.$server->hostname.' as task #'.$task->id.'.');
    }

    public function roles(Request $request, Server $server): RedirectResponse
    {
        $data = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'in:web,database,mail,dns,backup'],
        ]);

        $this->provisioner->setRoles($server, (array) $data['roles']);

        return back()->with('success', 'Roles saved for '.$server->name.'.');
    }

    public function ping(Server $server): RedirectResponse
    {
        $this->provisioner->ping($server);

        return back()->with('success', 'Capacity read for '.$server->name.'.');
    }
}
