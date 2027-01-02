<?php

namespace App\Support;

use App\Models\HostingPlan;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Google AdSense settings and the rules for when ads show.
 *
 * Ads show only on public pages with content. They stay hidden for staff and
 * for signed-in customers with an active paid hosting plan. The Free plan
 * still sees ads.
 */
class Ads
{
    /**
     * Routes that can show ads: public pages with real content.
     *
     * @var list<string>
     */
    public const CONTENT_ROUTES = [
        'home',
        'hosting.index',
        'domains.index',
        'kb.index',
        'kb.show',
        'faq.index',
        'subdomains.rules',
        'showcase.index',
        'compare',
    ];

    /**
     * True when the user is signed in on the Free plan with no paid plan.
     * Used for the "remove ads with a paid plan" note.
     */
    public static function isFreePlanUser(?User $user): bool
    {
        if ($user === null || $user->isStaff() || self::hasPaidPlan((int) $user->id)) {
            return false;
        }

        $freePlanIds = HostingPlan::query()
            ->where('price', '<=', 0)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($freePlanIds === []) {
            return false;
        }

        return Order::query()
            ->where('user_id', $user->id)
            ->where('type', 'hosting')
            ->where('status', 'active')
            ->whereIn('hosting_plan_id', $freePlanIds)
            ->exists();
    }

    /**
     * Saved publisher ID as pub-123... (from settings, config or env).
     */
    public static function publisherId(): string
    {
        $raw = strtolower(trim((string) Settings::get('adsense_enabled', '1')));

        if ($raw === '0') {
            return '';
        }

        $raw = strtolower(trim((string) Settings::get('adsense_publisher_id', (string) config('ads.publisher_id', ''))));
        $raw = preg_replace('/^ca-/', '', $raw) ?? $raw;

        if (preg_match('/^pub-\d{10,20}$/', $raw) === 1) {
            return $raw;
        }

        // Plain digits are accepted too.
        if (preg_match('/^\d{10,20}$/', $raw) === 1) {
            return 'pub-'.$raw;
        }

        return '';
    }

    /**
     * Client value for the AdSense script: ca-pub-123...
     */
    public static function client(): string
    {
        $publisher = self::publisherId();

        return $publisher === '' ? '' : 'ca-'.$publisher;
    }

    public static function enabled(): bool
    {
        return self::client() !== '';
    }

    /**
     * Ad unit slot ID for a named place on the page, or an empty string.
     */
    public static function slot(string $name): string
    {
        $value = trim((string) Settings::get('adsense_slot_'.$name, (string) config('ads.slot_'.$name, '')));

        return preg_match('/^\d{5,20}$/', $value) === 1 ? $value : '';
    }

    /**
     * True when the current visitor should see ads on this page.
     */
    public static function shouldShow(bool $isContentPage = false): bool
    {
        if (! $isContentPage || ! self::enabled()) {
            return false;
        }

        $user = Auth::user();

        if ($user === null) {
            return true;
        }

        if ($user->isStaff()) {
            return false;
        }

        return ! self::hasPaidPlan((int) $user->id);
    }

    /**
     * True when the customer has an active hosting order on a paid plan.
     * The Free plan (price 0) does not count.
     */
    public static function hasPaidPlan(int $userId): bool
    {
        $paidPlanIds = HostingPlan::query()
            ->where('price', '>', 0)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($paidPlanIds === []) {
            return false;
        }

        return Order::query()
            ->where('user_id', $userId)
            ->where('type', 'hosting')
            ->where('status', 'active')
            ->whereIn('hosting_plan_id', $paidPlanIds)
            ->exists();
    }

    /**
     * The ads.txt lines for this publisher.
     *
     * @return list<string>
     */
    public static function adsTxtLines(): array
    {
        $publisher = self::publisherId();

        if ($publisher === '') {
            return [];
        }

        return [
            'google.com, '.$publisher.', DIRECT, f08c47fec0942fa0',
        ];
    }
}
