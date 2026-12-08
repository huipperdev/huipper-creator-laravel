import React from 'react';
import { router, usePage } from '@inertiajs/react';
import { Ban, CheckCircle2, ExternalLink, MapPin } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { PostCard, type SerializedPost } from '@/components/content/PostCard';
import { Button } from '@/components/ui/Button';
import { StatusChip } from '@/components/ui/FormField';
import type { SharedPageProps } from '@/types/platform';

interface CreatorData {
    public_id: string;
    display_name: string;
    username: string;
    headline: string | null;
    bio: string | null;
    profile_mode: 'free' | 'subscription';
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
    posts,
}: {
    creator: CreatorData;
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

    return (
        <PublicLayout
            title={`${creator.display_name} (@${creator.username})`}
            description={creator.headline ?? creator.bio ?? `Follow @${creator.username}`}
        >
            <div className="mx-auto max-w-3xl space-y-6">
                <section className="cp-card p-6 space-y-5">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="flex items-center gap-4">
                            <div
                                className="flex h-16 w-16 items-center justify-center rounded-full text-2xl font-bold"
                                style={{ backgroundColor: 'var(--cp-primary-subtle)', color: 'var(--cp-link)' }}
                            >
                                {creator.display_name.slice(0, 1).toUpperCase()}
                            </div>
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-2xl font-bold">{creator.display_name}</h1>
                                    {creator.is_verified_badge && (
                                        <span title={creator.verification_badge_note ?? 'Verified creator'}>
                                            <CheckCircle2 className="h-5 w-5" style={{ color: 'var(--cp-link)' }} />
                                        </span>
                                    )}
                                    <StatusChip
                                        label={creator.profile_mode === 'free' ? 'Free Profile' : 'Subscription Profile'}
                                        tone="primary"
                                    />
                                </div>
                                <p className="text-sm cp-text-muted">@{creator.username}</p>
                            </div>
                        </div>

                        {!creator.viewer_state.is_self && (
                            <div className="flex items-center gap-2">
                                <Button
                                    variant={creator.viewer_state.is_following ? 'secondary' : 'primary'}
                                    onClick={toggleFollow}
                                >
                                    {creator.viewer_state.is_following ? 'Following' : 'Follow Free'}
                                </Button>
                                {isAuthenticated && (
                                    <Button
                                        variant="secondary"
                                        onClick={() => router.post(`/users/${creator.public_id}/block`)}
                                    >
                                        <Ban className="h-4 w-4" />
                                    </Button>
                                )}
                            </div>
                        )}
                    </div>

                    {creator.headline && <p className="font-medium">{creator.headline}</p>}
                    {creator.bio && <p className="text-sm cp-text-muted whitespace-pre-line">{creator.bio}</p>}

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
                </section>

                <section className="space-y-4">
                    <h2 className="text-lg font-bold">Posts</h2>
                    {posts.length === 0 ? (
                        <div className="cp-card p-8 text-center text-sm cp-text-muted">
                            No published posts yet.
                        </div>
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
