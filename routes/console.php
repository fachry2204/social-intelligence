<?php

use App\Models\MonitoringProject;
use App\Services\PublicListening;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Validation\ValidationException;

Schedule::command('data:prune --execute')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('listening:collect')->everyMinute()->withoutOverlapping();

Artisan::command('listening:collect', function () {
    $count = 0;
    MonitoringProject::where('monitoring_mode', 'public_listening')->where('status', 'active')->where('auto_collect', true)->where('is_demo', false)
        ->whereDate('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', now()))
        ->each(function ($project) use (&$count) {
            if ($project->last_requested_at && $project->last_requested_at->addMinutes($project->collection_interval_minutes)->isFuture()) {
                return;
            }
            try {
                $count += count(app(PublicListening::class)->dispatch($project));
            } catch (ValidationException $e) {
                // Readiness and active jobs are visible in the UI; never fabricate a successful collection.
            }
        });
    $this->info($count.' public query jobs queued.');
})->purpose('Queue due public listening projects with approved source access');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
