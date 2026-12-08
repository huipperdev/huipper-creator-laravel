<?php

namespace App\Domains\Commerce\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class Quote extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'buyer_user_id',
        'creator_user_id',
        'product_type',
        'product_ref_id',
        'plan_version_id',
        'provider',
        'currency',
        'gross_amount_minor',
        'tax_minor',
        'estimated_provider_fee_minor',
        'commission_bps',
        'disclosure_summary',
        'expires_at_utc',
        'consumed_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'product_ref_id' => 'integer',
            'gross_amount_minor' => 'integer',
            'tax_minor' => 'integer',
            'estimated_provider_fee_minor' => 'integer',
            'commission_bps' => 'integer',
            'expires_at_utc' => 'datetime',
            'consumed_at_utc' => 'datetime',
        ];
    }
}
