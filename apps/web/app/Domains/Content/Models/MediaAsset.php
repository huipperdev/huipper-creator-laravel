<?php

namespace App\Domains\Content\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaAsset extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'owner_user_id',
        'upload_session_id',
        'purpose',
        'detected_mime',
        'media_kind',
        'source_bytes',
        'derivative_bytes',
        'sha256_checksum',
        'width',
        'height',
        'duration_seconds',
        'private_original_path',
        'private_derivative_path',
        'public_teaser_path',
        'captions_vtt_path',
        'alt_text',
        'exif_stripped',
        'processing_state',
        'moderation_state',
        'failure_reason',
    ];

    protected function casts(): array
    {
        return [
            'source_bytes' => 'integer',
            'derivative_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration_seconds' => 'integer',
            'exif_stripped' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function isPublishable(): bool
    {
        return $this->processing_state === 'ready'
            && $this->moderation_state === 'approved';
    }
}
