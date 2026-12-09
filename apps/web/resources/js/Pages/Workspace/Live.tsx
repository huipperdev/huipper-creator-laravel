import React, { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Radio, Users } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { StatusChip } from '@/components/ui/FormField';
import { AgoraLiveStage } from '@/components/realtime/AgoraLiveStage';

interface LiveSessionItem {
    public_id: string;
    title: string;
    access_mode: string;
    status: string;
    viewer_count_current: number;
    creator_username: string;
    creator_name: string;
}

export default function Live({
    liveSessions,
    canGoLive,
}: {
    liveSessions: LiveSessionItem[];
    canGoLive: boolean;
}) {
    const form = useForm({ title: '', access_mode: 'public' });
    const [activeStage, setActiveStage] = useState<{
        title: string;
        appId: string;
        channelName: string;
        rtcToken: string;
        uid: string;
        role: 'publisher' | 'subscriber';
    } | null>(null);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/live/start', { onSuccess: () => form.reset('title') });
    };

    const joinStage = (session: LiveSessionItem) => {
        setActiveStage({
            title: session.title,
            appId: 'agora_sandbox_app',
            channelName: `live_${session.public_id.toLowerCase()}`,
            rtcToken: '007sandbox_session_token',
            uid: session.creator_username,
            role: 'subscriber',
        });
    };

    return (
        <WorkspaceLayout title="Live Streams">
            {activeStage && (
                <AgoraLiveStage
                    appId={activeStage.appId}
                    channelName={activeStage.channelName}
                    rtcToken={activeStage.rtcToken}
                    uid={activeStage.uid}
                    role={activeStage.role}
                    title={activeStage.title}
                    onLeave={() => setActiveStage(null)}
                />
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
                                <button
                                    type="button"
                                    onClick={() => joinStage(s)}
                                    className="cp-btn-primary w-full rounded-[8px] py-1.5 text-xs font-medium"
                                >
                                    Join Live Stage
                                </button>
                            </article>
                        ))}
                    </div>
                )}
            </section>
        </WorkspaceLayout>
    );
}
