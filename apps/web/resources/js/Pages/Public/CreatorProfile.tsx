import React from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Ban, CheckCircle2, ExternalLink, MapPin, MessageSquare } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { PostCard, type SerializedPost } from '@/components/content/PostCard';
import { Button } from '@/components/ui/Button';
import { StatusChip } from '@/components/ui/FormField';
import { resolveCreatorAvatar, resolveCreatorCover } from '@/lib/creatorVisuals';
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
    const resolvedAvatar = resolveCreatorAvatar(creator.username, creator.avatar_url, creator.cover_url);

    return (
        <PublicLayout
            title={`${creator.display_name} (@${creator.username})`}
            description={creator.headline ?? creator.bio ?? `Follow @${creator.username}`}
        >
            <div className="mx-auto max-w-3xl space-y-6 cp-enter">
                <section className="cp-glass-panel overflow-hidden">
                    <div
                        className="relative h-52 sm:h-64 w-full overflow-hidden border-b"
                        style={{ borderColor: 'var(--cp-border)' }}
                    >
                        <img
                            src={resolvedCover}
                            alt={`${creator.display_name} cover`}
                            className="h-full w-full object-cover"
                        />
                        <div className="cp-media-scrim absolute inset-0" />
                        {creator.is_currently_live && (
                            <Link
                                href="/live"
                                className="cp-glass absolute top-4 right-4 inline-flex items-center gap-2 rounded-[8px] px-3 py-1.5 text-xs font-medium"
                                style={{ color: 'var(--cp-text-primary)' }}
                            >
                                <span
                                    className="h-2 w-2 rounded-full"
                                    style={{ backgroundColor: 'var(--cp-error)' }}
                                />
                                <span>Live now</span>
                            </Link>
                        )}
                    </div>

                    <div className="px-6 pb-6 space-y-5">
                        <div className="flex flex-wrap items-end justify-between gap-4 -mt-14 relative z-10">
                            <div className="flex items-end gap-4">
                                <div className={creator.is_currently_live ? 'cp-live-ring shrink-0' : 'shrink-0'}>
                                    <img
                                        src={resolvedAvatar}
                                        alt={creator.display_name}
                                        className="h-24 w-24 rounded-full object-cover border-4"
                                        style={{ borderColor: 'var(--cp-surface-elevated)' }}
                                    />
                                </div>
                                <div className="pb-1 space-y-0.5">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h1 className="cp-display text-3xl sm:text-4xl">{creator.display_name}</h1>
                                        {creator.is_verified_badge && (
                                            <span title={creator.verification_badge_note ?? 'Verified creator'}>
                                                <CheckCircle2
                                                    className="h-5 w-5"
                                                    strokeWidth={1.5}
                                                    style={{ color: 'var(--cp-link)' }}
                                                />
                                            </span>
                                        )}
                                    </div>
                                    <p className="cp-mono text-xs cp-text-muted">
                                        @{creator.username} · {creator.profile_mode === 'free' ? 'Free profile' : 'Members profile'}
                                    </p>
                                </div>
                            </div>

                            {!creator.viewer_state.is_self && (
                                <div className="flex flex-wrap items-center gap-2">
                                    <Button
                                        variant={creator.viewer_state.is_following ? 'secondary' : 'primary'}
                                        onClick={toggleFollow}
                                    >
                                        {creator.viewer_state.is_following ? 'Following' : 'Follow free'}
                                    </Button>
                                    <Button variant="secondary" onClick={openMessageThread}>
                                        <MessageSquare className="h-4 w-4" strokeWidth={1.5} aria-hidden="true" />
                                        <span>Message</span>
                                    </Button>
                                    {isAuthenticated && (
                                        <>
                                            <Button
                                                variant="secondary"
                                                onClick={() => router.post(`/users/${creator.public_id}/mute`)}
                                            >
                                                Mute
                                            </Button>
                                            <Button
                                                variant="secondary"
                                                aria-label={`Block ${creator.display_name}`}
                                                onClick={() => router.post(`/users/${creator.public_id}/block`)}
                                                className="px-3"
                                            >
                                                <Ban className="h-4 w-4" strokeWidth={1.5} aria-hidden="true" />
                                            </Button>
                                        </>
                                    )}
                                </div>
                            )}
                        </div>

                        {creator.headline && <p className="text-base font-medium">{creator.headline}</p>}
                        {creator.bio && (
                            <p className="text-sm cp-text-muted leading-relaxed whitespace-pre-line max-w-prose">
                                {creator.bio}
                            </p>
                        )}

                        {!creator.viewer_state.is_self && plans.length > 0 && (
                            <div className="cp-card-subtle p-5 space-y-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="space-y-0.5">
                                        <p className="text-sm font-medium">Membership tiers</p>
                                        <p className="text-xs cp-text-muted">
                                            Weekly and monthly memberships include the same member posts and stories. Pay-per-view releases are priced separately.
                                        </p>
                                    </div>
                                    {creator.viewer_state.is_subscribed && (
                                        <StatusChip label="Active member" tone="success" />
                                    )}
                                </div>
                                {!creator.viewer_state.is_subscribed && (
                                    <div className="grid gap-2.5 sm:grid-cols-2">
                                        {plans.map((plan) => (
                                            <Button
                                                key={plan.public_id}
                                                variant="primary"
                                                fullWidth
                                                onClick={() => startSubscriptionCheckout(plan)}
                                                className="min-h-[44px]"
                                            >
                                                Subscribe {plan.price_formatted} / {plan.interval}
                                            </Button>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}

                        <div
                            className="flex flex-wrap items-center gap-5 text-xs cp-text-muted border-t pt-4"
                            style={{ borderColor: 'var(--cp-border)' }}
                        >
                            <span className="cp-mono">
                                <strong className="font-medium" style={{ color: 'var(--cp-text-primary)' }}>
                                    {creator.followers_count}
                                </strong>{' '}
                                followers
                            </span>
                            <span className="cp-mono">
                                <strong className="font-medium" style={{ color: 'var(--cp-text-primary)' }}>
                                    {creator.posts_count}
                                </strong>{' '}
                                posts
                            </span>
                            {creator.category && <span>{creator.category.name}</span>}
                            {creator.location_label && (
                                <span className="inline-flex items-center gap-1">
                                    <MapPin className="h-3.5 w-3.5" strokeWidth={1.5} aria-hidden="true" />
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
                                    <ExternalLink className="h-3 w-3" strokeWidth={1.5} aria-hidden="true" />
                                </a>
                            ))}
                        </div>
                    </div>
                </section>

                <section className="space-y-4">
                    <div className="flex items-baseline justify-between">
                        <h2 className="text-lg font-medium">Posts</h2>
                        <span className="cp-mono text-xs cp-text-muted">{posts.length} shown</span>
                    </div>
                    {posts.length === 0 ? (
                        <div className="cp-card p-10 text-center text-sm cp-text-muted">No published posts yet.</div>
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
