<?php

namespace App\Domains\Configuration\Services;

use App\Domains\Configuration\Models\MobileClient;
use App\Domains\Configuration\Models\PlatformSetting;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * PRD Section 24 (APP-01, APP-02) & Section 28 (/api/v1/bootstrap):
 * Manages Mobile App connection profiles, public client keys (with rotation overlap),
 * domain/TLS checks, developer handoff export, and public runtime bootstrap payloads.
 */
final readonly class MobileAppConnectionService
{
    public function __construct(
        private BrandingService $brandingService,
        private AuditLogger $auditLogger,
    ) {}

    public function ensureDefaultLocalClient(): MobileClient
    {
        $baseUrl = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/');
        $reverbHost = config('reverb.apps.apps.0.options.host', '127.0.0.1');
        $reverbPort = config('reverb.apps.apps.0.options.port', 8080);
        $reverbScheme = config('reverb.apps.apps.0.options.scheme', 'http');
        $wsScheme = $reverbScheme === 'https' ? 'wss' : 'ws';

        return MobileClient::query()->firstOrCreate(
            ['client_key' => 'cp_pub_local_default_client'],
            [
                'name' => 'Local Development Flutter App',
                'environment' => 'local',
                'website_origin' => $baseUrl,
                'api_base_url' => $baseUrl.'/api/v1',
                'websocket_origin' => "{$wsScheme}://{$reverbHost}:{$reverbPort}",
                'domain_verified' => true,
                'domain_verified_at' => now()->utc(),
                'last_health_check_at' => now()->utc(),
                'last_health_status' => 'healthy',
                'min_android_build' => 1,
                'recommended_android_build' => 1,
                'min_ios_build' => 1,
                'recommended_ios_build' => 1,
                'feature_flags' => $this->defaultFeatureFlags(),
                'status' => 'active',
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function generateProfile(User $admin, array $input): MobileClient
    {
        $this->assertIntegrationPermission($admin);

        $environment = (string) ($input['environment'] ?? 'staging');
        if (! in_array($environment, ['local', 'staging', 'production'], true)) {
            throw new InvalidArgumentException('Environment must be local, staging, or production.');
        }

        $websiteOrigin = rtrim(trim((string) $input['website_origin']), '/');
        $this->validateOrigin($websiteOrigin, $environment);

        $websocketOrigin = rtrim(trim((string) ($input['websocket_origin'] ?? str_replace(['https://', 'http://'], ['wss://', 'ws://'], $websiteOrigin))), '/');
        $clientKey = 'cp_pub_'.$environment.'_'.strtolower(Str::random(28));

        $client = MobileClient::query()->create([
            'name' => trim((string) $input['name']),
            'environment' => $environment,
            'client_key' => $clientKey,
            'website_origin' => $websiteOrigin,
            'api_base_url' => $websiteOrigin.'/api/v1',
            'websocket_origin' => $websocketOrigin,
            'domain_verified' => $environment === 'local',
            'domain_verified_at' => $environment === 'local' ? now()->utc() : null,
            'last_health_check_at' => now()->utc(),
            'last_health_status' => 'healthy',
            'min_android_build' => max(1, (int) ($input['min_android_build'] ?? 1)),
            'recommended_android_build' => max(1, (int) ($input['recommended_android_build'] ?? 1)),
            'min_ios_build' => max(1, (int) ($input['min_ios_build'] ?? 1)),
            'recommended_ios_build' => max(1, (int) ($input['recommended_ios_build'] ?? 1)),
            'android_package_id' => trim((string) ($input['android_package_id'] ?? 'com.huipper.creator_platform')),
            'ios_bundle_id' => trim((string) ($input['ios_bundle_id'] ?? 'com.huipper.creatorPlatform')),
            'android_store_url' => $input['android_store_url'] ?? null,
            'ios_store_url' => $input['ios_store_url'] ?? null,
            'feature_flags' => array_merge($this->defaultFeatureFlags(), (array) ($input['feature_flags'] ?? [])),
            'status' => 'active',
            'created_by_user_id' => $admin->id,
        ]);

        $this->auditLogger->record(
            actor: $admin,
            action: 'mobile_client.generated',
            targetType: 'mobile_client',
            targetPublicId: $client->public_id,
            reason: (string) ($input['reason'] ?? 'Generated mobile connection profile'),
            beforeState: null,
            afterState: $this->developerHandoffPayload($client),
        );

        return $client;
    }

    public function rotateKey(User $admin, MobileClient $client, int $overlapHours, string $reason): MobileClient
    {
        $this->assertIntegrationPermission($admin);

        $before = ['client_key_prefix' => substr($client->client_key, 0, 14)];
        $newKey = 'cp_pub_'.$client->environment.'_'.strtolower(Str::random(28));

        $client->update([
            'previous_client_key' => $client->client_key,
            'previous_key_grace_until' => now()->utc()->addHours(max(1, min(720, $overlapHours))),
            'client_key' => $newKey,
        ]);

        $this->auditLogger->record(
            actor: $admin,
            action: 'mobile_client.key_rotated',
            targetType: 'mobile_client',
            targetPublicId: $client->public_id,
            reason: $reason,
            beforeState: $before,
            afterState: [
                'new_client_key_prefix' => substr($newKey, 0, 14),
                'overlap_until' => $client->previous_key_grace_until?->toIso8601String(),
            ],
        );

        return $client->fresh() ?? $client;
    }

    public function revoke(User $admin, MobileClient $client, string $reason): MobileClient
    {
        $this->assertIntegrationPermission($admin);

        $client->update([
            'status' => 'revoked',
            'revoked_at' => now()->utc(),
            'previous_key_grace_until' => null,
        ]);

        $this->auditLogger->record(
            actor: $admin,
            action: 'mobile_client.revoked',
            targetType: 'mobile_client',
            targetPublicId: $client->public_id,
            reason: $reason,
            beforeState: ['status' => 'active'],
            afterState: ['status' => 'revoked'],
        );

        return $client;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function updateRuntimePolicy(User $admin, MobileClient $client, array $input, string $reason): MobileClient
    {
        $this->assertIntegrationPermission($admin);

        $before = [
            'min_android_build' => $client->min_android_build,
            'min_ios_build' => $client->min_ios_build,
            'feature_flags' => $client->feature_flags,
        ];

        $client->update([
            'min_android_build' => max(1, (int) ($input['min_android_build'] ?? $client->min_android_build)),
            'recommended_android_build' => max(1, (int) ($input['recommended_android_build'] ?? $client->recommended_android_build)),
            'min_ios_build' => max(1, (int) ($input['min_ios_build'] ?? $client->min_ios_build)),
            'recommended_ios_build' => max(1, (int) ($input['recommended_ios_build'] ?? $client->recommended_ios_build)),
            'android_store_url' => $input['android_store_url'] ?? $client->android_store_url,
            'ios_store_url' => $input['ios_store_url'] ?? $client->ios_store_url,
            'feature_flags' => array_merge($this->defaultFeatureFlags(), (array) ($input['feature_flags'] ?? $client->feature_flags)),
        ]);

        $this->auditLogger->record(
            actor: $admin,
            action: 'mobile_client.policy_updated',
            targetType: 'mobile_client',
            targetPublicId: $client->public_id,
            reason: $reason,
            beforeState: $before,
            afterState: [
                'min_android_build' => $client->min_android_build,
                'min_ios_build' => $client->min_ios_build,
                'feature_flags' => $client->feature_flags,
            ],
        );

        return $client->fresh() ?? $client;
    }

    /**
     * PRD APP-02: Developer handoff JSON — strictly public connection & configuration values, NEVER secrets.
     *
     * @return array<string, mixed>
     */
    public function developerHandoffPayload(MobileClient $client): array
    {
        return [
            'profile_id' => $client->public_id,
            'name' => $client->name,
            'environment' => $client->environment,
            'website_origin' => $client->website_origin,
            'api_base_url' => $client->api_base_url,
            'configuration_endpoint' => $client->api_base_url.'/bootstrap',
            'websocket_origin' => $client->websocket_origin,
            'public_client_key' => $client->client_key,
            'api_version' => 'v1',
            'domain_verified' => $client->domain_verified,
            'build_time_only_fields' => [
                'android_package_id' => $client->android_package_id,
                'ios_bundle_id' => $client->ios_bundle_id,
                'requires_native_app_release' => ['os_launch_screen', 'installed_app_icon', 'installed_app_name', 'package_bundle_ids'],
            ],
        ];
    }

    public function findAuthorizedClient(string $providedKey): ?MobileClient
    {
        $candidates = MobileClient::query()
            ->where('status', 'active')
            ->where(function ($query) use ($providedKey) {
                $query->where('client_key', $providedKey)
                    ->orWhere('previous_client_key', $providedKey);
            })
            ->get();

        foreach ($candidates as $candidate) {
            if ($candidate->matchesClientKey($providedKey)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Builds the public /api/v1/bootstrap payload + deterministic ETag.
     *
     * @return array{etag: string, payload: array<string, mixed>}
     */
    public function buildBootstrap(?MobileClient $client = null): array
    {
        $activeClient = $client ?? $this->ensureDefaultLocalClient();
        $brand = $this->brandingService->activeConfiguration();
        $baseUrl = rtrim($activeClient->website_origin, '/');

        $uploadSetting = PlatformSetting::query()->where('setting_key', 'content.upload_limits')->first();
        $uploadLimits = array_merge([
            'max_image_bytes' => 20 * 1024 * 1024,
            'max_video_bytes' => 2 * 1024 * 1024 * 1024,
            'max_video_seconds' => 1800,
            'max_images_per_post' => 10,
            'max_story_photo_bytes' => 15 * 1024 * 1024,
            'max_story_video_seconds' => 60,
            'max_active_stories' => 20,
        ], (array) ($uploadSetting?->setting_value ?? []));

        $maintenanceSetting = PlatformSetting::query()->where('setting_key', 'system.maintenance')->first();
        $maintenanceMode = (bool) ($maintenanceSetting?->setting_value['enabled'] ?? false);

        $etagSource = implode(':', [
            'v1',
            $brand->version,
            $activeClient->id,
            $activeClient->updated_at?->getTimestamp() ?? 0,
            $uploadSetting?->revision ?? 1,
            $maintenanceSetting?->revision ?? 1,
        ]);
        $etag = '"cfg-'.substr( hash('sha256', $etagSource), 0, 20 ).'"';

        return [
            'etag' => $etag,
            'payload' => [
                'schema_version' => 1,
                'config_version' => $brand->version,
                'api_version' => 'v1',
                'environment' => $activeClient->environment,
                'branding' => [
                    'app_name' => $brand->app_name,
                    'primary_hex' => $brand->primary_hex,
                    'logo_light_url' => $brand->logo_light_path,
                    'logo_dark_url' => $brand->logo_dark_path,
                    'square_mark_url' => $brand->square_mark_path,
                    'support_email' => $brand->support_email,
                    'footer_text' => $brand->footer_text,
                    'light_tokens' => $brand->light_tokens,
                    'dark_tokens' => $brand->dark_tokens,
                ],
                'legal_urls' => [
                    'terms_url' => $baseUrl.'/terms',
                    'privacy_url' => $baseUrl.'/privacy',
                    'community_rules_url' => $baseUrl.'/community-rules',
                    'support_url' => str_starts_with($brand->support_url, 'http') ? $brand->support_url : $baseUrl.$brand->support_url,
                    'account_deletion_url' => $baseUrl.'/account-deletion',
                ],
                'capabilities' => $activeClient->feature_flags ?? $this->defaultFeatureFlags(),
                'realtime' => [
                    'websocket_origin' => sprintf(
                        '%s://%s:%s/app/%s',
                        env('REVERB_SCHEME', 'http') === 'https' ? 'wss' : 'ws',
                        (string) env('REVERB_HOST', parse_url($baseUrl, PHP_URL_HOST) ?: '127.0.0.1'),
                        (string) env('REVERB_PORT', '8080'),
                        (string) env('REVERB_APP_KEY', 'huipper-local-key'),
                    ),
                ],
                'upload_limits' => $uploadLimits,
                'app_versions' => [
                    'min_android_build' => $activeClient->min_android_build,
                    'recommended_android_build' => $activeClient->recommended_android_build,
                    'min_ios_build' => $activeClient->min_ios_build,
                    'recommended_ios_build' => $activeClient->recommended_ios_build,
                    'android_store_url' => $activeClient->android_store_url,
                    'ios_store_url' => $activeClient->ios_store_url,
                    'maintenance_mode' => $maintenanceMode,
                ],
            ],
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function defaultFeatureFlags(): array
    {
        return [
            'stories' => true,
            'subscriptions' => true,
            'ppv_posts' => true,
            'messaging' => true,
            'paid_messages' => true,
            'live_streaming' => true,
            'private_calls' => true,
            'referrals' => true,
            'native_billing' => true,
        ];
    }

    private function validateOrigin(string $origin, string $environment): void
    {
        $parsed = parse_url($origin);
        if ($parsed === false || empty($parsed['scheme']) || empty($parsed['host'])) {
            throw new InvalidArgumentException("Invalid website origin URL [{$origin}].");
        }

        $scheme = strtolower($parsed['scheme']);
        $host = strtolower($parsed['host']);
        $isLocal = in_array($host, ['127.0.0.1', 'localhost', '10.0.2.2'], true);

        if ($environment !== 'local' && $scheme !== 'https') {
            throw new InvalidArgumentException('Staging and production mobile connection profiles require an HTTPS website origin.');
        }

        if ($environment === 'local' && ! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Local website origin must use http or https.');
        }

        if ($environment === 'production' && $isLocal) {
            throw new InvalidArgumentException('Production mobile profile cannot target a localhost origin.');
        }
    }

    private function assertIntegrationPermission(User $admin): void
    {
        if (! $admin->hasStaffCapability('integrations')) {
            throw new AuthorizationException('Staff integrations capability is required to manage Mobile App connections.');
        }
    }
}
