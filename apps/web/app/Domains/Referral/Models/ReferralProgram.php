<?php

namespace App\Domains\Referral\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class ReferralProgram extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'code',
        'name',
        'status',
        'attribution_window_days',
        'min_qualifying_order_minor',
        'reward_type',
        'reward_value',
        'max_rewards_per_referrer',
    ];

    protected function casts(): array
    {
        return [
            'attribution_window_days' => 'integer',
            'min_qualifying_order_minor' => 'integer',
            'reward_value' => 'integer',
            'max_rewards_per_referrer' => 'integer',
        ];
    }
}
