<?php

namespace App\Domains\Configuration\Services;

use App\Domains\Configuration\Events\ConfigPublishedBroadcast;
use App\Domains\Configuration\Models\BrandConfiguration;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Outbox\OutboxRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final readonly class BrandingService
{
    private const ACTIVE_VERSION_CACHE_KEY = 'cp_brand_active_version';

    public function __construct(
        private BrandTokenGenerator $tokenGenerator,
        private AuditLogger $auditLogger,
        private OutboxRecorder $outboxRecorder,
    ) {}

    public function activeConfiguration(): BrandConfiguration
    {
        $activeVersion = Cache::get(self::ACTIVE_VERSION_CACHE_KEY);
        if (is_int($activeVersion)) {
            $cached = Cache::get($this->versionCacheKey($activeVersion));
            if ($cached instanceof BrandConfiguration) {
                return $cached;
            }
        }

        $published = BrandConfiguration::query()
            ->where('status', 'published')
            ->orderByDesc('version')
            ->first();

        if ($published === null) {
            $published = $this->bootstrapDefaultConfiguration();
        }

        $this->cachePublished($published);

        return $published;
    }

    public function activeCssVariables(): string
    {
        $active = $this->activeConfiguration();

        return $this->tokenGenerator->toCssVariables(
            $active->light_tokens,
            $active->dark_tokens
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function preview(string $primaryHex, array $attributes = []): array
    {
        $derived = $this->tokenGenerator->derive($primaryHex);
        $active = $this->activeConfiguration();

        return [
            'app_name' => (string) ($attributes['app_name'] ?? $active->app_name),
            'default_page_title' => (string) ($attributes['default_page_title'] ?? $active->default_page_title),
            'meta_description' => (string) ($attributes['meta_description'] ?? $active->meta_description),
            'support_email' => (string) ($attributes['support_email'] ?? $active->support_email),
            'support_url' => (string) ($attributes['support_url'] ?? $active->support_url),
            'footer_text' => (string) ($attributes['footer_text'] ?? $active->footer_text),
            'primary_hex' => $derived['primary_hex'],
            'light_tokens' => $derived['light_tokens'],
            'dark_tokens' => $derived['dark_tokens'],
            'contrast_report' => $derived['contrast_report'],
            'css_variables' => $this->tokenGenerator->toCssVariables(
                $derived['light_tokens'],
                $derived['dark_tokens']
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function saveDraft(User $admin, array $input): BrandConfiguration
    {
        $this->assertSettingsPermission($admin);

        $derived = $this->tokenGenerator->derive((string) $input['primary_hex']);
        $active = $this->activeConfiguration();

        return DB::transaction(function () use ($admin, $input, $derived, $active): BrandConfiguration {
            $nextVersion = ((int) BrandConfiguration::query()->lockForUpdate()->max('version')) + 1;

            $draft = BrandConfiguration::query()->create([
                'version' => $nextVersion,
                'status' => 'draft',
                'app_name' => trim((string) ($input['app_name'] ?? $active->app_name)),
                'default_page_title' => trim((string) ($input['default_page_title'] ?? $active->default_page_title)),
                'meta_description' => trim((string) ($input['meta_description'] ?? $active->meta_description)),
                'primary_hex' => $derived['primary_hex'],
                'logo_light_path' => $input['logo_light_path'] ?? $active->logo_light_path,
                'logo_dark_path' => $input['logo_dark_path'] ?? $active->logo_dark_path,
                'square_mark_path' => $input['square_mark_path'] ?? $active->square_mark_path,
                'favicon_path' => $input['favicon_path'] ?? $active->favicon_path,
                'social_share_image_path' => $input['social_share_image_path'] ?? $active->social_share_image_path,
                'support_email' => trim((string) ($input['support_email'] ?? $active->support_email)),
                'support_url' => trim((string) ($input['support_url'] ?? $active->support_url)),
                'footer_text' => trim((string) ($input['footer_text'] ?? $active->footer_text)),
                'light_tokens' => $derived['light_tokens'],
                'dark_tokens' => $derived['dark_tokens'],
                'contrast_report' => $derived['contrast_report'],
                'created_by_user_id' => $admin->id,
                'change_note' => $input['change_note'] ?? 'Saved branding draft',
            ]);

            $this->auditLogger->record(
                actor: $admin,
                action: 'branding.draft_saved',
                targetType: 'brand_configuration',
                targetPublicId: $draft->public_id,
                reason: $draft->change_note,
                beforeState: null,
                afterState: ['version' => $draft->version, 'primary_hex' => $draft->primary_hex, 'app_name' => $draft->app_name],
            );

            return $draft;
        });
    }

    /**
     * PRD BRAND-04: Atomic publication with optimistic revision check, history retention, audit log, and realtime signal.
     *
     * @param  array<string, mixed>  $input
     */
    public function publish(User $admin, array $input, ?int $expectedActiveVersion, string $changeNote): BrandConfiguration
    {
        $this->assertSettingsPermission($admin);

        $derived = $this->tokenGenerator->derive((string) $input['primary_hex']);

        $published = DB::transaction(function () use ($admin, $input, $derived, $expectedActiveVersion, $changeNote): BrandConfiguration {
            $currentPublished = BrandConfiguration::query()
                ->where('status', 'published')
                ->orderByDesc('version')
                ->lockForUpdate()
                ->first();

            if ($expectedActiveVersion !== null && $currentPublished !== null && $currentPublished->version !== $expectedActiveVersion) {
                throw new RuntimeException(
                    "STALE_REVISION: Expected active brand version {$expectedActiveVersion}, but version {$currentPublished->version} is currently live."
                );
            }

            $beforeSnapshot = $currentPublished?->toPublicBrandingArray();
            if ($currentPublished !== null) {
                $currentPublished->update(['status' => 'archived']);
            }

            $nextVersion = ((int) BrandConfiguration::query()->max('version')) + 1;

            $newConfig = BrandConfiguration::query()->create([
                'version' => $nextVersion,
                'status' => 'published',
                'app_name' => trim((string) ($input['app_name'] ?? $currentPublished?->app_name ?? 'Creator Platform')),
                'default_page_title' => trim((string) ($input['default_page_title'] ?? $currentPublished?->default_page_title ?? 'Creator Platform')),
                'meta_description' => trim((string) ($input['meta_description'] ?? $currentPublished?->meta_description ?? 'Discover and subscribe to your favorite creators.')),
                'primary_hex' => $derived['primary_hex'],
                'logo_light_path' => $input['logo_light_path'] ?? $currentPublished?->logo_light_path,
                'logo_dark_path' => $input['logo_dark_path'] ?? $currentPublished?->logo_dark_path,
                'square_mark_path' => $input['square_mark_path'] ?? $currentPublished?->square_mark_path,
                'favicon_path' => $input['favicon_path'] ?? $currentPublished?->favicon_path,
                'social_share_image_path' => $input['social_share_image_path'] ?? $currentPublished?->social_share_image_path,
                'support_email' => trim((string) ($input['support_email'] ?? $currentPublished?->support_email ?? 'support@creatorplatform.local')),
                'support_url' => trim((string) ($input['support_url'] ?? $currentPublished?->support_url ?? '/support')),
                'footer_text' => trim((string) ($input['footer_text'] ?? $currentPublished?->footer_text ?? '© 2026 Creator Platform. All rights reserved.')),
                'light_tokens' => $derived['light_tokens'],
                'dark_tokens' => $derived['dark_tokens'],
                'contrast_report' => $derived['contrast_report'],
                'created_by_user_id' => $admin->id,
                'published_by_user_id' => $admin->id,
                'published_at' => now()->utc(),
                'change_note' => trim($changeNote),
            ]);

            $this->auditLogger->record(
                actor: $admin,
                action: 'branding.published',
                targetType: 'brand_configuration',
                targetPublicId: $newConfig->public_id,
                reason: $changeNote,
                beforeState: $beforeSnapshot,
                afterState: $newConfig->toPublicBrandingArray(),
            );

            $this->outboxRecorder->record(
                eventType: 'ConfigPublished',
                aggregateType: 'brand_configuration',
                aggregatePublicId: $newConfig->public_id,
                payload: [
                    'config_version' => $newConfig->version,
                    'primary_hex' => $newConfig->primary_hex,
                    'app_name' => $newConfig->app_name,
                ],
                actorPublicId: $admin->public_id,
            );

            return $newConfig;
        });

        $this->cachePublished($published);
        $this->safeBroadcast($published);

        return $published;
    }

    public function rollback(User $admin, int $targetVersion, string $reason): BrandConfiguration
    {
        $this->assertSettingsPermission($admin);

        $historical = BrandConfiguration::query()->where('version', $targetVersion)->firstOrFail();

        $rolledBack = DB::transaction(function () use ($admin, $historical, $reason): BrandConfiguration {
            $currentPublished = BrandConfiguration::query()
                ->where('status', 'published')
                ->orderByDesc('version')
                ->lockForUpdate()
                ->first();

            $beforeSnapshot = $currentPublished?->toPublicBrandingArray();
            if ($currentPublished !== null) {
                $currentPublished->update(['status' => 'archived']);
            }

            $nextVersion = ((int) BrandConfiguration::query()->max('version')) + 1;

            $restored = BrandConfiguration::query()->create([
                'version' => $nextVersion,
                'status' => 'published',
                'app_name' => $historical->app_name,
                'default_page_title' => $historical->default_page_title,
                'meta_description' => $historical->meta_description,
                'primary_hex' => $historical->primary_hex,
                'logo_light_path' => $historical->logo_light_path,
                'logo_dark_path' => $historical->logo_dark_path,
                'square_mark_path' => $historical->square_mark_path,
                'favicon_path' => $historical->favicon_path,
                'social_share_image_path' => $historical->social_share_image_path,
                'support_email' => $historical->support_email,
                'support_url' => $historical->support_url,
                'footer_text' => $historical->footer_text,
                'light_tokens' => $historical->light_tokens,
                'dark_tokens' => $historical->dark_tokens,
                'contrast_report' => $historical->contrast_report,
                'created_by_user_id' => $admin->id,
                'published_by_user_id' => $admin->id,
                'published_at' => now()->utc(),
                'rollback_from_version' => $historical->version,
                'change_note' => "Rollback to v{$historical->version}: ".trim($reason),
            ]);

            $this->auditLogger->record(
                actor: $admin,
                action: 'branding.rolled_back',
                targetType: 'brand_configuration',
                targetPublicId: $restored->public_id,
                reason: $reason,
                beforeState: $beforeSnapshot,
                afterState: $restored->toPublicBrandingArray(),
            );

            $this->outboxRecorder->record(
                eventType: 'ConfigPublished',
                aggregateType: 'brand_configuration',
                aggregatePublicId: $restored->public_id,
                payload: [
                    'config_version' => $restored->version,
                    'rollback_from_version' => $historical->version,
                    'primary_hex' => $restored->primary_hex,
                ],
                actorPublicId: $admin->public_id,
            );

            return $restored;
        });

        $this->cachePublished($rolledBack);
        $this->safeBroadcast($rolledBack);

        return $rolledBack;
    }

    public function bootstrapDefaultConfiguration(): BrandConfiguration
    {
        $derived = $this->tokenGenerator->derive('#0F766E');

        return BrandConfiguration::query()->firstOrCreate(
            ['version' => 1],
            [
                'status' => 'published',
                'app_name' => 'Creator Platform',
                'default_page_title' => 'Creator Platform — Subscribe, Connect & Stream',
                'meta_description' => 'Discover creators, subscribe to exclusive posts and stories, exchange messages, and join live sessions.',
                'primary_hex' => $derived['primary_hex'],
                'support_email' => 'support@creatorplatform.local',
                'support_url' => '/support',
                'footer_text' => '© 2026 Creator Platform. All rights reserved.',
                'light_tokens' => $derived['light_tokens'],
                'dark_tokens' => $derived['dark_tokens'],
                'contrast_report' => $derived['contrast_report'],
                'published_at' => now()->utc(),
                'change_note' => 'Initial baseline brand configuration',
            ]
        );
    }

    private function assertSettingsPermission(User $admin): void
    {
        if (! $admin->hasStaffCapability('settings')) {
            throw new AuthorizationException('Staff settings capability is required to manage branding.');
        }
    }

    private function cachePublished(BrandConfiguration $config): void
    {
        Cache::put($this->versionCacheKey($config->version), $config, now()->addHours(12));
        Cache::put(self::ACTIVE_VERSION_CACHE_KEY, $config->version, now()->addHours(12));
    }

    private function versionCacheKey(int $version): string
    {
        return "cp_brand_config_v{$version}";
    }

    private function safeBroadcast(BrandConfiguration $config): void
    {
        try {
            broadcast(new ConfigPublishedBroadcast($config->version, $config->toPublicBrandingArray()));
        } catch (\Throwable) {
            // Realtime socket server may be offline in CLI/test mode; conditional polling & SSR props still serve new version.
        }
    }
}
