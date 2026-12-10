<?php

namespace App\Services;

use App\Models\AntivirusScan;
use App\Models\HostTask;
use App\Models\WordPressAudit;

/**
 * Read the result a finished host task wrote and store it in the panel. The
 * antivirus scan and the WordPress version read both work this way, so the
 * panel shows the answer the host gave instead of a row that stays queued.
 */
class HostResults
{
    public function __construct(
        private readonly Antivirus $antivirus,
        private readonly WordPressInventory $wordpress,
    ) {}

    /**
     * @return array{kind: string, stored: bool, detail: string}
     */
    public function ingest(HostTask $task): array
    {
        if ($task->status !== 'done') {
            return ['kind' => $task->kind, 'stored' => false, 'detail' => 'The task did not finish.'];
        }

        return match ($task->kind) {
            'security' => $this->antivirusResult($task),
            'wordpress' => $this->wordpressResult($task),
            default => ['kind' => $task->kind, 'stored' => false, 'detail' => 'This task has no stored result.'],
        };
    }

    /**
     * @return array{kind: string, stored: bool, detail: string}
     */
    private function antivirusResult(HostTask $task): array
    {
        $path = $this->reportPath((string) $task->command);

        if ($path === null) {
            return ['kind' => 'security', 'stored' => false, 'detail' => 'The task has no scan report path.'];
        }

        $output = is_file($path) ? (string) file_get_contents($path) : (string) $task->output;

        if (trim($output) === '') {
            return ['kind' => 'security', 'stored' => false, 'detail' => 'The scan wrote no report.'];
        }

        $scan = $this->scanFor($task, basename($path));

        if ($scan === null) {
            return ['kind' => 'security', 'stored' => false, 'detail' => 'No queued scan matches this task.'];
        }

        $this->antivirus->record($scan, $output);

        return ['kind' => 'security', 'stored' => true, 'detail' => 'Scan #'.$scan->id.' stored with '.$scan->infected.' infected file(s).'];
    }

    /**
     * @return array{kind: string, stored: bool, detail: string}
     */
    private function wordpressResult(HostTask $task): array
    {
        if (preg_match('#wp-audit/(\d+)\.json#', (string) $task->command, $match) !== 1) {
            return ['kind' => 'wordpress', 'stored' => false, 'detail' => 'The task has no WordPress report path.'];
        }

        $site = $task->website;

        if ($site === null) {
            return ['kind' => 'wordpress', 'stored' => false, 'detail' => 'The task has no website.'];
        }

        $path = storage_path('app/private/wp-audit/'.$match[1].'.json');

        if (! is_file($path)) {
            return ['kind' => 'wordpress', 'stored' => false, 'detail' => 'The version file was not written.'];
        }

        $lines = array_values(array_filter(array_map('trim', file($path, FILE_IGNORE_NEW_LINES) ?: [])));
        $core = $lines[0] ?? null;
        $plugins = json_decode($lines[1] ?? '[]', true);
        $audit = WordPressAudit::query()
            ->where('website_id', $site->id)
            ->where('status', 'queued')
            ->latest('id')
            ->first();

        $record = $this->wordpress->record($site, [
            'core_version' => $core !== null && preg_match('/^\d+(\.\d+)*$/', $core) === 1 ? $core : null,
            'plugins' => is_array($plugins) ? $plugins : [],
        ], $audit);

        return ['kind' => 'wordpress', 'stored' => true, 'detail' => 'Audit #'.$record->id.' stored for '.$site->domain.'.'];
    }

    private function reportPath(string $command): ?string
    {
        if (preg_match('#([^\s\'"=]+antivirus/[^\s\'"]+\.log)#', $command, $match) !== 1) {
            return null;
        }

        return $match[1];
    }

    private function scanFor(HostTask $task, string $report): ?AntivirusScan
    {
        if (preg_match('/^(\d+)-(site|mail)\.log$/', $report, $match) === 1) {
            $column = $match[2] === 'mail' ? 'mail_account_id' : 'website_id';

            return AntivirusScan::query()
                ->where($column, (int) $match[1])
                ->where('status', 'queued')
                ->latest('id')
                ->first();
        }

        if ($task->website_id === null) {
            return null;
        }

        return AntivirusScan::query()
            ->where('website_id', $task->website_id)
            ->where('status', 'queued')
            ->latest('id')
            ->first();
    }
}
