<?php

namespace App\Support;

use App\Exceptions\IntegrationException;
use App\Models\Domain;
use App\Services\ResellerClubClient;
use Illuminate\Support\Carbon;

/**
 * Refresh saved domain expiry dates and states from the registrar.
 */
class DomainSync
{
    public function __construct(private ResellerClubClient $registrar) {}

    /**
     * @return array{checked: int, updated: int, skipped: int, failed: int, errors: list<string>}
     */
    public function sync(): array
    {
        if (! $this->registrar->configured()) {
            throw new IntegrationException('ResellerClub is not configured. Add the reseller ID and API key in Admin -> Integrations.');
        }

        $result = ['checked' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => []];

        $domains = Domain::whereNotNull('registrar_order_id')
            ->where('registrar_order_id', '!=', '')
            ->where('status', '!=', 'transferred')
            ->orderBy('id')
            ->get();

        foreach ($domains as $domain) {
            $result['checked']++;

            try {
                $details = $this->registrar->domainDetails((string) $domain->registrar_order_id);
            } catch (IntegrationException $exception) {
                $result['failed']++;
                $result['errors'][] = $domain->name.': '.$exception->getMessage();

                continue;
            }

            $changes = $this->changes($domain, $details);
            $domain->forceFill($changes + ['registrar_synced_at' => now()])->save();

            if ($changes === []) {
                $result['skipped']++;
            } else {
                $result['updated']++;
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function changes(Domain $domain, array $details): array
    {
        // A domain that moved out stays transferred.
        if ($domain->status === 'transferred') {
            return [];
        }

        $changes = [];
        $expiry = $details['end-date'] ?? $details['expiry-date'] ?? $details['expiry_date'] ?? null;

        if (is_numeric($expiry) && (int) $expiry > 0) {
            $date = Carbon::createFromTimestamp((int) $expiry, 'UTC')->startOfDay();

            if ($domain->expires_at === null || $domain->expires_at->toDateString() !== $date->toDateString()) {
                $changes['expires_at'] = $date;
            }
        }

        $rawStatus = null;

        foreach (['currentstatus', 'domainstatus', 'status'] as $key) {
            if (isset($details[$key]) && is_string($details[$key]) && trim($details[$key]) !== '') {
                $rawStatus = strtolower(trim($details[$key]));

                break;
            }
        }

        if ($rawStatus !== null && ! in_array($domain->status, ['pending'], true)) {
            $mapped = match (true) {
                str_contains($rawStatus, 'transfer') => 'transferring',
                str_contains($rawStatus, 'suspend'),
                str_contains($rawStatus, 'inactive'),
                str_contains($rawStatus, 'disabl'),
                str_contains($rawStatus, 'expir'),
                str_contains($rawStatus, 'delete') => 'suspended',
                str_contains($rawStatus, 'active') => 'active',
                default => null,
            };

            if ($mapped !== null && $mapped !== $domain->status) {
                $changes['status'] = $mapped;
            }
        }

        return $changes;
    }
}
