<?php

namespace App\Domains\Configuration\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformSetting extends Model
{
    protected $fillable = [
        'setting_key',
        'group_name',
        'setting_value',
        'revision',
        'is_public_safe',
        'apply_timing',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'setting_value' => 'array',
            'revision' => 'integer',
            'is_public_safe' => 'boolean',
        ];
    }
}
