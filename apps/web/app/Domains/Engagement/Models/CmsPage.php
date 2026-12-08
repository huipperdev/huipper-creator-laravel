<?php

namespace App\Domains\Engagement\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class CmsPage extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'slug',
        'title',
        'body_markdown',
        'status',
        'version',
        'published_at_utc',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'published_at_utc' => 'datetime',
        ];
    }
}
