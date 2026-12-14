import React, { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Bell,
    Compass,
    Gift,
    Home,
    LayoutDashboard,
    LifeBuoy,
    LogOut,
    Menu,
    MessageSquare,
    PenTool,
    PhoneCall,
    Radio,
    Receipt,
    Settings,
    ShieldAlert,
    ShieldCheck,
    Users,
    X,
} from 'lucide-react';
import { BrandMark } from '@/components/ui/BrandMark';
import { BrandThemeProvider } from '@/theme/ThemeProvider';
import { getReverbEcho } from '@/lib/echo';
import type { SharedPageProps } from '@/types/platform';

export function WorkspaceLayout({ title, children }: { title: string; children: React.ReactNode }) {
    const { branding, auth, flash, realtime, url } = usePage<SharedPageProps & { url?: string }>().props;
    const currentPath = typeof window !== 'undefined' ? window.location.pathname : (url ?? '/feed');
    const user = auth.user;
    const [incomingCall, setIncomingCall] = useState<{ caller: string; callType: string } | null>(null);
    const [mobileDrawerOpen, setMobileDrawerOpen] = useState(false);

    useEffect(() => {
        if (!user?.public_id) return;
        const echo = getReverbEcho(realtime);
        if (!echo) return;

        const channel = echo.private(`user.${user.public_id}`);
        channel.listen(
            '.realtime.call_ringing',
            (event: { payload?: { caller_username?: string; call_type?: string } }) => {
                setIncomingCall({
                    caller: event.payload?.caller_username ?? 'someone',
                    callType: event.payload?.call_type ?? 'audio',
                });
            },
        );

        return () => {
            channel.stopListening('.realtime.call_ringing');
        };
    }, [user?.public_id, realtime]);

    const isApprovedCreator = user?.primary_role === 'creator' && user?.creator_review_state === 'approved';

    const navGroups = [
        {
            label: 'Explore',
            items: [
                { href: '/feed', label: 'Feed', icon: Home },
                { href: '/discover', label: 'Discover', icon: Compass },
                { href: '/messages', label: 'Messages', icon: MessageSquare },
                { href: '/live', label: 'Live', icon: Radio },
            ],
        },
        {
            label: 'Library & Billing',
            items: [
                { href: '/library', label: 'Library', icon: LayoutDashboard },
                { href: '/subscriptions', label: 'Subscriptions', icon: ShieldCheck },
                { href: '/purchases', label: 'Purchases', icon: Receipt },
                { href: '/referrals', label: 'Referrals', icon: Gift },
            ],
        },
        {
            label: 'Creator Studio',
            items: isApprovedCreator
                ? [
                      { href: '/studio', label: 'Studio', icon: PenTool },
                      { href: '/studio/audience', label: 'Audience', icon: Users },
                      { href: '/studio/earnings', label: 'Earnings', icon: LayoutDashboard },
                  ]
                : [{ href: '/creator/apply', label: 'Become Creator', icon: PenTool }],
        },
        {
            label: 'Account',
            items: [
                { href: '/notifications', label: 'Notifications', icon: Bell },
                { href: '/support-center', label: 'Support', icon: LifeBuoy },
                { href: '/settings', label: 'Settings', icon: Settings },
            ],
        },
    ];

    const mobilePrimaryNav = [
        { href: '/feed', label: 'Feed', icon: Home },
        { href: '/discover', label: 'Discover', icon: Compass },
        { href: '/messages', label: 'Messages', icon: MessageSquare },
        { href: '/live', label: 'Live', icon: Radio },
    ];

    return (
        <BrandThemeProvider branding={branding} initialPreference={user?.theme_preference ?? 'system'}>
            <Head title={`${title} — ${branding.app_name}`} />
            <div className="min-h-screen flex flex-col md:flex-row cp-surface">
                <aside
                    className="hidden md:flex md:w-64 md:flex-col md:justify-between border-r px-4 py-5"
                    style={{ backgroundColor: 'var(--cp-surface-elevated)', borderColor: 'var(--cp-border)' }}
                >
                    <div className="space-y-6">
                        <Link href="/" className="flex items-center gap-2.5 px-2 text-base font-medium tracking-tight">
                            <BrandMark size={22} />
                            <span className="truncate">{branding.app_name}</span>
                        </Link>

                        <nav aria-label="Workspace navigation" className="space-y-5">
                            {navGroups.map((group) => (
                                <div key={group.label}>
                                    <p className="mb-1.5 px-2.5 text-[11px] font-medium cp-text-muted">
                                        {group.label}
                                    </p>
                                    <div className="space-y-0.5">
                                        {group.items.map((item) => {
                                            const Icon = item.icon;
                                            const active =
                                                item.href === '/studio'
                                                    ? currentPath === '/studio'
                                                    : currentPath.startsWith(item.href);
                                            return (
                                                <Link
                                                    key={item.href}
                                                    href={item.href}
                                                    className={`flex min-h-[36px] items-center gap-2.5 rounded-[8px] px-2.5 text-sm ${
                                                        active ? 'cp-nav-active' : 'cp-nav-row font-normal'
                                                    }`}
                                                >
                                                    <Icon className="h-4 w-4 shrink-0" strokeWidth={1.5} aria-hidden="true" />
                                                    <span className="truncate">{item.label}</span>
                                                </Link>
                                            );
                                        })}
                                    </div>
                                </div>
                            ))}

                            {user?.is_staff_admin && (
                                <div className="border-t pt-4" style={{ borderColor: 'var(--cp-border)' }}>
                                    <Link
                                        href="/admin"
                                        className="cp-nav-row flex min-h-[36px] items-center gap-2.5 rounded-[8px] px-2.5 text-sm"
                                    >
                                        <ShieldCheck className="h-4 w-4 shrink-0" strokeWidth={1.5} aria-hidden="true" />
                                        <span>Admin Console</span>
                                    </Link>
                                </div>
                            )}

                            <div className="pt-2">
                                <Link
                                    href={isApprovedCreator ? '/studio' : '/creator/apply'}
                                    className="cp-btn-primary cp-glow-primary flex min-h-[40px] w-full items-center justify-center rounded-full px-4 text-xs font-semibold"
                                >
                                    {isApprovedCreator ? '+ New Post / Go Live' : 'Become a Creator'}
                                </Link>
                            </div>
                        </nav>
                    </div>

                    {user && (
                        <div className="border-t pt-4 mt-6 space-y-3" style={{ borderColor: 'var(--cp-border)' }}>
                            <div className="px-2">
                                <p className="text-sm font-medium truncate">{user.display_name}</p>
                                <p className="cp-mono text-xs cp-text-muted truncate">@{user.username}</p>
                            </div>
                            <button
                                type="button"
                                onClick={() => router.post('/logout')}
                                className="cp-btn-secondary flex min-h-[36px] w-full items-center justify-center gap-2 rounded-[8px] px-3 text-xs font-medium"
                            >
                                <LogOut className="h-3.5 w-3.5" strokeWidth={1.5} aria-hidden="true" />
                                <span>Log out</span>
                            </button>
                        </div>
                    )}
                </aside>

                <div className="flex-1 flex flex-col pb-20 md:pb-0 min-w-0">
                    <header
                        className="flex h-14 items-center justify-between border-b px-4 md:px-8"
                        style={{ backgroundColor: 'var(--cp-surface-elevated)', borderColor: 'var(--cp-border)' }}
                    >
                        <div className="flex items-center gap-2.5 min-w-0">
                            <Link href="/" className="md:hidden shrink-0">
                                <BrandMark size={20} />
                            </Link>
                            <h1 className="text-base font-medium tracking-tight truncate">{title}</h1>
                        </div>
                        <div className="flex items-center gap-3 text-xs cp-text-muted shrink-0">
                            {isApprovedCreator ? (
                                <Link href="/studio" className="cp-link font-medium hidden sm:inline">
                                    Creator Studio
                                </Link>
                            ) : null}
                            {user && <span className="cp-mono">@{user.username}</span>}
                        </div>
                    </header>

                    <div className="mx-auto w-full max-w-6xl flex-1 p-4 md:p-7 space-y-5">
                        {incomingCall && (
                            <div
                                role="alert"
                                className="cp-card flex flex-wrap items-center justify-between gap-3 p-4 text-sm"
                                style={{ borderColor: 'var(--cp-primary)' }}
                            >
                                <div className="flex items-center gap-2.5">
                                    <PhoneCall className="h-4 w-4" style={{ color: 'var(--cp-primary)' }} />
                                    <span>
                                        Incoming {incomingCall.callType} call from{' '}
                                        <strong>@{incomingCall.caller}</strong>
                                    </span>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Link
                                        href="/messages"
                                        onClick={() => setIncomingCall(null)}
                                        className="cp-btn-primary rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                    >
                                        Open Messages
                                    </Link>
                                    <button
                                        type="button"
                                        onClick={() => setIncomingCall(null)}
                                        className="cp-btn-secondary rounded-[8px] px-2.5 py-1.5 text-xs"
                                    >
                                        Dismiss
                                    </button>
                                </div>
                            </div>
                        )}

                        {user && !user.email_verified && (
                            <div
                                role="alert"
                                className="cp-card flex flex-wrap items-center justify-between gap-3 p-4 text-sm"
                                style={{ borderColor: 'var(--cp-warning)' }}
                            >
                                <div className="flex items-start gap-3">
                                    <ShieldAlert className="h-5 w-5 shrink-0" style={{ color: 'var(--cp-warning)' }} />
                                    <div>
                                        <p className="font-semibold">Verify your email address</p>
                                        <p className="cp-text-muted text-xs mt-0.5">
                                            Check your inbox to verify {user.email} before subscribing or messaging creators.
                                        </p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => router.post('/email/verification-notification')}
                                    className="cp-btn-secondary rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                >
                                    Resend verification email
                                </button>
                            </div>
                        )}

                        {user && user.restrictions.length > 0 && (
                            <div
                                role="alert"
                                className="cp-card p-4 text-sm"
                                style={{ borderColor: 'var(--cp-error)' }}
                            >
                                <p className="font-semibold">Account restrictions active</p>
                                <p className="text-xs cp-text-muted mt-1">
                                    Restricted capabilities: {user.restrictions.join(', ')}. Contact support for review.
                                </p>
                            </div>
                        )}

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
                    </div>
                </div>

                {mobileDrawerOpen && (
                    <div
                        className="fixed inset-0 z-40 flex flex-col justify-end md:hidden"
                        style={{ backgroundColor: 'color-mix(in srgb, var(--cp-text-primary) 35%, transparent)' }}
                        onClick={() => setMobileDrawerOpen(false)}
                    >
                        <div
                            className="max-h-[82vh] overflow-y-auto rounded-t-[16px] border-t p-5 space-y-5"
                            style={{
                                backgroundColor: 'var(--cp-surface-elevated)',
                                borderColor: 'var(--cp-border)',
                            }}
                            onClick={(e) => e.stopPropagation()}
                        >
                            <div className="flex items-center justify-between">
                                <div className="flex items-center gap-2">
                                    <BrandMark size={20} />
                                    <span className="text-sm font-medium">{branding.app_name}</span>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setMobileDrawerOpen(false)}
                                    className="inline-flex h-8 w-8 items-center justify-center rounded-[8px] cp-text-muted"
                                    aria-label="Close workspace menu"
                                >
                                    <X className="h-4 w-4" strokeWidth={1.5} />
                                </button>
                            </div>
                            <div className="space-y-4">
                                {navGroups.map((group) => (
                                    <div key={group.label}>
                                        <p className="mb-1.5 text-[11px] font-medium cp-text-muted">{group.label}</p>
                                        <div className="grid grid-cols-2 gap-1.5">
                                            {group.items.map((item) => {
                                                const Icon = item.icon;
                                                const active =
                                                    item.href === '/studio'
                                                        ? currentPath === '/studio'
                                                        : currentPath.startsWith(item.href);
                                                return (
                                                    <Link
                                                        key={item.href}
                                                        href={item.href}
                                                        onClick={() => setMobileDrawerOpen(false)}
                                                        className={`flex min-h-[38px] items-center gap-2 rounded-[8px] px-2.5 text-sm ${
                                                            active ? 'cp-nav-active' : 'cp-nav-row'
                                                        }`}
                                                    >
                                                        <Icon className="h-4 w-4 shrink-0" strokeWidth={1.5} aria-hidden="true" />
                                                        <span className="truncate">{item.label}</span>
                                                    </Link>
                                                );
                                            })}
                                        </div>
                                    </div>
                                ))}
                            </div>
                            {user?.is_staff_admin && (
                                <Link
                                    href="/admin"
                                    onClick={() => setMobileDrawerOpen(false)}
                                    className="cp-btn-secondary flex min-h-[38px] w-full items-center justify-center gap-2 rounded-[8px] text-sm font-medium"
                                >
                                    <ShieldCheck className="h-4 w-4" strokeWidth={1.5} />
                                    <span>Admin Console</span>
                                </Link>
                            )}
                            {user && (
                                <button
                                    type="button"
                                    onClick={() => router.post('/logout')}
                                    className="cp-btn-secondary flex min-h-[38px] w-full items-center justify-center gap-2 rounded-[8px] text-sm font-medium"
                                >
                                    <LogOut className="h-4 w-4" strokeWidth={1.5} />
                                    <span>Log out</span>
                                </button>
                            )}
                        </div>
                    </div>
                )}

                <nav
                    aria-label="Mobile workspace navigation"
                    className="fixed bottom-0 inset-x-0 z-30 grid grid-cols-5 md:hidden border-t px-2 py-1"
                    style={{ backgroundColor: 'var(--cp-surface-elevated)', borderColor: 'var(--cp-border)' }}
                >
                    {mobilePrimaryNav.map((item) => {
                        const Icon = item.icon;
                        const active = currentPath.startsWith(item.href);
                        return (
                            <Link
                                key={item.href}
                                href={item.href}
                                className={`flex min-h-[48px] flex-col items-center justify-center rounded-[8px] px-1 text-[11px] ${
                                    active ? 'cp-nav-active' : 'cp-text-muted'
                                }`}
                            >
                                <Icon className="h-4 w-4" strokeWidth={1.5} aria-hidden="true" />
                                <span className="mt-0.5 truncate">{item.label}</span>
                            </Link>
                        );
                    })}
                    <button
                        type="button"
                        onClick={() => setMobileDrawerOpen(true)}
                        className="flex min-h-[48px] flex-col items-center justify-center rounded-[8px] px-1 text-[11px] cp-text-muted"
                    >
                        <Menu className="h-4 w-4" strokeWidth={1.5} aria-hidden="true" />
                        <span className="mt-0.5">Menu</span>
                    </button>
                </nav>
            </div>
        </BrandThemeProvider>
    );
}
