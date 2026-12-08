<?php

namespace App\Domains\Operations\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExportJob extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'requested_by_user_id',
        'export_type',
        'required_capability',
        'filters',
        'status',
        'row_count',
        'file_disk_path',
        'sha256_checksum',
        'completed_at_utc',
        'expires_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'row_count' => 'integer',
            'completed_at_utc' => 'datetime',
            'expires_at_utc' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }
}
