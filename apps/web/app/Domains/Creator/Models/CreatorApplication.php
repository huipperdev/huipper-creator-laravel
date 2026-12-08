<?php

namespace App\Domains\Creator\Models;

use App\Domains\Content\Models\MediaAsset;
use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreatorApplication extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'user_id',
        'category_id',
        'requested_display_name',
        'requested_username',
        'bio',
        'country_code',
        'verification_evidence_media_id',
        'status',
        'latest_reviewer_feedback',
        'reviewed_by_user_id',
        'submitted_at_utc',
        'reviewed_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at_utc' => 'datetime',
            'reviewed_at_utc' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function evidenceMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'verification_evidence_media_id');
    }
}
