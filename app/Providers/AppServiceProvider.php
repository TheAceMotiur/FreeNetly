<?php

namespace App\Providers;

use App\Support\PhpMailTransport;
use App\Support\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // "PHP Mail" sends with the mail() function of the server. No SMTP
        // details are needed. SMTP stays available as a choice in Settings.
        Mail::extend('phpmail', fn (array $config = []): PhpMailTransport => new PhpMailTransport());

        // Stop scripts that scan free subdomain names or place many subdomain orders.
        RateLimiter::for('subdomain-check', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('subdomain-order', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: $request->ip()));

        Settings::applyToConfig();
    }
}
