<?php

namespace Tests\Feature;

use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Configuration\Services\MobileAppConnectionService;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Engagement\Models\SupportTicket;
use App\Domains\Engagement\Services\NotificationAndSupportService;
use App\Domains\Ledger\Services\LedgerService;
use App\Domains\Messaging\Models\Message;
use App\Domains\Messaging\Services\MessagingService;
use App\Domains\Realtime\Services\AgoraRtcService;
use App\Domains\Referral\Models\ReferralAttribution;
use App\Domains\Referral\Models\ReferralReward;
use App\Domains\Referral\Services\ReferralProgramService;
use App\Domains\Social\Services\SocialGraphService;
use App\Domains\Subscription\Services\SubscriptionPlanAndCatalogService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CommunicationAndGrowthTest extends TestCase
{
    use RefreshDatabase;

    private function createActor(string $role, bool $isOwnerAdmin = false): User
    {
        $user = new User([
            'email' => strtolower(Str::random(10)).'@example.com',
            'username' => 'u'.strtolower(Str::random(8)),
            'display_name' => 'Test '.ucfirst($role),
            'password' => 'StrongPass!123',
            'primary_role' => $role === 'creator' ? 'creator' : 'fan',
            'account_state' => 'active',
            'creator_review_state' => $role === 'creator' ? 'approved' : 'not_applied',
            'email_verified_at' => now()->utc(),
        ]);
        $user->is_staff_admin = $isOwnerAdmin;
        $user->is_owner_admin = $isOwnerAdmin;
        $user->save();

        if ($role === 'creator') {
            CreatorProfile::query()->create([
                'user_id' => $user->id,
                'headline' => 'Creator Headline',
                'bio' => 'Creator bio',
                'allow_free_fan_messages' => true,
                'paid_message_send_price_minor' => 500,
                'paid_message_currency' => 'USD',
                'calls_enabled' => true,
                'calls_access_mode' => 'all_followers',
            ]);
        }

        return $user;
    }

    public function test_messaging_dedupe_locked_mode_a_and_int04_mode_b_compensation(): void
    {
        $admin = $this->createActor('fan', true);
        $creator = $this->createActor('creator');
        $fan = $this->createActor('fan');

        $messaging = app(MessagingService::class);
        $commerce = app(CommerceCheckoutAndBillingService::class);
        $ledger = app(LedgerService::class);

        $conv = $messaging->openOrGetConversation($fan, $creator);

        // 1. UUID deduplication
        $uuid = (string) Str::uuid();
        $m1 = $messaging->sendMessage($fan, $conv, ['body' => 'Hello creator!', 'client_message_uuid' => $uuid]);
        $m2 = $messaging->sendMessage($fan, $conv, ['body' => 'Hello creator!', 'client_message_uuid' => $uuid]);
        $this->assertSame($m1->id, $m2->id);
        $this->assertSame(1, $conv->fresh()->creator_unread_count);

        // 2. Mode A: Creator sends locked paid message; fan sees redacted body until paid unlock
        $lockedMsg = $messaging->sendMessage($creator, $conv, [
            'body' => 'Exclusive studio breakdown link',
            'is_locked' => true,
            'unlock_price_minor' => 700,
        ]);

        $beforeUnlock = $messaging->serializeMessageForViewer($lockedMsg->load('sender'), $fan);
        $this->assertFalse($beforeUnlock['is_unlocked']);
        $this->assertNull($beforeUnlock['body']);

        $unlockCheckout = $messaging->createLockedMessageUnlockCheckout($fan, $lockedMsg);
        $paidUnlock = $commerce->recordVerifiedPayment($unlockCheckout['order'], 'evt_unlock_1', 'tx_unlock_1');
        $messaging->fulfillPaidMessageOrder($paidUnlock, $admin);

        $afterUnlock = $messaging->serializeMessageForViewer($lockedMsg->load('sender'), $fan);
        $this->assertTrue($afterUnlock['is_unlocked']);
        $this->assertSame('Exclusive studio breakdown link', $afterUnlock['body']);

        // 3. Mode B: Fan pay-to-send requires explicit non-guaranteed reply acknowledgement
        CreatorProfile::query()->where('user_id', $creator->id)->update(['allow_free_fan_messages' => false]);

        try {
            $messaging->createPaidFanMessageCheckout($fan, $conv, [
                'body' => 'Priority question',
                'non_guaranteed_reply_acknowledged' => false,
            ]);
            $this->fail('Expected ValidationException when disclosure is not acknowledged.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $modeB = $messaging->createPaidFanMessageCheckout($fan, $conv, [
            'body' => 'Priority question',
            'non_guaranteed_reply_acknowledged' => true,
        ]);
        $paidModeB = $commerce->recordVerifiedPayment($modeB['order'], 'evt_modeb_1', 'tx_modeb_1');

        // INT-04: Creator blocks fan before delivery completes -> automatic compensation refund + support ticket!
        app(SocialGraphService::class)->blockUser($creator, $fan);
        $link = $messaging->fulfillPaidMessageOrder($paidModeB, $admin);

        $this->assertSame('failed_compensated', $link->status);
        $this->assertSame('failed_refunded', Message::query()->findOrFail($modeB['message']->id)->delivery_status);
        $this->assertSame('refunded', $paidModeB->fresh()->status);
        $this->assertTrue(
            SupportTicket::query()->where('related_order_public_id', $paidModeB->public_id)->exists()
        );
        $this->assertTrue($ledger->trialBalance('USD')['balanced']);
    }

    public function test_agora_live_streaming_int08_termination_and_free_1on1_calls(): void
    {
        $admin = $this->createActor('fan', true);
        $creator = $this->createActor('creator');
        $fan = $this->createActor('fan');

        $rtc = app(AgoraRtcService::class);
        $messaging = app(MessagingService::class);

        // 1. Live streaming + 60s host reconnect + INT-08 moderator termination
        $started = $rtc->startLiveSession($creator, 'Subscriber Q&A', 'subscribers');
        $session = $started['session'];
        $this->assertStringStartsWith('007', $started['rtc']['rtc_token']);

        // Unsubscribed fan is blocked from subscribers-only live
        try {
            $rtc->joinLiveSession($fan, $session);
            $this->fail('Expected AuthorizationException for unsubscribed fan.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // Host reconnect within 60s window
        $reconnecting = $rtc->markHostReconnecting($creator, $session);
        $this->assertSame('reconnecting', $reconnecting->status);
        $restored = $rtc->hostReconnected($creator, $reconnecting);
        $this->assertSame('live', $restored->status);

        // INT-08: Moderator terminates live session
        $terminated = $rtc->terminateLiveSessionByModerator($admin, $restored, 'Policy violation during live broadcast');
        $this->assertSame('terminated_by_moderator', $terminated->status);

        try {
            $rtc->joinLiveSession($creator, $terminated);
            $this->fail('Expected AuthorizationException joining terminated live session.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // 2. Free 1:1 Audio/Video Call + mutual consent video upgrade
        $conv = $messaging->openOrGetConversation($fan, $creator);
        $initiated = $rtc->initiateCall($fan, $conv, 'audio');
        $call = $initiated['call'];
        $this->assertSame('ringing', $call->status);

        $accepted = $rtc->acceptCall($creator, $call);
        $this->assertSame('active', $accepted['call']->status);

        $upgradeReq = $rtc->requestVideoUpgrade($fan, $accepted['call']);
        $upgraded = $rtc->respondVideoUpgrade($creator, $upgradeReq, true);
        $this->assertSame('video', $upgraded->call_type);
        $this->assertNotNull($upgraded->video_upgrade_accepted_at_utc);

        $ended = $rtc->endCall($fan, $upgraded);
        $this->assertSame('ended', $ended->status);
    }

    public function test_referrals_qualification_refund_reversal_support_idor_and_cms_email_safety(): void
    {
        $admin = $this->createActor('fan', true);
        $creator = $this->createActor('creator');
        $referrer = $this->createActor('fan');
        $invitee = $this->createActor('fan');
        $stranger = $this->createActor('fan');

        $referrals = app(ReferralProgramService::class);
        $plans = app(SubscriptionPlanAndCatalogService::class);
        $commerce = app(CommerceCheckoutAndBillingService::class);
        $engagement = app(NotificationAndSupportService::class);

        // 1. Referral code & self-referral block
        $code = $referrals->getOrCreateCode($referrer);

        try {
            $referrals->attributeInvitee($referrer, $code->code);
            $this->fail('Expected AuthorizationException on self-referral.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $attr = $referrals->attributeInvitee($invitee, $code->code);
        $this->assertSame('attributed', $attr->status);

        // 2. Qualifying purchase unlocks non-cash reward; refund reverses it!
        $planRes = $plans->upsertCreatorPlan($creator, ['monthly_price_minor' => 1200, 'currency' => 'USD']);
        $planVersion = $planRes['active_versions'][0];
        $quote = $commerce->createQuote($invitee, [
            'product_type' => 'subscription',
            'plan_version_public_id' => $planVersion->public_id,
            'provider' => 'sandbox_web',
        ]);
        $order = $commerce->createOrderFromQuote($invitee, $quote->public_id);
        $paid = $commerce->recordVerifiedPayment($order, 'evt_ref_1', 'tx_ref_1');

        $this->assertSame('rewarded', ReferralAttribution::query()->findOrFail($attr->id)->status);
        $this->assertSame('granted', ReferralReward::query()->where('attribution_id', $attr->id)->value('status'));

        $commerce->processConfirmedRefund($admin, $paid, $paid->gross_amount_minor, 'Invitee requested full refund');
        $this->assertSame('reversed', ReferralAttribution::query()->findOrFail($attr->id)->status);
        $this->assertSame('revoked', ReferralReward::query()->where('attribution_id', $attr->id)->value('status'));

        // 3. Branded email template escapes XSS payloads
        $rendered = $engagement->renderBrandedEmail('welcome_fan', [
            'display_name' => '<script>alert(1)</script>Alex',
        ]);
        $this->assertStringNotContainsString('<script>', $rendered['body_html']);
        $this->assertStringContainsString('&lt;script&gt;', $rendered['body_html']);

        // 4. Support ticket IDOR protection + API v1 endpoint check
        $ticket = $engagement->createSupportTicket($invitee, [
            'category' => 'billing',
            'subject' => 'Question about refund',
            'body' => 'Please check my refund timeline.',
        ]);

        try {
            $engagement->assertCanAccessTicket($stranger, $ticket);
            $this->fail('Expected AuthorizationException for IDOR access.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // 5. Versioned CMS publish + API v1 check
        $cms = $engagement->publishCmsRevision($admin, 'terms', 'Terms v2', 'Updated terms content.', 'Annual legal review');
        $this->assertGreaterThanOrEqual(1, $cms->version);

        $client = app(MobileAppConnectionService::class)->ensureDefaultLocalClient();
        $this->withHeader('X-Mobile-Client-Key', $client->client_key)
            ->getJson('/api/v1/cms/terms')
            ->assertOk()
            ->assertJsonPath('data.title', 'Terms v2');
    }
}
