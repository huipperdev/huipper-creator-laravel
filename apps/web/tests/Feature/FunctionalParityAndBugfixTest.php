<?php

namespace Tests\Feature;

use App\Domains\Configuration\Services\MobileAppConnectionService;
use App\Domains\Content\Models\MediaAsset;
use App\Domains\Content\Models\Post;
use App\Domains\Content\Services\PostPublishingService;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Messaging\Services\MessagingService;
use App\Domains\Operations\Models\PlatformPlugin;
use App\Domains\Operations\Models\PlatformTheme;
use App\Domains\Operations\Services\PluginRuntimeRegistry;
use App\Domains\Social\Services\SocialGraphService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class FunctionalParityAndBugfixTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_HEADERS = [
        'X-Mobile-Client-Key' => 'cp_pub_local_default_client',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        app(MobileAppConnectionService::class)->ensureDefaultLocalClient();
    }

    public function test_api_uploads_allow_message_media_and_media_only_dm_succeeds(): void
    {
        $creator = User::factory()->create([
            'primary_role' => 'creator',
            'creator_review_state' => 'approved',
        ]);
        CreatorProfile::query()->create([
            'public_id' => (string) Str::ulid(),
            'user_id' => $creator->id,
            'profile_mode' => 'free',
            'allow_free_fan_messages' => true,
            'message_policy' => 'free_eligible',
        ]);
        $fan = User::factory()->create();

        $token = $fan->createToken('mobile-test')->plainTextToken;

        $uploadInit = $this->withHeaders(array_merge(self::CLIENT_HEADERS, [
            'Authorization' => 'Bearer '.$token,
        ]))->postJson('/api/v1/uploads', [
            'purpose' => 'message_media',
            'original_filename' => 'photo.png',
            'declared_mime' => 'image/png',
            'byte_size' => 128,
        ]);

        $uploadInit->assertCreated()
            ->assertJsonPath('data.state', 'initiated');

        $conv = app(MessagingService::class)->openOrGetConversation($fan, $creator);

        $asset = MediaAsset::query()->create([
            'public_id' => (string) Str::ulid(),
            'owner_user_id' => $fan->id,
            'purpose' => 'message_media',
            'media_kind' => 'image',
            'detected_mime' => 'image/png',
            'source_bytes' => 128,
            'sha256_checksum' => hash('sha256', 'fake'),
            'private_original_path' => 'private/media/fake.png',
            'processing_state' => 'ready',
            'moderation_state' => 'approved',
        ]);

        $msgRes = $this->withHeaders(array_merge(self::CLIENT_HEADERS, [
            'Authorization' => 'Bearer '.$token,
        ]))->postJson("/api/v1/conversations/{$conv->public_id}/messages", [
            'body' => '',
            'media_public_ids' => [$asset->public_id],
        ]);

        $msgRes->assertCreated()
            ->assertJsonPath('data.message.attachments.0.public_id', $asset->public_id);
    }

    public function test_sanctum_broadcasting_auth_and_bootstrap_realtime_origin(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('mobile-ws')->plainTextToken;

        $bootstrap = $this->withHeaders(self::CLIENT_HEADERS)
            ->getJson('/api/v1/bootstrap')
            ->assertOk();

        $this->assertNotEmpty($bootstrap->json('data.realtime.websocket_origin'));

        $authRes = $this->withHeaders(array_merge(self::CLIENT_HEADERS, [
            'Authorization' => 'Bearer '.$token,
        ]))->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '12345.67890',
            'channel_name' => "private-user.{$user->public_id}",
        ]);

        $this->assertNotSame(401, $authRes->getStatusCode());
        $this->assertNotSame(404, $authRes->getStatusCode());
    }

    public function test_mobile_settings_hydrates_creator_profile_and_persists_policy_and_notifications(): void
    {
        $creator = User::factory()->create([
            'primary_role' => 'creator',
            'creator_review_state' => 'approved',
        ]);
        CreatorProfile::query()->create([
            'public_id' => (string) Str::ulid(),
            'user_id' => $creator->id,
            'headline' => 'Initial Studio',
            'profile_mode' => 'subscription',
            'message_policy' => 'paid_sending',
            'paid_send_subscriber_exempt' => true,
            'paid_message_send_price_minor' => 500,
        ]);

        $token = $creator->createToken('mobile-studio')->plainTextToken;
        $headers = array_merge(self::CLIENT_HEADERS, ['Authorization' => 'Bearer '.$token]);

        $this->withHeaders($headers)
            ->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.creator_profile.headline', 'Initial Studio')
            ->assertJsonPath('data.creator_profile.paid_send_subscriber_exempt', true);

        $this->withHeaders($headers)
            ->patchJson('/api/v1/creator/profile', [
                'message_policy' => 'paid_sending',
                'paid_send_subscriber_exempt' => false,
                'paid_message_send_price_minor' => 750,
            ])
            ->assertOk();

        $fresh = $creator->creatorProfile()->firstOrFail();
        $this->assertFalse((bool) $fresh->paid_send_subscriber_exempt);
        $this->assertSame(750, (int) $fresh->paid_message_send_price_minor);

        $this->withHeaders($headers)
            ->patchJson('/api/v1/settings', [
                'notification_preferences' => [
                    'messages' => false,
                    'live_and_calls' => true,
                    'commerce' => false,
                    'marketing_email' => true,
                ],
            ])
            ->assertOk();

        $prefs = $creator->fresh()->notification_preferences;
        $this->assertFalse($prefs['messages_push']);
        $this->assertTrue($prefs['social_push']);
        $this->assertFalse($prefs['commerce_email']);
        $this->assertTrue($prefs['marketing_email']);
    }

    public function test_signed_avatar_cover_urls_watermark_plugin_and_theme_density_tokens(): void
    {
        Storage::fake('local');

        $creator = User::factory()->create([
            'primary_role' => 'creator',
            'creator_review_state' => 'approved',
        ]);
        $avatar = MediaAsset::query()->create([
            'public_id' => (string) Str::ulid(),
            'owner_user_id' => $creator->id,
            'purpose' => 'avatar',
            'media_kind' => 'image',
            'detected_mime' => 'image/png',
            'source_bytes' => 100,
            'sha256_checksum' => hash('sha256', 'avatar'),
            'private_original_path' => 'private/avatar.png',
            'processing_state' => 'ready',
            'moderation_state' => 'approved',
        ]);
        $cover = MediaAsset::query()->create([
            'public_id' => (string) Str::ulid(),
            'owner_user_id' => $creator->id,
            'purpose' => 'cover',
            'media_kind' => 'image',
            'detected_mime' => 'image/png',
            'source_bytes' => 100,
            'sha256_checksum' => hash('sha256', 'cover'),
            'private_original_path' => 'private/cover.png',
            'processing_state' => 'ready',
            'moderation_state' => 'approved',
        ]);

        CreatorProfile::query()->create([
            'public_id' => (string) Str::ulid(),
            'user_id' => $creator->id,
            'avatar_media_id' => $avatar->id,
            'cover_media_id' => $cover->id,
            'profile_mode' => 'free',
        ]);

        $discovered = app(SocialGraphService::class)->discoverCreators(null, []);
        $this->assertNotEmpty($discovered);
        $this->assertStringContainsString("/media/{$avatar->public_id}/stream", (string) $discovered[0]['avatar_url']);
        $this->assertStringContainsString("/media/{$cover->public_id}/stream", (string) $discovered[0]['cover_url']);

        // Enable watermark-guard and verify PPV post exposes external product id + watermark when unlocked by creator
        PlatformPlugin::query()->updateOrCreate(
            ['slug' => 'watermark-guard'],
            [
                'public_id' => (string) Str::ulid(),
                'name' => 'Watermark Guard',
                'version' => '1.3.0',
                'author' => 'Huipper Security',
                'category' => 'security',
                'is_enabled' => true,
                'settings' => ['opacity' => 0.22, 'position' => 'bottom_right'],
            ]
        );
        app(PluginRuntimeRegistry::class)->forgetCache();

        $ppvPost = Post::query()->create([
            'public_id' => (string) Str::ulid(),
            'creator_user_id' => $creator->id,
            'state' => 'published',
            'access_mode' => 'ppv',
            'ppv_price_minor' => 600,
            'ppv_currency' => 'USD',
            'caption' => 'Exclusive drop',
            'published_at_utc' => now()->utc(),
        ]);

        $serialized = app(PostPublishingService::class)->serializeForViewer($ppvPost->load('creator.creatorProfile.avatarMedia', 'creator.creatorProfile.coverMedia'), $creator);
        $this->assertSame('ppv_'.$ppvPost->public_id, $serialized['ppv_external_product_id']);
        $this->assertTrue($serialized['watermark']['enabled']);
        $this->assertSame('@'.$creator->username, $serialized['watermark']['label']);
        $this->assertStringContainsString("/media/{$avatar->public_id}/stream", (string) $serialized['creator']['avatar_url']);

        // Verify Theme density CSS tokens
        PlatformTheme::query()->create([
            'public_id' => (string) Str::ulid(),
            'slug' => 'compact-test-theme',
            'name' => 'Compact Test Theme',
            'primary_hex' => '#0F766E',
            'font_family' => 'DM Sans, sans-serif',
            'border_radius' => '10px',
            'layout_density' => 'compact',
            'is_active' => true,
        ]);
        app(PluginRuntimeRegistry::class)->forgetCache();

        $css = app(PluginRuntimeRegistry::class)->activeThemeCssVariables();
        $this->assertStringContainsString('--cp-density-card-pad: 1rem', $css);
        $this->assertStringContainsString('--cp-density-gap: 0.875rem', $css);
    }

    public function test_csrf_meta_tag_admin_users_mysql_search_support_notes_step_up_and_password_change(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();
        $this->assertStringContainsString('<meta name="csrf-token" content="', (string) $html);

        $admin = User::factory()->ownerAdmin()->create([
            'password' => bcrypt('admin1234'),
            'mfa_enabled' => true,
            'mfa_secret_encrypted' => encrypt('JBSWY3DPEHPK3PXP'),
        ]);
        $target = User::factory()->create([
            'display_name' => 'Maya Culinary Studio',
            'username' => 'maya_chef_test',
        ]);

        // Verify MySQL-compatible case-insensitive search on /admin/users?q=Maya (no Postgres ilike crash)
        $this->actingAs($admin)
            ->withSession(['mfa_verified_at' => now()->timestamp])
            ->get('/admin/users?q=Maya')
            ->assertOk();

        // Verify support_notes save & persist
        $this->actingAs($admin)
            ->withSession(['mfa_verified_at' => now()->timestamp])
            ->post("/admin/users/{$target->public_id}/support-notes", [
                'support_notes' => 'VIP creator verified manually by support.',
                'reason' => 'Recorded manual compliance check note',
            ])
            ->assertRedirect();

        $this->assertSame('VIP creator verified manually by support.', $target->fresh()->support_notes);

        // Verify fan can change password to a simple password (no strict 10-char mixedCase rule) and verify step-up with `password`
        $fan = User::factory()->create(['password' => bcrypt('oldpass')]);
        $this->actingAs($fan)
            ->post('/settings/password', [
                'current_password' => 'oldpass',
                'password' => 'new123',
                'password_confirmation' => 'new123',
            ])
            ->assertRedirect();

        $this->actingAs($fan->fresh())
            ->post('/settings/step-up', [
                'password' => 'new123',
            ])
            ->assertRedirect();

        $this->assertTrue($fan->fresh()->hasValidStepUp());
    }
}
