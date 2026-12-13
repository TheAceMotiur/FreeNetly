<?php

namespace App\Services;

use App\Models\CronJob;
use App\Models\FtpAccount;
use App\Models\ManagedDatabase;
use App\Models\ParkedDomain;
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
    ) {}

    public function suspend(User $user): void
    {
        foreach (Website::where('user_id', $user->id)->get() as $website) {
            try {
                $this->helper->run('site:suspend', $website->domain);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $user->update(['suspended_at' => now()]);

        Audit::log('account.suspend', 'Suspended account '.($user->domain ?: $user->email));
    }

    public function resume(User $user): void
    {
        foreach (Website::where('user_id', $user->id)->get() as $website) {
            try {
                $this->helper->run('site:resume', $website->domain);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $user->update(['suspended_at' => null]);

        Audit::log('account.resume', 'Resumed account '.($user->domain ?: $user->email));
    }

    /**
     * Remove the site, FTP logins, parked names, databases, cron jobs and the
     * panel user. Files stay on disk, as with a website delete.
     *
     * @return list<string> Problems that did not stop the removal.
     */
    public function terminate(User $user): array
    {
        $problems = [];

        foreach (FtpAccount::where('user_id', $user->id)->get() as $ftp) {
            try {
                $this->helper->run('ftp:delete', $ftp->username);
                $ftp->delete();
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

        foreach (CronJob::where('user_id', $user->id)->get() as $job) {
            try {
                $this->helper->run('cron:delete', (string) $job->id);
                $job->delete();
            } catch (Throwable $exception) {
                $problems[] = $exception->getMessage();
                report($exception);
            }
        }

        foreach (ManagedDatabase::where('user_id', $user->id)->get() as $database) {
            try {
                $this->databases->drop($database->name, $database->username);
                $database->delete();
            } catch (Throwable $exception) {
                $problems[] = $exception->getMessage();
                report($exception);
            }
        }

        foreach (Website::where('user_id', $user->id)->get() as $website) {
            try {
                $this->helper->run('site:delete', $website->domain);
                $website->delete();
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
