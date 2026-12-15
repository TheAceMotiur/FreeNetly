<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the account details and the reseller limit changes by e-mail.
 */
class AccountMail
{
    public function sendLogin(User $account, string $password): void
    {
        $body = "Your hosting account is ready.\n\n"
            .'Domain: '.$account->domain."\n"
            .'Login: '.$account->email."\n"
            .'Password: '.$password."\n"
            .'Panel: '.PanelPorts::userBase(request())."\n\n"
            .'Change the password after the first login.';

        $this->send($account->email, 'Your hosting account is ready', $body);
    }

    public function limitsChanged(User $reseller): void
    {
        $body = "The limits of your reseller account are changed.\n\n"
            .'Accounts: '.$reseller->reseller_max_accounts."\n"
            .'Disk budget: '.number_format(((int) $reseller->reseller_disk_mb) / 1024, 1)." GB\n"
            .'Bandwidth budget: '.number_format(((int) $reseller->reseller_bandwidth_mb) / 1024, 0)." GB\n";

        $this->send($reseller->email, 'Your reseller limits are changed', $body);
    }

    private function send(string $to, string $subject, string $body): void
    {
        if (config('mail.default') === 'log') {
            return;
        }

        try {
            Mail::raw($body, function ($message) use ($to, $subject) {
                $message->to($to)->subject($subject);
            });
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
