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
    const [storyReply, setStoryReply] = useState('');

    const recordView = (storyPublicId: string) => {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        void fetch(`/stories/${storyPublicId}/view`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
        });
    };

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
                                        if (group.items[0]?.is_unlocked) {
                                            recordView(group.items[0].public_id);
                                        }
                                    }}
                                    className="flex flex-col items-center gap-1.5 shrink-0"
                                >
                                    <span
                                        className="flex h-12 w-12 items-center justify-center rounded-full border-[1.5px] text-sm font-medium"
                                        style={{
                                            borderColor: 'var(--cp-primary)',
                                            backgroundColor: 'var(--cp-primary-subtle)',
                                            color: 'var(--cp-link)',
                                        }}
                                    >
                                        {group.creator.display_name.slice(0, 1).toUpperCase()}
                                    </span>
                                    <span className="cp-mono max-w-[72px] truncate text-[11px]">
                                        @{group.creator.username}
                                    </span>
                                </button>
                            ))}
                        </div>
                    </section>
                )}

                {activeStoryGroup && activeStoryGroup.items[activeStoryIdx] && (
                    <div
                        className="fixed inset-0 z-50 flex items-center justify-center p-4"
                        style={{ backgroundColor: 'rgba(0,0,0,0.65)' }}
                    >
                        <div className="cp-card w-full max-w-lg p-5 space-y-4">
                            <div className="flex items-center justify-between">
                                <div>
                                    <p className="cp-mono text-sm font-medium">@{activeStoryGroup.creator.username}</p>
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
                                    className="cp-btn-secondary h-8 w-8 inline-flex items-center justify-center rounded-[8px]"
                                >
                                    <X className="h-4 w-4" strokeWidth={1.5} />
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
                                            />
                                        ) : (
                                            <img
                                                src={activeStoryGroup.items[activeStoryIdx].media!.playback_url}
                                                alt="Creator story"
                                                className="mx-auto max-h-96 rounded-[12px] border object-contain"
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
                                            className="cp-input flex-1 text-xs"
                                        />
                                        <Button type="submit">Reply</Button>
                                    </form>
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
