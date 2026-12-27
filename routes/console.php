<?php

use App\Domain\Auth\AccountDeletion;
use App\Domain\Auth\DataExports;
use App\Domain\Auth\SignInRecorder;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled work (docs/30-operations/40-automations.md, 50-loyalty.md)
|--------------------------------------------------------------------------
|
| Every command reads its state from the database, so a missed run catches
| up on the next one. `php artisan schedule:run` every minute (cron).
|
*/

$commands = [
    'automations:gift-cards' => 'everyFiveMinutes',
    'automations:abandoned-carts' => 'everyTenMinutes',
    'products:release' => 'everyFifteenMinutes',
    'automations:back-in-stock' => 'everyFifteenMinutes',
    'automations:expire-transfers' => 'everyFifteenMinutes',
    'automations:expire-pickups' => 'hourly',
    'automations:review-requests' => 'hourly',
    'automations:browse-abandonment' => 'hourly',
    'shipments:sync' => 'everyThirtyMinutes',
    'marketplace:sync' => 'everyFifteenMinutes',
    'indexnow:submit' => 'hourly',
    'support:close-idle' => 'everyFiveMinutes',
    'newsletters:send' => 'everyMinute',
];

foreach ($commands as $command => $frequency) {
    Schedule::command($command)->{$frequency}()->withoutOverlapping()->onOneServer();
}

$daily = [
    'subscriptions:run' => '08:00',
    'automations:low-stock' => '09:00',
    'automations:transfer-reminders' => '10:00',
    'automations:first-burn-care' => '10:00',
    'automations:reorder-reminders' => '10:00',
    'automations:favourites' => '11:00',
    'automations:satisfaction-survey' => '10:00',
    'automations:subscription-upcoming' => '10:00',
    'reminders:send' => '09:00',
    'loyalty:birthdays' => '09:00',
    'loyalty:notify-expiring' => '10:00',
];

foreach ($daily as $command => $time) {
    Schedule::command($command)->dailyAt($time)->withoutOverlapping()->onOneServer();
}

/* The queue's figures for Horizon, when Redis carries the queue. */
if (config('queue.default') === 'redis') {
    Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();
}

/* Accounts closed 30 days ago, expired data copies, old sign-in records (app/Domain/Auth). */
Schedule::call(fn () => app(AccountDeletion::class)->purgeDue())->dailyAt('03:30')->name('accounts:purge')->onOneServer();
Schedule::call(fn () => DataExports::prune())->dailyAt('03:40')->name('data-exports:prune')->onOneServer();
Schedule::call(fn () => SignInRecorder::prune())->dailyAt('03:50')->name('login-activities:prune')->onOneServer();

/* Prunable models (assistant conversations after 30 days …). */
Schedule::command('model:prune')->dailyAt('04:00')->onOneServer();

/* Points (docs/30-operations/50-loyalty.md) and unpaid card orders (stock reservation). */
Schedule::command('loyalty:release')->dailyAt('00:05')->withoutOverlapping()->onOneServer();
Schedule::command('loyalty:expire')->dailyAt('00:15')->withoutOverlapping()->onOneServer();
Schedule::command('loyalty:spend')->dailyAt('00:20')->withoutOverlapping()->onOneServer();
Schedule::command('loyalty:tiers')->yearlyOn(1, 1, '00:30')->withoutOverlapping()->onOneServer();
Schedule::command('orders:release-card-reservations')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

/* The display currencies' daily rates (decision 0065), three times a day: the central bank publishes at 15:30; the morning and midday runs cover a missed afternoon. */
Schedule::command('currency:rates')->cron('0 9,13,16 * * *')->withoutOverlapping()->onOneServer();
