import React, { useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    Activity,
    ArrowLeft,
    FileCheck2,
    LayoutDashboard,
    Palette,
    Puzzle,
    Search,
    Shield,
    Smartphone,
    Users,
} from 'lucide-react';
import { BrandThemeProvider } from '@/theme/ThemeProvider';
import { StatusChip } from '@/components/ui/FormField';
import type { SharedPageProps } from '@/types/platform';

interface AdminNavItem {
    href: string;
    label: string;
    capability?: string;
    icon: React.ComponentType<{ className?: string }>;
    badge?: string;
}

const ADMIN_NAV_ITEMS: AdminNavItem[] = [
    { href: '/admin', label: 'Dashboard', icon: LayoutDashboard },
    { href: '/admin/users', label: 'Users & Governance', capability: 'users', icon: Users },
    { href: '/admin/creators', label: 'Creators & Applications', capability: 'users', icon: Shield },
    { href: '/admin/posts', label: 'Content / Posts', capability: 'moderation', icon: FileCheck2 },
    { href: '/admin/stories', label: 'Content / Stories', capability: 'moderation', icon: Activity },
    { href: '/admin/categories', label: 'Content / Categories', capability: 'settings', icon: LayoutDashboard },
    { href: '/admin/moderation', label: 'Moderation & Appeals', capability: 'moderation', icon: Shield },
    { href: '/admin/communications', label: 'Live & Messaging', capability: 'moderation', icon: Activity },
    { href: '/admin/commerce', label: 'Commerce & Gateways', capability: 'finance', icon: LayoutDashboard },
    { href: '/admin/payouts', label: 'Earnings & Payouts', capability: 'finance', icon: FileCheck2 },
    { href: '/admin/referrals', label: 'Referrals', capability: 'settings', icon: Users },
    { href: '/admin/support-cms', label: 'Support & CMS', capability: 'settings', icon: FileCheck2 },
    { href: '/admin/branding', label: 'Branding / General', capability: 'settings', icon: Palette },
    { href: '/admin/themes', label: 'Theme Manager', capability: 'settings', icon: Palette },
    { href: '/admin/plugins', label: 'Plugin Manager', capability: 'settings', icon: Puzzle },
    { href: '/admin/analytics', label: 'Analytics & Drills', icon: Activity },
    { href: '/admin/system', label: 'System & Queues', capability: 'settings', icon: Activity },
    { href: '/admin/integrations', label: 'Integrations & Secrets', capability: 'integrations', icon: Shield },
    { href: '/admin/mobile-app', label: 'Mobile App', capability: 'integrations', icon: Smartphone, badge: 'Top-Level' },
    { href: '/admin/staff-security', label: 'Staff / Security', icon: Shield },
    { href: '/admin/audit-logs', label: 'Audit Trail', capability: 'audit_read', icon: FileCheck2 },
];

