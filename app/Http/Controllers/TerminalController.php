<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\PanelHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * The WHM terminal. It runs a real shell in tmux as root, so the admin can
 * type commands, use full-screen tools and keep the shell open. The browser
 * draws the screen with xterm.js and reads only the new output bytes.
 */
class TerminalController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        return view('admin.terminal', [
            'host' => gethostname() ?: 'server',
        ]);
    }

    public function start(Request $request, PanelHelper $helper): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        [$cols, $rows] = $this->size($request);

        try {
            $helper->run('terminal:start', (string) $cols, (string) $rows);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['ok' => false, 'error' => $exception->getMessage()], 500);
        }

        Audit::log('terminal.open', 'Opened the WHM terminal');

        return response()->json(['ok' => true]);
    }

    public function output(Request $request, PanelHelper $helper): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'offset' => ['nullable', 'integer', 'min:0', 'max:999999999'],
        ]);

        $offset = (int) ($data['offset'] ?? 0);

        try {
            $raw = trim($helper->runRaw('terminal:output', (string) $offset));
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json([
                'ok' => false,
                'error' => $exception->getMessage(),
                'offset' => $offset,
                'data' => '',
            ]);
        }

        $bytes = base64_decode($raw, true);
        $bytes = $bytes === false ? '' : $bytes;

        return response()->json([
            'ok' => true,
            'offset' => $offset + strlen($bytes),
            'data' => base64_encode($bytes),
        ]);
    }

    public function input(Request $request, PanelHelper $helper): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'hex' => ['required', 'string', 'max:8192', 'regex:/^([0-9a-f]{2} ?)+$/'],
        ]);

        try {
            $helper->runInput(trim($data['hex']), 'terminal:input');
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['ok' => false, 'error' => $exception->getMessage()], 500);
        }

        return response()->json(['ok' => true]);
    }

    public function resize(Request $request, PanelHelper $helper): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        [$cols, $rows] = $this->size($request);

        try {
            $helper->run('terminal:resize', (string) $cols, (string) $rows);
        } catch (RuntimeException $exception) {
            report($exception);
        }

        return response()->json(['ok' => true]);
    }

    public function reset(Request $request, PanelHelper $helper): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        try {
            $helper->run('terminal:reset');
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['ok' => false, 'error' => $exception->getMessage()], 500);
        }

        Audit::log('terminal.reset', 'Started a new root shell in the WHM terminal');

        return response()->json(['ok' => true]);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function size(Request $request): array
    {
        $data = $request->validate([
            'cols' => ['nullable', 'integer', 'min:20', 'max:400'],
            'rows' => ['nullable', 'integer', 'min:5', 'max:200'],
        ]);

        return [(int) ($data['cols'] ?? 120), (int) ($data['rows'] ?? 32)];
    }
}
