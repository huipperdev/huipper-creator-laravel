import React from 'react';
import { Receipt } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { StatusChip } from '@/components/ui/FormField';

interface PurchaseOrderItem {
    public_id: string;
    creator_username: string;
    creator_display_name: string;
    product_type: string;
    channel: string;
    provider: string;
    status: string;
    currency: string;
    gross_formatted: string;
    tax_formatted: string;
    refunded_formatted: string | null;
    paid_at_utc: string | null;
    created_at_utc: string | null;
}

export default function Purchases({ orders }: { orders: PurchaseOrderItem[] }) {
    return (
        <WorkspaceLayout title="Purchases & Receipts">
            <section className="cp-card p-5 space-y-4">
                <div className="flex items-center gap-2">
                    <Receipt className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                    <div>
                        <h2 className="text-base font-semibold">Order History ({orders.length})</h2>
                        <p className="text-xs cp-text-muted">
                            Verified server receipts for subscriptions, pay-per-view posts, and paid messages.
                        </p>
                    </div>
                </div>

                {orders.length === 0 ? (
                    <p className="text-sm cp-text-muted py-6 text-center">
                        No purchases recorded yet. Explore creators in Discover to subscribe or unlock posts.
                    </p>
                ) : (
                    <div className="space-y-3">
                        {orders.map((o) => (
                            <article
                                key={o.public_id}
                                className="rounded-[12px] border p-4 flex flex-wrap items-center justify-between gap-3"
                                style={{ borderColor: 'var(--cp-border)' }}
                            >
                                <div className="space-y-1">
                                    <p className="text-sm font-semibold">
                                        {o.creator_display_name} (@{o.creator_username}) — {o.product_type.replace('_', ' ')}
                                    </p>
                                    <p className="text-xs cp-text-muted">
                                        Receipt #{o.public_id.slice(0, 12)} • {o.provider} ({o.channel}) •{' '}
                                        {o.paid_at_utc ? new Date(o.paid_at_utc).toLocaleDateString() : 'Pending'}
                                    </p>
                                </div>

                                <div className="flex items-center gap-3">
                                    <div className="text-right">
                                        <p className="text-sm font-bold">{o.gross_formatted}</p>
                                        {o.refunded_formatted && (
                                            <p className="text-[11px]" style={{ color: 'var(--cp-warning)' }}>
                                                Refunded: {o.refunded_formatted}
                                            </p>
                                        )}
                                    </div>
                                    <StatusChip
                                        label={o.status}
                                        tone={o.status === 'paid' ? 'success' : o.status === 'refunded' ? 'warning' : 'neutral'}
                                    />
                                </div>
                            </article>
                        ))}
                    </div>
                )}
            </section>
        </WorkspaceLayout>
    );
}
