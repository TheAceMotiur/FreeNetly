<?php

use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\AddonController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\ArticleController;
use App\Http\Controllers\Admin\CannedReplyController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DiscountController as AdminDiscountController;
use App\Http\Controllers\Admin\EmailLogController as AdminEmailLogController;
use App\Http\Controllers\Admin\EmailTemplateController as AdminEmailTemplateController;
use App\Http\Controllers\Admin\StatusController as AdminStatusController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DomainController as AdminDomainController;
use App\Http\Controllers\Admin\DomainPricingController as AdminDomainPricingController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\HostingAccountController;
use App\Http\Controllers\Admin\IntegrationController;
use App\Http\Controllers\Admin\InvoiceController as AdminInvoiceController;
use App\Http\Controllers\Admin\MonitorController as AdminMonitorController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RefundController as AdminRefundController;
use App\Http\Controllers\Admin\RenewalReminderController as AdminRenewalReminderController;
use App\Http\Controllers\Admin\SearchController as AdminSearchController;
use App\Http\Controllers\Admin\ServerController as AdminServerController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\SubdomainController as AdminSubdomainController;
use App\Http\Controllers\Admin\TicketController as AdminTicketController;
use App\Http\Controllers\Admin\TransferController as AdminTransferController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\ApiKeyController;
use App\Http\Controllers\AutoRenewController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\KbController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\PlanChangeController;
use App\Http\Controllers\RenewalController;
use App\Http\Controllers\DashboardController as CustomerDashboardController;
use App\Http\Controllers\DomainController;
use App\Http\Controllers\DomainManageController;
use App\Http\Controllers\DomainTransferController;
use App\Http\Controllers\FaqController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HostingController;
use App\Http\Controllers\HostingLoginController;
use App\Http\Controllers\InboundEmailController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PolarWebhookController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\ShowcaseController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\SubdomainController;
use App\Http\Controllers\SubdomainReportController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

// Public pages
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/hosting', [HostingController::class, 'index'])->name('hosting.index');
Route::get('/domains', [DomainController::class, 'index'])->name('domains.index');
Route::get('/help', [KbController::class, 'index'])->name('kb.index');
Route::get('/faq', [FaqController::class, 'index'])->name('faq.index');
Route::get('/help/{article}', [KbController::class, 'show'])->name('kb.show');
Route::post('/help/{article}/feedback', [KbController::class, 'feedback'])->middleware('throttle:20,1')->name('kb.feedback');
Route::get('/offers/{code}', [OfferController::class, 'show'])->name('offers.show');
Route::get('/contact', [ContactController::class, 'show'])->name('contact.show');
Route::post('/contact', [ContactController::class, 'send'])->middleware('throttle:6,1')->name('contact.send');
Route::get('/status', [StatusController::class, 'index'])->name('status.index');
Route::view('/privacy', 'legal.privacy')->name('privacy');
Route::get('/showcase', [ShowcaseController::class, 'index'])->name('showcase.index');
Route::view('/freenetly-vs-paid-hosting', 'compare')->name('compare');
Route::post('/status/subscribe', [StatusController::class, 'subscribe'])->middleware('throttle:10,1')->name('status.subscribe');
Route::get('/status/unsubscribe/{token}', [StatusController::class, 'unsubscribe'])->name('status.unsubscribe');

// Free subdomain name check, abuse report and rules
Route::get('/subdomains/check', [CartController::class, 'checkSubdomain'])->middleware('throttle:subdomain-check')->name('subdomains.check');
Route::get('/report-subdomain', [SubdomainReportController::class, 'create'])->name('subdomains.report');
Route::post('/report-subdomain', [SubdomainReportController::class, 'store'])->middleware('throttle:6,1')->name('subdomains.report.store');
Route::get('/free-subdomain-rules', [SubdomainReportController::class, 'rules'])->name('subdomains.rules');

// Search engine files
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/ads.txt', [SeoController::class, 'adsTxt'])->name('seo.adstxt');

// Polar payment webhook (signature checked in the controller)
Route::post('/webhooks/polar', PolarWebhookController::class)->name('webhooks.polar');

// Inbound email reply webhook (secret in the URL, set in Admin -> Integrations)
Route::post('/webhooks/inbound-email/{secret}', InboundEmailController::class)->name('webhooks.inbound-email');

