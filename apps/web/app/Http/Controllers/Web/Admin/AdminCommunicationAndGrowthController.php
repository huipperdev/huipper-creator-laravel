<?php

namespace App\Http\Controllers\Web\Admin;

use App\Domains\Engagement\Models\CmsPage;
use App\Domains\Engagement\Models\SupportTicket;
use App\Domains\Engagement\Services\NotificationAndSupportService;
use App\Domains\Messaging\Models\Conversation;
use App\Domains\Messaging\Services\MessagingService;
use App\Domains\Realtime\Models\LiveSession;
use App\Domains\Realtime\Services\AgoraRtcService;
use App\Domains\Referral\Models\ReferralAttribution;
use App\Domains\Referral\Models\ReferralProgram;
use App\Domains\Referral\Services\ReferralProgramService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminCommunicationAndGrowthController extends Controller
{
    public function __construct(
        private readonly MessagingService $messaging,
        private readonly AgoraRtcService $rtc,
        private readonly ReferralProgramService $referrals,
        private readonly NotificationAndSupportService $engagement,
    ) {}

    public function communications(): Response
    {
        $liveSessions = LiveSession::query()
            ->with('creator:id,public_id,username')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (LiveSession $s): array => [
                'public_id' => $s->public_id,
                'title' => $s->title,
                'creator_username' => $s->creator?->username ?? 'creator',
                'access_mode' => $s->access_mode,
                'status' => $s->status,
                'viewer_count_current' => $s->viewer_count_current,
            ]);

        $conversations = Conversation::query()
            ->with(['fan:id,username', 'creator:id,username'])
            ->orderByDesc('last_message_at_utc')
            ->limit(30)
            ->get()
            ->map(fn (Conversation $c): array => [
                'public_id' => $c->public_id,
                'fan_username' => $c->fan?->username ?? 'fan',
                'creator_username' => $c->creator?->username ?? 'creator',
                'is_locked_by_moderation' => $c->is_locked_by_moderation,
            ]);

        return Inertia::render('Admin/Communications', [
            'liveSessions' => $liveSessions,
            'conversations' => $conversations,
        ]);
    }

    public function terminateLive(Request $request, LiveSession $session): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $this->rtc->terminateLiveSessionByModerator($request->user(), $session, $data['reason']);

        return back()->with('success', 'Live session terminated and participants disconnected.');
    }

    public function lockConversation(Request $request, Conversation $conversation): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $this->messaging->lockConversationByModerator($request->user(), $conversation, $data['reason']);

        return back()->with('success', 'Conversation locked by moderation.');
    }

    public function referrals(): Response
    {
        $program = $this->referrals->ensureDefaultProgram();
        $attributions = ReferralAttribution::query()
            ->with(['referrer:id,username', 'invitee:id,username'])
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->map(fn (ReferralAttribution $a): array => [
                'public_id' => $a->public_id,
                'referrer_username' => $a->referrer?->username ?? 'user',
                'invitee_username' => $a->invitee?->username ?? 'user',
                'status' => $a->status,
                'fraud_flags' => $a->fraud_flags ?? [],
            ]);

        return Inertia::render('Admin/Referrals', [
            'program' => [
                'public_id' => $program->public_id,
                'name' => $program->name,
                'status' => $program->status,
                'attribution_window_days' => $program->attribution_window_days,
                'reward_type' => $program->reward_type,
                'reward_value' => $program->reward_value,
            ],
            'attributions' => $attributions,
        ]);
    }

    public function toggleReferralProgram(Request $request, ReferralProgram $program): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:active,paused'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);
        $this->referrals->updateProgramStatus($request->user(), $program, $data['status'], $data['reason']);

        return back()->with('success', 'Referral program status updated.');
    }

    public function supportAndCms(): Response
    {
        $this->engagement->ensureDefaultCmsPages();
        $this->engagement->ensureDefaultEmailTemplates();

        $tickets = SupportTicket::query()
            ->with('user:id,username')
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->map(fn (SupportTicket $t): array => [
                'public_id' => $t->public_id,
                'username' => $t->user?->username ?? 'user',
                'category' => $t->category,
                'subject' => $t->subject,
                'status' => $t->status,
                'priority' => $t->priority,
            ]);

        $pages = CmsPage::query()->orderBy('slug')->get(['public_id', 'slug', 'title', 'body_markdown', 'version']);

        $emailTemplates = \App\Domains\Engagement\Models\EmailTemplate::query()
            ->orderBy('template_key')
            ->get()
            ->map(function ($tpl): array {
                $preview = $this->engagement->renderBrandedEmail($tpl->template_key, [
                    'display_name' => 'Alex Rivera',
                    'creator_username' => 'nabila_beats',
                    'amount_formatted' => '$9.99',
                    'order_public_id' => '01JEXAMPLEORDER',
                ]);

                return [
                    'template_key' => $tpl->template_key,
                    'subject' => $tpl->subject,
                    'body_html' => $tpl->body_html,
                    'body_text' => $tpl->body_text,
                    'preview_subject' => $preview['subject'],
                    'preview_html' => $preview['body_html'],
                ];
            });

        return Inertia::render('Admin/SupportCms', [
            'tickets' => $tickets,
            'cmsPages' => $pages,
            'emailTemplates' => $emailTemplates,
        ]);
    }

    public function updateEmailTemplate(Request $request, string $templateKey): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'min:3', 'max:200'],
            'body_html' => ['required', 'string', 'min:10'],
            'body_text' => ['required', 'string', 'min:10'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $this->engagement->updateEmailTemplate(
            admin: $request->user(),
            templateKey: $templateKey,
            subject: $data['subject'],
            bodyHtml: $data['body_html'],
            bodyText: $data['body_text'],
            reason: $data['reason'],
        );

        return back()->with('success', "Branded email template [{$templateKey}] updated.");
    }

    public function updateTicket(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:open,in_progress,waiting_on_user,resolved,closed'],
            'reply_body' => ['nullable', 'string', 'max:4000'],
            'is_internal_note' => ['nullable', 'boolean'],
        ]);

        if (! empty($data['reply_body'])) {
            $this->engagement->replyToTicket(
                $request->user(),
                $ticket,
                $data['reply_body'],
                (bool) ($data['is_internal_note'] ?? false),
            );
        }
        $this->engagement->updateTicketStatus($request->user(), $ticket, $data['status']);

        return back()->with('success', 'Support ticket updated.');
    }

    public function sendTestEmailTemplate(Request $request, string $templateKey): RedirectResponse
    {
        $data = $request->validate([
            'recipient_email' => ['nullable', 'email', 'max:190'],
        ]);

        $recipient = (string) ($data['recipient_email'] ?? $request->user()->email);
        $this->engagement->sendBrandedEmail($recipient, $templateKey, [
            'display_name' => $request->user()->display_name,
            'creator_username' => 'nabila_beats',
            'amount_formatted' => '$9.99',
            'order_public_id' => '01JTESTORDER0001',
            'payout_public_id' => '01JTESTPAYOUT001',
            'action_url' => url('/settings'),
            'action_label' => 'Open Settings',
            'message_body' => 'This is a test branded email notification.',
            'reset_token' => 'test_token_preview',
            'action_taken' => 'warning_issued',
            'reason' => 'Test moderation preview',
        ]);

        app(\App\Support\Audit\AuditLogger::class)->record(
            actor: $request->user(),
            action: 'settings.email_template_test_sent',
            targetType: 'email_template',
            targetPublicId: $templateKey,
            reason: "Test email dispatched to {$recipient}",
        );

        return back()->with('success', "Test email for [{$templateKey}] dispatched to {$recipient}.");
    }

    public function publishCmsPage(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'in:terms,privacy,community-rules,support,account-deletion'],
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'body_markdown' => ['required', 'string', 'min:10'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $this->engagement->publishCmsRevision($request->user(), $data['slug'], $data['title'], $data['body_markdown'], $data['reason']);

        return back()->with('success', 'CMS page revision published.');
    }
}
