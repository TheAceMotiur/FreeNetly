<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Website;
use App\Services\WordPressInventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The one screen that lists the WordPress versions of every site.
 */
class WordPressController extends Controller
{
    public function __construct(private readonly WordPressInventory $audit) {}

    public function index(Request $request): JsonResponse|Response
    {
        /** @var User $user */
        $user = $request->user();
        $summary = $this->audit->summary($user);

        if ($request->expectsJson()) {
            return response()->json($summary);
        }

        return Inertia::render('admin/WordPress', [
            'summary' => $summary,
            'sites' => Website::query()
                ->visibleTo($user)
                ->orderBy('domain')
                ->get(['id', 'domain'])
                ->map(fn (Website $site): array => [
                    'id' => $site->id,
                    'domain' => $site->domain,
                ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($request->filled('website')) {
            $site = Website::query()->findOrFail((int) $request->input('website'));

            abort_unless($site->isVisibleTo($user), 403);

            $this->audit->queue($site, $user);

            return back()->with('success', 'The version read of '.$site->domain.' was queued.');
        }

        $result = $this->audit->auditAll();

        return back()->with('success', $result['queued'].' site(s) were queued for a version read.');
    }
}
