<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteBackup;
use App\Services\BackupArchive;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Look inside one backup and put one file or folder back.
 */
class BackupArchiveController extends Controller
{
    public function __construct(private readonly BackupArchive $archive) {}

    public function index(Request $request, Website $website, WebsiteBackup $backup): JsonResponse
    {
        $this->guard($request, $website, $backup);

        $search = $request->query('search');

        return response()->json([
            'backup' => $backup->id,
            'entries' => $this->archive->entries($backup, is_string($search) ? $search : null),
        ]);
    }

    public function restore(Request $request, Website $website, WebsiteBackup $backup): RedirectResponse
    {
        $this->guard($request, $website, $backup);

        $data = $request->validate(['path' => ['required', 'string', 'max:500']]);

        try {
            $count = $this->archive->restore($backup, (string) $data['path']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', $count.' file(s) were put back from backup #'.$backup->id.'.');
    }

    private function guard(Request $request, Website $website, WebsiteBackup $backup): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($website->isVisibleTo($user) && (int) $backup->website_id === $website->id, 403);
    }
}
