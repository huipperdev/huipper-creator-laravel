import React, { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, Flame, Heart, Lock, MessageCircle, Play, Radio, ShieldCheck, Users } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { resolveCreatorCover } from '@/lib/creatorVisuals';
import type { SharedPageProps } from '@/types/platform';

interface FeaturedCreator {
    public_id: string;
    display_name: string;
    username: string;
    headline?: string | null;
    avatar_url?: string | null;
    cover_url?: string | null;
    followers_count?: number;
    posts_count?: number;
    is_currently_live?: boolean;
    is_verified_badge?: boolean;
    profile_mode?: string;
}

export default function Home({ featuredCreators }: { featuredCreators: FeaturedCreator[] }) {
    const { branding, auth } = usePage<SharedPageProps>().props;
    const [billingPreview, setBillingPreview] = useState<'weekly' | 'monthly'>('monthly');

    return (
        <PublicLayout>
            <div className="space-y-16 pb-10">
                <section className="grid gap-10 pt-4 pb-6 lg:grid-cols-12 lg:items-center">
                    <div className="lg:col-span-6 space-y-6">
                        <div
                            className="inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-medium cp-glass"
                            style={{ borderColor: 'var(--cp-border)' }}
                        >
                            <span className="h-2 w-2 rounded-full animate-pulse" style={{ backgroundColor: 'var(--cp-primary)' }} />
                            <span>Exclusive Creator Club & Live Studio</span>
                        </div>

                        <h1 className="text-4xl font-semibold tracking-tight sm:text-5xl lg:text-[52px] leading-[1.06]">
                            Sign up to support and unlock{' '}
                            <span style={{ color: 'var(--cp-primary)' }}>your favorite creators</span>
                        </h1>

                        <p className="max-w-xl text-base sm:text-lg cp-text-muted leading-relaxed">
                            Subscribe weekly or monthly for members-only drops, unlock pay-per-view releases, message creators
                            1-on-1, and join private live streams and video calls.
                        </p>

                        <div className="flex flex-wrap items-center gap-3 pt-1">
                            {auth.user ? (
                                <Link
                                    href="/feed"
                                    className="cp-btn-primary cp-glow-primary inline-flex min-h-[46px] items-center gap-2 rounded-full px-7 text-sm font-semibold"
                                >
                                    <span>Open My Feed</span>
                                    <ArrowRight className="h-4 w-4" />
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href="/register"
                                        className="cp-btn-primary cp-glow-primary inline-flex min-h-[46px] items-center gap-2 rounded-full px-7 text-sm font-semibold"
                                    >
                                        <span>Create Free Account</span>
                                        <ArrowRight className="h-4 w-4" />
                                    </Link>
                                    <Link
                                        href="/discover"
                                        className="cp-btn-secondary inline-flex min-h-[46px] items-center gap-2 rounded-full px-6 text-sm font-semibold"
                                    >
                                        <span>Explore Creators</span>
                                    </Link>
                                </>
                            )}
                        </div>

                        <div className="flex flex-wrap items-center gap-5 pt-2 text-xs cp-text-muted">
                            <div className="flex -space-x-2.5">
                                {[
                                    '/images/showcase/cover-culinary.jpg',
                                    '/images/showcase/cover-beats.jpg',
                                    '/images/showcase/cover-atelier.jpg',
                                    '/images/showcase/hero-studio.jpg',
                                ].map((src, idx) => (
                                    <img
                                        key={src}
                                        src={src}
                                        alt={`Showcase creator ${idx + 1}`}
                                        className="h-8 w-8 rounded-full object-cover border-2"
                                        style={{ borderColor: 'var(--cp-surface)' }}
                                    />
                                ))}
                            </div>
                            <span>
                                <strong style={{ color: 'var(--cp-text-primary)' }}>Direct payouts</strong> · Verified badges ·{' '}
                                <span className="cp-mono">{branding.app_name}</span>
                            </span>
                        </div>
                    </div>

                    <div className="lg:col-span-6">
                        <div className="cp-card overflow-hidden cp-card-lift">
                            <div className="relative h-44 sm:h-52 w-full overflow-hidden">
                                <img
                                    src="/images/showcase/hero-studio.jpg"
                                    alt="Creator Studio Cover"
                                    className="h-full w-full object-cover"
                                />
                                <div
                                    className="absolute inset-0"
                                    style={{
                                        background:
                                            'linear-gradient(to top, var(--cp-surface-elevated) 5%, transparent 75%)',
                                    }}
                                />
                                <div className="absolute top-3.5 left-3.5 right-3.5 flex items-center justify-between gap-2">
                                    <span
                                        className="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-semibold"
                                        style={{
                                            backgroundColor: 'var(--cp-error)',
                                            color: 'var(--cp-on-primary)',
                                        }}
                                    >
                                        <Radio className="h-3 w-3 animate-pulse" />
                                        <span>LIVE NOW</span>
                                    </span>
                                    <span
                                        className="cp-glass rounded-full px-3 py-1 text-[11px] font-medium cp-mono"
                                    >
                                        142 Posts · 48 Videos
                                    </span>
                                </div>
                            </div>

                            <div className="px-5 pb-5 space-y-4">
                                <div className="flex items-end justify-between gap-3 -mt-10 relative z-10">
                                    <div className="flex items-end gap-3 min-w-0">
                                        <div className="cp-story-ring shrink-0">
                                            <img
                                                src="/images/showcase/cover-atelier.jpg"
                                                alt="Nadia Atelier"
                                                className="h-16 w-16 rounded-full object-cover border-2"
                                                style={{ borderColor: 'var(--cp-surface-elevated)' }}
                                            />
                                        </div>
                                        <div className="pb-1 min-w-0">
                                            <p className="text-base font-semibold inline-flex items-center gap-1.5 truncate">
                                                <span>Nadia Atelier</span>
                                                <CheckCircle2 className="h-4 w-4 shrink-0" style={{ color: 'var(--cp-link)' }} />
                                            </p>
                                            <p className="cp-mono text-xs cp-text-muted truncate">@nadia_atelier</p>
                                        </div>
                                    </div>
                                    <Link
                                        href={auth.user ? '/discover' : '/register'}
                                        className="cp-btn-primary rounded-full px-4 py-1.5 text-xs font-semibold shrink-0"
                                    >
                                        Subscribe
                                    </Link>
                                </div>

                                <div
                                    className="grid grid-cols-2 gap-1.5 rounded-full border p-1"
                                    style={{ borderColor: 'var(--cp-border)', backgroundColor: 'var(--cp-surface)' }}
                                >
                                    <button
                                        type="button"
                                        onClick={() => setBillingPreview('weekly')}
                                        className={`rounded-full px-4 py-2 text-center text-xs transition-all ${
                                            billingPreview === 'weekly'
                                                ? 'cp-btn-primary font-semibold'
                                                : 'cp-text-muted font-medium'
                                        }`}
                                    >
                                        Weekly · <span className="cp-mono">$4.50/wk</span>
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setBillingPreview('monthly')}
                                        className={`rounded-full px-4 py-2 text-center text-xs transition-all ${
                                            billingPreview === 'monthly'
                                                ? 'cp-btn-primary font-semibold'
                                                : 'cp-text-muted font-medium'
                                        }`}
                                    >
                                        Monthly · <span className="cp-mono">$14.00/mo</span>
                                    </button>
                                </div>

                                <div className="cp-locked-stage h-40 flex items-center justify-center p-4">
                                    <img
                                        src="/images/showcase/cover-beats.jpg"
                                        alt="Locked release preview"
                                        className="absolute inset-0 h-full w-full object-cover blur-md scale-110 opacity-45"
                                    />
                                    <div className="cp-glass relative z-10 rounded-[14px] px-5 py-3.5 text-center space-y-2 max-w-xs w-full">
                                        <div
                                            className="mx-auto flex h-9 w-9 items-center justify-center rounded-full"
                                            style={{ backgroundColor: 'var(--cp-primary-subtle)', color: 'var(--cp-primary)' }}
                                        >
                                            <Lock className="h-4 w-4" />
                                        </div>
                                        <p className="text-xs font-semibold">
                                            Afterhours Studio Session #42 · 4 Photos & 2 Videos
                                        </p>
                                        <p className="cp-mono text-[11px] cp-text-muted">
                                            Unlocked on {billingPreview} tier or $6.00 PPV
                                        </p>
                                    </div>
                                </div>

                                <div className="flex items-center justify-between text-xs cp-text-muted pt-1">
                                    <span className="inline-flex items-center gap-1.5">
                                        <Heart className="h-4 w-4" style={{ color: 'var(--cp-primary)' }} />
                                        <span className="cp-mono">1.4k</span>
                                    </span>
                                    <span className="inline-flex items-center gap-1.5">
                                        <MessageCircle className="h-4 w-4" />
                                        <span>1:1 DMs Open</span>
                                    </span>
                                    <span className="inline-flex items-center gap-1.5">
                                        <Play className="h-3.5 w-3.5" />
                                        <span>HD Clips</span>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="featured-creators-heading" className="space-y-6">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <p className="cp-mono text-xs font-medium" style={{ color: 'var(--cp-primary)' }}>
                                TRENDING ON {branding.app_name.toUpperCase()}
                            </p>
                            <h2 id="featured-creators-heading" className="text-2xl font-semibold tracking-tight mt-0.5">
                                Featured Creators
                            </h2>
                        </div>
                        <Link
                            href="/discover"
                            className="cp-btn-secondary inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-xs font-semibold"
                        >
                            <span>Browse all creators</span>
                            <ArrowRight className="h-3.5 w-3.5" />
                        </Link>
                    </div>

                    {featuredCreators.length === 0 ? (
                        <div className="cp-card p-10 text-center space-y-2">
                            <Users className="mx-auto h-7 w-7 cp-text-muted" />
                            <p className="text-sm font-medium">No featured creators yet</p>
                            <p className="text-sm cp-text-muted">
                                Approved public creator profiles appear here once onboarded.
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                            {featuredCreators.map((creator) => {
                                const coverSrc = resolveCreatorCover(creator.username, creator.cover_url);
                                const avatarSrc = creator.avatar_url || coverSrc;
                                return (
                                    <article key={creator.public_id} className="cp-card cp-card-lift overflow-hidden flex flex-col justify-between">
                                        <div>
                                            <div className="relative h-28 w-full overflow-hidden">
                                                <img
                                                    src={coverSrc}
                                                    alt={`${creator.display_name} cover`}
                                                    className="h-full w-full object-cover"
                                                />
                                                <div
                                                    className="absolute inset-0"
                                                    style={{
                                                        background:
                                                            'linear-gradient(to top, var(--cp-surface-elevated) 2%, transparent 72%)',
                                                    }}
                                                />
                                                {creator.is_currently_live && (
                                                    <span
                                                        className="absolute top-3 right-3 inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-semibold"
                                                        style={{
                                                            backgroundColor: 'var(--cp-error)',
                                                            color: 'var(--cp-on-primary)',
                                                        }}
                                                    >
                                                        <span className="h-1.5 w-1.5 rounded-full bg-current animate-pulse" />
                                                        LIVE
                                                    </span>
                                                )}
                                            </div>
                                            <div className="px-5 pb-4">
                                                <div className="-mt-9 relative z-10 flex items-end justify-between gap-2">
                                                    <img
                                                        src={avatarSrc}
                                                        alt={creator.display_name}
                                                        className="h-16 w-16 rounded-full object-cover border-4"
                                                        style={{ borderColor: 'var(--cp-surface-elevated)' }}
                                                    />
                                                    <span
                                                        className="cp-mono rounded-full border px-2.5 py-0.5 text-[11px] font-medium"
                                                        style={{ borderColor: 'var(--cp-border)', backgroundColor: 'var(--cp-surface)' }}
                                                    >
                                                        {creator.profile_mode === 'subscription' ? 'Subscription' : 'Free'}
                                                    </span>
                                                </div>
                                                <div className="mt-3 space-y-1">
                                                    <h3 className="text-base font-semibold inline-flex items-center gap-1.5 truncate max-w-full">
                                                        <span className="truncate">{creator.display_name}</span>
                                                        <CheckCircle2 className="h-4 w-4 shrink-0" style={{ color: 'var(--cp-link)' }} />
                                                    </h3>
                                                    <p className="cp-mono text-xs cp-text-muted truncate">@{creator.username}</p>
                                                    {creator.headline && (
                                                        <p className="text-xs cp-text-muted line-clamp-2 pt-1 leading-relaxed">
                                                            {creator.headline}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                        <div className="px-5 pb-5">
                                            <Link
                                                href={`/c/${creator.username}`}
                                                className="cp-btn-primary inline-flex min-h-[40px] w-full items-center justify-center rounded-full text-xs font-semibold"
                                            >
                                                View Profile & Posts
                                            </Link>
                                        </div>
                                    </article>
                                );
                            })}
                        </div>
                    )}
                </section>

                <section aria-labelledby="capabilities-heading" className="grid gap-4 sm:grid-cols-3">
                    <div className="cp-card p-6 space-y-3">
                        <div
                            className="inline-flex h-10 w-10 items-center justify-center rounded-full"
                            style={{ backgroundColor: 'var(--cp-primary-subtle)', color: 'var(--cp-primary)' }}
                        >
                            <Flame className="h-5 w-5" />
                        </div>
                        <h3 id="capabilities-heading" className="text-base font-semibold">
                            Subscriptions & Instant PPV
                        </h3>
                        <p className="text-sm cp-text-muted leading-relaxed">
                            Follow free updates, unlock weekly or monthly VIP feeds, or buy exclusive individual releases anytime.
                        </p>
                    </div>
                    <div className="cp-card p-6 space-y-3">
                        <div
                            className="inline-flex h-10 w-10 items-center justify-center rounded-full"
                            style={{ backgroundColor: 'var(--cp-primary-subtle)', color: 'var(--cp-primary)' }}
                        >
                            <MessageCircle className="h-5 w-5" />
                        </div>
                        <h3 className="text-base font-semibold">Direct 1-to-1 Messaging</h3>
                        <p className="text-sm cp-text-muted leading-relaxed">
                            Send private messages, unlock paid media drops in chat, and chat across web and mobile in real time.
                        </p>
                    </div>
                    <div className="cp-card p-6 space-y-3">
                        <div
                            className="inline-flex h-10 w-10 items-center justify-center rounded-full"
                            style={{ backgroundColor: 'var(--cp-primary-subtle)', color: 'var(--cp-primary)' }}
                        >
                            <ShieldCheck className="h-5 w-5" />
                        </div>
                        <h3 className="text-base font-semibold">Live Streams & Video Calls</h3>
                        <p className="text-sm cp-text-muted leading-relaxed">
                            Join HD live broadcasts with real-time chat or start direct audio and video calls with verified creators.
                        </p>
                    </div>
                </section>
            </div>
        </PublicLayout>
    );
}
