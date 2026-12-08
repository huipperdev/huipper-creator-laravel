<?php

namespace App\Domains\Ledger\Models;

use App\Domains\Commerce\Models\Order;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Refund extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'order_id',
        'provider',
        'provider_refund_id',
        'amount_minor',
        'currency',
        'status',
        'reason',
        'revokes_entitlement',
        'initiated_by_user_id',
        'confirmed_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'revokes_entitlement' => 'boolean',
            'confirmed_at_utc' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
