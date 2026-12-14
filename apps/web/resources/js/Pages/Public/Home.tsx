import React, { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, ArrowUpRight, CheckCircle2, Lock } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import type { SharedPageProps } from '@/types/platform';

interface FeaturedCreator {
    public_id: string;
    display_name: string;
    username: string;
}

export default function Home({ featuredCreators }: { featuredCreators: FeaturedCreator[] }) {
    const { branding, auth } = usePage<SharedPageProps>().props;
    const [billingPreview, setBillingPreview] = useState<'weekly' | 'monthly'>('monthly');

    return (
        <PublicLayout>
            <div className="space-y-14 pb-8">
                <section className="grid gap-10 pt-2 pb-10 border-b lg:grid-cols-12 lg:items-center" style={{ borderColor: 'var(--cp-border)' }}>
                    <div className="lg:col-span-7 space-y-6">
                        <p className="cp-mono text-xs cp-text-muted">
                            {branding.app_name} · Creator Membership Platform
                        </p>
                        <h1 className="text-3xl font-medium tracking-[-0.028em] sm:text-[44px] leading-[1.1]">
                            Direct memberships and live sessions with independent creators
                        </h1>
                        <p className="max-w-xl text-base cp-text-muted leading-relaxed">
                            Follow creators for free updates, subscribe weekly or monthly for member posts and stories,
                            purchase individual releases, and join one-to-one chats or live broadcasts.
                        </p>
                        <div className="flex flex-wrap items-center gap-3 pt-1">
                            {auth.user ? (
                                <Link
                                    href="/feed"
                                    className="cp-btn-primary inline-flex min-h-[40px] items-center gap-2 rounded-[10px] px-5 text-sm font-medium"
                                >
                                    <span>Open feed</span>
                                    <ArrowRight className="h-4 w-4" strokeWidth={1.5} />
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href="/register"
                                        className="cp-btn-primary inline-flex min-h-[40px] items-center gap-2 rounded-[10px] px-5 text-sm font-medium"
                                    >
                                        <span>Create free account</span>
                                        <ArrowRight className="h-4 w-4" strokeWidth={1.5} />
                                    </Link>
                                    <Link
                                        href="/discover"
                                        className="cp-btn-secondary inline-flex min-h-[40px] items-center gap-2 rounded-[10px] px-4 text-sm font-medium"
                                    >
                                        <span>Browse creators</span>
                                    </Link>
                                </>
                            )}
                        </div>
                    </div>

                    <div className="lg:col-span-5">
                        <div className="cp-card p-5 space-y-4">
                            <div className="flex items-center justify-between gap-3">
                                <div className="flex items-center gap-3 min-w-0">
                                    <div
                                        className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-medium"
                                        style={{
                                            backgroundColor: 'var(--cp-primary-subtle)',
                                            color: 'var(--cp-link)',
                                        }}
                                    >
                                        N
                                    </div>
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium inline-flex items-center gap-1.5 truncate">
                                            <span>Nadia Atelier</span>
                                            <CheckCircle2 className="h-3.5 w-3.5 shrink-0" style={{ color: 'var(--cp-link)' }} strokeWidth={1.5} />
                                        </p>
                                        <p className="cp-mono text-xs cp-text-muted truncate">@nadia_atelier</p>
                                    </div>
                                </div>
                                <span
                                    className="inline-flex items-center gap-1.5 rounded-[6px] border px-2 py-0.5 text-[11px] font-medium cp-mono shrink-0"
                                    style={{ borderColor: 'var(--cp-border)', color: 'var(--cp-text-primary)' }}
                                >
                                    <span className="h-1.5 w-1.5 rounded-full" style={{ backgroundColor: 'var(--cp-error)' }} />
                                    Live
                                </span>
                            </div>

                            <div
                                className="grid grid-cols-2 gap-1 rounded-[10px] border p-1"
                                style={{ borderColor: 'var(--cp-border)', backgroundColor: 'var(--cp-surface)' }}
                            >
                                <button
                                    type="button"
                                    onClick={() => setBillingPreview('weekly')}
                                    className={`rounded-[7px] px-3 py-1.5 text-left transition-colors ${
                                        billingPreview === 'weekly' ? 'cp-card font-medium' : 'cp-text-muted'
                                    }`}
                                >
                                    <span className="block text-[11px]">Weekly</span>
                                    <span className="cp-mono text-xs" style={{ color: 'var(--cp-text-primary)' }}>
                                        $4.50 / wk
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setBillingPreview('monthly')}
                                    className={`rounded-[7px] px-3 py-1.5 text-left transition-colors ${
                                        billingPreview === 'monthly' ? 'cp-card font-medium' : 'cp-text-muted'
                                    }`}
                                >
                                    <span className="block text-[11px]">Monthly</span>
                                    <span className="cp-mono text-xs" style={{ color: 'var(--cp-text-primary)' }}>
                                        $14.00 / mo
                                    </span>
                                </button>
                            </div>

                            <div className="cp-card-subtle p-3.5 space-y-2">
                                <div className="flex items-center justify-between gap-2 text-xs">
                                    <span className="inline-flex items-center gap-1.5 font-medium">
                                        <Lock className="h-3.5 w-3.5 cp-text-muted" strokeWidth={1.5} />
                                        <span>Release #42 · Print zine & raw stems</span>
                                    </span>
                                    <span className="cp-mono text-[11px] cp-text-muted">PPV $6</span>
                                </div>
                                <p className="text-xs cp-text-muted leading-relaxed">
                                    Included with {billingPreview} membership or unlocked individually in one click.
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="capabilities-heading" className="space-y-5">
                    <div className="flex items-baseline justify-between gap-4">
                        <h2 id="capabilities-heading" className="text-base font-medium">
                            How access works
                        </h2>
                        <span className="cp-mono text-xs cp-text-muted">Transparent rules, zero guesswork</span>
                    </div>
                    <div
                        className="grid border-y sm:grid-cols-3 sm:divide-x divide-y sm:divide-y-0"
                        style={{ borderColor: 'var(--cp-border)' }}
                    >
                        <div className="py-5 sm:pr-6 space-y-1.5" style={{ borderColor: 'var(--cp-border)' }}>
                            <p className="cp-mono text-xs cp-text-muted">01 /</p>
                            <h3 className="text-sm font-medium">Clear memberships</h3>
                            <p className="text-sm cp-text-muted leading-relaxed">
                                Follow for free, subscribe weekly or monthly with identical member access, or purchase individual posts.
                            </p>
                        </div>
                        <div className="py-5 sm:px-6 space-y-1.5" style={{ borderColor: 'var(--cp-border)' }}>
                            <p className="cp-mono text-xs cp-text-muted">02 /</p>
                            <h3 className="text-sm font-medium">Direct messaging</h3>
                            <p className="text-sm cp-text-muted leading-relaxed">
                                Persistent one-to-one creator threads with upfront pricing and cross-device unread sync.
                            </p>
                        </div>
                        <div className="py-5 sm:pl-6 space-y-1.5" style={{ borderColor: 'var(--cp-border)' }}>
                            <p className="cp-mono text-xs cp-text-muted">03 /</p>
                            <h3 className="text-sm font-medium">Live and private calls</h3>
                            <p className="text-sm cp-text-muted leading-relaxed">
                                Scheduled or instant live broadcasts and free audio or video calls on web, Android, and iOS.
                            </p>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="featured-creators-heading" className="space-y-4">
                    <div className="flex items-center justify-between">
                        <h2 id="featured-creators-heading" className="text-base font-medium">
                            Featured creators
                        </h2>
                        <Link href="/discover" className="text-sm font-medium cp-link inline-flex items-center gap-1">
                            <span>View directory</span>
                            <ArrowRight className="h-3.5 w-3.5" strokeWidth={1.5} />
                        </Link>
                    </div>
                    {featuredCreators.length === 0 ? (
                        <div className="cp-card p-8 text-center space-y-1.5">
                            <p className="text-sm font-medium">No featured creators yet</p>
                            <p className="text-sm cp-text-muted">
                                Approved public creator profiles appear here once onboarded.
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {featuredCreators.map((creator) => (
                                <Link
                                    key={creator.public_id}
                                    href={`/c/${creator.username}`}
                                    className="cp-card p-4 flex items-center justify-between gap-3 hover:opacity-90 transition-opacity"
                                >
                                    <div className="flex items-center gap-3 min-w-0">
                                        <div
                                            className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-medium"
                                            style={{
                                                backgroundColor: 'var(--cp-primary-subtle)',
                                                color: 'var(--cp-link)',
                                            }}
                                        >
                                            {creator.display_name.slice(0, 1).toUpperCase()}
                                        </div>
                                        <div className="min-w-0">
                                            <p className="text-sm font-medium inline-flex items-center gap-1.5 truncate">
                                                <span className="truncate">{creator.display_name}</span>
                                                <CheckCircle2 className="h-3.5 w-3.5 shrink-0" style={{ color: 'var(--cp-link)' }} strokeWidth={1.5} />
                                            </p>
                                            <p className="cp-mono text-xs cp-text-muted truncate">@{creator.username}</p>
                                        </div>
                                    </div>
                                    <ArrowUpRight className="h-4 w-4 cp-text-muted shrink-0" strokeWidth={1.5} />
                                </Link>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </PublicLayout>
    );
}
