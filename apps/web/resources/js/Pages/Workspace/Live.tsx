import React, { useEffect, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Flag, MessageSquare, MessageSquareOff, Power, Radio, RefreshCw, Send, UserX, Users } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { StatusChip } from '@/components/ui/FormField';
import { AgoraLiveStage } from '@/components/realtime/AgoraLiveStage';
import { getReverbEcho } from '@/lib/echo';
import type { SharedPageProps } from '@/types/platform';
import { resolveCreatorAvatar } from '@/lib/creatorVisuals';

interface LiveSessionItem {
    public_id: string;
    title: string;
    access_mode: string;
    status: string;
    viewer_count_current: number;
    creator_username: string;
    creator_name: string;
    is_host?: boolean;
}

interface ActiveStageState {
    public_id: string;
    title: string;
    status?: string;
    chat_disabled?: boolean;
    scheduled_for_utc?: string | null;
    is_host: boolean;
    rtc: {
        app_id: string;
        channel_name: string;
        rtc_token: string;
        uid: string;
        role: 'publisher' | 'subscriber';
    };
    chat_messages: Array<{
        public_id: string;
        username: string;
        body: string;
        created_at: string;
    }>;
    participants?: Array<{
        public_id: string;
        username: string;
        display_name: string;
        role: string;
    }>;
}

