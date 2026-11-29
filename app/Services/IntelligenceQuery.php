<?php

namespace App\Services;

use App\Models\MonitoringProject;
use App\Models\SocialComment;
use App\Models\SocialPost;
use Illuminate\Database\Eloquent\Builder;

class IntelligenceQuery
{
    public function projects(int $userId): Builder
    {
        return MonitoringProject::where('user_id', $userId)
            ->where(fn ($q) => $q->where('monitoring_mode', 'public_listening')->when($this->demo(), fn ($q) => $q->orWhere('is_demo', true)))
            ->when(! $this->demo(), fn ($q) => $q->where('is_demo', false));
    }

    public function demo(): bool
    {
        return config('intelligence.demo') && app()->environment(['local', 'testing']);
    }

    public function posts(int $userId, array $filters): Builder
    {
        $query = SocialPost::whereIn('monitoring_project_id', $this->projects($userId)->select('id'));
        if (! $this->demo()) {
            $query->where('is_demo', false);
        }
        if (! empty($filters['project'])) {
            $query->where('monitoring_project_id', $filters['project']);
        }
        if (! empty($filters['platform'])) {
            $query->where('platform', $filters['platform']);
        }

        return $this->contentFilters($query, $filters);
    }

    public function comments(int $userId, array $filters): Builder
    {
        $parentFilters = array_intersect_key($filters, array_flip(['project', 'platform']));

        return $this->contentFilters(SocialComment::whereIn('social_post_id', $this->posts($userId, $parentFilters)->select('id')), $filters);
    }

    private function contentFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['from'])) {
            $query->where('published_at', '>=', $filters['from'].' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $query->where('published_at', '<=', $filters['to'].' 23:59:59');
        }
        if (! empty($filters['q'])) {
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']).'%';
            $query->where(fn ($q) => $q->whereRaw("text LIKE ? ESCAPE '!'", [$term])->orWhereRaw("username LIKE ? ESCAPE '!'", [$term]));
        }
        foreach (['sentiment', 'topic', 'emotion'] as $key) {
            if (! empty($filters[$key])) {
                $query->whereHas('analysis', fn ($q) => $q->where($key, $filters[$key]));
            }
        }

        return $query;
    }

    public function row($item, string $type): array
    {
        $post = $type === 'post' ? $item : $item->post;

        return ['id' => $item->id, 'type' => $type, 'platform' => $post->platform, 'username' => $item->username, 'text' => $item->text,
            'published_at' => $item->published_at?->toIso8601String(), 'engagement' => $item->engagement, 'permalink' => $item->permalink,
            'availability_status' => $item->availability_status, 'is_demo' => $post->is_demo, 'project' => $post->project?->name, 'analysis' => $item->analysis,
            'source_type' => $post->source_type, 'provenance' => $post->provenance];
    }
}
