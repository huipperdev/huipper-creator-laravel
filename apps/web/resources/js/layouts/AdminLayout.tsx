import React, { useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    Activity,
    ArrowLeft,
    ChevronDown,
    FileCheck2,
    KeyRound,
    LayoutDashboard,
    Palette,
    Puzzle,
    Search,
    Shield,
    Smartphone,
    Users,
} from 'lucide-react';
import { BrandMark } from '@/components/ui/BrandMark';
import { BrandThemeProvider } from '@/theme/ThemeProvider';
import { StatusChip } from '@/components/ui/FormField';
import type { SharedPageProps } from '@/types/platform';

interface AdminNavItem {
    href: string;
    label: string;
    group: string;
    capability?: string;
    icon: React.ComponentType<{ className?: string; strokeWidth?: number }>;
    badge?: string;
}

const ADMIN_NAV_ITEMS: AdminNavItem[] = [
    { href: '/admin', label: 'Dashboard', group: 'Overview', icon: LayoutDashboard },
    { href: '/admin/analytics', label: 'Analytics & Drills', group: 'Overview', icon: Activity },
    { href: '/admin/users', label: 'Users & Governance', group: 'Users & Moderation', capability: 'users', icon: Users },
    { href: '/admin/creators', label: 'Creators & Applications', group: 'Users & Moderation', capability: 'users', icon: Shield },
    { href: '/admin/posts', label: 'Content / Posts', group: 'Users & Moderation', capability: 'moderation', icon: FileCheck2 },
    { href: '/admin/stories', label: 'Content / Stories', group: 'Users & Moderation', capability: 'moderation', icon: Activity },
    { href: '/admin/moderation', label: 'Moderation & Appeals', group: 'Users & Moderation', capability: 'moderation', icon: Shield },
    { href: '/admin/communications', label: 'Live & Messaging', group: 'Users & Moderation', capability: 'moderation', icon: Activity },
    { href: '/admin/categories', label: 'Categories', group: 'Catalog & Commerce', capability: 'settings', icon: LayoutDashboard },
    { href: '/admin/commerce', label: 'Commerce & Gateways', group: 'Catalog & Commerce', capability: 'finance', icon: LayoutDashboard },
    { href: '/admin/payouts', label: 'Earnings & Payouts', group: 'Catalog & Commerce', capability: 'finance', icon: FileCheck2 },
    { href: '/admin/referrals', label: 'Referrals', group: 'Catalog & Commerce', capability: 'settings', icon: Users },
    { href: '/admin/support-cms', label: 'Support & CMS', group: 'Catalog & Commerce', capability: 'settings', icon: FileCheck2 },
    { href: '/admin/branding', label: 'Branding & Tokens', group: 'Brand & Apps', capability: 'settings', icon: Palette },
    { href: '/admin/themes', label: 'Theme Manager', group: 'Brand & Apps', capability: 'settings', icon: Palette },
    { href: '/admin/plugins', label: 'Plugin Manager', group: 'Brand & Apps', capability: 'settings', icon: Puzzle },
    { href: '/admin/mobile-app', label: 'Mobile App', group: 'Brand & Apps', capability: 'integrations', icon: Smartphone, badge: 'App' },
    { href: '/admin/system', label: 'System & Queues', group: 'System & Audit', capability: 'settings', icon: Activity },
    { href: '/admin/integrations', label: 'Integrations & Secrets', group: 'System & Audit', capability: 'integrations', icon: Shield },
    { href: '/admin/staff-security', label: 'Staff / Security', group: 'System & Audit', icon: Shield },
    { href: '/admin/audit-logs', label: 'Audit Trail', group: 'System & Audit', capability: 'audit_read', icon: FileCheck2 },
];

