<?php

namespace App\Domains\Operations\Services;

use App\Domains\Operations\Models\IntegrationConfig;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/**
 * PRD Sections 23 & 29: Encrypted Integration Secrets Management & Test-Connection Diagnostics.
 * Secrets are encrypted at rest via Laravel Crypt and NEVER returned raw in responses or audit logs.
 */
final readonly class IntegrationSecretsService
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    public function ensureDefaultProviders(): void
    {
        $defaults = [
            ['provider_key' => 'agora', 'display_name' => 'Agora RTC (Live & 1:1 Calls)', 'public_config' => ['token_ttl_seconds' => 300]],
            ['provider_key' => 'stripe', 'display_name' => 'Stripe Connect (Web Billing)', 'public_config' => ['webhook_tolerance_seconds' => 300]],
            ['provider_key' => 'fcm', 'display_name' => 'Firebase Cloud Messaging (Android/Web Push)', 'public_config' => ['project_id' => 'huipper-sandbox']],
            ['provider_key' => 'apns', 'display_name' => 'Apple Push Notification Service (iOS)', 'public_config' => ['bundle_id' => 'com.huipper.creator']],
            ['provider_key' => 'smtp', 'display_name' => 'Transactional Email (SMTP / Mailpit)', 'public_config' => ['from_domain' => 'huipper.local']],
            ['provider_key' => 's3_media', 'display_name' => 'Private Object Storage (S3 / R2)', 'public_config' => ['signed_url_ttl_seconds' => 300]],
        ];

        foreach ($defaults as $d) {
            IntegrationConfig::query()->firstOrCreate(
                ['provider_key' => $d['provider_key']],
                [
                    'display_name' => $d['display_name'],
                    'environment' => 'sandbox',
                    'enabled' => true,
                    'public_config' => $d['public_config'],
                ]
            );
        }
    }

    /**
     * @param  array{environment?: string, enabled?: bool, public_config?: array<string, mixed>, secret_key?: string|null}  $input
     */
    public function updateIntegration(User $admin, string $providerKey, array $input, string $reason): IntegrationConfig
    {
        if (! $admin->hasStaffCapability('integrations')) {
            throw new AuthorizationException('Staff integrations capability is required.');
        }

        $this->ensureDefaultProviders();
        $config = IntegrationConfig::query()->where('provider_key', $providerKey)->firstOrFail();

        $updates = [
            'environment' => in_array(($input['environment'] ?? $config->environment), ['sandbox', 'production'], true)
                ? ($input['environment'] ?? $config->environment)
                : $config->environment,
            'enabled' => isset($input['enabled']) ? (bool) $input['enabled'] : $config->enabled,
            'public_config' => isset($input['public_config']) ? $input['public_config'] : $config->public_config,
            'updated_by_user_id' => $admin->id,
        ];

        $rawSecret = isset($input['secret_key']) ? trim((string) $input['secret_key']) : '';
        if ($rawSecret !== '') {
            if (strlen($rawSecret) < 8) {
                throw ValidationException::withMessages(['secret_key' => ['Secret credential must be at least 8 characters.']]);
            }
            $updates['encrypted_secrets'] = Crypt::encryptString(json_encode(['primary_secret' => $rawSecret], JSON_THROW_ON_ERROR));
            $updates['secret_fingerprint'] = '****'.substr($rawSecret, -4);
        }

        $config->update($updates);

        $this->auditLogger->record(
            actor: $admin,
            action: 'integrations.config_updated',
            targetType: 'integration_config',
            targetPublicId: $config->public_id,
            reason: $reason,
            afterState: [
                'provider_key' => $config->provider_key,
                'environment' => $config->environment,
                'enabled' => $config->enabled,
                'secret_rotated' => $rawSecret !== '',
                'secret_fingerprint' => $config->secret_fingerprint,
            ],
        );

        return $config->fresh() ?? $config;
    }

    public function testConnection(User $admin, string $providerKey): IntegrationConfig
    {
        if (! $admin->hasStaffCapability('integrations')) {
            throw new AuthorizationException('Staff integrations capability is required.');
        }

        $this->ensureDefaultProviders();
        $config = IntegrationConfig::query()->where('provider_key', $providerKey)->firstOrFail();

        $ok = true;
        $message = "Sandbox readiness check passed for {$config->display_name}.";

        if ($config->environment === 'production' && empty($config->encrypted_secrets)) {
            $ok = false;
            $message = 'Production environment requires an encrypted secret credential before going live.';
        } elseif (! empty($config->encrypted_secrets)) {
            try {
                $decrypted = json_decode(Crypt::decryptString($config->encrypted_secrets), true, 512, JSON_THROW_ON_ERROR);
                if (empty($decrypted['primary_secret'])) {
                    $ok = false;
                    $message = 'Encrypted credential payload is missing primary_secret.';
                } else {
                    $message = "Encrypted credential verified ({$config->secret_fingerprint}) in {$config->environment} mode.";
                }
            } catch (\Throwable) {
                $ok = false;
                $message = 'Failed to decrypt stored integration secret.';
            }
        }

        $config->update([
            'last_tested_at_utc' => now()->utc(),
            'last_test_status' => $ok ? 'ok' : 'failed',
            'last_test_message' => $message,
        ]);

        return $config->fresh() ?? $config;
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeSafe(IntegrationConfig $config): array
    {
        return [
            'public_id' => $config->public_id,
            'provider_key' => $config->provider_key,
            'display_name' => $config->display_name,
            'environment' => $config->environment,
            'enabled' => $config->enabled,
            'public_config' => $config->public_config ?? [],
            'has_secret' => ! empty($config->encrypted_secrets),
            'secret_fingerprint' => $config->secret_fingerprint,
            'last_tested_at_utc' => $config->last_tested_at_utc?->utc()->toIso8601String(),
            'last_test_status' => $config->last_test_status,
            'last_test_message' => $config->last_test_message,
        ];
    }
}
