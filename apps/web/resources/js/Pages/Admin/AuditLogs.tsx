import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { FormField } from '@/components/ui/FormField';
import type { Paginated } from '@/types/platform';

interface AuditRow {
    public_id: string;
    actor_username: string;
    actor_role: string;
    action: string;
    target_type: string;
    target_public_id: string | null;
    reason: string | null;
    before_state: Record<string, unknown> | null;
    after_state: Record<string, unknown> | null;
    ip_address: string | null;
    created_at: string;
}

export default function AuditLogs({
    logs,
    filters,
}: {
    logs: Paginated<AuditRow>;
    filters: { action: string };
}) {
    const [action, setAction] = useState(filters.action);

    return (
        <AdminLayout title="Immutable Security & Operations Audit Trail">
            <div className="space-y-6">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get('/admin/audit-logs', { action }, { preserveState: true });
                    }}
                    className="cp-card p-4 flex flex-wrap items-end gap-3"
                >
                    <div className="flex-1 min-w-[240px]">
                        <FormField id="action_filter" label="Filter by action prefix">
                            <input
                                id="action_filter"
                                type="search"
                                value={action}
                                onChange={(e) => setAction(e.target.value)}
                                placeholder="e.g. branding.published or admin.user_suspended"
                                className="cp-input"
                            />
                        </FormField>
                    </div>
                    <Button type="submit" variant="secondary">
                        Search Logs
                    </Button>
                </form>

                <div className="cp-card divide-y">
                    {logs.data.length === 0 ? (
                        <div className="p-8 text-center text-sm cp-text-muted">No matching audit entries.</div>
                    ) : (
                        logs.data.map((log) => (
                            <div key={log.public_id} className="p-4 space-y-2 text-sm">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <code className="rounded px-2 py-0.5 text-xs font-bold cp-badge-primary">
                                            {log.action}
                                        </code>
                                        <span className="font-medium">@{log.actor_username}</span>
                                        <span className="text-xs cp-text-muted">({log.actor_role})</span>
                                    </div>
                                    <span className="text-xs font-mono cp-text-muted">{log.created_at}</span>
                                </div>
                                <p className="text-xs cp-text-muted">
                                    Target: <code>{log.target_type}</code>{' '}
                                    {log.target_public_id ? `(${log.target_public_id})` : ''}{' '}
                                    {log.reason ? `• Reason: "${log.reason}"` : ''}
                                </p>
                                {log.after_state && (
                                    <pre className="overflow-x-auto rounded-[10px] border p-2.5 text-[11px] font-mono cp-text-muted">
                                        {JSON.stringify(log.after_state, null, 2)}
                                    </pre>
                                )}
                            </div>
                        ))
                    )}
                </div>
            </div>
        </AdminLayout>
    );
}
