<?php

namespace App\Domains\Commerce\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class PaymentGateway extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'code',
        'display_name',
        'channel',
        'mode',
        'enabled',
        'webhook_ready',
        'supported_currencies',
        'credentials_encrypted',
        'last_tested_at_utc',
        'last_test_status',
    ];

    protected $hidden = ['credentials_encrypted'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'webhook_ready' => 'boolean',
            'supported_currencies' => 'array',
            'credentials_encrypted' => 'encrypted:array',
            'last_tested_at_utc' => 'datetime',
        ];
    }
}
