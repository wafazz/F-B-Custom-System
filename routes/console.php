<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Fire admin-scheduled push campaigns the moment they fall due.
// Output is appended to storage/logs/scheduler.log so you can confirm the
// cron is alive: `tail -f storage/logs/scheduler.log`.
Schedule::command('campaigns:dispatch')
    ->everyMinute()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/scheduler.log'));

// WhatsApp reminders for open orders not completed 10, 15 and 20 minutes after placement.
Schedule::command('orders:delay-alerts')
    ->everyMinute()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/scheduler.log'));

// WhatsApp follow-up to the customer about 1 hour after their paid order (kill-switch in HQ settings).
Schedule::command('orders:customer-followups')
    ->everyMinute()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/scheduler.log'));

// Batches that expired overnight stop counting as sellable stock.
Schedule::command('stock:sync-batches')
    ->dailyAt('00:01')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/scheduler.log'));

// Operations: create checklists and tasks, send reminders, mark late work.
Schedule::command('occ:tick')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/scheduler.log'));
