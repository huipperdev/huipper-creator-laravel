import React, { useEffect, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { MessageSquare, Power, Radio, Send, Users } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { StatusChip } from '@/components/ui/FormField';
import { AgoraLiveStage } from '@/components/realtime/AgoraLiveStage';
import { getReverbEcho } from '@/lib/echo';
import type { SharedPageProps } from '@/types/platform';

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
    const form = useForm({ title: '', access_mode: 'public' });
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
        }

        return () => {
            if (liveChannel && liveId) {
                liveChannel.stopListening('.live.chat_message');
                echo.leave(`live.${liveId}`);
            }
            if (userChannel) {
                userChannel.stopListening('.realtime.live_terminated');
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
            {activeStage && (
                <div className="grid gap-4 lg:grid-cols-3">
                    <div className="lg:col-span-2 space-y-3">
                        <AgoraLiveStage
                            appId={activeStage.rtc.app_id}
                            channelName={activeStage.rtc.channel_name}
                            rtcToken={activeStage.rtc.rtc_token}
                            uid={activeStage.rtc.uid}
                            role={activeStage.rtc.role}
                            title={activeStage.title}
                            onLeave={() => router.get('/live')}
                        />
                        {activeStage.is_host && (
                            <div className="flex justify-end">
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

                    <section className="cp-card p-4 flex flex-col justify-between gap-3 min-h-[320px]">
                        <div className="flex items-center gap-2 border-b pb-2" style={{ borderColor: 'var(--cp-border)' }}>
                            <MessageSquare className="h-4 w-4" style={{ color: 'var(--cp-primary)' }} />
                            <h3 className="text-sm font-semibold">Live Chat</h3>
                        </div>

                        <div className="space-y-2 max-h-[240px] overflow-y-auto pr-1 flex-1">
                            {liveChat.length === 0 ? (
                                <p className="text-xs cp-text-muted">Say hello in live chat.</p>
                            ) : (
                                liveChat.map((msg) => (
                                    <div key={msg.public_id} className="text-xs">
                                        <span className="font-semibold">@{msg.username}: </span>
                                        <span>{msg.body}</span>
                                    </div>
                                ))
                            )}
                        </div>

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
                    </section>
                </div>
            )}

            {canGoLive && (
                <section className="cp-card p-5 space-y-3">
                    <h2 className="text-base font-semibold">Go Live (Agora RTC)</h2>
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

            <section className="space-y-3">
                <h2 className="text-base font-semibold">Live Now</h2>
                {liveSessions.length === 0 ? (
                    <div className="cp-card p-6 text-sm cp-text-muted">No creators are currently live.</div>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        {liveSessions.map((s) => (
                            <article key={s.public_id} className="cp-card p-4 space-y-2">
                                <div className="flex items-center justify-between">
                                    <span className="inline-flex items-center gap-1.5 text-xs font-semibold">
                                        <Radio className="h-3.5 w-3.5" style={{ color: 'var(--cp-error)' }} />
                                        {s.status.toUpperCase()}
                                    </span>
                                    <StatusChip label={s.access_mode} tone="primary" />
                                </div>
                                <h3 className="font-semibold">{s.title}</h3>
                                <div className="flex items-center justify-between text-xs cp-text-muted">
                                    <span>
                                        {s.creator_name} (@{s.creator_username})
                                    </span>
                                    <span className="inline-flex items-center gap-1">
                                        <Users className="h-3.5 w-3.5" />
                                        {s.viewer_count_current} watching
                                    </span>
                                </div>
                                <div className="flex gap-2">
                                    <button
                                        type="button"
                                        onClick={() => joinStage(s)}
                                        className="cp-btn-primary flex-1 rounded-[8px] py-1.5 text-xs font-medium"
                                    >
                                        {s.is_host ? 'Enter Host Stage' : 'Join Live Stage'}
                                    </button>
                                    {s.is_host && (
                                        <button
                                            type="button"
                                            onClick={() => endHostStream(s.public_id)}
                                            className="cp-btn-secondary rounded-[8px] px-3 py-1.5 text-xs font-medium"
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
