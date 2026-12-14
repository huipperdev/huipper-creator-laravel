import React from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Ban, CheckCircle2, ExternalLink, MapPin, MessageSquare, Radio } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { PostCard, type SerializedPost } from '@/components/content/PostCard';
import { Button } from '@/components/ui/Button';
import { StatusChip } from '@/components/ui/FormField';
import { resolveCreatorCover } from '@/lib/creatorVisuals';
import type { SharedPageProps } from '@/types/platform';

interface CreatorPlanItem {
    public_id: string;
    interval: 'weekly' | 'monthly';
    price_minor: number;
    currency: string;
    price_formatted: string;
}

interface CreatorData {
    public_id: string;
    display_name: string;
    username: string;
    headline: string | null;
    bio: string | null;
    avatar_url?: string | null;
    cover_url?: string | null;
    profile_mode: 'free' | 'subscription';
    is_currently_live?: boolean;
    is_verified_badge: boolean;
    verification_badge_note: string | null;
    external_links: Array<{ label: string; url: string }>;
    location_label: string | null;
    followers_count: number;
    posts_count: number;
    category: { name: string; slug: string } | null;
    viewer_state: {
        is_self: boolean;
        is_following: boolean;
        is_subscribed: boolean;
    };
}

export default function CreatorProfile({
    creator,
    plans = [],
    posts,
}: {
    creator: CreatorData;
    plans?: CreatorPlanItem[];
    posts: SerializedPost[];
}) {
    const { auth } = usePage<SharedPageProps>().props;
    const isAuthenticated = Boolean(auth.user);

    const toggleFollow = () => {
        if (!isAuthenticated) {
            router.visit(`/login?redirect=/c/${creator.username}`);
            return;
        }
        if (creator.viewer_state.is_following) {
            router.delete(`/creators/${creator.public_id}/follow`, { preserveScroll: true });
        } else {
            router.post(`/creators/${creator.public_id}/follow`, {}, { preserveScroll: true });
        }
    };

    const startSubscriptionCheckout = (plan: CreatorPlanItem) => {
        if (!isAuthenticated) {
            router.visit(`/login?redirect=/c/${creator.username}`);
            return;
        }
        if (
            !window.confirm(
                `Subscribe to @${creator.username} (${plan.interval} at ${plan.price_formatted}/${plan.interval})? Includes subscriber-only posts and stories. Pay-per-view posts and locked messages remain separately priced. Cancel anytime before renewal.`
            )
        ) {
            return;
        }
        router.post('/checkout/start', {
            product_type: 'subscription',
            plan_version_public_id: plan.public_id,
        });
    };

    const openMessageThread = () => {
        if (!isAuthenticated) {
            router.visit(`/login?redirect=/c/${creator.username}`);
            return;
        }
        router.post(`/messages/open/${creator.public_id}`);
    };

    const resolvedCover = resolveCreatorCover(creator.username, creator.cover_url);
    const resolvedAvatar = creator.avatar_url || resolvedCover;

    return (
        <PublicLayout
            title={`${creator.display_name} (@${creator.username})`}
            description={creator.headline ?? creator.bio ?? `Follow @${creator.username}`}
        >
            <div className="mx-auto max-w-3xl space-y-6">
                <section className="cp-card overflow-hidden">
                    <div className="relative h-48 sm:h-56 w-full overflow-hidden border-b" style={{ borderColor: 'var(--cp-border)' }}>
                        <img
                            src={resolvedCover}
                            alt={`${creator.display_name} cover`}
                            className="h-full w-full object-cover"
                        />
                        <div
                            className="absolute inset-0"
                            style={{
                                background:
                                    'linear-gradient(to top, var(--cp-surface-elevated) 4%, transparent 65%)',
                            }}
                        />
                        {creator.is_currently_live && (
                            <Link
                                href="/live"
                                className="absolute top-4 right-4 inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold"
                                style={{
                                    backgroundColor: 'var(--cp-error)',
                                    color: 'var(--cp-on-primary)',
                                }}
                            >
                                <Radio className="h-3.5 w-3.5 animate-pulse" />
                                <span>LIVE NOW</span>
                            </Link>
                        )}
                    </div>

                    <div className="px-6 pb-6 space-y-5">
                        <div className="flex flex-wrap items-end justify-between gap-4 -mt-12 relative z-10">
                            <div className="flex items-end gap-4">
                                <div className={creator.is_currently_live ? 'cp-story-ring shrink-0' : 'shrink-0'}>
                                    <img
                                        src={resolvedAvatar}
                                        alt={creator.display_name}
                                        className="h-24 w-24 rounded-full object-cover border-4"
                                        style={{ borderColor: 'var(--cp-surface-elevated)' }}
                                    />
                                </div>
                                <div className="pb-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h1 className="text-2xl font-semibold tracking-tight">{creator.display_name}</h1>
                                        {creator.is_verified_badge && (
                                            <span title={creator.verification_badge_note ?? 'Verified creator'}>
                                                <CheckCircle2 className="h-5 w-5" style={{ color: 'var(--cp-link)' }} />
                                            </span>
                                        )}
                                        <StatusChip
                                            label={
                                                creator.profile_mode === 'free'
                                                    ? 'Free Profile'
                                                    : 'Subscription Profile'
                                            }
                                            tone="primary"
                                        />
                                    </div>
                                    <p className="cp-mono text-sm cp-text-muted">@{creator.username}</p>
                                </div>
                            </div>

                            {!creator.viewer_state.is_self && (
                                <div className="flex flex-wrap items-center gap-2">
                                    <Button
                                        variant={creator.viewer_state.is_following ? 'secondary' : 'primary'}
                                        onClick={toggleFollow}
                                        className="rounded-full px-5"
                                    >
                                        {creator.viewer_state.is_following ? 'Following' : 'Follow Free'}
                                    </Button>
                                    <Button variant="secondary" onClick={openMessageThread} className="rounded-full px-4">
                                        <MessageSquare className="h-4 w-4 mr-1.5 inline" />
                                        Message
                                    </Button>
                                    {isAuthenticated && (
                                        <>
                                            <Button
                                                variant="secondary"
                                                onClick={() => router.post(`/users/${creator.public_id}/mute`)}
                                                className="rounded-full px-4"
                                            >
                                                Mute
                                            </Button>
                                            <Button
                                                variant="secondary"
                                                onClick={() => router.post(`/users/${creator.public_id}/block`)}
                                                className="rounded-full px-3"
                                            >
                                                <Ban className="h-4 w-4" />
                                            </Button>
                                        </>
                                    )}
                                </div>
                            )}
                        </div>

                        {creator.headline && <p className="font-medium">{creator.headline}</p>}
                        {creator.bio && <p className="text-sm cp-text-muted whitespace-pre-line">{creator.bio}</p>}

                        {!creator.viewer_state.is_self && plans.length > 0 && (
                            <div
                                className="rounded-[14px] border p-5 space-y-3 cp-hero-glow"
                                style={{ borderColor: 'color-mix(in srgb, var(--cp-primary) 45%, var(--cp-border))' }}
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <p className="text-sm font-semibold">VIP Membership Subscription</p>
                                        <p className="text-xs cp-text-muted">
                                            Weekly and monthly options unlock identical subscriber posts and stories. PPV releases remain separately priced.
                                        </p>
                                    </div>
                                    {creator.viewer_state.is_subscribed && (
                                        <StatusChip label="Active Subscriber" tone="success" />
                                    )}
                                </div>
                                {!creator.viewer_state.is_subscribed && (
                                    <div className="flex flex-wrap gap-2.5 pt-1">
                                        {plans.map((plan) => (
                                            <Button
                                                key={plan.public_id}
                                                variant="primary"
                                                onClick={() => startSubscriptionCheckout(plan)}
                                                className="rounded-full cp-glow-primary px-6"
                                            >
                                                Subscribe {plan.price_formatted} / {plan.interval}
                                            </Button>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}

                        <div className="flex flex-wrap items-center gap-5 text-xs cp-text-muted border-t pt-4" style={{ borderColor: 'var(--cp-border)' }}>
                            <span className="cp-mono">
                                <strong style={{ color: 'var(--cp-text-primary)' }}>{creator.followers_count}</strong> followers
                            </span>
                            <span className="cp-mono">
                                <strong style={{ color: 'var(--cp-text-primary)' }}>{creator.posts_count}</strong> posts
                            </span>
                            {creator.category && <span>Category: {creator.category.name}</span>}
                            {creator.location_label && (
                                <span className="inline-flex items-center gap-1">
                                    <MapPin className="h-3.5 w-3.5" />
                                    {creator.location_label}
                                </span>
                            )}
                            {creator.external_links.map((lnk) => (
                                <a
                                    key={lnk.url}
                                    href={lnk.url}
                                    target="_blank"
                                    rel="noopener noreferrer nofollow"
                                    className="inline-flex items-center gap-1 cp-link"
                                >
                                    <span>{lnk.label}</span>
                                    <ExternalLink className="h-3 w-3" />
                                </a>
                            ))}
                        </div>
                    </div>
                </section>

                <section className="space-y-4">
                    <h2 className="text-lg font-bold">Posts</h2>
                    {posts.length === 0 ? (
                        <div className="cp-card p-8 text-center text-sm cp-text-muted">No published posts yet.</div>
                    ) : (
                        posts.map((post) => (
                            <PostCard key={post.public_id} post={post} isAuthenticated={isAuthenticated} />
                        ))
                    )}
                </section>
            </div>
        </PublicLayout>
    );
}
