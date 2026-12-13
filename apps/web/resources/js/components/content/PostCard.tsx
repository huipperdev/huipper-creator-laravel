import React from 'react';
import { Link, router } from '@inertiajs/react';
import { Bookmark, CheckCircle2, Flag, Heart, Lock, MessageSquare } from 'lucide-react';
import { StatusChip } from '@/components/ui/FormField';

export interface SerializedPost {
    public_id: string;
    version: number;
    state: string;
    access_mode: 'public_free' | 'followers_free' | 'subscribers' | 'ppv';
    is_unlocked: boolean;
    lock_reason: string | null;
    ppv_price: { amount_minor: number; currency: string; formatted: string } | null;
    teaser_text: string | null;
    caption: string | null;
    tags: string[];
    category: { public_id: string; name: string; slug: string } | null;
    creator: {
        public_id: string;
        display_name: string;
        username: string;
        is_verified_badge: boolean;
    };
    media_summary: { total_count: number; image_count: number; video_count: number };
    media: Array<{
        public_id: string;
        media_kind: string;
        mime: string;
        alt_text: string | null;
        playback_url: string;
    }>;
    comments_enabled: boolean;
    counts: { likes: number; comments: number; bookmarks: number };
    viewer_state: { liked: boolean; bookmarked: boolean };
    published_at_utc: string | null;
}

