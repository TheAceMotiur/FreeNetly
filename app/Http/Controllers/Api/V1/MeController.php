<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __construct(private readonly AccountService $accounts) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $token = $request->attributes->get('api_token');

        return response()->json([
            'data' => [
                'name' => $user->name,
                'email' => $user->email,
                'username' => $user->username,
                'role' => $user->role->value,
                'clients' => $this->accounts->clientQuota($user),
                'token' => $token instanceof ApiToken ? [
                    'name' => $token->name,
                    'abilities' => $token->abilities,
                    'expires_at' => $token->expires_at?->toIso8601String(),
                ] : null,
                'panel' => [
                    'version' => config('panel.version'),
                    'host' => gethostname() ?: 'localhost',
                ],
            ],
        ]);
    }
}
