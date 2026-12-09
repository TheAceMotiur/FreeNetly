<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AccountBundleController;
use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\ApiLogController;
use App\Http\Controllers\Admin\CommandController;
use App\Http\Controllers\Admin\HostTaskController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\ServerController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WhmcsController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CronJobController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatabaseInstanceController;
use App\Http\Controllers\FtpAccountController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\InstallerController;
use App\Http\Controllers\MailAccountController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PasswordSetupController;
use App\Http\Controllers\Reseller\ClientController;
use App\Http\Controllers\Reseller\SettingsController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\TwoFactorChallengeController;
use App\Http\Controllers\WebsiteAppsController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\WebsiteFilesController;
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

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('account', [AccountController::class, 'index'])->name('account.index');
    Route::put('account', [AccountController::class, 'update'])->name('account.update');
    Route::post('account/sessions', [AccountController::class, 'sessions'])->name('account.sessions');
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
        Route::put('clients/{client}', [ClientController::class, 'update'])->name('clients.update');
        Route::post('clients/{client}/status', [ClientController::class, 'status'])->name('clients.status');
        Route::post('clients/{client}/password', [ClientController::class, 'password'])->name('clients.password');
        Route::delete('clients/{client}', [ClientController::class, 'destroy'])->name('clients.destroy');

        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    });

    Route::get('websites/{website}/tools', [WebsiteToolsController::class, 'show'])->name('websites.tools');
    Route::post('websites/{website}/dns', [WebsiteToolsController::class, 'storeRecord'])->name('websites.dns.store');
    Route::put('websites/{website}/dns/{record}', [WebsiteToolsController::class, 'updateRecord'])->name('websites.dns.update');
    Route::delete('websites/{website}/dns/{record}', [WebsiteToolsController::class, 'destroyRecord'])->name('websites.dns.destroy');
    Route::post('websites/{website}/dns/publish', [WebsiteToolsController::class, 'publish'])->name('websites.dns.publish');
    Route::post('websites/{website}/dns/dkim', [WebsiteToolsController::class, 'dkim'])->name('websites.dns.dkim');
    Route::post('websites/{website}/ssl', [WebsiteToolsController::class, 'requestCertificate'])->name('websites.ssl.request');
    Route::post('websites/{website}/ssl/renew', [WebsiteToolsController::class, 'renewCertificate'])->name('websites.ssl.renew');
    Route::post('websites/{website}/ssl/sync', [WebsiteToolsController::class, 'syncCertificate'])->name('websites.ssl.sync');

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

    Route::post('mail/apply', [MailAccountController::class, 'apply'])->name('mail.apply');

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
        Route::get('activity/export', [ActivityController::class, 'export'])->name('activity.export');

        Route::post('users/import', [AccountBundleController::class, 'import'])->name('users.import');
        Route::get('users/{user}/export', [AccountBundleController::class, 'export'])->name('users.export');

        Route::get('host-tasks', [HostTaskController::class, 'index'])->name('host-tasks.index');
        Route::post('host-tasks/run', [HostTaskController::class, 'runAll'])->name('host-tasks.run');
        Route::post('host-tasks/{task}/run', [HostTaskController::class, 'run'])->name('host-tasks.retry');

        Route::get('api-log', ApiLogController::class)->name('api-log');
        Route::get('whmcs', WhmcsController::class)->name('whmcs');
    });
});
