<?php

namespace App\Http\Controllers;

use App\Jobs\RunPanelTask;
use App\Models\ManagedDatabase;
use App\Models\PanelTask;
use App\Models\Website;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WordPressController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('wordpress.index', [
            'websites' => Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->orderBy('domain')
                ->get(),
            'tasks' => PanelTask::where('type', 'wordpress')
                ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->latest()
                ->limit(5)
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'title' => ['required', 'string', 'max:200'],
            'email' => ['required', 'string', 'email', 'max:190'],
        ]);

        $website = Website::findOrFail($data['website_id']);
        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);

        $owner = $website->user ?? $user;
        $package = $owner->package;

        if ($package !== null && ManagedDatabase::where('user_id', $owner->id)->count() >= $package->mysql_databases) {
            return back()->with('error', 'The package allows '.$package->mysql_databases.' MySQL databases.');
        }

        $slug = Str::lower(preg_replace('/[^a-z0-9]+/i', '_', $website->domain) ?? 'site');
        $name = 'wp_'.trim(substr($slug, 0, 14), '_').'_'.Str::lower(Str::random(4));
        $name = preg_match('/^[a-z][a-z0-9_]{1,24}$/', $name) === 1 ? $name : 'wp_site_'.Str::lower(Str::random(4));

        $task = PanelTask::create([
            'user_id' => $owner->id,
            'type' => 'wordpress',
            'status' => PanelTask::STATUS_QUEUED,
            'payload' => [
                'website_id' => $website->id,
                'title' => $data['title'],
                'email' => $data['email'],
                'name' => $name,
                'admin_password' => Str::password(16, symbols: false),
            ],
        ]);

        RunPanelTask::dispatch($task->id);

        Audit::log('wordpress.queue', 'Queued WordPress install on '.$website->domain);

        return back()->with('status', 'The WordPress install is queued. This page shows the login when it is done.');
    }
}
