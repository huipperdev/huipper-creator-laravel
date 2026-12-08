<?php

namespace App\Domains\Identity\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class AccountDeletionRequest extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'user_id',
        'status',
        'reason',
        'obligations_snapshot',
        'scheduled_purge_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'obligations_snapshot' => 'array',
            'scheduled_purge_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
