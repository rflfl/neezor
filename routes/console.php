<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('app:send-appointment-reminders')->dailyAt('08:00');
Schedule::command('app:send-monthly-report')->monthlyOn(1, '08:00');
Schedule::command('subscriptions:expire-trials')
    ->dailyAt('03:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping(3600)
    ->runInBackground();

Schedule::command('subscriptions:finalize-cancellations')
    ->dailyAt('03:05')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping(3600)
    ->runInBackground();

Schedule::command('subscriptions:apply-scheduled-plan-changes')
    ->dailyAt('03:10')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping(3600)
    ->runInBackground();

Schedule::command('subscriptions:reconcile-asaas')
    ->dailyAt('04:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping(3600)
    ->runInBackground();

Schedule::command('imports:purge')->everyMinute()->withoutOverlapping(5);
