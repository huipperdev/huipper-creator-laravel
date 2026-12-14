<?php

namespace App\Domains\Realtime\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiveSession extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'creator_user_id',
        'title',
        'access_mode',
        'status',
        'chat_disabled',
        'agora_channel_name',
        'viewer_count_current',
        'viewer_count_peak',
        'started_at_utc',
        'scheduled_for_utc',
        'reconnect_deadline_utc',
        'ended_at_utc',
        'termination_reason',
        'terminated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'chat_disabled' => 'boolean',
            'viewer_count_current' => 'integer',
            'viewer_count_peak' => 'integer',
            'started_at_utc' => 'datetime',
            'scheduled_for_utc' => 'datetime',
            'reconnect_deadline_utc' => 'datetime',
            'ended_at_utc' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }
}
