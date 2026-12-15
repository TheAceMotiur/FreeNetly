<?php

namespace App\Services;

use App\Models\Mailbox;
use App\Models\MailFilter;
use App\Models\User;
use RuntimeException;

/**
 * Stores mailbox and account filters and writes the Dovecot Sieve script of
 * each mailbox. The helper puts the script in /etc/freenetly/sieve, which
 * Dovecot reads before the mail is delivered.
 */
class MailFilters
{
    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * @param  array{field: string, operator: string, value: string, action: string, target?: string|null}  $data
     */
    public function save(User $user, ?Mailbox $mailbox, array $data): MailFilter
    {
        $filter = MailFilter::create([
            'user_id' => $mailbox?->user_id ?? $user->id,
            'mailbox_id' => $mailbox?->id,
            'field' => $data['field'],
            'operator' => $data['operator'],
            'value' => trim($data['value']),
            'action' => $data['action'],
            'target' => filled($data['target'] ?? null) ? trim((string) $data['target']) : null,
        ]);

        $this->applyFor($filter->user_id, $mailbox);

        return $filter;
    }

    public function delete(MailFilter $filter): void
    {
        $userId = (int) $filter->user_id;
        $mailbox = $filter->mailbox;
        $filter->delete();

        $this->applyFor($userId, $mailbox);
    }

    /**
     * Write the script of one mailbox, or of every mailbox of an account.
     */
    public function applyFor(int $userId, ?Mailbox $mailbox = null): void
    {
        $query = Mailbox::where('user_id', $userId);

        if ($mailbox !== null) {
            $query->whereKey($mailbox->id);
        }

        foreach ($query->get() as $box) {
            $this->apply($box);
        }
    }

    /**
     * Send the script of one mailbox to the helper. A helper problem is
     * logged; the filter stays saved in the panel.
     */
    public function apply(Mailbox $mailbox): void
    {
        try {
            $this->helper->runInput($this->script($mailbox), 'mail:filters', $mailbox->email);
        } catch (RuntimeException $exception) {
            report($exception);
        }
    }

    /**
     * Build the Sieve script for one mailbox. Global filters run first, then
     * the filters of the mailbox, then the BoxTrapper check.
     */
    public function script(Mailbox $mailbox): string
    {
        $rules = MailFilter::where('user_id', $mailbox->user_id)
            ->where(function ($query) use ($mailbox) {
                $query->whereNull('mailbox_id')->orWhere('mailbox_id', $mailbox->id);
            })
            ->orderBy('id')
            ->get();

        $parts = [];

        foreach ($rules as $rule) {
            $parts[] = $this->ruleScript($rule);
        }

        if ($mailbox->boxtrapper_enabled) {
            array_unshift($parts, $this->boxtrapperScript($mailbox));
        }

        if ($parts === []) {
            return '';
        }

        return "# Written by the FreeNetly panel. Do not edit.\n"
            ."require [\"fileinto\", \"mailbox\"];\n\n"
            .implode("\n\n", $parts)."\n";
    }

    private function ruleScript(MailFilter $rule): string
    {
        $value = $this->quote((string) $rule->value);
        $field = $rule->field;

        $matches = [
            'contains' => 'contains',
            'is' => 'is',
            'starts' => 'matches',
        ];

        $operator = $matches[$rule->operator] ?? 'contains';
        $needle = $rule->operator === 'starts' ? $value.'*' : $value;

        $tests = match ($field) {
            'from' => ['address :'.$operator.' "From" "'.$needle.'"'],
            'to' => ['address :'.$operator.' "To" "'.$needle.'"'],
            'subject' => ['header :'.$operator.' "Subject" "'.$needle.'"'],
            default => [
                'address :'.$operator.' "From" "'.$needle.'"',
                'address :'.$operator.' "To" "'.$needle.'"',
                'header :'.$operator.' "Subject" "'.$needle.'"',
            ],
        };

        $condition = count($tests) === 1 ? $tests[0] : 'anyof('.implode(', ', $tests).')';
        $target = $this->quote((string) $rule->target);

        $action = match ($rule->action) {
            'discard' => "    discard;\n    stop;",
            'redirect' => '    redirect "'.$target."\";\n    stop;",
            default => '    fileinto :create "'.$target."\";\n    stop;",
        };

        return 'if '.$condition." {\n".$action."\n}";
    }

    /**
     * Mail from a sender that is not on the allowed list goes to the
     * BoxTrapper folder. The owner can read it there and add the sender.
     */
    private function boxtrapperScript(Mailbox $mailbox): string
    {
        $parts = preg_split('/[\s,;]+/', (string) $mailbox->boxtrapper_senders) ?: [];
        $tests = [];

        foreach ($parts as $sender) {
            $sender = strtolower(trim($sender));

            if ($sender === '') {
                continue;
            }

            if (str_contains($sender, '@')) {
                $tests[] = 'address :is "From" "'.$this->quote($sender).'"';
            } else {
                $tests[] = 'address :domain :is "From" "'.$this->quote(ltrim($sender, '@')).'"';
            }
        }

        $condition = $tests === [] ? 'true' : 'not anyof('.implode(', ', $tests).')';

        return 'if '.$condition." {\n    fileinto :create \"BoxTrapper\";\n    stop;\n}";
    }

    private function quote(string $text): string
    {
        $clean = str_replace(["\r", "\n"], ' ', $text);

        return str_replace(['\\', '"'], ['\\\\', '\\"'], $clean);
    }
}
