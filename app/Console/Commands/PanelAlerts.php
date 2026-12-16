<?php

namespace App\Console\Commands;

use App\Models\Backup;
use App\Models\BackupRemoteTarget;
use App\Models\PanelTask;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountUsage;
use App\Services\ApacheSites;
use App\Services\DiskQuota;
use App\Services\MailDelivery;
use App\Services\OwnerAlerts;
use App\Services\SiteCertificates;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Look for problems that need an admin: a low disk, a stopped service, an old
 * backup or a certificate that ends soon. The result is cached for the panel
 * pages. An e-mail goes out when PANEL_ALERT_EMAIL is set.
 */
class PanelAlerts extends Command
{
    protected $signature = 'panel:alerts {--no-mail : Only store the result}';

    protected $description = 'Check the server and store the current alerts';

    public function handle(): int
    {
        if (! (bool) config('panel.alerts', true)) {
            Cache::put('panel.alerts', [
                'checked_at' => now()->toIso8601String(),
                'items' => [],
            ], now()->addHours(3));

            return self::SUCCESS;
        }

        $alerts = array_merge(
            $this->disk(),
            $this->services(),
            $this->apache(),
            $this->queue(),
            $this->websites(),
            $this->traffic(),
            $this->backup(),
            $this->backupCheck(),
            $this->backupCoverage(),
            $this->offsite(),
            $this->quota(),
            $this->mailQueue(),
            $this->certificate(),
            $this->siteCertificates(),
            $this->restoreDrill(),
            $this->tasks(),
            $this->suspended(),
        );

        Cache::put('panel.alerts', [
            'checked_at' => now()->toIso8601String(),
            'items' => $alerts,
        ], now()->addHours(3));

        try {
            app(OwnerAlerts::class)->refresh(! $this->option('no-mail'));
        } catch (Throwable $exception) {
            report($exception);
        }

        foreach ($alerts as $alert) {
            $this->line(($alert['level'] === 'crit' ? '!' : '-').' '.$alert['text']);
        }

        if ($alerts === []) {
            $this->info('No alerts.');
        }

        if ($alerts !== [] && ! $this->option('no-mail')) {
            $this->mail($alerts);
            $this->webhook($alerts);
        }

        return self::SUCCESS;
    }

    /**
     * @return list<array{level: string, text: string}>
     */
    private function disk(): array
    {
        $free = @disk_free_space('/var');
        $total = @disk_total_space('/var');

        if ($free === false || $total === false || $total <= 0) {
            return [];
        }

        $percent = (int) round($free / $total * 100);

        if ($percent < 5) {
            return [['level' => 'crit', 'text' => 'The disk is almost full: '.$percent.'% free.']];
        }

        if ($percent < 15) {
            return [['level' => 'warn', 'text' => 'The disk is low: '.$percent.'% free.']];
        }

        return [];
    }

    /**
     * @return list<array{level: string, text: string}>
     */
    private function services(): array
    {
        $alerts = [];

        foreach (['apache2', 'mariadb', 'vsftpd', 'bind9'] as $service) {
            $process = new Process(['systemctl', 'is-active', $service], base_path());
            $process->run();

            if (trim($process->getOutput()) !== 'active') {
                $alerts[] = ['level' => 'crit', 'text' => 'The service '.$service.' is not running.'];
            }
        }

        return $alerts;
    }

    /**
     * @return list<array{level: string, text: string}>
     */
    private function queue(): array
    {
        $process = new Process(['systemctl', 'is-active', 'freenetly-queue'], base_path());
        $process->run();

        if (trim($process->getOutput()) === 'active') {
            return [];
        }

        return [['level' => 'crit', 'text' => 'The task worker freenetly-queue is not running. Slow tasks wait.']];
    }

    /**
     * A site that Apache has enabled must answer on port 80.
     *
     * @return list<array{level: string, text: string}>
     */
    private function websites(): array
    {
        $enabledDir = (string) config('panel.sites_enabled');

        if (! is_dir($enabledDir)) {
            return [];
        }

        $sites = app(ApacheSites::class);
        $alerts = [];

        foreach (Website::all() as $website) {
            if (! $sites->isEnabled($website->domain)) {
                continue;
            }

            $process = new Process([
                'curl', '-s', '-o', '/dev/null', '-w', '%{http_code}', '--max-time', '6',
                '-H', 'Host: '.$website->domain, 'http://127.0.0.1/',
            ], base_path());
            $process->run();

            $code = trim($process->getOutput());

            if ($code === '' || $code === '000') {
                $alerts[] = ['level' => 'crit', 'text' => 'The website '.$website->domain.' does not answer on HTTP.'];
            }
        }

        return $alerts;
    }

    /**
     * Warn before an account reaches a package limit.
     *
     * @return list<array{level: string, text: string}>
     */
    private function traffic(): array
    {
        $usage = app(AccountUsage::class);
        $alerts = [];

        foreach (User::whereNotNull('package_id')->get() as $user) {
            $summary = $usage->summary($user);

            foreach (['disk', 'bandwidth'] as $key) {
                $row = $summary[$key];

                if ($row['percent'] < 90) {
                    continue;
                }

                $alerts[] = [
                    'level' => $row['percent'] >= 100 ? 'crit' : 'warn',
                    'text' => $row['label'].' for '.$user->email.' is at '.$row['percent']
                        .'% ('.$row['used'].' of '.$row['limit'].').',
                ];
            }
        }

        return $alerts;
    }

