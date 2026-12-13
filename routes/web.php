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
use App\Http\Controllers\DnsZoneController;
use App\Http\Controllers\FileManagerController;
use App\Http\Controllers\FirewallController;
use App\Http\Controllers\FtpController;
use App\Http\Controllers\HostingPackageController;
use App\Http\Controllers\MailController;
use App\Http\Controllers\MailDeliveryController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PanelUpdateController;
use App\Http\Controllers\ParkedDomainController;
use App\Http\Controllers\PasswordChangeController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PhpMyAdminController;
use App\Http\Controllers\QuotaController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SlowTasksController;
use App\Http\Controllers\TwoFactorChallengeController;
use App\Http\Controllers\UserAccountController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\WordPressController;
use Illuminate\Support\Facades\Route;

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

Route::middleware(['auth', 'active', 'session.timeout', 'password.changed'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/password', [PasswordChangeController::class, 'show'])->name('password.change');
    Route::post('/password', [PasswordChangeController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.change.store');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // User panel, port 2083.
    Route::middleware('user.port')->group(function () {
        Route::get('/websites', [WebsiteController::class, 'index'])->name('websites.index');
        Route::post('/websites', [WebsiteController::class, 'store'])->name('websites.store');
        Route::post('/websites/{website}/toggle', [WebsiteController::class, 'toggle'])->name('websites.toggle');
        Route::post('/websites/{website}/secure', [WebsiteController::class, 'secure'])->name('websites.secure');
        Route::post('/websites/{website}/https-only', [WebsiteController::class, 'httpsOnly'])->name('websites.https-only');
        Route::post('/websites/{website}/php', [WebsiteController::class, 'changePhp'])->name('websites.php');
        Route::get('/websites/{website}/php-settings', [WebsiteController::class, 'phpSettingsForm'])->name('websites.php-settings');
        Route::post('/websites/{website}/php-settings', [WebsiteController::class, 'phpSettings'])->name('websites.php-settings.store');
        Route::get('/websites/{website}/logs', [WebsiteController::class, 'logs'])->name('websites.logs');
        Route::post('/websites/{website}/backup', [WebsiteController::class, 'backup'])->name('websites.backup');
        Route::post('/websites/{website}/staging', [WebsiteController::class, 'staging'])->name('websites.staging');
        Route::post('/websites/{website}/push', [WebsiteController::class, 'push'])->name('websites.push');
        Route::post('/websites/{website}/rollback', [WebsiteController::class, 'rollback'])->name('websites.rollback');
        Route::get('/websites/{website}/tools', [WebsiteController::class, 'toolsForm'])->name('websites.tools');
        Route::post('/websites/{website}/tools', [WebsiteController::class, 'toolsStore'])->name('websites.tools.store');
        Route::post('/websites/{website}/tools/{rule}/delete', [WebsiteController::class, 'toolsDestroy'])->name('websites.tools.destroy');
        Route::delete('/websites/{website}', [WebsiteController::class, 'destroy'])->name('websites.destroy');

        Route::get('/databases', [DatabaseController::class, 'index'])->name('databases.index');
        Route::post('/databases', [DatabaseController::class, 'store'])->name('databases.store');
        Route::post('/databases/{database}/password', [DatabaseController::class, 'password'])->name('databases.password');
        Route::delete('/databases/{database}', [DatabaseController::class, 'destroy'])->name('databases.destroy');

        Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [BackupController::class, 'store'])->name('backups.store');
        Route::get('/backups/{backup}/download', [BackupController::class, 'download'])->name('backups.download');
        Route::post('/backups/{backup}/verify', [BackupController::class, 'verify'])->name('backups.verify');
        Route::delete('/backups/{backup}', [BackupController::class, 'destroy'])->name('backups.destroy');

        Route::get('/cron', [CronJobController::class, 'index'])->name('cron.index');
        Route::post('/cron', [CronJobController::class, 'store'])->name('cron.store');
        Route::post('/cron/{job}/toggle', [CronJobController::class, 'toggle'])->name('cron.toggle');
        Route::delete('/cron/{job}', [CronJobController::class, 'destroy'])->name('cron.destroy');

        Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
        Route::post('/services/restart', [ServiceController::class, 'restart'])->name('services.restart');

        Route::get('/files/search', [FileManagerController::class, 'search'])->name('files.search');
        Route::get('/files', [FileManagerController::class, 'pick'])->name('files.index');
        Route::get('/websites/{website}/files/download', [FileManagerController::class, 'download'])->name('files.download');
        Route::post('/websites/{website}/files/copy', [FileManagerController::class, 'copy'])->name('files.copy');
        Route::post('/websites/{website}/files/move', [FileManagerController::class, 'move'])->name('files.move');
        Route::post('/websites/{website}/files/archive', [FileManagerController::class, 'archive'])->name('files.archive');
        Route::post('/websites/{website}/files/extract', [FileManagerController::class, 'extract'])->name('files.extract');
        Route::post('/websites/{website}/files/chmod', [FileManagerController::class, 'chmod'])->name('files.chmod');
        Route::get('/websites/{website}/files', [FileManagerController::class, 'browse'])->name('files.browse');
        Route::post('/websites/{website}/files/upload', [FileManagerController::class, 'upload'])->name('files.upload');
        Route::post('/websites/{website}/files/folder', [FileManagerController::class, 'folder'])->name('files.folder');
        Route::get('/websites/{website}/files/edit', [FileManagerController::class, 'edit'])->name('files.edit');
        Route::post('/websites/{website}/files/save', [FileManagerController::class, 'save'])->name('files.save');
        Route::post('/websites/{website}/files/delete', [FileManagerController::class, 'delete'])->name('files.delete');
        Route::post('/websites/{website}/files/rename', [FileManagerController::class, 'rename'])->name('files.rename');

        Route::get('/mail', [MailController::class, 'index'])->name('mail.index');
        Route::post('/mail', [MailController::class, 'store'])->name('mail.store');
        Route::delete('/mail/{mailbox}', [MailController::class, 'destroy'])->name('mail.destroy');
        Route::post('/mail/{mailbox}/password', [MailController::class, 'password'])->name('mail.password');
        Route::post('/mail/{mailbox}/quota', [MailController::class, 'quota'])->name('mail.quota');
        Route::post('/mail/aliases', [MailController::class, 'aliasStore'])->name('mail.aliases.store');
        Route::delete('/mail/aliases/{alias}', [MailController::class, 'aliasDestroy'])->name('mail.aliases.destroy');

        Route::get('/ftp', [FtpController::class, 'index'])->name('ftp.index');
        Route::post('/ftp', [FtpController::class, 'store'])->name('ftp.store');
        Route::delete('/ftp/{ftpAccount}', [FtpController::class, 'destroy'])->name('ftp.destroy');
        Route::post('/ftp/{ftpAccount}/password', [FtpController::class, 'password'])->name('ftp.password');

        Route::get('/parked-domains', [ParkedDomainController::class, 'index'])->name('parked.index');
        Route::post('/parked-domains', [ParkedDomainController::class, 'store'])->name('parked.store');
        Route::delete('/parked-domains/{parkedDomain}', [ParkedDomainController::class, 'destroy'])->name('parked.destroy');

        Route::get('/wordpress', [WordPressController::class, 'index'])->name('wordpress.index');
        Route::post('/wordpress', [WordPressController::class, 'store'])->name('wordpress.store');

        Route::get('/account', [UserAccountController::class, 'show'])->name('account.show');

        Route::get('/phpmyadmin-signon', [PhpMyAdminController::class, 'signon'])->name('phpmyadmin.signon');

        Route::get('/security', [SecurityController::class, 'index'])->name('security.index');
        Route::post('/security/enable', [SecurityController::class, 'enable'])->name('security.enable');
        Route::post('/security/confirm', [SecurityController::class, 'confirm'])->name('security.confirm');
        Route::post('/security/disable', [SecurityController::class, 'disable'])->name('security.disable');
    });

    // Admin panel, port 2087.
    Route::middleware(['admin', 'admin.port', 'admin.ip'])->group(function () {
        Route::get('/admin', [AdminController::class, 'index'])->name('admin.index');
        Route::get('/logs', [AdminLogsController::class, 'index'])->name('admin.logs');

        Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('/accounts', [AccountController::class, 'store'])->name('accounts.store');
        Route::post('/accounts/{account}/suspend', [AccountController::class, 'suspend'])->name('accounts.suspend');
        Route::post('/accounts/{account}/resume', [AccountController::class, 'resume'])->name('accounts.resume');
        Route::post('/accounts/{account}/password', [AccountController::class, 'password'])->name('accounts.password');
        Route::post('/accounts/{account}/reset-link', [AccountController::class, 'resetLink'])->name('accounts.reset-link');
        Route::post('/accounts/{account}/package', [AccountController::class, 'package'])->name('accounts.package');
        Route::post('/accounts/{account}/terminate', [AccountController::class, 'terminate'])->name('accounts.terminate');

        Route::get('/panel-update', [PanelUpdateController::class, 'index'])->name('panel-update.index');
        Route::post('/panel-update', [PanelUpdateController::class, 'store'])->name('panel-update.store');
        Route::post('/panel-update/rollback', [PanelUpdateController::class, 'rollback'])->name('panel-update.rollback');

        Route::get('/hosting-packages', [HostingPackageController::class, 'index'])->name('hosting-packages.index');
        Route::post('/hosting-packages', [HostingPackageController::class, 'store'])->name('hosting-packages.store');
        Route::post('/hosting-packages/{package}/default', [HostingPackageController::class, 'makeDefault'])->name('hosting-packages.default');

        Route::get('/packages', [PackageController::class, 'index'])->name('packages.index');
        Route::post('/packages/install', [PackageController::class, 'install'])->name('packages.install');
        Route::post('/packages/remove', [PackageController::class, 'remove'])->name('packages.remove');
        Route::post('/packages/refresh', [PackageController::class, 'refresh'])->name('packages.refresh');
        Route::post('/packages/upgrade', [PackageController::class, 'upgrade'])->name('packages.upgrade');

        Route::post('/services/timezone', [ServiceController::class, 'timezone'])->name('services.timezone');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        Route::get('/admin/services', [ServiceController::class, 'index'])->name('admin.services.index');
        Route::post('/admin/services/restart', [ServiceController::class, 'restart'])->name('admin.services.restart');
        Route::post('/admin/services/timezone', [ServiceController::class, 'timezone'])->name('admin.services.timezone');

        Route::get('/admin/backups', [BackupController::class, 'index'])->name('admin.backups.index');
        Route::post('/admin/backups', [BackupController::class, 'store'])->name('admin.backups.store');
        Route::post('/admin/backups/schedule', [BackupController::class, 'schedule'])->name('admin.backups.schedule');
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
        Route::post('/admin/cron/{job}/toggle', [CronJobController::class, 'toggle'])->name('admin.cron.toggle');
        Route::delete('/admin/cron/{job}', [CronJobController::class, 'destroy'])->name('admin.cron.destroy');

        Route::get('/admin/mail', [MailController::class, 'index'])->name('admin.mail.index');
        Route::post('/admin/mail', [MailController::class, 'store'])->name('admin.mail.store');
        Route::delete('/admin/mail/{mailbox}', [MailController::class, 'destroy'])->name('admin.mail.destroy');
        Route::post('/admin/mail/{mailbox}/password', [MailController::class, 'password'])->name('admin.mail.password');
        Route::post('/admin/mail/{mailbox}/quota', [MailController::class, 'quota'])->name('admin.mail.quota');
        Route::post('/admin/mail/aliases', [MailController::class, 'aliasStore'])->name('admin.mail.aliases.store');
        Route::delete('/admin/mail/aliases/{alias}', [MailController::class, 'aliasDestroy'])->name('admin.mail.aliases.destroy');

        Route::get('/admin/mail-delivery', [MailDeliveryController::class, 'index'])->name('admin.mail-delivery.index');
        Route::post('/admin/mail-delivery/flush', [MailDeliveryController::class, 'flush'])->name('admin.mail-delivery.flush');
        Route::post('/admin/mail-delivery/clear', [MailDeliveryController::class, 'clear'])->name('admin.mail-delivery.clear');
        Route::post('/admin/mail-delivery/dkim', [MailDeliveryController::class, 'dkim'])->name('admin.mail-delivery.dkim');
        Route::post('/admin/mail-delivery/dns', [MailDeliveryController::class, 'dnsRecords'])->name('admin.mail-delivery.dns');

        Route::get('/admin/dns', [DnsZoneController::class, 'index'])->name('admin.dns.index');
        Route::post('/admin/dns', [DnsZoneController::class, 'store'])->name('admin.dns.store');
        Route::delete('/admin/dns/{zone}', [DnsZoneController::class, 'destroy'])->name('admin.dns.destroy');
        Route::post('/admin/dns/{zone}/records', [DnsZoneController::class, 'recordStore'])->name('admin.dns.records.store');
        Route::put('/admin/dns/{zone}/records/{record}', [DnsZoneController::class, 'recordUpdate'])->name('admin.dns.records.update');
        Route::delete('/admin/dns/{zone}/records/{record}', [DnsZoneController::class, 'recordDestroy'])->name('admin.dns.records.destroy');

        Route::get('/admin/security', [SecurityController::class, 'index'])->name('admin.security.index');
        Route::post('/admin/security/enable', [SecurityController::class, 'enable'])->name('admin.security.enable');
        Route::post('/admin/security/confirm', [SecurityController::class, 'confirm'])->name('admin.security.confirm');
        Route::post('/admin/security/disable', [SecurityController::class, 'disable'])->name('admin.security.disable');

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

        Route::post('/backups/{backup}/restore', [BackupController::class, 'restore'])->name('backups.restore');
    });
});

// JSON API with a bearer token.
Route::middleware(['api.token', 'throttle:60,1'])->prefix('api/v1')->group(function () {
    Route::get('/sites', [ApiController::class, 'sites'])->name('api.sites');
    Route::get('/usage', [ApiController::class, 'usage'])->name('api.usage');
    Route::get('/mailboxes', [ApiController::class, 'mailboxes'])->name('api.mailboxes');
    Route::get('/dns-zones', [ApiController::class, 'zones'])->name('api.zones');
    Route::post('/backups', [ApiController::class, 'backup'])->name('api.backups.store');
});
