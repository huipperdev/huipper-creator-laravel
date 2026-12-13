<?php

namespace Tests\Feature;

use App\Domains\Commerce\Models\Order;
use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Configuration\Models\MobileClient;
use App\Domains\Content\Models\MediaAsset;
use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Engagement\Models\SupportTicket;
use App\Domains\Ledger\Models\Dispute;
use App\Domains\Ledger\Services\LedgerService;
use App\Domains\Messaging\Models\Message;
use App\Domains\ModerationSupport\Models\ModerationAction;
use App\Domains\ModerationSupport\Models\ModerationAppeal;
use App\Domains\Realtime\Models\CallSession;
use App\Domains\Realtime\Models\LiveSession;
use App\Domains\Subscription\Models\Entitlement;
use App\Domains\Subscription\Models\Subscription;
use App\Domains\Subscription\Services\SubscriptionPlanAndCatalogService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompletePrdGapVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function createCreator(string $suffix = '1', array $profileAttrs = []): User
    {
        $creator = User::query()->create([
            'email' => "creator_{$suffix}@example.com",
            'username' => "creator_{$suffix}",
            'display_name' => "Creator {$suffix}",
            'password' => 'StrongPass!123',
            'primary_role' => 'creator',
            'account_state' => 'active',
            'creator_review_state' => 'approved',
            'email_verified_at' => now()->utc(),
        ]);

        CreatorProfile::query()->create(array_merge([
            'user_id' => $creator->id,
            'headline' => 'Audio Producer & Synth Artist',
            'bio' => 'Sharing live modular jams and exclusive stem breakdowns.',
            'profile_mode' => 'subscription',
            'allow_free_fan_messages' => true,
            'calls_enabled' => true,
            'calls_access_mode' => 'all_followers',
        ], $profileAttrs));

        return $creator;
    }

    private function createFan(string $suffix = '1', bool $verified = true): User
    {
        return User::query()->create([
            'email' => "fan_{$suffix}@example.com",
            'username' => "fan_{$suffix}",
            'display_name' => "Fan {$suffix}",
            'password' => 'StrongPass!123',
            'primary_role' => 'fan',
            'account_state' => $verified ? 'active' : 'unverified',
            'creator_review_state' => 'not_applied',
            'email_verified_at' => $verified ? now()->utc() : null,
        ]);
    }

    private function createOwnerAdmin(): User
    {
        $admin = User::query()->create([
            'email' => 'owner_gap@example.com',
            'username' => 'owner_gap',
            'display_name' => 'Owner Admin',
            'password' => 'StrongPass!123',
            'primary_role' => 'fan',
            'account_state' => 'active',
            'creator_review_state' => 'not_applied',
            'email_verified_at' => now()->utc(),
        ]);
        $admin->forceFill(['is_staff_admin' => true, 'is_owner_admin' => true])->save();

        return $admin->fresh();
    }

    public function test_mysql_safe_discover_search_and_currently_live_filter(): void
    {
        $liveCreator = $this->createCreator('live_synth');
        $offlineCreator = $this->createCreator('offline_cook', ['headline' => 'Pastry Chef']);

        LiveSession::query()->create([
            'creator_user_id' => $liveCreator->id,
            'title' => 'Modular Jam Session',
            'access_mode' => 'public',
            'status' => 'live',
            'agora_channel_name' => 'live_'.strtolower((string) Str::ulid()),
            'started_at_utc' => now()->utc(),
        ]);

        // Search query exercises MySQL-safe LOWER(...) LIKE ? and CAST(posts.tags AS CHAR)
        $resSearch = $this->get('/discover?q=Synth');
        $resSearch->assertOk();
        $resSearch->assertSee('creator_live_synth');
        $resSearch->assertDontSee('creator_offline_cook');

        // Currently live filter only returns active live creators
        $resLive = $this->get('/discover?currently_live=1');
        $resLive->assertOk();
        $resLive->assertSee('creator_live_synth');
        $resLive->assertDontSee('creator_offline_cook');
    }

    public function test_web_paid_messages_calls_and_server_gated_live_stage(): void
    {
        $creator = $this->createCreator('msg1', [
            'allow_free_fan_messages' => false,
            'paid_message_send_price_minor' => 299,
            'paid_message_currency' => 'USD',
        ]);
        $fan = $this->createFan('msg1');

        // 1. Fan opens 1:1 conversation from creator profile CTA
        $openRes = $this->actingAs($fan)->post("/messages/open/{$creator->public_id}");
        $openRes->assertRedirect();
        $convId = DB::table('conversations')->where('fan_user_id', $fan->id)->value('public_id');
        $this->assertNotEmpty($convId);

        // 2. Creator sends Mode A locked message ($4.99)
        $this->actingAs($creator)->post("/messages/{$convId}", [
            'body' => 'Exclusive studio secret stem link',
            'is_locked' => true,
            'unlock_price_minor' => 499,
        ])->assertRedirect();

        $lockedMsg = Message::query()->where('is_locked', true)->firstOrFail();

        // 3. Fan unlocks Mode A message via web checkout
        $this->actingAs($fan)->post("/messages/unlock/{$lockedMsg->public_id}")->assertRedirect();
        $this->assertDatabaseHas('entitlements', [
            'user_id' => $fan->id,
            'scope_type' => 'message',
            'scope_id' => $lockedMsg->id,
            'status' => 'active',
        ]);

        // 4. Fan Mode B pay-to-send requires explicit acknowledgement
        $this->actingAs($fan)->post("/messages/{$convId}/paid-send", [
            'body' => 'Paid fan question without ack',
        ])->assertSessionHasErrors('non_guaranteed_reply_acknowledged');

        $this->actingAs($fan)->post("/messages/{$convId}/paid-send", [
            'body' => 'Paid fan question with ack',
            'non_guaranteed_reply_acknowledged' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('messages', [
            'sender_user_id' => $fan->id,
            'message_type' => 'paid_fan_message',
            'delivery_status' => 'delivered',
        ]);

        // 5. 1:1 Audio Call initiate -> accept -> end
        $this->actingAs($fan)->post("/messages/{$convId}/call", ['call_type' => 'audio'])->assertRedirect();
        $call = CallSession::query()->latest('id')->firstOrFail();
        $this->assertSame('ringing', $call->status);

        $this->actingAs($creator)->post("/calls/{$call->public_id}/accept")->assertRedirect();
        $this->assertSame('active', $call->fresh()->status);

        $this->actingAs($fan)->post("/calls/{$call->public_id}/end")->assertRedirect();
        $this->assertSame('ended', $call->fresh()->status);

        // 6. Live stream start -> fan join -> live chat -> host end
        $this->actingAs($creator)->post('/live/start', [
            'title' => 'Q&A Stream',
            'access_mode' => 'public',
        ])->assertRedirect();
        $live = LiveSession::query()->latest('id')->firstOrFail();

        $this->actingAs($fan)->post("/live/{$live->public_id}/join")->assertRedirect();
        $this->actingAs($fan)->post("/live/{$live->public_id}/chat", ['body' => 'Hello live chat!'])->assertRedirect();
        $this->assertDatabaseHas('live_chat_messages', [
            'live_session_id' => $live->id,
            'body' => 'Hello live chat!',
        ]);

        $this->actingAs($creator)->post("/live/{$live->public_id}/end")->assertRedirect();
        $this->assertSame('ended', $live->fresh()->status);
    }

    public function test_password_reset_signed_email_verify_and_settings_management(): void
    {
        $fan = $this->createFan('sec1', verified: false);
        $otherCreator = $this->createCreator('sec_blk');

        // Signed email verification
        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->utc()->addHours(2),
            ['publicId' => $fan->public_id, 'hash' => sha1($fan->email_normalized)]
        );
        $this->actingAs($fan)->get($verifyUrl)->assertRedirect('/feed');
        $this->assertNotNull($fan->fresh()->email_verified_at);
        $this->assertSame('active', $fan->fresh()->account_state);

        // Settings: password update, notification preferences, block + unblock
        $this->actingAs($fan)->post('/settings/password', [
            'current_password' => 'StrongPass!123',
            'password' => 'NewSecurePass#2026',
            'password_confirmation' => 'NewSecurePass#2026',
        ])->assertRedirect();
        $this->assertTrue(Hash::check('NewSecurePass#2026', $fan->fresh()->password));

        $this->actingAs($fan)->patch('/settings/notifications', [
            'social_in_app' => true,
            'social_email' => false,
            'social_push' => true,
            'messages_push' => true,
            'commerce_email' => true,
            'marketing_email' => false,
        ])->assertRedirect();
        $this->assertFalse($fan->fresh()->notification_preferences['social_email']);

        $this->actingAs($fan)->post("/users/{$otherCreator->public_id}/block")->assertRedirect('/feed');
        $this->assertDatabaseHas('user_blocks', [
            'blocker_user_id' => $fan->id,
            'blocked_user_id' => $otherCreator->id,
        ]);
        $this->actingAs($fan)->delete("/users/{$otherCreator->public_id}/block")->assertRedirect();
        $this->assertDatabaseMissing('user_blocks', [
            'blocker_user_id' => $fan->id,
            'blocked_user_id' => $otherCreator->id,
        ]);

        // Guest password reset flow
        auth()->logout();
        $plainToken = 'reset_token_'.Str::random(40);
        DB::table('password_reset_tokens')->insert([
            'email' => $fan->email_normalized,
            'token' => Hash::make($plainToken),
            'created_at' => now()->utc(),
        ]);

        $this->get("/reset-password/{$plainToken}?email=".urlencode($fan->email))->assertOk();
        $this->post('/reset-password', [
            'token' => $plainToken,
            'email' => $fan->email,
            'password' => 'RecoveredPass#2026',
            'password_confirmation' => 'RecoveredPass#2026',
        ])->assertRedirect('/login');

        $this->assertTrue(Hash::check('RecoveredPass#2026', $fan->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $fan->email_normalized]);
    }

    public function test_scheduled_cron_commands_release_settlements_expire_subs_and_prune_stories(): void
    {
        $creator = $this->createCreator('cron1');
        $fan = $this->createFan('cron1');

        // 1. Matured settlement order -> released by settlements:release-matured
        $plan = app(SubscriptionPlanAndCatalogService::class)->upsertCreatorPlan($creator, [
            'monthly_price_minor' => 1000,
            'benefit_description' => 'Full monthly studio archive access.',
        ])['active_versions'][0];

        $commerce = app(CommerceCheckoutAndBillingService::class);
        $quote = $commerce->createQuote($fan, [
            'product_type' => 'subscription',
            'plan_version_public_id' => $plan->public_id,
            'provider' => 'sandbox_web',
        ]);
        $order = $commerce->createOrderFromQuote($fan, $quote->public_id, 'web');
        $paid = $commerce->recordVerifiedPayment($order, 'evt_cron_1', 'tx_cron_1');
        $paid->update(['settlement_available_at_utc' => now()->utc()->subHour()]);

        $this->artisan('settlements:release-matured')->assertSuccessful();
        $this->assertNotNull($paid->fresh()->settled_at_utc);
        $this->assertGreaterThan(0, app(LedgerService::class)->accountBalanceMinor('creator_available_liability', $creator->id, 'USD'));

        // 2. Lapsed subscription & entitlement -> expired by subscriptions:expire-lapsed
        $sub = Subscription::query()->where('fan_user_id', $fan->id)->firstOrFail();
        $sub->update(['paid_through_at_utc' => now()->utc()->subMinute()]);
        Entitlement::query()->where('user_id', $fan->id)->update(['expires_at_utc' => now()->utc()->subMinute()]);

        $this->artisan('subscriptions:expire-lapsed')->assertSuccessful();
        $this->assertSame('expired', $sub->fresh()->status);
        $this->assertSame('expired', Entitlement::query()->where('user_id', $fan->id)->value('status'));

        // 3. Expired >24h story & >30d archived story + stale upload session -> stories:prune-expired
        $asset = MediaAsset::query()->create([
            'owner_user_id' => $creator->id,
            'purpose' => 'story_photo',
            'media_kind' => 'image',
            'private_original_path' => 'private/test.png',
            'detected_mime' => 'image/png',
            'source_bytes' => 128,
            'sha256_checksum' => hash('sha256', 'story_cron_test'),
            'processing_state' => 'ready',
            'moderation_state' => 'approved',
        ]);

        $recentExpired = Story::query()->create([
            'creator_user_id' => $creator->id,
            'media_asset_id' => $asset->id,
            'caption' => 'Old 24h story',
            'access_mode' => 'public_free',
            'state' => 'published',
            'published_at_utc' => now()->utc()->subHours(26),
            'expires_at_utc' => now()->utc()->subHours(2),
            'archive_until_utc' => now()->utc()->addDays(28),
        ]);

        $pastArchive = Story::query()->create([
            'creator_user_id' => $creator->id,
            'media_asset_id' => $asset->id,
            'caption' => 'Past 30d archive',
            'access_mode' => 'public_free',
            'state' => 'expired',
            'published_at_utc' => now()->utc()->subDays(35),
            'expires_at_utc' => now()->utc()->subDays(34),
            'archive_until_utc' => now()->utc()->subDays(4),
            'retained_for_moderation' => false,
        ]);

        $this->artisan('stories:prune-expired')->assertSuccessful();
        $this->assertSame('expired', $recentExpired->fresh()->state);
        $this->assertSame('deleted', $pastArchive->fresh()->state);
    }

    public function test_support_replies_moderation_appeals_admin_emails_disputes_and_well_known(): void
    {
        $admin = $this->createOwnerAdmin();
        $creator = $this->createCreator('ops1');
        $fan = $this->createFan('ops1');

        // 1. Support ticket thread + user reply
        $this->actingAs($fan)->post('/support-center/tickets', [
            'category' => 'billing',
            'subject' => 'Receipt inquiry',
            'body' => 'Could you verify my latest subscription invoice?',
        ])->assertRedirect();

        $ticket = SupportTicket::query()->where('user_id', $fan->id)->firstOrFail();
        $this->actingAs($fan)->post("/support-center/tickets/{$ticket->public_id}/reply", [
            'body' => 'Adding my order date for reference.',
        ])->assertRedirect();

        $this->assertDatabaseHas('support_ticket_replies', [
            'ticket_id' => $ticket->id,
            'body' => 'Adding my order date for reference.',
        ]);

        // 2. Moderation appeal submission (Web)
        $post = Post::query()->create([
            'creator_user_id' => $creator->id,
            'caption' => 'Original studio post',
            'access_mode' => 'public_free',
            'state' => 'quarantined',
            'published_at_utc' => now()->utc(),
        ]);

        $modAction = ModerationAction::query()->create([
            'actor_user_id' => $admin->id,
            'target_type' => 'post',
            'target_public_id' => $post->public_id,
            'action_taken' => 'quarantine',
            'reason' => 'Automated review hold',
            'created_at' => now()->utc(),
        ]);

        $this->actingAs($creator)->post('/moderation/appeals', [
            'moderation_action_public_id' => $modAction->public_id,
            'appeal_statement' => 'This is original music production content fully compliant with guidelines.',
        ])->assertRedirect();

        $this->assertDatabaseHas('moderation_appeals', [
            'moderation_action_id' => $modAction->id,
            'appellant_user_id' => $creator->id,
            'status' => 'pending',
        ]);

        // 3. Admin Branded Email Template Update
        $this->actingAs($admin)->post('/admin/support-cms/email-templates/welcome_fan', [
            'subject' => 'Welcome aboard {{app_name}}, {{display_name}}',
            'body_html' => '<p>Hello {{display_name}} from {{app_name}}!</p>',
            'body_text' => 'Hello {{display_name}} from {{app_name}}!',
            'reason' => 'Refresh welcome copy for Q1 launch',
        ])->assertRedirect();

        $this->assertDatabaseHas('email_templates', [
            'template_key' => 'welcome_fan',
            'subject' => 'Welcome aboard {{app_name}}, {{display_name}}',
        ]);

        // 4. Admin Chargeback Dispute Open & Win Resolution (0-drift balanced ledger)
        $plan = app(SubscriptionPlanAndCatalogService::class)->upsertCreatorPlan($creator, [
            'monthly_price_minor' => 1500,
            'benefit_description' => 'Monthly supporter membership.',
        ])['active_versions'][0];

        $commerce = app(CommerceCheckoutAndBillingService::class);
        $quote = $commerce->createQuote($fan, [
            'product_type' => 'subscription',
            'plan_version_public_id' => $plan->public_id,
            'provider' => 'sandbox_web',
        ]);
        $order = $commerce->createOrderFromQuote($fan, $quote->public_id, 'web');
        $paid = $commerce->recordVerifiedPayment($order, 'evt_disp_1', 'tx_disp_1');

        $this->actingAs($admin)->post("/admin/commerce/orders/{$paid->public_id}/dispute", [
            'reason_code' => 'fraudulent',
        ])->assertRedirect();

        $dispute = Dispute::query()->where('order_id', $paid->id)->firstOrFail();
        $this->assertSame('open', $dispute->status);
        $this->assertSame('disputed', $paid->fresh()->status);

        $this->actingAs($admin)->post("/admin/commerce/disputes/{$dispute->public_id}/resolve", [
            'outcome' => 'won',
            'reason' => 'Evidence accepted by card issuer',
        ])->assertRedirect();

        $this->assertSame('won', $dispute->fresh()->status);
        $this->assertSame('paid', $paid->fresh()->status);
        $this->assertTrue(app(LedgerService::class)->trialBalance('USD')['balanced']);

        // 5. Dynamic .well-known Universal & App Links
        MobileClient::query()->create([
            'name' => 'Production Mobile',
            'environment' => 'production',
            'client_key' => 'pk_live_'.Str::random(24),
            'website_origin' => 'https://creators.example.com',
            'api_base_url' => 'https://creators.example.com/api/v1',
            'websocket_origin' => 'wss://creators.example.com',
            'android_package_id' => 'com.huipper.prod',
            'ios_bundle_id' => 'com.huipper.prod.ios',
            'feature_flags' => [],
            'status' => 'active',
        ]);

        $this->get('/.well-known/assetlinks.json')
            ->assertOk()
            ->assertJsonFragment(['package_name' => 'com.huipper.prod']);

        $this->get('/.well-known/apple-app-site-association')
            ->assertOk()
            ->assertSee('com.huipper.prod.ios');
    }
}
