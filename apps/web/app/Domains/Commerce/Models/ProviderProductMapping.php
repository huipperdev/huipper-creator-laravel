<?php

namespace App\Domains\Commerce\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class ProviderProductMapping extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'creator_user_id',
        'store',
        'product_type',
        'product_ref_id',
        'external_product_id',
        'storefront_price_minor',
        'storefront_currency',
        'readiness_state',
        'last_error',
        'synced_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'product_ref_id' => 'integer',
            'storefront_price_minor' => 'integer',
            'synced_at_utc' => 'datetime',
        ];
    }
}
