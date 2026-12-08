<?php

namespace App\Domains\Ledger\Models;

use App\Domains\Commerce\Models\Order;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Dispute extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'order_id',
        'provider',
        'provider_dispute_id',
        'amount_minor',
        'currency',
        'status',
        'reason_code',
        'evidence_due_at_utc',
        'resolved_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'evidence_due_at_utc' => 'datetime',
            'resolved_at_utc' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
