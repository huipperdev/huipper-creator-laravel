<?php

namespace App\Domains\ModerationSupport\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModerationAction extends Model
{
    use HasPublicUlid;

    public $timestamps = false;

    protected $fillable = [
        'public_id',
        'report_id',
        'actor_user_id',
        'target_type',
        'target_public_id',
        'action_taken',
        'reason',
        'evidence_snapshot',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'evidence_snapshot' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
