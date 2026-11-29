<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GeneratedReport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['content' => 'array'];
    }
}
