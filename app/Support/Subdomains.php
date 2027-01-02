<?php

namespace App\Support;

use App\Models\Domain;
use App\Models\HostingAccount;
use App\Models\HostingPlan;
use App\Models\Order;

/**
 * Free subdomains under the base domains (for example netly.im).
 * Customers pick one label and get sitename.netly.im for their hosting plan.
 * The same name cannot be ordered twice: taken names are found in orders,
 * hosting accounts and the domain list.
 */
class Subdomains
{
    public static function enabled(): bool
    {
        return Settings::get('subdomain_enabled', config('subdomains.enabled', true) ? '1' : '0') === '1';
    }

    /**
     * Base domains customers can pick from, lowest level first.
     *
     * @return list<string>
     */
    public static function bases(): array
    {
        $raw = Settings::get('subdomain_bases');

        $items = $raw === null
            ? (array) config('subdomains.bases', [])
            : explode(',', $raw);

        $bases = [];

        foreach ($items as $item) {
            $base = strtolower(trim((string) $item));

            if ($base !== '' && self::validBase($base) && ! in_array($base, $bases, true)) {
                $bases[] = $base;
            }
        }

        return $bases;
    }

    public static function validBase(string $base): bool
    {
        return preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/', $base) === 1;
    }

    public static function minLabel(): int
    {
        return max(1, (int) config('subdomains.min_label', 3));
    }

    public static function maxLabel(): int
    {
        return min(63, max(1, (int) config('subdomains.max_label', 30)));
    }

    public static function hostingIp(): string
    {
        return trim((string) Settings::get('subdomain_hosting_ip', (string) config('subdomains.hosting_ip', '')));
    }

    /**
     * @return list<string>
     */
    public static function reserved(): array
    {
        return array_values(array_unique(array_map('strtolower', (array) config('subdomains.reserved', []))));
    }

    /**
     * Split a free subdomain into its label and base. Returns null when the
     * domain is not under a base domain.
     *
     * @return array{label: string, base: string}|null
     */
    public static function split(string $domain): ?array
    {
        $domain = strtolower(trim($domain));

        foreach (self::bases() as $base) {
            $suffix = '.'.$base;

            if (! str_ends_with($domain, $suffix)) {
                continue;
            }

            $label = substr($domain, 0, -strlen($suffix));

            if ($label !== '' && ! str_contains($label, '.')) {
                return ['label' => $label, 'base' => $base];
            }
        }

        return null;
    }

    public static function isSubdomain(string $domain): bool
    {
        return self::split($domain) !== null;
    }

    /**
     * Check a label under a base domain. Returns ok, the full domain and a
     * message for the customer when it cannot be used. Pass the id of an
     * order to ignore that order's own domain (used when a customer renames
     * or moves their subdomain).
     *
     * @return array{ok: bool, domain: string, message: ?string}
     */
    public static function check(string $label, string $base, ?int $ignoreOrderId = null): array
    {
        $label = strtolower(trim($label));
        $base = strtolower(trim($base));
        $domain = $label.'.'.$base;

        if (! self::enabled()) {
            return ['ok' => false, 'domain' => $domain, 'message' => 'Free subdomains are not available right now.'];
        }

        if (! in_array($base, self::bases(), true)) {
            return ['ok' => false, 'domain' => $domain, 'message' => 'Pick a free subdomain ending from the list.'];
        }

        if ($label === '') {
            return ['ok' => false, 'domain' => $domain, 'message' => 'Enter the name you want before .'.$base.', for example mysite.'];
        }

        if (preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $label) !== 1) {
            return ['ok' => false, 'domain' => $domain, 'message' => 'Use only letters, numbers and hyphens in the subdomain name. Start and end with a letter or number.'];
        }

        $length = strlen($label);

        if ($length < self::minLabel() || $length > self::maxLabel()) {
            return ['ok' => false, 'domain' => $domain, 'message' => 'The subdomain name must be '.self::minLabel().' to '.self::maxLabel().' characters long.'];
        }

        if (in_array($label, self::reserved(), true)) {
            return ['ok' => false, 'domain' => $domain, 'message' => $domain.' is reserved. Try another name.'];
        }

        if (self::taken($domain, $ignoreOrderId)) {
            return ['ok' => false, 'domain' => $domain, 'message' => $domain.' is already taken. Try another name.'];
        }

