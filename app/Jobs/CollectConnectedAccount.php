<?php

namespace App\Jobs;

use App\Exceptions\PlatformApiException;
use App\Models\CollectionJob;
use App\Models\CollectionLog;
use App\Models\MonitoringProject;
use App\Models\SocialConnection;
use App\Models\SocialPost;
use App\Services\MetaPlatform;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CollectConnectedAccount implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $connectionId, public int $collectionId) {}

    public function handle(MetaPlatform $api): void
    {
        $job = CollectionJob::findOrFail($this->collectionId);
        $connection = SocialConnection::with('token')->find($this->connectionId);
        $job->update(['status' => 'running', 'started_at' => now()]);
        try {
            if (! $connection || $connection->status !== 'connected' || ! $connection->token?->isUsable()) {
                throw new PlatformApiException('token_expired');
            }
            $platform = $connection->platform;
            $token = $connection->token->access_token;
            $fields = $platform === 'instagram' ? 'id,caption,permalink,timestamp,username,like_count,comments_count' : 'id,text,timestamp,permalink,username';
            $path = $connection->platform_user_id.($platform === 'instagram' ? '/media' : '/threads');
            $after = null;
            $partial = ($job->coverage['comments_coverage'] ?? null) === 'partial_or_unavailable';
            // Each run is bounded. A retained cursor can be continued by the next queued page job.
            $page = $api->get($platform, $path, $token, array_filter(['fields' => $fields, 'limit' => 5, 'after' => $job->cursor]), $connection->login_mode ?? 'instagram');
            if (! isset($page['data']) || ! is_array($page['data'])) {
                throw new PlatformApiException('invalid_response');
            }
            foreach ($page['data'] as $record) {
                if (empty($record['id'])) {
                    throw new PlatformApiException('invalid_record');
                }
                preg_match_all('/#([\pL\pN_]+)/u', $record['caption'] ?? $record['text'] ?? '', $tags);
                $post = SocialPost::updateOrCreate(['monitoring_project_id' => $job->monitoring_project_id, 'platform' => $platform, 'external_id' => (string) $record['id']],
                    ['social_connection_id' => $connection->id, 'username' => $record['username'] ?? $connection->username, 'text' => $record['caption'] ?? $record['text'] ?? null,
                        'hashtags' => $tags[1], 'permalink' => $record['permalink'] ?? null, 'source_type' => 'post', 'availability_status' => 'available',
                        'engagement' => isset($record['like_count']) ? $record['like_count'] + ($record['comments_count'] ?? 0) : null,
                        'published_at' => isset($record['timestamp']) ? Carbon::parse($record['timestamp'])->timezone(config('app.timezone')) : null, 'collected_at' => now(), 'is_demo' => false]);
                $job->increment('records_collected');
                try {
                    $comments = $api->get($platform, $record['id'].($platform === 'instagram' ? '/comments' : '/replies'), $token, ['fields' => 'id,text,timestamp,username', 'limit' => 25], $connection->login_mode ?? 'instagram');
                    if (! isset($comments['data']) || ! is_array($comments['data'])) {
                        throw new PlatformApiException('invalid_response');
                    }
                    foreach (($comments['data'] ?? []) as $comment) {
                        if (empty($comment['id'])) {
                            continue;
                        }
                        $post->comments()->updateOrCreate(['external_id' => (string) $comment['id']], ['username' => $comment['username'] ?? null, 'text' => $comment['text'] ?? null, 'published_at' => isset($comment['timestamp']) ? Carbon::parse($comment['timestamp'])->timezone(config('app.timezone')) : null, 'collected_at' => now(), 'availability_status' => 'available']);
                    }
                    if (! empty($comments['paging']['next'])) {
                        $partial = true;
                    }
                } catch (PlatformApiException $error) {
                    $partial = true;
                    CollectionLog::create(['collection_job_id' => $job->id, 'level' => 'warning', 'code' => $error->reason, 'message' => 'Komentar/replies tidak tersedia untuk satu postingan; bukan berarti jumlahnya nol.', 'http_status' => $error->httpStatus]);
                }
            }
            $after = $page['paging']['cursors']['after'] ?? null;
            $hasMore = ! empty($page['paging']['next']) && is_string($after);
            if (! empty($page['paging']['next']) && ! is_string($after)) {
                throw new PlatformApiException('invalid_pagination');
            }
            if ($hasMore && $after === $job->cursor) {
                throw new PlatformApiException('pagination_stalled');
            }
            $job->update(['status' => $hasMore ? 'queued' : ($partial ? 'partial' : 'completed'), 'cursor' => $hasMore ? $after : null, 'pages_collected' => $job->pages_collected + 1,
                'finished_at' => $hasMore ? null : now(), 'coverage' => ['connection_id' => $connection->id, 'scope' => 'authorized_account_only', 'comments_coverage' => $partial ? 'partial_or_unavailable' : 'first_page_only', 'ai_analysis' => 'not_run']]);
            MonitoringProject::whereKey($job->monitoring_project_id)->update(['last_successful_collection_at' => now()]);
            if ($hasMore) {
                self::dispatch($connection->id, $job->id)->delay(now()->addSeconds(2));
            }
        } catch (PlatformApiException $error) {
            $job->update(['status' => 'failed', 'finished_at' => now()]);
            CollectionLog::create(['collection_job_id' => $job->id, 'level' => 'error', 'code' => $error->reason, 'message' => $error->getMessage(), 'http_status' => $error->httpStatus]);
            if ($connection && $error->reason === 'token_expired') {
                $connection->update(['status' => 'expired']);
            }
        }
    }

    public function failed(?\Throwable $error): void
    {
        CollectionJob::whereKey($this->collectionId)->update(['status' => 'failed', 'finished_at' => now()]);
        CollectionLog::create(['collection_job_id' => $this->collectionId, 'level' => 'error', 'code' => 'worker_failure', 'message' => 'Worker berhenti sebelum koleksi selesai. Jalankan ulang sinkronisasi.']);
    }
}
