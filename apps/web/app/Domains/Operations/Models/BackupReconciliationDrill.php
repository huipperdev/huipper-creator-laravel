<?php

namespace App\Domains\Operations\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class BackupReconciliationDrill extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'executed_by_user_id',
        'drill_type',
        'status',
        'ledger_balanced',
        'duplicate_webhook_blocked',
        'orders_checked',
        'notes',
        'metrics',
        'executed_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'ledger_balanced' => 'boolean',
            'duplicate_webhook_blocked' => 'boolean',
            'orders_checked' => 'integer',
            'metrics' => 'array',
            'executed_at_utc' => 'datetime',
        ];
    }
}
