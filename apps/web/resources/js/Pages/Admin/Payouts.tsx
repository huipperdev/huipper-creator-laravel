import React from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { FormField, StatusChip } from '@/components/ui/FormField';
import type { SharedPageProps } from '@/types/platform';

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
    const { auth } = usePage<SharedPageProps>().props;
    const adjustForm = useForm({
        creator_public_id: '',
        direction: 'credit' as 'credit' | 'debit',
        amount_minor: 500,
        currency: trialBalance.currency || 'USD',
        reason: '',
    });

    const transition = (id: string, action: 'approve' | 'mark_paid' | 'reject' | 'fail') => {
        router.post(`/admin/payouts/${id}/transition`, {
            action,
            reason: `Admin finance payout ${action} verified`,
        });
    };

    const retryPayout = (id: string) => {
        router.post(`/admin/payouts/${id}/retry`, {
            reason: 'Admin finance retry after payout destination resolution',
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
                                        tone={p.status === 'paid' ? 'success' : p.status === 'rejected' || p.status === 'failed' ? 'error' : 'warning'}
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
                                        <>
                                            <Button onClick={() => transition(p.public_id, 'mark_paid')}>
                                                Mark Paid (Transfer)
                                            </Button>
                                            <Button variant="destructive" onClick={() => transition(p.public_id, 'fail')}>
                                                Mark Failed
                                            </Button>
                                        </>
                                    )}
                                    {p.status === 'failed' && (
                                        <Button variant="secondary" onClick={() => retryPayout(p.public_id)}>
                                            Retry Failed Payout
                                        </Button>
                                    )}
                                </div>
                            </div>
                        ))
                    )}
                </section>

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        adjustForm.post('/admin/payouts/manual-adjustment', {
                            onSuccess: () => adjustForm.reset('creator_public_id', 'reason'),
                        });
                    }}
                    className="cp-card p-6 space-y-4"
                >
                    <div>
                        <h2 className="text-base font-bold">Manual Double-Entry Ledger Adjustment (Step-Up Required)</h2>
                        <p className="text-xs cp-text-muted">
                            Posts a balanced debit/credit journal between platform revenue and creator available liability.
                        </p>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-4">
                        <FormField id="adj_creator" label="Creator Public ULID" required error={adjustForm.errors.creator_public_id}>
                            <input
                                id="adj_creator"
                                type="text"
                                required
                                value={adjustForm.data.creator_public_id}
                                onChange={(e) => adjustForm.setData('creator_public_id', e.target.value)}
                                placeholder="26-char ULID"
                                className="cp-input font-mono text-xs"
                            />
                        </FormField>
                        <FormField id="adj_dir" label="Direction" required>
                            <select
                                id="adj_dir"
                                value={adjustForm.data.direction}
                                onChange={(e) => adjustForm.setData('direction', e.target.value as 'credit' | 'debit')}
                                className="cp-input"
                            >
                                <option value="credit">Credit Creator (+)</option>
                                <option value="debit">Debit Creator (-)</option>
                            </select>
                        </FormField>
                        <FormField id="adj_minor" label="Amount (minor cents)" required error={adjustForm.errors.amount_minor}>
                            <input
                                id="adj_minor"
                                type="number"
                                min={1}
                                value={adjustForm.data.amount_minor}
                                onChange={(e) => adjustForm.setData('amount_minor', Number(e.target.value))}
                                className="cp-input"
                            />
                        </FormField>
                        <FormField id="adj_curr" label="Currency" required>
                            <input
                                id="adj_curr"
                                type="text"
                                maxLength={3}
                                value={adjustForm.data.currency}
                                onChange={(e) => adjustForm.setData('currency', e.target.value.toUpperCase())}
                                className="cp-input uppercase"
                            />
                        </FormField>
                    </div>
                    <FormField id="adj_reason" label="Mandatory finance audit reason" required error={adjustForm.errors.reason}>
                        <input
                            id="adj_reason"
                            type="text"
                            required
                            value={adjustForm.data.reason}
                            onChange={(e) => adjustForm.setData('reason', e.target.value)}
                            placeholder="Reconciliation reference / ticket ID..."
                            className="cp-input"
                        />
                    </FormField>
                    <Button
                        type="submit"
                        loading={adjustForm.processing}
                        disabled={!auth.user?.step_up_active}
                        disabledReason="Complete Step-Up Verification in the top bar first."
                    >
                        Post Manual Ledger Adjustment
                    </Button>
                </form>
            </div>
        </AdminLayout>
    );
}
