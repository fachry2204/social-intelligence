<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonitoringProject extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['platforms' => 'array', 'sentiment_config' => 'array', 'is_demo' => 'boolean', 'starts_at' => 'date', 'ends_at' => 'date',
            'public_accounts' => 'array', 'auto_collect' => 'boolean', 'last_requested_at' => 'datetime', 'last_successful_collection_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function posts()
    {
        return $this->hasMany(SocialPost::class);
    }

    public function keywords()
    {
        return $this->hasMany(MonitoringKeyword::class);
    }

    public function hashtags()
    {
        return $this->hasMany(MonitoringHashtag::class);
    }

    public function exclusions()
    {
        return $this->hasMany(MonitoringExclusion::class);
    }
}
