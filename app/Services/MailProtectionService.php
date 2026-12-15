<?php

namespace App\Services;

use App\Models\MailFilterRule;
use App\Models\MailProtection;
use App\Models\Website;

/**
 * Stores the spam and virus policy of a mail domain and asks the helper to
 * write it to /etc/freenetly/mail-protection/<domain>.conf.
 */
class MailProtectionService
{
    public function __construct(private readonly PanelHelper $helper) {}

    public function forWebsite(Website $website): MailProtection
    {
        return MailProtection::firstOrCreate(
            ['website_id' => $website->id],
            ['enabled' => true, 'spam_score' => 5, 'virus_filter' => true],
        );
    }

    public function save(Website $website, bool $enabled, int $spamScore, bool $virusFilter): MailProtection
    {
        $protection = MailProtection::updateOrCreate(
            ['website_id' => $website->id],
            [
                'enabled' => $enabled,
                'spam_score' => $spamScore,
                'virus_filter' => $virusFilter,
            ],
        );

        $this->apply($website, $protection);

        return $protection;
    }

    public function addRule(Website $website, int $userId, string $kind, string $value): MailFilterRule
    {
        $rule = MailFilterRule::firstOrCreate([
            'website_id' => $website->id,
            'kind' => $kind,
            'value' => $value,
        ], ['user_id' => $userId]);

        $this->apply($website, $this->forWebsite($website));

        return $rule;
    }

    public function deleteRule(MailFilterRule $rule): void
    {
        $website = $rule->website;
        $rule->delete();

        if ($website !== null) {
            $this->apply($website, $this->forWebsite($website));
        }
    }

    /**
     * Write the policy of one domain through the root helper.
     */
    public function apply(Website $website, MailProtection $protection): void
    {
        $lines = [
            '# Written by the FreeNetly panel. Do not edit by hand.',
            'domain='.$website->domain,
            'enabled='.($protection->enabled ? '1' : '0'),
            'spam_score='.$protection->spam_score,
            'virus_filter='.($protection->virus_filter ? '1' : '0'),
        ];

        foreach (MailFilterRule::where('website_id', $website->id)->orderBy('kind')->orderBy('value')->get() as $rule) {
            $lines[] = $rule->kind.'='.$rule->value;
        }

        $this->helper->runInput(implode("\n", $lines)."\n", 'mail:protection', $website->domain);
    }

    /**
     * @return array<int, MailProtection>
     */
    public function forWebsites(iterable $websites): array
    {
        $map = [];

        foreach ($websites as $website) {
            $map[$website->id] = $this->forWebsite($website);
        }

        return $map;
    }
}
