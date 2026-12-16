<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * API tokens in the user panel. A token gives a script the same access as
 * the login that made it, and the token belongs to that login only.
 */
class UserApiTokenController extends Controller
{
    public function index(Request $request): View
    {
        return view('account.api-tokens', [
            'tokens' => ApiToken::where('user_id', $request->user()->id)
                ->latest()
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'scopes' => ['nullable', 'in:read,read,write'],
        ]);

        [$token, $plain] = ApiToken::issue($request->user(), $data['name'], $data['scopes'] ?? 'read');

        Audit::log('api.token.create', 'Created API token '.$token->name);

        session()->flash('plain_token', $plain);

        return redirect()->route('api-tokens.index')
            ->with('status', 'The token is ready. Copy it now; the panel shows it only once.');
    }

    public function destroy(Request $request, ApiToken $token): RedirectResponse
    {
        abort_unless($token->user_id === $request->user()->id, 404);

        $name = $token->name;
        $token->delete();

        Audit::log('api.token.delete', 'Removed API token '.$name);

        return redirect()->route('api-tokens.index')->with('status', 'The token '.$name.' is removed.');
    }
}
