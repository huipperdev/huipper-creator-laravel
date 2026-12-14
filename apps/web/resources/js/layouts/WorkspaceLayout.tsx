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
    MessageSquare,
    PhoneCall,
    Radio,
    Receipt,
    Settings,
    ShieldAlert,
    ShieldCheck,
    Sparkles,
    Users,
} from 'lucide-react';
import { BrandThemeProvider } from '@/theme/ThemeProvider';
import { getReverbEcho } from '@/lib/echo';
import type { SharedPageProps } from '@/types/platform';

export function WorkspaceLayout({ title, children }: { title: string; children: React.ReactNode }) {
    const { branding, auth, flash, realtime, url } = usePage<SharedPageProps & { url?: string }>().props;
    const currentPath = typeof window !== 'undefined' ? window.location.pathname : (url ?? '/feed');
    const user = auth.user;
    const [incomingCall, setIncomingCall] = useState<{ caller: string; callType: string } | null>(null);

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

    const navItems = [
        { href: '/feed', label: 'Feed', icon: Home },
        { href: '/discover', label: 'Discover', icon: Compass },
        { href: '/messages', label: 'Messages', icon: MessageSquare },
        { href: '/live', label: 'Live', icon: Radio },
        { href: '/library', label: 'Library', icon: LayoutDashboard },
        { href: '/subscriptions', label: 'Subscriptions', icon: ShieldCheck },
        { href: '/purchases', label: 'Purchases', icon: Receipt },
        { href: '/referrals', label: 'Referrals', icon: Gift },
        { href: '/notifications', label: 'Notifications', icon: Bell },
        { href: '/support-center', label: 'Support', icon: LifeBuoy },
        ...(isApprovedCreator
            ? [
                  { href: '/studio', label: 'Creator Studio', icon: Sparkles },
                  { href: '/studio/audience', label: 'Audience', icon: Users },
                  { href: '/studio/earnings', label: 'Earnings & Payouts', icon: LayoutDashboard },
              ]
            : [{ href: '/creator/apply', label: 'Become Creator', icon: Sparkles }]),
        { href: '/settings', label: 'Settings', icon: Settings },
    ];

    return (
        <BrandThemeProvider branding={branding} initialPreference={user?.theme_preference ?? 'system'}>
            <Head title={`${title} — ${branding.app_name}`} />
            <div className="min-h-screen flex flex-col md:flex-row cp-surface">
                <aside
                    className="hidden md:flex md:w-64 md:flex-col md:justify-between border-r p-4"
                    style={{ backgroundColor: 'var(--cp-surface-elevated)', borderColor: 'var(--cp-border)' }}
                >
                    <div className="space-y-6">
                        <Link href="/" className="flex items-center gap-2.5 px-2 text-lg font-bold">
                            <span
                                className="inline-flex h-8 w-8 items-center justify-center rounded-[10px] text-sm font-bold"
                                style={{ backgroundColor: 'var(--cp-primary)', color: 'var(--cp-on-primary)' }}
                            >
                                {branding.app_name.slice(0, 1).toUpperCase()}
                            </span>
                            <span className="truncate">{branding.app_name}</span>
                        </Link>

                        <nav aria-label="Workspace navigation" className="space-y-1">
                            {navItems.map((item) => {
                                const Icon = item.icon;
                                const active = currentPath.startsWith(item.href);
                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        className={`flex min-h-[44px] items-center gap-3 rounded-[12px] px-3 text-sm font-medium ${
                                            active ? 'cp-nav-active' : 'hover:opacity-85'
                                        }`}
                                    >
                                        <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />
                                        <span>{item.label}</span>
                                    </Link>
                                );
                            })}

                            {user?.is_staff_admin && (
                                <Link
                                    href="/admin"
                                    className="flex min-h-[44px] items-center gap-3 rounded-[12px] px-3 text-sm font-medium hover:opacity-85"
                                >
                                    <ShieldCheck className="h-4 w-4 shrink-0" aria-hidden="true" />
                                    <span>Admin Console</span>
                                </Link>
                            )}
                        </nav>
                    </div>

                    {user && (
                        <div className="border-t pt-4 space-y-3" style={{ borderColor: 'var(--cp-border)' }}>
                            <div className="px-2">
                                <p className="text-sm font-semibold truncate">{user.display_name}</p>
                                <p className="text-xs cp-text-muted truncate">@{user.username}</p>
                            </div>
                            <button
                                type="button"
                                onClick={() => router.post('/logout')}
                                className="cp-btn-secondary flex min-h-[42px] w-full items-center justify-center gap-2 rounded-[10px] px-3 text-sm font-medium"
                            >
                                <LogOut className="h-4 w-4" aria-hidden="true" />
                                <span>Log out</span>
                            </button>
                        </div>
                    )}
                </aside>

                <div className="flex-1 flex flex-col pb-20 md:pb-0">
                    <header
                        className="flex items-center justify-between border-b px-4 py-3 md:px-8"
                        style={{ backgroundColor: 'var(--cp-surface-elevated)', borderColor: 'var(--cp-border)' }}
                    >
                        <h1 className="text-lg font-semibold">{title}</h1>
                        <div className="flex items-center gap-2 text-xs cp-text-muted">
                            <LayoutDashboard className="h-4 w-4" aria-hidden="true" />
                            <span>Brand v{branding.version}</span>
                        </div>
                    </header>

                    <div className="mx-auto w-full max-w-4xl flex-1 p-4 md:p-8 space-y-4">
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

                <nav
                    aria-label="Mobile workspace navigation"
                    className="fixed bottom-0 inset-x-0 z-30 flex md:hidden border-t justify-around py-1.5"
                    style={{ backgroundColor: 'var(--cp-surface-elevated)', borderColor: 'var(--cp-border)' }}
                >
                    {navItems.map((item) => {
                        const Icon = item.icon;
                        const active = currentPath.startsWith(item.href);
                        return (
                            <Link
                                key={item.href}
                                href={item.href}
                                className={`flex min-h-[48px] min-w-[64px] flex-col items-center justify-center rounded-[10px] px-2 text-xs ${
                                    active ? 'cp-nav-active' : 'cp-text-muted'
                                }`}
                            >
                                <Icon className="h-5 w-5" aria-hidden="true" />
                                <span className="mt-0.5">{item.label}</span>
                            </Link>
                        );
                    })}
                </nav>
            </div>
        </BrandThemeProvider>
    );
}
