<?php

namespace App\Jobs;

use App\Exceptions\PlatformApiException;
use App\Models\CollectionJob;
use App\Models\CollectionLog;
use App\Models\MonitoringProject;
use App\Models\SocialConnection;
use App\Models\SocialPost;
use App\Services\MetaPlatform;
use App\Services\PublicListening;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class CollectPublicConversation implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $collectionId) {}

    public function handle(MetaPlatform $api, PublicListening $listening): void
    {
        $job = CollectionJob::findOrFail($this->collectionId);
        if (! in_array($job->status, ['queued', 'running'], true)) {
            return;
        }
        $project = MonitoringProject::with(['keywords', 'hashtags', 'exclusions'])->findOrFail($job->monitoring_project_id);
        $coverage = $job->coverage;
        $job->update(['status' => 'running', 'started_at' => $job->started_at ?? now()]);
        try {
            if ($project->status !== 'active' || $project->monitoring_mode !== 'public_listening') {
                throw new PlatformApiException('project_paused');
            }
            $connection = SocialConnection::with('token')->find($coverage['connection_id']);
            if (! $connection || $connection->user_id !== $project->user_id || $connection->platform !== $job->platform
                || ! $listening->capabilities($project->user_id)[$job->platform]['ready'] || ! $connection->token?->isUsable()) {
                throw new PlatformApiException('public_source_not_ready');
            }
            $token = $connection->token->access_token;
            if ($job->platform === 'instagram') {
                if (empty($coverage['hashtag_id'])) {
                    $this->reserveHashtag($connection->id, $coverage['query']);
                    $lookup = $api->get('instagram', 'ig_hashtag_search', $token, ['user_id' => $connection->platform_user_id, 'q' => $coverage['query']], 'unified');
                    $tagId = $lookup['data'][0]['id'] ?? null;
                    if (! is_string($tagId) || ! ctype_digit($tagId)) {
                        throw new PlatformApiException('hashtag_not_available');
                    }
                    $coverage['hashtag_id'] = $tagId;
                    $job->update(['coverage' => $coverage]);
                }
                $page = $api->get('instagram', $coverage['hashtag_id'].'/recent_media', $token, array_filter([
                    'user_id' => $connection->platform_user_id, 'fields' => 'id,caption,permalink,timestamp,like_count,comments_count', 'limit' => 25, 'after' => $job->cursor,
                ]), 'unified');
            } else {
                $page = $api->get('threads', 'keyword_search', $token, array_filter(['q' => $coverage['query'], 'search_type' => 'RECENT',
                    'fields' => 'id,text,username,timestamp,permalink', 'limit' => 25, 'after' => $job->cursor]));
            }
            if (! isset($page['data']) || ! is_array($page['data'])) {
                throw new PlatformApiException('invalid_response');
            }
            $inserted = 0;
            $filtered = 0;
            $duplicates = 0;
            foreach ($page['data'] as $raw) {
                if (empty($raw['id']) || empty($raw['timestamp'])) {
                    throw new PlatformApiException('invalid_record');
                }
                $text = $raw['caption'] ?? $raw['text'] ?? '';
                preg_match_all('/#([\pL\pN_]+)/u', $text, $tags);
                $record = ['platform' => $job->platform, 'text' => $text, 'username' => $raw['username'] ?? null, 'hashtags' => $tags[1],
                    'published_at' => Carbon::parse($raw['timestamp'])->utc()];
                // Query result membership is evidence of the hashtag even when a caption is omitted.
                if ($job->platform === 'instagram' && ! in_array($coverage['query'], $record['hashtags'], true)) {
                    $record['hashtags'][] = $coverage['query'];
                }
                if (! $listening->matches($project, $record)) {
                    $filtered++;

                    continue;
                }
                $link = $raw['permalink'] ?? null;
                $host = strtolower((string) parse_url($link ?? '', PHP_URL_HOST));
                $hosts = $job->platform === 'instagram' ? ['instagram.com', 'www.instagram.com'] : ['threads.net', 'www.threads.net', 'threads.com', 'www.threads.com'];
                $link = parse_url($link ?? '', PHP_URL_SCHEME) === 'https' && in_array($host, $hosts, true) ? $link : null;
                $post = SocialPost::firstOrCreate(['monitoring_project_id' => $project->id, 'platform' => $job->platform, 'external_id' => (string) $raw['id']],
                    $record + ['social_connection_id' => $connection->id, 'permalink' => $link, 'collected_at' => now(), 'is_demo' => false,
                        'source_type' => $job->platform === 'instagram' ? 'public_hashtag' : 'public_keyword',
                        'engagement' => isset($raw['like_count'], $raw['comments_count']) ? $raw['like_count'] + $raw['comments_count'] : null,
                        'provenance' => ['provider' => 'Meta API', 'method' => $coverage['method'], 'query' => $coverage['query'], 'collected_at' => now()->toIso8601String()]]);
                $post->wasRecentlyCreated ? $inserted++ : $duplicates++;
            }
            $hasMore = ! empty($page['paging']['next']);
            $cursor = $page['paging']['cursors']['after'] ?? null;
            if ($hasMore && (! is_string($cursor) || $cursor === $job->cursor || strlen($cursor) > 4096)) {
                throw new PlatformApiException('invalid_pagination');
            }
            $pages = $job->pages_collected + 1;
            $continue = $hasMore && $pages < 3;
            $coverage['filtered'] = ($coverage['filtered'] ?? 0) + $filtered;
            $coverage['duplicates'] = ($coverage['duplicates'] ?? 0) + $duplicates;
            $coverage['has_more'] = $hasMore;
            $coverage['stop_reason'] = $hasMore && ! $continue ? 'page_limit_reached' : ($continue ? 'continuing' : 'provider_results_exhausted');
            $job->update(['records_collected' => $job->records_collected + $inserted, 'pages_collected' => $pages, 'coverage' => $coverage,
                'status' => $continue ? 'queued' : ($hasMore ? 'partial' : 'completed'), 'cursor' => $hasMore ? $cursor : null, 'finished_at' => $continue ? null : now()]);
            $project->update(['last_successful_collection_at' => now()]);
            if ($continue) {
                self::dispatch($job->id)->delay(now()->addSeconds(3));
            }
        } catch (PlatformApiException $e) {
            $job->update(['status' => $job->records_collected ? 'partial' : 'failed', 'finished_at' => now(), 'coverage' => $coverage + ['error' => $e->reason]]);
            CollectionLog::create(['collection_job_id' => $job->id, 'level' => 'error', 'code' => $e->reason, 'message' => $e->getMessage(), 'http_status' => $e->httpStatus]);
        }
    }

    private function reserveHashtag(int $connectionId, string $hashtag): void
    {
        DB::transaction(function () use ($connectionId, $hashtag) {
            SocialConnection::whereKey($connectionId)->lockForUpdate()->firstOrFail();
            $queries = DB::table('public_hashtag_queries')->where('social_connection_id', $connectionId)->where('queried_at', '>=', now()->subDays(7));
            if (! (clone $queries)->where('hashtag', $hashtag)->exists() && (clone $queries)->distinct()->count('hashtag') >= 30) {
                throw new PlatformApiException('hashtag_weekly_quota');
            }
            DB::table('public_hashtag_queries')->insert(['social_connection_id' => $connectionId, 'hashtag' => $hashtag, 'queried_at' => now()]);
        });
    }

    public function failed(?\Throwable $e): void
    {
        $job = CollectionJob::find($this->collectionId);
        $job?->update(['status' => 'failed', 'finished_at' => now(), 'coverage' => array_merge($job->coverage ?? [], ['error' => 'worker_failure'])]);
    }
}
