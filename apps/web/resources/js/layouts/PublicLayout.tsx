import React, { useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { Menu, Moon, ShieldCheck, Sun, X } from 'lucide-react';
import { BrandMark } from '@/components/ui/BrandMark';
import { BrandThemeProvider, useBrandTheme } from '@/theme/ThemeProvider';
import type { SharedPageProps } from '@/types/platform';

function PublicShell({
    title,
    description,
    fullWidth = false,
    children,
}: {
    title?: string;
    description?: string;
    fullWidth?: boolean;
    children: React.ReactNode;
}) {
    const { branding, auth, flash, seo } = usePage<SharedPageProps>().props;
    const { mode, setMode } = useBrandTheme();
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const pageTitle = title ? `${title} — ${branding.app_name}` : branding.default_page_title;
    const metaDesc = description ?? branding.meta_description;

    return (
        <div className="min-h-dvh flex flex-col cp-ambient-stage">
            <Head title={pageTitle}>
                <meta name="description" content={metaDesc} />
                {!seo.noindex && <link rel="canonical" href={seo.canonicalUrl} />}
            </Head>

            <header
                className="sticky top-0 z-40 border-b cp-header-glass"
                style={{ borderColor: 'var(--cp-border)' }}
            >
                <div className="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6">
                    <div className="flex items-center gap-8">
                        <Link href="/" className="flex items-center gap-2.5 text-lg cp-display">
                            <BrandMark size={24} />
                            <span>{branding.app_name}</span>
                        </Link>
                        <nav aria-label="Public navigation" className="hidden items-center gap-6 sm:flex">
                            <Link href="/discover" className="text-sm font-medium transition-opacity hover:opacity-75">
                                Discover
                            </Link>
                            <Link
                                href="/discover?currently_live=1"
                                className="inline-flex items-center gap-1.5 text-sm cp-text-muted transition-opacity hover:opacity-80"
                            >
                                <span
                                    className="h-1.5 w-1.5 rounded-full"
                                    style={{ backgroundColor: 'var(--cp-error)' }}
                                />
                                <span>Live</span>
                            </Link>
                            <Link href="/support" className="text-sm cp-text-muted transition-opacity hover:opacity-80">
                                Help
                            </Link>
                        </nav>
                    </div>

                    <div className="flex items-center gap-3">
                        <button
                            type="button"
                            onClick={() => setMode(mode === 'dark' ? 'light' : 'dark')}
                            aria-label="Toggle color theme"
                            className="cp-btn-secondary inline-flex h-9 w-9 items-center justify-center rounded-[10px]"
                        >
                            {mode === 'dark' ? (
                                <Sun className="h-4 w-4" strokeWidth={1.5} />
                            ) : (
                                <Moon className="h-4 w-4" strokeWidth={1.5} />
                            )}
                        </button>

                        {auth.user ? (
                            <div className="hidden sm:flex items-center gap-2">
                                {auth.user.is_staff_admin && (
                                    <Link
                                        href="/admin"
                                        className="cp-btn-secondary inline-flex h-9 items-center gap-1.5 rounded-[10px] px-3 text-sm font-medium"
                                    >
                                        <ShieldCheck className="h-4 w-4" strokeWidth={1.5} />
                                        <span>Admin</span>
                                    </Link>
                                )}
                                <Link
                                    href="/feed"
                                    className="cp-btn-primary inline-flex h-9 items-center rounded-[10px] px-4 text-sm font-medium"
                                >
                                    Open feed
                                </Link>
                            </div>
                        ) : (
                            <div className="hidden sm:flex items-center gap-5">
                                <Link
                                    href="/login"
                                    className="text-sm font-medium transition-opacity hover:opacity-75"
                                    style={{ color: 'var(--cp-text-primary)' }}
                                >
                                    Log in
                                </Link>
                                <Link
                                    href="/register"
                                    className="cp-btn-primary inline-flex h-9 items-center rounded-[10px] px-4 text-sm font-medium"
                                >
                                    Sign up
                                </Link>
                            </div>
                        )}

                        <button
                            type="button"
                            aria-label={mobileMenuOpen ? 'Close menu' : 'Open menu'}
                            onClick={() => setMobileMenuOpen((prev) => !prev)}
                            className="cp-btn-secondary inline-flex h-9 w-9 items-center justify-center rounded-[10px] sm:hidden"
                        >
                            {mobileMenuOpen ? (
                                <X className="h-4 w-4" strokeWidth={1.5} />
                            ) : (
                                <Menu className="h-4 w-4" strokeWidth={1.5} />
                            )}
                        </button>
                    </div>
                </div>

                {mobileMenuOpen && (
                    <div
                        className="border-t px-4 py-4 space-y-3 sm:hidden"
                        style={{ borderColor: 'var(--cp-border)', backgroundColor: 'var(--cp-surface-elevated)' }}
                    >
                        <div className="flex flex-col gap-2">
                            <Link href="/discover" onClick={() => setMobileMenuOpen(false)} className="py-1.5 text-sm font-medium">
                                Discover
                            </Link>
                            <Link href="/discover?currently_live=1" onClick={() => setMobileMenuOpen(false)} className="py-1.5 text-sm cp-text-muted">
                                Live
                            </Link>
                            <Link href="/support" onClick={() => setMobileMenuOpen(false)} className="py-1.5 text-sm cp-text-muted">
                                Help
                            </Link>
                        </div>
                        <div className="flex items-center gap-2 pt-2 border-t" style={{ borderColor: 'var(--cp-border)' }}>
                            {auth.user ? (
                                <Link
                                    href="/feed"
                                    onClick={() => setMobileMenuOpen(false)}
                                    className="cp-btn-primary inline-flex h-10 flex-1 items-center justify-center rounded-[10px] text-sm font-medium"
                                >
                                    Open feed
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href="/login"
                                        onClick={() => setMobileMenuOpen(false)}
                                        className="cp-btn-secondary inline-flex h-10 flex-1 items-center justify-center rounded-[10px] text-sm font-medium"
                                    >
                                        Log in
                                    </Link>
                                    <Link
                                        href="/register"
                                        onClick={() => setMobileMenuOpen(false)}
                                        className="cp-btn-primary inline-flex h-10 flex-1 items-center justify-center rounded-[10px] text-sm font-medium"
                                    >
                                        Sign up
                                    </Link>
                                </>
                            )}
                        </div>
                    </div>
                )}
            </header>

            {(flash.success || flash.error) && (
                <div className="mx-auto w-full max-w-6xl px-4 pt-4 sm:px-6">
                    <div
                        role="status"
                        className="cp-card px-4 py-3 text-sm font-medium"
                        style={{
                            borderColor: flash.error ? 'var(--cp-error)' : 'var(--cp-success)',
                        }}
                    >
                        {flash.error ?? flash.success}
                    </div>
                </div>
            )}

            <main className={fullWidth ? 'w-full flex-1' : 'mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6'}>
                {children}
            </main>

            <footer
                className="border-t py-8 text-sm"
                style={{ backgroundColor: 'var(--cp-surface)', borderColor: 'var(--cp-border)' }}
            >
                <div className="mx-auto flex max-w-6xl flex-col justify-between gap-4 px-4 sm:flex-row sm:items-center sm:px-6">
                    <p className="cp-text-muted text-xs">{branding.footer_text}</p>
                    <nav aria-label="Legal and support" className="flex flex-wrap gap-5 text-xs cp-text-muted">
                        <Link href="/terms" className="cp-link">
                            Terms
                        </Link>
                        <Link href="/privacy" className="cp-link">
                            Privacy
                        </Link>
                        <Link href="/community-rules" className="cp-link">
                            Community Rules
                        </Link>
                        <Link href="/support" className="cp-link">
                            Support
                        </Link>
                        <Link href="/account-deletion" className="cp-link">
                            Account Deletion
                        </Link>
                    </nav>
                </div>
            </footer>
        </div>
    );
}

export function PublicLayout({
    title,
    description,
    fullWidth = false,
    children,
}: {
    title?: string;
    description?: string;
    fullWidth?: boolean;
    children: React.ReactNode;
}) {
    const { branding, auth } = usePage<SharedPageProps>().props;

    return (
        <BrandThemeProvider branding={branding} initialPreference={auth.user?.theme_preference ?? 'system'}>
            <PublicShell title={title} description={description} fullWidth={fullWidth}>
                {children}
            </PublicShell>
        </BrandThemeProvider>
    );
}