    /**
     * @return list<array{level: string, text: string}>
     */
    private function backup(): array
    {
        $dir = (string) config('panel.backup_dir');
        $newest = 0;

        foreach (glob($dir.'/*.tar.gz') ?: [] as $file) {
            $newest = max($newest, (int) @filemtime($file));
        }

        if ($newest === 0) {
            return [['level' => 'warn', 'text' => 'No backup file was found in '.$dir.'.']];
        }

        $hours = (int) floor((time() - $newest) / 3600);

        if ($hours > 48) {
            return [['level' => 'crit', 'text' => 'The last backup is '.$hours.' hours old.']];
        }

        if ($hours > 30) {
            return [['level' => 'warn', 'text' => 'The last backup is '.$hours.' hours old.']];
        }

        return [];
    }

    /**
     * A backup on the same disk is not enough. Warn when no off-site copy is
     * set, and when the newest full backup never reached the other place.
     *
     * @return list<array{level: string, text: string}>
     */
    private function offsite(): array
    {
        $target = BackupRemoteTarget::current();
        $hasTarget = $target !== null && $target->enabled;

        if (! $hasTarget && trim((string) config('panel.offsite_command')) === '') {
            return [['level' => 'warn', 'text' => 'No off-site backup copy is set. A disk failure loses every backup. Save a target on the Backups page or set PANEL_OFFSITE_CMD.']];
        }

        $backup = Backup::where('kind', 'full')->latest()->first();

        if ($backup === null) {
            return [];
        }

        if ($backup->offsite_at === null) {
            return [['level' => 'warn', 'text' => 'The newest full backup was not copied off-site: '.$backup->filename.'.']];
        }

        $hours = (int) floor($backup->offsite_at->diffInHours(now()));

        if ($hours > 48) {
            return [['level' => 'warn', 'text' => 'The last off-site copy is '.$hours.' hours old.']];
        }

        return [];
    }

    /**
     * The disk quota protects the server from one full site. Say it loud when
     * it is off.
     *
     * @return list<array{level: string, text: string}>
     */
    private function quota(): array
    {
        try {
            $status = app(DiskQuota::class)->status();
        } catch (Throwable) {
            return [];
        }

        if (! $status['tools']) {
            return [['level' => 'warn', 'text' => 'The disk quota tools are missing. Run install.sh again.']];
        }

        if (! $status['active']) {
            return [['level' => 'warn', 'text' => 'The disk quota is off. One site can use the whole disk. Turn it on on the Accounts page.']];
        }

        return [];
    }

    /**
     * The daily check proves that the newest backup can be read.
     *
     * @return list<array{level: string, text: string}>
     */
    private function backupCheck(): array
    {
        $check = cache('panel.backup_check');

        if (! is_array($check) || empty($check['at'])) {
            return [['level' => 'info', 'text' => 'The backups were not checked yet. Run panel:backup-check.']];
        }

        if (($check['ok'] ?? false) === false) {
            return [['level' => 'crit', 'text' => 'The backup check failed: '.($check['text'] ?? 'unknown reason')]];
        }

        $hours = (int) floor(abs(now()->diffInHours(Carbon::parse($check['at']))));

        if ($hours > 48) {
            return [['level' => 'warn', 'text' => 'The last backup check is '.$hours.' hours old.']];
        }

        return [];
    }

    /**
     * Apache reads its files on every reload. A syntax error found here is a
     * restart that will fail later.
     *
     * @return list<array{level: string, text: string}>
     */
    private function apache(): array
    {
        try {
            app(ApacheSites::class)->checkConfig();
        } catch (Throwable $exception) {
            $line = trim((string) strtok($exception->getMessage(), "\n"));

            return [['level' => 'crit', 'text' => 'Apache rejects its configuration: '.($line !== '' ? $line : 'unknown reason')]];
        }

        return [];
    }

    /**
     * A full backup without the server data cannot bring mail or DNS back.
     *
     * @return list<array{level: string, text: string}>
     */
    private function backupCoverage(): array
    {
        $backup = Backup::where('kind', 'full')->latest()->first();

        if ($backup === null || $backup->hasServerData()) {
            return [];
        }

        return [[
            'level' => 'warn',
            'text' => 'The newest full backup does not hold the mail, the DNS zones and the panel database. Make a new backup.',
        ]];
    }

    /**
     * Mail that waits in the queue is mail that did not arrive.
     *
     * @return list<array{level: string, text: string}>
     */
    private function mailQueue(): array
    {
        try {
            $count = app(MailDelivery::class)->queueCount();
        } catch (Throwable) {
            return [];
        }

        if ($count >= 50) {
            return [['level' => 'warn', 'text' => 'The mail queue holds '.$count.' messages.']];
        }

        return [];
    }

