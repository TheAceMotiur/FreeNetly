<?php

namespace App\Providers;

use App\Support\PhpMailTransport;
use App\Support\Settings;
use Illuminate\Support\Facades\Mail;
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

        Settings::applyToConfig();
    }
}
