<?php

namespace App\Services;

use App\Models\CronJob;
use App\Models\DavShare;
use App\Models\DnsZone;
use App\Models\FtpAccount;
use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\MailDomain;
use App\Models\MailFilter;
use App\Models\MailFilterRule;
use App\Models\MailingList;
use App\Models\MailProtection;
use App\Models\ManagedDatabase;
use App\Models\ParkedDomain;
use App\Models\Subdomain;
use App\Models\User;
use App\Models\Website;
use Throwable;

/**
 * Suspend, resume and remove a hosting account.
 */
class AccountLifecycle
{
    public function __construct(
        private readonly PanelHelper $helper,
        private readonly ManagedDatabases $databases,
        private readonly SiteFiles $files,
        private readonly MailAccounts $mail,
        private readonly DnsZones $dns,
        private readonly BackupService $backups,
        private readonly DavRights $dav,
    ) {}

    public function suspend(User $user): void
    {
        $siteIds = Website::where('user_id', $user->id)->pluck('id')->all();

        foreach (Website::where('user_id', $user->id)->get() as $website) {
            try {
                $this->helper->run('site:suspend', $website->domain);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        // A suspended account sends and receives no mail.
        Mailbox::where('user_id', $user->id)
            ->when($siteIds !== [], fn ($query) => $query->orWhereIn('website_id', $siteIds))
            ->update(['suspended' => true]);

        // A reseller goes offline with the accounts it made.
        foreach ($user->subAccounts()->get() as $sub) {
            $this->suspend($sub);
        }

        $user->update(['suspended_at' => now()]);

        Audit::log('account.suspend', 'Suspended account '.($user->domain ?: $user->email));
    }

    public function resume(User $user): void
    {
        $siteIds = Website::where('user_id', $user->id)->pluck('id')->all();

        foreach (Website::where('user_id', $user->id)->get() as $website) {
            try {
                $this->helper->run('site:resume', $website->domain);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        Mailbox::where('user_id', $user->id)
            ->when($siteIds !== [], fn ($query) => $query->orWhereIn('website_id', $siteIds))
            ->update(['suspended' => false]);

        // The accounts of a reseller come back with it.
        foreach ($user->subAccounts()->get() as $sub) {
            $this->resume($sub);
        }

        $user->update(['suspended_at' => null]);

        Audit::log('account.resume', 'Resumed account '.($user->domain ?: $user->email));
    }

    /**
     * Remove the site, FTP logins, parked names, databases, cron jobs and the
     * panel user. Site files are deleted when asked; otherwise they are
     * archived. Site backups of each removed website are removed too.
     *
     * @return list<string> Problems that did not stop the removal.
     */
    public function terminate(User $user, bool $deleteFiles = false): array
    {
        $problems = [];
        $siteIds = Website::where('user_id', $user->id)->pluck('id')->all();
        $domains = Website::where('user_id', $user->id)->pluck('domain')
            ->push($user->domain)
            ->filter()
            ->unique()
            ->values()
            ->all();

        // Remove mail first. The website rows cascade, so a delete of the row
        // alone would leave the Maildir folder on disk.
        $mailboxes = Mailbox::where('user_id', $user->id)
            ->when($siteIds !== [], fn ($query) => $query->orWhereIn('website_id', $siteIds))
            ->get();
        $emails = $mailboxes->pluck('email')->all();
        $mailboxIds = $mailboxes->pluck('id')->all();

        foreach ($mailboxes as $mailbox) {
            try {
                $this->mail->delete($mailbox);
            } catch (Throwable $exception) {
                $problems[] = $exception->getMessage();
                report($exception);
            }
        }

        $aliases = MailAlias::where('user_id', $user->id)
            ->when($siteIds !== [], fn ($query) => $query->orWhereIn('website_id', $siteIds))
            ->get();

        foreach ($aliases as $alias) {
            try {
                $alias->delete();
            } catch (Throwable $exception) {
                $problems[] = $exception->getMessage();
                report($exception);
            }
        }

        // Rows that point at the account or its websites without a cascade.
        // Remove them too, so no filter, share or list stays behind.
        MailFilter::where('user_id', $user->id)
            ->when($mailboxIds !== [], fn ($query) => $query->orWhereIn('mailbox_id', $mailboxIds))
            ->delete();

        DavShare::where('user_id', $user->id)
            ->when($emails !== [], function ($query) use ($emails) {
                $query->orWhereIn('owner_email', $emails);
                $query->orWhereIn('grantee', $emails);
            })
            ->delete();

        MailDomain::where('user_id', $user->id)
            ->when($siteIds !== [], fn ($query) => $query->orWhereIn('website_id', $siteIds))
            ->delete();

        MailFilterRule::where('user_id', $user->id)
            ->when($siteIds !== [], fn ($query) => $query->orWhereIn('website_id', $siteIds))
            ->delete();

        if ($siteIds !== []) {
            MailProtection::whereIn('website_id', $siteIds)->delete();
        }

        foreach (MailingList::where('user_id', $user->id)
            ->when($siteIds !== [], fn ($query) => $query->orWhereIn('website_id', $siteIds))
            ->get() as $list) {
            $list->members()->delete();
            $list->delete();
        }

        // The calendar rights file must forget the removed mailboxes. This
        // also removes shares that pointed at them from other accounts.
        $this->dav->sync();

        foreach (FtpAccount::where('user_id', $user->id)->get() as $ftp) {
            try {
                $this->helper->run('ftp:delete', $ftp->username);
                $ftp->delete();
            } catch (Throwable $exception) {
                $problems[] = $exception->getMessage();
                report($exception);
            }
        }

        foreach (Subdomain::where('user_id', $user->id)->get() as $subdomain) {
            try {
                $this->helper->run('subdomain:remove', $subdomain->domain);
                $subdomain->delete();
            } catch (Throwable $exception) {
                $problems[] = $exception->getMessage();
                report($exception);
            }
        }

        foreach (ParkedDomain::where('user_id', $user->id)->get() as $parked) {
            try {
                $this->helper->run('alias:remove', $parked->website->domain, $parked->domain);
                $parked->delete();
            } catch (Throwable $exception) {
                $problems[] = $exception->getMessage();
                report($exception);
            }
        }

        // Also take the jobs an admin added to a site of this account.
        $jobs = CronJob::where('user_id', $user->id)
            ->when($siteIds !== [], fn ($query) => $query->orWhereIn('website_id', $siteIds))
            ->get();

        foreach ($jobs as $job) {
            try {
                $this->helper->run('cron:delete', (string) $job->id);
                $job->delete();
            } catch (Throwable $exception) {
                $problems[] = $exception->getMessage();
                report($exception);
            }
        }

        $removedDatabase = false;

        foreach (ManagedDatabase::where('user_id', $user->id)->get() as $database) {
            try {
                foreach ($database->remoteHosts()->pluck('host')->all() as $host) {
                    $this->databases->dropRemoteHost($database->name, $host);
                }
                $this->databases->drop($database->name, $database->username);

                foreach ($database->backups()->get() as $backup) {
                    $path = $backup->path();

                    if (is_file($path)) {
                        @unlink($path);
                    }

                    $backup->delete();
                }

                $database->remoteHosts()->delete();
                $database->delete();
                $removedDatabase = true;
            } catch (Throwable $exception) {
                $problems[] = $exception->getMessage();
                report($exception);
            }
        }

        if ($removedDatabase) {
            try {
                $this->databases->dropPhpMyAdminCredentials($user->id);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        foreach (Website::where('user_id', $user->id)->get() as $website) {
            $websiteId = $website->id;

            try {
                $this->helper->run('site:delete', $website->domain, $deleteFiles ? 'delete' : 'archive');
                $this->backups->deleteForWebsite($websiteId);
                $website->delete();
            } catch (Throwable $exception) {
                $problems[] = $exception->getMessage();
                report($exception);
            }
        }

        foreach ($domains as $domain) {
            $zone = DnsZone::where('domain', $domain)->first();

            if ($zone === null
                || Website::where('domain', $domain)->exists()
                || User::where('domain', $domain)->where('id', '!=', $user->id)->exists()
                || ParkedDomain::where('domain', $domain)->exists()) {
                continue;
            }

            try {
                $this->dns->destroy($zone);
            } catch (Throwable $exception) {
                $problems[] = $exception->getMessage();
                report($exception);
            }
        }

        Audit::log('account.terminate', 'Removed account '.($user->domain ?: $user->email));

        $user->delete();

        return $problems;
    }
}
