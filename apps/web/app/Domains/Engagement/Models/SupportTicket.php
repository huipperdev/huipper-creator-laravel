<?php

namespace App\Domains\Engagement\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportTicket extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'user_id',
        'category',
        'subject',
        'status',
        'priority',
        'assigned_staff_user_id',
        'related_order_public_id',
        'resolved_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'resolved_at_utc' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(SupportTicketReply::class, 'ticket_id');
    }
}
