import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { StatusChip } from '@/components/ui/FormField';

interface ReportRow {
    public_id: string;
    reporter_username: string;
    target_type: string;
    target_public_id: string;
    target_version: number;
    reason_code: string;
    details: string | null;
    priority: string;
    status: string;
    sla_due_at_utc: string | null;
    resolution_outcome: string | null;
}

interface AppealRow {
    public_id: string;
    appellant_username: string;
    target_type: string;
    target_public_id: string;
    original_action: string;
    appeal_statement: string;
    status: string;
}

export default function Moderation({
    reports,
    appeals,
}: {
    reports: ReportRow[];
    appeals: AppealRow[];
}) {
    const [selectedIds, setSelectedIds] = useState<string[]>([]);
    const [bulkAction, setBulkAction] = useState<'quarantine' | 'remove' | 'dismiss'>('quarantine');
    const [bulkReason, setBulkReason] = useState('Bulk moderation policy enforcement');

    const toggleSelect = (id: string) => {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const submitBulkModeration = () => {
        if (selectedIds.length === 0 || !bulkReason.trim()) return;
        const items = reports
            .filter((r) => selectedIds.includes(r.public_id) && r.status === 'open')
            .map((r) => ({
                report_public_id: r.public_id,
                target_type: r.target_type,
                target_public_id: r.target_public_id,
                expected_version: r.target_version,
            }));
        if (items.length === 0) return;

        router.post(
            '/admin/moderation/bulk',
            {
                action_taken: bulkAction,
                reason: bulkReason.trim(),
                items,
            },
            {
                onSuccess: () => setSelectedIds([]),
            },
        );
    };

    const resolveReport = (reportId: string, action_taken: 'quarantine' | 'remove' | 'dismiss') => {
        router.post(`/admin/moderation/reports/${reportId}/resolve`, {
            action_taken,
            reason: `Moderator resolution (${action_taken}) after case review`,
        });
    };

    const resolveAppeal = (appealId: string, decision: 'upheld' | 'overturned') => {
        router.post(`/admin/moderation/appeals/${appealId}/resolve`, {
            decision,
            reason: `Independent appeal review (${decision})`,
        });
    };

    return (
        <AdminLayout title="Unified Moderation & Appeals Queue">
            <div className="space-y-6">
                <section className="cp-card p-6 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="text-lg font-bold">Content & User Reports (SLA Prioritized)</h2>
                        {selectedIds.length > 0 && (
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-xs font-semibold">{selectedIds.length} selected</span>
                                <select
                                    value={bulkAction}
                                    onChange={(e) => setBulkAction(e.target.value as 'quarantine' | 'remove' | 'dismiss')}
                                    className="cp-input py-1 text-xs"
                                >
                                    <option value="quarantine">Bulk Quarantine</option>
                                    <option value="remove">Bulk Remove</option>
                                    <option value="dismiss">Bulk Dismiss</option>
                                </select>
                                <input
                                    type="text"
                                    value={bulkReason}
                                    onChange={(e) => setBulkReason(e.target.value)}
                                    placeholder="Bulk audit reason..."
                                    className="cp-input py-1 text-xs w-52"
                                />
                                <Button type="button" onClick={submitBulkModeration}>
                                    Apply Bulk Action
                                </Button>
                            </div>
                        )}
                    </div>
                    <div className="divide-y text-sm">
                        {reports.length === 0 ? (
                            <p className="py-4 cp-text-muted">No open moderation reports.</p>
                        ) : (
                            reports.map((r) => (
                                <div key={r.public_id} className="py-4 flex flex-wrap items-center justify-between gap-4">
                                    <div className="flex items-start gap-3">
                                        {r.status === 'open' && (
                                            <input
                                                type="checkbox"
                                                aria-label={`Select report ${r.public_id}`}
                                                checked={selectedIds.includes(r.public_id)}
                                                onChange={() => toggleSelect(r.public_id)}
                                                className="mt-1 h-4 w-4"
                                            />
                                        )}
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <StatusChip
                                                    label={r.priority.toUpperCase()}
                                                    tone={
                                                        r.priority === 'critical'
                                                            ? 'error'
                                                            : r.priority === 'urgent'
                                                              ? 'warning'
                                                              : 'neutral'
                                                    }
                                                />
                                                <span className="font-semibold">
                                                    {r.target_type} ({r.target_public_id.slice(-8)})
                                                </span>
                                                <StatusChip label={r.status} tone="primary" />
                                            </div>
                                            <p className="text-xs cp-text-muted">
                                                Reason: {r.reason_code} • Reported by @{r.reporter_username} • SLA due:{' '}
                                                {r.sla_due_at_utc}
                                            </p>
                                        </div>
                                    </div>

                                    {r.status === 'open' && (
                                        <div className="flex gap-3 text-xs">
                                            <button
                                                type="button"
                                                onClick={() => resolveReport(r.public_id, 'quarantine')}
                                                className="font-semibold cp-link"
                                            >
                                                Quarantine
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => resolveReport(r.public_id, 'remove')}
                                                className="font-semibold"
                                                style={{ color: 'var(--cp-error)' }}
                                            >
                                                Remove
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => resolveReport(r.public_id, 'dismiss')}
                                                className="font-semibold cp-text-muted"
                                            >
                                                Dismiss
                                            </button>
                                        </div>
                                    )}
                                </div>
                            ))
                        )}
                    </div>
                </section>

                <section className="cp-card p-6 space-y-4">
                    <h2 className="text-lg font-bold">Moderation Appeals</h2>
                    <div className="divide-y text-sm">
                        {appeals.length === 0 ? (
                            <p className="py-4 cp-text-muted">No appeals submitted.</p>
                        ) : (
                            appeals.map((ap) => (
                                <div key={ap.public_id} className="py-4 flex flex-wrap items-center justify-between gap-4">
                                    <div className="space-y-1 max-w-xl">
                                        <p className="font-semibold">
                                            @{ap.appellant_username} appealing {ap.original_action} on {ap.target_type}
                                        </p>
                                        <p className="text-xs cp-text-muted">{ap.appeal_statement}</p>
                                    </div>
                                    {ap.status === 'pending' ? (
                                        <div className="flex gap-3 text-xs">
                                            <button
                                                type="button"
                                                onClick={() => resolveAppeal(ap.public_id, 'overturned')}
                                                className="font-semibold"
                                                style={{ color: 'var(--cp-success)' }}
                                            >
                                                Overturn & Restore
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => resolveAppeal(ap.public_id, 'upheld')}
                                                className="font-semibold cp-text-muted"
                                            >
                                                Uphold
                                            </button>
                                        </div>
                                    ) : (
                                        <StatusChip label={ap.status} tone="neutral" />
                                    )}
                                </div>
                            ))
                        )}
                    </div>
                </section>
            </div>
        </AdminLayout>
    );
}
