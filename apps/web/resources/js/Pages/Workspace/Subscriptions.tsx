import React from 'react';
import { router } from '@inertiajs/react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { Button } from '@/components/ui/Button';
import { StatusChip } from '@/components/ui/FormField';

interface SubscriptionRow {
    public_id: string;
    creator_username: string;
    creator_display_name: string;
    interval: string;
    price_formatted: string;
    status: string;
    cancel_at_period_end: boolean;
    paid_through_at_utc: string;
    provider: string;
}

interface OrderRow {
    public_id: string;
    creator_username: string;
    product_type: string;
    status: string;
    gross_formatted: string;
    paid_at_utc: string | null;
}

export default function Subscriptions({
    subscriptions = [],
    orders = [],
}: {
    subscriptions?: SubscriptionRow[];
    orders?: OrderRow[];
}) {
    return (
        <WorkspaceLayout title="Subscriptions & Purchase Receipts">
            <div className="space-y-6">
                <section className="cp-glass-panel p-6 space-y-4">
                    <div>
                        <h2 className="cp-display text-2xl">Active &amp; Past Creator Subscriptions</h2>
                        <p className="text-xs cp-text-muted">
                            Canceling stops future renewals while preserving access through your paid-through date. Following remains separate from subscribing.
                        </p>
                    </div>

                    {subscriptions.length === 0 ? (
                        <p className="text-sm cp-text-muted">No subscriptions yet.</p>
                    ) : (
                        <div className="divide-y text-sm">
                            {subscriptions.map((s) => (
                                <div key={s.public_id} className="py-4 flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <p className="font-semibold">
                                            {s.creator_display_name}{' '}
                                            <span className="cp-text-muted">@{s.creator_username}</span>
                                        </p>
                                        <p className="text-xs cp-text-muted">
                                            {s.price_formatted}/{s.interval} • Provider: {s.provider} • Paid through:{' '}
                                            {s.paid_through_at_utc}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <StatusChip
                                            label={s.status}
                                            tone={s.status === 'active' ? 'success' : 'warning'}
                                        />
                                        {s.status === 'active' && !s.cancel_at_period_end && (
                                            <Button
                                                variant="secondary"
                                                onClick={() =>
                                                    router.post(`/subscriptions/${s.public_id}/cancel`)
                                                }
                                            >
                                                Cancel Renewal
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                <section className="cp-glass-panel p-6 space-y-4">
                    <h2 className="cp-display text-2xl">Order History &amp; Receipts</h2>
                    {orders.length === 0 ? (
                        <p className="text-sm cp-text-muted">No orders recorded yet.</p>
                    ) : (
                        <div className="divide-y text-sm">
                            {orders.map((o) => (
                                <div key={o.public_id} className="py-3 flex items-center justify-between gap-3">
                                    <div>
                                        <p className="font-medium">
                                            {o.product_type} • @{o.creator_username}
                                        </p>
                                        <p className="text-xs font-mono cp-text-muted">
                                            {o.public_id} • {o.paid_at_utc ?? 'Pending verification'}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <span className="font-semibold">{o.gross_formatted}</span>
                                        <StatusChip
                                            label={o.status}
                                            tone={o.status === 'paid' ? 'success' : 'neutral'}
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </WorkspaceLayout>
    );
}
