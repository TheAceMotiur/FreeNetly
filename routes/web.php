<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminLogsController;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CronJobController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatabaseController;
use App\Http\Controllers\DnssecController;
use App\Http\Controllers\DnsZoneController;
use App\Http\Controllers\DomainController;
use App\Http\Controllers\EmailToolsController;
use App\Http\Controllers\FileManagerController;
use App\Http\Controllers\FirewallController;
use App\Http\Controllers\FtpController;
use App\Http\Controllers\GitController;
use App\Http\Controllers\HostingPackageController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\MailController;
use App\Http\Controllers\MailDeliveryController;
use App\Http\Controllers\NetworkToolController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PanelUpdateController;
use App\Http\Controllers\ParkedDomainController;
use App\Http\Controllers\PasswordChangeController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PhpMyAdminController;
use App\Http\Controllers\PhpSelectorController;
use App\Http\Controllers\QuotaController;
use App\Http\Controllers\RedirectController;
use App\Http\Controllers\ResellerController;
use App\Http\Controllers\ResellerPanelController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SlowTasksController;
use App\Http\Controllers\SslController;
use App\Http\Controllers\SubdomainController;
use App\Http\Controllers\TerminalController;
use App\Http\Controllers\TwoFactorChallengeController;
use App\Http\Controllers\UserAccountController;
use App\Http\Controllers\UserApiTokenController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserDnsController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\WordPressController;
use Illuminate\Support\Facades\Route;

/**
 * The E-mail tool pages. Each page has its own address in the user panel and
 * in the admin panel.
 */
$emailToolRoutes = function (string $prefix, string $uri): void {
    Route::get($uri.'/routing', [EmailToolsController::class, 'routing'])->name($prefix.'.routing');
    Route::post($uri.'/routing/{website}', [EmailToolsController::class, 'saveRouting'])->name($prefix.'.routing.save');
    Route::get($uri.'/forwarders', [EmailToolsController::class, 'forwarders'])->name($prefix.'.forwarders');
    Route::get($uri.'/autoresponders', [EmailToolsController::class, 'autoresponders'])->name($prefix.'.autoresponders');
    Route::get($uri.'/default-address', [EmailToolsController::class, 'defaultAddress'])->name($prefix.'.default-address');
    Route::get($uri.'/mailing-lists', [EmailToolsController::class, 'lists'])->name($prefix.'.lists');
    Route::post($uri.'/mailing-lists', [EmailToolsController::class, 'listStore'])->name($prefix.'.lists.store');
    Route::delete($uri.'/mailing-lists/{list}', [EmailToolsController::class, 'listDestroy'])->name($prefix.'.lists.destroy');
    Route::post($uri.'/mailing-lists/{list}/members', [EmailToolsController::class, 'listMemberStore'])->name($prefix.'.lists.members.store');
    Route::delete($uri.'/mailing-lists/members/{member}', [EmailToolsController::class, 'listMemberDestroy'])->name($prefix.'.lists.members.destroy');
    Route::get($uri.'/track-delivery', [EmailToolsController::class, 'trackDelivery'])->name($prefix.'.track-delivery');
    Route::get($uri.'/global-filters', [EmailToolsController::class, 'globalFilters'])->name($prefix.'.global-filters');
    Route::get($uri.'/email-filters', [EmailToolsController::class, 'emailFilters'])->name($prefix.'.email-filters');
    Route::post($uri.'/filters', [EmailToolsController::class, 'filtersStore'])->name($prefix.'.filters.store');
    Route::delete($uri.'/filters/{filter}', [EmailToolsController::class, 'filtersDestroy'])->name($prefix.'.filters.destroy');
    Route::get($uri.'/deliverability', [EmailToolsController::class, 'deliverability'])->name($prefix.'.deliverability');
    Route::get($uri.'/address-importer', [EmailToolsController::class, 'addressImporter'])->name($prefix.'.address-importer');
    Route::post($uri.'/address-importer', [EmailToolsController::class, 'addressImporterRun'])->name($prefix.'.address-importer.import');
    Route::get($uri.'/spam-filters', [EmailToolsController::class, 'spamFilters'])->name($prefix.'.spam-filters');
    Route::get($uri.'/encryption', [EmailToolsController::class, 'encryption'])->name($prefix.'.encryption');
    Route::get($uri.'/boxtrapper', [EmailToolsController::class, 'boxtrapper'])->name($prefix.'.boxtrapper');
    Route::post($uri.'/boxtrapper/{mailbox}', [EmailToolsController::class, 'boxtrapperSave'])->name($prefix.'.boxtrapper.save');
    Route::get($uri.'/calendars-config', [EmailToolsController::class, 'calendarsConfig'])->name($prefix.'.calendars-config');
    Route::post($uri.'/calendars-config/install', [EmailToolsController::class, 'calendarsInstall'])->name($prefix.'.calendars-config.install');
    Route::post($uri.'/calendars-config/password/{mailbox}', [EmailToolsController::class, 'calendarsPassword'])->name($prefix.'.calendars-config.password');
    Route::get($uri.'/calendars-sharing', [EmailToolsController::class, 'calendarsSharing'])->name($prefix.'.calendars-sharing');
    Route::post($uri.'/calendars-sharing', [EmailToolsController::class, 'calendarsShareStore'])->name($prefix.'.calendars-sharing.store');
    Route::delete($uri.'/calendars-sharing/{share}', [EmailToolsController::class, 'calendarsShareDestroy'])->name($prefix.'.calendars-sharing.destroy');
    Route::get($uri.'/calendars-management', [EmailToolsController::class, 'calendarsManagement'])->name($prefix.'.calendars-management');
    Route::get($uri.'/email-disk-usage', [EmailToolsController::class, 'diskUsage'])->name($prefix.'.email-disk-usage');
};

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.store');
});

