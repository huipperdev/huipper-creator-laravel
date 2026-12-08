<?php

namespace App\Domains\Messaging\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'fan_user_id',
        'creator_user_id',
        'last_message_at_utc',
        'fan_unread_count',
        'creator_unread_count',
        'fan_muted',
        'creator_muted',
        'is_locked_by_moderation',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at_utc' => 'datetime',
            'fan_unread_count' => 'integer',
            'creator_unread_count' => 'integer',
            'fan_muted' => 'boolean',
            'creator_muted' => 'boolean',
            'is_locked_by_moderation' => 'boolean',
        ];
    }

    public function fan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fan_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id');
    }

    public function involves(User $user): bool
    {
        return $this->fan_user_id === $user->id || $this->creator_user_id === $user->id;
    }
}
