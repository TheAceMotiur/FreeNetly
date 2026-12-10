<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockedIp;
use App\Models\LoginEvent;
use App\Services\SecurityGuard;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SecurityController extends Controller
{
    public function index(SecurityGuard $guard): Response
    {
        return Inertia::render('admin/Security', [
            'blocked' => $guard->blocked()->map(fn (BlockedIp $block): array => [
                'id' => $block->id,
                'ip' => $block->ip,
                'attempts' => $block->attempts,
                'active' => $block->isActive(),
                'until' => $block->blocked_until?->format('M j, Y H:i'),
                'reason' => $block->reason,
            ])->values(),
            'failures' => LoginEvent::query()
                ->where('successful', false)
                ->latest('id')
                ->take(25)
                ->get()
                ->map(fn (LoginEvent $event): array => [
                    'id' => $event->id,
                    'email' => $event->email,
                    'ip' => $event->ip_address,
                    'at' => $event->created_at?->format('M j, Y H:i'),
                ])->values(),
            'policy' => [
                'max_attempts' => (int) config('panel.security.max_attempts', 5),
                'block_minutes' => (int) config('panel.security.block_minutes', 15),
                'min_password' => (int) config('panel.security.min_password', 8),
                'force_admin_2fa' => (bool) config('panel.security.force_admin_2fa', false),
            ],
        ]);
    }

    public function unblock(BlockedIp $blocked): RedirectResponse
    {
        $ip = $blocked->ip;
        $blocked->delete();

        return back()->with('success', 'The address '.$ip.' is no longer blocked.');
    }
}
