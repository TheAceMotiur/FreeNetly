<?php

namespace App\Http\Controllers;

use App\Models\SshKey;
use App\Services\SshAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SshKeyController extends Controller
{
    public function __construct(private readonly SshAccess $ssh) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:60'],
            'public_key' => ['required', 'string', 'max:2000'],
        ]);

        try {
            $this->ssh->add($this->currentUser($request), (string) ($data['name'] ?? ''), (string) $data['public_key']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'SSH key saved. A host task adds it to the account home.');
    }

    public function destroy(Request $request, SshKey $key): RedirectResponse
    {
        abort_unless($key->user_id === $this->currentUser($request)->id, 403);

        $this->ssh->remove($key, $this->currentUser($request));

        return back()->with('success', 'SSH key removed. A host task removes it from the host.');
    }

    public function shell(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $this->ssh->toggleShell($this->currentUser($request), (bool) $data['enabled']);

        return back()->with('success', 'Shell access '.($data['enabled'] ? 'enabled' : 'disabled').'.');
    }
}
