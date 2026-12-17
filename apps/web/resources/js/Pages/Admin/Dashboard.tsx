import React from 'react';
import { Link } from '@inertiajs/react';
import { Activity, AlertTriangle, ArrowUpRight, Palette, ShieldCheck, Smartphone, Users } from 'lucide-react';
import { AdminLayout } from '@/layouts/AdminLayout';

interface DashboardMetrics {
    total_users: number;
    active_users: number;
    approved_creators: number;
    pending_creators: number;
    active_mobile_profiles: number;
    brand_version: number;
    pending_outbox_events: number;
    failed_jobs: number;
    freshness_utc: string;
    currency: string;
}

export default function Dashboard({ metrics }: { metrics: DashboardMetrics }) {
    const secondaryCards = [
        {
            label: 'Active Brand Configuration',
            value: `v${metrics.brand_version}`,
            meta: 'Live runtime tokens',
            href: '/admin/branding',
            icon: Palette,
        },
        {
            label: 'Mobile Connection Profiles',
            value: `${metrics.active_mobile_profiles}`,
            meta: 'Active mobile builds',
            href: '/admin/mobile-app',
            icon: Smartphone,
        },
        {
            label: 'Outbox Queue Pending',
            value: `${metrics.pending_outbox_events}`,
            meta: 'Events awaiting dispatch',
            href: '/admin/audit-logs',
            icon: Activity,
        },
        {
            label: 'Failed Background Jobs',
            value: `${metrics.failed_jobs}`,
            meta: metrics.failed_jobs > 0 ? 'Requires attention' : 'Healthy queue',
            href: '/admin/audit-logs',
            icon: AlertTriangle,
            alert: metrics.failed_jobs > 0,
        },
    ];

    return (
        <AdminLayout title="Operational Dashboard">
            <div className="space-y-6">
                <section className="cp-glass-panel p-5 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p className="text-xs cp-text-muted">Platform telemetry &amp; queues</p>
                        <h2 className="cp-display text-2xl mt-0.5">Live Operations Overview</h2>
                    </div>
                    <div className="flex flex-wrap items-center gap-3 text-xs cp-text-muted">
                        <span className="cp-mono">Baseline currency: {metrics.currency}</span>
                        <span className="cp-mono">UTC refreshed: {metrics.freshness_utc}</span>
                    </div>
                </section>

                <div className="grid gap-4 lg:grid-cols-12">
                    <Link
                        href="/admin/users"
                        className="cp-bento-tile p-5 lg:col-span-6 flex flex-col justify-between gap-5"
                    >
                        <div className="flex items-center justify-between">
                            <span className="inline-flex items-center gap-2 text-xs font-medium cp-text-muted">
                                <Users className="h-3.5 w-3.5" strokeWidth={1.5} />
                                <span>Registered Users (Non-Staff)</span>
                            </span>
                            <ArrowUpRight className="h-4 w-4 cp-text-muted" strokeWidth={1.5} />
                        </div>
                        <div className="flex items-baseline gap-3">
                            <p className="cp-mono text-3xl font-medium tracking-tight">{metrics.active_users}</p>
                            <span className="cp-mono text-xs cp-text-muted">active / {metrics.total_users} total</span>
                        </div>
                        <div className="border-t pt-3 flex items-center justify-between text-xs cp-text-muted" style={{ borderColor: 'var(--cp-border)' }}>
                            <span>Fan & supporter accounts</span>
                            <span className="cp-link font-medium">Manage users</span>
                        </div>
                    </Link>

                    <Link
                        href="/admin/creators"
                        className="cp-bento-tile p-5 lg:col-span-6 flex flex-col justify-between gap-5"
                    >
                        <div className="flex items-center justify-between">
                            <span className="inline-flex items-center gap-2 text-xs font-medium cp-text-muted">
                                <ShieldCheck className="h-3.5 w-3.5" strokeWidth={1.5} />
                                <span>Creator Directory & Applications</span>
                            </span>
                            <ArrowUpRight className="h-4 w-4 cp-text-muted" strokeWidth={1.5} />
                        </div>
                        <div className="flex items-baseline gap-4">
                            <p className="cp-mono text-3xl font-medium tracking-tight">{metrics.approved_creators}</p>
                            <span className="cp-mono text-xs cp-text-muted">
                                approved ·{' '}
                                <span style={{ color: metrics.pending_creators > 0 ? 'var(--cp-warning)' : undefined }}>
                                    {metrics.pending_creators} pending review
                                </span>
                            </span>
                        </div>
                        <div className="border-t pt-3 flex items-center justify-between text-xs cp-text-muted" style={{ borderColor: 'var(--cp-border)' }}>
                            <span>KYC & compliance verification queue</span>
                            <span className="cp-link font-medium">Review pipeline</span>
                        </div>
                    </Link>
                </div>

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {secondaryCards.map((card) => {
                        const Icon = card.icon;
                        return (
                            <Link
                                key={card.label}
                                href={card.href}
                                className="cp-card cp-card-interactive p-4 flex flex-col justify-between gap-3"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <Icon
                                        className="h-3.5 w-3.5 shrink-0"
                                        style={{ color: card.alert ? 'var(--cp-error)' : 'var(--cp-text-muted)' }}
                                        strokeWidth={1.5}
                                    />
                                    <ArrowUpRight className="h-3.5 w-3.5 cp-text-muted shrink-0" strokeWidth={1.5} />
                                </div>
                                <div className="space-y-0.5">
                                    <p className="cp-mono text-xl font-medium tracking-tight">{card.value}</p>
                                    <p className="text-xs font-medium">{card.label}</p>
                                    <p className="text-[11px] cp-text-muted">{card.meta}</p>
                                </div>
                            </Link>
                        );
                    })}
                </div>
            </div>
        </AdminLayout>
    );
}
