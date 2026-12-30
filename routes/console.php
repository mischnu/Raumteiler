<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Auf dem Webhost per Cronjob jede Minute: php artisan schedule:run
// Als call() statt command(), weil command() neue Prozesse startet (proc_open) – das sperren viele Webhoster.
foreach (['raumteiler:prune' => '03:15', 'raumteiler:prune-media' => '03:30', 'raumteiler:check-updates' => '03:45'] as $command => $time) {
    Schedule::call(fn () => Artisan::call($command))->name($command)->dailyAt($time);
}
