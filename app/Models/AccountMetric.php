<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountMetric extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['metrics' => 'array', 'measured_on' => 'date'];
    }
}
