<?php

namespace App\Domains\Engagement\Services;

use App\Domains\Configuration\Models\BrandConfiguration;
use App\Domains\Engagement\Models\CmsPage;
use App\Domains\Engagement\Models\EmailTemplate;
use App\Domains\Engagement\Models\NotificationRecord;
use App\Domains\Engagement\Models\SupportTicket;
use App\Domains\Engagement\Models\SupportTicketReply;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * PRD Sections 19 & 20: Cross-device Notifications, Branded Escaped Email Templates,
 * IDOR-protected Support Tickets, and Versioned CMS Policy Pages.
 */
final readonly class NotificationAndSupportService
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    public function unreadCount(User $user): int
    {
        return NotificationRecord::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at_utc')
            ->count();
    }

    public function markNotificationRead(User $user, NotificationRecord $notification): NotificationRecord
    {
        if ($notification->user_id !== $user->id) {
            throw new AuthorizationException('You cannot modify another user\'s notification.');
        }

        if ($notification->read_at_utc === null) {
            $notification->update(['read_at_utc' => now()->utc()]);
        }

        return $notification->fresh() ?? $notification;
    }

    public function markAllNotificationsRead(User $user): int
    {
        return NotificationRecord::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at_utc')
            ->update(['read_at_utc' => now()->utc()]);
    }

    public function ensureDefaultEmailTemplates(): void
    {
        $defaults = [
            [
                'template_key' => 'welcome_fan',
                'subject' => 'Welcome to {{app_name}}, {{display_name}}!',
                'body_html' => '<div style="font-family:sans-serif;border-top:4px solid {{primary_color}};padding:20px;"><h2>Welcome to {{app_name}}</h2><p>Hi {{display_name}}, your account is ready.</p></div>',
                'body_text' => 'Welcome to {{app_name}}, {{display_name}}! Your account is ready.',
            ],
            [
                'template_key' => 'subscription_receipt',
                'subject' => 'Your {{app_name}} subscription receipt ({{order_public_id}})',
                'body_html' => '<div style="font-family:sans-serif;border-top:4px solid {{primary_color}};padding:20px;"><h2>Subscription Active</h2><p>Hi {{display_name}}, your subscription to @{{creator_username}} is active ({{amount_formatted}}).</p></div>',
                'body_text' => 'Hi {{display_name}}, your subscription to @{{creator_username}} is active ({{amount_formatted}}). Order: {{order_public_id}}.',
            ],
            [
                'template_key' => 'email_verification',
                'subject' => 'Verify your {{app_name}} email address',
                'body_html' => '<div style="font-family:sans-serif;border-top:4px solid {{primary_color}};padding:20px;"><h2>Verify Your Email</h2><p>Hi {{display_name}}, confirm your email address to unlock all features:</p><p><a href="{{action_url}}" style="display:inline-block;padding:10px 18px;background:{{primary_color}};color:#ffffff;text-decoration:none;border-radius:6px;">Verify Email</a></p></div>',
                'body_text' => 'Hi {{display_name}}, verify your {{app_name}} email here: {{action_url}}',
            ],
            [
                'template_key' => 'password_reset',
                'subject' => 'Reset your {{app_name}} password',
                'body_html' => '<div style="font-family:sans-serif;border-top:4px solid {{primary_color}};padding:20px;"><h2>Password Reset Request</h2><p>Hi {{display_name}}, use the link or reset token below to reset your password (expires in 60 minutes):</p><p><a href="{{action_url}}" style="display:inline-block;padding:10px 18px;background:{{primary_color}};color:#ffffff;text-decoration:none;border-radius:6px;">Reset Password</a></p><p>Token: <code>{{reset_token}}</code></p></div>',
                'body_text' => 'Reset your {{app_name}} password: {{action_url}} (Token: {{reset_token}}). If you did not request this, ignore this email.',
            ],
            [
                'template_key' => 'email_change_notice',
                'subject' => 'Security alert: {{app_name}} email change requested',
                'body_html' => '<div style="font-family:sans-serif;border-top:4px solid {{primary_color}};padding:20px;"><h2>Email Change Notice</h2><p>Hi {{display_name}}, {{message_body}}</p><p><a href="{{action_url}}">{{action_label}}</a></p></div>',
                'body_text' => 'Hi {{display_name}}, {{message_body}} {{action_url}}',
            ],
            [
                'template_key' => 'payout_settled',
                'subject' => 'Your {{app_name}} payout has been sent ({{payout_public_id}})',
                'body_html' => '<div style="font-family:sans-serif;border-top:4px solid {{primary_color}};padding:20px;"><h2>Payout Settled</h2><p>Hi {{display_name}}, your payout {{payout_public_id}} ({{amount_formatted}}) has been settled.</p></div>',
                'body_text' => 'Hi {{display_name}}, your payout {{payout_public_id}} ({{amount_formatted}}) has been settled.',
            ],
            [
                'template_key' => 'moderation_action',
                'subject' => 'Important update regarding your {{app_name}} account',
                'body_html' => '<div style="font-family:sans-serif;border-top:4px solid {{primary_color}};padding:20px;"><h2>Moderation Notice</h2><p>Hi {{display_name}}, a moderation action ({{action_taken}}) was applied. Reason: {{reason}}</p><p>You may submit an appeal via Support Center.</p></div>',
                'body_text' => 'Hi {{display_name}}, moderation action ({{action_taken}}) was applied. Reason: {{reason}}. You may appeal in Support Center.',
            ],
        ];

        foreach ($defaults as $tpl) {
            EmailTemplate::query()->firstOrCreate(
                ['template_key' => $tpl['template_key']],
                $tpl
            );
        }
    }

    /**
     * Renders a branded email template with HTML-escaped dynamic placeholders (XSS-safe).
     *
     * @param  array<string, string>  $variables
     * @return array{subject: string, body_html: string, body_text: string}
     */
    public function renderBrandedEmail(string $templateKey, array $variables): array
    {
        $this->ensureDefaultEmailTemplates();
        $template = EmailTemplate::query()->where('template_key', $templateKey)->firstOrFail();

        $brand = BrandConfiguration::query()->where('status', 'published')->orderByDesc('version')->first();
        $merged = array_merge([
            'app_name' => $brand?->app_name ?? 'Huipper',
            'primary_color' => $brand?->primary_hex ?? '#4F46E5',
        ], $variables);

        $subject = $template->subject;
        $html = $template->body_html;
        $text = $template->body_text;

        foreach ($merged as $key => $val) {
            $token = '{{'.$key.'}}';
            $subject = str_replace($token, strip_tags($val), $subject);
            $html = str_replace($token, e($val), $html);
            $text = str_replace($token, strip_tags($val), $text);
        }

        return [
            'subject' => $subject,
            'body_html' => $html,
            'body_text' => $text,
        ];
    }

    /**
     * Renders and sends a real multipart HTML + plain-text branded transactional email.
     *
     * @param  array<string, string>  $variables
     */
    public function sendBrandedEmail(string $toEmail, string $templateKey, array $variables): void
    {
        try {
            $rendered = $this->renderBrandedEmail($templateKey, $variables);

            Mail::send([], [], function ($message) use ($toEmail, $rendered): void {
                $message->to($toEmail)
                    ->subject($rendered['subject'])
                    ->html($rendered['body_html'])
                    ->text($rendered['body_text']);
            });
        } catch (\Throwable $e) {
            Log::warning('Branded email delivery failed', [
                'template_key' => $templateKey,
                'recipient' => $toEmail,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function updateEmailTemplate(
        User $admin,
        string $templateKey,
        string $subject,
        string $bodyHtml,
        string $bodyText,
        string $reason,
    ): EmailTemplate {
        if (! $admin->hasStaffCapability('settings')) {
            throw new AuthorizationException('Settings capability required to update email templates.');
        }

        $this->ensureDefaultEmailTemplates();
        $template = EmailTemplate::query()->where('template_key', $templateKey)->firstOrFail();

        $template->update([
            'subject' => trim($subject),
            'body_html' => trim($bodyHtml),
            'body_text' => trim($bodyText),
        ]);

        $this->auditLogger->record(
            actor: $admin,
            action: 'settings.email_template_updated',
            targetType: 'email_template',
            targetPublicId: $templateKey,
            reason: $reason,
            afterState: ['subject' => $template->subject],
        );

        return $template->fresh() ?? $template;
    }

    /**
     * @param  array{category: string, subject: string, body: string, priority?: string, related_order_public_id?: string|null}  $input
     */
    public function createSupportTicket(User $user, array $input): SupportTicket
    {
        return DB::transaction(function () use ($user, $input): SupportTicket {
            $ticket = SupportTicket::query()->create([
                'user_id' => $user->id,
                'category' => $input['category'],
                'subject' => trim($input['subject']),
                'status' => 'open',
                'priority' => $input['priority'] ?? 'normal',
                'related_order_public_id' => $input['related_order_public_id'] ?? null,
            ]);

            SupportTicketReply::query()->create([
                'ticket_id' => $ticket->id,
                'author_user_id' => $user->id,
                'is_internal_note' => false,
                'body' => trim($input['body']),
            ]);

            return $ticket;
        });
    }

    public function assertCanAccessTicket(User $actor, SupportTicket $ticket): void
    {
        if ($ticket->user_id === $actor->id) {
            return;
        }
        if ($actor->hasStaffCapability('users') || $actor->hasStaffCapability('moderation') || $actor->hasStaffCapability('finance')) {
            return;
        }

        throw new AuthorizationException('You do not have permission to access this support ticket.');
    }

    public function replyToTicket(User $actor, SupportTicket $ticket, string $body, bool $isInternalNote = false): SupportTicketReply
    {
        $this->assertCanAccessTicket($actor, $ticket);

        $isStaff = $actor->is_staff_admin;
        if ($isInternalNote && ! $isStaff) {
            throw new AuthorizationException('Only staff members can post internal ticket notes.');
        }

        $cleanBody = trim($body);
        if ($cleanBody === '') {
            throw ValidationException::withMessages(['body' => ['Reply body cannot be empty.']]);
        }

        $reply = SupportTicketReply::query()->create([
            'ticket_id' => $ticket->id,
            'author_user_id' => $actor->id,
            'is_internal_note' => $isInternalNote,
            'body' => $cleanBody,
        ]);

        if ($isStaff && ! $isInternalNote && $ticket->user_id !== $actor->id) {
            NotificationRecord::query()->create([
                'user_id' => $ticket->user_id,
                'category' => 'system',
                'title' => "Support reply on ticket {$ticket->public_id}",
                'body' => $ticket->subject,
                'action_url' => '/support-center',
            ]);
        }

        return $reply;
    }

    public function updateTicketStatus(User $staff, SupportTicket $ticket, string $status): SupportTicket
    {
        if (! $staff->is_staff_admin) {
            throw new AuthorizationException('Staff access required to update ticket status.');
        }

        if (! in_array($status, ['open', 'in_progress', 'waiting_on_user', 'resolved', 'closed'], true)) {
            throw ValidationException::withMessages(['status' => ['Invalid ticket status.']]);
        }

        $ticket->update([
            'status' => $status,
            'assigned_staff_user_id' => $ticket->assigned_staff_user_id ?? $staff->id,
            'resolved_at_utc' => in_array($status, ['resolved', 'closed'], true) ? now()->utc() : null,
        ]);

        return $ticket->fresh() ?? $ticket;
    }

    public function ensureDefaultCmsPages(): void
    {
        $defaults = [
            'terms' => ['Terms of Service', "Welcome to our creator platform. All memberships and pay-per-view purchases follow transparent pricing and mainstream community standards."],
            'privacy' => ['Privacy Policy', "We protect your personal data with strict access controls, EXIF stripping on uploads, and user-controlled account deletion."],
            'community-rules' => ['Community Guidelines', "This is a mainstream creator platform. Harassment, illegal content, and impersonation are strictly prohibited."],
            'support' => ['Help & Support', "Need help with billing, subscriptions, or account access? Open a support ticket from your workspace."],
            'account-deletion' => ['Account Deletion & Data Rights', "You can request account deletion anytime in Settings. StoreKit and Google Play subscriptions must be canceled in your device store settings."],
        ];

        foreach ($defaults as $slug => [$title, $body]) {
            CmsPage::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'title' => $title,
                    'body_markdown' => $body,
                    'status' => 'published',
                    'version' => 1,
                    'published_at_utc' => now()->utc(),
                ]
            );
        }
    }

    public function publishCmsRevision(User $admin, string $slug, string $title, string $bodyMarkdown, string $reason): CmsPage
    {
        if (! $admin->hasStaffCapability('settings')) {
            throw new AuthorizationException('Settings capability required to publish CMS pages.');
        }

        return DB::transaction(function () use ($admin, $slug, $title, $bodyMarkdown, $reason): CmsPage {
            $page = CmsPage::query()->where('slug', $slug)->lockForUpdate()->first();
            $nextVersion = ($page?->version ?? 0) + 1;

            if ($page === null) {
                $page = CmsPage::query()->create([
                    'slug' => $slug,
                    'title' => trim($title),
                    'body_markdown' => trim($bodyMarkdown),
                    'status' => 'published',
                    'version' => 1,
                    'published_at_utc' => now()->utc(),
                    'updated_by_user_id' => $admin->id,
                ]);
            } else {
                $page->update([
                    'title' => trim($title),
                    'body_markdown' => trim($bodyMarkdown),
                    'status' => 'published',
                    'version' => $nextVersion,
                    'published_at_utc' => now()->utc(),
                    'updated_by_user_id' => $admin->id,
                ]);
            }

            DB::table('cms_page_revisions')->insert([
                'cms_page_id' => $page->id,
                'version' => $page->version,
                'title' => $page->title,
                'body_markdown' => $page->body_markdown,
                'editor_user_id' => $admin->id,
                'change_reason' => trim($reason),
                'created_at' => now()->utc(),
            ]);

            $this->auditLogger->record(
                actor: $admin,
                action: 'cms.page_published',
                targetType: 'cms_page',
                targetPublicId: $page->public_id,
                reason: $reason,
                afterState: ['slug' => $page->slug, 'version' => $page->version],
            );

            return $page->fresh() ?? $page;
        });
    }
}
