import React, { useEffect, useRef, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Ban, Flag, Lock, Paperclip, Phone, PhoneCall, PhoneOff, Send, Unlock, Video } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { StatusChip } from '@/components/ui/FormField';
import { AgoraLiveStage } from '@/components/realtime/AgoraLiveStage';
import { getReverbEcho } from '@/lib/echo';
import { resolveCreatorAvatar } from '@/lib/creatorVisuals';
import type { SharedPageProps } from '@/types/platform';

interface ConversationItem {
    public_id: string;
    counterparty_public_id?: string;
    counterparty_name: string;
    counterparty_username: string;
    unread_count: number;
    is_locked_by_moderation: boolean;
}

interface MessageAttachment {
    media_public_id: string;
    media_kind: string;
    playback_url: string;
}

interface MessageItem {
    public_id: string;
    sender_username: string;
    message_type: string;
    is_locked: boolean;
    is_unlocked: boolean;
    unlock_price_minor: number | null;
    body: string | null;
    attachments?: MessageAttachment[];
    delivery_status: string;
    created_at_utc: string;
}

interface ActiveCallState {
    public_id: string;
    call_type: 'audio' | 'video';
    status: 'ringing' | 'active';
    is_callee: boolean;
    video_upgrade_pending?: boolean;
    video_upgrade_requested_by_other?: boolean;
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
    const [pendingMediaIds, setPendingMediaIds] = useState<string[]>([]);
    const [uploadingMedia, setUploadingMedia] = useState(false);
    const [otherTyping, setOtherTyping] = useState<string | null>(null);
    const lastTypingEmitRef = useRef<number>(0);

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
        const reloadCall = () => router.reload({ only: ['activeCall'] });
        channel.listen('.realtime.call_ringing', reloadCall);
        channel.listen('.realtime.call_accepted', reloadCall);
        channel.listen('.realtime.call_declined', reloadCall);
        channel.listen('.realtime.call_ended', reloadCall);
        channel.listen('.realtime.call_video_upgrade_requested', reloadCall);
        channel.listen('.realtime.call_video_upgrade_responded', reloadCall);
        channel.listen('.realtime.typing', (event: { payload?: { conversation_public_id?: string; sender_username?: string } }) => {
            if (event.payload?.conversation_public_id === activeConversationPublicId) {
                setOtherTyping(event.payload.sender_username ?? 'User');
                window.setTimeout(() => setOtherTyping(null), 3500);
            }
        });

