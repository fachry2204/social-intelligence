<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocialConnection extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'last_connected_at' => 'datetime'];
    }

    public function token()
    {
        return $this->hasOne(OauthToken::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
