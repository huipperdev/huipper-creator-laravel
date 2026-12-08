<?php

namespace App\Domains\Payout\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayoutRequest extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'creator_user_id',
        'payout_destination_id',
        'amount_minor',
        'currency',
        'status',
        'provider_transfer_id',
        'reviewed_by_user_id',
        'review_reason',
        'failure_reason',
        'requested_at_utc',
        'approved_at_utc',
        'paid_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'requested_at_utc' => 'datetime',
            'approved_at_utc' => 'datetime',
            'paid_at_utc' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(PayoutDestination::class, 'payout_destination_id');
    }
}
