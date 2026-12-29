<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use App\Models\DomainTld;
use App\Support\DomainPricing;

/**
 * Import every extension that NameSilo sells, with sale prices that cover the
 * registrar cost, Polar card fees and the configured profit.
 */
class DomainTldImporter
{
    /**
     * @return array{imported: int, removed: int, highlights: int}
     */
    public function import(NameSiloClient $client): array
    {
        if (! $client->configured()) {
            throw new IntegrationException('Connect NameSilo first. Add the API key in Admin → Integrations.');
        }

        $prices = $client->tldPrices();

        if ($prices === []) {
            throw new IntegrationException('NameSilo returned no TLD prices. Check the API key and environment.');
        }

        $highlightOrder = array_values(array_map(
            fn (mixed $tld): string => strtolower(trim((string) $tld)),
            (array) config('domains.highlight_tlds', [])
        ));

        $now = now();
        $kept = [];
        $highlights = 0;

        foreach ($prices as $tld => $costs) {
            $tld = strtolower(trim((string) $tld));
            $registration = (float) $costs['registration'];
            $renewal = (float) ($costs['renewal'] ?? $registration);
            $transfer = (float) ($costs['transfer'] ?? $registration);
            $isHighlight = in_array($tld, $highlightOrder, true);
            $order = array_search($tld, $highlightOrder, true);

            DomainTld::updateOrCreate(['tld' => $tld], [
                'registration_cost' => round($registration, 2),
                'renewal_cost' => round($renewal, 2),
                'transfer_cost' => round($transfer, 2),
                'price' => DomainPricing::salePrice($registration),
                'renewal_price' => DomainPricing::salePrice($renewal),
                'transfer_price' => DomainPricing::salePrice($transfer),
                'label' => DomainPricing::labelFor($tld),
                'is_highlight' => $isHighlight,
                'sort_order' => $isHighlight ? (int) $order : 1000,
                'imported_at' => $now,
            ]);

            $kept[] = $tld;

            if ($isHighlight) {
                $highlights++;
            }
        }

        $removed = DomainTld::whereNotIn('tld', $kept)->delete();

        return [
            'imported' => count($kept),
            'removed' => $removed,
            'highlights' => $highlights,
        ];
    }
}
