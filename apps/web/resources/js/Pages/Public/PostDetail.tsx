import React, { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { PostCard, type SerializedPost } from '@/components/content/PostCard';
import { Button } from '@/components/ui/Button';
import { FormField } from '@/components/ui/FormField';
import type { SharedPageProps } from '@/types/platform';

interface CommentRow {
    public_id: string;
    state: string;
    body: string;
    created_at_utc: string | null;
    author: { public_id: string; display_name: string; username: string };
    replies: Array<{
        public_id: string;
        state: string;
        body: string;
        created_at_utc: string | null;
        author: { public_id: string; display_name: string; username: string };
    }>;
}

export default function PostDetail({
    post,
    comments,
}: {
    post: SerializedPost;
    comments: CommentRow[];
}) {
    const { auth } = usePage<SharedPageProps>().props;
    const isAuthenticated = Boolean(auth.user);
    const [replyingTo, setReplyingTo] = useState<string | null>(null);

    const form = useForm({ body: '', parent_public_id: '' });

    const submitComment = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(`/posts/${post.public_id}/comments`, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('body', 'parent_public_id');
                setReplyingTo(null);
            },
        });
    };

    return (
        <PublicLayout title={`Post by @${post.creator.username}`} description={post.teaser_text ?? undefined}>
            <div className="mx-auto max-w-3xl space-y-6">
                <PostCard post={post} isAuthenticated={isAuthenticated} />

                {post.is_unlocked && post.comments_enabled && (
                    <section className="cp-card p-6 space-y-5">
                        <h2 className="text-base font-bold">Comments ({post.counts.comments})</h2>

                        {isAuthenticated && (
                            <form onSubmit={submitComment} className="space-y-3">
                                {replyingTo && (
                                    <p className="text-xs cp-text-muted">
                                        Replying to comment{' '}
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setReplyingTo(null);
                                                form.setData('parent_public_id', '');
                                            }}
                                            className="cp-link ml-1"
                                        >
                                            Cancel reply
                                        </button>
                                    </p>
                                )}
                                <FormField id="comment_body" label="Add a comment" error={form.errors.body}>
                                    <textarea
                                        id="comment_body"
                                        rows={2}
                                        value={form.data.body}
                                        onChange={(e) => form.setData('body', e.target.value)}
                                        placeholder="Write a respectful comment..."
                                        className="cp-input"
                                    />
                                </FormField>
                                <Button type="submit" loading={form.processing}>
                                    Post Comment
                                </Button>
                            </form>
                        )}

                        <div className="space-y-4">
                            {comments.map((c) => (
                                <div key={c.public_id} className="rounded-[12px] border p-4 space-y-2 text-sm">
                                    <div className="flex items-center justify-between">
                                        <span className="font-semibold">@{c.author.username}</span>
                                        <div className="flex items-center gap-3 text-xs">
                                            {isAuthenticated && c.state === 'visible' && (
                                                <>
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            setReplyingTo(c.public_id);
                                                            form.setData('parent_public_id', c.public_id);
                                                        }}
                                                        className="cp-link"
                                                    >
                                                        Reply
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.post('/reports', {
                                                                target_type: 'comment',
                                                                target_public_id: c.public_id,
                                                                reason_code: 'policy_violation',
                                                                details: 'Reported comment on post detail',
                                                            })
                                                        }
                                                        className="cp-text-muted hover:underline"
                                                    >
                                                        Report
                                                    </button>
                                                </>
                                            )}
                                            {auth.user &&
                                                auth.user.public_id === c.author.public_id &&
                                                c.state === 'visible' && (
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            const nextBody = window.prompt('Edit comment:', c.body);
                                                            if (nextBody && nextBody.trim()) {
                                                                router.patch(
                                                                    `/comments/${c.public_id}`,
                                                                    { body: nextBody.trim() },
                                                                    { preserveScroll: true }
                                                                );
                                                            }
                                                        }}
                                                        className="cp-link"
                                                    >
                                                        Edit
                                                    </button>
                                                )}
                                            {auth.user &&
                                                (auth.user.public_id === c.author.public_id ||
                                                    auth.user.public_id === post.creator.public_id) &&
                                                c.state === 'visible' && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.delete(`/comments/${c.public_id}`, {
                                                                preserveScroll: true,
                                                            })
                                                        }
                                                        style={{ color: 'var(--cp-error)' }}
                                                    >
                                                        Delete
                                                    </button>
                                                )}
                                        </div>
                                    </div>
                                    <p className={c.state !== 'visible' ? 'cp-text-muted italic' : ''}>{c.body}</p>

                                    {c.replies.length > 0 && (
                                        <div className="ml-4 mt-2 space-y-2 border-l pl-3">
                                            {c.replies.map((r) => (
                                                <div key={r.public_id} className="text-xs space-y-0.5">
                                                    <div className="flex items-center justify-between">
                                                        <span className="font-semibold">@{r.author.username}</span>
                                                        {auth.user &&
                                                            (auth.user.public_id === r.author.public_id ||
                                                                auth.user.public_id === post.creator.public_id) && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        router.delete(`/comments/${r.public_id}`, {
                                                                            preserveScroll: true,
                                                                        })
                                                                    }
                                                                    style={{ color: 'var(--cp-error)' }}
                                                                >
                                                                    Delete
                                                                </button>
                                                            )}
                                                    </div>
                                                    <p className="cp-text-muted">{r.body}</p>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}
