import React from 'react';
import { router } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { StatusChip } from '@/components/ui/FormField';

interface AdminPostRow {
    public_id: string;
    version: number;
    creator_username: string;
    access_mode: string;
    state: string;
    teaser_text: string | null;
    has_purchases: boolean;
    published_at_utc: string | null;
}

export default function Posts({ posts }: { posts: AdminPostRow[] }) {
    const moderate = (post: AdminPostRow, action_taken: 'quarantine' | 'remove' | 'restore') => {
        router.post(`/admin/posts/${post.public_id}/moderate`, {
            action_taken,
            expected_version: post.version,
            reason: `Admin content review action (${action_taken})`,
        });
    };

    return (
        <AdminLayout title="Content / Posts Governance">
            <div className="cp-card overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="border-b text-xs uppercase cp-text-muted">
                        <tr>
                            <th className="px-4 py-3">Post & Creator</th>
                            <th className="px-4 py-3">Mode</th>
                            <th className="px-4 py-3">State</th>
                            <th className="px-4 py-3 text-right">Moderation Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {posts.map((p) => (
                            <tr key={p.public_id}>
                                <td className="px-4 py-3">
                                    <p className="font-semibold">
                                        @{p.creator_username} • v{p.version}
                                    </p>
                                    <p className="text-xs cp-text-muted truncate max-w-md">
                                        {p.teaser_text ?? p.public_id}
                                    </p>
                                </td>
                                <td className="px-4 py-3 font-mono text-xs">{p.access_mode}</td>
                                <td className="px-4 py-3">
                                    <StatusChip
                                        label={p.state}
                                        tone={
                                            p.state === 'published'
                                                ? 'success'
                                                : p.state === 'removed' || p.state === 'quarantined'
                                                  ? 'error'
                                                  : 'warning'
                                        }
                                    />
                                </td>
                                <td className="px-4 py-3 text-right space-x-3 text-xs">
                                    <button
                                        type="button"
                                        onClick={() => moderate(p, 'quarantine')}
                                        className="font-semibold cp-link"
                                    >
                                        Quarantine
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => moderate(p, 'remove')}
                                        className="font-semibold"
                                        style={{ color: 'var(--cp-error)' }}
                                    >
                                        Remove
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => moderate(p, 'restore')}
                                        className="font-semibold"
                                        style={{ color: 'var(--cp-success)' }}
                                    >
                                        Restore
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
