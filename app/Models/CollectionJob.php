<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CollectionJob extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['coverage' => 'array'];
    }
}
