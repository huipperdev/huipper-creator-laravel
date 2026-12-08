import React from 'react';
import { router } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { StatusChip } from '@/components/ui/FormField';

interface PayoutRow {
    public_id: string;
    creator_username: string;
    masked_destination: string | null;
    amount_formatted: string;
    status: string;
    requested_at_utc: string;
    review_reason: string | null;
}

export default function Payouts({
    payoutRequests,
    trialBalance,
}: {
    payoutRequests: PayoutRow[];
    trialBalance: { currency: string; balanced: boolean; total_debits_minor: number; total_credits_minor: number };
}) {
    const transition = (id: string, action: 'approve' | 'mark_paid' | 'reject') => {
        router.post(`/admin/payouts/${id}/transition`, {
            action,
            reason: `Admin finance payout ${action} verified`,
        });
    };

    return (
        <AdminLayout title="Creator Payout Queue & Settlement">
            <div className="space-y-6">
                <section className="cp-card p-5 flex items-center justify-between">
                    <span className="text-sm font-semibold">Ledger Conservation ({trialBalance.currency})</span>
                    <StatusChip
                        label={trialBalance.balanced ? 'Balanced' : 'Imbalanced'}
                        tone={trialBalance.balanced ? 'success' : 'error'}
                    />
                </section>

                <section className="cp-card divide-y text-sm">
                    {payoutRequests.length === 0 ? (
                        <div className="p-8 text-center cp-text-muted">No creator withdrawal requests in queue.</div>
                    ) : (
                        payoutRequests.map((p) => (
                            <div key={p.public_id} className="p-5 flex flex-wrap items-center justify-between gap-4">
                                <div>
                                    <p className="font-semibold">
                                        @{p.creator_username} • {p.amount_formatted}
                                    </p>
                                    <p className="text-xs cp-text-muted">
                                        Destination: {p.masked_destination ?? 'Masked'} • Requested: {p.requested_at_utc}
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <StatusChip
                                        label={p.status}
                                        tone={p.status === 'paid' ? 'success' : p.status === 'rejected' ? 'error' : 'warning'}
                                    />
                                    {p.status === 'reserved' && (
                                        <>
                                            <Button variant="secondary" onClick={() => transition(p.public_id, 'approve')}>
                                                Approve
                                            </Button>
                                            <Button variant="destructive" onClick={() => transition(p.public_id, 'reject')}>
                                                Reject & Release
                                            </Button>
                                        </>
                                    )}
                                    {p.status === 'approved' && (
                                        <Button onClick={() => transition(p.public_id, 'mark_paid')}>
                                            Mark Paid (Settled)
                                        </Button>
                                    )}
                                </div>
                            </div>
                        ))
                    )}
                </section>
            </div>
        </AdminLayout>
    );
}
