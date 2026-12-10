<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Services\DnsExtras;
use App\Services\DnsZoneService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Zone templates, AXFR allow list, PTR help and DKIM rollover.
 */
class DnsToolkitController extends Controller
{
    public function __construct(
        private readonly DnsExtras $extras,
        private readonly DnsZoneService $dns,
    ) {}

    public function template(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $data = $request->validate(['template' => ['required', 'in:basic,mail,wordpress']]);

        $count = $this->extras->applyTemplate($this->dns->ensure($website), (string) $data['template']);

        return back()->with($count > 0 ? 'success' : 'error', $count.' record(s) added. Publish the zone to use them.');
    }

    public function axfr(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $data = $request->validate(['ips' => ['nullable', 'string', 'max:500']]);

        try {
            $ips = preg_split('/[\s,]+/', (string) ($data['ips'] ?? '')) ?: [];
            $task = $this->extras->allowAxfr($this->dns->ensure($website), $ips);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'AXFR allow list saved and queued as host task #'.$task->id.'.');
    }

    public function ptr(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);
        $data = $request->validate([
            'ip' => ['required', 'string', 'max:45'],
            'target' => ['required', 'string', 'max:190'],
        ]);

        try {
            $task = $this->extras->setPtr($this->dns->ensure($website), (string) $data['ip'], (string) $data['target']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'The reverse zone file was written and queued as host task #'.$task->id.'.');
    }

    public function rollover(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        try {
            $task = $this->extras->rollover($this->dns->ensure($website));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'New DKIM key made and signing queued as host task #'.$task->id.'.');
    }

    private function authorizeWebsite(Request $request, Website $website): void
    {
        abort_unless($website->isVisibleTo($this->currentUser($request)), 403);
    }
}