Route::get('/two-factor', [TwoFactorChallengeController::class, 'show'])->name('two-factor.show');
Route::post('/two-factor', [TwoFactorChallengeController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('two-factor.store');

// The admin panel and the user panel have separate sessions. An impersonation
// started on the admin port opens the account on the user port with a
// one-time token.
Route::get('/impersonate/handoff', [ImpersonationController::class, 'handoff'])
    ->middleware('user.port')
    ->name('impersonate.handoff');

Route::middleware(['auth', 'impersonation', 'active', 'session.timeout', 'password.changed'])->group(function () use ($emailToolRoutes) {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/impersonate/leave', [ImpersonationController::class, 'leave'])->name('impersonate.leave');

    Route::get('/password', [PasswordChangeController::class, 'show'])->name('password.change');
    Route::post('/password', [PasswordChangeController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.change.store');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Admin single sign-on for phpMyAdmin. It works on both panel ports.
    Route::get('/phpmyadmin-signon', [PhpMyAdminController::class, 'signon'])->name('phpmyadmin.signon');

    // User panel, port 2083.
    Route::middleware('user.port')->group(function () use ($emailToolRoutes) {
        Route::get('/ssl', [SslController::class, 'index'])->name('ssl.index');
        Route::post('/ssl/websites/{website}/secure', [SslController::class, 'secureWebsite'])->name('ssl.websites.secure');
        Route::post('/ssl/websites/{website}/https-only', [SslController::class, 'httpsOnly'])->name('ssl.websites.https-only');
        Route::post('/ssl/subdomains/{subdomain}/secure', [SslController::class, 'secureSubdomain'])->name('ssl.subdomains.secure');

        Route::get('/websites', [WebsiteController::class, 'index'])->name('websites.index');
        Route::post('/websites', [WebsiteController::class, 'store'])->name('websites.store');
        Route::post('/websites/{website}/toggle', [WebsiteController::class, 'toggle'])->name('websites.toggle');
        Route::post('/websites/{website}/secure', [WebsiteController::class, 'secure'])->name('websites.secure');
        Route::get('/websites/{website}/check', [WebsiteController::class, 'check'])->name('websites.check');
        Route::post('/websites/{website}/https-only', [WebsiteController::class, 'httpsOnly'])->name('websites.https-only');
        Route::post('/websites/{website}/php', [WebsiteController::class, 'changePhp'])->name('websites.php');
        Route::post('/websites/{website}/domain', [WebsiteController::class, 'changeDomain'])->name('websites.domain');
        Route::get('/websites/{website}/php-settings', [WebsiteController::class, 'phpSettingsForm'])->name('websites.php-settings');
        Route::post('/websites/{website}/php-settings', [WebsiteController::class, 'phpSettings'])->name('websites.php-settings.store');
        Route::get('/php', [PhpSelectorController::class, 'index'])->name('php-selector.index');
        Route::post('/websites/{website}/php-selector', [PhpSelectorController::class, 'update'])->name('websites.php-selector.update');
        Route::post('/websites/{website}/scan', [WebsiteController::class, 'scan'])->name('websites.scan');
        Route::post('/websites/{website}/waf', [WebsiteController::class, 'waf'])->name('websites.waf');
        Route::get('/websites/{website}/logs', [WebsiteController::class, 'logs'])->name('websites.logs');
        Route::post('/websites/{website}/backup', [WebsiteController::class, 'backup'])->name('websites.backup');
        Route::post('/websites/{website}/staging', [WebsiteController::class, 'staging'])->name('websites.staging');
        Route::post('/websites/{website}/staging/remove', [WebsiteController::class, 'removeStaging'])->name('websites.staging.remove');
        Route::post('/websites/{website}/push', [WebsiteController::class, 'push'])->name('websites.push');
        Route::post('/websites/{website}/rollback', [WebsiteController::class, 'rollback'])->name('websites.rollback');
        Route::get('/websites/{website}/tools', [WebsiteController::class, 'toolsForm'])->name('websites.tools');
        Route::post('/websites/{website}/tools', [WebsiteController::class, 'toolsStore'])->name('websites.tools.store');
        Route::post('/websites/{website}/tools/{rule}/delete', [WebsiteController::class, 'toolsDestroy'])->name('websites.tools.destroy');
        Route::delete('/websites/{website}', [WebsiteController::class, 'destroy'])->name('websites.destroy');

        Route::get('/databases', [DatabaseController::class, 'index'])->name('databases.index');
        Route::get('/databases/wizard', [DatabaseController::class, 'wizard'])->name('databases.wizard');
        Route::post('/databases/wizard', [DatabaseController::class, 'wizardStore'])->name('databases.wizard.store');
        Route::get('/databases/remote', [DatabaseController::class, 'remote'])->name('databases.remote');
        Route::post('/databases/remote', [DatabaseController::class, 'remoteStore'])->name('databases.remote.store');
        Route::delete('/databases/remote/{remoteHost}', [DatabaseController::class, 'remoteDestroy'])->name('databases.remote.destroy');
        Route::post('/databases/backups/{databaseBackup}/restore', [DatabaseController::class, 'backupRestore'])->name('databases.backup.restore');
        Route::post('/databases/backups/{databaseBackup}/offsite', [DatabaseController::class, 'backupOffsite'])->name('databases.backup.offsite');
        Route::get('/databases/backups/{databaseBackup}/download', [DatabaseController::class, 'backupDownload'])->name('databases.backup.download');
        Route::delete('/databases/backups/{databaseBackup}', [DatabaseController::class, 'backupDestroy'])->name('databases.backup.destroy');
        Route::post('/databases', [DatabaseController::class, 'store'])->name('databases.store');
        Route::post('/databases/{database}/backup', [DatabaseController::class, 'backup'])->name('databases.backup');
        Route::post('/databases/{database}/password', [DatabaseController::class, 'password'])->name('databases.password');
        Route::delete('/databases/{database}', [DatabaseController::class, 'destroy'])->name('databases.destroy');

        Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [BackupController::class, 'store'])->name('backups.store');
        Route::get('/backups/{backup}/download', [BackupController::class, 'download'])->name('backups.download');
        Route::post('/backups/{backup}/verify', [BackupController::class, 'verify'])->name('backups.verify');
        Route::delete('/backups/{backup}', [BackupController::class, 'destroy'])->name('backups.destroy');

        Route::get('/cron', [CronJobController::class, 'index'])->name('cron.index');
        Route::post('/cron', [CronJobController::class, 'store'])->name('cron.store');
        Route::post('/cron/{job}', [CronJobController::class, 'update'])->name('cron.update');
        Route::post('/cron/{job}/toggle', [CronJobController::class, 'toggle'])->name('cron.toggle');
        Route::post('/cron/{job}/run', [CronJobController::class, 'runNow'])->name('cron.run');
        Route::delete('/cron/{job}', [CronJobController::class, 'destroy'])->name('cron.destroy');

        Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
        Route::post('/services/restart', [ServiceController::class, 'restart'])->name('services.restart');

        Route::get('/files/search', [FileManagerController::class, 'search'])->name('files.search');
        Route::get('/files', [FileManagerController::class, 'pick'])->name('files.index');
        Route::get('/websites/{website}/files/download', [FileManagerController::class, 'download'])->name('files.download');
        Route::post('/websites/{website}/files/bulk', [FileManagerController::class, 'bulk'])->name('files.bulk');
        Route::post('/websites/{website}/files/copy', [FileManagerController::class, 'copy'])->name('files.copy');
        Route::post('/websites/{website}/files/move', [FileManagerController::class, 'move'])->name('files.move');
        Route::post('/websites/{website}/files/archive', [FileManagerController::class, 'archive'])->name('files.archive');
        Route::post('/websites/{website}/files/extract', [FileManagerController::class, 'extract'])->name('files.extract');
        Route::post('/websites/{website}/files/chmod', [FileManagerController::class, 'chmod'])->name('files.chmod');
        Route::get('/websites/{website}/files', [FileManagerController::class, 'browse'])->name('files.browse');
        Route::get('/websites/{website}/files/tree', [FileManagerController::class, 'tree'])->name('files.tree');
        Route::get('/websites/{website}/files/open', [FileManagerController::class, 'open'])->name('files.open');
        Route::post('/websites/{website}/files/upload', [FileManagerController::class, 'upload'])->name('files.upload');
        Route::post('/websites/{website}/files/folder', [FileManagerController::class, 'folder'])->name('files.folder');
        Route::post('/websites/{website}/files/new', [FileManagerController::class, 'newFile'])->name('files.new');
        Route::get('/websites/{website}/files/edit', [FileManagerController::class, 'edit'])->name('files.edit');
        Route::get('/websites/{website}/files/preview', [FileManagerController::class, 'preview'])->name('files.preview');
        Route::post('/websites/{website}/files/save', [FileManagerController::class, 'save'])->name('files.save');
        Route::post('/websites/{website}/files/delete', [FileManagerController::class, 'delete'])->name('files.delete');
        Route::post('/websites/{website}/files/rename', [FileManagerController::class, 'rename'])->name('files.rename');

        Route::get('/mail', [MailController::class, 'index'])->name('mail.index');
        $emailToolRoutes('mail', '/mail');
        Route::post('/mail', [MailController::class, 'store'])->name('mail.store');
        Route::delete('/mail/{mailbox}', [MailController::class, 'destroy'])->name('mail.destroy');
        Route::post('/mail/{mailbox}/toggle', [MailController::class, 'toggle'])->name('mail.toggle');
        Route::post('/mail/{mailbox}/password', [MailController::class, 'password'])->name('mail.password');
        Route::post('/mail/{mailbox}/quota', [MailController::class, 'quota'])->name('mail.quota');
        Route::get('/mail/{mailbox}/webmail', [MailController::class, 'webmail'])->name('mail.webmail');
        Route::post('/mail/aliases', [MailController::class, 'aliasStore'])->name('mail.aliases.store');
        Route::post('/mail/catch-all', [MailController::class, 'catchAll'])->name('mail.catch-all');
        Route::delete('/mail/catch-all/{website}', [MailController::class, 'catchAllDestroy'])->name('mail.catch-all.delete');
        Route::delete('/mail/aliases/{alias}', [MailController::class, 'aliasDestroy'])->name('mail.aliases.destroy');
        Route::post('/mail/protection/{website}', [MailController::class, 'protection'])->name('mail.protection');
        Route::post('/mail/protection/{website}/rules', [MailController::class, 'ruleStore'])->name('mail.protection.rules.store');
        Route::delete('/mail/protection-rules/{rule}', [MailController::class, 'ruleDestroy'])->name('mail.protection.rules.destroy');
        Route::post('/mail/{mailbox}/autoresponder', [MailController::class, 'autoresponder'])->name('mail.autoresponder');

        Route::get('/ftp', [FtpController::class, 'index'])->name('ftp.index');
        Route::get('/ftp/add', [FtpController::class, 'add'])->name('ftp.add');
        Route::get('/ftp/connections', [FtpController::class, 'connections'])->name('ftp.connections');
        Route::post('/ftp', [FtpController::class, 'store'])->name('ftp.store');
        Route::delete('/ftp/connections/{pid}', [FtpController::class, 'disconnect'])->name('ftp.disconnect')->whereNumber('pid');
        Route::delete('/ftp/{ftpAccount}', [FtpController::class, 'destroy'])->name('ftp.destroy');
        Route::post('/ftp/{ftpAccount}/password', [FtpController::class, 'password'])->name('ftp.password');

        Route::get('/domains', [DomainController::class, 'index'])->name('domains.index');
        Route::get('/domains/add', [DomainController::class, 'add'])->name('domains.add');
        Route::get('/domains/addon', [DomainController::class, 'addon'])->name('domains.addon');

        Route::get('/domains/subdomains', [SubdomainController::class, 'index'])->name('subdomains.index');
        Route::post('/domains/subdomains', [SubdomainController::class, 'store'])->name('subdomains.store');
        Route::post('/domains/subdomains/{subdomain}/secure', [SubdomainController::class, 'secure'])->name('subdomains.secure');
        Route::delete('/domains/subdomains/{subdomain}', [SubdomainController::class, 'destroy'])->name('subdomains.destroy');

        Route::get('/domains/aliases', [ParkedDomainController::class, 'index'])->name('aliases.index');

        Route::get('/domains/redirects', [RedirectController::class, 'index'])->name('redirects.index');
        Route::post('/domains/redirects', [RedirectController::class, 'store'])->name('redirects.store');
        Route::delete('/domains/redirects/{rule}', [RedirectController::class, 'destroy'])->name('redirects.destroy');

        Route::get('/domains/network-tools', [NetworkToolController::class, 'index'])->name('network-tools.index');
        Route::post('/domains/network-tools', [NetworkToolController::class, 'run'])->name('network-tools.run');

        Route::get('/domains/dnssec', [DnssecController::class, 'index'])->name('dnssec.index');
        Route::post('/domains/dnssec/{zone}/enable', [DnssecController::class, 'enable'])->name('dnssec.enable');
        Route::post('/domains/dnssec/{zone}/refresh', [DnssecController::class, 'refresh'])->name('dnssec.refresh');
        Route::post('/domains/dnssec/{zone}/disable', [DnssecController::class, 'disable'])->name('dnssec.disable');

        Route::get('/parked-domains', [ParkedDomainController::class, 'index'])->name('parked.index');
        Route::post('/parked-domains', [ParkedDomainController::class, 'store'])->name('parked.store');
        Route::delete('/parked-domains/{parkedDomain}', [ParkedDomainController::class, 'destroy'])->name('parked.destroy');

        Route::get('/dns', [UserDnsController::class, 'index'])->name('dns.index');
        Route::post('/dns', [UserDnsController::class, 'store'])->name('dns.store');
        Route::post('/dns/{zone}/records', [UserDnsController::class, 'recordStore'])->name('dns.records.store');
        Route::put('/dns/{zone}/records/{record}', [UserDnsController::class, 'recordUpdate'])->name('dns.records.update');
        Route::delete('/dns/{zone}/records/{record}', [UserDnsController::class, 'recordDestroy'])->name('dns.records.destroy');

        Route::middleware('reseller')->group(function () {
            Route::get('/reseller', [ResellerPanelController::class, 'index'])->name('reseller.index');
            Route::post('/reseller/accounts', [ResellerPanelController::class, 'store'])->name('reseller.accounts.store');
            Route::post('/reseller/accounts/bulk', [ResellerPanelController::class, 'bulk'])->name('reseller.accounts.bulk');
            Route::post('/reseller/accounts/{account}/suspend', [ResellerPanelController::class, 'suspend'])->name('reseller.accounts.suspend');
            Route::post('/reseller/accounts/{account}/resume', [ResellerPanelController::class, 'resume'])->name('reseller.accounts.resume');
            Route::post('/reseller/accounts/{account}/password', [ResellerPanelController::class, 'password'])->name('reseller.accounts.password');
            Route::post('/reseller/accounts/{account}/reset-link', [ResellerPanelController::class, 'resetLink'])->name('reseller.accounts.reset-link');
            Route::post('/reseller/accounts/{account}/package', [ResellerPanelController::class, 'package'])->name('reseller.accounts.package');
            Route::delete('/reseller/accounts/{account}', [ResellerPanelController::class, 'destroy'])->name('reseller.accounts.destroy');
        });

        Route::get('/git', [GitController::class, 'index'])->name('git.index');
        Route::post('/websites/{website}/git/key', [GitController::class, 'key'])->name('git.key');
        Route::post('/websites/{website}/git', [GitController::class, 'deploy'])->name('git.deploy');

        Route::get('/wordpress', [WordPressController::class, 'index'])->name('wordpress.index');
        Route::post('/wordpress', [WordPressController::class, 'store'])->name('wordpress.store');
        Route::post('/wordpress/{website}/uninstall', [WordPressController::class, 'destroy'])->name('wordpress.uninstall');

        Route::get('/account', [UserAccountController::class, 'show'])->name('account.show');
        Route::post('/account', [UserAccountController::class, 'update'])->name('account.update');
        Route::get('/account/activity', [UserAccountController::class, 'activity'])->name('account.activity');

        Route::get('/api-tokens', [UserApiTokenController::class, 'index'])->name('api-tokens.index');
        Route::post('/api-tokens', [UserApiTokenController::class, 'store'])->name('api-tokens.store');
        Route::delete('/api-tokens/{token}', [UserApiTokenController::class, 'destroy'])->name('api-tokens.destroy');

        Route::get('/security', [SecurityController::class, 'index'])->name('security.index');
        Route::post('/security/enable', [SecurityController::class, 'enable'])->name('security.enable');
        Route::post('/security/confirm', [SecurityController::class, 'confirm'])->name('security.confirm');
        Route::post('/security/disable', [SecurityController::class, 'disable'])->name('security.disable');
        Route::post('/security/recovery-codes', [SecurityController::class, 'recoveryCodes'])->name('security.recovery-codes');
    });

    // Admin panel, port 2087.
    Route::middleware(['admin', 'admin.port', 'admin.ip'])->group(function () use ($emailToolRoutes) {
        Route::get('/admin', [AdminController::class, 'index'])->name('admin.index');
        Route::get('/logs', [AdminLogsController::class, 'index'])->name('admin.logs');

        Route::get('/admin/ssl', [SslController::class, 'adminIndex'])->name('admin.ssl.index');
        Route::post('/admin/ssl/websites/{website}/secure', [SslController::class, 'secureWebsite'])->name('admin.ssl.websites.secure');
        Route::post('/admin/ssl/websites/{website}/https-only', [SslController::class, 'httpsOnly'])->name('admin.ssl.websites.https-only');
        Route::post('/admin/ssl/subdomains/{subdomain}/secure', [SslController::class, 'secureSubdomain'])->name('admin.ssl.subdomains.secure');
        Route::post('/admin/ssl/renew', [SslController::class, 'renew'])->name('admin.ssl.renew');

        Route::get('/admin/databases', [DatabaseController::class, 'index'])->name('admin.databases.index');
        Route::get('/admin/databases/wizard', [DatabaseController::class, 'wizard'])->name('admin.databases.wizard');
        Route::post('/admin/databases/wizard', [DatabaseController::class, 'wizardStore'])->name('admin.databases.wizard.store');
        Route::post('/admin/databases/backups/{databaseBackup}/offsite', [DatabaseController::class, 'backupOffsite'])->name('admin.databases.backup.offsite');
        Route::get('/admin/databases/remote', [DatabaseController::class, 'remote'])->name('admin.databases.remote');
        Route::post('/admin/databases/remote', [DatabaseController::class, 'remoteStore'])->name('admin.databases.remote.store');
        Route::delete('/admin/databases/remote/{remoteHost}', [DatabaseController::class, 'remoteDestroy'])->name('admin.databases.remote.destroy');
        Route::post('/admin/databases/backups/{databaseBackup}/restore', [DatabaseController::class, 'backupRestore'])->name('admin.databases.backup.restore');
        Route::get('/admin/databases/backups/{databaseBackup}/download', [DatabaseController::class, 'backupDownload'])->name('admin.databases.backup.download');
        Route::delete('/admin/databases/backups/{databaseBackup}', [DatabaseController::class, 'backupDestroy'])->name('admin.databases.backup.destroy');
        Route::post('/admin/databases', [DatabaseController::class, 'store'])->name('admin.databases.store');
        Route::post('/admin/databases/{database}/backup', [DatabaseController::class, 'backup'])->name('admin.databases.backup');
        Route::post('/admin/databases/{database}/password', [DatabaseController::class, 'password'])->name('admin.databases.password');
        Route::delete('/admin/databases/{database}', [DatabaseController::class, 'destroy'])->name('admin.databases.destroy');

        Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('/accounts', [AccountController::class, 'store'])->name('accounts.store');
        Route::post('/accounts/bulk', [AccountController::class, 'bulk'])->name('accounts.bulk');
        Route::post('/accounts/{account}/suspend', [AccountController::class, 'suspend'])->name('accounts.suspend');
        Route::post('/accounts/{account}/resume', [AccountController::class, 'resume'])->name('accounts.resume');
        Route::post('/accounts/{account}/password', [AccountController::class, 'password'])->name('accounts.password');
        Route::post('/accounts/{account}/password-email', [AccountController::class, 'emailPassword'])->name('accounts.password-email');
        Route::post('/accounts/{account}/reset-link', [AccountController::class, 'resetLink'])->name('accounts.reset-link');
        Route::post('/accounts/{account}/package', [AccountController::class, 'package'])->name('accounts.package');
        Route::post('/accounts/{account}/terminate', [AccountController::class, 'terminate'])->name('accounts.terminate');
        Route::post('/accounts/{account}/impersonate', [ImpersonationController::class, 'start'])->name('accounts.impersonate');

        Route::get('/admin/resellers', [ResellerController::class, 'index'])->name('resellers.index');
        Route::post('/admin/resellers', [ResellerController::class, 'store'])->name('resellers.store');
        Route::post('/admin/resellers/{reseller}/limits', [ResellerController::class, 'limits'])->name('resellers.limits');
        Route::post('/admin/resellers/{reseller}/revoke', [ResellerController::class, 'revoke'])->name('resellers.revoke');

        Route::get('/panel-update', [PanelUpdateController::class, 'index'])->name('panel-update.index');
        Route::post('/panel-update', [PanelUpdateController::class, 'store'])->name('panel-update.store');
        Route::post('/panel-update/channel', [PanelUpdateController::class, 'channel'])->name('panel-update.channel');
        Route::post('/panel-update/rollback', [PanelUpdateController::class, 'rollback'])->name('panel-update.rollback');

        Route::get('/admin/php-selector', [PhpSelectorController::class, 'index'])->name('admin.php-selector.index');
        Route::post('/admin/php-selector/{website}', [PhpSelectorController::class, 'update'])->name('admin.php-selector.update');

        Route::get('/hosting-packages', [HostingPackageController::class, 'index'])->name('hosting-packages.index');
        Route::post('/hosting-packages', [HostingPackageController::class, 'store'])->name('hosting-packages.store');
        Route::post('/hosting-packages/{package}/default', [HostingPackageController::class, 'makeDefault'])->name('hosting-packages.default');
        Route::post('/hosting-packages/{package}', [HostingPackageController::class, 'update'])->name('hosting-packages.update');
        Route::delete('/hosting-packages/{package}', [HostingPackageController::class, 'destroy'])->name('hosting-packages.destroy');

        Route::get('/packages', [PackageController::class, 'index'])->name('packages.index');
        Route::post('/packages/install', [PackageController::class, 'install'])->name('packages.install');
        Route::post('/packages/remove', [PackageController::class, 'remove'])->name('packages.remove');
        Route::post('/packages/refresh', [PackageController::class, 'refresh'])->name('packages.refresh');
        Route::post('/packages/upgrade', [PackageController::class, 'upgrade'])->name('packages.upgrade');
        Route::post('/packages/php-setup', [PackageController::class, 'setupPhp'])->name('packages.php-setup');

        Route::post('/services/timezone', [ServiceController::class, 'timezone'])->name('services.timezone');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::post('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/two-factor', [UserController::class, 'resetTwoFactor'])->name('users.two-factor.reset');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        Route::get('/admin/terminal', [TerminalController::class, 'index'])->name('admin.terminal.index');
        Route::post('/admin/terminal/start', [TerminalController::class, 'start'])->name('admin.terminal.start');
        Route::post('/admin/terminal/output', [TerminalController::class, 'output'])->name('admin.terminal.output');
        Route::post('/admin/terminal/input', [TerminalController::class, 'input'])->name('admin.terminal.input');
        Route::post('/admin/terminal/resize', [TerminalController::class, 'resize'])->name('admin.terminal.resize');
        Route::post('/admin/terminal/reset', [TerminalController::class, 'reset'])->name('admin.terminal.reset');

        Route::get('/admin/services', [ServiceController::class, 'index'])->name('admin.services.index');
        Route::post('/admin/services/restart', [ServiceController::class, 'restart'])->name('admin.services.restart');
        Route::post('/admin/services/timezone', [ServiceController::class, 'timezone'])->name('admin.services.timezone');

        Route::get('/admin/backups', [BackupController::class, 'index'])->name('admin.backups.index');
        Route::post('/admin/backups', [BackupController::class, 'store'])->name('admin.backups.store');
        Route::post('/admin/backups/schedule', [BackupController::class, 'schedule'])->name('admin.backups.schedule');
        Route::post('/admin/backups/remote', [BackupController::class, 'remoteSave'])->name('admin.backups.remote');
        Route::delete('/admin/backups/remote/{target}', [BackupController::class, 'remoteDestroy'])->name('admin.backups.remote.delete');
        Route::post('/admin/backups/drill', [BackupController::class, 'drill'])->name('admin.backups.drill');
        Route::get('/admin/backups/{backup}/download', [BackupController::class, 'download'])->name('admin.backups.download');
        Route::post('/admin/backups/{backup}/verify', [BackupController::class, 'verify'])->name('admin.backups.verify');
        Route::get('/admin/backups/{backup}/preview', [BackupController::class, 'preview'])->name('admin.backups.preview');
        Route::post('/admin/backups/{backup}/offsite', [BackupController::class, 'offsite'])->name('admin.backups.offsite');
        Route::post('/admin/backups/{backup}/restore-db', [BackupController::class, 'restoreDatabase'])->name('admin.backups.restore-db');
        Route::post('/admin/backups/{backup}/restore-path', [BackupController::class, 'restorePath'])->name('admin.backups.restore-path');
        Route::post('/admin/backups/{backup}/restore', [BackupController::class, 'restore'])->name('admin.backups.restore');
        Route::post('/admin/backups/{backup}/restore-server', [BackupController::class, 'restoreServer'])->name('admin.backups.restore-server');
        Route::delete('/admin/backups/{backup}', [BackupController::class, 'destroy'])->name('admin.backups.destroy');

        Route::get('/admin/cron', [CronJobController::class, 'index'])->name('admin.cron.index');
        Route::post('/admin/cron', [CronJobController::class, 'store'])->name('admin.cron.store');
        Route::post('/admin/cron/{job}', [CronJobController::class, 'update'])->name('admin.cron.update');
        Route::post('/admin/cron/{job}/toggle', [CronJobController::class, 'toggle'])->name('admin.cron.toggle');
        Route::post('/admin/cron/{job}/run', [CronJobController::class, 'runNow'])->name('admin.cron.run');
        Route::delete('/admin/cron/{job}', [CronJobController::class, 'destroy'])->name('admin.cron.destroy');

        Route::get('/admin/mail', [MailController::class, 'index'])->name('admin.mail.index');
        $emailToolRoutes('admin.mail', '/admin/mail');
        Route::post('/admin/mail', [MailController::class, 'store'])->name('admin.mail.store');
        Route::delete('/admin/mail/{mailbox}', [MailController::class, 'destroy'])->name('admin.mail.destroy');
        Route::post('/admin/mail/{mailbox}/toggle', [MailController::class, 'toggle'])->name('admin.mail.toggle');
        Route::post('/admin/mail/{mailbox}/password', [MailController::class, 'password'])->name('admin.mail.password');
        Route::post('/admin/mail/{mailbox}/quota', [MailController::class, 'quota'])->name('admin.mail.quota');
        Route::get('/admin/mail/{mailbox}/webmail', [MailController::class, 'webmail'])->name('admin.mail.webmail');
        Route::post('/admin/mail/aliases', [MailController::class, 'aliasStore'])->name('admin.mail.aliases.store');
        Route::post('/admin/mail/catch-all', [MailController::class, 'catchAll'])->name('admin.mail.catch-all');
        Route::delete('/admin/mail/catch-all/{website}', [MailController::class, 'catchAllDestroy'])->name('admin.mail.catch-all.delete');
        Route::delete('/admin/mail/aliases/{alias}', [MailController::class, 'aliasDestroy'])->name('admin.mail.aliases.destroy');
        Route::post('/admin/mail/protection/{website}', [MailController::class, 'protection'])->name('admin.mail.protection');
        Route::post('/admin/mail/protection/{website}/rules', [MailController::class, 'ruleStore'])->name('admin.mail.protection.rules.store');
        Route::delete('/admin/mail/protection-rules/{rule}', [MailController::class, 'ruleDestroy'])->name('admin.mail.protection.rules.destroy');
        Route::post('/admin/mail/{mailbox}/autoresponder', [MailController::class, 'autoresponder'])->name('admin.mail.autoresponder');

        Route::get('/admin/mail-delivery', [MailDeliveryController::class, 'index'])->name('admin.mail-delivery.index');
        Route::post('/admin/mail-delivery/flush', [MailDeliveryController::class, 'flush'])->name('admin.mail-delivery.flush');
        Route::post('/admin/mail-delivery/clear', [MailDeliveryController::class, 'clear'])->name('admin.mail-delivery.clear');
        Route::post('/admin/mail-delivery/dkim', [MailDeliveryController::class, 'dkim'])->name('admin.mail-delivery.dkim');
        Route::post('/admin/mail-delivery/dns', [MailDeliveryController::class, 'dnsRecords'])->name('admin.mail-delivery.dns');
        Route::post('/admin/mail-delivery/webmail/install', [MailDeliveryController::class, 'webmailInstall'])->name('admin.mail-delivery.webmail.install');
        Route::post('/admin/mail-delivery/webmail/url', [MailDeliveryController::class, 'webmailUrl'])->name('admin.mail-delivery.webmail.url');
        Route::post('/admin/mail-delivery/webmail/repair', [MailDeliveryController::class, 'webmailRepair'])->name('admin.mail-delivery.webmail.repair');
        Route::post('/admin/mail-delivery/test', [MailDeliveryController::class, 'test'])->name('admin.mail-delivery.test');

        Route::get('/admin/dns', [DnsZoneController::class, 'index'])->name('admin.dns.index');
        Route::post('/admin/dns', [DnsZoneController::class, 'store'])->name('admin.dns.store');
        Route::delete('/admin/dns/{zone}', [DnsZoneController::class, 'destroy'])->name('admin.dns.destroy');
        Route::post('/admin/dns/{zone}/records', [DnsZoneController::class, 'recordStore'])->name('admin.dns.records.store');
        Route::put('/admin/dns/{zone}/records/{record}', [DnsZoneController::class, 'recordUpdate'])->name('admin.dns.records.update');
        Route::delete('/admin/dns/{zone}/records/{record}', [DnsZoneController::class, 'recordDestroy'])->name('admin.dns.records.destroy');
        Route::get('/admin/dns/{zone}/export', [DnsZoneController::class, 'export'])->name('admin.dns.export');
        Route::post('/admin/dns/{zone}/import', [DnsZoneController::class, 'import'])->name('admin.dns.import');

        Route::get('/admin/security', [SecurityController::class, 'index'])->name('admin.security.index');
        Route::post('/admin/security/enable', [SecurityController::class, 'enable'])->name('admin.security.enable');
        Route::post('/admin/security/confirm', [SecurityController::class, 'confirm'])->name('admin.security.confirm');
        Route::post('/admin/security/disable', [SecurityController::class, 'disable'])->name('admin.security.disable');
        Route::post('/admin/security/recovery-codes', [SecurityController::class, 'recoveryCodes'])->name('admin.security.recovery-codes');

        Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');

        Route::get('/admin/tasks', [SlowTasksController::class, 'index'])->name('admin.tasks.index');
        Route::post('/admin/tasks/{task}/retry', [SlowTasksController::class, 'retryTask'])->name('admin.tasks.retry');
        Route::post('/admin/tasks/jobs/{id}/retry', [SlowTasksController::class, 'retryJob'])->name('admin.tasks.retry-job');
        Route::delete('/admin/tasks/jobs/{id}', [SlowTasksController::class, 'forgetJob'])->name('admin.tasks.forget-job');
        Route::post('/admin/tasks/jobs/clear', [SlowTasksController::class, 'clearJobs'])->name('admin.tasks.clear-jobs');

        Route::get('/admin/firewall', [FirewallController::class, 'index'])->name('admin.firewall.index');
        Route::post('/admin/firewall/allow', [FirewallController::class, 'allow'])->name('admin.firewall.allow');
        Route::delete('/admin/firewall/rules', [FirewallController::class, 'remove'])->name('admin.firewall.remove');
        Route::post('/admin/firewall/enable', [FirewallController::class, 'enable'])->name('admin.firewall.enable');
        Route::post('/admin/firewall/disable', [FirewallController::class, 'disable'])->name('admin.firewall.disable');
        Route::post('/admin/firewall/ban', [FirewallController::class, 'ban'])->name('admin.firewall.ban');
        Route::post('/admin/firewall/unban', [FirewallController::class, 'unban'])->name('admin.firewall.unban');

        Route::get('/admin/certificate', [CertificateController::class, 'index'])->name('admin.certificate.index');
        Route::post('/admin/certificate', [CertificateController::class, 'store'])->name('admin.certificate.store');
        Route::post('/admin/certificate/letsencrypt', [CertificateController::class, 'letsencrypt'])->name('admin.certificate.letsencrypt');
        Route::post('/admin/certificate/renew', [CertificateController::class, 'renew'])->name('admin.certificate.renew');

        Route::post('/admin/quota/enable', [QuotaController::class, 'enable'])->name('admin.quota.enable');
        Route::post('/admin/quota/apply', [QuotaController::class, 'apply'])->name('admin.quota.apply');

        Route::get('/admin/api', [ApiTokenController::class, 'index'])->name('admin.api.index');
        Route::post('/admin/api', [ApiTokenController::class, 'store'])->name('admin.api.store');
        Route::delete('/admin/api/{token}', [ApiTokenController::class, 'destroy'])->name('admin.api.destroy');

    });

    // One restore route for an account and for an admin. The controller
    // checks who owns the backup.
    Route::post('/backups/{backup}/restore', [BackupController::class, 'restore'])->name('backups.restore');
});

// JSON API with a bearer token.
Route::middleware(['api.token', 'throttle:60,1'])->prefix('api/v1')->group(function () {
    Route::get('/sites', [ApiController::class, 'sites'])->name('api.sites');
    Route::get('/usage', [ApiController::class, 'usage'])->name('api.usage');
    Route::get('/mailboxes', [ApiController::class, 'mailboxes'])->name('api.mailboxes');
    Route::get('/dns-zones', [ApiController::class, 'zones'])->name('api.zones');
    Route::post('/backups', [ApiController::class, 'backup'])->name('api.backups.store');
    Route::post('/sites', [ApiController::class, 'createSite'])->name('api.sites.store');
    Route::post('/mailboxes', [ApiController::class, 'createMailbox'])->name('api.mailboxes.store');
    Route::delete('/mailboxes/{mailbox}', [ApiController::class, 'destroyMailbox'])->name('api.mailboxes.destroy');
    Route::get('/backups', [ApiController::class, 'backups'])->name('api.backups.index');
    Route::post('/backups/{backup}/offsite', [ApiController::class, 'backupOffsite'])->name('api.backups.offsite');
    Route::get('/dns-zones/{zone}/records', [ApiController::class, 'zoneRecords'])->name('api.dns.records.index');
    Route::post('/dns-zones/{zone}/records', [ApiController::class, 'createZoneRecord'])->name('api.dns.records.store');
    Route::delete('/dns-zones/{zone}/records/{record}', [ApiController::class, 'destroyZoneRecord'])->name('api.dns.records.destroy');
    Route::get('/databases', [ApiController::class, 'databases'])->name('api.databases.index');
    Route::post('/databases', [ApiController::class, 'createDatabase'])->name('api.databases.store');
    Route::delete('/databases/{database}', [ApiController::class, 'destroyDatabase'])->name('api.databases.destroy');
    Route::get('/accounts', [ApiController::class, 'accounts'])->name('api.accounts.index');
    Route::post('/accounts/{account}/suspend', [ApiController::class, 'suspendAccount'])->name('api.accounts.suspend');
    Route::post('/accounts/{account}/resume', [ApiController::class, 'resumeAccount'])->name('api.accounts.resume');
});
