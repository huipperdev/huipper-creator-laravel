<?php

namespace App\Domains\Commerce\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'quote_id',
        'buyer_user_id',
        'creator_user_id',
        'product_type',
        'product_ref_id',
        'channel',
        'provider',
        'environment',
        'provider_transaction_id',
        'currency',
        'gross_amount_minor',
        'tax_minor',
        'provider_fee_minor',
        'platform_commission_minor',
        'creator_net_minor',
        'commission_bps_snapshot',
        'refunded_amount_minor',
        'status',
        'paid_at_utc',
        'settled_at_utc',
        'settlement_available_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'product_ref_id' => 'integer',
            'gross_amount_minor' => 'integer',
            'tax_minor' => 'integer',
            'provider_fee_minor' => 'integer',
            'platform_commission_minor' => 'integer',
            'creator_net_minor' => 'integer',
            'commission_bps_snapshot' => 'integer',
            'refunded_amount_minor' => 'integer',
            'paid_at_utc' => 'datetime',
            'settled_at_utc' => 'datetime',
            'settlement_available_at_utc' => 'datetime',
        ];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }
}
