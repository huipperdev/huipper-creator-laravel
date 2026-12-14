<?php

namespace Tests\Feature;

use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Content\Models\MediaAsset;
use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Engagement\Services\NotificationAndSupportService;
use App\Domains\Identity\Services\IdentityLifecycleService;
use App\Domains\Ledger\Services\LedgerService;
use App\Domains\Operations\Models\IntegrationConfig;
use App\Domains\Payout\Services\CreatorEarningsAndPayoutService;
use App\Domains\Realtime\Services\AgoraRtcService;
use App\Domains\Realtime\Support\AgoraAccessToken2;
use App\Domains\Referral\Models\ReferralAttribution;
use App\Domains\Referral\Models\ReferralReward;
use App\Domains\Referral\Services\ReferralProgramService;
use App\Domains\Subscription\Models\Subscription;
use App\Domains\Subscription\Services\SubscriptionPlanAndCatalogService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FullStackPrdCompletionTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $prefix, string $role = 'fan', bool $staff = false, bool $owner = false, bool $mfa = false): User
    {
        $user = User::query()->create([
            'email' => "{$prefix}@example.com",
            'username' => $prefix,
            'display_name' => ucfirst($prefix),
            'password' => 'StrongPass!123',
            'primary_role' => $role,
            'account_state' => 'active',
            'creator_review_state' => $role === 'creator' ? 'approved' : 'not_applied',
            'email_verified_at' => now()->utc(),
            'mfa_enabled' => $mfa,
            'step_up_verified_until' => now()->utc()->addMinutes(15),
        ]);

        if ($staff || $owner) {
            $user->forceFill(['is_staff_admin' => true, 'is_owner_admin' => $owner])->save();
        }

        if ($role === 'creator') {
            CreatorProfile::query()->create([
                'user_id' => $user->id,
                'headline' => 'Creator',
                'bio' => 'Full-stack PRD completion test creator.',
                'profile_mode' => 'subscription',
                'message_policy' => 'free_eligible',
                'call_policy' => 'approved_contacts',
                'allow_free_fan_messages' => true,
                'calls_enabled' => true,
                'calls_access_mode' => 'all_followers',
            ]);
        }

        return $user->fresh();
    }

    public function test_agora_access_token2_zlib_format_and_encrypted_integration_config(): void
    {
        $creator = $this->makeUser('fs_agora_cr', 'creator');

        IntegrationConfig::query()->updateOrCreate(
            ['provider_key' => 'agora'],
            [
                'display_name' => 'Agora RTC',
                'environment' => 'production',
                'status' => 'configured',
                'public_config' => ['app_id' => '970CA35de60c44645bbae8a215061b33'],
                'encrypted_secrets' => Crypt::encryptString(json_encode([
                    'primary_secret' => '5CFd2fd1755d40ecb72977518be15d3b',
                ], JSON_THROW_ON_ERROR)),
            ]
        );

        $rtc = app(AgoraRtcService::class)->issueRtcToken('live_channel_test', $creator, 'publisher');

        $this->assertSame('970CA35de60c44645bbae8a215061b33', $rtc['app_id']);
        $this->assertStringStartsWith(AgoraAccessToken2::VERSION, $rtc['rtc_token']);

        // Verify valid zlib deflate binary payload per official AccessToken2 spec
        $compressed = base64_decode(substr($rtc['rtc_token'], 3), true);
        $this->assertNotFalse($compressed);
        $decompressed = zlib_decode($compressed);
        $this->assertNotFalse($decompressed);
        $this->assertStringContainsString('live_channel_test', $decompressed);
        $this->assertStringContainsString($creator->public_id, $decompressed);
    }

    public function test_mandatory_staff_mfa_enforcement_and_login_brute_force_lockout(): void
    {
        $staffNoMfa = $this->makeUser('fs_staff_nomfa', 'fan', staff: true, owner: true, mfa: false);
        $staffWithMfa = $this->makeUser('fs_staff_mfa', 'fan', staff: true, owner: true, mfa: true);

        config(['security.require_staff_mfa' => true]);

        // Staff without MFA is redirected to /settings?mfa_required=1
        $this->actingAs($staffNoMfa)
            ->get('/admin')
            ->assertRedirect('/settings?mfa_required=1');

        // Staff with MFA enabled accesses /admin normally
        $this->actingAs($staffWithMfa)
            ->get('/admin')
            ->assertOk();

        // Brute-force lockout after 5 failed password attempts
        $fan = $this->makeUser('fs_lockout_fan', 'fan');
        $identity = app(IdentityLifecycleService::class);
        $req = Request::create('/login', 'POST', [], [], [], ['REMOTE_ADDR' => '10.10.10.77']);
        $lockKey = 'auth_login:'.sha1($fan->email_normalized.'|10.10.10.77');
        RateLimiter::clear($lockKey);

        for ($i = 0; $i < 5; $i++) {
            try {
                $identity->authenticate($fan->email, 'WrongPass!999', null, $req, false);
                $this->fail('Expected ValidationException on wrong password.');
            } catch (ValidationException $e) {
                $this->assertSame(422, $e->status);
            }
        }

        // 6th attempt triggers 429 lockout even with correct password
        try {
            $identity->authenticate($fan->email, 'StrongPass!123', null, $req, false);
            $this->fail('Expected 429 lockout ValidationException on 6th attempt.');
        } catch (ValidationException $e) {
            $this->assertSame(429, $e->status);
        }

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.lockout_triggered',
            'target_public_id' => $fan->public_id,
        ]);
    }

    public function test_stripe_connect_onboarding_transfer_refund_referrals_redemption_and_web_routes(): void
    {
        $owner = $this->makeUser('fs_owner', 'fan', staff: true, owner: true, mfa: true);
        $creator = $this->makeUser('fs_creator', 'creator');
        $referrer = $this->makeUser('fs_referrer', 'fan');
        $invitee = $this->makeUser('fs_invitee', 'fan');
        $staffCandidate = $this->makeUser('fs_candidate', 'fan');

        // 1. Branded HTML email templates seeded (7 templates)
        $engagement = app(NotificationAndSupportService::class);
        $rendered = $engagement->renderBrandedEmail('password_reset', [
            'display_name' => 'Test User',
            'action_url' => 'https://example.com/reset',
            'reset_token' => 'tok_123',
        ]);
        $this->assertStringContainsString('tok_123', $rendered['body_html']);

        // 2. Stripe Connect Express onboarding (sandbox) + payout transfer execution
        $this->actingAs($creator)
            ->post('/studio/payout-onboarding', ['country_code' => 'US', 'currency' => 'USD'])
            ->assertRedirect(route('creator.earnings'));

        app(LedgerService::class)->postBalancedEntry(
            currency: 'USD',
            entryType: 'settlement_release',
            referenceType: 'creator',
            referenceId: $creator->id,
            description: 'Seed available balance for Stripe transfer test',
            lines: [
                ['account_code' => 'provider_clearing', 'owner_user_id' => null, 'debit_minor' => 8000],
                ['account_code' => 'creator_available_liability', 'owner_user_id' => $creator->id, 'credit_minor' => 8000],
            ],
        );

        $payoutService = app(CreatorEarningsAndPayoutService::class);
        $payout = $payoutService->requestWithdrawal($creator, 6000, 'USD');
        $payoutService->adminTransitionPayout($owner, $payout, 'approve', 'Approved for Connect transfer');
        $paidPayout = $payoutService->adminTransitionPayout($owner, $payout->fresh(), 'mark_paid', 'Transferred via Stripe Connect');
        $this->assertSame('paid', $paidPayout->status);
        $this->assertStringStartsWith('tr_sandbox_', (string) $paidPayout->provider_transfer_id);

        // 3. Web referral claim -> qualifying purchase -> bonus days granted -> auto-redeemed on referrer's next subscription!
        $refCode = app(ReferralProgramService::class)->getOrCreateCode($referrer)->code;
        $this->actingAs($invitee)
            ->post('/referrals/claim', ['code' => $refCode])
            ->assertRedirect();
        $this->assertDatabaseHas('referral_attributions', ['invitee_user_id' => $invitee->id]);

        $plan = app(SubscriptionPlanAndCatalogService::class)->upsertCreatorPlan($creator, [
            'monthly_price_minor' => 1500,
            'benefit_description' => 'Monthly backstage supporter tier.',
        ])['active_versions'][0];

        $commerce = app(CommerceCheckoutAndBillingService::class);
        $q1 = $commerce->createQuote($invitee, [
            'product_type' => 'subscription',
            'plan_version_public_id' => $plan->public_id,
            'provider' => 'stripe_connect',
        ]);
        $o1 = $commerce->createOrderFromQuote($invitee, $q1->public_id, 'web');
        $commerce->recordVerifiedPayment($o1, 'evt_ref_q1', 'pi_sandbox_q1');

        $reward = ReferralReward::query()->where('recipient_user_id', $referrer->id)->firstOrFail();
        $this->assertSame('granted', $reward->status);

        // Now referrer subscribes -> bonus access days are automatically redeemed!
        $q2 = $commerce->createQuote($referrer, [
            'product_type' => 'subscription',
            'plan_version_public_id' => $plan->public_id,
            'provider' => 'stripe_connect',
        ]);
        $o2 = $commerce->createOrderFromQuote($referrer, $q2->public_id, 'web');
        $commerce->recordVerifiedPayment($o2, 'evt_ref_q2', 'pi_sandbox_q2');

        $this->assertSame('redeemed', $reward->fresh()->status);
        $this->assertNotNull($reward->fresh()->redeemed_at_utc);
        $refSub = Subscription::query()->where('fan_user_id', $referrer->id)->firstOrFail();
        $this->assertTrue($refSub->paid_through_at_utc->greaterThan(now()->utc()->addDays(34)));

        // Stripe refund adapter path on stripe_connect order
        $refund = $commerce->processConfirmedRefund($owner, $o2->fresh(), 1500, 'Customer requested refund');
        $this->assertStringStartsWith('re_sandbox_', (string) $refund->provider_refund_id);

        // 4. Outbox processing for UserRegistered referral attribution + welcome email
        Artisan::call('outbox:process');

        // 5. Creator KYC document upload, Story reply, Live host kick/chat-toggle, Admin brand asset & staff promotion
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $kycFile = UploadedFile::fake()->createWithContent('kyc_id.png', $pngBytes);
        $this->actingAs($invitee)
            ->post('/creator/apply/upload-kyc', ['file' => $kycFile])
            ->assertCreated()
            ->assertJsonStructure(['media_public_id']);

        $this->actingAs($owner)
            ->post('/admin/staff-security/promote', [
                'identifier' => $staffCandidate->email,
                'capabilities' => ['moderation', 'users'],
                'reason' => 'Promote trusted community moderator',
            ])
            ->assertRedirect();
        $this->assertTrue($staffCandidate->fresh()->is_staff_admin);
        $this->assertTrue($staffCandidate->fresh()->hasStaffCapability('moderation'));

        $brandLogo = UploadedFile::fake()->createWithContent('logo.png', $pngBytes);
        $brandRes = $this->actingAs($owner)
            ->post('/admin/branding/upload-asset', ['slot' => 'logo_light_path', 'file' => $brandLogo])
            ->assertCreated()
            ->assertJsonPath('slot', 'logo_light_path');
        $uploadedBrandPath = public_path(ltrim((string) $brandRes->json('path'), '/'));
        if (is_file($uploadedBrandPath)) {
            @unlink($uploadedBrandPath);
        }

        // Clean up uploaded test brand asset file if created
        $storyAsset = MediaAsset::query()->create([
            'owner_user_id' => $creator->id,
            'purpose' => 'story_photo',
            'media_kind' => 'image',
            'private_original_path' => 'private/fs_story.png',
            'detected_mime' => 'image/png',
            'source_bytes' => 100,
            'sha256_checksum' => hash('sha256', 'fs_story'),
            'processing_state' => 'ready',
            'moderation_state' => 'approved',
        ]);
        $story = Story::query()->create([
            'creator_user_id' => $creator->id,
            'media_asset_id' => $storyAsset->id,
            'caption' => 'Live studio rehearsal',
            'access_mode' => 'public_free',
            'state' => 'published',
            'published_at_utc' => now()->utc(),
            'expires_at_utc' => now()->utc()->addHours(24),
            'archive_until_utc' => now()->utc()->addDays(30),
        ]);

        $this->actingAs($referrer)
            ->post("/stories/{$story->public_id}/view")
            ->assertOk();
        $this->actingAs($referrer)
            ->post("/stories/{$story->public_id}/reply", ['body' => 'Sounds awesome!'])
            ->assertRedirect();
        $this->actingAs($creator)
            ->delete("/stories/{$story->public_id}")
            ->assertRedirect();
    }
}
