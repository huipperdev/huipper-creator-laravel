<?php

namespace App\Domains\Referral\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class ReferralReward extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'attribution_id',
        'recipient_user_id',
        'reward_type',
        'reward_value',
        'status',
        'granted_at_utc',
        'revoked_at_utc',
        'revoke_reason',
    ];

    protected function casts(): array
    {
        return [
            'reward_value' => 'integer',
            'granted_at_utc' => 'datetime',
            'revoked_at_utc' => 'datetime',
        ];
    }
}
