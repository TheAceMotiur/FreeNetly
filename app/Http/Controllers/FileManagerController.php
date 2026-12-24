<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Services\AccountUsage;
use App\Services\SiteFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * File manager for the websites of one account.
 *
 * All disk work happens in the root helper. The panel only names a path
 * inside the site, and the helper checks that path again.
 */
class FileManagerController extends Controller
{
    private const NAME_RULE = 'regex:/^[A-Za-z0-9._ -]{1,100}$/';

    private const NAME_PATTERN = '/^[A-Za-z0-9._ -]{1,100}$/';

    private const PREVIEW_BYTES = 5242880;

    private const IMAGE_TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'bmp' => 'image/bmp',
        'ico' => 'image/x-icon',
    ];

    public function pick(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $sites = Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get();

        if ($sites->count() === 1) {
            return redirect()->route('files.browse', $sites->first());
        }

        return view('files.pick', ['sites' => $sites]);
    }

    public function browse(Request $request, Website $website, SiteFiles $files): View|RedirectResponse
    {
        $this->authorizeSite($request, $website);
        $path = $this->path($request->query('path'), false);

        $sort = in_array($request->query('sort'), ['name', 'size', 'modified'], true)
            ? (string) $request->query('sort')
            : 'name';
        $direction = $request->query('dir') === 'desc' ? 'desc' : 'asc';
        $showHidden = $this->showHidden($request);

        $error = null;

        try {
            $items = $files->list($website->domain, $path);

            if (! $showHidden) {
                $items = array_values(array_filter(
                    $items,
                    fn (array $item): bool => ! str_starts_with((string) $item['name'], '.'),
                ));
            }
        } catch (RuntimeException $exception) {
            // Show the error on the page. A redirect would loop, because the
            // page would ask the helper again.
            $items = [];
            $error = $exception->getMessage();
        }

        return view('files.index', [
            'website' => $website,
            'path' => $path,
            'parent' => $this->parent($path),
            'items' => $this->sortItems($items, $sort, $direction),
            'crumbs' => $this->crumbs($path),
            'error' => $error,
            'sort' => $sort,
            'dir' => $direction,
            'showHidden' => $showHidden,
            'imageTypes' => array_keys(self::IMAGE_TYPES),
            'openPath' => null,
            'line' => 0,
            'content' => null,
        ]);
    }

    /**
     * One folder of the file tree, as JSON, for the workspace explorer.
     */
    public function tree(Request $request, Website $website, SiteFiles $files): JsonResponse
    {
        $this->authorizeSite($request, $website);
        $path = $this->path($request->query('path'), false);
        $showHidden = $this->showHidden($request);

        try {
            $items = $files->list($website->domain, $path);
        } catch (RuntimeException $exception) {
            return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
        }

        if (! $showHidden) {
            $items = array_values(array_filter(
                $items,
                fn (array $item): bool => ! str_starts_with((string) $item['name'], '.'),
            ));
        }

        $rows = [];

        foreach ($items as $item) {
            $extension = strtolower(pathinfo((string) $item['name'], PATHINFO_EXTENSION));
            $rows[] = [
                'name' => (string) $item['name'],
                'path' => $this->join($path, (string) $item['name']),
                'is_dir' => (bool) $item['is_dir'],
                'is_link' => (bool) $item['is_link'],
                'size' => (int) $item['size'],
                'modified' => (int) $item['modified'],
                'image' => ! $item['is_dir'] && isset(self::IMAGE_TYPES[$extension]),
            ];
        }

        return response()->json(['ok' => true, 'path' => $path, 'items' => $rows]);
    }

    /**
     * One file, as JSON, for a tab in the workspace editor.
     */
    public function open(Request $request, Website $website, SiteFiles $files): JsonResponse
    {
        $this->authorizeSite($request, $website);
        $path = $this->path($request->query('path'), false);

        if ($path === '') {
            return response()->json(['ok' => false, 'message' => 'Choose a file to open.'], 422);
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (isset(self::IMAGE_TYPES[$extension])) {
            try {
                $bytes = $files->download($website->domain, $path);
            } catch (RuntimeException $exception) {
                return response()->json(['ok' => false, 'message' => $exception->getMessage()], 404);
            }

            if (strlen($bytes) > self::PREVIEW_BYTES) {
                return response()->json([
                    'ok' => false,
                    'message' => 'This image is larger than 5 MB. Download it to look at it.',
                ], 422);
            }

            return response()->json([
                'ok' => true,
                'path' => $path,
                'type' => 'image',
                'mime' => self::IMAGE_TYPES[$extension],
                'data' => base64_encode($bytes),
                'size' => strlen($bytes),
            ]);
        }

        try {
            $content = $files->read($website->domain, $path);
        } catch (RuntimeException $exception) {
            return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
        }

        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $content) === 1 || ! mb_check_encoding($content, 'UTF-8')) {
            return response()->json(['ok' => false, 'message' => 'This file is not text. The editor cannot open it.'], 422);
        }

        return response()->json(['ok' => true, 'path' => $path, 'type' => 'text', 'content' => $content]);
    }

    public function upload(Request $request, Website $website, SiteFiles $files): RedirectResponse|JsonResponse
    {
        $this->authorizeSite($request, $website);

        $request->validate([
            'path' => ['nullable', 'string', 'max:1000'],
            'overwrite' => ['nullable', 'boolean'],
            'files' => ['nullable', 'array', 'max:20'],
            'files.*' => ['file', 'max:32768'],
            'file' => ['nullable', 'file', 'max:32768'],
        ]);

        $uploads = $request->file('files') ?? [];

        if ($request->hasFile('file')) {
            $uploads[] = $request->file('file');
        }

        if ($uploads === []) {
            throw ValidationException::withMessages(['files' => 'Choose at least one file to upload.']);
        }

        $path = $this->path($request->input('path'));
        $total = array_sum(array_map(fn ($upload): int => (int) $upload->getSize(), $uploads));

        if ($problem = $this->diskProblem($request, $total)) {
            return $this->actionError($request, $problem);
        }

        $saved = [];

        foreach ($uploads as $upload) {
            $name = $this->name((string) $upload->getClientOriginalName());
            $target = $this->join($path, $name);

            // A failed read must stop the upload. An empty string would save
            // an empty file and hide the problem.
            $source = $upload->getRealPath();
            $content = $source !== false && is_readable($source) ? file_get_contents($source) : false;

            if ($content === false) {
                return $this->actionError($request, 'The file '.$name.' could not be read from this computer. Try the upload again.');
            }

            try {
                $files->write($website->domain, $target, $content, $request->boolean('overwrite'));
            } catch (RuntimeException $exception) {
                $done = $saved === [] ? '' : ' These files are uploaded: '.implode(', ', $saved).'.';

                return $this->actionError($request, 'The upload of '.$name.' failed: '.$exception->getMessage().$done);
            }

            $saved[] = $name;
        }

        AccountUsage::forget($request->user());

        $message = count($saved) === 1
            ? 'The file '.$saved[0].' is uploaded.'
            : count($saved).' files are uploaded.';

        return $this->actionDone($request, $website, $path, $message, [
            'path' => $path,
            'files' => $saved,
        ]);
    }

    public function newFile(Request $request, Website $website, SiteFiles $files): RedirectResponse|JsonResponse
    {
        $this->authorizeSite($request, $website);

        $request->validate([
            'path' => ['nullable', 'string', 'max:1000'],
            'name' => ['required', 'string', 'max:100', self::NAME_RULE],
        ]);

        $path = $this->path($request->input('path'));
        $name = $this->name((string) $request->input('name'));
        $target = $this->join($path, $name);

        try {
            $files->write($website->domain, $target, '', false);
        } catch (RuntimeException $exception) {
            return $this->actionError($request, 'The file could not be created: '.$exception->getMessage());
        }

        AccountUsage::forget($request->user());
        $message = 'The file '.$name.' is created.';

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message, 'path' => $target, 'parent' => $path]);
        }

        return redirect()->route('files.edit', ['website' => $website, 'path' => $target])
            ->with('status', $message);
    }

    public function folder(Request $request, Website $website, SiteFiles $files): RedirectResponse|JsonResponse
    {
        $this->authorizeSite($request, $website);

        $request->validate([
            'path' => ['nullable', 'string', 'max:1000'],
            'name' => ['required', 'string', 'max:100', self::NAME_RULE],
        ]);

        $path = $this->path($request->input('path'));
        $name = $this->name((string) $request->input('name'));

        try {
            $files->makeFolder($website->domain, $this->join($path, $name));
        } catch (RuntimeException $exception) {
            return $this->actionError($request, 'The folder could not be created: '.$exception->getMessage());
        }

        return $this->actionDone($request, $website, $path, 'The folder '.$name.' is created.', [
            'path' => $this->join($path, $name),
            'parent' => $path,
        ]);
    }

    public function edit(Request $request, Website $website, SiteFiles $files): View|RedirectResponse
    {
        $this->authorizeSite($request, $website);
        $path = $this->path($request->query('path'), false);

        if ($path === '') {
            return redirect()->route('files.browse', $website)->with('error', 'Choose a file to edit.');
        }

        try {
            $content = $files->read($website->domain, $path);
        } catch (RuntimeException $exception) {
            return redirect()->route('files.browse', ['website' => $website, 'path' => $this->parent($path)])
                ->with('error', $exception->getMessage());
        }

        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $content) === 1 || ! mb_check_encoding($content, 'UTF-8')) {
            return redirect()->route('files.browse', ['website' => $website, 'path' => $this->parent($path)])
                ->with('error', 'This file is not text. The editor cannot open it.');
        }

        return view('files.index', [
            'website' => $website,
            'path' => $this->parent($path),
            'parent' => $this->parent($path),
            'items' => [],
            'crumbs' => $this->crumbs($this->parent($path)),
            'error' => null,
            'sort' => 'name',
            'dir' => 'asc',
            'showHidden' => $this->showHidden($request),
            'imageTypes' => array_keys(self::IMAGE_TYPES),
            'openPath' => $path,
            'line' => max(0, (int) $request->query('line')),
            'content' => $content,
        ]);
    }

    public function preview(Request $request, Website $website, SiteFiles $files): View|RedirectResponse
    {
        $this->authorizeSite($request, $website);
        $path = $this->path($request->query('path'), false);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $parent = $this->parent($path);

        if ($path === '' || ! isset(self::IMAGE_TYPES[$extension])) {
            return redirect()->route('files.browse', ['website' => $website, 'path' => $parent])
                ->with('error', 'Only image files (JPG, PNG, GIF, WEBP, BMP, ICO) can be previewed.');
        }

        try {
            $bytes = $files->download($website->domain, $path);
        } catch (RuntimeException $exception) {
            return redirect()->route('files.browse', ['website' => $website, 'path' => $parent])
                ->with('error', $exception->getMessage());
        }

        if (strlen($bytes) > self::PREVIEW_BYTES) {
            return redirect()->route('files.browse', ['website' => $website, 'path' => $parent])
                ->with('error', 'This image is larger than 5 MB. Download it to look at it.');
        }

        return view('files.preview', [
            'website' => $website,
            'path' => $path,
            'parent' => $parent,
            'mime' => self::IMAGE_TYPES[$extension],
            'data' => base64_encode($bytes),
            'size' => strlen($bytes),
        ]);
    }

    public function save(Request $request, Website $website, SiteFiles $files): RedirectResponse|JsonResponse
    {
        $this->authorizeSite($request, $website);

        $request->validate([
            'path' => ['required', 'string', 'max:1000'],
            'content' => ['nullable', 'string', 'max:1048576'],
        ]);

        $path = $this->path($request->input('path'));

        if ($path === '') {
            return redirect()->route('files.browse', $website)->with('error', 'Choose a file to save.');
        }

        if ($problem = $this->diskProblem($request, strlen((string) $request->input('content', '')))) {
            return $this->actionError($request, $problem);
        }

        try {
            $files->write($website->domain, $path, (string) $request->input('content', ''));
        } catch (RuntimeException $exception) {
            return $this->actionError($request, 'The file could not be saved: '.$exception->getMessage());
        }

        AccountUsage::forget($request->user());

        return $this->actionDone($request, $website, $this->parent($path), 'The file '.$path.' is saved.', [
            'path' => $path,
            'parent' => $this->parent($path),
        ]);
    }

    public function delete(Request $request, Website $website, SiteFiles $files): RedirectResponse|JsonResponse
    {
        $this->authorizeSite($request, $website);

        $request->validate([
            'path' => ['required', 'string', 'max:1000'],
        ]);

        $path = $this->path($request->input('path'));

        if ($path === '') {
            return redirect()->route('files.browse', $website)->with('error', 'Choose a file or folder.');
        }

        try {
            $files->delete($website->domain, $path);
        } catch (RuntimeException $exception) {
            return $this->actionError($request, 'The file could not be removed: '.$exception->getMessage());
        }

        AccountUsage::forget($request->user());

        return $this->actionDone($request, $website, $this->parent($path), 'The file or folder is removed.', [
            'path' => $path,
            'parent' => $this->parent($path),
        ]);
    }

    public function rename(Request $request, Website $website, SiteFiles $files): RedirectResponse|JsonResponse
    {
        $this->authorizeSite($request, $website);

        $request->validate([
            'path' => ['required', 'string', 'max:1000'],
            'name' => ['required', 'string', 'max:100', self::NAME_RULE],
        ]);

        $path = $this->path($request->input('path'));
        $name = $this->name((string) $request->input('name'));

        if ($path === '') {
            return redirect()->route('files.browse', $website)->with('error', 'Choose a file or folder.');
        }

        $parent = $this->parent($path);

        if ($name === basename($path)) {
            return $this->actionDone($request, $website, $parent, 'The name is unchanged.', [
                'path' => $path,
                'old' => $path,
                'parent' => $parent,
            ]);
        }

        try {
            $files->rename($website->domain, $path, $this->join($parent, $name));
        } catch (RuntimeException $exception) {
            return $this->actionError($request, 'The name could not be changed: '.$exception->getMessage());
        }

        return $this->actionDone($request, $website, $parent, 'The name is changed to '.$name.'.', [
            'path' => $this->join($parent, $name),
            'old' => $path,
            'parent' => $parent,
        ]);
    }

    public function download(Request $request, Website $website, SiteFiles $files): StreamedResponse
    {
        $this->authorizeSite($request, $website);
        $path = $this->path($request->query('path'), false);
        abort_if($path === '', 404);

        try {
            $chunks = $files->stream($website->domain, $path);
        } catch (RuntimeException $exception) {
            abort(404, $exception->getMessage());
        }

        return response()->streamDownload(function () use ($chunks): void {
            foreach ($chunks as $chunk) {
                echo $chunk;
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            }
        }, basename($path), ['Content-Type' => 'application/octet-stream']);
    }

    public function copy(Request $request, Website $website, SiteFiles $files): RedirectResponse|JsonResponse
    {
        return $this->transfer($request, $website, $files, false);
    }

    public function move(Request $request, Website $website, SiteFiles $files): RedirectResponse|JsonResponse
    {
        return $this->transfer($request, $website, $files, true);
    }

    public function archive(Request $request, Website $website, SiteFiles $files): RedirectResponse|JsonResponse
    {
        $this->authorizeSite($request, $website);

        $request->validate([
            'path' => ['required', 'string', 'max:1000'],
            'name' => ['nullable', 'string', 'max:80'],
        ]);

        $path = $this->path($request->input('path'));
        abort_if($path === '', 422);

        $name = trim((string) $request->input('name')) ?: basename($path).'.zip';

        if (! str_ends_with(strtolower($name), '.zip')) {
            $name .= '.zip';
        }

        if (preg_match('/^[A-Za-z0-9._ -]{1,76}\.zip$/', $name) !== 1) {
            throw ValidationException::withMessages(['name' => 'Use a short name that ends with .zip.']);
        }

        try {
            $files->archive($website->domain, $path, $name);
        } catch (RuntimeException $exception) {
            return $this->actionError($request, 'The archive failed: '.$exception->getMessage());
        }

        AccountUsage::forget($request->user());

        return $this->actionDone($request, $website, $this->parent($path), 'The archive '.$name.' is ready.', [
            'path' => $path,
            'parent' => $this->parent($path),
            'name' => $name,
        ]);
    }

    public function extract(Request $request, Website $website, SiteFiles $files): RedirectResponse|JsonResponse
    {
        $this->authorizeSite($request, $website);

        $request->validate(['path' => ['required', 'string', 'max:1000']]);

        $path = $this->path($request->input('path'));
        abort_if($path === '', 422);

        $folder = $this->join($this->parent($path), preg_replace('/\.zip$/i', '', basename($path)).'-extract');

        try {
            $files->extract($website->domain, $path, $folder);
        } catch (RuntimeException $exception) {
            return $this->actionError($request, 'The archive could not be extracted: '.$exception->getMessage());
        }

        AccountUsage::forget($request->user());

        return $this->actionDone($request, $website, $this->parent($path), 'The archive is extracted into '.$folder.'.', [
            'path' => $path,
            'folder' => $folder,
            'parent' => $this->parent($path),
        ]);
    }

    public function chmod(Request $request, Website $website, SiteFiles $files): RedirectResponse|JsonResponse
    {
        $this->authorizeSite($request, $website);

        $request->validate([
            'path' => ['required', 'string', 'max:1000'],
            'mode' => ['required', 'string', 'regex:/^[0-7]{3,4}$/'],
        ]);

        $path = $this->path($request->input('path'));
        abort_if($path === '', 422);

        try {
            $files->chmod($website->domain, $path, (string) $request->input('mode'));
        } catch (RuntimeException $exception) {
            return $this->actionError($request, 'The permissions were not changed: '.$exception->getMessage());
        }

        return $this->actionDone($request, $website, $this->parent($path), 'The permissions are changed.', [
            'path' => $path,
            'parent' => $this->parent($path),
        ]);
    }

    public function bulk(Request $request, Website $website, SiteFiles $files): RedirectResponse|JsonResponse
    {
        $this->authorizeSite($request, $website);

        $request->validate([
            'action' => ['required', 'string', 'in:delete,move,copy,chmod,zip'],
            'paths' => ['required', 'array', 'min:1', 'max:100'],
            'paths.*' => ['required', 'string', 'max:1000'],
            'path' => ['nullable', 'string', 'max:1000'],
            'folder' => ['nullable', 'string', 'max:1000'],
            'mode' => ['nullable', 'string', 'regex:/^[0-7]{3,4}$/'],
            'name' => ['nullable', 'string', 'max:80'],
        ]);

        $action = (string) $request->input('action');
        $folder = $this->path($request->input('path'), false);
        $paths = [];

        foreach ((array) $request->input('paths', []) as $value) {
            $item = $this->path($value);

            if ($item === '') {
                throw ValidationException::withMessages(['paths' => 'Choose at least one file or folder.']);
            }

            $paths[$item] = true;
        }

        $paths = array_keys($paths);

        if ($paths === []) {
            throw ValidationException::withMessages(['paths' => 'Choose at least one file or folder.']);
        }

        if ($action === 'zip') {
            $name = trim((string) $request->input('name')) ?: 'archive-'.date('Ymd-His').'.zip';

            if (! str_ends_with(strtolower($name), '.zip')) {
                $name .= '.zip';
            }

            if (preg_match('/^[A-Za-z0-9._ -]{1,76}\.zip$/', $name) !== 1) {
                throw ValidationException::withMessages(['name' => 'Use a short name that ends with .zip.']);
            }

            foreach ($paths as $item) {
                if ($this->parent($item) !== $folder) {
                    throw ValidationException::withMessages(['paths' => 'Zip works on items in the open folder.']);
                }
            }

            try {
                $files->archiveMany($website->domain, $folder, $paths, $name);
            } catch (RuntimeException $exception) {
                return $this->actionError($request, 'The archive failed: '.$exception->getMessage());
            }

            AccountUsage::forget($request->user());

            return $this->actionDone($request, $website, $folder, 'The archive '.$name.' is ready.', [
                'folder' => $folder,
                'name' => $name,
                'action' => $action,
            ]);
        }

        $mode = (string) $request->input('mode', '');

        if ($action === 'chmod' && preg_match('/^[0-7]{3,4}$/', $mode) !== 1) {
            throw ValidationException::withMessages(['mode' => 'Choose the permissions, for example 644.']);
        }

        $targetFolder = null;

        if ($action === 'move' || $action === 'copy') {
            $targetFolder = $this->path($request->input('folder'), false);
        }

        $done = 0;
        $failed = [];

        foreach ($paths as $item) {
            try {
                if ($action === 'delete') {
                    $files->delete($website->domain, $item);
                } elseif ($action === 'chmod') {
                    $files->chmod($website->domain, $item, $mode);
                } else {
                    $target = $this->join((string) $targetFolder, basename($item));

                    if ($target === $item) {
                        throw new RuntimeException('The item is already in that folder.');
                    }

                    if ($action === 'move') {
                        $files->rename($website->domain, $item, $target);
                    } else {
                        $files->copy($website->domain, $item, $target);
                    }
                }
                $done++;
            } catch (RuntimeException $exception) {
                $failed[] = basename($item).': '.$exception->getMessage();
            }
        }

        if ($action !== 'chmod' && $done > 0) {
            AccountUsage::forget($request->user());
        }

        if ($failed !== []) {
            return $this->actionError($request, $done.($done === 1 ? ' item is' : ' items are').' done. The rest failed. '.implode(' ', array_slice($failed, 0, 3)));
        }

        $where = $targetFolder === null ? '' : ' to '.($targetFolder === '' ? 'the site root' : $targetFolder);
        $message = match ($action) {
            'delete' => $done === 1 ? '1 item is removed.' : $done.' items are removed.',
            'move' => $done === 1 ? 'The item is moved'.$where.'.' : $done.' items are moved'.$where.'.',
            'copy' => $done === 1 ? 'The item is copied'.$where.'.' : $done.' items are copied'.$where.'.',
            'chmod' => 'The permissions are changed for '.($done === 1 ? '1 item.' : $done.' items.'),
            default => 'The action is done.',
        };

        return $this->actionDone($request, $website, $folder, $message, [
            'folder' => $folder,
            'action' => $action,
        ]);
    }

    public function search(Request $request): View|RedirectResponse
    {
        if (! $request->filled('website')) {
            return redirect()->route('files.index')
                ->with('error', 'Choose a website before you search.');
        }

        $query = trim((string) $request->query('q'));
        $mode = $request->query('mode') === 'content' ? 'content' : 'name';
        $website = Website::findOrFail((int) $request->query('website'));
        $this->authorizeSite($request, $website);

        if ($query === '') {
            return redirect()->route('files.browse', $website);
        }

        if ($mode === 'content') {
            if (mb_strlen($query) < 2 || mb_strlen($query) > 80 || preg_match('/[\x00-\x1F\x7F]/', $query) === 1) {
                return redirect()->route('files.browse', $website)->with('error', 'Use a search text of 2 to 80 characters.');
            }

            try {
                $items = app(SiteFiles::class)->searchContent($website->domain, $query);
            } catch (RuntimeException $exception) {
                return redirect()->route('files.browse', $website)->with('error', $exception->getMessage());
            }

            return view('files.search', [
                'website' => $website,
                'query' => $query,
                'mode' => $mode,
                'items' => $items,
            ]);
        }

        if (strlen($query) > 80 || preg_match('#[/\\\\*?\[\]]#', $query) === 1) {
            return redirect()->route('files.browse', $website)->with('error', 'Use a search text of up to 80 characters without / \\ * ? [ or ].');
        }

        try {
            $items = app(SiteFiles::class)->search($website->domain, $query);
        } catch (RuntimeException $exception) {
            return redirect()->route('files.browse', $website)->with('error', $exception->getMessage());
        }

        return view('files.search', [
            'website' => $website,
            'query' => $query,
            'mode' => $mode,
            'items' => $items,
        ]);
    }

    private function transfer(Request $request, Website $website, SiteFiles $files, bool $move): RedirectResponse|JsonResponse
    {
        $this->authorizeSite($request, $website);

        $request->validate([
            'path' => ['required', 'string', 'max:1000'],
            'folder' => ['nullable', 'string', 'max:1000'],
        ]);

        $path = $this->path($request->input('path'));
        abort_if($path === '', 422);

        $folder = $this->path($request->input('folder'), false);
        $target = $this->join($folder, basename($path));

        if ($target === $path) {
            return $this->actionError($request, 'Choose another folder.');
        }

        try {
            if ($move) {
                $files->rename($website->domain, $path, $target);
            } else {
                $files->copy($website->domain, $path, $target);
            }
        } catch (RuntimeException $exception) {
            return $this->actionError($request, 'The action failed: '.$exception->getMessage());
        }

        AccountUsage::forget($request->user());

        return $this->actionDone(
            $request,
            $website,
            $this->parent($path),
            ($move ? 'Moved ' : 'Copied ').basename($path).' to '.($folder === '' ? 'the site root' : $folder).'.',
            [
                'from' => $path,
                'to' => $target,
                'parent' => $this->parent($path),
                'folder' => $folder,
                'move' => $move,
            ],
        );
    }

    /**
     * @param  list<array{name: string, is_dir: bool, is_link: bool, size: int, modified: int}>  $items
     * @return list<array{name: string, is_dir: bool, is_link: bool, size: int, modified: int}>
     */
    private function sortItems(array $items, string $sort, string $direction): array
    {
        $factor = $direction === 'desc' ? -1 : 1;

        usort($items, function (array $a, array $b) use ($sort, $factor): int {
            if ($a['is_dir'] !== $b['is_dir']) {
                return $a['is_dir'] ? -1 : 1;
            }

            $cmp = match ($sort) {
                'size' => ((int) ($a['size'] ?? 0)) <=> ((int) ($b['size'] ?? 0)),
                'modified' => ((int) ($a['modified'] ?? 0)) <=> ((int) ($b['modified'] ?? 0)),
                default => strcasecmp($a['name'], $b['name']),
            };

            return $cmp !== 0 ? $cmp * $factor : strcasecmp($a['name'], $b['name']);
        });

        return $items;
    }

    /**
     * Refuse a write that would go over the disk limit of the package.
     */
    private function diskProblem(Request $request, int $extra): ?string
    {
        $package = $request->user()->package;

        if ($package === null) {
            return null;
        }

        $usage = app(AccountUsage::class);
        // A fresh value here, so a burst of uploads cannot pass the limit.
        $used = $usage->diskUsedBytes($request->user(), true);

        if ($used + $extra > $package->disk_mb * 1024 * 1024) {
            return 'The disk limit of your package is reached. Remove some files first.';
        }

        return null;
    }

    /**
     * Hidden files, such as .env and .htaccess, show by default. The toggle
     * sends hidden=0 to hide them.
     */
    private function showHidden(Request $request): bool
    {
        return ! $request->has('hidden') || $request->boolean('hidden');
    }

    private function authorizeSite(Request $request, Website $website): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);
    }

    /**
     * A relative path inside the site. "..", empty parts and control
     * characters are refused.
     */
    private function path(mixed $value, bool $throw = true): string
    {
        $path = trim((string) $value);
        $path = trim($path, '/');

        if ($path === '') {
            return '';
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || preg_match('/[\x00-\x1F\x7F]/', $segment) === 1) {
                if ($throw) {
                    throw ValidationException::withMessages(['path' => 'The path is not valid.']);
                }

                return '';
            }
        }

        return $path;
    }

    private function name(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));

        if ($name === '' || $name === '.' || $name === '..' || preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw ValidationException::withMessages(['name' => 'Use letters, numbers, dots, spaces, - and _ only.']);
        }

        return $name;
    }

    private function join(string $folder, string $name): string
    {
        return $folder === '' ? $name : $folder.'/'.$name;
    }

    private function parent(string $path): string
    {
        $position = strrpos($path, '/');

        return $position === false ? '' : substr($path, 0, $position);
    }

    /**
     * @return list<array{name: string, path: string}>
     */
    private function crumbs(string $path): array
    {
        $crumbs = [];
        $walked = '';

        foreach (array_filter(explode('/', $path)) as $segment) {
            $walked = $walked === '' ? $segment : $walked.'/'.$segment;
            $crumbs[] = ['name' => $segment, 'path' => $walked];
        }

        return $crumbs;
    }

    private function actionError(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message], 422);
        }

        return back()->with('error', $message);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function actionDone(Request $request, Website $website, string $folder, string $message, array $extra = []): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message] + $extra);
        }

        return $this->backToFolder($website, $folder, $message);
    }

    private function backToFolder(Website $website, string $path, string $message): RedirectResponse
    {
        return redirect()->route('files.browse', ['website' => $website, 'path' => $path])
            ->with('status', $message);
    }
}