export default function Live({
    liveSessions,
    canGoLive,
    activeStage = null,
}: {
    liveSessions: LiveSessionItem[];
    canGoLive: boolean;
    activeStage?: ActiveStageState | null;
}) {
    const { auth, realtime } = usePage<SharedPageProps>().props;
    const form = useForm({ title: '', access_mode: 'public', scheduled_for_utc: '' });
    const chatForm = useForm({ body: '' });
    const [liveChat, setLiveChat] = useState(activeStage?.chat_messages ?? []);

    useEffect(() => {
        setLiveChat(activeStage?.chat_messages ?? []);
    }, [activeStage?.public_id, activeStage?.chat_messages]);

    useEffect(() => {
        const echo = getReverbEcho(realtime);
        if (!echo) return;

        const liveId = activeStage?.public_id;
        const userId = auth.user?.public_id;
        const liveChannel = liveId ? echo.private(`live.${liveId}`) : null;
        const userChannel = userId ? echo.private(`user.${userId}`) : null;

        if (liveChannel) {
            liveChannel.listen(
                '.live.chat_message',
                (event: {
                    message?: {
                        public_id: string;
                        username: string;
                        body: string;
                        created_at_utc?: string;
                    };
                }) => {
                    const incoming = event.message;
                    if (!incoming) return;
                    setLiveChat((prev) =>
                        prev.some((m) => m.public_id === incoming.public_id)
                            ? prev
                            : [
                                  ...prev,
                                  {
                                      public_id: incoming.public_id,
                                      username: incoming.username,
                                      body: incoming.body,
                                      created_at: incoming.created_at_utc ?? '',
                                  },
                              ],
                    );
                },
            );
        }

        if (userChannel) {
            userChannel.listen('.realtime.live_terminated', () => {
                router.visit('/live');
            });
            userChannel.listen('.realtime.live_kicked', () => {
                router.visit('/live');
            });
        }

        return () => {
            if (liveChannel && liveId) {
                liveChannel.stopListening('.live.chat_message');
                echo.leave(`live.${liveId}`);
            }
            if (userChannel) {
                userChannel.stopListening('.realtime.live_terminated');
                userChannel.stopListening('.realtime.live_kicked');
            }
        };
    }, [activeStage?.public_id, auth.user?.public_id, realtime]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/live/start', { onSuccess: () => form.reset('title') });
    };

    const joinStage = (session: LiveSessionItem) => {
        router.post(`/live/${session.public_id}/join`);
    };

    const submitChat = (e: React.FormEvent) => {
        e.preventDefault();
        if (!activeStage || !chatForm.data.body.trim()) return;
        chatForm.post(`/live/${activeStage.public_id}/chat`, {
            preserveScroll: true,
            onSuccess: () => chatForm.reset('body'),
        });
    };

    const endHostStream = (publicId: string) => {
        router.post(`/live/${publicId}/end`);
    };

    return (
        <WorkspaceLayout title="Live Streams">
            <section className="cp-glass-panel p-5 sm:p-6 mb-6 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p className="text-xs cp-text-muted">Real-time broadcasts</p>
                    <h2 className="cp-display text-2xl sm:text-3xl leading-tight mt-0.5">Live Stage &amp; Streams</h2>
                </div>
                <div className="flex items-center gap-2 text-xs cp-text-muted">
                    <span className="cp-glass inline-flex items-center gap-1.5 rounded-full px-3 py-1 font-medium">
                        <Radio className="h-3.5 w-3.5" style={{ color: 'var(--cp-error)' }} />
                        {liveSessions.length} active {liveSessions.length === 1 ? 'stream' : 'streams'}
                    </span>
                </div>
            </section>

            {activeStage && (
                <div className="grid gap-5 lg:grid-cols-3 mb-6">
                    <div className="lg:col-span-2 space-y-3">
                        <AgoraLiveStage
                            appId={activeStage.rtc.app_id}
                            channelName={activeStage.rtc.channel_name}
                            rtcToken={activeStage.rtc.rtc_token}
                            uid={activeStage.rtc.uid}
                            role={activeStage.rtc.role}
                            title={activeStage.title}
                            onRenewToken={async () => {
                                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
                                const res = await fetch(`/live/${activeStage.public_id}/renew`, {
                                    method: 'POST',
                                    headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                                });
                                const data = await res.json();
                                return data?.rtc?.rtc_token ?? null;
                            }}
                            onLeave={() => router.get('/live')}
                        />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            {!activeStage.is_host && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        router.post('/reports', {
                                            target_type: 'live_session',
                                            target_public_id: activeStage.public_id,
                                            reason_code: 'policy_violation',
                                            details: 'Reported live session from viewer stage',
                                        })
                                    }
                                    className="cp-btn-secondary inline-flex items-center gap-1.5 rounded-[8px] px-3 py-2 text-xs font-medium"
                                >
                                    <Flag className="h-3.5 w-3.5" />
                                    <span>Report Live Stream</span>
                                </button>
                            )}
                            {activeStage.is_host && (
                                <div className="flex flex-wrap items-center gap-2 ml-auto">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            router.post(`/live/${activeStage.public_id}/chat-toggle`, {
                                                chat_disabled: !activeStage.chat_disabled,
                                            })
                                        }
                                        className="cp-btn-secondary inline-flex items-center gap-1.5 rounded-[8px] px-3 py-2 text-xs font-medium"
                                    >
                                        <MessageSquareOff className="h-3.5 w-3.5" />
                                        <span>{activeStage.chat_disabled ? 'Enable Chat' : 'Disable Chat'}</span>
                                    </button>
                                    {activeStage.status === 'reconnecting' ? (
                                        <button
                                            type="button"
                                            onClick={() => router.post(`/live/${activeStage.public_id}/reconnected`)}
                                            className="cp-btn-primary inline-flex items-center gap-1.5 rounded-[8px] px-3 py-2 text-xs font-medium"
                                        >
                                            <RefreshCw className="h-3.5 w-3.5" />
                                            <span>Resume Stream</span>
                                        </button>
                                    ) : (
                                        <button
                                            type="button"
                                            onClick={() => router.post(`/live/${activeStage.public_id}/reconnecting`)}
                                            className="cp-btn-secondary inline-flex items-center gap-1.5 rounded-[8px] px-3 py-2 text-xs font-medium"
                                        >
                                            <RefreshCw className="h-3.5 w-3.5" />
                                            <span>Pause / Reconnect (60s)</span>
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        onClick={() => endHostStream(activeStage.public_id)}
                                        className="cp-btn-secondary inline-flex items-center gap-1.5 rounded-[8px] px-4 py-2 text-xs font-semibold"
                                    >
                                        <Power className="h-3.5 w-3.5" style={{ color: 'var(--cp-error)' }} />
                                        <span>End Live Stream</span>
                                    </button>
                                </div>
                            )}
                        </div>
                        {activeStage.is_host && activeStage.participants && activeStage.participants.filter((p) => p.role !== 'host').length > 0 && (
                            <div className="cp-card p-3 space-y-2">
                                <p className="text-xs font-semibold">Active Viewers (Host Moderation)</p>
                                <div className="flex flex-wrap gap-2">
                                    {activeStage.participants
                                        .filter((p) => p.role !== 'host')
                                        .map((p) => (
                                            <div
                                                key={p.public_id}
                                                className="inline-flex items-center gap-2 rounded-[8px] border px-2.5 py-1 text-xs"
                                                style={{ borderColor: 'var(--cp-border)' }}
                                            >
                                                <span>@{p.username}</span>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.post(`/live/${activeStage.public_id}/kick`, {
                                                            target_public_id: p.public_id,
                                                            reason: 'Removed by live host',
                                                        })
                                                    }
                                                    style={{ color: 'var(--cp-error)' }}
                                                    title="Kick viewer"
                                                >
                                                    <UserX className="h-3.5 w-3.5" />
                                                </button>
                                            </div>
                                        ))}
                                </div>
                            </div>
                        )}
                    </div>

                    <section className="cp-glass-panel p-5 flex flex-col justify-between gap-3 min-h-[340px]">
                        <div className="flex items-center gap-2 border-b pb-2.5" style={{ borderColor: 'var(--cp-border)' }}>
                            <MessageSquare className="h-4 w-4" style={{ color: 'var(--cp-primary)' }} />
                            <h3 className="cp-display text-base">Live Chat</h3>
                        </div>

                        <div className="space-y-2 max-h-[240px] overflow-y-auto pr-1 flex-1">
                            {liveChat.length === 0 ? (
                                <p className="text-xs cp-text-muted">Say hello in live chat.</p>
                            ) : (
                                liveChat.map((msg) => (
                                    <div key={msg.public_id} className="cp-card-subtle px-3 py-2 text-xs">
                                        <span className="font-semibold">@{msg.username}: </span>
                                        <span>{msg.body}</span>
                                    </div>
                                ))
                            )}
                        </div>

                        {activeStage.chat_disabled ? (
                            <p className="text-xs cp-text-muted italic">Live chat is currently disabled by the host.</p>
                        ) : (
                            <form onSubmit={submitChat} className="flex gap-2">
                                <input
                                    type="text"
                                    value={chatForm.data.body}
                                    onChange={(e) => chatForm.setData('body', e.target.value)}
                                    placeholder="Send live message..."
                                    className="cp-input flex-1 text-xs py-1.5"
                                    maxLength={500}
                                />
                                <button
                                    type="submit"
                                    disabled={chatForm.processing}
                                    className="cp-btn-primary inline-flex items-center gap-1 rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                >
                                    <Send className="h-3.5 w-3.5" />
                                </button>
                            </form>
                        )}
                    </section>
                </div>
            )}

            {canGoLive && (
                <section className="cp-card p-6 mb-6 space-y-4">
                    <h2 className="cp-display text-xl">Go Live (Agora RTC)</h2>
                    <form onSubmit={submit} className="grid gap-3 md:grid-cols-3">
                        <input
                            type="text"
                            value={form.data.title}
                            onChange={(e) => form.setData('title', e.target.value)}
                            placeholder="Live stream title..."
                            className="cp-input md:col-span-2 text-sm"
                            required
                        />
                        <select
                            value={form.data.access_mode}
                            onChange={(e) => form.setData('access_mode', e.target.value)}
                            className="cp-input text-sm"
                        >
                            <option value="public">Public</option>
                            <option value="followers">Followers Only</option>
                            <option value="subscribers">Subscribers Only</option>
                        </select>
                        <input
                            type="datetime-local"
                            value={form.data.scheduled_for_utc}
                            onChange={(e) => form.setData('scheduled_for_utc', e.target.value)}
                            className="cp-input md:col-span-3 text-xs"
                            aria-label="Optional scheduled broadcast time (UTC)"
                        />
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="cp-btn-primary md:col-span-3 rounded-[10px] py-2.5 text-sm font-medium"
                        >
                            Start Live Stream
                        </button>
                    </form>
                </section>
            )}

            <section className="space-y-4">
                <div className="flex items-center justify-between">
                    <h2 className="cp-display text-xl">Live Now</h2>
                </div>
                {liveSessions.length === 0 ? (
                    <div className="cp-glass-panel p-8 text-center text-sm cp-text-muted">
                        No creators are currently live.
                    </div>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        {liveSessions.map((s) => (
                            <article key={s.public_id} className="cp-card cp-card-interactive p-5 space-y-3.5">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="cp-glass inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold">
                                        <Radio className="h-3.5 w-3.5" style={{ color: 'var(--cp-error)' }} />
                                        {s.status.toUpperCase()}
                                    </span>
                                    <StatusChip label={s.access_mode} tone="primary" />
                                </div>
                                <div className="flex items-center gap-3">
                                    <img
                                        src={resolveCreatorAvatar(s.creator_username)}
                                        alt={s.creator_name}
                                        className="h-11 w-11 rounded-full object-cover cp-live-ring shrink-0"
                                    />
                                    <div className="min-w-0 flex-1">
                                        <h3 className="font-semibold text-base truncate">{s.title}</h3>
                                        <div className="flex items-center justify-between gap-2 text-xs cp-text-muted mt-0.5">
                                            <span className="truncate">
                                                {s.creator_name} (@{s.creator_username})
                                            </span>
                                            <span className="cp-mono inline-flex items-center gap-1 shrink-0">
                                                <Users className="h-3.5 w-3.5" />
                                                {s.viewer_count_current} watching
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div className="flex gap-2 pt-1">
                                    <button
                                        type="button"
                                        onClick={() => joinStage(s)}
                                        className="cp-btn-primary flex-1 rounded-[10px] py-2 text-xs font-semibold"
                                    >
                                        {s.is_host ? 'Enter Host Stage' : 'Join Live Stage'}
                                    </button>
                                    {s.is_host && (
                                        <button
                                            type="button"
                                            onClick={() => endHostStream(s.public_id)}
                                            className="cp-btn-secondary rounded-[10px] px-3.5 py-2 text-xs font-semibold"
                                        >
                                            End
                                        </button>
                                    )}
                                </div>
                            </article>
                        ))}
                    </div>
                )}
            </section>
        </WorkspaceLayout>
    );
}
