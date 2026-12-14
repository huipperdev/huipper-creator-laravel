import React, { useEffect, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Lock, Phone, PhoneCall, PhoneOff, Send, Unlock, Video } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { StatusChip } from '@/components/ui/FormField';
import { AgoraLiveStage } from '@/components/realtime/AgoraLiveStage';
import { getReverbEcho } from '@/lib/echo';
import type { SharedPageProps } from '@/types/platform';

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

interface ActiveCallState {
    public_id: string;
    call_type: 'audio' | 'video';
    status: 'ringing' | 'active';
    is_callee: boolean;
    rtc: {
        app_id: string;
        channel_name: string;
        rtc_token: string;
        uid: string;
        role: string;
    } | null;
}

export default function Messages({
    conversations,
    activeConversationPublicId,
    isCreatorInActiveThread = false,
    requiresPaidSend = false,
    paidSendPriceMinor = null,
    activeCall = null,
    messages,
}: {
    conversations: ConversationItem[];
    activeConversationPublicId: string | null;
    isCreatorInActiveThread?: boolean;
    requiresPaidSend?: boolean;
    paidSendPriceMinor?: number | null;
    activeCall?: ActiveCallState | null;
    messages: MessageItem[];
}) {
    const { auth, realtime } = usePage<SharedPageProps>().props;
    const [liveMessages, setLiveMessages] = useState<MessageItem[]>(messages);
    const [lockReply, setLockReply] = useState(false);
    const [unlockPriceDollars, setUnlockPriceDollars] = useState('4.99');

    useEffect(() => {
        setLiveMessages(messages);
    }, [messages, activeConversationPublicId]);

    useEffect(() => {
        const userId = auth.user?.public_id;
        if (!userId) return;
        const echo = getReverbEcho(realtime);
        if (!echo) return;

        const channel = echo.private(`user.${userId}`);
        channel.listen(
            '.messaging.message_received',
            (event: { conversationPublicId?: string; messagePayload?: MessageItem }) => {
                if (
                    event.conversationPublicId === activeConversationPublicId &&
                    event.messagePayload
                ) {
                    const incoming = event.messagePayload;
                    setLiveMessages((prev) =>
                        prev.some((m) => m.public_id === incoming.public_id)
                            ? prev
                            : [...prev, incoming],
                    );
                } else {
                    router.reload({ only: ['conversations'] });
                }
            },
        );
        channel.listen('.realtime.call_ringing', () => {
            router.reload({ only: ['activeCall'] });
        });

        return () => {
            channel.stopListening('.messaging.message_received');
            channel.stopListening('.realtime.call_ringing');
        };
    }, [auth.user?.public_id, realtime, activeConversationPublicId]);

    const form = useForm({
        body: '',
        is_locked: false,
        unlock_price_minor: 499,
        non_guaranteed_reply_acknowledged: false,
    });

    const activeConversation = conversations.find((c) => c.public_id === activeConversationPublicId);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!activeConversationPublicId || !form.data.body.trim()) return;

        if (requiresPaidSend && !isCreatorInActiveThread) {
            form.post(`/messages/${activeConversationPublicId}/paid-send`, {
                onSuccess: () => form.reset('body', 'non_guaranteed_reply_acknowledged'),
            });
            return;
        }

        const minor = Math.max(100, Math.round((parseFloat(unlockPriceDollars) || 0) * 100));
        router.post(
            `/messages/${activeConversationPublicId}`,
            {
                body: form.data.body,
                is_locked: isCreatorInActiveThread && lockReply,
                unlock_price_minor: isCreatorInActiveThread && lockReply ? minor : null,
            },
            {
                onSuccess: () => {
                    form.reset('body');
                    setLockReply(false);
                },
            },
        );
    };

    const unlockMessage = (messagePublicId: string) => {
        router.post(`/messages/unlock/${messagePublicId}`);
    };

    const startCall = (callType: 'audio' | 'video') => {
        if (!activeConversationPublicId) return;
        router.post(`/messages/${activeConversationPublicId}/call`, { call_type: callType });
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

                <section className="cp-card md:col-span-2 p-4 flex flex-col justify-between gap-4 min-h-[460px]">
                    {!activeConversationPublicId ? (
                        <div className="flex flex-1 items-center justify-center text-sm cp-text-muted">
                            Select a conversation to view messages.
                        </div>
                    ) : (
                        <>
                            {/* Thread header + 1:1 Free Audio/Video Call Controls */}
                            <div
                                className="flex flex-wrap items-center justify-between gap-2 border-b pb-3"
                                style={{ borderColor: 'var(--cp-border)' }}
                            >
                                <div>
                                    <p className="text-sm font-semibold">
                                        {activeConversation?.counterparty_name ?? 'Conversation'}
                                    </p>
                                    <p className="text-xs cp-text-muted">
                                        @{activeConversation?.counterparty_username}
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() => startCall('audio')}
                                        disabled={Boolean(activeCall) || Boolean(activeConversation?.is_locked_by_moderation)}
                                        className="cp-btn-secondary inline-flex items-center gap-1.5 rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                    >
                                        <Phone className="h-3.5 w-3.5" />
                                        <span>Audio Call</span>
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => startCall('video')}
                                        disabled={Boolean(activeCall) || Boolean(activeConversation?.is_locked_by_moderation)}
                                        className="cp-btn-secondary inline-flex items-center gap-1.5 rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                    >
                                        <Video className="h-3.5 w-3.5" />
                                        <span>Video Call</span>
                                    </button>
                                </div>
                            </div>

                            {/* Active or Ringing 1:1 Call Banner / Stage */}
                            {activeCall && (
                                <div
                                    className="rounded-[12px] border p-3 space-y-3"
                                    style={{ borderColor: 'var(--cp-border)', backgroundColor: 'var(--cp-surface-muted)' }}
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex items-center gap-2 text-xs font-semibold">
                                            <PhoneCall className="h-4 w-4" style={{ color: 'var(--cp-primary)' }} />
                                            <span>
                                                {activeCall.call_type.toUpperCase()} CALL • {activeCall.status.toUpperCase()}
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            {activeCall.status === 'ringing' && activeCall.is_callee && (
                                                <>
                                                    <button
                                                        type="button"
                                                        onClick={() => router.post(`/calls/${activeCall.public_id}/accept`)}
                                                        className="cp-btn-primary rounded-[8px] px-3 py-1 text-xs font-medium"
                                                    >
                                                        Accept
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => router.post(`/calls/${activeCall.public_id}/decline`)}
                                                        className="cp-btn-secondary rounded-[8px] px-3 py-1 text-xs font-medium"
                                                    >
                                                        Decline
                                                    </button>
                                                </>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/calls/${activeCall.public_id}/end`)}
                                                className="cp-btn-secondary inline-flex items-center gap-1 rounded-[8px] px-3 py-1 text-xs font-medium"
                                            >
                                                <PhoneOff className="h-3.5 w-3.5" />
                                                <span>End Call</span>
                                            </button>
                                        </div>
                                    </div>
                                    {activeCall.status === 'active' && activeCall.rtc && (
                                        <AgoraLiveStage
                                            appId={activeCall.rtc.app_id}
                                            channelName={activeCall.rtc.channel_name}
                                            rtcToken={activeCall.rtc.rtc_token}
                                            uid={activeCall.rtc.uid}
                                            role="publisher"
                                            title={`1:1 ${activeCall.call_type.toUpperCase()} Call`}
                                            onLeave={() => router.post(`/calls/${activeCall.public_id}/end`)}
                                        />
                                    )}
                                </div>
                            )}

                            {/* Messages List */}
                            <div className="space-y-3 max-h-[340px] overflow-y-auto pr-1 flex-1">
                                {liveMessages.map((m) => (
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
                                            <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                                                <div className="flex items-center gap-2 text-xs font-medium">
                                                    <Lock className="h-4 w-4" style={{ color: 'var(--cp-primary)' }} />
                                                    <span>
                                                        Locked creator message — $
                                                        {((m.unlock_price_minor ?? 0) / 100).toFixed(2)}
                                                    </span>
                                                </div>
                                                <button
                                                    type="button"
                                                    onClick={() => unlockMessage(m.public_id)}
                                                    className="cp-btn-primary inline-flex items-center gap-1.5 rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                                >
                                                    <Unlock className="h-3.5 w-3.5" />
                                                    <span>
                                                        Unlock for ${((m.unlock_price_minor ?? 0) / 100).toFixed(2)}
                                                    </span>
                                                </button>
                                            </div>
                                        ) : (
                                            <p>{m.body}</p>
                                        )}
                                    </div>
                                ))}
                            </div>

                            {/* Composer (Supports Standard, Mode A Creator Lock, and Mode B Fan Pay-to-Send) */}
                            <form onSubmit={submit} className="space-y-2.5 pt-2 border-t" style={{ borderColor: 'var(--cp-border)' }}>
                                {isCreatorInActiveThread && (
                                    <div className="flex flex-wrap items-center gap-3 text-xs">
                                        <label className="inline-flex items-center gap-1.5 cursor-pointer font-medium">
                                            <input
                                                type="checkbox"
                                                checked={lockReply}
                                                onChange={(e) => setLockReply(e.target.checked)}
                                            />
                                            <span>Lock message (Mode A paid unlock)</span>
                                        </label>
                                        {lockReply && (
                                            <div className="inline-flex items-center gap-1.5">
                                                <span className="cp-text-muted">Price ($ USD):</span>
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="1.00"
                                                    value={unlockPriceDollars}
                                                    onChange={(e) => setUnlockPriceDollars(e.target.value)}
                                                    className="cp-input w-24 py-1 text-xs"
                                                />
                                            </div>
                                        )}
                                    </div>
                                )}

                                {requiresPaidSend && !isCreatorInActiveThread && (
                                    <label className="flex items-start gap-2 rounded-[10px] border p-2.5 text-xs cursor-pointer" style={{ borderColor: 'var(--cp-border)' }}>
                                        <input
                                            type="checkbox"
                                            className="mt-0.5"
                                            checked={form.data.non_guaranteed_reply_acknowledged}
                                            onChange={(e) => form.setData('non_guaranteed_reply_acknowledged', e.target.checked)}
                                            required
                                        />
                                        <span>
                                            <strong>Pay-to-send (${((paidSendPriceMinor ?? 0) / 100).toFixed(2)}):</strong> I
                                            understand paying delivers my message to this creator and does not guarantee a reply.
                                        </span>
                                    </label>
                                )}

                                <div className="flex gap-2">
                                    <input
                                        type="text"
                                        value={form.data.body}
                                        onChange={(e) => form.setData('body', e.target.value)}
                                        placeholder={
                                            requiresPaidSend && !isCreatorInActiveThread
                                                ? 'Write a paid message...'
                                                : 'Write a message...'
                                        }
                                        className="cp-input flex-1 text-sm"
                                    />
                                    <button
                                        type="submit"
                                        disabled={form.processing}
                                        className="cp-btn-primary inline-flex items-center gap-1.5 rounded-[10px] px-4 text-sm font-medium"
                                    >
                                        <Send className="h-4 w-4" />
                                        <span>
                                            {requiresPaidSend && !isCreatorInActiveThread
                                                ? `Pay $${((paidSendPriceMinor ?? 0) / 100).toFixed(2)} & Send`
                                                : lockReply && isCreatorInActiveThread
                                                  ? `Send Locked ($${unlockPriceDollars})`
                                                  : 'Send'}
                                        </span>
                                    </button>
                                </div>
                            </form>
                        </>
                    )}
                </section>
            </div>
        </WorkspaceLayout>
    );
}
