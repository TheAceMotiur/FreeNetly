<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Website;
use App\Services\WebsiteFileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class WebsiteFilesController extends Controller
{
    public function __construct(private readonly WebsiteFileService $files) {}

    public function write(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'path' => ['required', 'string', 'max:500'],
            'content' => ['nullable', 'string', 'max:2000000'],
        ]);

        $path = $this->files->write($website, $data['path'], (string) ($data['content'] ?? ''));

        $this->log($request, 'files.write', $path.' was saved on '.$website->domain.'.', $website);

        return back()->with('success', $path.' was saved.');
    }

    public function upload(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $max = (int) config('panel.files.max_upload_mb', 20);

        $request->validate([
            'file' => ['required', 'file', 'max:'.$max * 1024],
            'directory' => ['nullable', 'string', 'max:400'],
        ]);

        $path = $this->files->upload($website, (string) $request->input('directory', ''), $request->file('file'));

        $this->log($request, 'files.upload', $path.' was uploaded to '.$website->domain.'.', $website);

        return back()->with('success', $path.' was uploaded.');
    }

    public function mkdir(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'path' => ['required', 'string', 'max:400'],
        ]);

        $this->files->mkdir($website, $data['path']);

        return back()->with('success', 'Folder created.');
    }

    public function destroy(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'path' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->files->delete($website, $data['path']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $this->log($request, 'files.delete', $data['path'].' was deleted from '.$website->domain.'.', $website);

        return back()->with('success', $data['path'].' was deleted.');
    }

    public function rename(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $data = $request->validate([
            'from' => ['required', 'string', 'max:500'],
            'to' => ['required', 'string', 'max:500'],
        ]);

        $path = $this->files->rename($website, $data['from'], $data['to']);

        return back()->with('success', 'Moved to '.$path.'.');
    }

    private function authorizeWebsite(Request $request, Website $website): void
    {
        abort_unless($website->isVisibleTo($this->currentUser($request)), 403);
    }

    private function log(Request $request, string $action, string $description, Website $website): void
    {
        $user = $this->currentUser($request);

        ActivityLog::record($action, $description, $website, [], $user->email, $user->id);
    }
}
