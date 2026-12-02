<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('queue:prune-failed', ['--hours' => 168])->daily()->onOneServer();

Schedule::command('billing:sync-online-payments')->everyMinute()->withoutOverlapping()->onOneServer();
