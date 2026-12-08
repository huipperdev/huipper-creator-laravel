import React from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { Compass, Moon, ShieldCheck, Sun } from 'lucide-react';
import { BrandThemeProvider, useBrandTheme } from '@/theme/ThemeProvider';
import type { SharedPageProps } from '@/types/platform';

function PublicShell({
    title,
    description,
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    const { branding, auth, flash, seo } = usePage<SharedPageProps>().props;
    const { mode, setMode } = useBrandTheme();
    const pageTitle = title ? `${title} — ${branding.app_name}` : branding.default_page_title;
    const metaDesc = description ?? branding.meta_description;

    return (
        <div className="min-h-screen flex flex-col cp-surface">
            <Head title={pageTitle}>
                <meta name="description" content={metaDesc} />
                {!seo.noindex && <link rel="canonical" href={seo.canonicalUrl} />}
            </Head>

            <header
                className="sticky top-0 z-30 border-b"
                style={{ backgroundColor: 'var(--cp-surface-elevated)', borderColor: 'var(--cp-border)' }}
            >
                <div className="mx-auto flex max-w-6xl items-center justify-between px-4 py-3 sm:px-6">
                    <div className="flex items-center gap-6">
                        <Link href="/" className="flex items-center gap-2.5 text-lg font-bold tracking-tight">
                            <span
                                className="inline-flex h-8 w-8 items-center justify-center rounded-[10px] text-sm font-bold"
                                style={{ backgroundColor: 'var(--cp-primary)', color: 'var(--cp-on-primary)' }}
                            >
                                {branding.app_name.slice(0, 1).toUpperCase()}
                            </span>
                            <span>{branding.app_name}</span>
                        </Link>
                        <nav aria-label="Public navigation" className="hidden items-center gap-4 sm:flex">
                            <Link href="/discover" className="inline-flex items-center gap-1.5 text-sm font-medium hover:opacity-80">
                                <Compass className="h-4 w-4" aria-hidden="true" />
                                <span>Discover</span>
                            </Link>
                            <Link href="/support" className="text-sm cp-text-muted hover:opacity-80">
                                Help
                            </Link>
                        </nav>
                    </div>

                    <div className="flex items-center gap-3">
                        <button
                            type="button"
                            onClick={() => setMode(mode === 'dark' ? 'light' : 'dark')}
                            aria-label="Toggle color theme"
                            className="cp-btn-secondary inline-flex h-10 w-10 items-center justify-center rounded-[10px]"
                        >
                            {mode === 'dark' ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
                        </button>

                        {auth.user ? (
                            <div className="flex items-center gap-2">
                                {auth.user.is_staff_admin && (
                                    <Link
                                        href="/admin"
                                        className="cp-btn-secondary inline-flex min-h-[40px] items-center gap-1.5 rounded-[10px] px-3 text-sm font-medium"
                                    >
                                        <ShieldCheck className="h-4 w-4" />
                                        <span>Admin</span>
                                    </Link>
                                )}
                                <Link
                                    href="/feed"
                                    className="cp-btn-primary inline-flex min-h-[40px] items-center rounded-[10px] px-4 text-sm font-semibold"
                                >
                                    Open Workspace
                                </Link>
                            </div>
                        ) : (
                            <div className="flex items-center gap-2">
                                <Link
                                    href="/login"
                                    className="cp-btn-secondary inline-flex min-h-[40px] items-center rounded-[10px] px-3.5 text-sm font-medium"
                                >
                                    Log in
                                </Link>
                                <Link
                                    href="/register"
                                    className="cp-btn-primary inline-flex min-h-[40px] items-center rounded-[10px] px-4 text-sm font-semibold"
                                >
                                    Sign up
                                </Link>
                            </div>
                        )}
                    </div>
                </div>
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

            <main className="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6">{children}</main>

            <footer
                className="border-t py-8 text-sm"
                style={{ backgroundColor: 'var(--cp-surface-elevated)', borderColor: 'var(--cp-border)' }}
            >
                <div className="mx-auto flex max-w-6xl flex-col justify-between gap-4 px-4 sm:flex-row sm:items-center sm:px-6">
                    <p className="cp-text-muted">{branding.footer_text}</p>
                    <nav aria-label="Legal and support" className="flex flex-wrap gap-4 text-xs cp-text-muted">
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
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    const { branding, auth } = usePage<SharedPageProps>().props;

    return (
        <BrandThemeProvider branding={branding} initialPreference={auth.user?.theme_preference ?? 'system'}>
            <PublicShell title={title} description={description}>
                {children}
            </PublicShell>
        </BrandThemeProvider>
    );
}
