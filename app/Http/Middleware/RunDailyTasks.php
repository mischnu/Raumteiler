<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replaces the cron job on web hosts (DAILY_TASKS_ON_VISIT, set by the installer): the first visit
 * of a day runs the nightly tasks, after the page has been sent.
 */
class RunDailyTasks
{
    public const TASKS = ['raumteiler:prune', 'raumteiler:prune-media', 'raumteiler:check-updates'];

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(): void
    {
        // add() is atomic, so visits at the same time don't run the tasks twice
        if (config('app.daily_tasks_on_visit') && Cache::add('daily-tasks:'.today()->toDateString(), true, now()->addDays(2))) {
            foreach (self::TASKS as $task) {
                rescue(fn () => Artisan::call($task));
            }
        }
    }
}
