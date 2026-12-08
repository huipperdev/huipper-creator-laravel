<?php

namespace App\Domains\Content\Models;

use App\Domains\Creator\Models\Category;
use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Post extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'creator_user_id',
        'category_id',
        'caption',
        'teaser_text',
        'tags',
        'access_mode',
        'ppv_price_minor',
        'ppv_currency',
        'comments_enabled',
        'state',
        'current_version',
        'likes_count',
        'comments_count',
        'bookmarks_count',
        'has_purchases',
        'scheduled_for_utc',
        'published_at_utc',
        'archived_at_utc',
        'moderation_note',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'ppv_price_minor' => 'integer',
            'comments_enabled' => 'boolean',
            'current_version' => 'integer',
            'likes_count' => 'integer',
            'comments_count' => 'integer',
            'bookmarks_count' => 'integer',
            'has_purchases' => 'boolean',
            'scheduled_for_utc' => 'datetime',
            'published_at_utc' => 'datetime',
            'archived_at_utc' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function mediaAssets(): BelongsToMany
    {
        return $this->belongsToMany(MediaAsset::class, 'post_media')
            ->withPivot(['position', 'is_thumbnail'])
            ->orderByPivot('position');
    }
}
