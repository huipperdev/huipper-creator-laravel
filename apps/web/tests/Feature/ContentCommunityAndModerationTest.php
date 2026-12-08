<?php

namespace Tests\Feature;

use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\Creator\Models\Category;
use App\Domains\Creator\Models\CreatorApplication;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Identity\Models\UserConsent;
use App\Domains\ModerationSupport\Models\ModerationAction;
use App\Domains\ModerationSupport\Models\Report;
use App\Domains\ModerationSupport\Services\ModerationService;
use App\Domains\Subscription\Models\Entitlement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ContentCommunityAndModerationTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_HEADERS = [
        'X-Mobile-Client-Key' => 'cp_pub_local_default_client',
    ];

    public function test_unapproved_creator_cannot_publish_and_approved_rename_redirects_safely(): void
    {
        $category = Category::query()->create(['name' => 'Art', 'slug' => 'art', 'sort_order' => 1]);
        $fan = User::factory()->create(['username' => 'early_artist']);
        $admin = User::factory()->ownerAdmin()->create();
        $token = $fan->createToken('Android')->plainTextToken;
        $headers = array_merge(self::CLIENT_HEADERS, ['Authorization' => 'Bearer '.$token]);

        // Submit creator application (pending)
        $applyRes = $this->withHeaders($headers)->postJson('/api/v1/creators/apply', [
            'requested_display_name' => 'Early Artist',
            'requested_username' => 'early_artist',
            'bio' => 'Sharing digital art workflows and process timelapses weekly.',
            'country_code' => 'US',
            'category_public_id' => $category->public_id,
            'creator_terms_accepted' => true,
            'community_rules_accepted' => true,
        ])->assertCreated();

        // While pending, cannot publish posts (UAT-02)
        $this->withHeaders($headers)->postJson('/api/v1/posts', [
            'caption' => 'Trying to publish before approval',
            'access_mode' => 'public_free',
            'publish_action' => 'publish',
        ])->assertForbidden();

        // Admin approves application
        $appId = (string) $applyRes->json('data.application_public_id');
        $this->actingAs($admin)->post("/admin/creators/applications/{$appId}/review", [
            'decision' => 'approved',
            'reason' => 'Profile meets mainstream creator guidelines',
        ])->assertRedirect();

        $this->app['auth']->forgetGuards();

        // Now approved creator can publish and rename username with safe 301 redirect
        $this->withHeaders($headers)->postJson('/api/v1/posts', [
            'caption' => 'Hello subscribers and followers!',
            'access_mode' => 'public_free',
            'publish_action' => 'publish',
        ])->assertCreated();

        $this->withHeaders($headers)->patchJson('/api/v1/creator/profile', [
            'username' => 'studio_artist_new',
        ])->assertOk();

        $this->get('/c/early_artist')->assertRedirect('/c/studio_artist_new');
        $this->get('/c/studio_artist_new')->assertOk();
    }

    public function test_media_pipeline_rejects_spoofed_php_strips_exif_and_enforces_signed_url_binding(): void
    {
        $creatorA = $this->makeApprovedCreator('creator_a');
        $creatorB = $this->makeApprovedCreator('creator_b');
        $subscriber = User::factory()->create();
        $nonSubscriber = User::factory()->create();

        $tokenA = $creatorA->createToken('iOS')->plainTextToken;
        $headersA = array_merge(self::CLIENT_HEADERS, ['Authorization' => 'Bearer '.$tokenA]);

        // 1. Spoofed PHP payload disguised as JPEG must be rejected on finalization
        $badPayload = '<?php echo "pwned"; ?>';
        $badInit = $this->withHeaders($headersA)->postJson('/api/v1/uploads', [
            'purpose' => 'post_image',
            'original_filename' => 'photo.jpg',
            'declared_mime' => 'image/jpeg',
            'byte_size' => strlen($badPayload),
        ])->assertCreated();
        $badId = (string) $badInit->json('data.upload_public_id');

        $this->withHeaders($headersA)->putJson("/api/v1/uploads/{$badId}/chunk", [
            'chunk_base64' => base64_encode($badPayload),
        ])->assertOk();

        $this->withHeaders($headersA)->postJson("/api/v1/uploads/{$badId}/complete")
            ->assertStatus(422);

        // 2. Valid PNG image succeeds, strips EXIF, and reaches ready state
        $pngBytes = $this->makeValidPngBytes();
        $goodInit = $this->withHeaders($headersA)->postJson('/api/v1/uploads', [
            'purpose' => 'post_image',
            'original_filename' => 'artwork.png',
            'declared_mime' => 'image/png',
            'byte_size' => strlen($pngBytes),
            'sha256_checksum' => hash('sha256', $pngBytes),
        ])->assertCreated();
        $goodId = (string) $goodInit->json('data.upload_public_id');

        $this->withHeaders($headersA)->putJson("/api/v1/uploads/{$goodId}/chunk", [
            'chunk_base64' => base64_encode($pngBytes),
        ])->assertOk();

        $completed = $this->withHeaders($headersA)->postJson("/api/v1/uploads/{$goodId}/complete", [
            'alt_text' => 'Studio sketch',
        ])->assertOk()
            ->assertJsonPath('data.processing_state', 'ready')
            ->assertJsonPath('data.exif_stripped', true);

        $mediaPublicId = (string) $completed->json('data.media_public_id');

        // 3. Creator B cannot attach Creator A's uploaded media asset (Section 10 Acceptance)
        $this->app['auth']->forgetGuards();
        $tokenB = $creatorB->createToken('Android')->plainTextToken;
        $this->withHeaders(array_merge(self::CLIENT_HEADERS, ['Authorization' => 'Bearer '.$tokenB]))
            ->postJson('/api/v1/posts', [
                'caption' => 'Attempting cross-owner media attach',
                'access_mode' => 'public_free',
                'media_public_ids' => [$mediaPublicId],
                'publish_action' => 'publish',
            ])->assertForbidden();

        // 4. Creator A publishes subscriber-only post with media; subscriber gets signed URL, copied URL denied for non-subscriber (INT-06)
        $this->app['auth']->forgetGuards();
        $postRes = $this->withHeaders($headersA)->postJson('/api/v1/posts', [
            'caption' => 'Secret subscriber-only breakdown',
            'teaser_text' => 'Subscriber preview',
            'access_mode' => 'subscribers',
            'media_public_ids' => [$mediaPublicId],
            'publish_action' => 'publish',
        ])->assertCreated();
        $postPublicId = (string) $postRes->json('data.public_id');

        Entitlement::query()->create([
            'user_id' => $subscriber->id,
            'creator_user_id' => $creatorA->id,
            'grant_type' => 'subscription',
            'scope_type' => 'creator',
            'scope_id' => $creatorA->id,
            'source_provider' => 'stripe_sandbox',
            'source_transaction_ref' => 'sub_tx_001',
            'status' => 'active',
            'starts_at_utc' => now()->utc()->subMinute(),
            'expires_at_utc' => now()->utc()->addDays(30),
        ]);

        $subToken = $subscriber->createToken('iOS')->plainTextToken;
        $subPost = $this->withHeaders(array_merge(self::CLIENT_HEADERS, ['Authorization' => 'Bearer '.$subToken]))
            ->getJson("/api/v1/posts/{$postPublicId}")
            ->assertOk()
            ->assertJsonPath('data.post.is_unlocked', true);

        $signedUrl = (string) $subPost->json('data.post.media.0.playback_url');
        $parsedPathAndQuery = (string) parse_url($signedUrl, PHP_URL_PATH).'?'.parse_url($signedUrl, PHP_URL_QUERY);

        // Entitled subscriber can stream media
        $this->withHeaders(['Authorization' => 'Bearer '.$subToken])
            ->get($parsedPathAndQuery)
            ->assertOk();

        // Copying that exact signed URL to another non-subscribed user MUST fail (INT-06)
        $otherToken = $nonSubscriber->createToken('Android')->plainTextToken;
        $this->withHeaders(['Authorization' => 'Bearer '.$otherToken])
            ->get($parsedPathAndQuery)
            ->assertForbidden();
    }

    public function test_four_post_access_modes_independent_ppv_retention_and_scheduled_utc_publishing(): void
    {
        $creator = $this->makeApprovedCreator('four_modes_creator');
        $fan = User::factory()->create();

        $creatorHeaders = array_merge(self::CLIENT_HEADERS, [
            'Authorization' => 'Bearer '.$creator->createToken('Web')->plainTextToken,
        ]);
        $fanHeaders = array_merge(self::CLIENT_HEADERS, [
            'Authorization' => 'Bearer '.$fan->createToken('Android')->plainTextToken,
        ]);

        $pubId = (string) $this->withHeaders($creatorHeaders)->postJson('/api/v1/posts', [
            'caption' => 'Public free caption',
            'access_mode' => 'public_free',
            'publish_action' => 'publish',
        ])->assertCreated()->json('data.public_id');

        $folId = (string) $this->withHeaders($creatorHeaders)->postJson('/api/v1/posts', [
            'caption' => 'Followers only secret',
            'teaser_text' => 'Follow to read',
            'access_mode' => 'followers_free',
            'publish_action' => 'publish',
        ])->assertCreated()->json('data.public_id');

        $subId = (string) $this->withHeaders($creatorHeaders)->postJson('/api/v1/posts', [
            'caption' => 'Subscribers only secret',
            'teaser_text' => 'Subscribe to read',
            'access_mode' => 'subscribers',
            'publish_action' => 'publish',
        ])->assertCreated()->json('data.public_id');

        $ppvId = (string) $this->withHeaders($creatorHeaders)->postJson('/api/v1/posts', [
            'caption' => 'PPV paid masterpiece',
            'teaser_text' => 'Unlock for $5.00',
            'access_mode' => 'ppv',
            'ppv_price_minor' => 500,
            'publish_action' => 'publish',
        ])->assertCreated()->json('data.public_id');

        // Unauthenticated / non-following fan sees ONLY public_free unlocked; protected captions are strictly null
        $this->withHeaders($fanHeaders)->getJson("/api/v1/posts/{$pubId}")
            ->assertOk()->assertJsonPath('data.post.is_unlocked', true);
        $this->withHeaders($fanHeaders)->getJson("/api/v1/posts/{$folId}")
            ->assertOk()->assertJsonPath('data.post.is_unlocked', false)->assertJsonPath('data.post.caption', null);

        // Bookmarking locked PPV post does NOT grant access (PRD Section 08)
        $this->app['auth']->forgetGuards();
        $this->withHeaders($fanHeaders)->postJson("/api/v1/posts/{$ppvId}/bookmark")->assertOk();
        $this->withHeaders($fanHeaders)->getJson("/api/v1/posts/{$ppvId}")
            ->assertOk()->assertJsonPath('data.post.is_unlocked', false);

        // Follow unlocks followers_free, NOT subscribers or ppv
        $this->withHeaders($fanHeaders)->postJson("/api/v1/creators/{$creator->public_id}/follow")->assertOk();
        $this->withHeaders($fanHeaders)->getJson("/api/v1/posts/{$folId}")
            ->assertOk()->assertJsonPath('data.post.is_unlocked', true);
        $this->withHeaders($fanHeaders)->getJson("/api/v1/posts/{$subId}")
            ->assertOk()->assertJsonPath('data.post.is_unlocked', false);

        // Active subscription unlocks subscribers, NOT ppv
        $subGrant = Entitlement::query()->create([
            'user_id' => $fan->id,
            'creator_user_id' => $creator->id,
            'grant_type' => 'subscription',
            'scope_type' => 'creator',
            'scope_id' => $creator->id,
            'source_provider' => 'stripe_sandbox',
            'source_transaction_ref' => 'sub_tx_002',
            'status' => 'active',
            'starts_at_utc' => now()->utc()->subMinute(),
            'expires_at_utc' => now()->utc()->addDays(7),
        ]);
        $this->withHeaders($fanHeaders)->getJson("/api/v1/posts/{$subId}")
            ->assertOk()->assertJsonPath('data.post.is_unlocked', true);
        $this->withHeaders($fanHeaders)->getJson("/api/v1/posts/{$ppvId}")
            ->assertOk()->assertJsonPath('data.post.is_unlocked', false);

        // Independent PPV purchase unlocks ppv, and survives after subscription expires (Section 09 Acceptance)
        $ppvPostModel = Post::query()->where('public_id', $ppvId)->firstOrFail();
        Entitlement::query()->create([
            'user_id' => $fan->id,
            'creator_user_id' => $creator->id,
            'grant_type' => 'ppv_post',
            'scope_type' => 'post',
            'scope_id' => $ppvPostModel->id,
            'source_provider' => 'stripe_sandbox',
            'source_transaction_ref' => 'ppv_tx_001',
            'status' => 'active',
            'starts_at_utc' => now()->utc()->subMinute(),
        ]);
        $subGrant->update(['status' => 'expired', 'expires_at_utc' => now()->utc()->subSecond()]);

        $this->withHeaders($fanHeaders)->getJson("/api/v1/posts/{$subId}")
            ->assertOk()->assertJsonPath('data.post.is_unlocked', false);
        $this->withHeaders($fanHeaders)->getJson("/api/v1/posts/{$ppvId}")
            ->assertOk()->assertJsonPath('data.post.is_unlocked', true);

        // Scheduled UTC post publishes once when due (UAT-05)
        $this->app['auth']->forgetGuards();
        $schedId = (string) $this->withHeaders($creatorHeaders)->postJson('/api/v1/posts', [
            'caption' => 'Scheduled UTC release',
            'access_mode' => 'public_free',
            'publish_action' => 'schedule',
            'scheduled_for_utc' => now()->utc()->addMinutes(5)->toIso8601String(),
        ])->assertCreated()->json('data.public_id');

        Post::query()->where('public_id', $schedId)->update(['scheduled_for_utc' => now()->utc()->subMinute()]);
        Artisan::call('posts:publish-scheduled');
        Artisan::call('posts:publish-scheduled'); // Second run is a safe no-op

        $this->assertSame('published', Post::query()->where('public_id', $schedId)->value('state'));
    }

    public function test_story_24h_expiry_unique_views_comments_block_and_moderation_appeal_trail(): void
    {
        $creator = $this->makeApprovedCreator('story_creator');
        $fan = User::factory()->create();
        $moderator = User::factory()->ownerAdmin()->create();

        $creatorHeaders = array_merge(self::CLIENT_HEADERS, [
            'Authorization' => 'Bearer '.$creator->createToken('iOS')->plainTextToken,
        ]);
        $fanHeaders = array_merge(self::CLIENT_HEADERS, [
            'Authorization' => 'Bearer '.$fan->createToken('Android')->plainTextToken,
        ]);

        // Upload story photo and publish 24h story
        $png = $this->makeValidPngBytes();
        $upId = (string) $this->withHeaders($creatorHeaders)->postJson('/api/v1/uploads', [
            'purpose' => 'story_photo',
            'original_filename' => 'story.png',
            'declared_mime' => 'image/png',
            'byte_size' => strlen($png),
        ])->assertCreated()->json('data.upload_public_id');
        $this->withHeaders($creatorHeaders)->putJson("/api/v1/uploads/{$upId}/chunk", [
            'chunk_base64' => base64_encode($png),
        ])->assertOk();
        $mediaId = (string) $this->withHeaders($creatorHeaders)->postJson("/api/v1/uploads/{$upId}/complete")
            ->assertOk()->json('data.media_public_id');

        $storyId = (string) $this->withHeaders($creatorHeaders)->postJson('/api/v1/stories', [
            'media_public_id' => $mediaId,
            'caption' => 'Behind the scenes today',
            'access_mode' => 'public_free',
        ])->assertCreated()->json('data.public_id');

        // Repeated views by same fan record unique reach = 1
        $this->app['auth']->forgetGuards();
        $this->withHeaders($fanHeaders)->postJson("/api/v1/stories/{$storyId}/view")->assertOk();
        $this->withHeaders($fanHeaders)->postJson("/api/v1/stories/{$storyId}/view")->assertOk();
        $this->assertSame(1, Story::query()->where('public_id', $storyId)->value('views_count'));

        // After 24h expiry, original story API ID returns 410 STORY_EXPIRED, while creator 30-day archive still lists it
        Story::query()->where('public_id', $storyId)->update(['expires_at_utc' => now()->utc()->subMinute()]);
        $this->withHeaders($fanHeaders)->getJson("/api/v1/stories/{$storyId}")
            ->assertStatus(410)
            ->assertJsonPath('error.code', 'STORY_EXPIRED');
        $this->app['auth']->forgetGuards();
        $this->withHeaders($creatorHeaders)->getJson('/api/v1/creator/stories/archive')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // 1-level comment nesting enforcement & report -> quarantine -> appeal -> restore trail
        $postId = (string) $this->withHeaders($creatorHeaders)->postJson('/api/v1/posts', [
            'caption' => 'Open discussion post',
            'access_mode' => 'public_free',
            'publish_action' => 'publish',
        ])->assertCreated()->json('data.public_id');

        $this->app['auth']->forgetGuards();
        $c1 = (string) $this->withHeaders($fanHeaders)->postJson("/api/v1/posts/{$postId}/comments", [
            'body' => 'Top level comment',
        ])->assertCreated()->json('data.public_id');

        $this->app['auth']->forgetGuards();
        $c2 = (string) $this->withHeaders($creatorHeaders)->postJson("/api/v1/posts/{$postId}/comments", [
            'body' => 'First level reply',
            'parent_public_id' => $c1,
        ])->assertCreated()->json('data.public_id');

        // Second nested level rejected
        $this->app['auth']->forgetGuards();
        $this->withHeaders($fanHeaders)->postJson("/api/v1/posts/{$postId}/comments", [
            'body' => 'Too deep reply',
            'parent_public_id' => $c2,
        ])->assertStatus(422);

        // Fan reports post -> moderator quarantines -> creator appeals -> moderator overturns & restores
        $reportId = (string) $this->withHeaders($fanHeaders)->postJson('/api/v1/reports', [
            'target_type' => 'post',
            'target_public_id' => $postId,
            'reason_code' => 'copyright',
            'details' => 'Investigate ownership',
        ])->assertCreated()->json('data.report_public_id');

        /** @var ModerationService $modService */
        $modService = app(ModerationService::class);
        $report = Report::query()->where('public_id', $reportId)->firstOrFail();
        $action = $modService->executeAction($moderator, 'post', $postId, 'quarantine', 'Pending copyright review', 1, $report);
        $this->assertSame('quarantined', Post::query()->where('public_id', $postId)->value('state'));

        $appeal = $modService->submitAppeal($creator, $action, 'This is original studio artwork.');
        $modService->resolveAppeal($moderator, $appeal, 'overturned', 'Verified original authorship');
        $this->assertSame('published', Post::query()->where('public_id', $postId)->value('state'));

        // Blocking enforces mutual invisibility (Section 08)
        $this->withHeaders($fanHeaders)->postJson("/api/v1/users/{$creator->public_id}/block")->assertOk();
        $this->withHeaders($fanHeaders)->getJson("/api/v1/posts/{$postId}")->assertNotFound();
    }

    private function makeApprovedCreator(string $username): User
    {
        $creator = User::factory()->approvedCreator()->create(['username' => $username]);
        CreatorProfile::query()->create(['user_id' => $creator->id, 'profile_mode' => 'free']);
        UserConsent::query()->create([
            'user_id' => $creator->id,
            'consent_type' => 'community_rules',
            'policy_version' => '2026.12.1',
            'accepted' => true,
            'recorded_at' => now()->utc(),
        ]);

        return $creator;
    }

    private function makeValidPngBytes(): string
    {
        $img = imagecreatetruecolor(16, 16);
        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }
}
