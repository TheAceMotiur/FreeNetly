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
 * The WHM terminal. A server admin types one command and reads the output.
 * The command runs as root through the helper, like the terminal in WHM.
 */
class TerminalController extends Controller
{
    private const HISTORY = 5;

    public function index(Request $request): View
    {
        return view('admin.terminal', [
            'history' => (array) $request->session()->get('terminal.history', []),
            'folder' => (string) $request->session()->get('terminal.folder', '/root'),
        ]);
    }

    public function run(Request $request, PanelHelper $helper): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'command' => ['required', 'string', 'max:4000'],
            'folder' => ['nullable', 'string', 'max:255', 'regex:#^/[A-Za-z0-9._~!$&()*+,;=:@%/-]*$#'],
        ]);

        $folder = trim((string) ($data['folder'] ?? '')) ?: '/root';

        try {
            $output = $helper->runInput($data['command'], 'terminal:run', $folder);
        } catch (RuntimeException $exception) {
            report($exception);

            return redirect()->route('admin.terminal.index')
                ->with('error', 'The command did not run: '.$exception->getMessage())
                ->withInput();
        }

        $history = (array) $request->session()->get('terminal.history', []);
        array_unshift($history, [
            'command' => $data['command'],
            'folder' => $folder,
            'output' => $output,
            'time' => now()->format('Y-m-d H:i:s'),
        ]);

        $request->session()->put('terminal.history', array_slice($history, 0, self::HISTORY));
        $request->session()->put('terminal.folder', $folder);

        Audit::log('terminal.run', 'Ran a command in the WHM terminal: '.Str::limit($data['command'], 200));

        return redirect()->route('admin.terminal.index')->with('status', 'The command finished.');
    }
}
