<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\WhmcsBridge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The signed WHMCS bridge. The billing system signs the raw body, so no panel
 * session and no bearer token is needed.
 */
class WhmcsController extends Controller
{
    public function handle(Request $request, string $action, WhmcsBridge $bridge): JsonResponse
    {
        $body = $request->getContent();

        try {
            $bridge->verify($body, $request->header('X-Whmcs-Signature'), $request->header('X-Whmcs-Timestamp'));
        } catch (ValidationException $exception) {
            return response()->json(['message' => $exception->validator->errors()->first()], 401);
        }

        $payload = json_decode($body, true);

        if (! is_array($payload)) {
            return response()->json(['message' => 'Send a JSON object.'], 422);
        }

        $actor = User::query()->where('role', 'admin')->orderBy('id')->first();

        if (! $actor instanceof User) {
            return response()->json(['message' => 'The panel has no administrator account.'], 422);
        }

        try {
            return response()->json($bridge->handle($action, $payload, $actor));
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => $exception->validator->errors()->first(),
                'errors' => $exception->errors(),
            ], 422);
        }
    }
}
