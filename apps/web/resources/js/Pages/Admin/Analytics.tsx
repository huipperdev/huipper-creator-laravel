import React from 'react';
import { router, useForm } from '@inertiajs/react';
import { Download, ShieldCheck } from 'lucide-react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { StatusChip } from '@/components/ui/FormField';

export default function AdminAnalytics({
    overview,
    exports,
    drills,
}: {
    overview: {
        total_users: number;
        approved_creators: number;
        active_subscriptions: number;
        estimated_mrr_minor: number;
        gmv_30d_minor: number;
        platform_revenue_30d_minor: number;
        pending_payouts_count: number;
        open_moderation_reports: number;
        open_support_tickets: number;
        active_live_streams: number;
        ledger_balanced: boolean;
    };
    exports: Array<{
        public_id: string;
        export_type: string;
        required_capability: string;
        status: string;
        row_count: number;
        requester_username: string;
    }>;
    drills: Array<{
        public_id: string;
        drill_type: string;
        status: string;
        ledger_balanced: boolean;
        duplicate_webhook_blocked: boolean;
        orders_checked: number;
    }>;
}) {
    const exportForm = useForm({ export_type: 'orders_ledger', reason: '' });

    const submitExport = (e: React.FormEvent) => {
        e.preventDefault();
        exportForm.post('/admin/analytics/exports', { onSuccess: () => exportForm.reset('reason') });
    };

    const runDrill = () => {
        const reason = window.prompt('Audit reason for running INT-13 webhook-replay & ledger reconciliation drill:');
        if (!reason || reason.trim().length < 5) return;
        router.post('/admin/analytics/drills', {
            drill_type: 'webhook_replay_reconciliation',
            reason,
        });
    };

    return (
        <AdminLayout title="Analytics, Exports & Reconciliation">
            <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div className="cp-card p-4">
                    <p className="text-xs cp-text-muted">Estimated MRR</p>
                    <p className="text-xl font-bold mt-1">${(overview.estimated_mrr_minor / 100).toFixed(2)}</p>
                </div>
                <div className="cp-card p-4">
                    <p className="text-xs cp-text-muted">30-Day GMV</p>
                    <p className="text-xl font-bold mt-1">${(overview.gmv_30d_minor / 100).toFixed(2)}</p>
                </div>
                <div className="cp-card p-4">
                    <p className="text-xs cp-text-muted">Active Subscriptions</p>
                    <p className="text-xl font-bold mt-1">{overview.active_subscriptions}</p>
                </div>
                <div className="cp-card p-4">
                    <p className="text-xs cp-text-muted">Double-Entry Ledger</p>
                    <div className="mt-2">
                        <StatusChip
                            label={overview.ledger_balanced ? 'BALANCED' : 'IMBALANCED'}
                            tone={overview.ledger_balanced ? 'success' : 'warning'}
                        />
                    </div>
                </div>
            </section>

            <section className="cp-card p-5 space-y-3">
                <h2 className="text-base font-semibold">Formula-Safe Permissioned CSV Exports (INT-12)</h2>
                <form onSubmit={submitExport} className="grid gap-3 md:grid-cols-3">
                    <select
                        value={exportForm.data.export_type}
                        onChange={(e) => exportForm.setData('export_type', e.target.value)}
                        className="cp-input text-sm"
                    >
                        <option value="orders_ledger">Orders & Ledger (finance)</option>
                        <option value="creator_payouts">Creator Payouts (finance)</option>
                        <option value="user_directory">User Directory (users)</option>
                        <option value="audit_trail">Audit Trail (audit_read)</option>
                    </select>
                    <input
                        type="text"
                        value={exportForm.data.reason}
                        onChange={(e) => exportForm.setData('reason', e.target.value)}
                        placeholder="Mandatory audit reason..."
                        className="cp-input text-sm"
                        required
                    />
                    <button
                        type="submit"
                        disabled={exportForm.processing}
                        className="cp-btn-primary rounded-[10px] px-4 py-2 text-sm font-medium"
                    >
                        Generate Export
                    </button>
                </form>

                <div className="space-y-2 pt-2">
                    {exports.map((ex) => (
                        <div
                            key={ex.public_id}
                            className="flex flex-wrap items-center justify-between gap-2 border-b py-2 text-sm"
                            style={{ borderColor: 'var(--cp-border)' }}
                        >
                            <span>
                                {ex.export_type} • {ex.row_count} rows • by @{ex.requester_username}
                            </span>
                            <a
                                href={`/admin/analytics/exports/${ex.public_id}`}
                                className="cp-btn-secondary inline-flex items-center gap-1.5 rounded-[8px] px-3 py-1 text-xs font-medium"
                            >
                                <Download className="h-3.5 w-3.5" />
                                <span>Download CSV</span>
                            </a>
                        </div>
                    ))}
                </div>
            </section>

            <section className="cp-card p-5 space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                        <ShieldCheck className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                        <h2 className="text-base font-semibold">Backup & Webhook-Replay Reconciliation Drills (INT-13)</h2>
                    </div>
                    <button
                        type="button"
                        onClick={runDrill}
                        className="cp-btn-primary rounded-[10px] px-4 py-2 text-xs font-medium"
                    >
                        Run Reconciliation Drill
                    </button>
                </div>

                {drills.length === 0 ? (
                    <p className="text-xs cp-text-muted">No reconciliation drills executed yet.</p>
                ) : (
                    drills.map((d) => (
                        <div
                            key={d.public_id}
                            className="flex flex-wrap items-center justify-between gap-2 border-b py-2 text-xs"
                            style={{ borderColor: 'var(--cp-border)' }}
                        >
                            <span>
                                {d.drill_type} • {d.orders_checked} orders checked • Replay Blocked:{' '}
                                {d.duplicate_webhook_blocked ? 'Yes' : 'No'}
                            </span>
                            <StatusChip label={d.status.toUpperCase()} tone={d.status === 'passed' ? 'success' : 'warning'} />
                        </div>
                    ))
                )}
            </section>
        </AdminLayout>
    );
}
