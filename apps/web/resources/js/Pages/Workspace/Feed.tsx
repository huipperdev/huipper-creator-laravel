import React, { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Compass, X } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { PostCard, type SerializedPost } from '@/components/content/PostCard';
import { Button } from '@/components/ui/Button';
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

export default function Feed({
    posts = [],
    storyGroups = [],
    nextCursor = null,
}: {
    posts?: SerializedPost[];
    storyGroups?: StoryGroup[];
    nextCursor?: string | null;
}) {
    const { auth } = usePage<SharedPageProps>().props;
    const [activeStoryGroup, setActiveStoryGroup] = useState<StoryGroup | null>(null);
    const [activeStoryIdx, setActiveStoryIdx] = useState(0);

    return (
        <WorkspaceLayout title="Following Feed">
            <div className="space-y-6">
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
                                    }}
                                    className="flex flex-col items-center gap-1.5 shrink-0"
                                >
                                    <span
                                        className="flex h-14 w-14 items-center justify-center rounded-full border-2 text-base font-bold"
                                        style={{
                                            borderColor: 'var(--cp-primary)',
                                            backgroundColor: 'var(--cp-primary-subtle)',
                                            color: 'var(--cp-link)',
                                        }}
                                    >
                                        {group.creator.display_name.slice(0, 1).toUpperCase()}
                                    </span>
                                    <span className="max-w-[72px] truncate text-xs font-medium">
                                        @{group.creator.username}
                                    </span>
                                </button>
                            ))}
                        </div>
                    </section>
                )}

                {activeStoryGroup && activeStoryGroup.items[activeStoryIdx] && (
                    <div className="cp-card p-5 space-y-4">
                        <div className="flex items-center justify-between">
                            <div>
                                <p className="text-sm font-bold">@{activeStoryGroup.creator.username}</p>
                                <p className="text-xs cp-text-muted">
                                    Story {activeStoryIdx + 1} of {activeStoryGroup.items.length}
                                </p>
                            </div>
                            <button
                                type="button"
                                aria-label="Close story viewer"
                                onClick={() => setActiveStoryGroup(null)}
                                className="cp-btn-secondary h-9 w-9 inline-flex items-center justify-center rounded-full"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>

                        {activeStoryGroup.items[activeStoryIdx].is_unlocked ? (
                            <div className="space-y-3">
                                {activeStoryGroup.items[activeStoryIdx].media && (
                                    <img
                                        src={activeStoryGroup.items[activeStoryIdx].media!.playback_url}
                                        alt="Creator story"
                                        className="mx-auto max-h-96 rounded-[12px] border object-contain"
                                    />
                                )}
                                {activeStoryGroup.items[activeStoryIdx].caption && (
                                    <p className="text-sm text-center">
                                        {activeStoryGroup.items[activeStoryIdx].caption}
                                    </p>
                                )}
                            </div>
                        ) : (
                            <div className="rounded-[12px] border p-6 text-center text-sm cp-text-muted">
                                {activeStoryGroup.items[activeStoryIdx].benefit_explanation ??
                                    'Subscription required to view this story.'}
                            </div>
                        )}

                        <div className="flex justify-between">
                            <Button
                                variant="secondary"
                                disabled={activeStoryIdx === 0}
                                onClick={() => setActiveStoryIdx((i) => Math.max(0, i - 1))}
                            >
                                Previous
                            </Button>
                            <Button
                                variant="secondary"
                                disabled={activeStoryIdx >= activeStoryGroup.items.length - 1}
                                onClick={() =>
                                    setActiveStoryIdx((i) =>
                                        Math.min(activeStoryGroup.items.length - 1, i + 1)
                                    )
                                }
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                )}

                {posts.length === 0 ? (
                    <section className="cp-card p-10 text-center space-y-3">
                        <Compass className="mx-auto h-8 w-8 cp-text-muted" />
                        <h3 className="text-base font-semibold">Your chronological following feed is empty</h3>
                        <p className="mx-auto max-w-md text-sm cp-text-muted">
                            Follow approved creators in Discover to see their free posts, 24-hour story indicators, and member previews here.
                        </p>
                        <div className="pt-2">
                            <Link
                                href="/discover"
                                className="cp-btn-primary inline-flex min-h-[42px] items-center rounded-[12px] px-5 text-sm font-semibold"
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
        </WorkspaceLayout>
    );
}
