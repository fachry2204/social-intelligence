<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocialComment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'collected_at' => 'datetime'];
    }

    public function post()
    {
        return $this->belongsTo(SocialPost::class, 'social_post_id');
    }

    public function analysis()
    {
        return $this->morphOne(SentimentAnalysis::class, 'analyzable')->latestOfMany();
    }
}
