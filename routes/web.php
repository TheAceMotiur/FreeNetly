<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountDataController;
use App\Http\Controllers\Admin\AccountBundleController;
use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\ApiDocsController;
use App\Http\Controllers\Admin\ApiLogController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\CommandController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\HostTaskController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\ProvisionController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\ServerController;
use App\Http\Controllers\Admin\TransferController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WhmcsController;
use App\Http\Controllers\Admin\WordPressController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupArchiveController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BillingLifecycleController;
use App\Http\Controllers\CronJobController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatabaseInstanceController;
use App\Http\Controllers\DnsToolkitController;
use App\Http\Controllers\FtpAccountController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\InstallerController;
use App\Http\Controllers\MailAccountController;
use App\Http\Controllers\MailDomainController;
use App\Http\Controllers\MailOpsController;
use App\Http\Controllers\MailParityController;
use App\Http\Controllers\MailRuleController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PasswordSetupController;
use App\Http\Controllers\RemoteDatabaseController;
use App\Http\Controllers\Reseller\ClientController;
use App\Http\Controllers\Reseller\PlanController as ResellerPlanController;
use App\Http\Controllers\Reseller\SettingsController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SshKeyController;
use App\Http\Controllers\TwoFactorChallengeController;
use App\Http\Controllers\WebmailController;
use App\Http\Controllers\WebsiteAdvancedController;
use App\Http\Controllers\WebsiteAppsController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\WebsiteDepthController;
use App\Http\Controllers\WebsiteDomainController;
use App\Http\Controllers\WebsiteFilesController;
use App\Http\Controllers\WebsiteFileToolsController;
use App\Http\Controllers\WebsiteParityController;
use App\Http\Controllers\WebsitePerformanceController;
use App\Http\Controllers\WebsiteToolsController;
use Illuminate\Support\Facades\Route;