// Cart (works for guests too; guests can create an account on the checkout page)
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart/save', [CartController::class, 'saveEmail'])->name('cart.save');
Route::get('/cart/restore/{token}', [CartController::class, 'restore'])->middleware('signed')->name('cart.restore');
Route::post('/cart/domains', [CartController::class, 'addDomain'])->name('cart.domains.add');
Route::post('/cart/domains/{full}/remove', [CartController::class, 'removeDomain'])->name('cart.domains.remove');
Route::post('/cart/plans/{plan}', [CartController::class, 'addPlan'])->middleware('throttle:subdomain-order')->name('cart.plans.add');
Route::post('/cart/plans/{index}/remove', [CartController::class, 'removePlan'])->whereNumber('index')->name('cart.plans.remove');
Route::post('/cart/addons/{addonId}/remove', [CartController::class, 'removeAddon'])->whereNumber('addonId')->name('cart.addons.remove');
Route::post('/cart/coupon', [CartController::class, 'applyCoupon'])->middleware('throttle:20,1')->name('cart.coupon.apply');
Route::post('/cart/coupon/remove', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');
Route::get('/cart/checkout', [CartController::class, 'checkout'])->name('cart.checkout');
Route::post('/cart/checkout', [CartController::class, 'place'])->middleware('throttle:30,1')->name('cart.place');

// Guest auth
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/login/code', [AuthenticatedSessionController::class, 'showCode'])->name('login.code');
    Route::post('/login/code', [AuthenticatedSessionController::class, 'verifyCode'])->middleware('throttle:6,1')->name('login.code.verify');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.store');
});

