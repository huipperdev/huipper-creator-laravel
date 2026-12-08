<?php

namespace App\Domains\Configuration\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class MobileClient extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'name',
        'environment',
        'client_key',
        'previous_client_key',
        'previous_key_grace_until',
        'website_origin',
        'api_base_url',
        'websocket_origin',
        'domain_verified',
        'domain_verified_at',
        'last_health_check_at',
        'last_health_status',
        'min_android_build',
        'recommended_android_build',
        'min_ios_build',
        'recommended_ios_build',
        'android_package_id',
        'ios_bundle_id',
        'android_store_url',
        'ios_store_url',
        'feature_flags',
        'status',
        'created_by_user_id',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_key_grace_until' => 'datetime',
            'domain_verified' => 'boolean',
            'domain_verified_at' => 'datetime',
            'last_health_check_at' => 'datetime',
            'min_android_build' => 'integer',
            'recommended_android_build' => 'integer',
            'min_ios_build' => 'integer',
            'recommended_ios_build' => 'integer',
            'feature_flags' => 'array',
            'revoked_at' => 'datetime',
        ];
    }

    public function matchesClientKey(string $candidate): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        if (hash_equals($this->client_key, $candidate)) {
            return true;
        }

        if (
            $this->previous_client_key !== null
            && $this->previous_key_grace_until !== null
            && $this->previous_key_grace_until->isFuture()
            && hash_equals($this->previous_client_key, $candidate)
        ) {
            return true;
        }

        return false;
    }
}
