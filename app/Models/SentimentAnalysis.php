<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SentimentAnalysis extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['keywords' => 'array', 'entities' => 'array', 'signals' => 'array', 'confidence' => 'float', 'analyzed_at' => 'datetime'];
    }

    public function analyzable()
    {
        return $this->morphTo();
    }

    public function modelVersion()
    {
        return $this->belongsTo(AiModelVersion::class, 'ai_model_version_id');
    }
}
