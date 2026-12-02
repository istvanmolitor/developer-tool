<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

test('scheduled tasks are evaluated every minute', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event) => str_contains((string) $event->command, 'scheduled-tasks:run'));

    expect($events)->toHaveCount(1)
        ->and($events->first())
        ->expression->toBe('* * * * *')
        ->withoutOverlapping->toBeTrue();
});
