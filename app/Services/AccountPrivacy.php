<?php

namespace App\Services;

use App\Models\DatabaseInstance;
use App\Models\FtpAccount;
use App\Models\Invoice;
use App\Models\MailAccount;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * The two data requests one account can make: a copy of everything the panel
 * holds, and a full erase. The copy leaves secrets out; the erase queues the
 * host cleanup and then removes the rows.
 */
class AccountPrivacy
{
    public function __construct(private readonly Auditor $audit) {}

    /**
     * @return array{path: string, bytes: int, counts: array<string, int>}
     */
    public function export(User $user): array
    {
        $websites = Website::query()->where('user_id', $user->id)->get();
        $databases = DatabaseInstance::query()->where('user_id', $user->id)->get();
        $mailboxes = MailAccount::query()->where('user_id', $user->id)->get();
        $ftp = FtpAccount::query()->where('user_id', $user->id)->get();

        $data = [
            'generated_at' => now()->toIso8601String(),
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'username' => $user->username,
                'company' => $user->company_name,
                'plan' => $user->plan?->name,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'websites' => $websites->map(fn (Website $site): array => [
                'domain' => $site->domain,
                'document_root' => $site->document_root,
                'php_version' => $site->php_version,
                'engine' => $site->engine->value,
                'status' => $site->status->value,
            ])->values()->all(),
            'databases' => $databases->map(fn (DatabaseInstance $database): array => [
                'name' => $database->name,
                'username' => $database->username,
                'engine' => $database->engine->value,
            ])->values()->all(),
            'mailboxes' => $mailboxes->map(fn (MailAccount $mailbox): array => [
                'email' => $mailbox->email,
                'quota_mb' => $mailbox->quota_mb,
                'status' => $mailbox->status->value,
            ])->values()->all(),
            'ftp' => $ftp->pluck('username')->all(),
            'invoices' => Invoice::query()->where('user_id', $user->id)->get()->map(fn (Invoice $invoice): array => [
                'number' => $invoice->number,
                'amount_cents' => $invoice->amount_cents,
                'status' => $invoice->status,
            ])->values()->all(),
        ];

        $directory = storage_path('app/private/exports');

        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $path = $directory.'/'.$user->id.'-'.now()->format('Ymd-His').'.json';
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');

        $this->audit->record($user, 'account.export', $user, ['file' => basename($path)]);

        return [
            'path' => $path,
            'bytes' => (int) (filesize($path) ?: 0),
            'counts' => [
                'websites' => $websites->count(),
                'databases' => $databases->count(),
                'mailboxes' => $mailboxes->count(),
                'ftp' => $ftp->count(),
            ],
        ];
    }

    public function exportPath(User $user, string $file): string
    {
        $file = basename($file);
        $path = storage_path('app/private/exports/'.$file);

        if (! is_file($path) || ! str_starts_with($file, $user->id.'-')) {
            throw ValidationException::withMessages(['file' => 'This export is not on the server.']);
        }

        return $path;
    }

    /**
     * @return array{queued: int, rows: array<string, int>}
     */
    public function erase(User $actor, User $target): array
    {
        if (! $actor->isAdmin() || $actor->is($target)) {
            throw ValidationException::withMessages(['account' => 'Only an administrator can erase another account.']);
        }

        $roots = Website::query()->where('user_id', $target->id)->pluck('document_root')->all();
        $rows = [
            'websites' => Website::query()->where('user_id', $target->id)->count(),
            'databases' => DatabaseInstance::query()->where('user_id', $target->id)->count(),
            'mailboxes' => MailAccount::query()->where('user_id', $target->id)->count(),
            'ftp' => FtpAccount::query()->where('user_id', $target->id)->count(),
        ];

        $commands = [];

        foreach ($roots as $root) {
            $commands[] = 'rm -rf '.escapeshellarg(rtrim((string) $root, '/'));
        }

        if ($commands !== []) {
            app(HostTaskService::class)->queue($actor, 'privacy', 'Erase the files of '.$target->email, $commands);
        }

        $email = $target->email;

        Website::query()->where('user_id', $target->id)->get()->each(function (Website $site): void {
            File::deleteDirectory(storage_path('app/private/sites/'.$site->domain));
            File::deleteDirectory(storage_path('app/private/backups/'.$site->id));
        });

        $target->websites()->delete();
        $target->databases()->delete();
        $target->mailAccounts()->delete();
        $target->ftpAccounts()->delete();
        $target->apiTokens()->delete();
        Invoice::query()->where('user_id', $target->id)->delete();
        $target->delete();

        $this->audit->record($actor, 'account.erased', null, ['email' => $email, 'rows' => $rows]);

        return ['queued' => count($commands), 'rows' => $rows];
    }
}
