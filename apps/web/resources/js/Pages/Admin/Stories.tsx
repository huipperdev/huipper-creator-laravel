import React from 'react';
import { router } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { StatusChip } from '@/components/ui/FormField';

interface AdminStoryRow {
    public_id: string;
    creator_username: string;
    access_mode: string;
    state: string;
    is_active: boolean;
    retained_for_moderation: boolean;
    expires_at_utc: string | null;
}

export default function Stories({ stories }: { stories: AdminStoryRow[] }) {
    return (
        <AdminLayout title="Content / Stories Governance">
            <div className="cp-card overflow-x-auto">
                <table className="cp-table">
                    <thead>
                        <tr>
                            <th>Creator & Story ID</th>
                            <th>Audience</th>
                            <th>State</th>
                            <th className="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {stories.map((s) => (
                            <tr key={s.public_id}>
                                <td>
                                    <p className="font-medium">@{s.creator_username}</p>
                                    <p className="text-xs cp-mono cp-text-muted">{s.public_id}</p>
                                </td>
                                <td className="cp-mono text-xs">{s.access_mode}</td>
                                <td className="px-4 py-3">
                                    <StatusChip
                                        label={s.is_active ? 'Active (24h)' : s.state}
                                        tone={s.is_active ? 'success' : 'neutral'}
                                    />
                                </td>
                                <td className="px-4 py-3 text-right space-x-3 text-xs">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            router.post(`/admin/stories/${s.public_id}/moderate`, {
                                                action_taken: 'remove',
                                                reason: 'Removed story by moderation policy review',
                                            })
                                        }
                                        className="font-semibold"
                                        style={{ color: 'var(--cp-error)' }}
                                    >
                                        Remove
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </AdminLayout>
    );
}
