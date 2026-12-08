<?php

namespace App\Domains\Messaging\Models;

use App\Domains\Commerce\Models\Order;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessagePurchaseLink extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'order_id',
        'message_id',
        'conversation_id',
        'buyer_user_id',
        'mode',
        'non_guaranteed_reply_acknowledged',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'non_guaranteed_reply_acknowledged' => 'boolean',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }
}
