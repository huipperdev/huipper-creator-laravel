import React from 'react';
import { Link } from '@inertiajs/react';
import { Activity, AlertTriangle, Palette, ShieldCheck, Smartphone, Users } from 'lucide-react';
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
    const cards = [
        {
            label: 'Registered Users (Non-Staff)',
            value: `${metrics.active_users} active / ${metrics.total_users} total`,
            href: '/admin/users',
            icon: Users,
        },
        {
            label: 'Creators (Approved / Pending)',
            value: `${metrics.approved_creators} approved / ${metrics.pending_creators} pending`,
            href: '/admin/users',
            icon: ShieldCheck,
        },
        {
            label: 'Active Brand Configuration',
            value: `Version v${metrics.brand_version}`,
            href: '/admin/branding',
            icon: Palette,
        },
        {
            label: 'Mobile App Connection Profiles',
            value: `${metrics.active_mobile_profiles} active`,
            href: '/admin/mobile-app',
            icon: Smartphone,
        },
        {
            label: 'Outbox Queue Pending',
            value: `${metrics.pending_outbox_events} events`,
            href: '/admin/audit-logs',
            icon: Activity,
        },
        {
            label: 'Failed Background Jobs',
            value: `${metrics.failed_jobs} failed`,
            href: '/admin/audit-logs',
            icon: AlertTriangle,
        },
    ];

    return (
        <AdminLayout title="Operational Dashboard">
            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-2 text-xs cp-text-muted">
                    <span>Reporting currency baseline: {metrics.currency} (never mixes currencies silently)</span>
                    <span>Last refreshed (UTC): {metrics.freshness_utc}</span>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {cards.map((card) => {
                        const Icon = card.icon;
                        return (
                            <Link
                                key={card.label}
                                href={card.href}
                                className="cp-card p-5 flex flex-col justify-between gap-4 hover:opacity-90"
                            >
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-medium cp-text-muted">{card.label}</span>
                                    <Icon className="h-4 w-4" style={{ color: 'var(--cp-link)' }} />
                                </div>
                                <p className="text-xl font-bold">{card.value}</p>
                                <span className="text-xs cp-link font-medium">Drill down →</span>
                            </Link>
                        );
                    })}
                </div>
            </div>
        </AdminLayout>
    );
}
