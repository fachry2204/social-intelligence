<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NewsCollection extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['pending_windows' => 'array', 'active_window' => 'array', 'saturated_days' => 'array', 'errors' => 'array',
            'from_date' => 'date', 'to_date' => 'date', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function articles()
    {
        return $this->belongsToMany(NewsArticle::class, 'news_collection_articles');
    }
}
