<?php

namespace App\Domains\Subscription\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Entitlement extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'user_id',
        'creator_user_id',
        'grant_type',
        'scope_type',
        'scope_id',
        'source_provider',
        'source_transaction_ref',
        'status',
        'starts_at_utc',
        'expires_at_utc',
        'revoked_at_utc',
        'revoke_reason',
    ];

    protected function casts(): array
    {
        return [
            'scope_id' => 'integer',
            'starts_at_utc' => 'datetime',
            'expires_at_utc' => 'datetime',
            'revoked_at_utc' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
