<?php

namespace App\Domains\Engagement\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class NotificationRecord extends Model
{
    use HasPublicUlid;

    protected $table = 'notifications';

    public $timestamps = false;

    protected $fillable = [
        'public_id',
        'user_id',
        'category',
        'title',
        'body',
        'action_url',
        'payload',
        'read_at_utc',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'read_at_utc' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
