import React from 'react';
import { router } from '@inertiajs/react';
import { Users } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { StatusChip } from '@/components/ui/FormField';

export default function Audience({
    subscribers,
    followers,
}: {
    subscribers: Array<{
        public_id: string;
        fan_public_id: string | null;
        fan_username: string;
        fan_display_name: string;
        interval: string;
        status: string;
        paid_through_at_utc: string | null;
    }>;
    followers: Array<{
        public_id: string;
        username: string;
        display_name: string;
        followed_at_utc: string;
    }>;
}) {
    const blockUser = (publicId: string | null, username: string) => {
        if (!publicId) return;
        if (!window.confirm(`Block @${username}? They will lose access to messaging and discovery.`)) return;
        router.post(`/users/${publicId}/block`);
    };

    return (
        <WorkspaceLayout title="Creator Audience">
            <div className="grid gap-4 md:grid-cols-2">
                <section className="cp-glass-panel p-6 space-y-3">
                    <div className="flex items-center gap-2">
                        <Users className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                        <h2 className="cp-display text-xl">Active Subscribers ({subscribers.length})</h2>
                    </div>
                    <p className="text-xs cp-text-muted">
                        Fan payment methods and personal billing details are never exposed to creators.
                    </p>
                    {subscribers.length === 0 ? (
                        <p className="text-xs cp-text-muted py-4">No active subscribers yet.</p>
                    ) : (
                        subscribers.map((s) => (
                            <div
                                key={s.public_id}
                                className="flex items-center justify-between border-b py-2.5 text-sm"
                                style={{ borderColor: 'var(--cp-border)' }}
                            >
                                <div>
                                    <p className="font-medium">{s.fan_display_name}</p>
                                    <p className="text-xs cp-text-muted">
                                        @{s.fan_username} • {s.interval}
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    <StatusChip label={s.status} tone={s.status === 'active' ? 'success' : 'warning'} />
                                    <button
                                        type="button"
                                        onClick={() => blockUser(s.fan_public_id, s.fan_username)}
                                        className="cp-btn-secondary rounded-[8px] px-2.5 py-1 text-xs"
                                    >
                                        Block
                                    </button>
                                </div>
                            </div>
                        ))
                    )}
                </section>

                <section className="cp-glass-panel p-6 space-y-3">
                    <h2 className="cp-display text-xl">Followers ({followers.length})</h2>
                    {followers.length === 0 ? (
                        <p className="text-xs cp-text-muted py-4">No followers yet.</p>
                    ) : (
                        followers.map((f) => (
                            <div
                                key={f.public_id}
                                className="flex items-center justify-between border-b py-2.5 text-sm"
                                style={{ borderColor: 'var(--cp-border)' }}
                            >
                                <div>
                                    <p className="font-medium">{f.display_name}</p>
                                    <p className="text-xs cp-text-muted">@{f.username}</p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => blockUser(f.public_id, f.username)}
                                    className="cp-btn-secondary rounded-[8px] px-2.5 py-1 text-xs"
                                >
                                    Block
                                </button>
                            </div>
                        ))
                    )}
                </section>
            </div>
        </WorkspaceLayout>
    );
}
