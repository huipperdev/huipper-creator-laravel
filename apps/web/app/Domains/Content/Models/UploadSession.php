<?php

namespace App\Domains\Content\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UploadSession extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'owner_user_id',
        'purpose',
        'original_filename',
        'declared_mime',
        'expected_byte_size',
        'received_byte_size',
        'expected_sha256',
        'temp_storage_path',
        'state',
        'failure_reason',
        'expires_at_utc',
        'completed_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'expected_byte_size' => 'integer',
            'received_byte_size' => 'integer',
            'expires_at_utc' => 'datetime',
            'completed_at_utc' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }
}