// Signed-in customers
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::post('/impersonate/stop', [CustomerController::class, 'stopImpersonating'])->name('impersonate.stop');
    Route::get('/dashboard', CustomerDashboardController::class)->name('dashboard');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verify/resend', [EmailVerificationController::class, 'send'])->middleware('throttle:6,1')->name('verification.send');

    Route::post('/hosting-accounts/{account}/login/{service}', HostingLoginController::class)
        ->whereIn('service', ['cpanel', 'webmail'])
        ->middleware('throttle:30,1')
        ->name('hosting.login');

    // Customer domain settings: rename or remove a free subdomain, move to an own domain
    Route::get('/hosting-accounts/{account}/domain', [SubdomainController::class, 'edit'])->name('hosting.domain.edit');
    Route::post('/hosting-accounts/{account}/domain', [SubdomainController::class, 'update'])->middleware('throttle:10,1')->name('hosting.domain.update');
    Route::post('/hosting-accounts/{account}/domain/remove', [SubdomainController::class, 'remove'])->middleware('throttle:10,1')->name('hosting.domain.remove');

    Route::post('/hosting/{plan}/order', [HostingController::class, 'order'])->name('hosting.order');
    Route::post('/hosting/{order}/showcase', [ShowcaseController::class, 'toggle'])->name('showcase.toggle');
    Route::get('/hosting/{order}/change', [PlanChangeController::class, 'show'])->name('hosting.change');
    Route::post('/hosting/{order}/change', [PlanChangeController::class, 'apply'])->name('hosting.change.apply');
    Route::post('/hosting/{order}/change/cancel', [PlanChangeController::class, 'cancelPending'])->name('hosting.change.cancel');
    Route::get('/domains/checkout', [DomainController::class, 'checkout'])->name('domains.checkout');
    Route::post('/domains/buy', [DomainController::class, 'buy'])->name('domains.buy');

    Route::get('/domains/transfer', [DomainTransferController::class, 'create'])->name('domains.transfer.create');
    Route::post('/domains/transfer', [DomainTransferController::class, 'store'])->middleware('throttle:10,1')->name('domains.transfer.store');
    Route::post('/domains/{domain}/transfer-out', [DomainTransferController::class, 'requestOut'])->name('domains.transfer-out');
    Route::post('/transfers/{transfer}/cancel', [DomainTransferController::class, 'cancel'])->name('transfers.cancel');

    Route::get('/domains/{domain}/manage', [DomainManageController::class, 'show'])->name('domains.manage');
    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/domains/{domain}/sync', [DomainManageController::class, 'sync'])->name('domains.sync');
        Route::post('/domains/{domain}/dns', [DomainManageController::class, 'addDnsRecord'])->name('domains.dns.add');
        Route::patch('/domains/{domain}/dns/{record}', [DomainManageController::class, 'updateDnsRecord'])->where('record', '[A-Za-z0-9_-]+')->name('domains.dns.update');
        Route::delete('/domains/{domain}/dns/{record}', [DomainManageController::class, 'deleteDnsRecord'])->where('record', '[A-Za-z0-9_-]+')->name('domains.dns.delete');
        Route::post('/domains/{domain}/nameservers', [DomainManageController::class, 'nameservers'])->name('domains.nameservers');
        Route::post('/domains/{domain}/lock', [DomainManageController::class, 'lock'])->name('domains.lock');
        Route::post('/domains/{domain}/privacy', [DomainManageController::class, 'privacy'])->name('domains.privacy');
        Route::post('/domains/{domain}/auto-renew', [DomainManageController::class, 'autoRenew'])->name('domains.auto-renew');
        Route::post('/domains/{domain}/auth-code', [DomainManageController::class, 'authCode'])->name('domains.auth-code');
    });

    Route::post('/domains/{domain}/renew', [RenewalController::class, 'domain'])->name('renewals.domain');
    Route::post('/orders/{order}/renew', [RenewalController::class, 'order'])->name('renewals.order');
    Route::get('/renew/{type}/{id}', [RenewalController::class, 'quick'])->whereIn('type', ['domain', 'hosting'])->middleware('signed')->name('renewals.quick');

    Route::post('/orders/{order}/auto-renew', [AutoRenewController::class, 'start'])->name('orders.auto-renew');
    Route::post('/orders/{order}/auto-renew/cancel', [AutoRenewController::class, 'cancel'])->name('orders.auto-renew.cancel');

    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::post('/invoices/{invoice}/pay', [InvoiceController::class, 'pay'])->middleware('throttle:30,1')->name('invoices.pay');
    Route::post('/invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::post('/invoices/{invoice}/refund', [RefundController::class, 'store'])->middleware('throttle:10,1')->name('refunds.store');
    Route::post('/orders/{order}/cancel-request', [RefundController::class, 'cancelService'])->middleware('throttle:10,1')->name('orders.cancel-request');
    Route::post('/refunds/{refundRequest}/withdraw', [RefundController::class, 'withdraw'])->name('refunds.withdraw');
    Route::post('/refunds/{refundRequest}/accept-offer', [RefundController::class, 'acceptOffer'])->name('refunds.accept-offer');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::put('/profile/two-factor', [ProfileController::class, 'updateTwoFactor'])->name('profile.two-factor');
    Route::post('/profile/totp/start', [ProfileController::class, 'startTotp'])->name('profile.totp.start');
    Route::post('/profile/totp/confirm', [ProfileController::class, 'confirmTotp'])->name('profile.totp.confirm');
    Route::post('/profile/totp/disable', [ProfileController::class, 'disableTotp'])->name('profile.totp.disable');
    Route::post('/profile/totp/backup-codes', [ProfileController::class, 'newBackupCodes'])->name('profile.totp.backup-codes');
    Route::get('/profile/export', [ProfileController::class, 'export'])->name('profile.export');
    Route::post('/profile/delete-request', [ProfileController::class, 'requestDeletion'])->name('profile.delete-request');
    Route::post('/profile/delete-request/cancel', [ProfileController::class, 'cancelDeletion'])->name('profile.delete-cancel');

    Route::get('/api-keys', [ApiKeyController::class, 'index'])->name('api-keys.index');
    Route::post('/api-keys', [ApiKeyController::class, 'store'])->middleware('throttle:20,1')->name('api-keys.store');
    Route::post('/api-keys/{apiKey}/revoke', [ApiKeyController::class, 'revoke'])->name('api-keys.revoke');

    Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('/tickets/create', [TicketController::class, 'create'])->name('tickets.create');
    Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
    Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::post('/tickets/{ticket}/reply', [TicketController::class, 'reply'])->name('tickets.reply');
    Route::post('/tickets/{ticket}/close', [TicketController::class, 'close'])->name('tickets.close');
    Route::post('/tickets/{ticket}/feedback', [TicketController::class, 'feedback'])->name('tickets.feedback');
    Route::get('/tickets/{ticket}/messages/{message}/attachment', [TicketController::class, 'attachment'])->name('tickets.attachment');
});

