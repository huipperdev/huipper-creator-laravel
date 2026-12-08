<?php

namespace App\Domains\Messaging\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Message extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'conversation_id',
        'sender_user_id',
        'client_message_uuid',
        'message_type',
        'body',
        'is_locked',
        'unlock_price_minor',
        'unlock_currency',
        'delivery_status',
        'deleted_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'is_locked' => 'boolean',
            'unlock_price_minor' => 'integer',
            'deleted_at_utc' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function purchaseLinks(): HasMany
    {
        return $this->hasMany(MessagePurchaseLink::class, 'message_id');
    }
}
