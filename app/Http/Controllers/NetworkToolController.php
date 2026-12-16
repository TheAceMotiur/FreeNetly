<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\NetworkTools;
use Closure;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class NetworkToolController extends Controller
{
    public function index(): View
    {
        return view('domains.network-tools', [
            'actions' => NetworkTools::ACTIONS,
            'action' => 'dns',
            'host' => '',
            'result' => null,
        ]);
    }

    public function run(Request $request, NetworkTools $tools): View
    {
        $data = $request->validate([
            'action' => ['required', 'string', 'in:'.implode(',', array_keys(NetworkTools::ACTIONS))],
            'host' => ['required', 'string', 'max:253', function (string $attribute, mixed $value, Closure $fail): void {
                if (! NetworkTools::validHost((string) $value)) {
                    $fail('Use a domain name or an IP address, for example example.com or 203.0.113.10.');
                }
            }],
        ]);

        $host = strtolower(trim($data['host']));
        $result = null;

        try {
            $result = $tools->run($data['action'], $host);
        } catch (RuntimeException $exception) {
            report($exception);
            session()->now('error', 'The network check failed: '.$exception->getMessage());
        }

        if ($result !== null) {
            Audit::log('domain.network-tool', 'Ran '.NetworkTools::ACTIONS[$data['action']].' for '.$host);
        }

        return view('domains.network-tools', [
            'actions' => NetworkTools::ACTIONS,
            'action' => $data['action'],
            'host' => $host,
            'result' => $result,
        ]);
    }
}
