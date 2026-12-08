<?php

namespace App\Domains\Identity\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserDevice extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'user_id',
        'device_name',
        'platform',
        'personal_access_token_id',
        'web_session_id',
        'push_token',
        'push_provider',
        'ip_address',
        'user_agent',
        'last_active_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'last_active_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