    /**
     * @return list<array{level: string, text: string}>
     */
    private function certificate(): array
    {
        $file = (string) config('panel.panel_certificate', '/etc/ssl/freenetly/panel.crt');

        if (! is_readable($file)) {
            return [];
        }

        $process = new Process(['openssl', 'x509', '-enddate', '-noout', '-in', $file], base_path());
        $process->run();

        if (! $process->isSuccessful()) {
            return [];
        }

        $end = trim(str_replace('notAfter=', '', $process->getOutput()));
        $time = strtotime($end);

        if ($time === false) {
            return [];
        }

        $days = (int) floor(($time - time()) / 86400);

        if ($days < 7) {
            return [['level' => 'crit', 'text' => 'The panel certificate ends in '.max(0, $days).' days.']];
        }

        if ($days < 21) {
            return [['level' => 'warn', 'text' => 'The panel certificate ends in '.$days.' days.']];
        }

        return [];
    }

    /**
     * A site certificate that ends takes the site with it. The panel reads
     * the real file, so the days are the real days.
     *
     * @return list<array{level: string, text: string}>
     */
    private function siteCertificates(): array
    {
        try {
            $certificates = app(SiteCertificates::class)->list();
        } catch (Throwable) {
            return [];
        }

        $alerts = [];

        foreach ($certificates as $certificate) {
            $domain = $certificate['domain'];

            if (! $certificate['present'] || $certificate['days'] < 0) {
                $alerts[] = [
                    'level' => 'crit',
                    'text' => 'The certificate of '.$domain.' cannot be read. HTTPS does not work for this site.',
                ];

                continue;
            }

            $days = $certificate['days'];

            if ($days < 7) {
                $alerts[] = ['level' => 'crit', 'text' => 'The certificate of '.$domain.' ends in '.$days.' days.'];
            } elseif ($days < 21) {
                $alerts[] = ['level' => 'warn', 'text' => 'The certificate of '.$domain.' ends in '.$days.' days.'];
            }
        }

        return $alerts;
    }

    /**
     * A backup that was never opened is a hope. The test proves the archive
     * can come back.
     *
     * @return list<array{level: string, text: string}>
     */
    private function restoreDrill(): array
    {
        $drill = cache('panel.restore_drill');

        if (! is_array($drill) || empty($drill['at'])) {
            return [['level' => 'info', 'text' => 'The backup restore was not tested yet. Run panel:restore-drill.']];
        }

        if (($drill['ok'] ?? false) === false) {
            return [['level' => 'crit', 'text' => 'The backup restore test failed: '.($drill['text'] ?? 'unknown reason')]];
        }

        $days = (int) floor(abs(now()->diffInDays(Carbon::parse($drill['at']))));

        if ($days > 40) {
            return [['level' => 'warn', 'text' => 'The last backup restore test is '.$days.' days old.']];
        }

        return [];
    }

    /**
     * A slow task that failed is a job that did not happen. Say it loud, so
     * the admin opens the Slow tasks page.
     *
     * @return list<array{level: string, text: string}>
     */
    private function tasks(): array
    {
        $alerts = [];

        try {
            $failed = DB::table('failed_jobs')->count();

            if ($failed > 0) {
                $alerts[] = [
                    'level' => 'warn',
                    'text' => $failed.' slow task(s) failed. Open the Slow tasks page and retry them.',
                ];
            }
        } catch (Throwable) {
            // The table can be missing on an old install.
        }

        try {
            $recent = PanelTask::where('status', PanelTask::STATUS_FAILED)
                ->where('created_at', '>', now()->subDay())
                ->count();

            if ($recent > 0) {
                $alerts[] = [
                    'level' => 'warn',
                    'text' => $recent.' panel task(s) failed in the last day. Open the Slow tasks page.',
                ];
            }
        } catch (Throwable) {
            // The table can be missing on an old install.
        }

        return $alerts;
    }

    /**
     * @return list<array{level: string, text: string}>
     */
    private function suspended(): array
    {
        $count = User::whereNotNull('suspended_at')->count();

        if ($count === 0) {
            return [];
        }

        return [['level' => 'info', 'text' => $count.' account(s) are suspended.']];
    }

    /**
     * Send the same list to a chat tool or another script.
     *
     * @param  list<array{level: string, text: string}>  $alerts
     */
    private function webhook(array $alerts): void
    {
        $url = (string) config('panel.webhook_url');

        if ($url === '') {
            return;
        }

        try {
            Http::timeout(10)->post($url, [
                'source' => 'freenetly',
                'checked_at' => now()->toIso8601String(),
                'alerts' => $alerts,
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  list<array{level: string, text: string}>  $alerts
     */
    private function mail(array $alerts): void
    {
        $to = (string) config('panel.alert_email');

        if ($to === '' || config('mail.default') === 'log') {
            return;
        }

        $lines = array_map(fn (array $alert) => ucfirst($alert['level']).': '.$alert['text'], $alerts);

        try {
            Mail::raw("FreeNetly alerts:\n\n".implode("\n", $lines), function ($message) use ($to, $lines) {
                $message->to($to)->subject('FreeNetly: '.count($lines).' alert(s)');
            });
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