export function AdminLayout({ title, children }: { title: string; children: React.ReactNode }) {
    const { branding, auth, flash } = usePage<SharedPageProps>().props;
    const [menuQuery, setMenuQuery] = useState('');
    const currentPath = typeof window !== 'undefined' ? window.location.pathname : '/admin';
    const user = auth.user;

    const hasCap = (cap?: string) => {
        if (!cap) return true;
        if (!user) return false;
        return user.is_owner_admin || user.staff_capabilities.includes(cap);
    };

    const visibleItems = ADMIN_NAV_ITEMS.filter(
        (item) => hasCap(item.capability) && item.label.toLowerCase().includes(menuQuery.trim().toLowerCase())
    );

    return (
        <BrandThemeProvider branding={branding} initialPreference={user?.theme_preference ?? 'system'}>
            <Head title={`${title} — Admin — ${branding.app_name}`} />
            <div className="min-h-screen flex flex-col lg:flex-row cp-surface">
                <aside
                    className="w-full lg:w-72 border-b lg:border-b-0 lg:border-r p-4 flex flex-col justify-between gap-6"
                    style={{ backgroundColor: 'var(--cp-surface-elevated)', borderColor: 'var(--cp-border)' }}
                >
                    <div className="space-y-4">
                        <div className="flex items-center justify-between">
                            <div>
                                <p className="text-xs font-semibold uppercase tracking-wider cp-text-muted">
                                    Operations Console
                                </p>
                                <p className="text-base font-bold">{branding.app_name}</p>
                            </div>
                            <StatusChip label={`v${branding.version}`} tone="primary" />
                        </div>

                        <div className="relative">
                            <Search
                                className="pointer-events-none absolute left-3 top-3.5 h-4 w-4 cp-text-muted"
                                aria-hidden="true"
                            />
                            <input
                                type="search"
                                value={menuQuery}
                                onChange={(e) => setMenuQuery(e.target.value)}
                                placeholder="Filter admin menu..."
                                aria-label="Filter admin menu"
                                className="cp-input pl-9 text-sm"
                            />
                        </div>

                        <nav aria-label="Admin menu" className="space-y-1">
                            {visibleItems.map((item) => {
                                const Icon = item.icon;
                                const active =
                                    item.href === '/admin'
                                        ? currentPath === '/admin'
                                        : currentPath.startsWith(item.href);
                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        className={`flex min-h-[44px] items-center justify-between rounded-[12px] px-3 text-sm font-medium ${
                                            active ? 'cp-nav-active' : 'hover:opacity-85'
                                        }`}
                                    >
                                        <span className="inline-flex items-center gap-2.5">
                                            <Icon className="h-4 w-4 shrink-0" />
                                            <span>{item.label}</span>
                                        </span>
                                        {item.badge && (
                                            <span className="rounded-md px-1.5 py-0.5 text-[11px] cp-badge-primary">
                                                {item.badge}
                                            </span>
                                        )}
                                    </Link>
                                );
                            })}
                        </nav>
                    </div>

                    <div className="border-t pt-4 space-y-2" style={{ borderColor: 'var(--cp-border)' }}>
                        <div className="flex items-center justify-between text-xs">
                            <span className="cp-text-muted">MFA Status</span>
                            <StatusChip
                                label={user?.mfa_enabled ? 'Enabled' : 'Setup Recommended'}
                                tone={user?.mfa_enabled ? 'success' : 'warning'}
                            />
                        </div>
                        <Link
                            href="/feed"
                            className="cp-btn-secondary flex min-h-[40px] items-center justify-center gap-2 rounded-[10px] text-xs font-medium"
                        >
                            <ArrowLeft className="h-3.5 w-3.5" />
                            <span>Return to App</span>
                        </Link>
                    </div>
                </aside>

                <div className="flex-1 flex flex-col">
                    <header
                        className="flex flex-wrap items-center justify-between gap-3 border-b px-6 py-4"
                        style={{ backgroundColor: 'var(--cp-surface-elevated)', borderColor: 'var(--cp-border)' }}
                    >
                        <div>
                            <h1 className="text-xl font-bold">{title}</h1>
                            <p className="text-xs cp-text-muted">
                                All privileged changes record actor, timestamp, mandatory reason, and redacted before/after audit state.
                            </p>
                        </div>
                        <div className="flex items-center gap-2 text-xs">
                            <Activity className="h-4 w-4" style={{ color: 'var(--cp-success)' }} />
                            <span>Signed in as @{user?.username}</span>
                        </div>
                    </header>

                    <main className="flex-1 p-6 space-y-6 max-w-6xl w-full">
                        {(flash.success || flash.error) && (
                            <div
                                role="status"
                                className="cp-card px-4 py-3 text-sm font-medium"
                                style={{ borderColor: flash.error ? 'var(--cp-error)' : 'var(--cp-success)' }}
                            >
                                {flash.error ?? flash.success}
                            </div>
                        )}
                        {children}
                    </main>
                </div>
            </div>
        </BrandThemeProvider>
    );
}
