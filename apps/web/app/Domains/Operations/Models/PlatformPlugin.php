<?php

namespace App\Domains\Operations\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class PlatformPlugin extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'slug',
        'name',
        'version',
        'author',
        'category',
        'description',
        'is_core',
        'is_enabled',
        'capabilities',
        'settings',
        'installed_at_utc',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'is_core' => 'boolean',
            'is_enabled' => 'boolean',
            'capabilities' => 'array',
            'settings' => 'array',
            'installed_at_utc' => 'datetime',
        ];
    }
}
