<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;


Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('telescope:prune')->daily();
Schedule::command('paymongo:reconcile')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('sms:reminders --send')->dailyAt('09:00')->timezone('Asia/Manila')->withoutOverlapping(30)
    ->when(fn () => config('opensms.enabled') && config('opensms.scheduled_reminders'));
Schedule::command('sms:reminders --sync')->everyFiveMinutes()->withoutOverlapping(10)
    ->when(fn () => config('opensms.enabled'));
