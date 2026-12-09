<?php

namespace App\Services;

use App\Models\User;
use App\Models\Webhook;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends a signed JSON copy of an event to every webhook that asks for it.
 * A slow or broken receiver never blocks the panel action.
 */
class WebhookDispatcher
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function dispatch(?User $owner, string $event, array $payload): int
    {
        $hooks = Webhook::query()
            ->where('active', true)
            ->when($owner !== null, fn ($query) => $query->where(
                fn ($inner) => $inner->whereNull('user_id')->orWhere('user_id', $owner->id),
            ), fn ($query) => $query->whereNull('user_id'))
            ->get()
            ->filter(fn (Webhook $hook): bool => $hook->listensTo($event));

        $sent = 0;
        $body = ['event' => $event, 'sent_at' => now()->toIso8601String(), 'data' => $payload];

        foreach ($hooks as $hook) {
            try {
                $response = Http::withHeaders([
                    'X-FreeNetly-Event' => $event,
                    'X-FreeNetly-Signature' => hash_hmac('sha256', (string) json_encode($body), $hook->secret),
                ])->timeout(5)->post($hook->url, $body);

                $hook->update(['last_status' => $response->status(), 'last_called_at' => now()]);
                $sent++;
            } catch (Throwable) {
                $hook->update(['last_called_at' => now()]);
            }
        }

        return $sent;
    }
}
