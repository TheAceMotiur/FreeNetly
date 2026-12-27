<?php

namespace App\Http\Controllers;

use App\Models\ApiKey;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApiKeyController extends Controller
{
    public function index(Request $request): View
    {
        return view('api-keys.index', [
            'keys' => $request->user()->apiKeys()->latest('id')->get(),
            'newKey' => session('new_api_key'),
            'newKeyName' => session('new_api_key_name'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
        ], [
            'name.required' => 'Give the key a name, like "Backup script".',
        ]);

        $user = $request->user();

        if ($user->apiKeys()->whereNull('revoked_at')->count() >= 10) {
            return back()->with('error', 'You have 10 active keys. Revoke one before you make a new key.');
        }

        [$key, $plain] = ApiKey::issue($user, trim($data['name']));

        Activity::log('api_key.created', 'API key "'.$key->name.'" created.', ['api_key_id' => $key->id]);

        return redirect()->route('api-keys.index')
            ->with('status', 'New API key created. Copy it now. It is not shown again.')
            ->with('new_api_key', $plain)
            ->with('new_api_key_name', $key->name);
    }

    public function revoke(Request $request, ApiKey $apiKey): RedirectResponse
    {
        abort_unless($apiKey->user_id === $request->user()->id, 403);

        if ($apiKey->revoked_at === null) {
            $apiKey->update(['revoked_at' => now()]);
            Activity::log('api_key.revoked', 'API key "'.$apiKey->name.'" revoked.', ['api_key_id' => $apiKey->id]);
        }

        return back()->with('status', 'API key "'.$apiKey->name.'" is revoked. It no longer works.');
    }
}
