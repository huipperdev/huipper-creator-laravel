import React from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { Button } from '@/components/ui/Button';
import { FormField, StatusChip } from '@/components/ui/FormField';
import type { SharedPageProps } from '@/types/platform';

interface MoneyView {
    amount_minor: number;
    currency: string;
    formatted: string;
}

interface EarningsSummary {
    currency: string;
    gross_sales: MoneyView;
    provider_fees: MoneyView;
    platform_commission: MoneyView;
    refunds: MoneyView;
    pending_earnings: MoneyView;
    available_balance: MoneyView;
    reserved_for_payout: MoneyView;
    dispute_reserve: MoneyView;
    paid_out_total: MoneyView;
}

interface PayoutItem {
    public_id: string;
    amount_formatted: string;
    status: string;
    masked_destination: string | null;
    requested_at_utc: string;
    review_reason: string | null;
}

export default function Earnings({
    summary,
    plans = [],
    destinations = [],
    payoutHistory = [],
}: {
    summary: EarningsSummary;
    plans?: Array<{ interval: string; version: number; price: MoneyView; benefit_description: string }>;
    destinations?: Array<{ public_id: string; masked_label: string; verification_status: string; cooling_until_utc: string | null }>;
    payoutHistory?: PayoutItem[];
}) {
    const { auth } = usePage<SharedPageProps>().props;
    const weekly = plans.find((p) => p.interval === 'weekly');
    const monthly = plans.find((p) => p.interval === 'monthly');

    const planForm = useForm({
        weekly_price_minor: weekly?.price.amount_minor ?? 499,
        monthly_price_minor: monthly?.price.amount_minor ?? 1499,
        benefit_description:
            monthly?.benefit_description ??
            'Full access to subscriber-only posts, 24-hour subscriber stories, and live sessions.',
    });

    const destForm = useForm({
        provider: 'stripe_connect',
        provider_account_ref: 'acct_sandbox_creator',
        masked_label: 'Bank •••• 4242',
        country_code: 'US',
    });

    const connectForm = useForm({
        country_code: 'US',
        currency: summary.currency || 'USD',
    });

    const withdrawForm = useForm({
        amount_minor: summary.available_balance.amount_minor || 5000,
    });

    return (
        <WorkspaceLayout title="Creator Earnings, Plans & Payouts">
            <div className="space-y-6">
                <section className="cp-glass-panel p-6 space-y-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="cp-display text-2xl">Ledger Receivables ({summary.currency})</h2>
                            <p className="text-xs cp-text-muted mt-1">
                                Creator balances are settled receivables (not a consumer wallet). Pending earnings move to Available after the settlement hold.
                            </p>
                        </div>
                        <a
                            href="/studio/earnings/statement.csv"
                            className="cp-btn-secondary inline-flex min-h-[38px] items-center gap-2 rounded-[10px] px-4 text-xs font-semibold"
                        >
                            <Download className="h-3.5 w-3.5" strokeWidth={1.5} />
                            <span>Download CSV Statement</span>
                        </a>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 text-sm">
                        <div className="cp-card-subtle p-4" style={{ borderColor: 'var(--cp-primary)' }}>
                            <p className="text-xs cp-text-muted">Available for Payout</p>
                            <p className="cp-mono text-xl font-medium mt-1">{summary.available_balance.formatted}</p>
                        </div>
                        <div className="cp-card-subtle p-4">
                            <p className="text-xs cp-text-muted">Pending Settlement</p>
                            <p className="cp-mono text-xl font-medium mt-1">{summary.pending_earnings.formatted}</p>
                        </div>
                        <div className="cp-card-subtle p-4">
                            <p className="text-xs cp-text-muted">Gross Sales</p>
                            <p className="cp-mono text-xl font-medium mt-1">{summary.gross_sales.formatted}</p>
                        </div>
                        <div className="cp-card-subtle p-4">
                            <p className="text-xs cp-text-muted">Total Paid Out</p>
                            <p className="cp-mono text-xl font-medium mt-1">{summary.paid_out_total.formatted}</p>
                        </div>
                    </div>
                </section>

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        planForm.post('/studio/plans');
                    }}
                    className="cp-card p-6 space-y-4"
                >
                    <h2 className="cp-display text-xl">Weekly &amp; Monthly Subscription Pricing (Immutable Versions)</h2>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="weekly_minor"
                            label="Weekly price (minor cents)"
                            helpText="e.g. 499 = $4.99/week"
                            error={planForm.errors.weekly_price_minor}
                        >
                            <input
                                id="weekly_minor"
                                type="number"
                                value={planForm.data.weekly_price_minor}
                                onChange={(e) => planForm.setData('weekly_price_minor', Number(e.target.value))}
                                className="cp-input"
                            />
                        </FormField>
                        <FormField
                            id="monthly_minor"
                            label="Monthly price (minor cents)"
                            helpText="e.g. 1499 = $14.99/month"
                            error={planForm.errors.monthly_price_minor}
                        >
                            <input
                                id="monthly_minor"
                                type="number"
                                value={planForm.data.monthly_price_minor}
                                onChange={(e) => planForm.setData('monthly_price_minor', Number(e.target.value))}
                                className="cp-input"
                            />
                        </FormField>
                    </div>
                    <FormField
                        id="benefit_desc"
                        label="Shared member benefit description"
                        required
                        error={planForm.errors.benefit_description}
                    >
                        <textarea
                            id="benefit_desc"
                            rows={2}
                            value={planForm.data.benefit_description}
                            onChange={(e) => planForm.setData('benefit_description', e.target.value)}
                            className="cp-input"
                        />
                    </FormField>
                    <Button type="submit" loading={planForm.processing}>
                        Publish Plan Version
                    </Button>
                </form>

                <div className="grid gap-6 lg:grid-cols-2">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            destForm.post('/studio/payout-destination');
                        }}
                        className="cp-card p-6 space-y-4"
                    >
                        <h2 className="cp-display text-xl">Payout Onboarding &amp; Destination (Step-Up Required)</h2>
                        {destinations.length > 0 && (
                            <p className="text-xs cp-text-muted">
                                Active destination: <strong>{destinations[0].masked_label}</strong> (
                                {destinations[0].verification_status})
                            </p>
                        )}
                        <div className="cp-card-subtle p-4 space-y-3">
                            <p className="text-xs font-semibold">Stripe Connect Express Onboarding</p>
                            <div className="flex flex-wrap items-end gap-2">
                                <FormField id="connect_country" label="Country (ISO-2)">
                                    <input
                                        id="connect_country"
                                        type="text"
                                        maxLength={2}
                                        value={connectForm.data.country_code}
                                        onChange={(e) => connectForm.setData('country_code', e.target.value.toUpperCase())}
                                        className="cp-input w-24 uppercase"
                                    />
                                </FormField>
                                <Button
                                    type="button"
                                    loading={connectForm.processing}
                                    disabled={!auth.user?.step_up_active}
                                    disabledReason="Complete Step-Up verification in Settings first."
                                    onClick={() => connectForm.post('/studio/payout-onboarding')}
                                >
                                    Connect Stripe Express
                                </Button>
                            </div>
                        </div>
                        <FormField id="dest_label" label="Manual / Masked display label" required>
                            <input
                                id="dest_label"
                                type="text"
                                value={destForm.data.masked_label}
                                onChange={(e) => destForm.setData('masked_label', e.target.value)}
                                className="cp-input"
                            />
                        </FormField>
                        <Button
                            type="submit"
                            variant="secondary"
                            loading={destForm.processing}
                            disabled={!auth.user?.step_up_active}
                            disabledReason="Complete Step-Up verification in Settings before changing payout destinations."
                        >
                            Save Payout Destination
                        </Button>
                    </form>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            withdrawForm.post('/studio/payouts');
                        }}
                        className="cp-card p-6 space-y-4"
                    >
                        <h2 className="cp-display text-xl">Request Withdrawal</h2>
                        <FormField
                            id="wd_minor"
                            label="Amount to withdraw (minor cents)"
                            helpText="Minimum $50.00 (5000). Atomically reserved on submit."
                            error={withdrawForm.errors.amount_minor}
                        >
                            <input
                                id="wd_minor"
                                type="number"
                                min={100}
                                value={withdrawForm.data.amount_minor}
                                onChange={(e) => withdrawForm.setData('amount_minor', Number(e.target.value))}
                                className="cp-input"
                            />
                        </FormField>
                        <Button
                            type="submit"
                            loading={withdrawForm.processing}
                            disabled={summary.available_balance.amount_minor < 5000 || destinations.length === 0}
                            disabledReason="Requires verified payout destination and at least $50.00 available balance."
                        >
                            Request Payout
                        </Button>
                    </form>
                </div>

                {payoutHistory.length > 0 && (
                    <section className="cp-glass-panel p-6 space-y-3">
                        <h2 className="cp-display text-xl">Withdrawal History</h2>
                        <div className="space-y-2.5 text-sm">
                            {payoutHistory.map((p) => (
                                <div key={p.public_id} className="cp-card-subtle px-4 py-3 flex items-center justify-between gap-3">
                                    <div>
                                        <p className="font-semibold">
                                            {p.amount_formatted} &rarr; {p.masked_destination ?? 'Destination'}
                                        </p>
                                        <p className="text-xs cp-text-muted">{p.review_reason ?? p.requested_at_utc}</p>
                                    </div>
                                    <StatusChip
                                        label={p.status}
                                        tone={p.status === 'paid' ? 'success' : p.status === 'rejected' ? 'error' : 'warning'}
                                    />
                                </div>
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </WorkspaceLayout>
    );
}
