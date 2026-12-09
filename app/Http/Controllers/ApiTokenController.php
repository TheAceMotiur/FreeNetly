<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ApiToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ApiTokenController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->currentUser($request);

        return Inertia::render('api-tokens/Index', [
            'tokens' => $user->apiTokens()
                ->latest('id')
                ->get()
                ->map(fn (ApiToken $token): array => [
                    'id' => $token->id,
                    'name' => $token->name,
                    'abilities' => $token->abilities,
                    'allowedIps' => $token->allowed_ips ?? [],
                    'lastUsed' => $token->last_used_at?->diffForHumans(),
                    'expiresAt' => $token->expires_at?->format('M j, Y'),
                    'createdAt' => $token->created_at?->format('M j, Y'),
                ])->values(),
            'abilities' => $this->availableAbilities($request),
            'newToken' => $request->session()->get('new_token'),
            'canUseWhm' => $user->canCreateClients(),
            'canDownloadModule' => $user->isAdmin(),
            'whmcs' => [
                'endpoint' => url('/json-api'),
                'host' => $request->getHost(),
                'port' => $request->getPort() ?: ($request->isSecure() ? 443 : 80),
                'secure' => $request->isSecure(),
                'username' => $user->isAdmin() ? 'root' : (string) $user->username,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->currentUser($request);

        if ($user->apiTokens()->count() >= 10) {
            return back()->with('error', 'This account has 10 tokens, the maximum. Remove one first.');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['string', Rule::in($this->availableAbilities($request))],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'ips' => ['nullable', 'string', 'max:1000'],
        ]);

        $ips = preg_split('/[\s,]+/', trim((string) ($data['ips'] ?? ''))) ?: [];
        $ips = array_values(array_filter($ips, static fn (string $ip): bool => $ip !== ''));

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP) === false && ! $this->isCidr($ip)) {
                return back()->with('error', $ip.' is not an IP address or an IPv4 range such as 203.0.113.0/24.');
            }
        }

        $result = ApiToken::issue(
            $user,
            $data['name'],
            $data['abilities'],
            $request->filled('days') ? now()->addDays((int) $data['days']) : null,
            $ips,
        );

        ActivityLog::record(
            'token.created',
            $user->email.' created the API token '.$result['token']->name.'.',
            null,
            ['abilities' => $result['token']->abilities],
            $user->email,
            $user->id,
        );

        return back()
            ->with('new_token', $result['plain'])
            ->with('success', 'The token '.$data['name'].' was created. Copy it now, it is shown once.');
    }

    public function destroy(Request $request, ApiToken $token): RedirectResponse
    {
        $user = $this->currentUser($request);

        abort_unless($token->user_id === $user->id, 404);

        $name = $token->name;
        $token->delete();

        ActivityLog::record(
            'token.deleted',
            $user->email.' removed the API token '.$name.'.',
            null,
            ['name' => $name],
            $user->email,
            $user->id,
        );

        return back()->with('success', 'The token '.$name.' was removed.');
    }

    /**
     * A client account may only read its own account. A reseller and an
     * administrator may also write accounts and use the WHM-compatible calls.
     *
     * @return array<int, string>
     */
    private function availableAbilities(Request $request): array
    {
        $user = $this->currentUser($request);

        return $user->canCreateClients()
            ? ApiToken::ABILITIES
            : [ApiToken::READ_ACCOUNTS];
    }

    private function isCidr(string $value): bool
    {
        if (preg_match('/^([0-9.]+)\/(\d{1,2})$/', $value, $matches) !== 1) {
            return false;
        }

        return filter_var($matches[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            && (int) $matches[2] >= 0
            && (int) $matches[2] <= 32;
    }
}
