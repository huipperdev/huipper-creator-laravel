import React from 'react';
import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, Lock, MessageSquare, Radio } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import type { SharedPageProps } from '@/types/platform';

interface FeaturedCreator {
    public_id: string;
    display_name: string;
    username: string;
}

export default function Home({ featuredCreators }: { featuredCreators: FeaturedCreator[] }) {
    const { branding, auth } = usePage<SharedPageProps>().props;

    return (
        <PublicLayout>
            <div className="space-y-12">
                <section className="cp-card p-8 sm:p-12">
                    <div className="max-w-2xl space-y-5">
                        <p className="text-sm font-medium cp-text-muted">{branding.app_name}</p>
                        <h1 className="text-3xl font-semibold tracking-tight sm:text-5xl leading-[1.12]">
                            Direct memberships and live sessions with independent creators
                        </h1>
                        <p className="text-base cp-text-muted leading-relaxed">
                            Follow creators for free updates, subscribe weekly or monthly for member posts and stories,
                            purchase individual releases, and join one-to-one chats or live broadcasts.
                        </p>
                        <div className="flex flex-wrap items-center gap-3 pt-2">
                            {auth.user ? (
                                <Link
                                    href="/feed"
                                    className="cp-btn-primary inline-flex min-h-[44px] items-center gap-2 rounded-[10px] px-5 text-sm font-medium"
                                >
                                    <span>Open feed</span>
                                    <ArrowRight className="h-4 w-4" strokeWidth={1.5} />
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href="/register"
                                        className="cp-btn-primary inline-flex min-h-[44px] items-center gap-2 rounded-[10px] px-5 text-sm font-medium"
                                    >
                                        <span>Create free account</span>
                                        <ArrowRight className="h-4 w-4" strokeWidth={1.5} />
                                    </Link>
                                    <Link
                                        href="/discover"
                                        className="cp-btn-secondary inline-flex min-h-[44px] items-center gap-2 rounded-[10px] px-5 text-sm font-medium"
                                    >
                                        <span>Browse creators</span>
                                    </Link>
                                </>
                            )}
                        </div>
                    </div>
                </section>

                <section aria-labelledby="capabilities-heading" className="space-y-4">
                    <h2 id="capabilities-heading" className="text-lg font-semibold">
                        How access works
                    </h2>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="cp-card p-6 space-y-2">
                            <Lock className="h-4 w-4 cp-text-muted" strokeWidth={1.5} />
                            <h3 className="text-sm font-semibold">Clear memberships</h3>
                            <p className="text-sm cp-text-muted">
                                Follow for free, subscribe weekly or monthly with identical member access, or purchase individual posts.
                            </p>
                        </div>
                        <div className="cp-card p-6 space-y-2">
                            <MessageSquare className="h-4 w-4 cp-text-muted" strokeWidth={1.5} />
                            <h3 className="text-sm font-semibold">Direct messaging</h3>
                            <p className="text-sm cp-text-muted">
                                Persistent one-to-one creator threads with upfront pricing and cross-device unread sync.
                            </p>
                        </div>
                        <div className="cp-card p-6 space-y-2">
                            <Radio className="h-4 w-4 cp-text-muted" strokeWidth={1.5} />
                            <h3 className="text-sm font-semibold">Live and private calls</h3>
                            <p className="text-sm cp-text-muted">
                                Scheduled or instant live broadcasts and free audio or video calls on web, Android, and iOS.
                            </p>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="featured-creators-heading" className="space-y-4">
                    <div className="flex items-center justify-between">
                        <h2 id="featured-creators-heading" className="text-lg font-semibold">
                            Featured creators
                        </h2>
                        <Link href="/discover" className="text-sm font-medium cp-link">
                            View all
                        </Link>
                    </div>
                    {featuredCreators.length === 0 ? (
                        <div className="cp-card p-8 text-center space-y-2">
                            <p className="text-sm font-medium">No featured creators yet</p>
                            <p className="text-sm cp-text-muted">
                                Approved public creator profiles appear here once onboarded.
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {featuredCreators.map((creator) => (
                                <Link
                                    key={creator.public_id}
                                    href={`/c/${creator.username}`}
                                    className="cp-card p-5 flex items-center justify-between hover:opacity-90 transition-opacity"
                                >
                                    <div className="flex items-center gap-3 min-w-0">
                                        <div
                                            className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-medium"
                                            style={{
                                                backgroundColor: 'var(--cp-primary-subtle)',
                                                color: 'var(--cp-link)',
                                            }}
                                        >
                                            {creator.display_name.slice(0, 1).toUpperCase()}
                                        </div>
                                        <div className="min-w-0">
                                            <p className="text-sm font-medium inline-flex items-center gap-1.5 truncate">
                                                <span className="truncate">{creator.display_name}</span>
                                                <CheckCircle2 className="h-3.5 w-3.5 shrink-0" style={{ color: 'var(--cp-link)' }} strokeWidth={1.5} />
                                            </p>
                                            <p className="text-xs cp-text-muted truncate">@{creator.username}</p>
                                        </div>
                                    </div>
                                    <span className="text-xs font-medium cp-link shrink-0">View</span>
                                </Link>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </PublicLayout>
    );
}
