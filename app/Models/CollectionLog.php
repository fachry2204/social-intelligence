<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CollectionLog extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_limit' => 'array'];
    }
}