        return () => {
            channel.stopListening('.messaging.message_received');
            channel.stopListening('.realtime.call_ringing');
            channel.stopListening('.realtime.call_accepted');
            channel.stopListening('.realtime.call_declined');
            channel.stopListening('.realtime.call_ended');
            channel.stopListening('.realtime.call_video_upgrade_requested');
            channel.stopListening('.realtime.call_video_upgrade_responded');
            channel.stopListening('.realtime.typing');
        };
    }, [auth.user?.public_id, realtime, activeConversationPublicId]);

    const form = useForm({
        body: '',
        is_locked: false,
        unlock_price_minor: 499,
        non_guaranteed_reply_acknowledged: false,
    });

    const activeConversation = conversations.find((c) => c.public_id === activeConversationPublicId);

    const emitTyping = () => {
        if (!activeConversationPublicId) return;
        const now = Date.now();
        if (now - lastTypingEmitRef.current < 3000) return;
        lastTypingEmitRef.current = now;
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        void fetch(`/messages/${activeConversationPublicId}/typing`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
        });
    };

    const uploadAttachment = async (file: File) => {
        setUploadingMedia(true);
        try {
            const fd = new FormData();
            fd.append('file', file);
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
            const res = await fetch('/messages/upload-media', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                body: fd,
            });
            const data = await res.json();
            if (res.ok && data.media_public_id) {
                setPendingMediaIds((prev) => [...prev, data.media_public_id]);
            }
        } finally {
            setUploadingMedia(false);
        }
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!activeConversationPublicId || (!form.data.body.trim() && pendingMediaIds.length === 0)) return;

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
                media_public_ids: pendingMediaIds,
            },
            {
                onSuccess: () => {
                    form.reset('body');
                    setLockReply(false);
                    setPendingMediaIds([]);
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
            <div className="space-y-5 cp-enter">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 className="cp-display text-2xl sm:text-3xl">Direct messages</h2>
                        <p className="text-xs cp-text-muted mt-0.5">
                            One-to-one creator threads, locked drops, and live 1:1 audio or video calls
                        </p>
                    </div>
                    <span className="cp-mono text-xs cp-text-muted">
                        {conversations.length} {conversations.length === 1 ? 'thread' : 'threads'}
                    </span>
                </div>

                <div className="grid gap-5 md:grid-cols-3">
                    <section className="cp-glass-panel p-4 space-y-3">
                        <h3 className="text-xs font-medium cp-text-muted px-1">Conversations</h3>
                        {conversations.length === 0 ? (
                            <p className="text-xs cp-text-muted px-1">
                                No conversations yet. Visit a creator profile to start a 1:1 chat.
                            </p>
                        ) : (
                            <div className="space-y-1.5">
                                {conversations.map((c) => {
                                    const avatarSrc = resolveCreatorAvatar(c.counterparty_username);
                                    const isActive = c.public_id === activeConversationPublicId;
                                    return (
                                        <Link
                                            key={c.public_id}
                                            href={`/messages?c=${c.public_id}`}
                                            className={`flex items-center justify-between gap-2.5 rounded-[12px] px-3 py-2.5 text-sm transition-colors ${
                                                isActive ? 'cp-nav-active' : 'cp-nav-row'
                                            }`}
                                        >
                                            <div className="flex items-center gap-2.5 min-w-0">
                                                <img
                                                    src={avatarSrc}
                                                    alt={c.counterparty_name}
                                                    className="h-9 w-9 shrink-0 rounded-full object-cover border"
                                                    style={{ borderColor: 'var(--cp-border)' }}
                                                />
                                                <div className="min-w-0">
                                                    <p className="text-sm font-medium truncate">{c.counterparty_name}</p>
                                                    <p className="cp-mono text-[11px] cp-text-muted truncate">
                                                        @{c.counterparty_username}
                                                    </p>
                                                </div>
                                            </div>
                                            {c.unread_count > 0 && <StatusChip label={`${c.unread_count}`} tone="primary" />}
                                        </Link>
                                    );
                                })}
                            </div>
                        )}
                    </section>

                    <section className="cp-glass-panel md:col-span-2 p-5 flex flex-col justify-between gap-4 min-h-[500px]">
                        {!activeConversationPublicId ? (
                            <div className="flex flex-1 items-center justify-center text-sm cp-text-muted">
                                Select a conversation to view messages.
                            </div>
                        ) : (
                            <>
                                {/* Thread header + 1:1 Free Audio/Video Call Controls */}
                                <div className="cp-card-subtle px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                                    <div className="flex items-center gap-3 min-w-0">
                                        {activeConversation && (
                                            <img
                                                src={resolveCreatorAvatar(activeConversation.counterparty_username)}
                                                alt={activeConversation.counterparty_name}
                                                className="h-10 w-10 shrink-0 rounded-full object-cover border"
                                                style={{ borderColor: 'var(--cp-border)' }}
                                            />
                                        )}
                                        <div className="min-w-0">
                                            <p className="text-sm font-semibold truncate">
                                                {activeConversation?.counterparty_name ?? 'Conversation'}
                                            </p>
                                            <p className="cp-mono text-xs cp-text-muted truncate">
                                                @{activeConversation?.counterparty_username}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <button
                                            type="button"
                                            onClick={() => startCall('audio')}
                                            disabled={Boolean(activeCall) || Boolean(activeConversation?.is_locked_by_moderation)}
                                            className="cp-btn-secondary inline-flex h-9 items-center gap-1.5 rounded-[10px] px-3 text-xs font-medium"
                                        >
                                            <Phone className="h-3.5 w-3.5" strokeWidth={1.5} />
                                            <span>Audio call</span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => startCall('video')}
                                            disabled={Boolean(activeCall) || Boolean(activeConversation?.is_locked_by_moderation)}
                                            className="cp-btn-secondary inline-flex h-9 items-center gap-1.5 rounded-[10px] px-3 text-xs font-medium"
                                        >
                                            <Video className="h-3.5 w-3.5" strokeWidth={1.5} />
                                            <span>Video call</span>
                                        </button>
                                        {activeConversation?.counterparty_public_id && (
                                            <button
                                                type="button"
                                                title="Block user"
                                                onClick={() => router.post(`/users/${activeConversation.counterparty_public_id}/block`)}
                                                className="cp-btn-secondary inline-flex h-9 items-center gap-1 rounded-[10px] px-2.5 text-xs font-medium"
                                            >
                                                <Ban className="h-3.5 w-3.5" strokeWidth={1.5} />
                                                <span>Block</span>
                                            </button>
                                        )}
                                    </div>
                                </div>

                                {/* Active or Ringing 1:1 Call Banner / Stage */}
                                {activeCall && (
                                    <div className="cp-card p-4 space-y-3">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex items-center gap-2 text-xs font-medium">
                                                <PhoneCall className="h-4 w-4" strokeWidth={1.5} style={{ color: 'var(--cp-primary)' }} />
                                                <span className="cp-mono">
                                                    {activeCall.call_type.toUpperCase()} CALL · {activeCall.status.toUpperCase()}
                                                </span>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                {activeCall.status === 'ringing' && activeCall.is_callee && (
                                                    <>
                                                        <button
                                                            type="button"
                                                            onClick={() => router.post(`/calls/${activeCall.public_id}/accept`)}
                                                            className="cp-btn-accent rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                                        >
                                                            Accept
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => router.post(`/calls/${activeCall.public_id}/decline`)}
                                                            className="cp-btn-secondary rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                                        >
                                                            Decline
                                                        </button>
                                                    </>
                                                )}
                                                {activeCall.status === 'active' && activeCall.call_type === 'audio' && !activeCall.video_upgrade_pending && (
                                                    <button
                                                        type="button"
                                                        onClick={() => router.post(`/calls/${activeCall.public_id}/video-upgrade/request`)}
                                                        className="cp-btn-secondary rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                                    >
                                                        Request video
                                                    </button>
                                                )}
                                                {activeCall.video_upgrade_requested_by_other && (
                                                    <>
                                                        <button
                                                            type="button"
                                                            onClick={() => router.post(`/calls/${activeCall.public_id}/video-upgrade/respond`, { accept: true })}
                                                            className="cp-btn-accent rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                                        >
                                                            Accept video
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => router.post(`/calls/${activeCall.public_id}/video-upgrade/respond`, { accept: false })}
                                                            className="cp-btn-secondary rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                                        >
                                                            Keep audio
                                                        </button>
                                                    </>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() => router.post(`/calls/${activeCall.public_id}/end`)}
                                                    className="cp-btn-destructive inline-flex items-center gap-1 rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                                >
                                                    <PhoneOff className="h-3.5 w-3.5" strokeWidth={1.5} />
                                                    <span>End call</span>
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
                                                audioOnly={activeCall.call_type === 'audio'}
                                                title={`1:1 ${activeCall.call_type.toUpperCase()} Call`}
                                                onRenewToken={async () => {
                                                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
                                                    const res = await fetch(`/calls/${activeCall.public_id}/token`, {
                                                        method: 'POST',
                                                        headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                                                    });
                                                    const data = await res.json();
                                                    return data?.rtc?.rtc_token ?? null;
                                                }}
                                                onLeave={() => router.post(`/calls/${activeCall.public_id}/end`)}
                                            />
                                        )}
                                    </div>
                                )}

                                {/* Messages List */}
                                <div className="space-y-3 max-h-[380px] overflow-y-auto pr-1 flex-1">
                                    {liveMessages.map((m) => {
                                        const isMine = m.sender_username === auth.user?.username;
                                        return (
                                            <div
                                                key={m.public_id}
                                                className={`cp-card-subtle p-3.5 text-sm ${isMine ? 'ml-6' : 'mr-6'}`}
                                            >
                                                <div className="flex items-center justify-between text-xs cp-text-muted mb-1.5">
                                                    <span className="cp-mono font-medium">@{m.sender_username}</span>
                                                    <div className="flex items-center gap-2">
                                                        <span className="cp-mono text-[11px]">{m.delivery_status}</span>
                                                        <button
                                                            type="button"
                                                            title="Report message"
                                                            onClick={() =>
                                                                router.post('/reports', {
                                                                    target_type: 'message',
                                                                    target_public_id: m.public_id,
                                                                    reason_code: 'harassment',
                                                                    details: 'Reported from DM thread',
                                                                })
                                                            }
                                                            className="inline-flex items-center hover:opacity-80"
                                                        >
                                                            <Flag className="h-3 w-3" strokeWidth={1.5} />
                                                        </button>
                                                    </div>
                                                </div>
                                                {m.is_locked && !m.is_unlocked ? (
                                                    <div className="cp-locked-stage p-3.5 flex flex-wrap items-center justify-between gap-3 mt-1">
                                                        <div className="flex items-center gap-2.5 text-xs font-medium">
                                                            <div className="flex h-8 w-8 items-center justify-center rounded-[8px] cp-badge-primary">
                                                                <Lock className="h-3.5 w-3.5" strokeWidth={1.5} />
                                                            </div>
                                                            <div>
                                                                <p>Locked creator message</p>
                                                                <p className="cp-mono text-[11px] cp-text-muted">
                                                                    ${((m.unlock_price_minor ?? 0) / 100).toFixed(2)} one-time unlock
                                                                </p>
                                                            </div>
                                                        </div>
                                                        <button
                                                            type="button"
                                                            onClick={() => unlockMessage(m.public_id)}
                                                            className="cp-btn-accent inline-flex h-9 items-center gap-1.5 rounded-[10px] px-3.5 text-xs font-medium"
                                                        >
                                                            <Unlock className="h-3.5 w-3.5" strokeWidth={1.5} />
                                                            <span>
                                                                Unlock ${((m.unlock_price_minor ?? 0) / 100).toFixed(2)}
                                                            </span>
                                                        </button>
                                                    </div>
                                                ) : (
                                                    <div className="space-y-2">
                                                        {m.body && <p className="leading-relaxed">{m.body}</p>}
                                                        {m.attachments && m.attachments.length > 0 && (
                                                            <div className="grid gap-2 sm:grid-cols-2">
                                                                {m.attachments.map((att) =>
                                                                    att.media_kind === 'video' ? (
                                                                        <video
                                                                            key={att.media_public_id}
                                                                            src={att.playback_url}
                                                                            controls
                                                                            className="max-h-48 rounded-[10px] border"
                                                                        />
                                                                    ) : (
                                                                        <img
                                                                            key={att.media_public_id}
                                                                            src={att.playback_url}
                                                                            alt="DM attachment"
                                                                            className="max-h-48 rounded-[10px] border object-cover"
                                                                        />
                                                                    ),
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>

                                {/* Composer (Supports Standard, Mode A Creator Lock, and Mode B Fan Pay-to-Send) */}
                                <form onSubmit={submit} className="space-y-2.5 pt-3 border-t" style={{ borderColor: 'var(--cp-border)' }}>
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
                                                        className="cp-input cp-mono w-24 py-1 text-xs min-h-[34px]"
                                                    />
                                                </div>
                                            )}
                                        </div>
                                    )}

                                    {requiresPaidSend && !isCreatorInActiveThread && (
                                        <label className="cp-card-subtle flex items-start gap-2 p-2.5 text-xs cursor-pointer">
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

                                    {otherTyping && (
                                        <p className="text-xs cp-text-muted">@{otherTyping} is typing…</p>
                                    )}

                                    {pendingMediaIds.length > 0 && (
                                        <p className="cp-mono text-xs" style={{ color: 'var(--cp-link)' }}>
                                            {pendingMediaIds.length} attachment(s) ready to send
                                        </p>
                                    )}

                                    <div className="flex gap-2 items-center">
                                        <label className="cp-btn-secondary inline-flex h-11 cursor-pointer items-center justify-center rounded-[10px] px-3.5 text-xs font-medium">
                                            <Paperclip className="h-4 w-4" strokeWidth={1.5} />
                                            <input
                                                type="file"
                                                accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"
                                                className="hidden"
                                                disabled={uploadingMedia}
                                                onChange={(e) => {
                                                    const f = e.target.files?.[0];
                                                    if (f) void uploadAttachment(f);
                                                }}
                                            />
                                        </label>
                                        <input
                                            type="text"
                                            value={form.data.body}
                                            onChange={(e) => {
                                                form.setData('body', e.target.value);
                                                emitTyping();
                                            }}
                                            placeholder={
                                                requiresPaidSend && !isCreatorInActiveThread
                                                    ? 'Write a paid message'
                                                    : 'Write a message'
                                            }
                                            className="cp-input flex-1 text-sm"
                                        />
                                        <button
                                            type="submit"
                                            disabled={form.processing}
                                            className="cp-btn-primary inline-flex h-11 items-center gap-1.5 rounded-[10px] px-4 text-sm font-medium"
                                        >
                                            <Send className="h-4 w-4" strokeWidth={1.5} />
                                            <span>
                                                {requiresPaidSend && !isCreatorInActiveThread
                                                    ? `Pay $${((paidSendPriceMinor ?? 0) / 100).toFixed(2)} & send`
                                                    : lockReply && isCreatorInActiveThread
                                                      ? `Send locked ($${unlockPriceDollars})`
                                                      : 'Send'}
                                            </span>
                                        </button>
                                    </div>
                                </form>
                            </>
                        )}
                    </section>
                </div>
            </div>
        </WorkspaceLayout>
    );
}
