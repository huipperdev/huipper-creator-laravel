<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('posts:publish-scheduled')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('outbox:process')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('subscriptions:expire-lapsed')
    ->everyFiveMinutes()
    ->withoutOverlapping(5);

Schedule::command('ops:cleanup-expired')
    ->everyFiveMinutes()
    ->withoutOverlapping(5);

Schedule::command('settlements:release-matured')
    ->hourly()
    ->withoutOverlapping(10);

Schedule::command('stories:prune-expired')
    ->hourly()
    ->withoutOverlapping(10);

Schedule::command('accounts:purge-deleted')
    ->daily()
    ->withoutOverlapping(30);
