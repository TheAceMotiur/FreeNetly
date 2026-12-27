<?php

namespace App\Http\Controllers;

use App\Models\StatusComponent;
use App\Models\StatusIncident;
use App\Models\StatusSubscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StatusController extends Controller
{
    public function index(): View
    {
        $components = StatusComponent::orderBy('sort_order')->orderBy('id')->get();
        $active = StatusIncident::with('updates')->where('status', '!=', 'resolved')->latest('id')->get();
        $past = StatusIncident::with('updates')->where('status', 'resolved')->latest('resolved_at')->limit(10)->get();

        $overall = 'operational';

        if ($components->contains('status', 'outage')) {
            $overall = 'outage';
        } elseif ($components->contains(fn ($component) => in_array($component->status, ['degraded', 'maintenance'], true))) {
            $overall = 'degraded';
        } elseif ($components->isEmpty() && $active->isNotEmpty()) {
            $overall = 'degraded';
        }

        $headlines = [
            'operational' => 'All systems work as expected.',
            'degraded' => 'Some services have a problem or maintenance.',
            'outage' => 'A major service is down. We are working on it.',
        ];

        return view('status.index', [
            'components' => $components,
            'active' => $active,
            'past' => $past,
            'overall' => $overall,
            'headline' => $headlines[$overall],
        ]);
    }

    public function subscribe(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
        ], [
            'email.required' => 'Enter your email address to get status emails.',
            'email.email' => 'Enter a valid email address.',
        ]);

        $email = strtolower(trim($data['email']));

        StatusSubscriber::firstOrCreate(['email' => $email]);

        return redirect()->route('status.index')->with('status', 'You are subscribed. We email you when we post an incident or an update.');
    }

    public function unsubscribe(string $token): RedirectResponse
    {
        $subscriber = StatusSubscriber::where('token', $token)->first();

        if ($subscriber) {
            $subscriber->delete();

            return redirect()->route('status.index')->with('status', 'You are unsubscribed. You get no more status emails.');
        }

        return redirect()->route('status.index')->with('error', 'This unsubscribe link is not valid.');
    }
}
