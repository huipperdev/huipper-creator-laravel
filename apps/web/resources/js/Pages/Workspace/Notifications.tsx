import React from 'react';
import { router } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { StatusChip } from '@/components/ui/FormField';

interface NotificationItem {
    public_id: string;
    category: string;
    title: string;
    body: string;
    action_url: string | null;
    is_read: boolean;
    created_at_utc: string;
}

export default function Notifications({
    unreadCount,
    notifications,
}: {
    unreadCount: number;
    notifications: NotificationItem[];
}) {
    return (
        <WorkspaceLayout title="Notifications">
            <div className="cp-glass-panel p-4 flex items-center justify-between">
                <div className="flex items-center gap-2 text-sm font-medium">
                    <Bell className="h-4 w-4" style={{ color: 'var(--cp-primary)' }} />
                    <span className="cp-display text-lg">{unreadCount} unread</span>
                </div>
                {unreadCount > 0 && (
                    <button
                        type="button"
                        onClick={() => router.post('/notifications/read-all')}
                        className="cp-btn-secondary inline-flex items-center gap-1.5 rounded-[10px] px-3 py-1.5 text-xs font-medium"
                    >
                        <CheckCheck className="h-4 w-4" />
                        <span>Mark all read</span>
                    </button>
                )}
            </div>

            <div className="space-y-2.5">
                {notifications.length === 0 ? (
                    <div className="cp-glass-panel p-8 text-center text-sm cp-text-muted">You are all caught up.</div>
                ) : (
                    notifications.map((n) => (
                        <div
                            key={n.public_id}
                            className="cp-card cp-card-interactive p-4 flex items-start justify-between gap-3"
                            style={{ opacity: n.is_read ? 0.78 : 1 }}
                        >
                            <div className="space-y-1">
                                <p className="text-sm font-semibold">{n.title}</p>
                                <p className="text-xs cp-text-muted">{n.body}</p>
                            </div>
                            <StatusChip label={n.category} tone={n.is_read ? 'neutral' : 'primary'} />
                        </div>
                    ))
                )}
            </div>
        </WorkspaceLayout>
    );
}
