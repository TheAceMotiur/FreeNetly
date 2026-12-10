<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Services\WebsiteFileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Archive, search, permissions and trash for one site. These are the file
 * manager jobs a single-file editor cannot do.
 */
class WebsiteFileToolsController extends Controller
{
    public function __construct(private readonly WebsiteFileService $files) {}

    public function compress(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'paths' => ['required', 'array', 'min:1'],
            'paths.*' => ['string', 'max:255'],
            'archive' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $path = $this->files->compress($website, (array) $data['paths'], (string) ($data['archive'] ?? ''));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Archive written to '.$path.'.');
    }

    public function extract(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'archive' => ['required', 'string', 'max:255'],
            'into' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $count = $this->files->extract($website, (string) $data['archive'], (string) ($data['into'] ?? ''));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', $count.' file(s) extracted.');
    }

    public function chmod(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'path' => ['required', 'string', 'max:255'],
            'mode' => ['required', 'string', 'regex:/^0?[0-7]{3}$/'],
        ]);

        try {
            $mode = $this->files->chmod($website, (string) $data['path'], (int) octdec((string) $data['mode']));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Permission set to '.$mode.'.');
    }

    public function search(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);

        try {
            $hits = $this->files->search($website, (string) $request->query('q', ''));
        } catch (ValidationException $exception) {
            return response()->json(['error' => $exception->validator->errors()->first()], 422);
        }

        return response()->json(['results' => $hits]);
    }

    public function trash(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate(['path' => ['required', 'string', 'max:255']]);

        try {
            $name = $this->files->trash($website, (string) $data['path']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Moved to trash as '.$name.'. Restore it from the trash list.');
    }

    public function restoreTrash(Request $request, Website $website, string $name): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        try {
            $restored = $this->files->restoreTrash($website, $name);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', $restored.' was restored.');
    }

    public function downloadZip(Request $request, Website $website): BinaryFileResponse|RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $name = 'download-'.now()->format('Ymd-His').'.zip';

        try {
            $path = $this->files->compress($website, [(string) $request->query('path', '')], $name);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $full = $this->files->root($website).'/'.$path;

        return response()->download($full)->deleteFileAfterSend(true);
    }

    private function authorizeWebsite(Request $request, Website $website): void
    {
        abort_unless($website->isVisibleTo($this->currentUser($request)), 403);
    }
}
