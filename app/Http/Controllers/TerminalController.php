<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\PanelHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

/**
 * The WHM terminal. A server admin types one command and reads the output,
 * in a console that looks like a shell.
 * The command runs as root through the helper, like the terminal in WHM.
 */
class TerminalController extends Controller
{
    private const HISTORY = 50;

    private const MAX_OUTPUT_BYTES = 400000;

    private const FOLDER_PATTERN = '#^/[A-Za-z0-9._~!$&()*+,;=:@%/-]*$#';

    private const NAME_PATTERN = '#^[A-Za-z0-9._@+-]*$#';

    public function index(Request $request): View
    {
        return view('admin.terminal', [
            'history' => (array) $request->session()->get('terminal.history', []),
            'folder' => (string) $request->session()->get('terminal.folder', '/root'),
            'host' => gethostname() ?: 'server',
        ]);
    }

    /**
     * List the folders that match the typed cd path, for Tab completion.
     */
    public function complete(Request $request, PanelHelper $helper): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'token' => ['nullable', 'string', 'max:255'],
            'folder' => ['nullable', 'string', 'max:255', 'regex:'.self::FOLDER_PATTERN],
        ]);

        $folder = trim((string) ($data['folder'] ?? '')) ?: '/root';
        $token = (string) ($data['token'] ?? '');
        $slash = strrpos($token, '/');

        if ($slash === false) {
            $dirPart = '';
            $prefix = $token;
            $dir = $folder;
        } else {
            $dirPart = substr($token, 0, $slash + 1);
            $prefix = substr($token, $slash + 1);
            $dir = $this->resolveFolder($folder, $dirPart);
        }

        if ($dir === null || ! preg_match(self::NAME_PATTERN, $prefix)) {
            return response()->json(['matches' => []]);
        }

        try {
            $output = $helper->run('terminal:complete', $dir, $prefix);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['matches' => []]);
        }

        $matches = [];

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $name = trim($line);

            if ($name === '' || str_contains($name, '/')) {
                continue;
            }

            $matches[] = $dirPart.$name;
        }

        return response()->json(['matches' => array_values(array_unique($matches))]);
    }

    /**
     * The text of the terminal screen, as a download.
     */
    public function download(Request $request): Response
    {
        abort_unless($request->user()->isAdmin(), 403);

        $history = array_reverse((array) $request->session()->get('terminal.history', []));
        $host = gethostname() ?: 'server';
        $lines = [];

        foreach ($history as $entry) {
            $lines[] = 'root@'.$host.':'.$entry['folder'].'# '.$entry['command'];

            if (($entry['output'] ?? '') !== '') {
                $lines[] = (string) $entry['output'];
            }
        }

        $text = $lines === [] ? '' : implode("\n", $lines)."\n";
        $name = 'terminal-'.now()->format('Y-m-d-His').'.txt';

        return response($text, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    public function run(Request $request, PanelHelper $helper): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'command' => ['required', 'string', 'max:4000'],
            'folder' => ['nullable', 'string', 'max:255', 'regex:'.self::FOLDER_PATTERN],
        ]);

        $command = trim($data['command']);
        $folder = trim((string) ($data['folder'] ?? '')) ?: '/root';

        if ($command === 'clear') {
            $request->session()->forget('terminal.history');

            return redirect()->route('admin.terminal.index');
        }

        if (preg_match('/^cd(?:\s+(.*))?$/', $command, $match)) {
            return $this->changeFolder($request, $folder, trim((string) ($match[1] ?? '')));
        }

        try {
            $output = $helper->runInput($command, 'terminal:run', $folder);
        } catch (RuntimeException $exception) {
            report($exception);

            $this->pushHistory($request, $folder, $command, 'Error: '.$exception->getMessage(), true);

            return redirect()->route('admin.terminal.index');
        }

        $this->pushHistory($request, $folder, $command, $output, false);
        $request->session()->put('terminal.folder', $folder);

        Audit::log('terminal.run', 'Ran a command in the WHM terminal: '.Str::limit($command, 200));

        return redirect()->route('admin.terminal.index');
    }

    private function changeFolder(Request $request, string $folder, string $target): RedirectResponse
    {
        $next = $this->resolveFolder($folder, $target);

        if ($next === null || ! @is_dir($next)) {
            $request->session()->put('terminal.folder', $folder);
            $this->pushHistory($request, $folder, 'cd'.($target === '' ? '' : ' '.$target), 'cd: '.($target === '' ? '~' : $target).': No such folder.', true);

            return redirect()->route('admin.terminal.index');
        }

        $request->session()->put('terminal.folder', $next);
        $this->pushHistory($request, $next, 'cd'.($target === '' ? '' : ' '.$target), '', false);

        Audit::log('terminal.run', 'Changed the WHM terminal folder to '.$next);

        return redirect()->route('admin.terminal.index');
    }

    /**
     * Turn a cd target into an absolute, clean folder path.
     * This only reads text. No shell runs here.
     */
    private function resolveFolder(string $current, string $target): ?string
    {
        if ($target === '' || $target === '~' || $target === '~root') {
            $path = '/root';
        } elseif (str_starts_with($target, '~/')) {
            $path = '/root/'.substr($target, 2);
        } elseif (str_starts_with($target, '/')) {
            $path = $target;
        } else {
            $path = rtrim($current, '/').'/'.$target;
        }

        if (! preg_match(self::FOLDER_PATTERN, $path)) {
            return null;
        }

        $parts = [];

        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }

            if ($part === '..') {
                array_pop($parts);

                continue;
            }

            $parts[] = $part;
        }

        return '/'.implode('/', $parts);
    }

    private function pushHistory(Request $request, string $folder, string $command, string $output, bool $error): void
    {
        $history = (array) $request->session()->get('terminal.history', []);

        array_unshift($history, [
            'command' => $command,
            'folder' => $folder,
            'output' => $output,
            'error' => $error,
            'time' => now()->format('Y-m-d H:i:s'),
        ]);

        $history = array_slice($history, 0, self::HISTORY);

        // Keep the session row small: drop the oldest output first.
        $bytes = 0;

        foreach ($history as $entry) {
            $bytes += strlen((string) ($entry['output'] ?? ''));
        }

        while (count($history) > 1 && $bytes > self::MAX_OUTPUT_BYTES) {
            $removed = array_pop($history);
            $bytes -= strlen((string) ($removed['output'] ?? ''));
        }

        $request->session()->put('terminal.history', $history);
    }
}
