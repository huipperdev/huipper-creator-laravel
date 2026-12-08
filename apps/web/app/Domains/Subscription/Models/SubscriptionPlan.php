<?php

namespace App\Domains\Subscription\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'creator_user_id',
        'benefit_description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(SubscriptionPlanVersion::class)->orderByDesc('version');
    }
}
