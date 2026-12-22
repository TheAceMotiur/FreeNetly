<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\Firewall;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * WHM page for the firewall and the login bans.
 */
class FirewallController extends Controller
{
    public const PORT_REGEX = '/^[0-9]{1,5}(:[0-9]{1,5})?(\/(tcp|udp))?$/';

    public const JAIL_REGEX = '/^[A-Za-z0-9_-]{1,32}$/';

    public function index(Firewall $firewall): View
    {
        $status = ['ufw' => false, 'active' => false, 'rules' => []];
        $bans = ['installed' => false, 'jails' => []];
        $error = null;

        try {
            $status = $firewall->status();
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }

        try {
            $bans = $firewall->fail2ban();
        } catch (RuntimeException $exception) {
            $error ??= $exception->getMessage();
        }

        return view('admin.firewall.index', [
            'status' => $status,
            'bans' => $bans,
            'error' => $error,
        ]);
    }

    public function allow(Request $request, Firewall $firewall): RedirectResponse
    {
        $data = $request->validate([
            'port' => ['required', 'string', 'max:20', 'regex:'.self::PORT_REGEX],
        ]);

        return $this->run(
            fn () => $firewall->allow($data['port']),
            'firewall.allow',
            'Allowed the port '.$data['port'].'.',
            'The port is open: '.$data['port'].'.',
            route('admin.firewall.index'),
        );
    }

    public function remove(Request $request, Firewall $firewall): RedirectResponse
    {
        $data = $request->validate([
            'port' => ['required', 'string', 'max:20', 'regex:'.self::PORT_REGEX],
        ]);

        return $this->run(
            fn () => $firewall->remove($data['port']),
            'firewall.remove',
            'Removed the firewall rule for '.$data['port'].'.',
            'The rule for '.$data['port'].' is removed.',
            route('admin.firewall.index'),
        );
    }

    public function enable(Firewall $firewall): RedirectResponse
    {
        return $this->run(
            fn () => $firewall->enable(),
            'firewall.enable',
            'Turned the firewall on.',
            'The firewall is on. SSH, the panel ports and the mail ports stay open.',
            route('admin.firewall.index'),
        );
    }

    public function disable(Firewall $firewall): RedirectResponse
    {
        return $this->run(
            fn () => $firewall->disable(),
            'firewall.disable',
            'Turned the firewall off.',
            'The firewall is off.',
            route('admin.firewall.index'),
        );
    }

    public function ban(Request $request, Firewall $firewall): RedirectResponse
    {
        $data = $request->validate([
            'jail' => ['required', 'string', 'max:32', 'regex:'.self::JAIL_REGEX],
            'ip' => ['required', 'string', 'max:15', 'ipv4'],
        ]);

        return $this->run(
            fn () => $firewall->ban($data['jail'], $data['ip']),
            'firewall.ban',
            'Banned '.$data['ip'].' in '.$data['jail'].'.',
            $data['ip'].' is banned.',
            route('admin.firewall.index'),
        );
    }

    public function unban(Request $request, Firewall $firewall): RedirectResponse
    {
        $data = $request->validate([
            'jail' => ['required', 'string', 'max:32', 'regex:'.self::JAIL_REGEX],
            'ip' => ['required', 'string', 'max:15', 'ipv4'],
        ]);

        return $this->run(
            fn () => $firewall->unban($data['jail'], $data['ip']),
            'firewall.unban',
            'Removed the ban of '.$data['ip'].' in '.$data['jail'].'.',
            $data['ip'].' is free again.',
            route('admin.firewall.index'),
        );
    }

    private function run(callable $action, string $event, string $audit, string $done, string $back): RedirectResponse
    {
        try {
            $action();
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The change failed: '.$exception->getMessage());
        }

        Audit::log($event, $audit);

        return redirect()->to($back)->with('status', $done);
    }
}
