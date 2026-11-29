<?php

namespace App\Jobs;

use App\Exceptions\PlatformApiException;
use App\Models\NewsCollection;
use App\Services\OnlineNews;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class CollectNewsRange implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public int $collectionId) {}

    public function handle(OnlineNews $news): void
    {
        $window = DB::transaction(function () {
            $run = NewsCollection::whereKey($this->collectionId)->lockForUpdate()->first();
            if (! $run || ! in_array($run->status, ['queued', 'running'], true) || $run->active_window || ! $run->pending_windows) {
                return null;
            }
            $windows = $run->pending_windows;
            $window = array_shift($windows);
            $run->update(['status' => 'running', 'active_window' => $window, 'pending_windows' => $windows, 'started_at' => $run->started_at ?? now()]);

            return $window;
        });
        if (! $window) {
            return;
        }
        $run = NewsCollection::findOrFail($this->collectionId);
        try {
            $result = $news->collect($run->user_id, $run->query, $window['from'], $window['to']);
        } catch (PlatformApiException $e) {
            $this->pause($window, $e->reason);

            return;
        }
        $continue = DB::transaction(function () use ($window, $result) {
            $run = NewsCollection::whereKey($this->collectionId)->lockForUpdate()->firstOrFail();
            $run->articles()->syncWithoutDetaching($result['ids']);
            $pending = $run->pending_windows;
            $saturated = $run->saturated_days ?? [];
            $datePartition = $result['supports_date_partition'] ?? true;
            if ($datePartition && $result['provider_count'] >= 100) {
                $from = Carbon::parse($window['from']);
                $to = Carbon::parse($window['to']);
                if ($from->lt($to)) {
                    $middle = $from->copy()->addDays((int) floor($from->diffInDays($to) / 2));
                    $pending[] = ['from' => $from->toDateString(), 'to' => $middle->toDateString()];
                    $pending[] = ['from' => $middle->addDay()->toDateString(), 'to' => $to->toDateString()];
                } else {
                    $saturated[] = $from->toDateString();
                }
            }
            $unknown = $run->unknown_dates + $result['unknown_dates'];
            $run->update(['pending_windows' => $pending, 'active_window' => null, 'saturated_days' => array_values(array_unique($saturated)),
                'requests_completed' => $run->requests_completed + 1, 'unknown_dates' => $unknown,
                'status' => $pending ? 'queued' : ($saturated || $unknown || ! $datePartition ? 'partial' : 'completed'), 'finished_at' => $pending ? null : now()]);

            return (bool) $pending;
        });
        if ($continue) {
            try {
                self::dispatch($run->id)->delay(now()->addSeconds(2));
            } catch (\Throwable $e) {
                $this->pause(null, 'queue_unavailable');
            }
        }
    }

    private function pause(?array $window, string $reason): void
    {
        DB::transaction(function () use ($window, $reason) {
            $run = NewsCollection::whereKey($this->collectionId)->lockForUpdate()->first();
            if (! $run) {
                return;
            }
            $pending = $run->pending_windows;
            $retry = $window ?? $run->active_window;
            if ($retry) {
                array_unshift($pending, $retry);
            }
            $run->update(['status' => 'paused', 'pending_windows' => $pending, 'active_window' => null,
                'errors' => [['reason' => $reason, 'at' => now()->toIso8601String()]], 'finished_at' => now()]);
        });
    }

    public function failed(?\Throwable $e): void
    {
        $this->pause(null, 'worker_failure');
    }
}
