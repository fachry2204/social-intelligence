<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DomainLookup extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['records' => 'array', 'dns_status' => 'integer'];
}
