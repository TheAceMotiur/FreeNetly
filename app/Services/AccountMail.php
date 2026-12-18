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
            .'Username: '.$account->loginName()."\n"
            .'Email: '.$account->email."\n"
            .'Password: '.$password."\n"
            .'Panel: '.PanelPorts::userBase(request())."\n\n"
            .'Change the password after the first login.';

        $this->send($account->email, 'Your hosting account is ready', $body);
    }

    /**
     * Send the new password after an admin reset.
     */
    public function sendPasswordReset(User $account, string $password): bool
    {
        $body = "The password of your hosting account is changed.\n\n"
            .'Domain: '.$account->domain."\n"
            .'Username: '.$account->loginName()."\n"
            .'Email: '.$account->email."\n"
            .'Password: '.$password."\n"
            .'Panel: '.PanelPorts::userBase(request())."\n\n"
            .'Change the password after the next login.';

        return $this->send($account->email, 'Your hosting account password is changed', $body);
    }

    public function limitsChanged(User $reseller): void
    {
        $body = "The limits of your reseller account are changed.\n\n"
            .'Accounts: '.$reseller->reseller_max_accounts."\n"
            .'Disk budget: '.number_format(((int) $reseller->reseller_disk_mb) / 1024, 1)." GB\n"
            .'Bandwidth budget: '.number_format(((int) $reseller->reseller_bandwidth_mb) / 1024, 0)." GB\n";

        $this->send($reseller->email, 'Your reseller limits are changed', $body);
    }

    private function send(string $to, string $subject, string $body): bool
    {
        if (config('mail.default') === 'log') {
            return false;
        }

        try {
            Mail::raw($body, function ($message) use ($to, $subject) {
                $message->to($to)->subject($subject);
            });

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }
}
