<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ResourceStatus;
use App\Enums\WebServerEngine;
use App\Http\Controllers\Controller;
use App\Models\DnsRecord;
use App\Models\MailAccount;
use App\Models\SslCertificate;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteBackup;
use App\Services\AccountHome;
use App\Services\AccountLimits;
use App\Services\DnsZoneService;
use App\Services\SslService;
use App\Services\WebsiteBackupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Read and write calls for websites, DNS, mail, certificates and backups.
 * Every call is limited to the accounts the token owner may manage.
 */
class HostingController extends Controller
{
    public function websites(Request $request): JsonResponse
    {
        $rows = Website::query()
            ->visibleTo($this->actor($request))
            ->orderBy('domain')
            ->get()
            ->map(fn (Website $site): array => $this->siteRow($site))
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function website(Request $request, Website $website): JsonResponse
    {
        $this->ensureVisible($request, $website);

        return response()->json(['data' => $this->siteRow($website)]);
    }

    public function storeWebsite(Request $request, AccountLimits $limits, DnsZoneService $dns): JsonResponse
    {
        $actor = $this->actor($request);

        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253', Rule::unique('websites', 'domain')],
            'php_version' => ['nullable', 'string', 'max:8'],
            'document_root' => ['nullable', 'string', 'max:255'],
        ]);

        $limits->ensure($actor, 'websites', 'domain', 'This account reached its website limit.');

        $site = Website::query()->create([
            'user_id' => $actor->id,
            'domain' => strtolower((string) $data['domain']),
            'engine' => WebServerEngine::Apache,
            'document_root' => $data['document_root'] ?? app(AccountHome::class)->documentRoot($actor, strtolower((string) $data['domain'])),
            'php_version' => $data['php_version'] ?? (string) config('panel.php_versions.0', '8.4'),
            'port' => 80,
            'ssl_enabled' => true,
            'force_https' => true,
            'gzip_enabled' => true,
            'autossl' => true,
            'status' => ResourceStatus::Active,
            'owner' => $actor->name,
        ]);

        $dns->ensure($site);

