<?php

namespace App\Domains\Operations\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class PlatformTheme extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'slug',
        'name',
        'version',
        'author',
        'description',
        'primary_hex',
        'font_family',
        'border_radius',
        'layout_density',
        'is_system',
        'is_active',
        'preview_tokens',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'preview_tokens' => 'array',
        ];
    }
}
