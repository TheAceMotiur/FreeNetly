<?php

namespace App\Services;

use App\Models\MailAccount;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * A short signed link into webmail, plus the autodiscover and autoconfig files
 * a mail client asks for. The webmail app itself is not bundled.
 */
class Webmail
{
    public function ssoUrl(MailAccount $account, User $actor): string
    {
        $token = Str::random(48);
        cache()->put('webmail:'.$token, $account->id, now()->addMinutes(2));

        return URL::temporarySignedRoute('webmail.sso', now()->addMinutes(2), [
            'mailAccount' => $account->id,
            'token' => $token,
        ]);
    }

    public function target(MailAccount $account, string $token): ?string
    {
        if ((int) cache()->pull('webmail:'.$token) !== $account->id) {
            return null;
        }

        $base = trim((string) config('panel.mail.webmail_url'));

        if ($base === '') {
            return null;
        }

        return rtrim($base, '/').'/?_user='.urlencode($account->email).'&_token='.urlencode($token);
    }

    public function autodiscover(string $domain): string
    {
        $email = 'user@'.$domain;

        return '<?xml version="1.0" encoding="utf-8"?>'
            .'<Autodiscover xmlns="http://schemas.microsoft.com/exchange/autodiscover/outlook/requestschema/2006">'
            .'<Response xmlns="http://schemas.microsoft.com/exchange/autodiscover/outlook/responseschema/2006">'
            .'<Account><AccountType>email</AccountType><Action>settings</Action>'
            .'<Protocol><Type>IMAP</Type><Server>mail.'.$domain.'</Server><Port>993</Port>'
            .'<SSL>on</SSL><LoginName>'.$email.'</LoginName></Protocol>'
            .'<Protocol><Type>SMTP</Type><Server>mail.'.$domain.'</Server><Port>587</Port>'
            .'<SSL>on</SSL><LoginName>'.$email.'</LoginName></Protocol>'
            .'</Account></Response></Autodiscover>';
    }

    public function autoconfig(string $domain): string
    {
        $email = 'user@'.$domain;

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<clientConfig version="1.1"><emailProvider id="'.$domain.'">'
            .'<domain>'.$domain.'</domain>'
            .'<displayName>'.$domain.' mail</displayName>'
            .'<displayShortName>'.$domain.'</displayShortName>'
            .'<incomingServer type="imap"><hostname>mail.'.$domain.'</hostname><port>993</port>'
            .'<socketType>SSL</socketType><authentication>password-cleartext</authentication>'
            .'<username>'.$email.'</username></incomingServer>'
            .'<outgoingServer type="smtp"><hostname>mail.'.$domain.'</hostname><port>587</port>'
            .'<socketType>STARTTLS</socketType><authentication>password-cleartext</authentication>'
            .'<username>'.$email.'</username></outgoingServer>'
            .'</emailProvider></clientConfig>';
    }
}
