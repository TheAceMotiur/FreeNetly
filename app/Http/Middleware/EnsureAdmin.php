<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    /**
     * Areas each staff role can open. Administrators can open everything.
     *
     * @var array<string, list<string>>
     */
    private const AREAS = [
        'support' => [
            'admin.dashboard',
            'admin.tickets.',
            'admin.articles.',
            'admin.announcements.',
            'admin.customers.index',
            'admin.customers.export',
            'admin.customers.impersonate',
            'admin.health.',
            'admin.canned-replies.',
            'admin.search',
            'admin.emails.',
            'admin.status.',
            'admin.monitors.',
        ],
        'billing' => [
            'admin.dashboard',
            'admin.orders.',
            'admin.invoices.',
            'admin.domains.',
            'admin.hosting-accounts.',
            'admin.plans.',
            'admin.addons.',
            'admin.discounts.',
            'admin.coupons.',
            'admin.reports.',
            'admin.renewals.',
            'admin.customers.index',
            'admin.customers.export',
            'admin.customers.impersonate',
            'admin.health.',
            'admin.canned-replies.',
            'admin.search',
            'admin.emails.',
            'admin.refunds.',
            'admin.transfers.',
        ],
    ];

    /**
     * Allow administrators and staff. Guests go to login. Staff only reach
     * the sections for their role.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->guest(route('login'));
        }

        if (! $user->isStaff()) {
            abort(403, 'This area is for administrators only.');
        }

        if ($user->isAdmin()) {
            return $next($request);
        }

        $route = (string) $request->route()?->getName();
        $areas = self::AREAS[$user->roleName()] ?? [];

        foreach ($areas as $prefix) {
            if ($route === $prefix || str_starts_with($route, $prefix)) {
                return $next($request);
            }
        }

        abort(403, 'Your staff role does not allow this page.');
    }
}
