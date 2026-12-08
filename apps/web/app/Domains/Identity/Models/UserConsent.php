<?php

namespace App\Domains\Identity\Models;

use Illuminate\Database\Eloquent\Model;

class UserConsent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'consent_type',
        'policy_version',
        'accepted',
        'ip_hash',
        'user_agent',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'accepted' => 'boolean',
            'recorded_at' => 'datetime',
        ];
    }
}
