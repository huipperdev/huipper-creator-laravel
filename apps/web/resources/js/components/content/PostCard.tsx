import React from 'react';
import { Link, router } from '@inertiajs/react';
import { Bookmark, CheckCircle2, Flag, Heart, Image as ImageIcon, Lock, MessageSquare, Video } from 'lucide-react';
import { StatusChip } from '@/components/ui/FormField';
import { resolveCreatorCover } from '@/lib/creatorVisuals';

export interface SerializedPost {
    public_id: string;
    version: number;
    state: string;
    access_mode: 'public_free' | 'followers_free' | 'subscribers' | 'ppv';
    is_unlocked: boolean;
    lock_reason: string | null;
    ppv_price: { amount_minor: number; currency: string; formatted: string } | null;
    ppv_external_product_id?: string | null;
    watermark?: { enabled: boolean; label: string; opacity: number; position: string } | null;
    teaser_text: string | null;
    caption: string | null;
    tags: string[];
    category: { public_id: string; name: string; slug: string } | null;
    creator: {
        public_id: string;
        display_name: string;
        username: string;
        avatar_url?: string | null;
        cover_url?: string | null;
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

    const coverBackdrop = resolveCreatorCover(post.creator.username, post.creator.cover_url);
    const avatarSrc = post.creator.avatar_url || coverBackdrop;

    return (
        <article className="cp-card overflow-hidden">
            <header className="flex items-center justify-between gap-3 px-5 pt-5 pb-3">
                <Link href={`/c/${post.creator.username}`} className="flex items-center gap-3 min-w-0">
                    <img
                        src={avatarSrc}
                        alt={post.creator.display_name}
                        className="h-10 w-10 shrink-0 rounded-full object-cover border"
                        style={{ borderColor: 'var(--cp-border)' }}
                    />
                    <div className="min-w-0">
                        <p className="text-sm font-semibold inline-flex items-center gap-1.5 truncate">
                            <span className="truncate">{post.creator.display_name}</span>
                            {post.creator.is_verified_badge && (
                                <CheckCircle2 className="h-3.5 w-3.5 shrink-0" style={{ color: 'var(--cp-link)' }} />
                            )}
                        </p>
                        <p className="cp-mono text-xs cp-text-muted truncate">@{post.creator.username}</p>
                    </div>
                </Link>
                <StatusChip
                    label={accessLabel}
                    tone={post.access_mode === 'public_free' ? 'success' : 'primary'}
                />
            </header>

            <div className="px-5 pb-4 space-y-3">
                {post.is_unlocked ? (
                    <>
                        {post.caption && <p className="text-sm leading-relaxed whitespace-pre-line">{post.caption}</p>}
                        {post.media.length > 0 && (
                            <div className={`grid gap-2 ${post.media.length > 1 ? 'sm:grid-cols-2' : ''}`}>
                                {post.media.map((m) => (
                                    <div key={m.public_id} className="relative overflow-hidden rounded-[12px]">
                                        {m.media_kind === 'video' ? (
                                            <video
                                                src={m.playback_url}
                                                controls
                                                muted
                                                playsInline
                                                className="w-full rounded-[12px] border"
                                                style={{ borderColor: 'var(--cp-border)' }}
                                            />
                                        ) : (
                                            <img
                                                src={m.playback_url}
                                                alt={m.alt_text ?? 'Creator post media'}
                                                loading="lazy"
                                                className="w-full rounded-[12px] border object-cover max-h-[420px] transition-transform duration-300 hover:scale-[1.01]"
                                                style={{ borderColor: 'var(--cp-border)' }}
                                            />
                                        )}
                                        {post.watermark?.enabled && (
                                            <span
                                                className="pointer-events-none select-none absolute bottom-2.5 right-3 cp-mono text-[11px] font-medium"
                                                style={{
                                                    color: 'var(--cp-on-primary)',
                                                    opacity: Math.max(0.15, Math.min(0.65, post.watermark.opacity ?? 0.25)),
                                                    textShadow: '0 1px 2px rgba(0,0,0,0.65)',
                                                }}
                                            >
                                                {post.watermark.label}
                                            </span>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </>
                ) : (
                    <div className="cp-locked-stage min-h-[240px] flex items-center justify-center p-5">
                        <img
                            src={coverBackdrop}
                            alt=""
                            aria-hidden="true"
                            className="absolute inset-0 h-full w-full object-cover blur-xl scale-110 opacity-45"
                        />
                        <div className="cp-glass relative z-10 w-full max-w-sm rounded-[16px] p-5 text-center space-y-3">
                            <div
                                className="mx-auto flex h-11 w-11 items-center justify-center rounded-full"
                                style={{ backgroundColor: 'var(--cp-primary-subtle)', color: 'var(--cp-primary)' }}
                            >
                                <Lock className="h-5 w-5" />
                            </div>
                            <div className="space-y-1">
                                <p className="text-sm font-semibold">{post.teaser_text ?? 'Locked creator release'}</p>
                                <p className="text-xs cp-text-muted leading-relaxed">
                                    {post.lock_reason === 'FOLLOWER_REQUIRED' &&
                                        `Follow @${post.creator.username} for free to unlock this post.`}
                                    {post.lock_reason === 'SUBSCRIPTION_REQUIRED' &&
                                        `Subscribe to @${post.creator.username} to unlock VIP feed access.`}
                                    {post.lock_reason === 'PPV_PURCHASE_REQUIRED' &&
                                        `One-time unlock (${post.ppv_price?.formatted ?? ''}). Subscriptions do not include PPV releases.`}
                                </p>
                            </div>
                            {post.media_summary.total_count > 0 && (
                                <div className="cp-mono inline-flex items-center gap-3 text-[11px] cp-text-muted">
                                    <span className="inline-flex items-center gap-1">
                                        <ImageIcon className="h-3.5 w-3.5" />
                                        {post.media_summary.image_count} Photos
                                    </span>
                                    <span className="inline-flex items-center gap-1">
                                        <Video className="h-3.5 w-3.5" />
                                        {post.media_summary.video_count} Videos
                                    </span>
                                </div>
                            )}
                            <div className="pt-1 flex justify-center">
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
                                        className="cp-btn-primary cp-glow-primary inline-flex min-h-[38px] items-center rounded-full px-5 text-xs font-semibold"
                                    >
                                        Unlock for {post.ppv_price.formatted}
                                    </button>
                                )}
                                {(post.lock_reason === 'SUBSCRIPTION_REQUIRED' || post.lock_reason === 'FOLLOWER_REQUIRED') && (
                                    <Link
                                        href={`/c/${post.creator.username}`}
                                        className="cp-btn-primary cp-glow-primary inline-flex min-h-[38px] items-center rounded-full px-5 text-xs font-semibold"
                                    >
                                        {post.lock_reason === 'SUBSCRIPTION_REQUIRED'
                                            ? 'Subscribe to Unlock'
                                            : 'Follow to Unlock'}
                                    </Link>
                                )}
                            </div>
                        </div>
                    </div>
                )}
            </div>

            <footer
                className="flex flex-wrap items-center justify-between gap-3 border-t px-5 py-3 text-xs"
                style={{ borderColor: 'var(--cp-border)' }}
            >
                <div className="flex items-center gap-5">
                    <button
                        type="button"
                        onClick={handleLike}
                        className="inline-flex min-h-[32px] items-center gap-1.5 font-medium transition-opacity hover:opacity-80"
                        style={{ color: post.viewer_state.liked ? 'var(--cp-primary)' : 'var(--cp-text-muted)' }}
                    >
                        <Heart className="h-4 w-4" fill={post.viewer_state.liked ? 'currentColor' : 'none'} />
                        <span className="cp-mono">{post.counts.likes}</span>
                    </button>
                    <Link
                        href={`/posts/${post.public_id}`}
                        className="inline-flex min-h-[32px] items-center gap-1.5 font-medium cp-text-muted transition-opacity hover:opacity-80"
                    >
                        <MessageSquare className="h-4 w-4" />
                        <span className="cp-mono">{post.counts.comments}</span>
                    </Link>
                    <button
                        type="button"
                        onClick={handleBookmark}
                        className="inline-flex min-h-[32px] items-center gap-1.5 font-medium transition-opacity hover:opacity-80"
                        style={{ color: post.viewer_state.bookmarked ? 'var(--cp-primary)' : 'var(--cp-text-muted)' }}
                    >
                        <Bookmark className="h-4 w-4" fill={post.viewer_state.bookmarked ? 'currentColor' : 'none'} />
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
