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
                <table className="w-full text-left text-sm">
                    <thead className="border-b text-xs uppercase cp-text-muted">
                        <tr>
                            <th className="px-4 py-3">Creator & Story ID</th>
                            <th className="px-4 py-3">Audience</th>
                            <th className="px-4 py-3">State</th>
                            <th className="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {stories.map((s) => (
                            <tr key={s.public_id}>
                                <td className="px-4 py-3">
                                    <p className="font-semibold">@{s.creator_username}</p>
                                    <p className="text-xs font-mono cp-text-muted">{s.public_id}</p>
                                </td>
                                <td className="px-4 py-3 font-mono text-xs">{s.access_mode}</td>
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
