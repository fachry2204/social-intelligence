<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OauthToken extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'expires_at' => 'datetime', 'refreshed_at' => 'datetime', 'is_non_expiring' => 'boolean'];
    }

    public function isUsable(): bool
    {
        return $this->is_non_expiring || ($this->expires_at?->isFuture() ?? false);
    }

    public function connection()
    {
        return $this->belongsTo(SocialConnection::class, 'social_connection_id');
    }
}
