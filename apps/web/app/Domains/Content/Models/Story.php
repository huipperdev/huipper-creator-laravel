<?php

namespace App\Domains\Content\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Story extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'creator_user_id',
        'media_asset_id',
        'caption',
        'access_mode',
        'state',
        'views_count',
        'published_at_utc',
        'expires_at_utc',
        'archive_until_utc',
        'retained_for_moderation',
    ];

    protected function casts(): array
    {
        return [
            'views_count' => 'integer',
            'published_at_utc' => 'datetime',
            'expires_at_utc' => 'datetime',
            'archive_until_utc' => 'datetime',
            'retained_for_moderation' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }

    public function isActiveNow(): bool
    {
        return $this->state === 'published'
            && $this->expires_at_utc !== null
            && $this->expires_at_utc->isFuture();
    }
}
