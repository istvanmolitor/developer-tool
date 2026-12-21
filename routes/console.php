<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Download the new messages of every active mailbox once a day.
Schedule::command('mailboxes:fetch')
    ->dailyAt(config('developer-tool.mailbox_fetch_time'))
    ->timezone(config('developer-tool.mailbox_fetch_timezone'))
    ->withoutOverlapping();

// Every minute, queue the prompt of every scheduled task whose next occurrence is due.
Schedule::command('scheduled-tasks:run')
    ->everyMinute()
    ->withoutOverlapping();

// Every minute, nudge the task queue — a safety net for cold starts and any
// missed trigger, so a free system picks up the next task even without an event.
Schedule::command('tasks:process')
    ->everyMinute()
    ->withoutOverlapping();

// A nightly gzip-ed mysqldump of the control plane's own database, on top of the
// MySQL binary log, so the data is recoverable even if the binlog is lost.
Schedule::command('db:backup')
    ->dailyAt('03:30')
    ->withoutOverlapping();

// Keep each project's stored sandbox container status in step with reality,
// catching containers that stopped outside the start/stop buttons. A no-op when
// the sandbox is off.
Schedule::command('projects:sync-container-status')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Keep the public reverse-proxy vhosts in step with which project apps are
// actually running, catching apps that stopped outside the start/stop buttons.
// A no-op unless the public project proxy is configured.
Schedule::command('projects:sync-caddy')
    ->everyFiveMinutes()
    ->withoutOverlapping();
