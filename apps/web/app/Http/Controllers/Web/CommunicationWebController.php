<?php

namespace App\Http\Controllers\Web;

use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Creator\Models\CreatorProfile;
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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CommunicationWebController extends Controller
{
    public function __construct(
        private readonly MessagingService $messaging,
        private readonly CommerceCheckoutAndBillingService $commerce,
        private readonly AgoraRtcService $rtc,
        private readonly ReferralProgramService $referrals,
        private readonly NotificationAndSupportService $engagement,
    ) {}

    public function messages(Request $request): Response
    {
        $user = $request->user();
        $conversations = Conversation::query()
            ->with(['fan:id,public_id,username,display_name', 'creator:id,public_id,username,display_name'])
            ->where(fn ($q) => $q->where('fan_user_id', $user->id)->orWhere('creator_user_id', $user->id))
            ->orderByDesc('last_message_at_utc')
            ->limit(40)
            ->get();

        $activePublicId = (string) $request->query('c', $conversations->first()?->public_id ?? '');
        $activeConv = $conversations->firstWhere('public_id', $activePublicId);
        $messages = [];
        $isCreatorInActiveThread = false;
        $requiresPaidSend = false;
        $paidSendPriceMinor = null;
        $activeCall = null;

        if ($activeConv !== null) {
            $this->messaging->markConversationRead($user, $activeConv);
            $isCreatorInActiveThread = $activeConv->creator_user_id === $user->id;

            if (! $isCreatorInActiveThread) {
                $profile = CreatorProfile::query()->where('user_id', $activeConv->creator_user_id)->first();
                if ($profile !== null && ! $profile->allow_free_fan_messages && ($profile->paid_message_send_price_minor ?? 0) >= 100) {
                    $requiresPaidSend = true;
                    $paidSendPriceMinor = (int) $profile->paid_message_send_price_minor;
                }
            }

            CallSession::query()
                ->where('conversation_id', $activeConv->id)
                ->where('status', 'ringing')
                ->where('ring_expires_at_utc', '<', now()->utc())
                ->update(['status' => 'missed', 'ended_at_utc' => now()->utc()]);

            $call = CallSession::query()
                ->where('conversation_id', $activeConv->id)
                ->whereIn('status', ['ringing', 'active'])
                ->latest('id')
                ->first();

            if ($call !== null) {
                $canMintToken = $call->status === 'active' || $call->caller_user_id === $user->id;
                $activeCall = [
                    'public_id' => $call->public_id,
                    'call_type' => $call->call_type,
                    'status' => $call->status,
                    'is_callee' => $call->callee_user_id === $user->id,
                    'video_upgrade_pending' => $call->video_upgrade_requested_by !== null && $call->call_type === 'audio',
                    'video_upgrade_requested_by_other' => $call->video_upgrade_requested_by !== null
                        && $call->video_upgrade_requested_by !== $user->id
                        && $call->call_type === 'audio',
                    'rtc' => $canMintToken ? $this->rtc->issueRtcToken($call->agora_channel_name, $user, 'publisher') : null,
                ];
            }

            $messages = Message::query()
                ->with('sender:id,public_id,username')
                ->where('conversation_id', $activeConv->id)
                ->where('delivery_status', '!=', 'pending_payment')
                ->orderBy('id')
                ->limit(100)
                ->get()
                ->map(fn (Message $m): array => $this->messaging->serializeMessageForViewer($m, $user))
                ->all();
        }

        return Inertia::render('Workspace/Messages', [
            'conversations' => $conversations->map(function (Conversation $c) use ($user): array {
                $other = $c->fan_user_id === $user->id ? $c->creator : $c->fan;

                return [
                    'public_id' => $c->public_id,
                    'counterparty_public_id' => $other?->public_id ?? '',
                    'counterparty_name' => $other?->display_name ?? 'User',
                    'counterparty_username' => $other?->username ?? 'user',
                    'unread_count' => $c->fan_user_id === $user->id ? $c->fan_unread_count : $c->creator_unread_count,
                    'is_locked_by_moderation' => $c->is_locked_by_moderation,
                ];
            })->values(),
            'activeConversationPublicId' => $activeConv?->public_id,
            'isCreatorInActiveThread' => $isCreatorInActiveThread,
            'requiresPaidSend' => $requiresPaidSend,
            'paidSendPriceMinor' => $paidSendPriceMinor,
            'activeCall' => $activeCall,
            'messages' => $messages,
        ]);
    }

    public function openWebConversation(Request $request, string $creatorPublicId): RedirectResponse
    {
        $creator = User::query()->where('public_id', $creatorPublicId)->firstOrFail();
        $conversation = $this->messaging->openOrGetConversation($request->user(), $creator);

        return redirect()->route('app.messages', ['c' => $conversation->public_id]);
    }

    public function sendWebMessage(Request $request, string $conversationPublicId): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:2000'],
            'is_locked' => ['nullable', 'boolean'],
            'unlock_price_minor' => ['nullable', 'integer', 'min:100'],
            'media_public_ids' => ['nullable', 'array', 'max:4'],
            'media_public_ids.*' => ['string', 'size:26'],
        ]);

        $conversation = Conversation::query()->where('public_id', $conversationPublicId)->firstOrFail();
        $this->messaging->sendMessage($request->user(), $conversation, $data);

        return redirect()->route('app.messages', ['c' => $conversation->public_id])->with('success', 'Message sent.');
    }

    public function uploadWebMessageMedia(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,mp4,mov,webm', 'max:25600'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $file = $request->file('file');
        $bytes = (string) file_get_contents($file->getRealPath());
        $pipeline = app(\App\Domains\Content\Services\MediaPipelineService::class);

        $session = $pipeline->initiateSession($user, [
            'purpose' => 'message_media',
            'original_filename' => $file->getClientOriginalName(),
            'declared_mime' => $file->getMimeType() ?? $file->getClientMimeType(),
            'byte_size' => strlen($bytes),
            'sha256_checksum' => hash('sha256', $bytes),
        ]);
        $pipeline->writeChunk($user, $session, $bytes);
        $asset = $pipeline->finalizeSession($user, $session, null);

        return response()->json([
            'media_public_id' => $asset->public_id,
            'media_kind' => $asset->media_kind,
            'detected_mime' => $asset->detected_mime,
        ], 201);
    }

    public function sendWebTyping(Request $request, string $conversationPublicId): \Illuminate\Http\JsonResponse
    {
        $conversation = Conversation::query()->where('public_id', $conversationPublicId)->firstOrFail();
        $this->messaging->sendTypingIndicator($request->user(), $conversation);

        return response()->json(['ok' => true]);
    }

    public function replyWebStory(Request $request, string $storyPublicId): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:1000'],
        ]);

        $story = \App\Domains\Content\Models\Story::query()->where('public_id', $storyPublicId)->firstOrFail();
        $res = $this->messaging->replyToStory($request->user(), $story, $data['body']);

        return redirect()->route('app.messages', ['c' => $res['conversation_public_id']])
            ->with('success', $res['mode'] === 'payment_required' ? 'Paid send required for this creator — continue in Messages.' : 'Story reply delivered.');
    }

    public function unlockWebLockedMessage(Request $request, string $messagePublicId): RedirectResponse|\Symfony\Component\HttpFoundation\Response
    {
        $message = Message::query()->where('public_id', $messagePublicId)->firstOrFail();
        $conversation = $message->conversation()->firstOrFail();

        $stripeAdapter = app(\App\Domains\Commerce\Adapters\StripeConnectAdapter::class);
        $stripeCreds = $stripeAdapter->resolveCredentials();
        $useLiveStripe = $stripeCreds['mode'] === 'production' && ! empty($stripeCreds['secret_key']);

        $checkout = $this->messaging->createLockedMessageUnlockCheckout(
            $request->user(),
            $message,
            $useLiveStripe ? 'stripe_connect' : 'sandbox_web',
            'web',
        );

        if ($useLiveStripe) {
            $returnUrl = route('app.checkout.return', ['orderPublicId' => $checkout['order']->public_id]);
            $session = $stripeAdapter->createCheckoutSession(
                $checkout['order'],
                $returnUrl.'?state=success',
                $returnUrl.'?state=canceled',
            );

            return Inertia::location($session['checkout_url']);
        }

        $paidOrder = $this->commerce->recordVerifiedPayment(
            order: $checkout['order'],
            providerEventId: 'evt_web_msg_'.Str::ulid(),
            providerTransactionId: 'tx_web_msg_'.Str::ulid(),
        );
        $this->messaging->fulfillPaidMessageOrder($paidOrder);

        return redirect()->route('app.messages', ['c' => $conversation->public_id])->with('success', 'Locked message unlocked.');
    }

    public function paidSendWebMessage(Request $request, string $conversationPublicId): RedirectResponse|\Symfony\Component\HttpFoundation\Response
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'non_guaranteed_reply_acknowledged' => ['required', 'accepted'],
        ]);

        $conversation = Conversation::query()->where('public_id', $conversationPublicId)->firstOrFail();

        $stripeAdapter = app(\App\Domains\Commerce\Adapters\StripeConnectAdapter::class);
        $stripeCreds = $stripeAdapter->resolveCredentials();
        $useLiveStripe = $stripeCreds['mode'] === 'production' && ! empty($stripeCreds['secret_key']);

        $checkout = $this->messaging->createPaidFanMessageCheckout(
            fan: $request->user(),
            conversation: $conversation,
            payload: [
                'body' => $data['body'],
                'non_guaranteed_reply_acknowledged' => true,
            ],
            provider: $useLiveStripe ? 'stripe_connect' : 'sandbox_web',
            channel: 'web',
        );

        if ($useLiveStripe) {
            $returnUrl = route('app.checkout.return', ['orderPublicId' => $checkout['order']->public_id]);
            $session = $stripeAdapter->createCheckoutSession(
                $checkout['order'],
                $returnUrl.'?state=success',
                $returnUrl.'?state=canceled',
            );

            return Inertia::location($session['checkout_url']);
        }

        $paidOrder = $this->commerce->recordVerifiedPayment(
            order: $checkout['order'],
            providerEventId: 'evt_web_ps_'.Str::ulid(),
            providerTransactionId: 'tx_web_ps_'.Str::ulid(),
        );
        $link = $this->messaging->fulfillPaidMessageOrder($paidOrder);

        $flashMsg = $link->status === 'failed_compensated'
            ? 'Message could not be delivered and was automatically refunded.'
            : 'Paid message delivered.';

        return redirect()->route('app.messages', ['c' => $conversation->public_id])->with('success', $flashMsg);
    }

    public function initiateWebCall(Request $request, string $conversationPublicId): RedirectResponse
    {
        $data = $request->validate([
            'call_type' => ['required', 'string', 'in:audio,video'],
        ]);

        $conversation = Conversation::query()->where('public_id', $conversationPublicId)->firstOrFail();
        $this->rtc->initiateCall($request->user(), $conversation, $data['call_type']);

        return redirect()->route('app.messages', ['c' => $conversation->public_id])->with('success', 'Calling counterparty (30s ring window)...');
    }

    public function acceptWebCall(Request $request, string $callPublicId): RedirectResponse
    {
        $call = CallSession::query()->where('public_id', $callPublicId)->firstOrFail();
        $conversation = Conversation::query()->findOrFail($call->conversation_id);
        $this->rtc->acceptCall($request->user(), $call);

        return redirect()->route('app.messages', ['c' => $conversation->public_id])->with('success', 'Call connected.');
    }

    public function declineWebCall(Request $request, string $callPublicId): RedirectResponse
    {
        $call = CallSession::query()->where('public_id', $callPublicId)->firstOrFail();
        $conversation = Conversation::query()->findOrFail($call->conversation_id);
        $this->rtc->declineCall($request->user(), $call);

        return redirect()->route('app.messages', ['c' => $conversation->public_id])->with('success', 'Call declined.');
    }

    public function endWebCall(Request $request, string $callPublicId): RedirectResponse
    {
        $call = CallSession::query()->where('public_id', $callPublicId)->firstOrFail();
        $conversation = Conversation::query()->findOrFail($call->conversation_id);
        $this->rtc->endCall($request->user(), $call);

        return redirect()->route('app.messages', ['c' => $conversation->public_id])->with('success', 'Call ended.');
    }

    public function renewWebCallToken(Request $request, string $callPublicId): \Illuminate\Http\JsonResponse
    {
        $call = CallSession::query()->where('public_id', $callPublicId)->firstOrFail();
        $renewed = $this->rtc->renewCallToken($request->user(), $call);

        return response()->json(['rtc' => $renewed['rtc']]);
    }

    public function requestWebVideoUpgrade(Request $request, string $callPublicId): RedirectResponse
    {
        $call = CallSession::query()->where('public_id', $callPublicId)->firstOrFail();
        $conversation = Conversation::query()->findOrFail($call->conversation_id);
        $this->rtc->requestVideoUpgrade($request->user(), $call);

        return redirect()->route('app.messages', ['c' => $conversation->public_id])->with('success', 'Video upgrade requested.');
    }

    public function respondWebVideoUpgrade(Request $request, string $callPublicId): RedirectResponse
    {
        $data = $request->validate(['accept' => ['required', 'boolean']]);
        $call = CallSession::query()->where('public_id', $callPublicId)->firstOrFail();
        $conversation = Conversation::query()->findOrFail($call->conversation_id);
        $this->rtc->respondVideoUpgrade($request->user(), $call, (bool) $data['accept']);

        return redirect()->route('app.messages', ['c' => $conversation->public_id])
            ->with('success', $data['accept'] ? 'Upgraded call to video.' : 'Video upgrade declined.');
    }

    public function liveDirectory(Request $request): Response
    {
        $user = $request->user();
        $sessions = LiveSession::query()
            ->with('creator:id,public_id,username,display_name')
            ->whereIn('status', ['live', 'reconnecting'])
            ->orderByDesc('started_at_utc')
            ->get()
            ->map(fn (LiveSession $s): array => [
                'public_id' => $s->public_id,
                'title' => $s->title,
                'access_mode' => $s->access_mode,
                'status' => $s->status,
                'viewer_count_current' => $s->viewer_count_current,
                'creator_username' => $s->creator?->username ?? 'creator',
                'creator_name' => $s->creator?->display_name ?? 'Creator',
                'is_host' => $s->creator_user_id === $user->id,
            ]);

        $activeStage = null;
        $stagePublicId = (string) $request->query('stage', '');
        if ($stagePublicId !== '') {
            $stageSession = LiveSession::query()
                ->where('public_id', $stagePublicId)
                ->whereIn('status', ['live', 'reconnecting'])
                ->first();

            if ($stageSession !== null) {
                try {
                    $joined = $this->rtc->joinLiveSession($user, $stageSession);
                    $chatMessages = DB::table('live_chat_messages')
                        ->join('users', 'users.id', '=', 'live_chat_messages.user_id')
                        ->where('live_chat_messages.live_session_id', $stageSession->id)
                        ->where('live_chat_messages.is_deleted', false)
                        ->orderByDesc('live_chat_messages.id')
                        ->limit(50)
                        ->get([
                            'live_chat_messages.public_id',
                            'users.username',
                            'live_chat_messages.body',
                            'live_chat_messages.created_at',
                        ])
                        ->reverse()
                        ->values()
                        ->all();

                    $participants = DB::table('live_participants')
                        ->join('users', 'users.id', '=', 'live_participants.user_id')
                        ->where('live_participants.live_session_id', $stageSession->id)
                        ->whereNull('live_participants.left_at_utc')
                        ->whereNull('live_participants.kicked_at_utc')
                        ->orderBy('live_participants.id')
                        ->limit(50)
                        ->get([
                            'users.public_id',
                            'users.username',
                            'users.display_name',
                            'live_participants.role',
                        ])
                        ->all();

                    $activeStage = [
                        'public_id' => $stageSession->public_id,
                        'title' => $stageSession->title,
                        'status' => $stageSession->status,
                        'chat_disabled' => (bool) $stageSession->chat_disabled,
                        'scheduled_for_utc' => $stageSession->scheduled_for_utc?->toIso8601String(),
                        'is_host' => $stageSession->creator_user_id === $user->id,
                        'rtc' => $joined['rtc'],
                        'chat_messages' => $chatMessages,
                        'participants' => $participants,
                    ];
                } catch (AuthorizationException) {
                    $activeStage = null;
                }
            }
        }

        return Inertia::render('Workspace/Live', [
            'liveSessions' => $sessions,
            'canGoLive' => $user->isApprovedCreator(),
            'activeStage' => $activeStage,
        ]);
    }

    public function startWebLive(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'access_mode' => ['required', 'string', 'in:public,followers,subscribers'],
            'scheduled_for_utc' => ['nullable', 'date'],
        ]);

        $scheduled = ! empty($data['scheduled_for_utc']) ? \Carbon\Carbon::parse($data['scheduled_for_utc'])->utc() : null;
        $started = $this->rtc->startLiveSession($request->user(), $data['title'], $data['access_mode'], $scheduled);

        return redirect()->route('app.live', ['stage' => $started['session']->public_id])->with('success', 'Live session started.');
    }

    public function renewWebLiveToken(Request $request, string $livePublicId): \Illuminate\Http\JsonResponse
    {
        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $renewed = $this->rtc->renewLiveToken($request->user(), $session);

        return response()->json(['rtc' => $renewed['rtc']]);
    }

    public function markWebLiveReconnecting(Request $request, string $livePublicId): RedirectResponse
    {
        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $this->rtc->markHostReconnecting($request->user(), $session);

        return redirect()->route('app.live', ['stage' => $session->public_id])->with('success', 'Host marked reconnecting (60s grace window).');
    }

    public function markWebLiveReconnected(Request $request, string $livePublicId): RedirectResponse
    {
        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $this->rtc->hostReconnected($request->user(), $session);

        return redirect()->route('app.live', ['stage' => $session->public_id])->with('success', 'Host reconnected to live stream.');
    }

    public function kickWebLiveParticipant(Request $request, string $livePublicId): RedirectResponse
    {
        $data = $request->validate([
            'target_public_id' => ['required', 'string', 'size:26'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $target = User::query()->where('public_id', $data['target_public_id'])->firstOrFail();
        $this->rtc->kickLiveParticipant($request->user(), $session, $target, $data['reason'] ?? 'Removed by host');

        return redirect()->route('app.live', ['stage' => $session->public_id])->with('success', "Removed @{$target->username} from live stream.");
    }

    public function toggleWebLiveChat(Request $request, string $livePublicId): RedirectResponse
    {
        $data = $request->validate([
            'chat_disabled' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $this->rtc->setLiveChatDisabled($request->user(), $session, (bool) $data['chat_disabled'], $data['reason'] ?? null);

        return redirect()->route('app.live', ['stage' => $session->public_id])
            ->with('success', $data['chat_disabled'] ? 'Live chat disabled.' : 'Live chat enabled.');
    }

    public function joinWebLive(Request $request, string $livePublicId): RedirectResponse
    {
        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $this->rtc->joinLiveSession($request->user(), $session);

        return redirect()->route('app.live', ['stage' => $session->public_id]);
    }

    public function postWebLiveChat(Request $request, string $livePublicId): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:500'],
        ]);

        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $this->rtc->postLiveChatMessage($request->user(), $session, $data['body']);

        return redirect()->route('app.live', ['stage' => $session->public_id]);
    }

    public function endWebLive(Request $request, string $livePublicId): RedirectResponse
    {
        $session = LiveSession::query()->where('public_id', $livePublicId)->firstOrFail();
        $this->rtc->endLiveSession($request->user(), $session);

        return redirect()->route('app.live')->with('success', 'Live stream ended.');
    }

    public function referrals(Request $request): Response
    {
        $user = $request->user();
        $code = $this->referrals->getOrCreateCode($user);

        return Inertia::render('Workspace/Referrals', [
            'referralCode' => $code->code,
            'program' => [
                'name' => $code->program->name,
                'window_days' => $code->program->attribution_window_days,
                'reward_type' => $code->program->reward_type,
                'reward_value' => $code->program->reward_value,
            ],
            'attributions' => ReferralAttribution::query()
                ->where('referrer_user_id', $user->id)
                ->orderByDesc('id')
                ->limit(25)
                ->get(['public_id', 'status', 'attributed_at_utc', 'expires_at_utc']),
            'rewards' => ReferralReward::query()
                ->where('recipient_user_id', $user->id)
                ->orderByDesc('id')
                ->limit(25)
                ->get(['public_id', 'reward_type', 'reward_value', 'status', 'granted_at_utc', 'redeemed_at_utc']),
        ]);
    }

    public function claimWebReferralCode(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'min:4', 'max:32'],
        ]);

        $this->referrals->attributeInvitee(
            invitee: $request->user(),
            rawCode: $data['code'],
        );

        return back()->with('success', 'Referral code claimed successfully.');
    }

    public function notifications(Request $request): Response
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
                'is_read' => $n->read_at_utc !== null,
                'created_at_utc' => $n->created_at?->utc()->toIso8601String(),
            ]);

        return Inertia::render('Workspace/Notifications', [
            'unreadCount' => $this->engagement->unreadCount($user),
            'notifications' => $items,
        ]);
    }

    public function markAllWebNotificationsRead(Request $request): RedirectResponse
    {
        $this->engagement->markAllNotificationsRead($request->user());

        return back()->with('success', 'All notifications marked as read.');
    }

    public function support(Request $request): Response
    {
        $user = $request->user();
        $tickets = SupportTicket::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(function (SupportTicket $t): array {
                $replies = \App\Domains\Engagement\Models\SupportTicketReply::query()
                    ->with('author:id,username,is_staff_admin')
                    ->where('ticket_id', $t->id)
                    ->where('is_internal_note', false)
                    ->orderBy('id')
                    ->get()
                    ->map(fn ($r): array => [
                        'public_id' => $r->public_id,
                        'author_username' => $r->author?->username ?? 'support',
                        'is_staff' => (bool) ($r->author?->is_staff_admin ?? false),
                        'body' => $r->body,
                        'created_at_utc' => $r->created_at?->utc()->toIso8601String(),
                    ])
                    ->all();

                return [
                    'public_id' => $t->public_id,
                    'category' => $t->category,
                    'subject' => $t->subject,
                    'status' => $t->status,
                    'priority' => $t->priority,
                    'replies' => $replies,
                ];
            });

        $ownedPostIds = \App\Domains\Content\Models\Post::query()->where('creator_user_id', $user->id)->pluck('public_id')->all();
        $ownedStoryIds = \App\Domains\Content\Models\Story::query()->where('creator_user_id', $user->id)->pluck('public_id')->all();
        $ownedCommentIds = \App\Domains\Social\Models\Comment::query()->where('author_user_id', $user->id)->pluck('public_id')->all();
        $targetPublicIds = array_values(array_unique(array_merge([$user->public_id], $ownedPostIds, $ownedStoryIds, $ownedCommentIds)));

        $moderationActions = \App\Domains\ModerationSupport\Models\ModerationAction::query()
            ->whereIn('target_public_id', $targetPublicIds)
            ->whereIn('action_taken', ['quarantine', 'remove'])
            ->orderByDesc('id')
            ->limit(20)
            ->get(['public_id', 'target_type', 'target_public_id', 'action_taken', 'reason', 'created_at']);

        $appeals = \App\Domains\ModerationSupport\Models\ModerationAppeal::query()
            ->with('moderationAction:id,public_id,target_type,action_taken')
            ->where('appellant_user_id', $user->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn ($a): array => [
                'public_id' => $a->public_id,
                'action_public_id' => $a->moderationAction?->public_id,
                'target_type' => $a->moderationAction?->target_type ?? 'content',
                'status' => $a->status,
                'appeal_statement' => $a->appeal_statement,
                'decision_reason' => $a->decision_reason,
            ]);

        return Inertia::render('Workspace/Support', [
            'tickets' => $tickets,
            'moderationActions' => $moderationActions,
            'appeals' => $appeals,
        ]);
    }

    public function createWebSupportTicket(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', 'string', 'in:billing,account,messaging_refund,safety,technical,other'],
            'subject' => ['required', 'string', 'min:4', 'max:180'],
            'body' => ['required', 'string', 'min:8', 'max:4000'],
        ]);

        $this->engagement->createSupportTicket($request->user(), $data);

        return back()->with('success', 'Support ticket submitted.');
    }

    public function replyWebSupportTicket(Request $request, string $ticketPublicId): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:4000'],
        ]);

        $ticket = SupportTicket::query()->where('public_id', $ticketPublicId)->firstOrFail();
        $this->engagement->replyToTicket($request->user(), $ticket, $data['body'], false);

        return back()->with('success', 'Reply added to ticket.');
    }
}
