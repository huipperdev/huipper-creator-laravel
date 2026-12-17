import React from 'react';
import { usePage } from '@inertiajs/react';
import { Bookmark } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { PostCard, type SerializedPost } from '@/components/content/PostCard';
import type { SharedPageProps } from '@/types/platform';

export default function Library({ bookmarks = [] }: { bookmarks?: SerializedPost[] }) {
    const { auth } = usePage<SharedPageProps>().props;

    return (
        <WorkspaceLayout title="Saved Library & Bookmarks">
            <div className="space-y-4">
                <p className="text-xs cp-text-muted">
                    Bookmarking a locked post saves its preview here without granting paid access.
                </p>
                {bookmarks.length === 0 ? (
                    <section className="cp-glass-panel p-10 text-center space-y-2.5">
                        <Bookmark className="mx-auto h-8 w-8 cp-text-muted" />
                        <h2 className="cp-display text-2xl">No saved posts yet</h2>
                        <p className="text-sm cp-text-muted">
                            Bookmark posts from your feed or creator profiles to revisit them later.
                        </p>
                    </section>
                ) : (
                    bookmarks.map((post) => (
                        <PostCard key={post.public_id} post={post} isAuthenticated={Boolean(auth.user)} />
                    ))
                )}
            </div>
        </WorkspaceLayout>
    );
}
