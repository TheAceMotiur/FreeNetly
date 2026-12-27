<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StatusComponent;
use App\Models\StatusIncident;
use App\Models\StatusIncidentUpdate;
use App\Models\StatusSubscriber;
use App\Support\Activity;
use App\Support\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StatusController extends Controller
{
    public function index(): View
    {
        return view('admin.status.index', [
            'components' => StatusComponent::orderBy('sort_order')->orderBy('id')->get(),
            'incidents' => StatusIncident::with('updates')->latest('id')->limit(25)->get(),
            'subscriberCount' => StatusSubscriber::count(),
            'statuses' => StatusComponent::STATUSES,
            'incidentStatuses' => StatusIncident::STATUSES,
            'severities' => StatusIncident::SEVERITIES,
        ]);
    }

    public function storeComponent(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:190'],
            'status' => ['required', Rule::in(array_keys(StatusComponent::STATUSES))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $base = Str::slug($data['name']) ?: 'service';
        $slug = $base;
        $n = 2;

        while (StatusComponent::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n;
            $n++;
        }

        $component = StatusComponent::create([
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'status' => $data['status'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        Activity::log('status.component_created', 'Status service "'.$component->name.'" added.', ['component_id' => $component->id]);

        return back()->with('status', 'Service "'.$component->name.'" added to the status page.');
    }

    public function updateComponent(Request $request, StatusComponent $component): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:190'],
            'status' => ['required', Rule::in(array_keys(StatusComponent::STATUSES))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $component->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'status' => $data['status'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        Activity::log('status.component_updated', 'Status service "'.$component->name.'" is now '.$component->statusLabel().'.', ['component_id' => $component->id]);

        return back()->with('status', 'Service "'.$component->name.'" updated.');
    }

    public function destroyComponent(StatusComponent $component): RedirectResponse
    {
        $name = $component->name;
        $component->delete();

        return back()->with('status', 'Service "'.$name.'" removed from the status page.');
    }

    public function storeIncident(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'severity' => ['required', Rule::in(array_keys(StatusIncident::SEVERITIES))],
            'status' => ['required', Rule::in(array_keys(StatusIncident::STATUSES))],
            'components' => ['nullable', 'array'],
            'components.*' => ['integer'],
            'started_at' => ['nullable', 'date'],
        ]);

        $ids = StatusComponent::whereIn('id', array_map('intval', (array) ($data['components'] ?? [])))->pluck('id')->all();
        $status = $data['status'];

        $incident = StatusIncident::create([
            'title' => $data['title'],
            'body' => $data['body'],
            'severity' => $data['severity'],
            'status' => $status,
            'components' => $ids,
            'started_at' => ! empty($data['started_at']) ? Carbon::parse($data['started_at']) : now(),
            'resolved_at' => $status === 'resolved' ? now() : null,
        ]);

        $update = $incident->updates()->create([
            'status' => $status,
            'body' => $data['body'],
        ]);

        Activity::log('status.incident_created', 'Status incident "'.$incident->title.'" posted.', ['incident_id' => $incident->id]);

        $sent = $this->notifySubscribers($incident, $update);

        return back()->with('status', 'Incident posted.'.($sent > 0 ? ' '.$sent.' subscriber(s) got an email.' : ''));
    }

    public function addUpdate(Request $request, StatusIncident $incident): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(StatusIncident::STATUSES))],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $update = $incident->updates()->create([
            'status' => $data['status'],
            'body' => $data['body'],
        ]);

        $changes = ['status' => $data['status']];

        if ($data['status'] === 'resolved' && $incident->resolved_at === null) {
            $changes['resolved_at'] = now();
        } elseif ($data['status'] !== 'resolved') {
            $changes['resolved_at'] = null;
        }

        $incident->update($changes);

        Activity::log('status.incident_updated', 'Status incident "'.$incident->title.'" is now '.$incident->statusLabel().'.', ['incident_id' => $incident->id]);

        $sent = $this->notifySubscribers($incident, $update);

        return back()->with('status', 'Update posted.'.($sent > 0 ? ' '.$sent.' subscriber(s) got an email.' : ''));
    }

    private function notifySubscribers(StatusIncident $incident, StatusIncidentUpdate $update): int
    {
        $sent = 0;

        foreach (StatusSubscriber::query()->orderBy('id')->get() as $subscriber) {
            try {
                Notifier::statusUpdate($subscriber, $incident, $update);
                $sent++;
            } catch (\Throwable) {
                // Keep going: one bad address must not stop the rest.
            }
        }

        return $sent;
    }
}
