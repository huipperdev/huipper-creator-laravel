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
        'redeemed_at_utc',
        'redeemed_subscription_id',
        'revoked_at_utc',
        'revoke_reason',
    ];

    protected function casts(): array
    {
        return [
            'reward_value' => 'integer',
            'granted_at_utc' => 'datetime',
            'redeemed_at_utc' => 'datetime',
            'redeemed_subscription_id' => 'integer',
            'revoked_at_utc' => 'datetime',
        ];
    }
}
