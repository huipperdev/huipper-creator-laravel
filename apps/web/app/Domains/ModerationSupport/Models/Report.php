<?php

namespace App\Domains\ModerationSupport\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'reporter_user_id',
        'target_type',
        'target_public_id',
        'target_version',
        'reason_code',
        'details',
        'priority',
        'status',
        'assigned_admin_id',
        'resolution_outcome',
        'resolution_reason',
        'sla_due_at_utc',
        'resolved_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'target_version' => 'integer',
            'sla_due_at_utc' => 'datetime',
            'resolved_at_utc' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_admin_id');
    }
}
