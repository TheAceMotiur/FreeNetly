<?php

namespace App\Services;

use App\Models\FtpAccount;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Str;

/**
 * Creates and removes FTP logins. Each login is a system user with the
 * site folder as its home, limited by vsftpd's userlist.
 */
class FtpAccounts
{
    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * Create a login with the given user name. The password is optional:
     * an empty password makes a random one.
     */
    public function create(User $user, Website $website, string $username, ?string $password = null): FtpAccount
    {
        $username = Str::lower(trim($username));
        $password = $password !== null && $password !== '' ? $password : Str::password(16, symbols: false);

        // The password goes on standard input, so it is not in the process list.
        $this->helper->runInput($password, 'ftp:create', $username, $website->domain);

        $account = FtpAccount::create([
            'user_id' => $user->id,
            'website_id' => $website->id,
            'username' => $username,
            'home' => $website->document_root
                ? dirname($website->document_root)
                : rtrim((string) config('panel.web_root'), '/').'/'.$website->domain,
        ]);

        $account->setAttribute('password', $password);

        return $account;
    }

    /**
     * Set a new password for an existing login. The account, the home folder
     * and the files stay as they are.
     */
    public function resetPassword(FtpAccount $account, ?string $password = null): string
    {
        $password = $password !== null && $password !== '' ? $password : Str::password(16, symbols: false);

        // The password goes on standard input, so it is not in the process list.
        $this->helper->runInput($password, 'ftp:passwd', $account->username);

        return $password;
    }

    public function delete(FtpAccount $account): void
    {
        $this->helper->run('ftp:delete', $account->username);
        $account->delete();
    }

    /**
     * Open FTP sessions from the server.
     *
     * @return list<array{pid: int, username: string, ip: string, seconds: int}>
     *
     * @throws RuntimeException
     */
    public function connections(): array
    {
        $output = $this->helper->run('ftp:connections');
        $rows = [];

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $parts = explode("\t", trim($line));

            if (count($parts) < 4 || ! ctype_digit($parts[0]) || $parts[1] === '') {
                continue;
            }

            $rows[] = [
                'pid' => (int) $parts[0],
                'username' => $parts[1],
                'ip' => $parts[2] !== '' ? $parts[2] : '-',
                'seconds' => (int) $parts[3],
            ];
        }

        return $rows;
    }

    /**
     * Close one open FTP session.
     *
     * @throws RuntimeException
     */
    public function disconnect(int $pid): void
    {
        $this->helper->run('ftp:disconnect', (string) $pid);
    }
}
