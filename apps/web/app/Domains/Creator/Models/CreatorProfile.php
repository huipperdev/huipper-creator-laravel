<?php

namespace App\Domains\Creator\Models;

use App\Domains\Content\Models\MediaAsset;
use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreatorProfile extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'user_id',
        'primary_category_id',
        'headline',
        'bio',
        'avatar_media_id',
        'cover_media_id',
        'crop_focal_metadata',
        'external_links',
        'country_code',
        'location_label',
        'location_visible',
        'profile_mode',
        'message_policy',
        'call_policy',
        'allow_free_fan_messages',
        'paid_message_send_price_minor',
        'paid_message_currency',
        'paid_send_subscriber_exempt',
        'calls_enabled',
        'calls_access_mode',
        'is_verified_badge',
        'verification_badge_note',
        'payout_onboarding_status',
        'is_featured',
        'followers_count',
        'posts_count',
    ];

    protected function casts(): array
    {
        return [
            'crop_focal_metadata' => 'array',
            'external_links' => 'array',
            'location_visible' => 'boolean',
            'allow_free_fan_messages' => 'boolean',
            'paid_message_send_price_minor' => 'integer',
            'paid_send_subscriber_exempt' => 'boolean',
            'calls_enabled' => 'boolean',
            'is_verified_badge' => 'boolean',
            'is_featured' => 'boolean',
            'followers_count' => 'integer',
            'posts_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'primary_category_id');
    }

    public function avatarMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'avatar_media_id');
    }

    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'cover_media_id');
    }
}
