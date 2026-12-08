<?php

namespace App\Domains\ModerationSupport\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModerationAppeal extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'moderation_action_id',
        'appellant_user_id',
        'appeal_statement',
        'status',
        'reviewer_user_id',
        'decision_reason',
        'reviewed_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at_utc' => 'datetime',
        ];
    }

    public function moderationAction(): BelongsTo
    {
        return $this->belongsTo(ModerationAction::class);
    }

    public function appellant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'appellant_user_id');
    }
}
