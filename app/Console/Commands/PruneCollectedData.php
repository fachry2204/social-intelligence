<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\NewsArticle;
use App\Models\SentimentAnalysis;
use App\Models\SocialComment;
use App\Models\SocialPost;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneCollectedData extends Command
{
    protected $signature = 'data:prune {--execute : Delete records; otherwise only report counts}';

    protected $description = 'Apply each user retention policy to collected posts, comments and analyses';

    public function handle(): int
    {
        User::query()->each(function ($user) {
            $cutoff = now()->subDays($user->retention_days);
            $posts = SocialPost::whereHas('project', fn ($q) => $q->where('user_id', $user->id))->where('collected_at', '<', $cutoff);
            $count = (clone $posts)->count();
            $news = NewsArticle::where('user_id', $user->id)->where('collected_at', '<', $cutoff);
            $newsCount = (clone $news)->count();
            $this->line("User {$user->id}: {$count} posts and {$newsCount} news articles eligible.");
            if (! $this->option('execute') || (! $count && ! $newsCount)) {
                return;
            }
            DB::transaction(function () use ($posts, $news, $user, $cutoff) {
                $postIds = (clone $posts)->pluck('id');
                $commentIds = SocialComment::whereIn('social_post_id', $postIds)->pluck('id');
                SentimentAnalysis::where('analyzable_type', SocialComment::class)->whereIn('analyzable_id', $commentIds)->delete();
                SentimentAnalysis::where('analyzable_type', SocialPost::class)->whereIn('analyzable_id', $postIds)->delete();
                SocialPost::whereIn('id', $postIds)->delete();
                $prunedNews = $news->delete();
                AuditLog::create(['user_id' => $user->id, 'event' => 'data.retention_pruned', 'metadata' => ['posts' => $postIds->count(), 'news_articles' => $prunedNews, 'cutoff' => $cutoff->toIso8601String()]]);
            });
        });

        return self::SUCCESS;
    }
}
