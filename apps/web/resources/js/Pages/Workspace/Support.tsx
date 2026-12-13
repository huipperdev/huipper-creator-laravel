import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { ChevronDown, ChevronUp, Gavel, LifeBuoy, Send } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { StatusChip } from '@/components/ui/FormField';

interface TicketReply {
    public_id: string;
    author_username: string;
    is_staff: boolean;
    body: string;
    created_at_utc?: string;
}

interface SupportTicketItem {
    public_id: string;
    category: string;
    subject: string;
    status: string;
    priority: string;
    replies?: TicketReply[];
}

interface ModerationActionItem {
    public_id: string;
    target_type: string;
    target_public_id: string;
    action_taken: string;
    reason: string;
}

interface AppealItem {
    public_id: string;
    action_public_id: string | null;
    target_type: string;
    status: string;
    appeal_statement: string;
    decision_reason: string | null;
}

export default function Support({
    tickets,
    moderationActions = [],
    appeals = [],
}: {
    tickets: SupportTicketItem[];
    moderationActions?: ModerationActionItem[];
    appeals?: AppealItem[];
}) {
    const form = useForm({ category: 'billing', subject: '', body: '' });
    const [expandedTicketId, setExpandedTicketId] = useState<string | null>(tickets[0]?.public_id ?? null);
    const [replyDrafts, setReplyDrafts] = useState<Record<string, string>>({});

    const appealForm = useForm({
        moderation_action_public_id: moderationActions[0]?.public_id ?? '',
        appeal_statement: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/support-center/tickets', { onSuccess: () => form.reset('subject', 'body') });
    };

    const submitReply = (ticketPublicId: string) => {
        const body = (replyDrafts[ticketPublicId] ?? '').trim();
        if (!body) return;
        router.post(
            `/support-center/tickets/${ticketPublicId}/reply`,
            { body },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setReplyDrafts((prev) => ({
                        ...prev,
                        [ticketPublicId]: '',
                    })),
            },
        );
    };

    const submitAppeal = (e: React.FormEvent) => {
        e.preventDefault();
        if (!appealForm.data.moderation_action_public_id.trim()) return;
        appealForm.post('/moderation/appeals', {
            onSuccess: () => appealForm.reset('appeal_statement'),
        });
    };

    return (
        <WorkspaceLayout title="Help, Support & Appeals">
            <section className="cp-card p-5 space-y-3">
                <div className="flex items-center gap-2">
                    <LifeBuoy className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                    <h2 className="text-base font-semibold">Open a Support Ticket</h2>
                </div>
                <form onSubmit={submit} className="space-y-3">
                    <div className="grid gap-3 md:grid-cols-3">
                        <select
                            value={form.data.category}
                            onChange={(e) => form.setData('category', e.target.value)}
                            className="cp-input text-sm"
                        >
                            <option value="billing">Billing & Subscriptions</option>
                            <option value="messaging_refund">Paid Message Refund</option>
                            <option value="account">Account Access</option>
                            <option value="safety">Safety & Abuse</option>
                            <option value="technical">Technical Issue</option>
                            <option value="other">Other</option>
                        </select>
                        <input
                            type="text"
                            value={form.data.subject}
                            onChange={(e) => form.setData('subject', e.target.value)}
                            placeholder="Brief subject..."
                            className="cp-input md:col-span-2 text-sm"
                            required
                        />
                    </div>
                    <textarea
                        rows={3}
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                        placeholder="Describe how we can help..."
                        className="cp-input w-full text-sm"
                        required
                    />
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="cp-btn-primary rounded-[10px] px-4 py-2 text-sm font-medium"
                    >
                        Submit Ticket
                    </button>
                </form>
            </section>

            <section className="cp-card p-5 space-y-3">
                <h3 className="text-sm font-semibold">Your Support Tickets ({tickets.length})</h3>
                {tickets.length === 0 ? (
                    <p className="text-xs cp-text-muted">No support tickets submitted yet.</p>
                ) : (
                    <div className="space-y-2.5">
                        {tickets.map((t) => {
                            const isOpen = expandedTicketId === t.public_id;
                            const replies = t.replies ?? [];

                            return (
                                <div
                                    key={t.public_id}
                                    className="rounded-[12px] border p-3.5 space-y-3"
                                    style={{ borderColor: 'var(--cp-border)' }}
                                >
                                    <button
                                        type="button"
                                        onClick={() => setExpandedTicketId(isOpen ? null : t.public_id)}
                                        className="flex w-full items-center justify-between text-left text-sm"
                                    >
                                        <div>
                                            <p className="font-semibold">{t.subject}</p>
                                            <p className="text-xs cp-text-muted">
                                                {t.category} • {replies.length} message(s)
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <StatusChip
                                                label={t.status}
                                                tone={t.status === 'resolved' ? 'success' : 'primary'}
                                            />
                                            {isOpen ? (
                                                <ChevronUp className="h-4 w-4 cp-text-muted" />
                                            ) : (
                                                <ChevronDown className="h-4 w-4 cp-text-muted" />
                                            )}
                                        </div>
                                    </button>

                                    {isOpen && (
                                        <div className="space-y-3 border-t pt-3" style={{ borderColor: 'var(--cp-border)' }}>
                                            <div className="space-y-2 max-h-56 overflow-y-auto">
                                                {replies.map((r) => (
                                                    <div
                                                        key={r.public_id}
                                                        className="rounded-[10px] border p-2.5 text-xs space-y-1"
                                                        style={{ borderColor: 'var(--cp-border)' }}
                                                    >
                                                        <div className="flex items-center justify-between">
                                                            <span className="font-semibold">
                                                                @{r.author_username}{' '}
                                                                {r.is_staff && (
                                                                    <span className="ml-1 rounded px-1.5 py-0.5 text-[10px] cp-badge-primary">
                                                                        Support Team
                                                                    </span>
                                                                )}
                                                            </span>
                                                        </div>
                                                        <p className="text-sm">{r.body}</p>
                                                    </div>
                                                ))}
                                            </div>

                                            {t.status !== 'closed' && (
                                                <div className="flex gap-2">
                                                    <input
                                                        type="text"
                                                        value={replyDrafts[t.public_id] ?? ''}
                                                        onChange={(e) =>
                                                            setReplyDrafts((prev) => ({
                                                                ...prev,
                                                                [t.public_id]: e.target.value,
                                                            }))
                                                        }
                                                        placeholder="Write a follow-up reply..."
                                                        className="cp-input flex-1 text-xs"
                                                    />
                                                    <button
                                                        type="button"
                                                        onClick={() => submitReply(t.public_id)}
                                                        className="cp-btn-primary inline-flex items-center gap-1 rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                                    >
                                                        <Send className="h-3.5 w-3.5" />
                                                        <span>Reply</span>
                                                    </button>
                                                </div>
                                            )}
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                )}
            </section>

            {/* Moderation Appeals (PRD Section 22) */}
            <section className="cp-card p-5 space-y-4">
                <div className="flex items-center gap-2">
                    <Gavel className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                    <h2 className="text-base font-semibold">Content Moderation Appeals</h2>
                </div>
                <p className="text-xs cp-text-muted">
                    If a post, story, or comment was quarantined or removed, you may submit a formal appeal for independent moderator review.
                </p>

                <form onSubmit={submitAppeal} className="space-y-3">
                    {moderationActions.length > 0 ? (
                        <select
                            value={appealForm.data.moderation_action_public_id}
                            onChange={(e) => appealForm.setData('moderation_action_public_id', e.target.value)}
                            className="cp-input w-full text-sm"
                        >
                            {moderationActions.map((a) => (
                                <option key={a.public_id} value={a.public_id}>
                                    [{a.action_taken.toUpperCase()}] {a.target_type} ({a.public_id}) — {a.reason}
                                </option>
                            ))}
                        </select>
                    ) : (
                        <input
                            type="text"
                            value={appealForm.data.moderation_action_public_id}
                            onChange={(e) => appealForm.setData('moderation_action_public_id', e.target.value)}
                            placeholder="Moderation Action Reference ID (if provided in notice)..."
                            className="cp-input w-full text-sm"
                        />
                    )}
                    <textarea
                        rows={3}
                        value={appealForm.data.appeal_statement}
                        onChange={(e) => appealForm.setData('appeal_statement', e.target.value)}
                        placeholder="Explain why this content complies with Community Rules (min 10 chars)..."
                        className="cp-input w-full text-sm"
                        required
                    />
                    <button
                        type="submit"
                        disabled={appealForm.processing || !appealForm.data.moderation_action_public_id.trim()}
                        className="cp-btn-secondary rounded-[10px] px-4 py-2 text-xs font-semibold"
                    >
                        Submit Formal Appeal
                    </button>
                </form>

                {appeals.length > 0 && (
                    <div className="divide-y border-t pt-3 text-xs" style={{ borderColor: 'var(--cp-border)' }}>
                        {appeals.map((ap) => (
                            <div key={ap.public_id} className="py-2.5 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p className="font-semibold">
                                        {ap.target_type.toUpperCase()} Appeal ({ap.public_id})
                                    </p>
                                    <p className="cp-text-muted">{ap.appeal_statement}</p>
                                    {ap.decision_reason && (
                                        <p className="mt-0.5 font-medium">Decision note: {ap.decision_reason}</p>
                                    )}
                                </div>
                                <StatusChip
                                    label={ap.status}
                                    tone={
                                        ap.status === 'overturned'
                                            ? 'success'
                                            : ap.status === 'upheld'
                                              ? 'error'
                                              : 'warning'
                                    }
                                />
                            </div>
                        ))}
                    </div>
                )}
            </section>
        </WorkspaceLayout>
    );
}
