import React, { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, Heart, Lock, MessageCircle, Play, Users } from 'lucide-react';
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
        <PublicLayout fullWidth>
            {/* Full-bleed editorial hero scene */}
            <section className="relative overflow-hidden border-b" style={{ borderColor: 'var(--cp-border)' }}>
                <div className="pointer-events-none absolute inset-0">
                    <img
                        src="/images/showcase/hero-studio.jpg"
                        alt=""
                        aria-hidden="true"
                        className="h-full w-full object-cover object-center opacity-30"
                    />
                    <div className="cp-hero-scene-scrim absolute inset-0" />
                </div>

                <div className="relative mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-24">
                    <div className="grid gap-12 lg:grid-cols-12 lg:items-center">
                        <div className="lg:col-span-6 space-y-6 cp-enter">
                            <h1 className="cp-display text-5xl sm:text-6xl lg:text-[68px]">
                                Direct memberships with independent creators
                            </h1>

                            <p className="max-w-[34rem] text-base sm:text-lg cp-text-muted leading-relaxed">
                                Subscribe weekly or monthly for members-only drops, purchase individual releases,
                                message creators directly, and join private live sessions.
                            </p>

                            <div className="flex flex-wrap items-center gap-3 pt-2">
                                {auth.user ? (
                                    <Link
                                        href="/feed"
                                        className="cp-btn-primary inline-flex h-12 items-center gap-2 rounded-[10px] px-6 text-sm font-medium"
                                    >
                                        <span>Open feed</span>
                                        <ArrowRight className="h-4 w-4" strokeWidth={1.5} />
                                    </Link>
                                ) : (
                                    <>
                                        <Link
                                            href="/register"
                                            className="cp-btn-primary inline-flex h-12 items-center gap-2 rounded-[10px] px-6 text-sm font-medium"
                                        >
                                            <span>Create free account</span>
                                            <ArrowRight className="h-4 w-4" strokeWidth={1.5} />
                                        </Link>
                                        <Link
                                            href="/discover"
                                            className="cp-btn-secondary inline-flex h-12 items-center gap-2 rounded-[10px] px-5 text-sm font-medium"
                                        >
                                            <span>Browse creators</span>
                                        </Link>
                                    </>
                                )}
                            </div>
                        </div>

                        {/* Product Moment: Real interactive creator membership preview */}
                        <div className="lg:col-span-6 cp-enter cp-enter-delay-1">
                            <div className="cp-card overflow-hidden rounded-[16px]">
                                <div className="relative h-48 sm:h-56 w-full overflow-hidden">
                                    <img
                                        src="/images/showcase/hero-studio.jpg"
                                        alt="Nadia Atelier studio cover"
                                        className="h-full w-full object-cover"
                                    />
                                    <div className="cp-media-scrim absolute inset-0" />
                                    <div className="absolute top-4 left-4 right-4 flex items-center justify-between gap-2">
                                        <span
                                            className="cp-glass inline-flex items-center gap-2 rounded-[8px] px-2.5 py-1 text-xs font-medium"
                                            style={{ color: 'var(--cp-text-primary)' }}
                                        >
                                            <span
                                                className="h-1.5 w-1.5 rounded-full"
                                                style={{ backgroundColor: 'var(--cp-error)' }}
                                            />
                                            <span>Live room</span>
                                        </span>
                                        <span className="cp-glass cp-mono rounded-[8px] px-2.5 py-1 text-xs">
                                            142 posts · 48 videos
                                        </span>
                                    </div>
                                </div>

                                <div className="p-5 sm:p-6 space-y-5">
                                    <div className="flex items-end justify-between gap-3 -mt-12 relative z-10">
                                        <div className="flex items-end gap-3 min-w-0">
                                            <div className="cp-live-ring shrink-0">
                                                <img
                                                    src="/images/showcase/cover-atelier.jpg"
                                                    alt="Nadia Atelier"
                                                    className="h-16 w-16 rounded-full object-cover border-2"
                                                    style={{ borderColor: 'var(--cp-surface-elevated)' }}
                                                />
                                            </div>
                                            <div className="pb-1 min-w-0">
                                                <p className="text-base font-medium inline-flex items-center gap-1.5 truncate">
                                                    <span>Nadia Atelier</span>
                                                    <CheckCircle2
                                                        className="h-4 w-4 shrink-0"
                                                        strokeWidth={1.5}
                                                        style={{ color: 'var(--cp-link)' }}
                                                    />
                                                </p>
                                                <p className="cp-mono text-xs cp-text-muted truncate">@nadia_atelier</p>
                                            </div>
                                        </div>
                                        <Link
                                            href={auth.user ? '/discover' : '/register'}
                                            className="cp-btn-primary inline-flex h-9 items-center rounded-[10px] px-4 text-xs font-medium shrink-0"
                                        >
                                            Subscribe
                                        </Link>
                                    </div>

                                    {/* Nested radius segmented control: outer 12px, padding 4px -> inner 8px */}
                                    <div
                                        className="grid grid-cols-2 gap-1 rounded-[12px] border p-1"
                                        style={{
                                            borderColor: 'var(--cp-border)',
                                            backgroundColor: 'var(--cp-surface)',
                                        }}
                                    >
                                        <button
                                            type="button"
                                            onClick={() => setBillingPreview('weekly')}
                                            className={`rounded-[8px] px-3 py-2 text-center text-xs transition-colors ${
                                                billingPreview === 'weekly'
                                                    ? 'cp-btn-primary font-medium'
                                                    : 'cp-text-muted font-normal hover:opacity-85'
                                            }`}
                                        >
                                            Weekly · <span className="cp-mono">$4.50/wk</span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setBillingPreview('monthly')}
                                            className={`rounded-[8px] px-3 py-2 text-center text-xs transition-colors ${
                                                billingPreview === 'monthly'
                                                    ? 'cp-btn-primary font-medium'
                                                    : 'cp-text-muted font-normal hover:opacity-85'
                                            }`}
                                        >
                                            Monthly · <span className="cp-mono">$14.00/mo</span>
                                        </button>
                                    </div>

                                    <div className="cp-locked-stage h-40 flex items-center justify-center p-4">
                                        <img
                                            src="/images/showcase/cover-beats.jpg"
                                            alt=""
                                            aria-hidden="true"
                                            className="absolute inset-0 h-full w-full object-cover blur-lg scale-110 opacity-40"
                                        />
                                        <div className="cp-glass relative z-10 rounded-[12px] px-5 py-3.5 text-center space-y-1.5 max-w-xs w-full">
                                            <div className="mx-auto flex h-8 w-8 items-center justify-center rounded-[8px] cp-badge-primary">
                                                <Lock className="h-4 w-4" strokeWidth={1.5} />
                                            </div>
                                            <p className="text-xs font-medium">
                                                Afterhours Studio #42 · 4 photos, 2 clips
                                            </p>
                                            <p className="cp-mono text-xs cp-text-muted">
                                                Included in {billingPreview} tier or $6.00 PPV
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex items-center justify-between text-xs cp-text-muted pt-1 border-t" style={{ borderColor: 'var(--cp-border)' }}>
                                        <span className="inline-flex items-center gap-1.5">
                                            <Heart className="h-4 w-4" strokeWidth={1.5} />
                                            <span className="cp-mono">1,420</span>
                                        </span>
                                        <span className="inline-flex items-center gap-1.5">
                                            <MessageCircle className="h-4 w-4" strokeWidth={1.5} />
                                            <span>1:1 messaging open</span>
                                        </span>
                                        <span className="inline-flex items-center gap-1.5">
                                            <Play className="h-4 w-4" strokeWidth={1.5} />
                                            <span>HD clips</span>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 space-y-20">
                {/* Featured Creators Gallery */}
                <section aria-labelledby="featured-creators-heading" className="space-y-8">
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <div className="space-y-1">
                            <h2 id="featured-creators-heading" className="cp-display text-3xl sm:text-4xl">
                                Featured creators on {branding.app_name}
                            </h2>
                            <p className="text-sm cp-text-muted">
                                Verified studios publishing weekly drops, private stories, and live sessions
                            </p>
                        </div>
                        <Link
                            href="/discover"
                            className="cp-btn-secondary inline-flex h-10 items-center gap-2 rounded-[10px] px-4 text-xs font-medium"
                        >
                            <span>Browse directory</span>
                            <ArrowRight className="h-3.5 w-3.5" strokeWidth={1.5} />
                        </Link>
                    </div>

                    {featuredCreators.length === 0 ? (
                        <div className="cp-card p-10 text-center space-y-2">
                            <Users className="mx-auto h-6 w-6 cp-text-muted" strokeWidth={1.5} />
                            <p className="text-sm font-medium">No featured creators yet</p>
                            <p className="text-sm cp-text-muted">
                                Approved creator profiles appear here once onboarded.
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                            {featuredCreators.map((creator) => {
                                const coverSrc = resolveCreatorCover(creator.username, creator.cover_url);
                                const avatarSrc = creator.avatar_url || coverSrc;
                                return (
                                    <article
                                        key={creator.public_id}
                                        className="cp-card cp-card-interactive overflow-hidden flex flex-col justify-between"
                                    >
                                        <div>
                                            <div className="relative h-36 w-full overflow-hidden">
                                                <img
                                                    src={coverSrc}
                                                    alt={`${creator.display_name} cover`}
                                                    loading="lazy"
                                                    className="h-full w-full object-cover"
                                                />
                                                <div className="cp-media-scrim absolute inset-0" />
                                                {creator.is_currently_live && (
                                                    <span
                                                        className="cp-glass absolute top-3 right-3 inline-flex items-center gap-1.5 rounded-[6px] px-2 py-0.5 text-xs font-medium"
                                                        style={{ color: 'var(--cp-text-primary)' }}
                                                    >
                                                        <span
                                                            className="h-1.5 w-1.5 rounded-full"
                                                            style={{ backgroundColor: 'var(--cp-error)' }}
                                                        />
                                                        Live
                                                    </span>
                                                )}
                                            </div>

                                            <div className="px-5 pb-4">
                                                <div className="-mt-9 relative z-10 flex items-end justify-between gap-2">
                                                    <img
                                                        src={avatarSrc}
                                                        alt={creator.display_name}
                                                        loading="lazy"
                                                        className="h-16 w-16 rounded-full object-cover border-4"
                                                        style={{ borderColor: 'var(--cp-surface-elevated)' }}
                                                    />
                                                    <span className="cp-mono text-xs cp-text-muted pb-1">
                                                        {creator.profile_mode === 'subscription' ? 'Members' : 'Free'}
                                                    </span>
                                                </div>

                                                <div className="mt-3 space-y-1">
                                                    <h3 className="text-base font-medium inline-flex items-center gap-1.5 truncate max-w-full">
                                                        <span className="truncate">{creator.display_name}</span>
                                                        <CheckCircle2
                                                            className="h-4 w-4 shrink-0"
                                                            strokeWidth={1.5}
                                                            style={{ color: 'var(--cp-link)' }}
                                                        />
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

                                        <div className="px-5 pb-5 pt-2">
                                            <Link
                                                href={`/c/${creator.username}`}
                                                className="cp-btn-secondary inline-flex h-10 w-full items-center justify-center rounded-[10px] text-xs font-medium"
                                            >
                                                View profile
                                            </Link>
                                        </div>
                                    </article>
                                );
                            })}
                        </div>
                    )}
                </section>

                {/* Asymmetric editorial ledger (replaces cookie-cutter 3-card feature row) */}
                <section
                    aria-labelledby="access-rules-heading"
                    className="grid gap-10 border-t pt-14 lg:grid-cols-12"
                    style={{ borderColor: 'var(--cp-border)' }}
                >
                    <div className="lg:col-span-5 space-y-3">
                        <h2 id="access-rules-heading" className="cp-display text-3xl sm:text-4xl">
                            Clear access rules, built for direct support
                        </h2>
                        <p className="text-sm cp-text-muted leading-relaxed max-w-sm">
                            Every membership, pay-per-view release, and private message displays its exact price
                            and access scope before checkout.
                        </p>
                    </div>

                    <div className="lg:col-span-7 divide-y" style={{ borderColor: 'var(--cp-border)' }}>
                        {[
                            {
                                index: '01',
                                title: 'Weekly and monthly memberships',
                                body: 'Follow public updates for free, subscribe on identical member tiers, or purchase individual pay-per-view posts without a recurring commitment.',
                            },
                            {
                                index: '02',
                                title: 'Direct one-to-one messaging',
                                body: 'Persistent creator threads synced across web and mobile with private media attachments, read receipts, and upfront locked-drop pricing.',
                            },
                            {
                                index: '03',
                                title: 'Live studio rooms and private calls',
                                body: 'Join scheduled or instant live broadcasts with real-time chat, or start direct audio and video calls with verified creators.',
                            },
                        ].map((row) => (
                            <div
                                key={row.index}
                                className="grid gap-2 py-5 first:pt-0 sm:grid-cols-12 sm:gap-6"
                                style={{ borderColor: 'var(--cp-border)' }}
                            >
                                <span className="cp-mono text-xs cp-text-muted sm:col-span-2 pt-0.5">
                                    {row.index} /
                                </span>
                                <div className="sm:col-span-10 space-y-1.5">
                                    <h3 className="text-base font-medium">{row.title}</h3>
                                    <p className="text-sm cp-text-muted leading-relaxed">{row.body}</p>
                                </div>
                            </div>
                        ))}
                    </div>
                </section>
            </div>
        </PublicLayout>
    );
}