        return ['ok' => true, 'domain' => $domain, 'message' => null];
    }

    /**
     * Check a full domain name (label + base).
     *
     * @return array{ok: bool, domain: string, message: ?string}
     */
    public static function checkDomain(string $domain, ?int $ignoreOrderId = null): array
    {
        $domain = strtolower(trim($domain));
        $parts = self::split($domain);

        if ($parts === null) {
            return ['ok' => false, 'domain' => $domain, 'message' => $domain.' is not a free subdomain of this site.'];
        }

        return self::check($parts['label'], $parts['base'], $ignoreOrderId);
    }

    /**
     * A subdomain is taken when an active or pending order, a hosting account
     * or a registered domain uses it. Cancelled orders do not block the name.
     */
    public static function taken(string $domain, ?int $ignoreOrderId = null): bool
    {
        $domain = strtolower(trim($domain));

        $orders = Order::whereRaw('lower(domain) = ?', [$domain])->where('status', '!=', 'cancelled');

        if ($ignoreOrderId !== null) {
            $orders->where('id', '!=', $ignoreOrderId);
        }

        if ($orders->exists()) {
            return true;
        }

        if (HostingAccount::whereRaw('lower(domain) = ?', [$domain])->exists()) {
            return true;
        }

        return Domain::whereRaw('lower(name) = ?', [$domain])->exists();
    }

    /**
     * Orders for hosting plans with a free subdomain domain.
     *
     * @return \Illuminate\Database\Eloquent\Builder<Order>
     */
    public static function ordersQuery()
    {
        $query = Order::query()->where('type', 'hosting');
        $bases = self::bases();

        if ($bases === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($inner) use ($bases) {
            foreach ($bases as $base) {
                $inner->orWhereRaw('lower(domain) like ?', ['%.'.$base]);
            }
        });
    }

    /**
     * How many free subdomains one account can have for a plan. Free plans
     * get the smaller limit.
     */
    public static function limitFor(?HostingPlan $plan): int
    {
        $isFree = $plan === null || (float) $plan->price <= 0;
        $key = $isFree ? 'subdomain_limit_free' : 'subdomain_limit_paid';
        $default = (int) config('subdomains.'.($isFree ? 'limit_free' : 'limit_paid'), $isFree ? 1 : 3);

        return max(0, (int) Settings::get($key, (string) $default));
    }

    /**
     * Count the user's active or pending free subdomain orders. Cancelled
     * orders do not count, so a removed subdomain frees a slot.
     */
    public static function countForUser(int $userId, ?int $ignoreOrderId = null): int
    {
        $query = self::ordersQuery()
            ->where('user_id', $userId)
            ->where('status', '!=', 'cancelled');

        if ($ignoreOrderId !== null) {
            $query->where('id', '!=', $ignoreOrderId);
        }

        return $query->count();
    }

    /**
     * True when the user has room for one more subdomain on this plan.
     */
    public static function hasRoom(int $userId, ?HostingPlan $plan, ?int $ignoreOrderId = null): bool
    {
        return self::countForUser($userId, $ignoreOrderId) < self::limitFor($plan);
    }

    /**
     * A few other names the customer can pick when a name is taken.
     *
     * @return list<string>
     */
    public static function suggest(string $label, string $base, int $count = 3): array
    {
        $label = strtolower(trim($label));
        $base = strtolower(trim($base));

        if ($base === '' || ! in_array($base, self::bases(), true)) {
            return [];
        }

        if ($label === '') {
            $label = 'mysite';
        }

        $baseLabel = preg_replace('/[^a-z0-9]+/', '', substr($label, 0, max(1, self::maxLabel() - 5))) ?: 'site';
        $candidates = [
            $baseLabel.'-site',
            $baseLabel.'-web',
            $baseLabel.'-hq',
            $baseLabel.'-'.random_int(10, 99),
            $baseLabel.'-'.random_int(100, 999),
            $baseLabel.'-online',
            $baseLabel.'-home',
        ];

        $suggestions = [];

        foreach ($candidates as $candidate) {
            if ($candidate === '' || in_array($candidate, $suggestions, true)) {
                continue;
            }

            $result = self::check($candidate, $base);

            if ($result['ok']) {
                $suggestions[] = $result['domain'];

                if (count($suggestions) >= $count) {
                    break;
                }
            }
        }

        return $suggestions;
    }
}