export function PostCard({
    post,
    isAuthenticated,
}: {
    post: SerializedPost;
    isAuthenticated: boolean;
}) {
    const accessLabel =
        post.access_mode === 'public_free'
            ? 'Public Free'
            : post.access_mode === 'followers_free'
              ? 'Followers Free'
              : post.access_mode === 'subscribers'
                ? 'Subscribers Only'
                : `PPV ${post.ppv_price?.formatted ?? ''}`;

    const handleLike = () => {
        if (!isAuthenticated) {
            router.visit(`/login?redirect=/posts/${post.public_id}`);
            return;
        }
        router.post(
            `/posts/${post.public_id}/like`,
            { like: !post.viewer_state.liked },
            { preserveScroll: true }
        );
    };

    const handleBookmark = () => {
        if (!isAuthenticated) {
            router.visit(`/login?redirect=/posts/${post.public_id}`);
            return;
        }
        router.post(
            `/posts/${post.public_id}/bookmark`,
            { bookmark: !post.viewer_state.bookmarked },
            { preserveScroll: true }
        );
    };

    return (
        <article className="cp-card p-5 space-y-4">
            <header className="flex items-center justify-between gap-3">
                <Link href={`/c/${post.creator.username}`} className="flex items-center gap-3">
                    <div
                        className="flex h-10 w-10 items-center justify-center rounded-full text-sm font-bold"
                        style={{ backgroundColor: 'var(--cp-primary-subtle)', color: 'var(--cp-link)' }}
                    >
                        {post.creator.display_name.slice(0, 1).toUpperCase()}
                    </div>
                    <div>
                        <p className="text-sm font-semibold inline-flex items-center gap-1">
                            <span>{post.creator.display_name}</span>
                            {post.creator.is_verified_badge && (
                                <CheckCircle2 className="h-3.5 w-3.5" style={{ color: 'var(--cp-link)' }} />
                            )}
                        </p>
                        <p className="text-xs cp-text-muted">@{post.creator.username}</p>
                    </div>
                </Link>
                <StatusChip
                    label={accessLabel}
                    tone={post.access_mode === 'public_free' ? 'success' : 'primary'}
                />
            </header>

            {post.is_unlocked ? (
                <div className="space-y-3">
                    {post.caption && <p className="text-sm leading-relaxed whitespace-pre-line">{post.caption}</p>}
                    {post.media.length > 0 && (
                        <div className="grid gap-2 sm:grid-cols-2">
                            {post.media.map((m) =>
                                m.media_kind === 'video' ? (
                                    <video
                                        key={m.public_id}
                                        src={m.playback_url}
                                        controls
                                        muted
                                        playsInline
                                        className="w-full rounded-[12px] border"
                                    />
                                ) : (
                                    <img
                                        key={m.public_id}
                                        src={m.playback_url}
                                        alt={m.alt_text ?? 'Creator post media'}
                                        loading="lazy"
                                        className="w-full rounded-[12px] border object-cover max-h-96"
                                    />
                                )
                            )}
                        </div>
                    )}
                </div>
            ) : (
                <div className="rounded-[12px] border p-5 space-y-2 text-center">
                    <Lock className="mx-auto h-6 w-6" style={{ color: 'var(--cp-link)' }} />
                    <p className="text-sm font-semibold">{post.teaser_text ?? 'Locked creator release'}</p>
                    <p className="text-xs cp-text-muted">
                        {post.lock_reason === 'FOLLOWER_REQUIRED' &&
                            `Follow @${post.creator.username} for free to unlock this post.`}
                        {post.lock_reason === 'SUBSCRIPTION_REQUIRED' &&
                            `Active subscription to @${post.creator.username} required to unlock.`}
                        {post.lock_reason === 'PPV_PURCHASE_REQUIRED' &&
                            `One-time unlock (${post.ppv_price?.formatted ?? ''}) required. Subscriptions do not include PPV posts.`}
                    </p>
                    {post.media_summary.total_count > 0 && (
                        <p className="text-xs cp-text-muted">
                            Includes {post.media_summary.image_count} photo(s) / {post.media_summary.video_count} video(s)
                        </p>
                    )}
                    <div className="pt-2 flex justify-center gap-2">
                        {post.lock_reason === 'PPV_PURCHASE_REQUIRED' && post.ppv_price && (
                            <button
                                type="button"
                                onClick={() => {
                                    if (!isAuthenticated) {
                                        router.visit(`/login?redirect=/posts/${post.public_id}`);
                                        return;
                                    }
                                    if (
                                        !window.confirm(
                                            `Unlock this pay-per-view post from @${post.creator.username} for ${post.ppv_price?.formatted}? One-time non-recurring purchase.`
                                        )
                                    ) {
                                        return;
                                    }
                                    router.post(
                                        '/checkout/start',
                                        { product_type: 'ppv_post', post_public_id: post.public_id },
                                        { preserveScroll: true }
                                    );
                                }}
                                className="cp-btn-primary rounded-[10px] px-4 py-2 text-xs font-semibold"
                            >
                                Unlock for {post.ppv_price.formatted}
                            </button>
                        )}
                        {(post.lock_reason === 'SUBSCRIPTION_REQUIRED' || post.lock_reason === 'FOLLOWER_REQUIRED') && (
                            <Link
                                href={`/c/${post.creator.username}`}
                                className="cp-btn-primary rounded-[10px] px-4 py-2 text-xs font-semibold"
                            >
                                {post.lock_reason === 'SUBSCRIPTION_REQUIRED' ? 'View Subscription Plans' : 'Visit Profile to Follow'}
                            </Link>
                        )}
                    </div>
                </div>
            )}

            <footer className="flex flex-wrap items-center justify-between gap-3 border-t pt-3 text-xs">
                <div className="flex items-center gap-4">
                    <button
                        type="button"
                        onClick={handleLike}
                        className="inline-flex min-h-[36px] items-center gap-1.5 font-medium"
                        style={{ color: post.viewer_state.liked ? 'var(--cp-link)' : 'var(--cp-text-muted)' }}
                    >
                        <Heart className="h-4 w-4" />
                        <span>{post.counts.likes}</span>
                    </button>
                    <Link
                        href={`/posts/${post.public_id}`}
                        className="inline-flex min-h-[36px] items-center gap-1.5 font-medium cp-text-muted"
                    >
                        <MessageSquare className="h-4 w-4" />
                        <span>{post.counts.comments}</span>
                    </Link>
                    <button
                        type="button"
                        onClick={handleBookmark}
                        className="inline-flex min-h-[36px] items-center gap-1.5 font-medium"
                        style={{ color: post.viewer_state.bookmarked ? 'var(--cp-link)' : 'var(--cp-text-muted)' }}
                    >
                        <Bookmark className="h-4 w-4" />
                        <span>Save</span>
                    </button>
                </div>

                {isAuthenticated && (
                    <button
                        type="button"
                        onClick={() =>
                            router.post(
                                '/reports',
                                {
                                    target_type: 'post',
                                    target_public_id: post.public_id,
                                    reason_code: 'policy_violation',
                                },
                                { preserveScroll: true }
                            )
                        }
                        className="inline-flex items-center gap-1 cp-text-muted hover:opacity-80"
                    >
                        <Flag className="h-3.5 w-3.5" />
                        <span>Report</span>
                    </button>
                )}
            </footer>
        </article>
    );
}
