<?php

namespace App\Domains\Operations\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class IntegrationConfig extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'provider_key',
        'display_name',
        'environment',
        'enabled',
        'public_config',
        'encrypted_secrets',
        'secret_fingerprint',
        'last_tested_at_utc',
        'last_test_status',
        'last_test_message',
        'updated_by_user_id',
    ];

    protected $hidden = [
        'encrypted_secrets',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'public_config' => 'array',
            'last_tested_at_utc' => 'datetime',
        ];
    }
}
