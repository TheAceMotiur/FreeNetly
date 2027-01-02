<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BackupService;
use App\Services\FreeNetlyClient;
use App\Services\PolarClient;
use App\Services\PolarReconcile;
use App\Services\NameSiloClient;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class HealthController extends Controller
{
    public function index(
        PolarClient $polar,
        FreeNetlyClient $freenetly,
        NameSiloClient $namesilo,
        PolarReconcile $reconcile,
        BackupService $backups,
    ): View {
        $checks = [];

        try {
            DB::connection()->getPdo();
            $checks[] = ['name' => 'Database', 'ok' => true, 'detail' => 'Connected ('.config('database.default').').'];
        } catch (Throwable $exception) {
            $checks[] = ['name' => 'Database', 'ok' => false, 'detail' => $exception->getMessage()];
        }

        $writable = is_writable(storage_path('app'));
        $checks[] = ['name' => 'Storage', 'ok' => $writable, 'detail' => $writable ? 'storage/app is writable.' : 'storage/app is not writable. Fix the folder rights.'];

        $mailer = (string) config('mail.default');
        $from = trim((string) config('mail.from.address'));
        $mailOk = $mailer !== '' && $from !== '';
        $mailDetail = 'Mailer: '.$mailer.'. From: '.$from.match ($mailer) {
            'log' => ' The log mailer writes emails to the log file only; switch to PHP Mail in Settings to send real email.',
            'phpmail' => function_exists('mail')
                ? ' Emails go out with the PHP mail() function of the server. Sendmail path: '.(ini_get('sendmail_path') ?: 'not set').'.'
                : ' The PHP mail() function is disabled on this server. Ask your host to enable it, or use SMTP in Settings.',
            default => '',
        };

        if ($mailer === 'phpmail' && ! function_exists('mail')) {
            $mailOk = false;
        }

        try {
            $lastFail = \App\Models\EmailLog::where('status', 'failed')->latest('id')->first();

            if ($lastFail) {
                $mailDetail .= ' Last email error ('.mb_substr((string) $lastFail->error, 0, 200).').';
            }
        } catch (Throwable) {
            // Email log table may not exist yet.
        }

        $checks[] = [
            'name' => 'Email',
            'ok' => $mailOk,
            'detail' => $mailDetail,
        ];

        if ($polar->configured()) {
            try {
                $checks[] = ['name' => 'Polar', 'ok' => true, 'detail' => $polar->testConnection()];
            } catch (Throwable $exception) {
                $checks[] = ['name' => 'Polar', 'ok' => false, 'detail' => $exception->getMessage()];
            }
        } else {
            $checks[] = ['name' => 'Polar', 'ok' => false, 'detail' => 'Not set up. Add the access token in Integrations.'];
        }

        if ($freenetly->configured()) {
            try {
                $accounts = $freenetly->accounts();
                $checks[] = ['name' => 'Hosting panel', 'ok' => true, 'detail' => 'Connected ('.$freenetly->modeLabel().'). '.count($accounts).' account(s) loaded.'];
            } catch (Throwable $exception) {
                $checks[] = ['name' => 'Hosting panel', 'ok' => false, 'detail' => $exception->getMessage()];
            }
        } else {
            $checks[] = ['name' => 'Hosting panel', 'ok' => false, 'detail' => 'Not set up. Add the panel details in Integrations.'];
        }

        foreach (\App\Models\Server::where('is_active', true)->orderBy('priority')->orderBy('id')->get() as $server) {
            $client = \App\Services\FreeNetlyClient::forServer($server);

            if (! $client->configured()) {
                $checks[] = ['name' => 'Server: '.$server->name, 'ok' => false, 'detail' => 'Not configured. Add the panel URL and login on the server in Admin → Servers.'];

                continue;
            }

            try {
                $accounts = $client->accounts();
                $checks[] = ['name' => 'Server: '.$server->name, 'ok' => true, 'detail' => 'Connected ('.$client->modeLabel().'). '.count($accounts).' account(s) loaded. '.$server->quotaLabel().'.'];
            } catch (Throwable $exception) {
                $checks[] = ['name' => 'Server: '.$server->name, 'ok' => false, 'detail' => $exception->getMessage()];
            }
        }

        if ($namesilo->configured()) {
            try {
                $sample = $namesilo->testConnection();
                $status = reset($sample) ?: 'no answer';
                $checks[] = ['name' => 'Domain registrar', 'ok' => true, 'detail' => 'Connected ('.$namesilo->environment().'). Test lookup answered: '.$status.'.'];
            } catch (Throwable $exception) {
                $checks[] = ['name' => 'Domain registrar', 'ok' => false, 'detail' => $exception->getMessage()];
            }
        } else {
            $checks[] = ['name' => 'Domain registrar', 'ok' => false, 'detail' => 'Not set up. Add the NameSilo API key in Integrations.'];
        }

        return view('admin.health.index', [
            'checks' => $checks,
            'pendingPaid' => $reconcile->paidWithPending(false)['invoices'],
            'backups' => $backups->list(),
            'recentErrors' => $this->recentErrors(),
            'polarReady' => $polar->configured() && $polar->webhookReady(),
        ]);
    }

    public function createBackup(BackupService $backups): RedirectResponse
    {
        $name = $backups->create();

        if ($name === null) {
            return back()->with('error', 'The backup could not be created. Check that the PHP zip extension is on and storage/app is writable.');
        }

        Activity::log('backup.created', 'Backup '.$name.' created.');

        return back()->with('status', 'Backup '.$name.' is ready. Download it and keep it in a safe place.');
    }

    public function downloadBackup(string $file, BackupService $backups): StreamedResponse
    {
        $path = $backups->pathFor($file);

        abort_unless($path !== null, 404);

        Activity::log('backup.downloaded', 'Backup '.$file.' downloaded.');

        return response()->download($path, $file, ['Content-Type' => 'application/zip']);
    }

    /**
     * Last few error lines from the Laravel log, newest first.
     *
     * @return list<string>
     */
    private function recentErrors(): array
    {
        $path = storage_path('logs/laravel.log');

        if (! is_file($path)) {
            return [];
        }

        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $errors = [];

        foreach (array_reverse($lines) as $line) {
            if (str_contains($line, '.ERROR:') || str_starts_with($line, 'ERROR:')) {
                $errors[] = Str::limit(trim(preg_replace('/^\[[^\]]+\]\s*/', '', $line) ?? $line), 240);

                if (count($errors) >= 5) {
                    break;
                }
            }
        }

        return $errors;
    }
}
