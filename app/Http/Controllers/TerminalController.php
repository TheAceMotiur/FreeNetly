<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\PanelHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    private const HISTORY = 5;

    private const FOLDER_PATTERN = '#^/[A-Za-z0-9._~!$&()*+,;=:@%/-]*$#';

    public function index(Request $request): View
    {
        return view('admin.terminal', [
            'history' => (array) $request->session()->get('terminal.history', []),
            'folder' => (string) $request->session()->get('terminal.folder', '/root'),
            'host' => gethostname() ?: 'server',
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

        $request->session()->put('terminal.history', array_slice($history, 0, self::HISTORY));
    }
}