// Admin panel (staff only; see EnsureAdmin for the role areas)
Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/search', [AdminSearchController::class, 'index'])->name('search');

    Route::get('/status', [AdminStatusController::class, 'index'])->name('status.index');
    Route::post('/status/components', [AdminStatusController::class, 'storeComponent'])->name('status.components.store');
    Route::post('/status/components/{component}', [AdminStatusController::class, 'updateComponent'])->name('status.components.update');
    Route::delete('/status/components/{component}', [AdminStatusController::class, 'destroyComponent'])->name('status.components.destroy');
    Route::post('/status/incidents', [AdminStatusController::class, 'storeIncident'])->name('status.incidents.store');
    Route::post('/status/incidents/{incident}/updates', [AdminStatusController::class, 'addUpdate'])->name('status.incidents.update');

    Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
    Route::get('/plans/create', [PlanController::class, 'create'])->name('plans.create');
    Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
    Route::get('/plans/{plan}/edit', [PlanController::class, 'edit'])->name('plans.edit');
    Route::put('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
    Route::delete('/plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
    Route::post('/plans/{plan}/polar-product', [PlanController::class, 'createPolarProduct'])->name('plans.polar-product');
    Route::post('/plans/{plan}/polar-sync', [PlanController::class, 'syncPolarProduct'])->name('plans.polar-sync');

    Route::get('/addons', [AddonController::class, 'index'])->name('addons.index');
    Route::post('/addons', [AddonController::class, 'store'])->name('addons.store');
    Route::put('/addons/{addon}', [AddonController::class, 'update'])->name('addons.update');
    Route::delete('/addons/{addon}', [AddonController::class, 'destroy'])->name('addons.destroy');

    Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/export', [AdminOrderController::class, 'export'])->name('orders.export');
    Route::post('/orders/bulk', [AdminOrderController::class, 'bulk'])->name('orders.bulk');
    Route::patch('/orders/{order}/status', [AdminOrderController::class, 'updateStatus'])->name('orders.status');
    Route::post('/orders/{order}/activate', [AdminOrderController::class, 'activate'])->name('orders.activate');

    Route::get('/domains', [AdminDomainController::class, 'index'])->name('domains.index');
    Route::get('/domains/export', [AdminDomainController::class, 'export'])->name('domains.export');
    Route::post('/domains/bulk', [AdminDomainController::class, 'bulk'])->name('domains.bulk');
    Route::post('/domains/sync', [AdminDomainController::class, 'sync'])->name('domains.sync');

    Route::get('/domain-pricing', [AdminDomainPricingController::class, 'index'])->name('domain-pricing.index');
    Route::post('/domain-pricing/rules', [AdminDomainPricingController::class, 'updateSettings'])->name('domain-pricing.rules');
    Route::post('/domain-pricing/recalculate', [AdminDomainPricingController::class, 'recalculate'])->name('domain-pricing.recalculate');
    Route::patch('/domain-pricing/{domainTld}', [AdminDomainPricingController::class, 'updateTld'])->name('domain-pricing.update');
    Route::post('/domain-pricing/{domainTld}/auto', [AdminDomainPricingController::class, 'resetTld'])->name('domain-pricing.auto');

    Route::get('/monitors', [AdminMonitorController::class, 'index'])->name('monitors.index');
    Route::post('/monitors', [AdminMonitorController::class, 'store'])->name('monitors.store');
    Route::post('/monitors/{monitor}', [AdminMonitorController::class, 'update'])->name('monitors.update');
    Route::delete('/monitors/{monitor}', [AdminMonitorController::class, 'destroy'])->name('monitors.destroy');
    Route::post('/monitors/{monitor}/check', [AdminMonitorController::class, 'check'])->name('monitors.check');

    Route::get('/hosting-accounts', [HostingAccountController::class, 'index'])->name('hosting-accounts.index');
    Route::post('/hosting-accounts/import', [HostingAccountController::class, 'import'])->name('hosting-accounts.import');
    Route::post('/hosting-accounts/usage-check', [HostingAccountController::class, 'usageCheck'])->name('hosting-accounts.usage-check');
    Route::post('/hosting-accounts/bulk', [HostingAccountController::class, 'bulk'])->name('hosting-accounts.bulk');
    Route::get('/hosting-accounts/{account}', [HostingAccountController::class, 'show'])->name('hosting-accounts.show');
    Route::post('/hosting-accounts/{account}/login/{service}', [HostingAccountController::class, 'login'])->name('hosting-accounts.login');
    Route::post('/hosting-accounts/{account}/package', [HostingAccountController::class, 'changePackage'])->name('hosting-accounts.package');
    Route::post('/hosting-accounts/{account}/password', [HostingAccountController::class, 'password'])->name('hosting-accounts.password');
    Route::post('/hosting-accounts/{account}/reset-link', [HostingAccountController::class, 'resetLink'])->name('hosting-accounts.reset-link');
    Route::post('/hosting-accounts/{account}/terminate', [HostingAccountController::class, 'terminate'])->name('hosting-accounts.terminate');
    Route::patch('/hosting-accounts/{account}/assign', [HostingAccountController::class, 'assign'])->name('hosting-accounts.assign');
    Route::post('/hosting-accounts/{account}/suspend', [HostingAccountController::class, 'suspend'])->name('hosting-accounts.suspend');
    Route::post('/hosting-accounts/{account}/resume', [HostingAccountController::class, 'resume'])->name('hosting-accounts.resume');
    Route::delete('/hosting-accounts/{account}', [HostingAccountController::class, 'destroy'])->name('hosting-accounts.destroy');
    Route::delete('/domains/{domain}', [AdminDomainController::class, 'destroy'])->name('domains.destroy');

    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/customers/export', [CustomerController::class, 'export'])->name('customers.export');
    Route::get('/customers/privacy', [CustomerController::class, 'privacy'])->name('customers.privacy');
    Route::post('/customers/{user}/anonymize', [CustomerController::class, 'anonymize'])->name('customers.anonymize');
    Route::patch('/customers/{user}/role', [CustomerController::class, 'updateRole'])->name('customers.role');
    Route::post('/customers/{user}/impersonate', [CustomerController::class, 'impersonate'])->name('customers.impersonate');

    Route::get('/refunds', [AdminRefundController::class, 'index'])->name('refunds.index');
    Route::post('/refunds/{refundRequest}/approve', [AdminRefundController::class, 'approve'])->name('refunds.approve');
    Route::post('/refunds/{refundRequest}/decline', [AdminRefundController::class, 'decline'])->name('refunds.decline');

    Route::get('/transfers', [AdminTransferController::class, 'index'])->name('transfers.index');
    Route::post('/transfers/{transfer}/auth-code', [AdminTransferController::class, 'authCode'])->name('transfers.auth-code');
    Route::post('/transfers/{transfer}/status', [AdminTransferController::class, 'updateStatus'])->name('transfers.status');

    Route::get('/emails', [AdminEmailLogController::class, 'index'])->name('emails.index');

    Route::get('/email-templates', [AdminEmailTemplateController::class, 'index'])->name('email-templates.index');
    Route::get('/email-templates/{key}/edit', [AdminEmailTemplateController::class, 'edit'])->name('email-templates.edit');
    Route::post('/email-templates/{key}', [AdminEmailTemplateController::class, 'update'])->name('email-templates.update');
    Route::delete('/email-templates/{key}', [AdminEmailTemplateController::class, 'destroy'])->name('email-templates.destroy');

    Route::get('/invoices', [AdminInvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/export', [AdminInvoiceController::class, 'export'])->name('invoices.export');
    Route::post('/invoices/bulk', [AdminInvoiceController::class, 'bulk'])->name('invoices.bulk');
    Route::post('/invoices/reconcile', [AdminInvoiceController::class, 'reconcile'])->name('invoices.reconcile');
    Route::post('/invoices/retry-pending', [AdminInvoiceController::class, 'retryPendingAll'])->name('invoices.retry-pending');
    Route::patch('/invoices/{invoice}/status', [AdminInvoiceController::class, 'updateStatus'])->name('invoices.status');
    Route::post('/invoices/{invoice}/remind', [AdminInvoiceController::class, 'remind'])->name('invoices.remind');
    Route::post('/invoices/{invoice}/paid', [AdminInvoiceController::class, 'markPaid'])->name('invoices.paid');
    Route::post('/invoices/{invoice}/email', [AdminInvoiceController::class, 'resendEmail'])->name('invoices.email');
    Route::post('/invoices/{invoice}/check-payment', [AdminInvoiceController::class, 'checkPayment'])->name('invoices.check-payment');
    Route::post('/invoices/{invoice}/retry', [AdminInvoiceController::class, 'retryPending'])->name('invoices.retry');
    Route::post('/invoices/{invoice}/payment', [AdminInvoiceController::class, 'updatePayment'])->name('invoices.payment');
    Route::post('/invoices/{invoice}/notes', [AdminInvoiceController::class, 'updateNotes'])->name('invoices.notes');

    Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::get('/announcements/create', [AnnouncementController::class, 'create'])->name('announcements.create');
    Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::get('/announcements/{announcement}/edit', [AnnouncementController::class, 'edit'])->name('announcements.edit');
    Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
    Route::patch('/announcements/{announcement}/toggle', [AnnouncementController::class, 'toggle'])->name('announcements.toggle');
    Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');

    Route::get('/articles', [ArticleController::class, 'index'])->name('articles.index');
    Route::get('/articles/create', [ArticleController::class, 'create'])->name('articles.create');
    Route::post('/articles', [ArticleController::class, 'store'])->name('articles.store');
    Route::get('/articles/{article}/edit', [ArticleController::class, 'edit'])->name('articles.edit');
    Route::put('/articles/{article}', [ArticleController::class, 'update'])->name('articles.update');
    Route::delete('/articles/{article}', [ArticleController::class, 'destroy'])->name('articles.destroy');

    Route::get('/promo-codes', [AdminDiscountController::class, 'index'])->name('discounts.index');
    Route::post('/promo-codes', [AdminDiscountController::class, 'store'])->name('discounts.store');
    Route::patch('/promo-codes/local/{coupon}', [AdminDiscountController::class, 'localUpdate'])->whereNumber('coupon')->name('coupons.update');
    Route::delete('/promo-codes/local/{coupon}', [AdminDiscountController::class, 'localDestroy'])->whereNumber('coupon')->name('coupons.destroy');
    Route::get('/promo-codes/{discount}/edit', [AdminDiscountController::class, 'edit'])->whereUuid('discount')->name('discounts.edit');
    Route::patch('/promo-codes/{discount}/details', [AdminDiscountController::class, 'updateDetails'])->whereUuid('discount')->name('discounts.details');
    Route::patch('/promo-codes/{discount}', [AdminDiscountController::class, 'update'])->whereUuid('discount')->name('discounts.update');
    Route::delete('/promo-codes/{discount}', [AdminDiscountController::class, 'destroy'])->whereUuid('discount')->name('discounts.destroy');

    Route::get('/tickets', [AdminTicketController::class, 'index'])->name('tickets.index');
    Route::get('/tickets/{ticket}', [AdminTicketController::class, 'show'])->name('tickets.show');
    Route::post('/tickets/{ticket}/reply', [AdminTicketController::class, 'reply'])->name('tickets.reply');
    Route::post('/tickets/{ticket}/note', [AdminTicketController::class, 'note'])->name('tickets.note');
    Route::patch('/tickets/{ticket}/status', [AdminTicketController::class, 'updateStatus'])->name('tickets.status');
    Route::post('/canned-replies', [CannedReplyController::class, 'store'])->name('canned-replies.store');
    Route::delete('/canned-replies/{cannedReply}', [CannedReplyController::class, 'destroy'])->name('canned-replies.destroy');

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/revenue', [ReportController::class, 'revenue'])->name('reports.revenue');
    Route::post('/renewals/remind', [AdminRenewalReminderController::class, 'send'])->name('renewals.remind');
    Route::post('/renewals/dunning', [AdminRenewalReminderController::class, 'dunning'])->name('renewals.dunning');
    Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');

    Route::get('/health', [HealthController::class, 'index'])->name('health.index');
    Route::post('/health/backups', [HealthController::class, 'createBackup'])->name('backups.create');
    Route::get('/health/backups/{file}', [HealthController::class, 'downloadBackup'])->name('backups.download');

    Route::get('/subdomains', [AdminSubdomainController::class, 'index'])->name('subdomains.index');
    Route::post('/subdomains/orders/{order}/suspend', [AdminSubdomainController::class, 'suspend'])->name('subdomains.suspend');
    Route::post('/subdomains/orders/{order}/remove', [AdminSubdomainController::class, 'remove'])->name('subdomains.remove');
    Route::post('/subdomains/reports/{report}/resolve', [AdminSubdomainController::class, 'resolveReport'])->name('subdomains.reports.resolve');

    Route::get('/servers', [AdminServerController::class, 'index'])->name('servers.index');
    Route::post('/servers/groups', [AdminServerController::class, 'storeGroup'])->name('servers.groups.store');
    Route::put('/servers/groups/{group}', [AdminServerController::class, 'updateGroup'])->name('servers.groups.update');
    Route::delete('/servers/groups/{group}', [AdminServerController::class, 'destroyGroup'])->name('servers.groups.destroy');
    Route::post('/servers', [AdminServerController::class, 'store'])->name('servers.store');
    Route::put('/servers/{server}', [AdminServerController::class, 'update'])->name('servers.update');
    Route::delete('/servers/{server}', [AdminServerController::class, 'destroy'])->name('servers.destroy');
    Route::post('/servers/{server}/test', [AdminServerController::class, 'test'])->name('servers.test');
    Route::post('/servers/{server}/packages/sync', [AdminServerController::class, 'syncPackages'])->name('servers.packages.sync');

    Route::get('/integrations', [IntegrationController::class, 'index'])->name('integrations.index');
    Route::post('/integrations/freenetly', [IntegrationController::class, 'updateFreeNetly'])->name('integrations.freenetly.update');
    Route::post('/integrations/namesilo', [IntegrationController::class, 'updateNameSilo'])->name('integrations.namesilo.update');
    Route::post('/integrations/freenetly/test', [IntegrationController::class, 'testPanel'])->name('integrations.freenetly.test');
    Route::post('/integrations/freenetly/packages/sync', [IntegrationController::class, 'syncPackages'])->name('integrations.freenetly.packages.sync');
    Route::post('/integrations/polar', [IntegrationController::class, 'updatePolar'])->name('integrations.polar.update');
    Route::post('/integrations/polar/test', [IntegrationController::class, 'testPolar'])->name('integrations.polar.test');
    Route::post('/integrations/freenetly/accounts/{account}/login/{service}', [IntegrationController::class, 'login'])->name('integrations.freenetly.login');
    Route::post('/integrations/freenetly/accounts/{account}/suspend', [IntegrationController::class, 'suspend'])->name('integrations.freenetly.suspend');
    Route::post('/integrations/freenetly/accounts/{account}/resume', [IntegrationController::class, 'resume'])->name('integrations.freenetly.resume');
    Route::post('/integrations/namesilo/test', [IntegrationController::class, 'testRegistrar'])->name('integrations.namesilo.test');
    Route::post('/integrations/namesilo/import-tlds', [IntegrationController::class, 'importTlds'])->name('integrations.namesilo.import-tlds');
    Route::post('/integrations/inbound-email', [IntegrationController::class, 'updateInbound'])->name('integrations.inbound.update');
    Route::post('/integrations/inbound-email/secret', [IntegrationController::class, 'generateInboundSecret'])->name('integrations.inbound.secret');
    Route::post('/integrations/billing/key', [IntegrationController::class, 'generateBillingKey'])->name('integrations.billing.key');

    Route::get('/settings', [AdminSettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings', [AdminSettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/business', [AdminSettingsController::class, 'updateBusiness'])->name('settings.business');
    Route::post('/settings/subdomains', [AdminSettingsController::class, 'updateSubdomains'])->name('settings.subdomains');
    Route::post('/settings/subdomains/check', [AdminSettingsController::class, 'checkSubdomains'])->name('settings.subdomains.check');
    Route::post('/settings/subdomains/wildcard', [AdminSettingsController::class, 'createWildcard'])->name('settings.subdomains.wildcard');
    Route::post('/settings/seo', [AdminSettingsController::class, 'updateSeo'])->name('settings.seo');
    Route::post('/settings/ads', [AdminSettingsController::class, 'updateAds'])->name('settings.ads');
    Route::post('/settings/test', [AdminSettingsController::class, 'test'])->name('settings.test');
});
