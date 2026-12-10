<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Webhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A reseller or administrator adds a webhook URL here. Every event is sent as
 * signed JSON, so the receiver can trust the source.
 */
class WebhookController extends Controller
{
    public const EVENTS = ['account.created', 'account.suspended', 'account.activated', 'account.deleted', 'website.created', 'website.deleted'];

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => Webhook::query()
                ->where('user_id', $this->actor($request)->id)
                ->orderBy('id')
                ->get()
                ->map(fn (Webhook $hook): array => $this->row($hook))
                ->values(),
            'events' => self::EVENTS,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'url' => ['required', 'url', 'max:255'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(self::EVENTS)],
        ]);

        $hook = Webhook::query()->create([
            'user_id' => $this->actor($request)->id,
            'url' => (string) $data['url'],
            'secret' => Str::random(40),
            'events' => $data['events'],
            'active' => true,
        ]);

        return response()->json(['data' => $this->row($hook), 'secret' => $hook->secret], 201);
    }

    public function destroy(Request $request, Webhook $webhook): JsonResponse
    {
        abort_unless($webhook->user_id === $this->actor($request)->id, 404);
        $webhook->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Webhook $hook): array
    {
        return [
            'id' => $hook->id,
            'url' => $hook->url,
            'events' => $hook->events,
            'active' => $hook->active,
            'last_status' => $hook->last_status,
            'last_called_at' => $hook->last_called_at?->toIso8601String(),
        ];
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
