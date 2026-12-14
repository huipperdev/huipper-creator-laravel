<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Engagement\Models\CmsPage;
use App\Domains\Engagement\Models\NotificationRecord;
use App\Domains\Engagement\Models\SupportTicket;
use App\Domains\Engagement\Services\NotificationAndSupportService;
use App\Domains\Messaging\Models\Conversation;
use App\Domains\Messaging\Models\Message;
use App\Domains\Messaging\Services\MessagingService;
use App\Domains\Realtime\Models\CallSession;
use App\Domains\Realtime\Models\LiveSession;
use App\Domains\Realtime\Services\AgoraRtcService;
use App\Domains\Referral\Models\ReferralAttribution;
use App\Domains\Referral\Models\ReferralReward;
use App\Domains\Referral\Services\ReferralProgramService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CommunicationAndGrowthApiController extends Controller
{
    public function __construct(
        private readonly MessagingService $messaging,
        private readonly AgoraRtcService $rtc,
        private readonly ReferralProgramService $referrals,
        private readonly NotificationAndSupportService $engagement,
        private readonly CommerceCheckoutAndBillingService $commerce,
    ) {}

    // ------------------------------------------------------------------
    // 1. Messaging (PRD Section 16)
    // ------------------------------------------------------------------

    public function conversations(Request $request): JsonResponse
    {
        $user = $request->user();
        $rows = Conversation::query()
            ->with(['fan:id,public_id,username,display_name', 'creator:id,public_id,username,display_name'])
            ->where(function ($q) use ($user): void {
                $q->where('fan_user_id', $user->id)->orWhere('creator_user_id', $user->id);
            })
            ->orderByDesc('last_message_at_utc')
            ->limit(50)
            ->get()
            ->map(function (Conversation $c) use ($user): array {
                $other = $c->fan_user_id === $user->id ? $c->creator : $c->fan;

                return [
                    'public_id' => $c->public_id,
                    'counterparty' => [
                        'public_id' => $other?->public_id,
                        'username' => $other?->username,
                        'display_name' => $other?->display_name,
                    ],
                    'unread_count' => $c->fan_user_id === $user->id ? $c->fan_unread_count : $c->creator_unread_count,
                    'is_locked_by_moderation' => $c->is_locked_by_moderation,
                    'last_message_at_utc' => $c->last_message_at_utc?->utc()->toIso8601String(),
                ];
            })
            ->values();

        return ApiResponse::success(['conversations' => $rows]);
    }

    public function openConversation(Request $request): JsonResponse
    {
        $data = $request->validate(['counterparty_public_id' => ['required', 'string', 'size:26']]);
        $counterparty = User::query()->where('public_id', $data['counterparty_public_id'])->firstOrFail();
        $conversation = $this->messaging->openOrGetConversation($request->user(), $counterparty);

        return ApiResponse::success(['conversation_public_id' => $conversation->public_id], 201);
    }

    public function conversationMessages(Request $request, string $conversationPublicId): JsonResponse
    {
        $user = $request->user();
        $conversation = Conversation::query()->where('public_id', $conversationPublicId)->firstOrFail();
        if (! $conversation->involves($user)) {
            return ApiResponse::error('FORBIDDEN', 'Not a participant in this conversation.', 403);
        }

        $messages = Message::query()
            ->with('sender:id,public_id,username')
            ->where('conversation_id', $conversation->id)
            ->where('delivery_status', '!=', 'pending_payment')
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->map(fn (Message $m): array => $this->messaging->serializeMessageForViewer($m, $user))
            ->values();

        return ApiResponse::success([
            'conversation_public_id' => $conversation->public_id,
            'is_locked_by_moderation' => $conversation->is_locked_by_moderation,
            'messages' => $messages,
        ]);
    }

    public function sendMessage(Request $request, string $conversationPublicId): JsonResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:2000'],
            'client_message_uuid' => ['nullable', 'uuid'],
            'is_locked' => ['nullable', 'boolean'],
            'unlock_price_minor' => ['nullable', 'integer', 'min:100', 'max:100000'],
            'media_public_ids' => ['nullable', 'array', 'max:5'],
            'media_public_ids.*' => ['string'],
        ]);

        $conversation = Conversation::query()->where('public_id', $conversationPublicId)->firstOrFail();
        $message = $this->messaging->sendMessage($request->user(), $conversation, $data);

        return ApiResponse::success([
            'message' => $this->messaging->serializeMessageForViewer($message->loadMissing('sender'), $request->user()),
        ], 201);
    }

    public function sendTypingIndicator(Request $request, string $conversationPublicId): JsonResponse
    {
        $conversation = Conversation::query()->where('public_id', $conversationPublicId)->firstOrFail();
        $this->messaging->sendTypingIndicator($request->user(), $conversation);

        return ApiResponse::success(['typing' => true]);
    }

    public function replyToStory(Request $request, string $storyPublicId): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:1000']]);
        $story = \App\Domains\Content\Models\Story::query()->where('public_id', $storyPublicId)->firstOrFail();
        $res = $this->messaging->replyToStory($request->user(), $story, $data['body']);

        if ($res['mode'] === 'payment_required') {
            return ApiResponse::success([
                'payment_required' => true,
                'conversation_public_id' => $res['conversation_public_id'],
                'price_minor' => $res['price_minor'],
                'currency' => $res['currency'],
            ], 200);
        }

        return ApiResponse::success([
            'payment_required' => false,
            'conversation_public_id' => $res['conversation_public_id'],
            'message' => $this->messaging->serializeMessageForViewer($res['message']->loadMissing('sender'), $request->user()),
        ], 201);
    }

    public function markConversationRead(Request $request, string $conversationPublicId): JsonResponse
    {
        $conversation = Conversation::query()->where('public_id', $conversationPublicId)->firstOrFail();
        $this->messaging->markConversationRead($request->user(), $conversation);

        return ApiResponse::success(['read' => true]);
    }

    public function checkoutLockedMessageUnlock(Request $request, string $messagePublicId): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['nullable', 'string', 'in:sandbox_web,stripe_connect,apple_app_store,google_play'],
            'auto_settle_sandbox' => ['nullable', 'boolean'],
        ]);
        $message = Message::query()->where('public_id', $messagePublicId)->firstOrFail();
        $provider = $data['provider'] ?? 'sandbox_web';
        $channel = $provider === 'google_play' ? 'android' : ($provider === 'apple_app_store' ? 'ios' : 'web');
        $res = $this->messaging->createLockedMessageUnlockCheckout($request->user(), $message, $provider, $channel);

        $isSandboxProvider = $provider === 'sandbox_web'
            || (\App\Domains\Operations\Models\IntegrationConfig::query()->where('provider_key', $provider)->value('environment') ?? 'sandbox') !== 'production';
        $fulfilled = false;

        if (($data['auto_settle_sandbox'] ?? false) && $isSandboxProvider) {
            $paid = $this->commerce->recordVerifiedPayment($res['order'], 'evt_msg_'.Str::random(12), 'tx_msg_'.Str::random(12));
            $this->messaging->fulfillPaidMessageOrder($paid);
            $fulfilled = true;
        }

        return ApiResponse::success([
            'order_public_id' => $res['order']->public_id,
            'gross_amount_minor' => $res['order']->gross_amount_minor,
            'currency' => $res['order']->currency,
            'fulfilled' => $fulfilled,
        ], 201);
    }

    public function checkoutPaidFanMessage(Request $request, string $conversationPublicId): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'client_message_uuid' => ['nullable', 'uuid'],
            'non_guaranteed_reply_acknowledged' => ['required', 'boolean'],
            'provider' => ['nullable', 'string', 'in:sandbox_web,stripe_connect,apple_app_store,google_play'],
            'auto_settle_sandbox' => ['nullable', 'boolean'],
        ]);

        $conversation = Conversation::query()->where('public_id', $conversationPublicId)->firstOrFail();
        $provider = $data['provider'] ?? 'sandbox_web';
        $channel = $provider === 'google_play' ? 'android' : ($provider === 'apple_app_store' ? 'ios' : 'web');
        $res = $this->messaging->createPaidFanMessageCheckout($request->user(), $conversation, $data, $provider, $channel);

        $isSandboxProvider = $provider === 'sandbox_web'
            || (\App\Domains\Operations\Models\IntegrationConfig::query()->where('provider_key', $provider)->value('environment') ?? 'sandbox') !== 'production';
        $fulfilled = false;

        if (($data['auto_settle_sandbox'] ?? false) && $isSandboxProvider) {
            $paid = $this->commerce->recordVerifiedPayment($res['order'], 'evt_ps_'.Str::random(12), 'tx_ps_'.Str::random(12));
            $this->messaging->fulfillPaidMessageOrder($paid);
            $fulfilled = true;
        }

        return ApiResponse::success([
            'order_public_id' => $res['order']->public_id,
            'message_public_id' => $res['message']->public_id,
            'gross_amount_minor' => $res['order']->gross_amount_minor,
            'currency' => $res['order']->currency,
            'fulfilled' => $fulfilled,
        ], 201);
    }

    // ------------------------------------------------------------------
    // 2. Agora Live Streaming & Free 1:1 Calls (PRD Section 17)
    // ------------------------------------------------------------------

    public function activeLiveSessions(): JsonResponse
    {
        $sessions = LiveSession::query()
            ->with('creator:id,public_id,username,display_name')
            ->whereIn('status', ['live', 'reconnecting'])
            ->orderByDesc('started_at_utc')
            ->limit(30)
            ->get()
            ->map(fn (LiveSession $s): array => [
                'public_id' => $s->public_id,
                'title' => $s->title,
                'access_mode' => $s->access_mode,
                'status' => $s->status,
                'viewer_count_current' => $s->viewer_count_current,
                'creator' => [
                    'public_id' => $s->creator?->public_id,
                    'username' => $s->creator?->username,
                    'display_name' => $s->creator?->display_name,
                ],
                'started_at_utc' => $s->started_at_utc?->utc()->toIso8601String(),
            ])
            ->values();

        return ApiResponse::success(['live_sessions' => $sessions]);
    }

    public function startLive(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'access_mode' => ['nullable', 'string', 'in:public,followers,subscribers'],
        ]);

        $res = $this->rtc->startLiveSession($request->user(), $data['title'], $data['access_mode'] ?? 'public');

        return ApiResponse::success([
            'live_public_id' => $res['session']->public_id,
            'status' => $res['session']->status,
            'rtc' => $res['rtc'],
        ], 201);
    }

    public function joinLive(Request $request, string $livePublicId): JsonResponse
    {
        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $res = $this->rtc->joinLiveSession($request->user(), $session);

        return ApiResponse::success([
            'live_public_id' => $res['session']->public_id,
            'status' => $res['session']->status,
            'viewer_count_current' => $res['session']->viewer_count_current,
            'rtc' => $res['rtc'],
        ]);
    }

    public function postLiveChat(Request $request, string $livePublicId): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:500']]);
        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $chat = $this->rtc->postLiveChatMessage($request->user(), $session, $data['body']);

        return ApiResponse::success(['chat_message' => $chat], 201);
    }

    public function endLive(Request $request, string $livePublicId): JsonResponse
    {
        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $ended = $this->rtc->endLiveSession($request->user(), $session);

        return ApiResponse::success(['live_public_id' => $ended->public_id, 'status' => $ended->status]);
    }

    public function renewLiveToken(Request $request, string $livePublicId): JsonResponse
    {
        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $res = $this->rtc->renewLiveToken($request->user(), $session);

        return ApiResponse::success([
            'live_public_id' => $res['session']->public_id,
            'status' => $res['session']->status,
            'rtc' => $res['rtc'],
        ]);
    }

    public function markLiveReconnecting(Request $request, string $livePublicId): JsonResponse
    {
        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $updated = $this->rtc->markHostReconnecting($request->user(), $session);

        return ApiResponse::success([
            'live_public_id' => $updated->public_id,
            'status' => $updated->status,
            'reconnect_deadline_utc' => $updated->reconnect_deadline_utc?->utc()->toIso8601String(),
        ]);
    }

    public function markLiveReconnected(Request $request, string $livePublicId): JsonResponse
    {
        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $updated = $this->rtc->hostReconnected($request->user(), $session);

        return ApiResponse::success([
            'live_public_id' => $updated->public_id,
            'status' => $updated->status,
        ]);
    }

    public function kickLiveParticipant(Request $request, string $livePublicId): JsonResponse
    {
        $data = $request->validate([
            'target_public_id' => ['required', 'string', 'size:26'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);
        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $target = User::query()->where('public_id', $data['target_public_id'])->firstOrFail();
        $updated = $this->rtc->kickLiveParticipant($request->user(), $session, $target, $data['reason']);

        return ApiResponse::success([
            'live_public_id' => $updated->public_id,
            'viewer_count_current' => $updated->viewer_count_current,
            'kicked_user_public_id' => $target->public_id,
        ]);
    }

    public function toggleLiveChat(Request $request, string $livePublicId): JsonResponse
    {
        $data = $request->validate([
            'chat_disabled' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $updated = $this->rtc->setLiveChatDisabled($request->user(), $session, (bool) $data['chat_disabled'], $data['reason'] ?? null);

        return ApiResponse::success([
            'live_public_id' => $updated->public_id,
            'chat_disabled' => (bool) $updated->chat_disabled,
        ]);
    }

    public function callHistory(Request $request): JsonResponse
    {
        return ApiResponse::success([
            'calls' => $this->rtc->callHistoryForUser($request->user(), (int) $request->query('limit', 30)),
        ]);
    }

    public function renewCallToken(Request $request, string $callPublicId): JsonResponse
    {
        $call = CallSession::query()->where('public_id', $callPublicId)->firstOrFail();
        $res = $this->rtc->renewCallToken($request->user(), $call);

        return ApiResponse::success([
            'call_public_id' => $res['call']->public_id,
            'status' => $res['call']->status,
            'rtc' => $res['rtc'],
        ]);
    }

    public function initiateCall(Request $request, string $conversationPublicId): JsonResponse
    {
        $data = $request->validate(['call_type' => ['nullable', 'string', 'in:audio,video']]);
        $conversation = Conversation::query()->where('public_id', $conversationPublicId)->firstOrFail();
        $res = $this->rtc->initiateCall($request->user(), $conversation, $data['call_type'] ?? 'audio');

        return ApiResponse::success([
            'call_public_id' => $res['call']->public_id,
            'call_type' => $res['call']->call_type,
            'status' => $res['call']->status,
            'ring_expires_at_utc' => $res['call']->ring_expires_at_utc->utc()->toIso8601String(),
            'rtc' => $res['rtc'],
        ], 201);
    }

    public function acceptCall(Request $request, string $callPublicId): JsonResponse
    {
        $call = CallSession::query()->where('public_id', $callPublicId)->firstOrFail();
        $res = $this->rtc->acceptCall($request->user(), $call);

        return ApiResponse::success([
            'call_public_id' => $res['call']->public_id,
            'status' => $res['call']->status,
            'rtc' => $res['rtc'],
        ]);
    }

    public function declineCall(Request $request, string $callPublicId): JsonResponse
    {
        $call = CallSession::query()->where('public_id', $callPublicId)->firstOrFail();
        $updated = $this->rtc->declineCall($request->user(), $call);

        return ApiResponse::success(['call_public_id' => $updated->public_id, 'status' => $updated->status]);
    }

    public function endCall(Request $request, string $callPublicId): JsonResponse
    {
        $call = CallSession::query()->where('public_id', $callPublicId)->firstOrFail();
        $updated = $this->rtc->endCall($request->user(), $call);

        return ApiResponse::success([
            'call_public_id' => $updated->public_id,
            'status' => $updated->status,
            'duration_seconds' => $updated->duration_seconds,
        ]);
    }

    public function requestVideoUpgrade(Request $request, string $callPublicId): JsonResponse
    {
        $call = CallSession::query()->where('public_id', $callPublicId)->firstOrFail();
        $updated = $this->rtc->requestVideoUpgrade($request->user(), $call);

        return ApiResponse::success(['call_public_id' => $updated->public_id, 'video_upgrade_requested' => true]);
    }

    public function respondVideoUpgrade(Request $request, string $callPublicId): JsonResponse
    {
        $data = $request->validate(['accept' => ['required', 'boolean']]);
        $call = CallSession::query()->where('public_id', $callPublicId)->firstOrFail();
        $updated = $this->rtc->respondVideoUpgrade($request->user(), $call, (bool) $data['accept']);

        return ApiResponse::success(['call_public_id' => $updated->public_id, 'call_type' => $updated->call_type]);
    }

    // ------------------------------------------------------------------
    // 3. Referrals, Notifications, Support & CMS (PRD Sections 18–20)
    // ------------------------------------------------------------------

    public function referralDashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $code = $this->referrals->getOrCreateCode($user);
        $attributions = ReferralAttribution::query()
            ->where('referrer_user_id', $user->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (ReferralAttribution $a): array => [
                'public_id' => $a->public_id,
                'status' => $a->status,
                'attributed_at_utc' => $a->attributed_at_utc->utc()->toIso8601String(),
                'expires_at_utc' => $a->expires_at_utc->utc()->toIso8601String(),
            ]);

        $rewards = ReferralReward::query()
            ->where('recipient_user_id', $user->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (ReferralReward $r): array => [
                'public_id' => $r->public_id,
                'reward_type' => $r->reward_type,
                'reward_value' => $r->reward_value,
                'status' => $r->status,
                'granted_at_utc' => $r->granted_at_utc->utc()->toIso8601String(),
            ]);

        return ApiResponse::success([
            'referral_code' => $code->code,
            'attributions' => $attributions,
            'rewards' => $rewards,
        ]);
    }

    public function claimReferralCode(Request $request): JsonResponse
    {
        $data = $request->validate(['referral_code' => ['required', 'string', 'max:32']]);
        $attribution = $this->referrals->attributeInvitee($request->user(), $data['referral_code']);

        return ApiResponse::success([
            'attribution_public_id' => $attribution->public_id,
            'status' => $attribution->status,
            'expires_at_utc' => $attribution->expires_at_utc->utc()->toIso8601String(),
        ], 201);
    }

    public function notifications(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = NotificationRecord::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (NotificationRecord $n): array => [
                'public_id' => $n->public_id,
                'category' => $n->category,
                'title' => $n->title,
                'body' => $n->body,
                'action_url' => $n->action_url,
                'read_at_utc' => $n->read_at_utc?->utc()->toIso8601String(),
                'created_at_utc' => $n->created_at?->utc()->toIso8601String(),
            ]);

        return ApiResponse::success([
            'unread_count' => $this->engagement->unreadCount($user),
            'notifications' => $items,
        ]);
    }

    public function markNotificationRead(Request $request, string $notificationPublicId): JsonResponse
    {
        $record = NotificationRecord::query()->where('public_id', $notificationPublicId)->firstOrFail();
        $this->engagement->markNotificationRead($request->user(), $record);

        return ApiResponse::success(['unread_count' => $this->engagement->unreadCount($request->user())]);
    }

    public function markAllNotificationsRead(Request $request): JsonResponse
    {
        $this->engagement->markAllNotificationsRead($request->user());

        return ApiResponse::success(['unread_count' => 0]);
    }

    public function supportTickets(Request $request): JsonResponse
    {
        $tickets = SupportTicket::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (SupportTicket $t): array => [
                'public_id' => $t->public_id,
                'category' => $t->category,
                'subject' => $t->subject,
                'status' => $t->status,
                'priority' => $t->priority,
                'created_at_utc' => $t->created_at?->utc()->toIso8601String(),
            ]);

        return ApiResponse::success(['tickets' => $tickets]);
    }

    public function createSupportTicket(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', 'string', 'in:billing,account,messaging_refund,safety,technical,other'],
            'subject' => ['required', 'string', 'min:4', 'max:180'],
            'body' => ['required', 'string', 'min:8', 'max:4000'],
            'related_order_public_id' => ['nullable', 'string', 'size:26'],
        ]);

        $ticket = $this->engagement->createSupportTicket($request->user(), $data);

        return ApiResponse::success(['ticket_public_id' => $ticket->public_id, 'status' => $ticket->status], 201);
    }

    public function showSupportTicket(Request $request, string $ticketPublicId): JsonResponse
    {
        $ticket = SupportTicket::query()->where('public_id', $ticketPublicId)->firstOrFail();
        $this->engagement->assertCanAccessTicket($request->user(), $ticket);

        $replies = $ticket->replies()
            ->with('author:id,public_id,username,is_staff_admin')
            ->when(! $request->user()->is_staff_admin, fn ($q) => $q->where('is_internal_note', false))
            ->orderBy('id')
            ->get()
            ->map(fn ($r): array => [
                'public_id' => $r->public_id,
                'author_username' => $r->author?->username,
                'is_staff' => (bool) ($r->author?->is_staff_admin ?? false),
                'body' => $r->body,
                'created_at_utc' => $r->created_at?->utc()->toIso8601String(),
            ]);

        return ApiResponse::success([
            'ticket' => [
                'public_id' => $ticket->public_id,
                'category' => $ticket->category,
                'subject' => $ticket->subject,
                'status' => $ticket->status,
                'replies' => $replies,
            ],
        ]);
    }

    public function replySupportTicket(Request $request, string $ticketPublicId): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:4000']]);
        $ticket = SupportTicket::query()->where('public_id', $ticketPublicId)->firstOrFail();
        $reply = $this->engagement->replyToTicket($request->user(), $ticket, $data['body'], false);

        return ApiResponse::success(['reply_public_id' => $reply->public_id], 201);
    }

    public function cmsPage(string $slug): JsonResponse
    {
        $this->engagement->ensureDefaultCmsPages();
        $page = CmsPage::query()->where('slug', $slug)->where('status', 'published')->firstOrFail();

        return ApiResponse::success([
            'slug' => $page->slug,
            'title' => $page->title,
            'body_markdown' => $page->body_markdown,
            'version' => $page->version,
            'published_at_utc' => $page->published_at_utc?->utc()->toIso8601String(),
        ]);
    }
}
