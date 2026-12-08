<?php

namespace App\Domains\Payout\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayoutDestination extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'creator_user_id',
        'provider',
        'provider_account_ref',
        'masked_label',
        'country_code',
        'currency',
        'verification_status',
        'cooling_until_utc',
        'is_default',
    ];

    protected $hidden = ['provider_account_ref'];

    protected function casts(): array
    {
        return [
            'cooling_until_utc' => 'datetime',
            'is_default' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }
}
