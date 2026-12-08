<?php

namespace App\Domains\Realtime\Models;

use App\Domains\Messaging\Models\Conversation;
use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallSession extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'conversation_id',
        'caller_user_id',
        'callee_user_id',
        'call_type',
        'status',
        'agora_channel_name',
        'video_upgrade_requested_by',
        'video_upgrade_accepted_at_utc',
        'ring_expires_at_utc',
        'started_at_utc',
        'ended_at_utc',
        'duration_seconds',
    ];

    protected function casts(): array
    {
        return [
            'video_upgrade_accepted_at_utc' => 'datetime',
            'ring_expires_at_utc' => 'datetime',
            'started_at_utc' => 'datetime',
            'ended_at_utc' => 'datetime',
            'duration_seconds' => 'integer',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caller_user_id');
    }

    public function callee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'callee_user_id');
    }
}
