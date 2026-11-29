<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocialPost extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['hashtags' => 'array', 'provenance' => 'array', 'is_demo' => 'boolean', 'published_at' => 'datetime', 'collected_at' => 'datetime'];
    }

    public function project()
    {
        return $this->belongsTo(MonitoringProject::class, 'monitoring_project_id');
    }

    public function comments()
    {
        return $this->hasMany(SocialComment::class);
    }

    public function analysis()
    {
        return $this->morphOne(SentimentAnalysis::class, 'analyzable')->latestOfMany();
    }

    protected static function booted(): void
    {
        static::deleting(fn ($post) => $post->analysis()->delete());
    }
}
