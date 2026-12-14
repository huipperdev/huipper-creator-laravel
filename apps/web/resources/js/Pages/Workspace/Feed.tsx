import React, { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { CheckCircle2, Compass, PenTool, Search, X } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { PostCard, type SerializedPost } from '@/components/content/PostCard';
import { Button } from '@/components/ui/Button';
import { resolveCreatorCover } from '@/lib/creatorVisuals';
import type { SharedPageProps } from '@/types/platform';

interface StoryGroup {
    creator: { public_id: string; display_name: string; username: string };
    items: Array<{
        public_id: string;
        access_mode: string;
        is_unlocked: boolean;
        benefit_explanation: string | null;
        caption: string | null;
        media: { playback_url: string; media_kind: string } | null;
        expires_at_utc: string | null;
    }>;
}

interface SuggestedCreator {
    public_id: string;
    display_name: string;
    username: string;
    headline?: string | null;
    avatar_url?: string | null;
    cover_url?: string | null;
    is_currently_live?: boolean;
    is_verified_badge?: boolean;
    is_following?: boolean;
    profile_mode?: string;
}

export default function Feed({
    posts = [],
    storyGroups = [],
    nextCursor = null,
    suggestedCreators = [],
}: {
    posts?: SerializedPost[];
    storyGroups?: StoryGroup[];
    nextCursor?: string | null;
    suggestedCreators?: SuggestedCreator[];
}) {
    const { auth } = usePage<SharedPageProps>().props;
    const [activeStoryGroup, setActiveStoryGroup] = useState<StoryGroup | null>(null);
    const [activeStoryIdx, setActiveStoryIdx] = useState(0);
    const [storyReply, setStoryReply] = useState('');
    const [searchQuery, setSearchQuery] = useState('');

    const isApprovedCreator =
        auth.user?.primary_role === 'creator' && auth.user?.creator_review_state === 'approved';

    const recordView = (storyPublicId: string) => {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        void fetch(`/stories/${storyPublicId}/view`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
        });
    };

    return (
        <WorkspaceLayout title="Following Feed">
            <div className="grid gap-6 lg:grid-cols-12 items-start">
                <div className="lg:col-span-8 space-y-5">
                    {storyGroups.length > 0 && (
                        <section aria-label="Active 24-hour creator stories" className="cp-card p-4">
                            <div className="flex gap-4 overflow-x-auto pb-1">
                                {storyGroups.map((group) => (
                                    <button
                                        key={group.creator.public_id}
                                        type="button"
                                        onClick={() => {
                                            setActiveStoryGroup(group);
                                            setActiveStoryIdx(0);
                                            if (group.items[0]?.is_unlocked) {
                                                recordView(group.items[0].public_id);
                                            }
                                        }}
                                        className="flex flex-col items-center gap-1.5 shrink-0 group"
                                    >
                                        <span className="cp-story-ring transition-transform group-hover:scale-105">
                                            <img
                                                src={resolveCreatorCover(group.creator.username)}
                                                alt={group.creator.display_name}
                                                className="h-14 w-14 rounded-full object-cover border-2"
                                                style={{ borderColor: 'var(--cp-surface-elevated)' }}
                                            />
                                        </span>
                                        <span className="cp-mono max-w-[76px] truncate text-[11px]">
                                            @{group.creator.username}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        </section>
                    )}

                    <div className="cp-card p-4 flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3 min-w-0">
                            <div
                                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold"
                                style={{ backgroundColor: 'var(--cp-primary-subtle)', color: 'var(--cp-primary)' }}
                            >
                                {(auth.user?.display_name ?? 'U').slice(0, 1).toUpperCase()}
                            </div>
                            <div className="min-w-0">
                                <p className="text-sm font-medium truncate">
                                    {isApprovedCreator ? 'Share a new post, PPV drop, or go live' : 'Discover new creator drops & live rooms'}
                                </p>
                                <p className="text-xs cp-text-muted truncate">
                                    {isApprovedCreator ? 'Publish directly from your creator studio.' : 'Follow free creators or subscribe to unlock exclusive feeds.'}
                                </p>
                            </div>
                        </div>
                        <Link
                            href={isApprovedCreator ? '/studio' : '/discover'}
                            className="cp-btn-primary inline-flex min-h-[36px] items-center gap-1.5 rounded-full px-4 text-xs font-semibold shrink-0"
                        >
                            {isApprovedCreator ? <PenTool className="h-3.5 w-3.5" /> : <Compass className="h-3.5 w-3.5" />}
                            <span>{isApprovedCreator ? 'Compose Post' : 'Discover'}</span>
                        </Link>
                    </div>

                    {activeStoryGroup && activeStoryGroup.items[activeStoryIdx] && (
                        <div
                            className="fixed inset-0 z-50 flex items-center justify-center p-4"
                            style={{ backgroundColor: 'rgba(0,0,0,0.72)' }}
                        >
                            <div className="cp-card w-full max-w-lg p-5 space-y-4">
                                <div className="flex items-center justify-between">
                                    <div>
                                        <p className="cp-mono text-sm font-semibold">@{activeStoryGroup.creator.username}</p>
                                        <p className="text-xs cp-text-muted">
                                            Story {activeStoryIdx + 1} of {activeStoryGroup.items.length}
                                            {activeStoryGroup.items[activeStoryIdx].expires_at_utc
                                                ? ` · Expires ${new Date(activeStoryGroup.items[activeStoryIdx].expires_at_utc!).toLocaleTimeString()}`
                                                : ''}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        aria-label="Close story viewer"
                                        onClick={() => setActiveStoryGroup(null)}
                                        className="cp-btn-secondary h-8 w-8 inline-flex items-center justify-center rounded-full"
                                    >
                                        <X className="h-4 w-4" />
                                    </button>
                                </div>

                                {activeStoryGroup.items[activeStoryIdx].is_unlocked ? (
                                    <div className="space-y-3">
                                        {activeStoryGroup.items[activeStoryIdx].media &&
                                            (activeStoryGroup.items[activeStoryIdx].media!.media_kind === 'video' ? (
                                                <video
                                                    src={activeStoryGroup.items[activeStoryIdx].media!.playback_url}
                                                    controls
                                                    autoPlay
                                                    playsInline
                                                    className="mx-auto max-h-96 rounded-[12px] border"
                                                    style={{ borderColor: 'var(--cp-border)' }}
                                                />
                                            ) : (
                                                <img
                                                    src={activeStoryGroup.items[activeStoryIdx].media!.playback_url}
                                                    alt="Creator story"
                                                    className="mx-auto max-h-96 rounded-[12px] border object-contain"
                                                    style={{ borderColor: 'var(--cp-border)' }}
                                                />
                                            ))}
                                        {activeStoryGroup.items[activeStoryIdx].caption && (
                                            <p className="text-sm text-center">
                                                {activeStoryGroup.items[activeStoryIdx].caption}
                                            </p>
                                        )}
                                        <form
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                if (!storyReply.trim()) return;
                                                const sid = activeStoryGroup.items[activeStoryIdx].public_id;
                                                router.post(
                                                    `/stories/${sid}/reply`,
                                                    { body: storyReply },
                                                    {
                                                        onSuccess: () => {
                                                            setStoryReply('');
                                                            setActiveStoryGroup(null);
                                                        },
                                                    },
                                                );
                                            }}
                                            className="flex gap-2 pt-1"
                                        >
                                            <input
                                                type="text"
                                                value={storyReply}
                                                onChange={(e) => setStoryReply(e.target.value)}
                                                placeholder={`Reply to @${activeStoryGroup.creator.username}...`}
                                                className="cp-input flex-1 text-xs rounded-full"
                                            />
                                            <Button type="submit">Reply</Button>
                                        </form>
                                    </div>
                                ) : (
                                    <div className="cp-locked-stage p-6 text-center text-sm cp-text-muted">
                                        {activeStoryGroup.items[activeStoryIdx].benefit_explanation ??
                                            'Subscription required to view this story.'}
                                    </div>
                                )}

                                <div className="flex justify-between">
                                    <Button
                                        variant="secondary"
                                        disabled={activeStoryIdx === 0}
                                        onClick={() => {
                                            const nextIdx = Math.max(0, activeStoryIdx - 1);
                                            setActiveStoryIdx(nextIdx);
                                            if (activeStoryGroup.items[nextIdx]?.is_unlocked) {
                                                recordView(activeStoryGroup.items[nextIdx].public_id);
                                            }
                                        }}
                                    >
                                        Previous
                                    </Button>
                                    <Button
                                        variant="secondary"
                                        disabled={activeStoryIdx >= activeStoryGroup.items.length - 1}
                                        onClick={() => {
                                            const nextIdx = Math.min(activeStoryGroup.items.length - 1, activeStoryIdx + 1);
                                            setActiveStoryIdx(nextIdx);
                                            if (activeStoryGroup.items[nextIdx]?.is_unlocked) {
                                                recordView(activeStoryGroup.items[nextIdx].public_id);
                                            }
                                        }}
                                    >
                                        Next
                                    </Button>
                                </div>
                            </div>
                        </div>
                    )}

                    {posts.length === 0 ? (
                        <section className="cp-card p-10 text-center space-y-3">
                            <Compass className="mx-auto h-8 w-8 cp-text-muted" />
                            <h3 className="text-base font-semibold">Your following timeline is waiting</h3>
                            <p className="mx-auto max-w-md text-sm cp-text-muted">
                                Follow approved creators in Discover or from Suggestions to see their posts, locked PPV drops, and stories here.
                            </p>
                            <div className="pt-2">
                                <Link
                                    href="/discover"
                                    className="cp-btn-primary cp-glow-primary inline-flex min-h-[42px] items-center rounded-full px-6 text-sm font-semibold"
                                >
                                    Explore Creators
                                </Link>
                            </div>
                        </section>
                    ) : (
                        <div className="space-y-4">
                            {posts.map((post) => (
                                <PostCard key={post.public_id} post={post} isAuthenticated={Boolean(auth.user)} />
                            ))}

                            {nextCursor && (
                                <div className="flex justify-center pt-2">
                                    <Button
                                        variant="secondary"
                                        onClick={() =>
                                            router.get('/feed', { cursor: nextCursor }, { preserveScroll: true })
                                        }
                                    >
                                        Load Older Posts
                                    </Button>
                                </div>
                            )}
                        </div>
                    )}
                </div>

                <aside className="lg:col-span-4 space-y-4 lg:sticky lg:top-6">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.get('/discover', { q: searchQuery });
                        }}
                        className="relative"
                    >
                        <Search className="pointer-events-none absolute left-3.5 top-3.5 h-4 w-4 cp-text-muted" />
                        <input
                            type="search"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Search creators or tags"
                            aria-label="Search creators"
                            className="cp-input rounded-full pl-10 text-sm"
                        />
                    </form>

                    <div className="cp-card p-4 space-y-3">
                        <div className="flex items-center justify-between">
                            <h2 className="text-xs font-semibold uppercase tracking-wider cp-text-muted">
                                Suggestions
                            </h2>
                            <Link href="/discover" className="text-xs font-medium cp-link">
                                See all
                            </Link>
                        </div>

                        {suggestedCreators.length === 0 ? (
                            <p className="text-xs cp-text-muted">Explore Discover to find approved creators.</p>
                        ) : (
                            <div className="space-y-3">
                                {suggestedCreators.map((creator) => {
                                    const cover = resolveCreatorCover(creator.username, creator.cover_url);
                                    const avatar = creator.avatar_url || cover;
                                    return (
                                        <Link
                                            key={creator.public_id}
                                            href={`/c/${creator.username}`}
                                            className="block rounded-[12px] border overflow-hidden cp-card-lift"
                                            style={{ borderColor: 'var(--cp-border)' }}
                                        >
                                            <div className="relative h-16 w-full overflow-hidden">
                                                <img
                                                    src={cover}
                                                    alt={creator.display_name}
                                                    className="h-full w-full object-cover"
                                                />
                                                <div
                                                    className="absolute inset-0"
                                                    style={{
                                                        background:
                                                            'linear-gradient(to top, var(--cp-surface-elevated) 8%, transparent 80%)',
                                                    }}
                                                />
                                                {creator.is_currently_live && (
                                                    <span
                                                        className="absolute top-2 right-2 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                                        style={{
                                                            backgroundColor: 'var(--cp-error)',
                                                            color: 'var(--cp-on-primary)',
                                                        }}
                                                    >
                                                        LIVE
                                                    </span>
                                                )}
                                            </div>
                                            <div className="px-3 pb-3 flex items-center justify-between gap-2 -mt-5 relative z-10">
                                                <div className="flex items-center gap-2.5 min-w-0">
                                                    <img
                                                        src={avatar}
                                                        alt={creator.display_name}
                                                        className="h-11 w-11 shrink-0 rounded-full object-cover border-2"
                                                        style={{ borderColor: 'var(--cp-surface-elevated)' }}
                                                    />
                                                    <div className="pt-3 min-w-0">
                                                        <p className="text-xs font-semibold inline-flex items-center gap-1 truncate max-w-full">
                                                            <span className="truncate">{creator.display_name}</span>
                                                            {creator.is_verified_badge && (
                                                                <CheckCircle2 className="h-3 w-3 shrink-0" style={{ color: 'var(--cp-link)' }} />
                                                            )}
                                                        </p>
                                                        <p className="cp-mono text-[11px] cp-text-muted truncate">
                                                            @{creator.username}
                                                        </p>
                                                    </div>
                                                </div>
                                                <span
                                                    className="mt-3 shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold"
                                                    style={{
                                                        backgroundColor: 'var(--cp-primary-subtle)',
                                                        color: 'var(--cp-link)',
                                                    }}
                                                >
                                                    {creator.is_following ? 'Following' : 'View'}
                                                </span>
                                            </div>
                                        </Link>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                </aside>
            </div>
        </WorkspaceLayout>
    );
}
