<?php

namespace App\Http\Controllers\Web;

use App\Domains\Engagement\Models\NotificationRecord;
use App\Domains\Engagement\Models\SupportTicket;
use App\Domains\Engagement\Services\NotificationAndSupportService;
use App\Domains\Messaging\Models\Conversation;
use App\Domains\Messaging\Models\Message;
use App\Domains\Messaging\Services\MessagingService;
use App\Domains\Realtime\Models\LiveSession;
use App\Domains\Realtime\Services\AgoraRtcService;
use App\Domains\Referral\Models\ReferralAttribution;
use App\Domains\Referral\Models\ReferralReward;
use App\Domains\Referral\Services\ReferralProgramService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CommunicationWebController extends Controller
{
    public function __construct(
        private readonly MessagingService $messaging,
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

        if ($activeConv !== null) {
            $this->messaging->markConversationRead($user, $activeConv);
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
                    'counterparty_name' => $other?->display_name ?? 'User',
                    'counterparty_username' => $other?->username ?? 'user',
                    'unread_count' => $c->fan_user_id === $user->id ? $c->fan_unread_count : $c->creator_unread_count,
                    'is_locked_by_moderation' => $c->is_locked_by_moderation,
                ];
            })->values(),
            'activeConversationPublicId' => $activeConv?->public_id,
            'messages' => $messages,
        ]);
    }

    public function sendWebMessage(Request $request, string $conversationPublicId): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'is_locked' => ['nullable', 'boolean'],
            'unlock_price_minor' => ['nullable', 'integer', 'min:100'],
        ]);

        $conversation = Conversation::query()->where('public_id', $conversationPublicId)->firstOrFail();
        $this->messaging->sendMessage($request->user(), $conversation, $data);

        return redirect()->route('app.messages', ['c' => $conversation->public_id])->with('success', 'Message sent.');
    }

    public function liveDirectory(Request $request): Response
    {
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
            ]);

        return Inertia::render('Workspace/Live', [
            'liveSessions' => $sessions,
            'canGoLive' => $request->user()->isApprovedCreator(),
        ]);
    }

    public function startWebLive(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'access_mode' => ['required', 'string', 'in:public,followers,subscribers'],
        ]);

        $this->rtc->startLiveSession($request->user(), $data['title'], $data['access_mode']);

        return redirect()->route('app.live')->with('success', 'Live session started.');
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
                ->get(['public_id', 'reward_type', 'reward_value', 'status', 'granted_at_utc']),
        ]);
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
        $tickets = SupportTicket::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get(['public_id', 'category', 'subject', 'status', 'priority', 'created_at']);

        return Inertia::render('Workspace/Support', [
            'tickets' => $tickets,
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
}