        return response()->json(['data' => $this->siteRow($site)], 201);
    }

    public function destroyWebsite(Request $request, Website $website): JsonResponse
    {
        $this->ensureVisible($request, $website);
        $website->delete();

        return response()->json(null, 204);
    }

    public function dns(Request $request, Website $website, DnsZoneService $dns): JsonResponse
    {
        $this->ensureVisible($request, $website);
        $zone = $dns->ensure($website);

        return response()->json([
            'data' => [
                'domain' => $zone->domain,
                'dnssec' => $zone->dnssec,
                'records' => $zone->records->map(fn (DnsRecord $record): array => [
                    'id' => $record->id,
                    'name' => $record->name,
                    'type' => $record->type,
                    'content' => $record->content,
                    'ttl' => $record->ttl,
                    'priority' => $record->priority,
                ])->values(),
            ],
        ]);
    }

    public function storeDns(Request $request, Website $website, DnsZoneService $dns): JsonResponse
    {
        $this->ensureVisible($request, $website);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:253'],
            'type' => ['required', Rule::in(DnsRecord::TYPES)],
            'content' => ['required', 'string', 'max:2000'],
            'ttl' => ['nullable', 'integer', 'min:60', 'max:86400'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);

        $record = $dns->record($dns->ensure($website), $data);

        return response()->json(['data' => ['id' => $record->id, 'type' => $record->type, 'name' => $record->name]], 201);
    }

    public function destroyDns(Request $request, Website $website, DnsRecord $record): JsonResponse
    {
        $this->ensureVisible($request, $website);
        abort_unless($record->zone?->website_id === $website->id, 404);
        $record->delete();

        return response()->json(null, 204);
    }

    public function mail(Request $request): JsonResponse
    {
        $rows = MailAccount::query()
            ->visibleTo($this->actor($request))
            ->orderBy('email')
            ->get()
            ->map(fn (MailAccount $mailbox): array => [
                'id' => $mailbox->id,
                'email' => $mailbox->email,
                'quota_mb' => $mailbox->quota_mb,
                'forward_to' => $mailbox->forward_to,
                'spam_filter' => $mailbox->spam_filter,
                'status' => $mailbox->status->value,
            ])->values();

        return response()->json(['data' => $rows]);
    }

    public function storeMail(Request $request, AccountLimits $limits): JsonResponse
    {
        $actor = $this->actor($request);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:254', Rule::unique('mail_accounts', 'email')],
            'quota_mb' => ['nullable', 'integer', 'between:0,102400'],
            'password' => ['nullable', 'string', 'min:8', 'max:120'],
            'forward_to' => ['nullable', 'email', 'max:254'],
        ]);

        $limits->ensure($actor, 'mailboxes', 'email', 'This account reached its mailbox limit.');

        $password = (string) ($data['password'] ?? Str::password(18, symbols: true));
        $email = strtolower((string) $data['email']);

        $mailbox = MailAccount::query()->create([
            'user_id' => $actor->id,
            'email' => $email,
            'domain' => Str::afterLast($email, '@'),
            'quota_mb' => (int) ($data['quota_mb'] ?? 1024),
            'password' => $password,
            'forward_to' => $data['forward_to'] ?? null,
            'status' => ResourceStatus::Active,
        ]);

        return response()->json(['data' => ['id' => $mailbox->id, 'email' => $mailbox->email], 'password' => $password], 201);
    }

    public function destroyMail(Request $request, MailAccount $mailAccount): JsonResponse
    {
        abort_unless($mailAccount->isVisibleTo($this->actor($request)), 403);
        $mailAccount->delete();

        return response()->json(null, 204);
    }

    public function ssl(Request $request, Website $website): JsonResponse
    {
        $this->ensureVisible($request, $website);

        $certificate = SslCertificate::query()->where('website_id', $website->id)->first();

        return response()->json(['data' => [
            'domain' => $website->domain,
            'status' => $certificate?->status ?? 'none',
            'issuer' => $certificate?->issuer,
            'expires_at' => $certificate?->expires_at?->toIso8601String(),
            'cert_path' => $certificate?->cert_path,
        ]]);
    }

    public function requestSsl(Request $request, Website $website, SslService $ssl): JsonResponse
    {
        $this->ensureVisible($request, $website);
        $certificate = $ssl->request($website);

        return response()->json(['data' => ['status' => $certificate->status]], 202);
    }

    public function backups(Request $request, Website $website, WebsiteBackupService $backups): JsonResponse
    {
        $this->ensureVisible($request, $website);

        return response()->json(['data' => $backups->forWebsite($website)->map(fn (WebsiteBackup $backup): array => [
            'id' => $backup->id,
            'filename' => $backup->filename,
            'size' => $backup->sizeLabel(),
            'created_at' => $backup->created_at?->toIso8601String(),
        ])->values()]);
    }

    public function storeBackup(Request $request, Website $website, WebsiteBackupService $backups): JsonResponse
    {
        $this->ensureVisible($request, $website);

        try {
            $backup = $backups->create($website, $this->actor($request));
        } catch (ValidationException $exception) {
            return response()->json(['message' => collect($exception->errors())->flatten()->first()], 422);
        }

        return response()->json(['data' => ['id' => $backup->id, 'filename' => $backup->filename]], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function siteRow(Website $site): array
    {
        return [
            'id' => $site->id,
            'domain' => $site->domain,
            'document_root' => $site->document_root,
            'php_version' => $site->php_version,
            'ssl_enabled' => $site->ssl_enabled,
            'autossl' => $site->autossl,
            'status' => $site->status->value,
            'parent_id' => $site->parent_id,
            'backup_frequency' => $site->backup_frequency,
            'created_at' => $site->created_at?->toIso8601String(),
        ];
    }

    private function ensureVisible(Request $request, Website $website): void
    {
        abort_unless($website->isVisibleTo($this->actor($request)), 404, 'No website with that id is yours to manage.');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
