import React from 'react';
import { Link, useForm } from '@inertiajs/react';
import { Lock, Send } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { StatusChip } from '@/components/ui/FormField';

interface ConversationItem {
    public_id: string;
    counterparty_name: string;
    counterparty_username: string;
    unread_count: number;
    is_locked_by_moderation: boolean;
}

interface MessageItem {
    public_id: string;
    sender_username: string;
    message_type: string;
    is_locked: boolean;
    is_unlocked: boolean;
    unlock_price_minor: number | null;
    body: string | null;
    delivery_status: string;
    created_at_utc: string;
}

export default function Messages({
    conversations,
    activeConversationPublicId,
    messages,
}: {
    conversations: ConversationItem[];
    activeConversationPublicId: string | null;
    messages: MessageItem[];
}) {
    const form = useForm({ body: '' });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!activeConversationPublicId || !form.data.body.trim()) return;
        form.post(`/messages/${activeConversationPublicId}`, {
            onSuccess: () => form.reset('body'),
        });
    };

    return (
        <WorkspaceLayout title="Messages">
            <div className="grid gap-4 md:grid-cols-3">
                <section className="cp-card p-4 space-y-2">
                    <h2 className="text-sm font-semibold">Conversations</h2>
                    {conversations.length === 0 ? (
                        <p className="text-xs cp-text-muted">No conversations yet. Visit a creator profile to start a 1:1 chat.</p>
                    ) : (
                        <div className="space-y-1.5">
                            {conversations.map((c) => (
                                <Link
                                    key={c.public_id}
                                    href={`/messages?c=${c.public_id}`}
                                    className={`flex items-center justify-between rounded-[10px] px-3 py-2 text-sm ${
                                        c.public_id === activeConversationPublicId ? 'cp-nav-active' : 'hover:opacity-85'
                                    }`}
                                >
                                    <div className="truncate">
                                        <p className="font-medium truncate">{c.counterparty_name}</p>
                                        <p className="text-xs cp-text-muted truncate">@{c.counterparty_username}</p>
                                    </div>
                                    {c.unread_count > 0 && <StatusChip label={`${c.unread_count}`} tone="primary" />}
                                </Link>
                            ))}
                        </div>
                    )}
                </section>

                <section className="cp-card md:col-span-2 p-4 flex flex-col justify-between gap-4 min-h-[420px]">
                    {!activeConversationPublicId ? (
                        <div className="flex flex-1 items-center justify-center text-sm cp-text-muted">
                            Select a conversation to view messages.
                        </div>
                    ) : (
                        <>
                            <div className="space-y-3 max-h-[360px] overflow-y-auto pr-1">
                                {messages.map((m) => (
                                    <div
                                        key={m.public_id}
                                        className="rounded-[12px] border p-3 text-sm"
                                        style={{ borderColor: 'var(--cp-border)' }}
                                    >
                                        <div className="flex items-center justify-between text-xs cp-text-muted mb-1">
                                            <span className="font-medium">@{m.sender_username}</span>
                                            <span>{m.delivery_status}</span>
                                        </div>
                                        {m.is_locked && !m.is_unlocked ? (
                                            <div className="flex items-center gap-2 text-xs font-medium">
                                                <Lock className="h-4 w-4" style={{ color: 'var(--cp-primary)' }} />
                                                <span>
                                                    Locked message — unlock for $
                                                    {((m.unlock_price_minor ?? 0) / 100).toFixed(2)}
                                                </span>
                                            </div>
                                        ) : (
                                            <p>{m.body}</p>
                                        )}
                                    </div>
                                ))}
                            </div>

                            <form onSubmit={submit} className="flex gap-2">
                                <input
                                    type="text"
                                    value={form.data.body}
                                    onChange={(e) => form.setData('body', e.target.value)}
                                    placeholder="Write a message..."
                                    className="cp-input flex-1 text-sm"
                                />
                                <button
                                    type="submit"
                                    disabled={form.processing}
                                    className="cp-btn-primary inline-flex items-center gap-1.5 rounded-[10px] px-4 text-sm font-medium"
                                >
                                    <Send className="h-4 w-4" />
                                    <span>Send</span>
                                </button>
                            </form>
                        </>
                    )}
                </section>
            </div>
        </WorkspaceLayout>
    );
}
