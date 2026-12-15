import React, { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, Heart, Lock, MessageCircle, Play, Users, Video } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { resolveCreatorAvatar, resolveCreatorCover } from '@/lib/creatorVisuals';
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
            {/* Full-bleed Luxury Cinema Hero — Glossy Smoked Glass, Zero AI Neon/Slop */}
            <section className="relative overflow-hidden border-b" style={{ borderColor: 'var(--cp-border)' }}>
                <div className="pointer-events-none absolute inset-0">
                    <img
                        src="/images/showcase/hero-lounge.jpg"
                        alt=""
                        aria-hidden="true"
                        className="h-full w-full object-cover object-center opacity-50"
                    />
                    <div className="cp-hero-scene-scrim absolute inset-0" />
                </div>

                <div className="relative mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:py-20">
                    <div className="grid gap-12 lg:grid-cols-12 lg:items-center">
                        {/* Left Column: High-Fashion Editorial Headline, Glossy CTAs & Live Creator Stories */}
                        <div className="lg:col-span-6 space-y-7 cp-enter">
                            <h1 className="cp-display text-5xl sm:text-6xl lg:text-[64px]">
                                Direct memberships with{' '}
                                <span className="cp-editorial-italic font-normal">independent</span> creators
                            </h1>

                            <p className="max-w-lg text-base sm:text-lg cp-text-muted leading-relaxed">
                                Subscribe weekly or monthly for private studio drops, purchase individual
                                pay-per-view releases, message creators one-to-one, and join HD live rooms.
                            </p>

                            <div className="flex flex-wrap items-center gap-3 pt-1">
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
                                            <Play className="h-3.5 w-3.5" strokeWidth={1.5} />
                                            <span>Explore studios</span>
                                        </Link>
                                    </>
                                )}
                            </div>

                            {/* Clean Live Creator Stories Strip */}
                            {featuredCreators.length > 0 && (
                                <div className="pt-4 space-y-3 border-t" style={{ borderColor: 'var(--cp-border)' }}>
                                    <p className="text-xs cp-text-muted">Active studios on {branding.app_name}</p>
                                    <div className="flex items-center gap-4 overflow-x-auto pb-1">
                                        {featuredCreators.map((creator) => {
                                            const avatar = resolveCreatorAvatar(
                                                creator.username,
                                                creator.avatar_url,
                                                creator.cover_url
                                            );
                                            return (
                                                <Link
                                                    key={creator.public_id}
                                                    href={`/c/${creator.username}`}
                                                    className="group flex flex-col items-center gap-1.5 shrink-0"
                                                >
                                                    <div className="relative">
                                                        <div
                                                            className={`${
                                                                creator.is_currently_live ? 'cp-live-ring' : 'cp-story-ring'
                                                            } transition-opacity group-hover:opacity-85`}
                                                        >
                                                            <img
                                                                src={avatar}
                                                                alt={creator.display_name}
                                                                className="h-14 w-14 rounded-full object-cover border-2"
                                                                style={{ borderColor: 'var(--cp-surface)' }}
                                                            />
                                                        </div>
                                                        {creator.is_currently_live && (
                                                            <span
                                                                className="absolute -bottom-1 left-1/2 -translate-x-1/2 rounded-[5px] px-1.5 py-0.5 text-[10px] font-medium"
                                                                style={{
                                                                    backgroundColor: 'var(--cp-error)',
                                                                    color: 'var(--cp-on-primary)',
                                                                }}
                                                            >
                                                                Live
                                                            </span>
                                                        )}
                                                    </div>
                                                    <span className="max-w-[68px] truncate text-xs cp-text-muted">
                                                        {creator.display_name.split(' ')[0]}
                                                    </span>
                                                </Link>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}
                        </div>

                        {/* Right Column: Single Centerpiece Smoked-Glass 3:4 Portrait Showcase (Zero Tilted Stickers) */}
                        <div className="lg:col-span-6 cp-enter cp-enter-delay-1">
                            <div className="cp-glass-panel overflow-hidden mx-auto max-w-[440px] lg:ml-auto lg:mr-0">
                                <div className="relative h-[470px] sm:h-[510px] w-full overflow-hidden">
                                    <img
                                        src="/images/showcase/avatar-artist.jpg"
                                        alt="Nadia Atelier studio showcase"
                                        className="h-full w-full object-cover object-top"
                                    />
                                    <div className="cp-portrait-scrim absolute inset-0" />

                                    <div className="absolute top-4 left-4 right-4 flex items-center justify-between gap-2">
                                        <span className="cp-glass inline-flex items-center gap-2 rounded-[8px] px-2.5 py-1 text-xs font-medium">
                                            <span
                                                className="h-1.5 w-1.5 rounded-full"
                                                style={{ backgroundColor: 'var(--cp-error)' }}
                                            />
                                            <span>Live room · 1,240</span>
                                        </span>
                                        <span className="cp-glass cp-mono rounded-[8px] px-2.5 py-1 text-xs">
                                            142 posts · 48 clips
                                        </span>
                                    </div>

                                    {/* Sleek Smoked-Glass Control Dock */}
                                    <div className="absolute bottom-4 left-4 right-4 cp-glass rounded-[16px] p-4 space-y-3.5">
                                        <div className="flex items-center justify-between gap-3">
                                            <div className="min-w-0">
                                                <p className="text-base font-semibold inline-flex items-center gap-1.5 truncate text-white">
                                                    <span>Nadia Atelier</span>
                                                    <CheckCircle2
                                                        className="h-4 w-4 shrink-0"
                                                        strokeWidth={1.5}
                                                        style={{ color: 'var(--cp-link)' }}
                                                    />
                                                </p>
                                                <p className="cp-mono text-xs text-white/70 truncate">@nadia_atelier</p>
                                            </div>
                                            <Link
                                                href={auth.user ? '/discover' : '/register'}
                                                className="cp-btn-accent inline-flex h-9 items-center rounded-[10px] px-4 text-xs font-medium shrink-0"
                                            >
                                                Subscribe
                                            </Link>
                                        </div>

                                        <div className="grid grid-cols-2 gap-1 rounded-[10px] bg-black/35 p-1 border border-white/10">
                                            <button
                                                type="button"
                                                onClick={() => setBillingPreview('weekly')}
                                                className={`rounded-[7px] px-3 py-1.5 text-center text-xs font-medium transition-colors ${
                                                    billingPreview === 'weekly'
                                                        ? 'bg-white text-black'
                                                        : 'text-white/70 hover:text-white'
                                                }`}
                                            >
                                                Weekly · <span className="cp-mono">$4.50</span>
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setBillingPreview('monthly')}
                                                className={`rounded-[7px] px-3 py-1.5 text-center text-xs font-medium transition-colors ${
                                                    billingPreview === 'monthly'
                                                        ? 'bg-white text-black'
                                                        : 'text-white/70 hover:text-white'
                                                }`}
                                            >
                                                Monthly · <span className="cp-mono">$14.00</span>
                                            </button>
                                        </div>

                                        <div className="flex items-center justify-between text-xs text-white/70 pt-0.5">
                                            <span className="inline-flex items-center gap-1.5">
                                                <Heart className="h-3.5 w-3.5" strokeWidth={1.5} />
                                                <span className="cp-mono">14.2k</span>
                                            </span>
                                            <span className="inline-flex items-center gap-1.5">
                                                <MessageCircle className="h-3.5 w-3.5" strokeWidth={1.5} />
                                                <span>1:1 direct chat</span>
                                            </span>
                                            <span className="cp-mono">
                                                {billingPreview === 'monthly' ? 'Cancel anytime' : '$6.00 PPV drops'}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 space-y-24">
                {/* Balanced Full-Bleed Glossy Portrait Creator Showcase */}
                <section aria-labelledby="featured-creators-heading" className="space-y-8">
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <div className="space-y-1">
                            <h2 id="featured-creators-heading" className="cp-display text-3xl sm:text-4xl">
                                Featured creators on {branding.app_name}
                            </h2>
                            <p className="text-sm cp-text-muted">
                                Full-bleed creator studios publishing weekly drops, private stories, and live sessions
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
                        <div className="cp-card p-12 text-center space-y-2">
                            <Users className="mx-auto h-6 w-6 cp-text-muted" strokeWidth={1.5} />
                            <p className="text-sm font-medium">No creators published yet</p>
                        </div>
                    ) : (
                        <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                            {featuredCreators.map((creator, idx) => {
                                const portraitSrc = resolveCreatorAvatar(
                                    creator.username,
                                    creator.avatar_url,
                                    creator.cover_url
                                );
                                const isWideSpotlight = featuredCreators.length === 5 && idx === 0;
                                const backdropSrc = isWideSpotlight
                                    ? resolveCreatorCover(creator.username, creator.cover_url)
                                    : portraitSrc;

                                return (
                                    <Link
                                        key={creator.public_id}
                                        href={`/c/${creator.username}`}
                                        className={`cp-portrait-card group block ${
                                            isWideSpotlight ? 'sm:col-span-2 lg:col-span-2 h-[420px]' : 'h-[420px]'
                                        }`}
                                    >
                                        <img
                                            src={backdropSrc}
                                            alt={creator.display_name}
                                            loading="lazy"
                                            className="cp-portrait-img h-full w-full object-cover object-top"
                                        />
                                        <div className="cp-portrait-scrim absolute inset-0" />

                                        <div className="absolute top-4 left-4 right-4 flex items-center justify-between gap-2">
                                            <span className="cp-glass cp-mono rounded-[8px] px-2.5 py-1 text-xs">
                                                {creator.profile_mode === 'subscription' ? 'Members' : 'Free'}
                                            </span>
                                            {creator.is_currently_live && (
                                                <span className="cp-glass inline-flex items-center gap-1.5 rounded-[8px] px-2.5 py-1 text-xs font-medium">
                                                    <span
                                                        className="h-1.5 w-1.5 rounded-full"
                                                        style={{ backgroundColor: 'var(--cp-error)' }}
                                                    />
                                                    <span>Live</span>
                                                </span>
                                            )}
                                        </div>

                                        {/* Compact Smoked-Glass Bottom Bar — Keeps 75%+ of Portrait Unobstructed */}
                                        <div className="absolute bottom-3.5 left-3.5 right-3.5 cp-glass rounded-[14px] p-3.5 flex items-center justify-between gap-3">
                                            <div className="flex items-center gap-3 min-w-0">
                                                <img
                                                    src={portraitSrc}
                                                    alt={creator.display_name}
                                                    loading="lazy"
                                                    className="h-11 w-11 shrink-0 rounded-full object-cover border border-white/25"
                                                />
                                                <div className="min-w-0">
                                                    <h3 className="text-sm font-semibold inline-flex items-center gap-1.5 truncate max-w-full text-white">
                                                        <span className="truncate">{creator.display_name}</span>
                                                        <CheckCircle2
                                                            className="h-3.5 w-3.5 shrink-0"
                                                            strokeWidth={1.5}
                                                            style={{ color: 'var(--cp-link)' }}
                                                        />
                                                    </h3>
                                                    <p className="cp-mono text-xs text-white/70 truncate">
                                                        @{creator.username}
                                                    </p>
                                                </div>
                                            </div>
                                            <span className="inline-flex h-8 shrink-0 items-center gap-1 rounded-[8px] bg-white px-3 text-xs font-medium text-black">
                                                <span>View</span>
                                                <ArrowRight className="h-3 w-3" strokeWidth={1.5} />
                                            </span>
                                        </div>
                                    </Link>
                                );
                            })}
                        </div>
                    )}
                </section>

                {/* Smoked-Glass 4-Tile Visual Bento Showcase (Apple Keynote Style — Zero Neon) */}
                <section aria-labelledby="bento-heading" className="space-y-8">
                    <div className="space-y-1.5 max-w-xl">
                        <h2 id="bento-heading" className="cp-display text-3xl sm:text-4xl">
                            Built for direct creator memberships
                        </h2>
                        <p className="text-sm cp-text-muted leading-relaxed">
                            Transparent recurring tiers, one-time pay-per-view releases, direct messaging, and
                            live broadcasts inside one unified studio.
                        </p>
                    </div>

                    <div className="grid gap-5 lg:grid-cols-12">
                        {/* Tile 1: Weekly & Monthly Membership Passes */}
                        <div className="cp-bento-tile lg:col-span-7 p-6 sm:p-7 flex flex-col justify-between gap-6">
                            <div className="space-y-1.5 max-w-md">
                                <h3 className="text-lg font-semibold">Weekly tiers and instant PPV drops</h3>
                                <p className="text-sm cp-text-muted leading-relaxed">
                                    Weekly and monthly memberships grant identical access to member posts and
                                    24-hour stories, with optional one-time pay-per-view releases.
                                </p>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="cp-card-subtle p-4 space-y-1">
                                    <p className="text-xs cp-text-muted">Weekly tier</p>
                                    <p className="cp-mono text-2xl font-semibold">
                                        $4.50<span className="text-xs font-normal cp-text-muted">/wk</span>
                                    </p>
                                    <p className="text-xs cp-text-muted">Member feed and stories</p>
                                </div>
                                <div
                                    className="cp-card-subtle p-4 space-y-1"
                                    style={{ borderColor: 'var(--cp-primary)' }}
                                >
                                    <p className="text-xs font-medium" style={{ color: 'var(--cp-link)' }}>
                                        Monthly tier
                                    </p>
                                    <p className="cp-mono text-2xl font-semibold">
                                        $14.00<span className="text-xs font-normal cp-text-muted">/mo</span>
                                    </p>
                                    <p className="text-xs cp-text-muted">Full access, cancel anytime</p>
                                </div>
                            </div>
                        </div>

                        {/* Tile 2: HD Live Rooms & 1:1 Video Calls */}
                        <div className="cp-bento-tile lg:col-span-5 p-6 sm:p-7 flex flex-col justify-between gap-6">
                            <div className="space-y-1.5">
                                <h3 className="text-lg font-semibold">HD live rooms and 1:1 calls</h3>
                                <p className="text-sm cp-text-muted leading-relaxed">
                                    Host scheduled or instant broadcasts with live chat, or accept direct audio
                                    and video calls from fans.
                                </p>
                            </div>
                            <div className="cp-card-subtle p-4 flex items-center justify-between gap-3">
                                <div className="flex items-center gap-3 min-w-0">
                                    <div className="cp-live-ring shrink-0">
                                        <img
                                            src="/images/showcase/avatar-producer.jpg"
                                            alt=""
                                            aria-hidden="true"
                                            className="h-10 w-10 rounded-full object-cover"
                                        />
                                    </div>
                                    <div className="min-w-0">
                                        <p className="text-xs font-medium truncate">Backstage synth session</p>
                                        <p className="cp-mono text-xs cp-text-muted">HD stream · Live chat</p>
                                    </div>
                                </div>
                                <span className="cp-btn-accent inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-[10px]">
                                    <Video className="h-4 w-4" strokeWidth={1.5} />
                                </span>
                            </div>
                        </div>

                        {/* Tile 3: Direct 1-on-1 Messaging */}
                        <div className="cp-bento-tile lg:col-span-5 p-6 sm:p-7 flex flex-col justify-between gap-6">
                            <div className="space-y-1.5">
                                <h3 className="text-lg font-semibold">Direct one-to-one messaging</h3>
                                <p className="text-sm cp-text-muted leading-relaxed">
                                    Private creator threads with photo attachments, locked media drops, and
                                    real-time web and mobile sync.
                                </p>
                            </div>
                            <div className="space-y-2.5">
                                <div className="cp-card-subtle px-3.5 py-2.5 text-xs max-w-[85%] inline-flex items-center gap-2">
                                    <Lock className="h-3.5 w-3.5 shrink-0 cp-text-muted" strokeWidth={1.5} />
                                    <span>Behind-the-scenes studio set · $4.50</span>
                                </div>
                                <div className="ml-auto rounded-[12px] px-3.5 py-2.5 text-xs font-medium max-w-[78%] cp-btn-accent">
                                    Unlocked — lighting on frame 3 is crisp
                                </div>
                            </div>
                        </div>

                        {/* Tile 4: Creator Studio & Double-Entry Payouts */}
                        <div className="cp-bento-tile lg:col-span-7 p-6 sm:p-7 flex flex-col justify-between gap-6">
                            <div className="flex flex-wrap items-start justify-between gap-4">
                                <div className="space-y-1.5 max-w-md">
                                    <h3 className="text-lg font-semibold">Creator studio and direct payouts</h3>
                                    <p className="text-sm cp-text-muted leading-relaxed">
                                        Publish media, track retention cohorts, and withdraw settled balances through
                                        a verified double-entry ledger.
                                    </p>
                                </div>
                                <Link
                                    href={auth.user ? '/creator/apply' : '/register'}
                                    className="cp-btn-primary inline-flex h-9 items-center gap-1.5 rounded-[10px] px-4 text-xs font-medium shrink-0"
                                >
                                    <span>Open studio</span>
                                    <ArrowRight className="h-3.5 w-3.5" strokeWidth={1.5} />
                                </Link>
                            </div>
                            <div className="cp-card-subtle p-4 flex flex-wrap items-center justify-between gap-4">
                                <div>
                                    <p className="text-xs cp-text-muted">Settled monthly earnings</p>
                                    <p className="cp-mono text-2xl sm:text-3xl font-semibold">$4,820.00</p>
                                </div>
                                <div className="flex items-center gap-6 text-xs">
                                    <div>
                                        <p className="font-medium">Double-entry</p>
                                        <p className="cp-text-muted">Verified ledger</p>
                                    </div>
                                    <div>
                                        <p className="font-medium">Stripe Connect</p>
                                        <p className="cp-text-muted">Direct payouts</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </PublicLayout>
    );
}
