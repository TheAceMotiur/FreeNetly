<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Monitor;
use App\Models\StatusComponent;
use App\Support\Activity;
use App\Support\UptimeChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MonitorController extends Controller
{
    public function index(): View
    {
        $monitors = Monitor::with(['component', 'incident'])->orderBy('name')->get();

        return view('admin.monitors.index', [
            'monitors' => $monitors,
            'components' => StatusComponent::orderBy('sort_order')->orderBy('id')->get(),
            'stats' => [
                'up' => $monitors->where('status', 'up')->count(),
                'down' => $monitors->where('status', 'down')->count(),
                'unknown' => $monitors->where('status', 'unknown')->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $monitor = Monitor::create([
            'name' => $data['name'],
            'url' => $data['url'],
            'component_id' => $data['component_id'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'status' => 'unknown',
        ]);

        Activity::log('monitor.created', 'Uptime monitor "'.$monitor->name.'" added for '.$monitor->url.'.', ['monitor_id' => $monitor->id]);

        return back()->with('status', 'Monitor "'.$monitor->name.'" added. It is checked every five minutes, or press Check now.');
    }

    public function update(Request $request, Monitor $monitor): RedirectResponse
    {
        $data = $this->validated($request);

        $changes = [
            'name' => $data['name'],
            'url' => $data['url'],
            'component_id' => $data['component_id'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ];

        if ($monitor->url !== $data['url']) {
            // A new address needs fresh results.
            $changes['status'] = 'unknown';
            $changes['consecutive_failures'] = 0;
            $changes['last_checked_at'] = null;
            $changes['last_status_code'] = null;
            $changes['last_error'] = null;
            $changes['last_response_ms'] = null;
        }

        $monitor->update($changes);
        Activity::log('monitor.updated', 'Uptime monitor "'.$monitor->name.'" saved.', ['monitor_id' => $monitor->id]);

        return back()->with('status', 'Monitor "'.$monitor->name.'" saved.');
    }

    public function destroy(Monitor $monitor): RedirectResponse
    {
        $name = $monitor->name;
        $monitor->delete();
        Activity::log('monitor.deleted', 'Uptime monitor "'.$name.'" deleted.');

        return back()->with('status', 'Monitor "'.$name.'" deleted. Its past incidents stay on the status page.');
    }

    public function check(Monitor $monitor, UptimeChecker $checker): RedirectResponse
    {
        $result = $checker->run($monitor);

        $message = 'Checked "'.$monitor->name.'": '.($result['ok'] ? 'up' : 'down').'.';

        if ($result['opened']) {
            $message .= ' An incident is open on the status page and subscribers got an email.';
        } elseif ($result['resolved']) {
            $message .= ' The incident is resolved and subscribers got an email.';
        }

        return back()->with($result['ok'] ? 'status' : 'error', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'url:http,https', 'max:500'],
            'component_id' => ['nullable', 'integer', 'exists:status_components,id'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Give the monitor a name, like "Main website".',
            'url.required' => 'Add the address to check, like https://freenetly.com.',
            'url.url' => 'Use a full address that starts with http:// or https://.',
        ]);
    }
}
