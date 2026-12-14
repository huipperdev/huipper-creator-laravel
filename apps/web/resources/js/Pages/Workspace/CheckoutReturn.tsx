import React, { useEffect } from 'react';
import { Link, router } from '@inertiajs/react';
import { CheckCircle2, Clock, XCircle } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { StatusChip } from '@/components/ui/FormField';

interface CheckoutOrderSummary {
    public_id: string;
    product_type: string;
    provider: string;
    status: string;
    gross_formatted: string;
    creator_username: string;
    creator_display_name: string;
    paid_at_utc: string | null;
}

export default function CheckoutReturn({
    order,
    canceled = false,
}: {
    order: CheckoutOrderSummary;
    canceled?: boolean;
}) {
    const isPaid = order.status === 'paid';
    const isPending = order.status === 'payment_pending' && !canceled;

    useEffect(() => {
        if (!isPending) return;
        const timer = window.setInterval(() => {
            router.reload({ only: ['order'] });
        }, 3000);

        return () => window.clearInterval(timer);
    }, [isPending]);

    return (
        <WorkspaceLayout title="Checkout Status">
            <section className="cp-card mx-auto max-w-lg p-6 space-y-5 text-center">
                <div className="flex justify-center">
                    {isPaid ? (
                        <CheckCircle2 className="h-12 w-12" style={{ color: 'var(--cp-success)' }} />
                    ) : canceled ? (
                        <XCircle className="h-12 w-12" style={{ color: 'var(--cp-error)' }} />
                    ) : (
                        <Clock className="h-12 w-12" style={{ color: 'var(--cp-primary)' }} />
                    )}
                </div>

                <div className="space-y-1">
                    <h2 className="text-xl font-bold">
                        {isPaid
                            ? 'Payment verified & access unlocked'
                            : canceled
                              ? 'Checkout canceled'
                              : 'Confirming payment with Stripe...'}
                    </h2>
                    <p className="text-sm cp-text-muted">
                        {isPaid
                            ? `Your ${order.product_type} purchase for @${order.creator_username} (${order.gross_formatted}) is active.`
                            : canceled
                              ? 'No charge was completed. You can retry checkout anytime from the creator profile.'
                              : 'We are awaiting authoritative webhook confirmation from Stripe. This page refreshes automatically.'}
                    </p>
                </div>

                <div
                    className="rounded-[12px] border p-4 text-left text-xs space-y-1.5"
                    style={{ borderColor: 'var(--cp-border)' }}
                >
                    <div className="flex items-center justify-between">
                        <span className="cp-text-muted">Order ID</span>
                        <code className="font-mono">{order.public_id}</code>
                    </div>
                    <div className="flex items-center justify-between">
                        <span className="cp-text-muted">Creator</span>
                        <span className="font-medium">
                            {order.creator_display_name} (@{order.creator_username})
                        </span>
                    </div>
                    <div className="flex items-center justify-between">
                        <span className="cp-text-muted">Amount</span>
                        <span className="font-semibold">{order.gross_formatted}</span>
                    </div>
                    <div className="flex items-center justify-between">
                        <span className="cp-text-muted">Status</span>
                        <StatusChip
                            label={order.status}
                            tone={isPaid ? 'success' : canceled ? 'error' : 'warning'}
                        />
                    </div>
                </div>

                <div className="flex flex-wrap justify-center gap-3">
                    <Link
                        href={`/c/${order.creator_username}`}
                        className="cp-btn-primary rounded-[10px] px-4 py-2 text-sm font-medium"
                    >
                        Back to @{order.creator_username}
                    </Link>
                    <Link
                        href="/purchases"
                        className="cp-btn-secondary rounded-[10px] px-4 py-2 text-sm font-medium"
                    >
                        View Receipts
                    </Link>
                </div>
            </section>
        </WorkspaceLayout>
    );
}
