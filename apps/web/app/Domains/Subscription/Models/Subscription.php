<?php

namespace App\Domains\Subscription\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'fan_user_id',
        'creator_user_id',
        'plan_version_id',
        'channel',
        'provider',
        'environment',
        'provider_subscription_id',
        'provider_native_status',
        'status',
        'current_period_start_utc',
        'current_period_end_utc',
        'paid_through_at_utc',
        'cancel_at_period_end',
        'canceled_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'current_period_start_utc' => 'datetime',
            'current_period_end_utc' => 'datetime',
            'paid_through_at_utc' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'canceled_at_utc' => 'datetime',
        ];
    }

    public function fan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fan_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function planVersion(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlanVersion::class, 'plan_version_id');
    }
}