/*
| The installer is reachable before the first account exists. It has its own
| token gate, and it is the only page outside the sign-in wall.
*/
Route::middleware('installer.access')->group(function (): void {
    Route::get('installer', [InstallerController::class, 'index'])->name('installer.index');
    Route::post('installer', [InstallerController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('installer.store');
    Route::post('installer/regenerate', [InstallerController::class, 'regenerate'])->name('installer.regenerate');
    Route::post('installer/rollback/{install}', [InstallerController::class, 'rollback'])->name('installer.rollback');
    Route::delete('installer', [InstallerController::class, 'destroy'])->name('installer.destroy');
});

Route::middleware('guest')->group(function (): void {
    Route::get('login', [AuthController::class, 'create'])->name('login');
    Route::post('login', [AuthController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('login.store');

    Route::get('forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    Route::get('login/two-factor', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('login/two-factor', [TwoFactorChallengeController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('two-factor.verify');
});

/*
| A one-time signed link lets an account holder choose a password without
| the administrator sending one.
*/
Route::middleware('signed')->group(function (): void {
    Route::get('password/setup/{user}', [PasswordSetupController::class, 'show'])->name('password.setup');
    Route::post('password/setup/{user}', [PasswordSetupController::class, 'store'])->name('password.setup.store');
});

Route::post('logout', [AuthController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::get('mail/autodiscover.xml', [WebmailController::class, 'autodiscover'])->name('mail.autodiscover');
Route::get('mail/autoconfig.xml', [WebmailController::class, 'autoconfig'])->name('mail.autoconfig');
Route::get('webmail/sso/{mailAccount}', [WebmailController::class, 'redirect'])
    ->middleware('signed')
    ->name('webmail.sso');

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('account', [AccountController::class, 'index'])->name('account.index');
    Route::put('account', [AccountController::class, 'update'])->name('account.update');
    Route::post('account/ssh', [SshKeyController::class, 'store'])->name('account.ssh.store');
    Route::delete('account/ssh/{key}', [SshKeyController::class, 'destroy'])->name('account.ssh.destroy');
    Route::post('account/shell', [SshKeyController::class, 'shell'])->name('account.shell');

    Route::get('billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('billing', [BillingController::class, 'store'])->name('billing.store');
    Route::post('billing/{invoice}/pay', [BillingController::class, 'pay'])->name('billing.pay');
    Route::post('account/sessions', [AccountController::class, 'sessions'])->name('account.sessions');
    Route::delete('account/sessions/{session}', [AccountController::class, 'destroySession'])->name('account.sessions.destroy');
    Route::post('account/two-factor', [AccountController::class, 'startTwoFactor'])->name('account.two-factor.start');
    Route::post('account/two-factor/confirm', [AccountController::class, 'confirmTwoFactor'])->name('account.two-factor.confirm');
    Route::delete('account/two-factor', [AccountController::class, 'disableTwoFactor'])->name('account.two-factor.disable');

    Route::post('impersonate/stop', [ImpersonationController::class, 'destroy'])->name('impersonate.stop');

    Route::get('api-tokens', [ApiTokenController::class, 'index'])->name('api-tokens.index');
    Route::post('api-tokens', [ApiTokenController::class, 'store'])->name('api-tokens.store');
    Route::delete('api-tokens/{token}', [ApiTokenController::class, 'destroy'])->name('api-tokens.destroy');

    Route::middleware('reseller')->prefix('reseller')->name('reseller.')->group(function (): void {
        Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
        Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
        Route::get('clients/{client}', [ClientController::class, 'show'])->name('clients.show');
        Route::put('clients/{client}', [ClientController::class, 'update'])->name('clients.update');
        Route::post('clients/{client}/plan', [ClientController::class, 'plan'])->name('clients.plan');
        Route::post('clients/{client}/status', [ClientController::class, 'status'])->name('clients.status');
        Route::post('clients/{client}/password', [ClientController::class, 'password'])->name('clients.password');
        Route::post('clients/{client}/login', [ClientController::class, 'login'])->name('clients.login');
        Route::post('clients/{client}/move/preview', [ClientController::class, 'movePreview'])->name('clients.move-preview');
        Route::post('clients/{client}/move', [ClientController::class, 'move'])->name('clients.move');
        Route::delete('clients/{client}', [ClientController::class, 'destroy'])->name('clients.destroy');

        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');

        Route::get('plans', [ResellerPlanController::class, 'index'])->name('plans.index');
        Route::post('plans', [ResellerPlanController::class, 'store'])->name('plans.store');
        Route::put('plans/{plan}', [ResellerPlanController::class, 'update'])->name('plans.update');
        Route::delete('plans/{plan}', [ResellerPlanController::class, 'destroy'])->name('plans.destroy');
    });

    Route::get('websites/{website}/tools', [WebsiteToolsController::class, 'show'])->name('websites.tools');
    Route::post('websites/{website}/preview', [WebsiteToolsController::class, 'previewToggle'])->name('websites.preview');
    Route::post('websites/{website}/uptime', [WebsiteToolsController::class, 'checkUptime'])->name('websites.uptime');
    Route::post('websites/{website}/maintenance', [WebsiteParityController::class, 'maintenance'])->name('websites.maintenance');
    Route::post('websites/{website}/dns', [WebsiteToolsController::class, 'storeRecord'])->name('websites.dns.store');
    Route::put('websites/{website}/dns/{record}', [WebsiteToolsController::class, 'updateRecord'])->name('websites.dns.update');
    Route::delete('websites/{website}/dns/{record}', [WebsiteToolsController::class, 'destroyRecord'])->name('websites.dns.destroy');
    Route::post('websites/{website}/dns/publish', [WebsiteToolsController::class, 'publish'])->name('websites.dns.publish');
    Route::post('websites/{website}/dns/dkim', [WebsiteToolsController::class, 'dkim'])->name('websites.dns.dkim');
    Route::post('websites/{website}/ssl', [WebsiteToolsController::class, 'requestCertificate'])->name('websites.ssl.request');
    Route::post('websites/{website}/ssl/renew', [WebsiteToolsController::class, 'renewCertificate'])->name('websites.ssl.renew');
    Route::post('websites/{website}/ssl/sync', [WebsiteToolsController::class, 'syncCertificate'])->name('websites.ssl.sync');
    Route::post('websites/{website}/domains', [WebsiteDomainController::class, 'store'])->name('websites.domains.store');
    Route::delete('websites/{website}/domains/{domain}', [WebsiteDomainController::class, 'destroy'])->name('websites.domains.destroy');
    Route::post('websites/{website}/backup-schedule', [WebsiteToolsController::class, 'updateBackups'])->name('websites.backups.schedule');
    Route::post('websites/{website}/php-settings', [WebsiteToolsController::class, 'updatePhpSettings'])->name('websites.php.settings');
    Route::post('websites/{website}/dns/import', [WebsiteToolsController::class, 'importZone'])->name('websites.dns.import');
    Route::post('websites/{website}/dns/dnssec', [WebsiteToolsController::class, 'enableDnssec'])->name('websites.dns.dnssec');
    Route::post('websites/{website}/wordpress', [WebsiteToolsController::class, 'wordpress'])->name('websites.wordpress');

    Route::get('websites/{website}/advanced', [WebsiteAdvancedController::class, 'show'])->name('websites.advanced');
    Route::post('websites/{website}/runtime/php', [WebsiteAdvancedController::class, 'php'])->name('websites.runtime.php');
    Route::post('websites/{website}/runtime/app', [WebsiteAdvancedController::class, 'app'])->name('websites.runtime.app');
    Route::post('websites/{website}/runtime/stop', [WebsiteAdvancedController::class, 'stop'])->name('websites.runtime.stop');
    Route::post('websites/{website}/security', [WebsiteAdvancedController::class, 'security'])->name('websites.security');
    Route::post('websites/{website}/security/scan', [WebsiteAdvancedController::class, 'scan'])->name('websites.security.scan');
    Route::post('websites/{website}/git', [WebsiteAdvancedController::class, 'gitConnect'])->name('websites.git.connect');
    Route::post('websites/{website}/git/deploy', [WebsiteAdvancedController::class, 'gitDeploy'])->name('websites.git.deploy');
    Route::post('websites/{website}/git/branch', [WebsiteAdvancedController::class, 'gitBranch'])->name('websites.git.branch');
    Route::post('websites/{website}/git/rollback', [WebsiteAdvancedController::class, 'gitRollback'])->name('websites.git.rollback');
    Route::delete('websites/{website}/git', [WebsiteAdvancedController::class, 'gitDisconnect'])->name('websites.git.disconnect');
    Route::post('websites/{website}/staging', [WebsiteAdvancedController::class, 'stagingCreate'])->name('websites.staging.store');
    Route::post('websites/{website}/staging/preview', [WebsiteAdvancedController::class, 'stagingPreview'])->name('websites.staging.preview');
    Route::post('websites/{website}/staging/push', [WebsiteAdvancedController::class, 'stagingPush'])->name('websites.staging.push');
    Route::delete('websites/{website}/staging', [WebsiteAdvancedController::class, 'stagingDestroy'])->name('websites.staging.destroy');
    Route::post('websites/{website}/deliverability/check', [WebsiteAdvancedController::class, 'deliverability'])->name('websites.deliverability.check');
    Route::post('websites/{website}/deliverability/fix', [WebsiteAdvancedController::class, 'fixDeliverability'])->name('websites.deliverability.fix');
    Route::post('websites/{website}/addresses', [WebsiteAdvancedController::class, 'addresses'])->name('websites.addresses');
    Route::post('websites/{website}/backup-targets', [WebsiteAdvancedController::class, 'targetStore'])->name('websites.backup-targets.store');
    Route::delete('websites/{website}/backup-targets/{target}', [WebsiteAdvancedController::class, 'targetDestroy'])->name('websites.backup-targets.destroy');
    Route::post('websites/{website}/backups/{backup}/verify', [WebsiteAdvancedController::class, 'backupVerify'])->name('websites.backups.verify');
    Route::post('websites/{website}/backups/{backup}/restore-new', [WebsiteAdvancedController::class, 'backupRestoreNew'])->name('websites.backups.restore-new');
    Route::post('alerts/read', [WebsiteAdvancedController::class, 'readAlerts'])->name('alerts.read');

    Route::get('websites/{website}/performance', WebsitePerformanceController::class)->name('websites.performance');
    Route::post('websites/{website}/app/install', [WebsiteDepthController::class, 'appInstall'])->name('websites.app.install');
    Route::post('websites/{website}/app/build', [WebsiteDepthController::class, 'appBuild'])->name('websites.app.build');
    Route::post('websites/{website}/app/restart', [WebsiteDepthController::class, 'appRestart'])->name('websites.app.restart');
    Route::post('websites/{website}/ssl/wildcard', [WebsiteDepthController::class, 'sslWildcard'])->name('websites.ssl.wildcard');
    Route::post('websites/{website}/ssl/transport', [WebsiteDepthController::class, 'sslTransport'])->name('websites.ssl.transport');
    Route::post('websites/{website}/dns/dnssec-sign', [WebsiteDepthController::class, 'dnsDnssec'])->name('websites.dns.dnssec-sign');
    Route::post('websites/{website}/dns/secondary', [WebsiteDepthController::class, 'dnsSecondary'])->name('websites.dns.secondary');
    Route::post('websites/{website}/cron/run', [WebsiteDepthController::class, 'cronRun'])->name('websites.cron.run');
    Route::post('websites/{website}/files/trash-purge', [WebsiteDepthController::class, 'trashPurge'])->name('websites.files.trash-purge');
    Route::post('websites/{website}/files/ownership', [WebsiteDepthController::class, 'fileOwnership'])->name('websites.files.ownership');
    Route::post('websites/{website}/wordpress/install', [WebsiteDepthController::class, 'wpInstall'])->name('websites.wordpress.install');
    Route::post('websites/{website}/wordpress/verify', [WebsiteDepthController::class, 'wpVerify'])->name('websites.wordpress.verify');
    Route::post('websites/{website}/wordpress/update-deep', [WebsiteDepthController::class, 'wpUpdate'])->name('websites.wordpress.update-deep');
    Route::post('websites/{website}/wordpress/rollback/{backup}', [WebsiteDepthController::class, 'wpRollback'])->name('websites.wordpress.rollback');
    Route::post('websites/{website}/seats', [WebsiteDepthController::class, 'seats'])->name('websites.seats.store');
    Route::delete('websites/{website}/seats/{member}', [WebsiteDepthController::class, 'revokeSeat'])->name('websites.seats.destroy');
    Route::post('websites/{website}/backups-with-database', [WebsiteDepthController::class, 'backupWithDatabase'])->name('websites.backups.with-database');

    Route::post('mail/rules/catch-all', [MailRuleController::class, 'catchAll'])->name('mail.rules.catch-all');
    Route::post('mail/rules/enforce', [MailRuleController::class, 'enforce'])->name('mail.rules.enforce');
    Route::post('mail/{mailAccount}/send-limit', [MailRuleController::class, 'sendLimit'])->name('mail.send-limit');

    Route::post('billing/{invoice}/renew', [BillingLifecycleController::class, 'renew'])->name('billing.renew');
    Route::post('account/cancel', [BillingLifecycleController::class, 'cancel'])->name('account.cancel');
    Route::post('account/resume', [BillingLifecycleController::class, 'resume'])->name('account.resume');

    Route::get('account/bandwidth', [AccountDataController::class, 'bandwidth'])->name('account.bandwidth');
    Route::post('account/plan', [AccountDataController::class, 'changePlan'])->name('account.plan');
    Route::post('account/export', [AccountDataController::class, 'export'])->name('account.export');
    Route::get('account/export/{file}', [AccountDataController::class, 'download'])
        ->middleware('signed')
        ->name('account.export.download');
    Route::post('account/fail2ban', [AccountDataController::class, 'fail2ban'])->name('account.fail2ban');
    Route::post('cpanel-archive/inspect', [AccountDataController::class, 'inspectArchive'])->name('cpanel-archive.inspect');

    Route::get('websites/{website}/parity', [WebsiteParityController::class, 'show'])->name('websites.parity');
    Route::get('websites/{website}/hosting', [WebsiteParityController::class, 'page'])->name('websites.hosting');
    Route::post('websites/{website}/publish-host', [WebsiteParityController::class, 'applyHost'])->name('websites.publish-host');
    Route::post('websites/{website}/redirects', [WebsiteParityController::class, 'redirectStore'])->name('websites.redirects.store');
    Route::delete('websites/{website}/redirects/{redirect}', [WebsiteParityController::class, 'redirectDestroy'])->name('websites.redirects.destroy');
    Route::post('websites/{website}/error-pages', [WebsiteParityController::class, 'errorPageStore'])->name('websites.error-pages.store');
    Route::delete('websites/{website}/error-pages/{code}', [WebsiteParityController::class, 'errorPageDestroy'])->name('websites.error-pages.destroy');
    Route::post('websites/{website}/php-extensions', [WebsiteParityController::class, 'phpExtensions'])->name('websites.php-extensions');
    Route::put('websites/{website}/env', [WebsiteParityController::class, 'env'])->name('websites.env.update');
    Route::post('websites/{website}/admin-allow-list', [WebsiteParityController::class, 'adminAllowList'])->name('websites.security.allow-list');
    Route::post('websites/{website}/modsecurity', [WebsiteParityController::class, 'modSecurity'])->name('websites.security.modsecurity');
    Route::post('websites/{website}/dns/propagation', [WebsiteParityController::class, 'dnsPropagation'])->name('websites.dns.propagation');
    Route::post('websites/{website}/antivirus', [WebsiteParityController::class, 'antivirus'])->name('websites.antivirus');
    Route::post('websites/{website}/resource-limits', [WebsiteParityController::class, 'resourceLimits'])->name('websites.resource-limits');

    Route::get('websites/{website}/backups/{backup}/archive', [BackupArchiveController::class, 'index'])->name('websites.backups.archive');
    Route::post('websites/{website}/backups/{backup}/archive/restore', [BackupArchiveController::class, 'restore'])->name('websites.backups.archive.restore');

    Route::get('remote-databases', [RemoteDatabaseController::class, 'index'])->name('databases.remote');
    Route::post('remote-databases', [RemoteDatabaseController::class, 'store'])->name('databases.remote.store');
    Route::delete('remote-databases/{remote}', [RemoteDatabaseController::class, 'destroy'])->name('databases.remote.destroy');
    Route::post('databases/{database}/users/{databaseUser}/privileges', [RemoteDatabaseController::class, 'privileges'])->name('databases.users.privileges');

    Route::get('mail/quarantine', [MailParityController::class, 'page'])->name('mail.quarantine.index');
    Route::get('mail/migrations', [MailParityController::class, 'migrations'])->name('mail.migrations');
    Route::post('mail/{mailAccount}/migrate', [MailParityController::class, 'migrate'])->name('mail.migrate');
    Route::post('mail/migrations/{migration}/report', [MailParityController::class, 'report'])->name('mail.migrations.report');
    Route::post('mail/migrations/{migration}/resume', [MailParityController::class, 'resume'])->name('mail.migrations.resume');
    Route::post('mail/migrations/{migration}/verify', [MailParityController::class, 'verify'])->name('mail.migrations.verify');
    Route::get('mail/{mailAccount}/quarantine', [MailParityController::class, 'quarantine'])->name('mail.quarantine');
    Route::post('mail/quarantine/{quarantine}/release', [MailParityController::class, 'release'])->name('mail.quarantine.release');
    Route::post('mail/quarantine/{quarantine}/discard', [MailParityController::class, 'discard'])->name('mail.quarantine.discard');
    Route::post('mail/{mailAccount}/spam-score', [MailParityController::class, 'spamScore'])->name('mail.spam-score');
    Route::post('mail/{mailAccount}/antivirus', [MailParityController::class, 'antivirus'])->name('mail.antivirus');

    Route::post('websites/{website}/files/compress', [WebsiteFileToolsController::class, 'compress'])->name('websites.files.compress');
    Route::post('websites/{website}/files/extract', [WebsiteFileToolsController::class, 'extract'])->name('websites.files.extract');
    Route::post('websites/{website}/files/chmod', [WebsiteFileToolsController::class, 'chmod'])->name('websites.files.chmod');
    Route::get('websites/{website}/files/search', [WebsiteFileToolsController::class, 'search'])->name('websites.files.search');
    Route::post('websites/{website}/files/trash', [WebsiteFileToolsController::class, 'trash'])->name('websites.files.trash');
    Route::post('websites/{website}/files/trash/{name}/restore', [WebsiteFileToolsController::class, 'restoreTrash'])->name('websites.files.trash.restore');
    Route::get('websites/{website}/files/download-zip', [WebsiteFileToolsController::class, 'downloadZip'])->name('websites.files.download-zip');

    Route::post('websites/{website}/dns/template', [DnsToolkitController::class, 'template'])->name('websites.dns.template');
    Route::post('websites/{website}/dns/axfr', [DnsToolkitController::class, 'axfr'])->name('websites.dns.axfr');
    Route::post('websites/{website}/dns/ptr', [DnsToolkitController::class, 'ptr'])->name('websites.dns.ptr');
    Route::post('websites/{website}/dns/rollover', [DnsToolkitController::class, 'rollover'])->name('websites.dns.rollover');

    Route::post('mail/domains', [MailDomainController::class, 'update'])->name('mail.domains.update');
    Route::post('account/preferences', [AccountController::class, 'preferences'])->name('account.preferences');

    Route::post('websites/{website}/files/write', [WebsiteFilesController::class, 'write'])->name('websites.files.write');
    Route::post('websites/{website}/files/upload', [WebsiteFilesController::class, 'upload'])->name('websites.files.upload');
    Route::post('websites/{website}/files/mkdir', [WebsiteFilesController::class, 'mkdir'])->name('websites.files.mkdir');
    Route::post('websites/{website}/files/delete', [WebsiteFilesController::class, 'destroy'])->name('websites.files.destroy');
    Route::post('websites/{website}/files/rename', [WebsiteFilesController::class, 'rename'])->name('websites.files.rename');

    Route::post('websites/{website}/apps', [WebsiteAppsController::class, 'store'])->name('websites.apps.store');
    Route::delete('websites/{website}/apps/{install}', [WebsiteAppsController::class, 'destroy'])->name('websites.apps.destroy');

    Route::post('websites/{website}/cron', [CronJobController::class, 'store'])->name('websites.cron.store');
    Route::put('websites/{website}/cron/{job}', [CronJobController::class, 'update'])->name('websites.cron.update');
    Route::delete('websites/{website}/cron/{job}', [CronJobController::class, 'destroy'])->name('websites.cron.destroy');
    Route::post('websites/{website}/cron/apply', [CronJobController::class, 'apply'])->name('websites.cron.apply');

    Route::post('websites/bulk', [WebsiteController::class, 'bulk'])->name('websites.bulk');
    Route::post('websites/{website}/convert', [WebsiteController::class, 'convert'])->name('websites.convert');
    Route::post('websites/{website}/php', [WebsiteController::class, 'updatePhp'])->name('websites.php');
    Route::post('websites/{website}/backups', [WebsiteController::class, 'storeBackup'])->name('websites.backups.store');
    Route::get('websites/{website}/backups/{backup}/download', [WebsiteController::class, 'downloadBackup'])->name('websites.backups.download');
    Route::post('websites/{website}/backups/{backup}/restore', [WebsiteController::class, 'restoreBackup'])->name('websites.backups.restore');
    Route::delete('websites/{website}/backups/{backup}', [WebsiteController::class, 'destroyBackup'])->name('websites.backups.destroy');
    Route::resource('websites', WebsiteController::class)->except(['create', 'edit']);

    Route::resource('databases', DatabaseInstanceController::class)
        ->except(['show', 'create', 'edit'])
        ->middleware('stack.component:database');
    Route::post('databases/{database}/dump', [DatabaseInstanceController::class, 'dump'])->name('databases.dump');
    Route::post('databases/{database}/restore', [DatabaseInstanceController::class, 'restore'])->name('databases.restore');
    Route::post('databases/{database}/users', [DatabaseInstanceController::class, 'storeUser'])->name('databases.users.store');
    Route::delete('databases/{database}/users/{databaseUser}', [DatabaseInstanceController::class, 'destroyUser'])->name('databases.users.destroy');
    Route::get('databases/{database}/phpmyadmin', [DatabaseInstanceController::class, 'phpmyadmin'])
        ->middleware('signed')
        ->name('databases.phpmyadmin');

    Route::post('mail/apply', [MailAccountController::class, 'apply'])->name('mail.apply');
    Route::post('mail/usage', [MailOpsController::class, 'refresh'])->name('mail.usage');
    Route::get('mail/queue', [MailOpsController::class, 'queue'])->name('mail.queue');
    Route::get('mail/{mailAccount}/log', [MailOpsController::class, 'log'])->name('mail.log');
    Route::post('mail/{mailAccount}/webmail', [MailOpsController::class, 'webmail'])->name('mail.webmail');

    Route::resource('mail', MailAccountController::class)
        ->parameters(['mail' => 'mailAccount'])
        ->except(['show', 'create', 'edit'])
        ->middleware('stack.component:mail');

    Route::resource('ftp', FtpAccountController::class)
        ->parameters(['ftp' => 'ftpAccount'])
        ->except(['show', 'create', 'edit'])
        ->middleware('stack.component:ftp');

    Route::get('services', ServiceController::class)->name('services');

    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function (): void {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::post('users/bulk', [UserController::class, 'bulk'])->name('users.bulk');
        Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::get('users/{user}/invite', [UserController::class, 'invite'])->name('users.invite');
        Route::post('users/{user}/impersonate', [UserController::class, 'impersonate'])->name('users.impersonate');
        Route::post('users/{user}/sessions', [UserController::class, 'sessions'])->name('users.sessions');
        Route::post('users/{user}/two-factor', [UserController::class, 'resetTwoFactor'])->name('users.two-factor-reset');
        Route::get('servers', [ServerController::class, 'index'])->name('servers.index');
        Route::post('servers', [ServerController::class, 'store'])->name('servers.store');
        Route::put('servers/{server}', [ServerController::class, 'update'])->name('servers.update');
        Route::delete('servers/{server}', [ServerController::class, 'destroy'])->name('servers.destroy');
        Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
        Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
        Route::put('plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
        Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
        Route::get('commands', CommandController::class)->name('commands');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('users/{user}/status', [UserController::class, 'status'])->name('users.status');
        Route::post('users/{user}/password', [UserController::class, 'password'])->name('users.password');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::get('activity', ActivityController::class)->name('activity');
        Route::get('audit', AuditController::class)->name('audit');
        Route::get('activity/export', [ActivityController::class, 'export'])->name('activity.export');

        Route::post('users/import', [AccountBundleController::class, 'import'])->name('users.import');
        Route::get('users/{user}/export', [AccountBundleController::class, 'export'])->name('users.export');

        Route::get('host-tasks', [HostTaskController::class, 'index'])->name('host-tasks.index');
        Route::post('host-tasks/run', [HostTaskController::class, 'runAll'])->name('host-tasks.run-all');
        Route::post('host-tasks/{task}/run', [HostTaskController::class, 'run'])->name('host-tasks.run');
        Route::post('host-tasks/{task}/retry', [HostTaskController::class, 'retry'])->name('host-tasks.retry');

        Route::get('api-log', ApiLogController::class)->name('api-log');
        Route::get('whmcs', WhmcsController::class)->name('whmcs');

        Route::get('health', [HealthController::class, 'index'])->name('health.index');
        Route::post('health/restart', [HealthController::class, 'restart'])->name('health.restart');
        Route::get('security', [SecurityController::class, 'index'])->name('security.index');
        Route::delete('security/{blocked}', [SecurityController::class, 'unblock'])->name('security.unblock');
        Route::get('import', [ImportController::class, 'index'])->name('import.index');
        Route::post('import', [ImportController::class, 'store'])->name('import.store');

        Route::get('provision', [ProvisionController::class, 'index'])->name('provision.index');
        Route::post('servers/{server}/worker', [ProvisionController::class, 'worker'])->name('servers.worker');
        Route::put('servers/{server}/roles', [ProvisionController::class, 'roles'])->name('servers.roles');
        Route::post('servers/{server}/ping', [ProvisionController::class, 'ping'])->name('servers.ping');
        Route::get('openapi', [ApiDocsController::class, 'download'])->name('openapi');

        Route::get('transfers', [TransferController::class, 'index'])->name('transfers.index');
        Route::post('users/{user}/transfer', [TransferController::class, 'store'])->name('users.transfer');
        Route::post('transfers/{transfer}/verify', [TransferController::class, 'verify'])->name('transfers.verify');
        Route::post('transfers/{transfer}/complete', [TransferController::class, 'complete'])->name('transfers.complete');
        Route::post('transfers/{transfer}/cancel', [TransferController::class, 'cancel'])->name('transfers.cancel');
        Route::post('users/{user}/erase', [TransferController::class, 'erase'])->name('users.erase');

        Route::get('wordpress', [WordPressController::class, 'index'])->name('wordpress.index');
        Route::post('wordpress/audit', [WordPressController::class, 'store'])->name('wordpress.audit');
    });
});
