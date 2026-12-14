import React from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Ban, CheckCircle2, ExternalLink, MapPin, MessageSquare, Radio } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { PostCard, type SerializedPost } from '@/components/content/PostCard';
import { Button } from '@/components/ui/Button';
import { StatusChip } from '@/components/ui/FormField';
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

    return (
        <PublicLayout
            title={`${creator.display_name} (@${creator.username})`}
            description={creator.headline ?? creator.bio ?? `Follow @${creator.username}`}
        >
            <div className="mx-auto max-w-3xl space-y-6">
                <section className="cp-card overflow-hidden">
                    {creator.cover_url && (
                        <div className="h-44 w-full overflow-hidden border-b" style={{ borderColor: 'var(--cp-border)' }}>
                            <img
                                src={creator.cover_url}
                                alt={`${creator.display_name} cover`}
                                className="h-full w-full object-cover"
                            />
                        </div>
                    )}
                    <div className="p-6 space-y-5">
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div className="flex items-center gap-4">
                                {creator.avatar_url ? (
                                    <img
                                        src={creator.avatar_url}
                                        alt={creator.display_name}
                                        className="h-16 w-16 rounded-full object-cover border"
                                        style={{ borderColor: 'var(--cp-border)' }}
                                    />
                                ) : (
                                    <div
                                        className="flex h-16 w-16 items-center justify-center rounded-full text-2xl font-bold"
                                        style={{ backgroundColor: 'var(--cp-primary-subtle)', color: 'var(--cp-link)' }}
                                    >
                                        {creator.display_name.slice(0, 1).toUpperCase()}
                                    </div>
                                )}
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h1 className="text-2xl font-bold">{creator.display_name}</h1>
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
                                        {creator.is_currently_live && (
                                            <Link
                                                href="/live"
                                                className="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                                style={{
                                                    backgroundColor: 'var(--cp-error)',
                                                    color: 'var(--cp-on-primary)',
                                                }}
                                            >
                                                <Radio className="h-3 w-3" />
                                                <span>LIVE</span>
                                            </Link>
                                        )}
                                    </div>
                                    <p className="text-sm cp-text-muted">@{creator.username}</p>
                                </div>
                            </div>

                            {!creator.viewer_state.is_self && (
                                <div className="flex flex-wrap items-center gap-2">
                                    <Button
                                        variant={creator.viewer_state.is_following ? 'secondary' : 'primary'}
                                        onClick={toggleFollow}
                                    >
                                        {creator.viewer_state.is_following ? 'Following' : 'Follow Free'}
                                    </Button>
                                    <Button variant="secondary" onClick={openMessageThread}>
                                        <MessageSquare className="h-4 w-4 mr-1.5 inline" />
                                        Message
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
                                                onClick={() => router.post(`/users/${creator.public_id}/block`)}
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
                                className="rounded-[12px] border p-4 space-y-3"
                                style={{ borderColor: 'var(--cp-border)' }}
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <p className="text-sm font-semibold">Member Subscriptions</p>
                                        <p className="text-xs cp-text-muted">
                                            Weekly and monthly options unlock identical subscriber posts and stories. PPV releases remain separately priced.
                                        </p>
                                    </div>
                                    {creator.viewer_state.is_subscribed && (
                                        <StatusChip label="Active Subscriber" tone="success" />
                                    )}
                                </div>
                                {!creator.viewer_state.is_subscribed && (
                                    <div className="flex flex-wrap gap-2">
                                        {plans.map((plan) => (
                                            <Button
                                                key={plan.public_id}
                                                variant="primary"
                                                onClick={() => startSubscriptionCheckout(plan)}
                                            >
                                                Subscribe {plan.price_formatted} / {plan.interval}
                                            </Button>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}

                        <div className="flex flex-wrap items-center gap-4 text-xs cp-text-muted border-t pt-4">
                            <span>
                                <strong>{creator.followers_count}</strong> followers
                            </span>
                            <span>
                                <strong>{creator.posts_count}</strong> posts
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
