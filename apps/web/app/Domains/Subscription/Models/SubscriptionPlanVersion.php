<?php

namespace App\Domains\Subscription\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPlanVersion extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'subscription_plan_id',
        'creator_user_id',
        'version',
        'interval',
        'price_minor',
        'currency',
        'benefit_description',
        'status',
        'effective_from_utc',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'price_minor' => 'integer',
            'effective_from_utc' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }
}
