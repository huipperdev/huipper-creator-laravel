import React from 'react';
import { router } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { StatusChip } from '@/components/ui/FormField';

export default function AdminCommunications({
    liveSessions,
    conversations,
}: {
    liveSessions: Array<{
        public_id: string;
        title: string;
        creator_username: string;
        access_mode: string;
        status: string;
        viewer_count_current: number;
    }>;
    conversations: Array<{
        public_id: string;
        fan_username: string;
        creator_username: string;
        is_locked_by_moderation: boolean;
    }>;
}) {
    const terminateLive = (publicId: string) => {
        const reason = window.prompt('Mandatory moderation reason for live termination:');
        if (!reason || reason.trim().length < 5) return;
        router.post(`/admin/communications/live/${publicId}/terminate`, { reason });
    };

    const lockConversation = (publicId: string) => {
        const reason = window.prompt('Mandatory moderation reason for locking conversation:');
        if (!reason || reason.trim().length < 5) return;
        router.post(`/admin/communications/conversations/${publicId}/lock`, { reason });
    };

    return (
        <AdminLayout title="Live & Messaging Moderation">
            <section className="cp-card p-5 space-y-3">
                <h2 className="text-base font-semibold">Live Sessions Monitor (INT-08)</h2>
                <div className="space-y-2">
                    {liveSessions.length === 0 ? (
                        <p className="text-xs cp-text-muted">No live sessions recorded.</p>
                    ) : (
                        liveSessions.map((s) => (
                            <div
                                key={s.public_id}
                                className="flex flex-wrap items-center justify-between gap-2 border-b py-2.5 text-sm"
                                style={{ borderColor: 'var(--cp-border)' }}
                            >
                                <div>
                                    <p className="font-medium">{s.title}</p>
                                    <p className="text-xs cp-text-muted">
                                        @{s.creator_username} • {s.access_mode} • {s.viewer_count_current} viewers
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    <StatusChip
                                        label={s.status}
                                        tone={s.status === 'live' ? 'success' : 'warning'}
                                    />
                                    {s.status === 'live' && (
                                        <button
                                            type="button"
                                            onClick={() => terminateLive(s.public_id)}
                                            className="cp-btn-secondary rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                        >
                                            Terminate Live
                                        </button>
                                    )}
                                </div>
                            </div>
                        ))
                    )}
                </div>
            </section>

            <section className="cp-card p-5 space-y-3">
                <h2 className="text-base font-semibold">1:1 Conversations</h2>
                <div className="space-y-2">
                    {conversations.length === 0 ? (
                        <p className="text-xs cp-text-muted">No conversations yet.</p>
                    ) : (
                        conversations.map((c) => (
                            <div
                                key={c.public_id}
                                className="flex items-center justify-between border-b py-2 text-sm"
                                style={{ borderColor: 'var(--cp-border)' }}
                            >
                                <span>
                                    @{c.fan_username} ↔ @{c.creator_username}
                                </span>
                                <div className="flex items-center gap-2">
                                    <StatusChip
                                        label={c.is_locked_by_moderation ? 'Locked' : 'Active'}
                                        tone={c.is_locked_by_moderation ? 'warning' : 'success'}
                                    />
                                    {!c.is_locked_by_moderation && (
                                        <button
                                            type="button"
                                            onClick={() => lockConversation(c.public_id)}
                                            className="cp-btn-secondary rounded-[8px] px-3 py-1 text-xs font-medium"
                                        >
                                            Lock Thread
                                        </button>
                                    )}
                                </div>
                            </div>
                        ))
                    )}
                </div>
            </section>
        </AdminLayout>
    );
}
