<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Send renewal reminder emails once a day.
Schedule::command('renewals:remind')->dailyAt('09:00');

// Overdue invoice notices, day 1, 3 and 7 (with optional suspension).
Schedule::command('invoices:dunning')->dailyAt('10:00');

// Check Polar for payments that missed the webhook, and alert on stuck orders.
Schedule::command('payments:reconcile')->everyFifteenMinutes()->withoutOverlapping();

// Retry activation of paid orders that are still pending.
Schedule::command('payments:retry-pending')->hourlyAt(25)->withoutOverlapping();

// Follow up on saved carts that did not turn into orders.
Schedule::command('carts:remind')->hourlyAt(15)->withoutOverlapping();

// Daily backup of the database and private files.
Schedule::command('backup:run')->dailyAt('02:00');

// Check hosting disk usage and warn customers at 80% and 90%.
Schedule::command('usage:check')->dailyAt('08:00');

// Email customers before an auto-renew charge is taken.
Schedule::command('orders:auto-renew-notice')->dailyAt('08:30')->withoutOverlapping();

// One daily email to staff with tickets, paid orders and open requests.
Schedule::command('staff:digest')->dailyAt('07:00')->withoutOverlapping();

// Alert staff about support tickets that passed their reply time target.
Schedule::command('tickets:sla-check')->everyTenMinutes()->withoutOverlapping();

// Refresh domain expiry dates and states from the registrar once a day.
Schedule::command('domains:sync')->dailyAt('04:30')->withoutOverlapping();

// Import all NameSilo extensions and update sale prices and homepage highlights.
Schedule::command('domains:import')->dailyAt('04:45')->withoutOverlapping();

// Check uptime monitors and update the status page with incidents.
Schedule::command('uptime:check')->everyFiveMinutes()->withoutOverlapping();
