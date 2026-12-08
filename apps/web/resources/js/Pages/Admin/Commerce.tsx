import React from 'react';
import { router } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { StatusChip } from '@/components/ui/FormField';

interface TrialBalance {
    currency: string;
    total_debits_minor: number;
    total_credits_minor: number;
    balanced: boolean;
}

interface GatewayRow {
    public_id: string;
    code: string;
    display_name: string;
    channel: string;
    mode: string;
    enabled: boolean;
}

interface OrderRow {
    public_id: string;
    buyer_username: string;
    creator_username: string;
    product_type: string;
    provider: string;
    status: string;
    gross_minor: number;
    gross_formatted: string;
    refunded_minor: number;
}

interface CatalogRow {
    public_id: string;
    store: string;
    product_type: string;
    external_product_id: string;
    readiness_state: string;
}

export default function Commerce({
    gateways,
    orders,
    catalogMappings,
    trialBalance,
}: {
    gateways: GatewayRow[];
    orders: OrderRow[];
    catalogMappings: CatalogRow[];
    trialBalance: TrialBalance;
}) {
    return (
        <AdminLayout title="Commerce, Gateways & Double-Entry Ledger">
            <div className="space-y-6">
                <section className="cp-card p-5 flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <p className="text-xs cp-text-muted">Double-Entry Ledger Trial Balance ({trialBalance.currency})</p>
                        <p className="text-sm font-mono font-bold mt-1">
                            Debits: {trialBalance.total_debits_minor} • Credits: {trialBalance.total_credits_minor}
                        </p>
                    </div>
                    <StatusChip
                        label={trialBalance.balanced ? 'Ledger Balanced (0 Drift)' : 'IMBALANCE DETECTED'}
                        tone={trialBalance.balanced ? 'success' : 'error'}
                    />
                </section>

                <section className="cp-card p-6 space-y-4">
                    <h2 className="text-base font-bold">Payment Gateways (Safe Disable Preserves Webhooks)</h2>
                    <div className="divide-y text-sm">
                        {gateways.map((g) => (
                            <div key={g.public_id} className="py-3 flex items-center justify-between gap-3">
                                <div>
                                    <p className="font-semibold">
                                        {g.display_name} <code className="text-xs cp-text-muted">({g.mode})</code>
                                    </p>
                                    <p className="text-xs cp-text-muted">Channel: {g.channel}</p>
                                </div>
                                <div className="flex items-center gap-3">
                                    <StatusChip
                                        label={g.enabled ? 'Enabled' : 'Disabled (New Checkouts Blocked)'}
                                        tone={g.enabled ? 'success' : 'warning'}
                                    />
                                    <Button
                                        variant="secondary"
                                        onClick={() =>
                                            router.post(`/admin/commerce/gateways/${g.public_id}/toggle`, {
                                                reason: 'Admin gateway operational toggle',
                                            })
                                        }
                                    >
                                        {g.enabled ? 'Safe Disable' : 'Enable'}
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </div>
                </section>

                <section className="cp-card p-6 space-y-4">
                    <h2 className="text-base font-bold">Native Store Product Catalog Readiness Gate</h2>
                    <div className="divide-y text-sm">
                        {catalogMappings.length === 0 ? (
                            <p className="text-xs cp-text-muted">No per-creator native store mappings provisioned yet.</p>
                        ) : (
                            catalogMappings.map((m) => (
                                <div key={m.public_id} className="py-3 flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <p className="font-mono text-xs font-semibold">{m.external_product_id}</p>
                                        <p className="text-xs cp-text-muted">
                                            {m.store} • {m.product_type}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <StatusChip
                                            label={m.readiness_state}
                                            tone={m.readiness_state === 'ready' ? 'success' : 'warning'}
                                        />
                                        {m.readiness_state !== 'ready' && (
                                            <Button
                                                variant="secondary"
                                                onClick={() =>
                                                    router.post(`/admin/commerce/catalog/${m.public_id}/sync`, {
                                                        readiness_state: 'ready',
                                                    })
                                                }
                                            >
                                                Mark Ready
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            ))
                        )}
                    </div>
                </section>

                <section className="cp-card p-6 space-y-4">
                    <h2 className="text-base font-bold">Recent Orders & Verified Refunds</h2>
                    <div className="divide-y text-sm">
                        {orders.length === 0 ? (
                            <p className="text-xs cp-text-muted">No orders recorded yet.</p>
                        ) : (
                            orders.map((o) => (
                                <div key={o.public_id} className="py-3 flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <p className="font-semibold">
                                            @{o.buyer_username} → @{o.creator_username} ({o.product_type})
                                        </p>
                                        <p className="text-xs cp-text-muted">
                                            {o.gross_formatted} • {o.provider} • {o.status}
                                        </p>
                                    </div>
                                    {o.status === 'paid' && (
                                        <Button
                                            variant="destructive"
                                            onClick={() =>
                                                router.post(`/admin/commerce/orders/${o.public_id}/refund`, {
                                                    amount_minor: o.gross_minor - o.refunded_minor,
                                                    reason: 'Admin verified full refund',
                                                    revoke_entitlement: true,
                                                })
                                            }
                                        >
                                            Issue Full Refund
                                        </Button>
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