export function AdminLayout({ title, children }: { title: string; children: React.ReactNode }) {
    const { branding, auth, flash } = usePage<SharedPageProps>().props;
    const [menuQuery, setMenuQuery] = useState('');
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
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

    const groupedNav = Array.from(
        visibleItems.reduce((map, item) => {
            const list = map.get(item.group) ?? [];
            list.push(item);
            map.set(item.group, list);
            return map;
        }, new Map<string, AdminNavItem[]>())
    );

    return (
        <BrandThemeProvider branding={branding} initialPreference={user?.theme_preference ?? 'system'}>
            <Head title={`${title} — Admin — ${branding.app_name}`} />
            <div className="min-h-screen flex flex-col lg:flex-row cp-surface">
                <aside
                    className="w-full lg:w-64 shrink-0 border-b lg:border-b-0 lg:border-r px-4 py-4 lg:py-5 flex flex-col justify-between gap-4"
                    style={{ backgroundColor: 'var(--cp-surface-elevated)', borderColor: 'var(--cp-border)' }}
                >
                    <div className="space-y-4">
                        <div className="flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2.5 min-w-0">
                                <BrandMark size={22} />
                                <div className="min-w-0">
                                    <p className="text-sm font-medium truncate">{branding.app_name}</p>
                                    <p className="cp-mono text-[11px] cp-text-muted">Admin · v{branding.version}</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setMobileMenuOpen((v) => !v)}
                                className="lg:hidden cp-btn-secondary inline-flex h-8 items-center gap-1 rounded-[8px] px-2.5 text-xs font-medium"
                                aria-expanded={mobileMenuOpen}
                            >
                                <span>Menu</span>
                                <ChevronDown className={`h-3.5 w-3.5 transition-transform ${mobileMenuOpen ? 'rotate-180' : ''}`} />
                            </button>
                        </div>

                        <div className={`${mobileMenuOpen ? 'block' : 'hidden'} lg:block space-y-4`}>
                            <div className="relative">
                                <Search
                                    className="pointer-events-none absolute left-3 top-3 h-3.5 w-3.5 cp-text-muted"
                                    strokeWidth={1.5}
                                    aria-hidden="true"
                                />
                                <input
                                    type="search"
                                    value={menuQuery}
                                    onChange={(e) => setMenuQuery(e.target.value)}
                                    placeholder="Filter menu..."
                                    aria-label="Filter admin menu"
                                    className="cp-input pl-8 py-1.5 text-xs min-h-[34px]"
                                />
                            </div>

                            <nav aria-label="Admin menu" className="space-y-4">
                                {groupedNav.map(([groupName, items]) => (
                                    <div key={groupName}>
                                        <p className="mb-1 px-2 text-[11px] font-medium cp-text-muted">{groupName}</p>
                                        <div className="space-y-0.5">
                                            {items.map((item) => {
                                                const Icon = item.icon;
                                                const active =
                                                    item.href === '/admin'
                                                        ? currentPath === '/admin'
                                                        : currentPath.startsWith(item.href);
                                                return (
                                                    <Link
                                                        key={item.href}
                                                        href={item.href}
                                                        onClick={() => setMobileMenuOpen(false)}
                                                        className={`flex min-h-[34px] items-center justify-between rounded-[8px] px-2.5 text-[13px] ${
                                                            active ? 'cp-nav-active' : 'cp-nav-row'
                                                        }`}
                                                    >
                                                        <span className="inline-flex items-center gap-2 min-w-0">
                                                            <Icon className="h-3.5 w-3.5 shrink-0" strokeWidth={1.5} />
                                                            <span className="truncate">{item.label}</span>
                                                        </span>
                                                        {item.badge && (
                                                            <span className="cp-mono rounded-[5px] px-1.5 py-0.5 text-[10px] cp-badge-primary">
                                                                {item.badge}
                                                            </span>
                                                        )}
                                                    </Link>
                                                );
                                            })}
                                        </div>
                                    </div>
                                ))}
                            </nav>
                        </div>
                    </div>

                    <div
                        className={`${mobileMenuOpen ? 'block' : 'hidden'} lg:block border-t pt-4 space-y-2.5`}
                        style={{ borderColor: 'var(--cp-border)' }}
                    >
                        <div className="flex items-center justify-between text-xs">
                            <span className="cp-text-muted">MFA Status</span>
                            <StatusChip
                                label={user?.mfa_enabled ? 'Enabled' : 'Setup Recommended'}
                                tone={user?.mfa_enabled ? 'success' : 'warning'}
                            />
                        </div>
                        <Link
                            href="/feed"
                            className="cp-btn-secondary flex min-h-[36px] items-center justify-center gap-2 rounded-[8px] text-xs font-medium"
                        >
                            <ArrowLeft className="h-3.5 w-3.5" strokeWidth={1.5} />
                            <span>Return to App</span>
                        </Link>
                    </div>
                </aside>

                <div className="flex-1 flex flex-col min-w-0">
                    <header
                        className="flex flex-wrap items-center justify-between gap-3 border-b px-6 py-3.5"
                        style={{ backgroundColor: 'var(--cp-surface-elevated)', borderColor: 'var(--cp-border)' }}
                    >
                        <div>
                            <h1 className="text-lg font-medium tracking-tight">{title}</h1>
                            <p className="text-xs cp-text-muted">
                                Privileged changes record actor, timestamp, mandatory reason, and redacted audit state.
                            </p>
                        </div>
                        <div className="flex items-center gap-3 text-xs">
                            <StepUpAdminControl stepUpActive={Boolean(user?.step_up_active)} mfaEnabled={Boolean(user?.mfa_enabled)} />
                            <span className="cp-mono cp-text-muted">@{user?.username}</span>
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

function StepUpAdminControl({ stepUpActive, mfaEnabled }: { stepUpActive: boolean; mfaEnabled: boolean }) {
    const [open, setOpen] = useState(false);
    const stepUpForm = useForm({ current_password: '', mfa_code: '' });

    if (stepUpActive) {
        return <StatusChip label="Step-Up Active (15m)" tone="success" />;
    }

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="cp-btn-secondary inline-flex items-center gap-1.5 rounded-[8px] px-2.5 py-1 text-xs font-medium"
            >
                <KeyRound className="h-3.5 w-3.5" strokeWidth={1.5} />
                <span>Verify Step-Up</span>
            </button>
            {open && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4"
                    style={{ backgroundColor: 'rgba(0,0,0,0.55)' }}
                >
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            stepUpForm.post('/settings/step-up', {
                                onSuccess: () => {
                                    setOpen(false);
                                    stepUpForm.reset();
                                },
                            });
                        }}
                        className="cp-card w-full max-w-md p-6 space-y-4 text-sm"
                    >
                        <h3 className="text-base font-medium">Admin Step-Up Reauthentication</h3>
                        <p className="text-xs cp-text-muted">
                            Confirm your current password{mfaEnabled ? ' and 6-digit TOTP code' : ''} to unlock sensitive
                            finance, key rotation, and permission actions for 15 minutes.
                        </p>
                        <div className="space-y-2">
                            <label className="block text-xs font-medium">Current Password</label>
                            <input
                                type="password"
                                required
                                value={stepUpForm.data.current_password}
                                onChange={(e) => stepUpForm.setData('current_password', e.target.value)}
                                className="cp-input"
                            />
                            {stepUpForm.errors.current_password && (
                                <p className="text-xs" style={{ color: 'var(--cp-error)' }}>
                                    {stepUpForm.errors.current_password}
                                </p>
                            )}
                        </div>
                        {mfaEnabled && (
                            <div className="space-y-2">
                                <label className="block text-xs font-medium">Authenticator / Recovery Code</label>
                                <input
                                    type="text"
                                    required
                                    value={stepUpForm.data.mfa_code}
                                    onChange={(e) => stepUpForm.setData('mfa_code', e.target.value)}
                                    placeholder="6-digit TOTP code"
                                    className="cp-input font-mono"
                                />
                                {stepUpForm.errors.mfa_code && (
                                    <p className="text-xs" style={{ color: 'var(--cp-error)' }}>
                                        {stepUpForm.errors.mfa_code}
                                    </p>
                                )}
                            </div>
                        )}
                        <div className="flex justify-end gap-2">
                            <button
                                type="button"
                                onClick={() => setOpen(false)}
                                className="cp-btn-secondary rounded-[8px] px-3 py-1.5 text-xs font-medium"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={stepUpForm.processing}
                                className="cp-btn-primary rounded-[8px] px-4 py-1.5 text-xs font-semibold"
                            >
                                Confirm Step-Up
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </>
    );
}
