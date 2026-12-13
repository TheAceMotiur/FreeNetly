<?php

namespace App\Http\Controllers;

use App\Models\DnsZone;
use App\Models\Mailbox;
use App\Models\Website;
use App\Services\AccountUsage;
use App\Services\BackupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Small JSON API for scripts and a billing system. A token belongs to one
 * user, and the data is limited to what that user may open in the panel.
 */
class ApiController extends Controller
{
    public function sites(Request $request): JsonResponse
    {
        $user = $request->user();

        $sites = Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get(['domain', 'php_version', 'https', 'created_at']);

        return response()->json(['data' => $sites]);
    }

    public function usage(Request $request, AccountUsage $usage): JsonResponse
    {
        return response()->json(['data' => $usage->summary($request->user())]);
    }

    public function mailboxes(Request $request): JsonResponse
    {
        $user = $request->user();

        $boxes = Mailbox::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('email')
            ->get(['email', 'quota_mb', 'active', 'created_at']);

        return response()->json(['data' => $boxes]);
    }

    public function zones(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $zones = DnsZone::withCount('records')->orderBy('domain')->get(['id', 'domain', 'ip', 'serial']);

        return response()->json(['data' => $zones]);
    }

    public function backup(Request $request, BackupService $backups): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        try {
            $backup = $backups->createFull();
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['message' => 'The backup failed: '.$exception->getMessage()], 422);
        }

        return response()->json([
            'data' => [
                'filename' => $backup->filename,
                'size' => $backup->size,
                'created_at' => $backup->created_at,
            ],
        ], 201);
    }
}
