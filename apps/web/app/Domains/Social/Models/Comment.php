<?php

namespace App\Domains\Social\Models;

use App\Domains\Content\Models\Post;
use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Comment extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'post_id',
        'author_user_id',
        'parent_comment_id',
        'body',
        'state',
        'edited_at_utc',
        'deleted_at_utc',
        'removed_by_user_id',
        'removal_reason',
    ];

    protected function casts(): array
    {
        return [
            'edited_at_utc' => 'datetime',
            'deleted_at_utc' => 'datetime',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_comment_id')->orderBy('id');
    }
}
