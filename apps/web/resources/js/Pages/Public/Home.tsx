import React from 'react';
import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, Lock, MessageSquare, Radio, ShieldCheck } from 'lucide-react';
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
                    <div className="max-w-3xl space-y-6">
                        <span className="cp-badge-primary inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold">
                            <ShieldCheck className="h-3.5 w-3.5" />
                            <span>Verified Creator Subscription Platform</span>
                        </span>
                        <h1 className="text-3xl font-bold tracking-tight sm:text-5xl">
                            Direct creator communities, weekly or monthly memberships, and live interaction.
                        </h1>
                        <p className="text-base sm:text-lg cp-text-muted">
                            Follow creators for free updates, subscribe for member-only posts and stories, unlock individual releases, message directly, and join live audio/video sessions on {branding.app_name}.
                        </p>
                        <div className="flex flex-wrap items-center gap-3 pt-2">
                            {auth.user ? (
                                <Link
                                    href="/feed"
                                    className="cp-btn-primary inline-flex min-h-[48px] items-center gap-2 rounded-[12px] px-6 text-base font-semibold"
                                >
                                    <span>Continue to Feed</span>
                                    <ArrowRight className="h-4 w-4" />
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href="/register"
                                        className="cp-btn-primary inline-flex min-h-[48px] items-center gap-2 rounded-[12px] px-6 text-base font-semibold"
                                    >
                                        <span>Create Free Account</span>
                                        <ArrowRight className="h-4 w-4" />
                                    </Link>
                                    <Link
                                        href="/discover"
                                        className="cp-btn-secondary inline-flex min-h-[48px] items-center gap-2 rounded-[12px] px-6 text-base font-medium"
                                    >
                                        <span>Explore Creators</span>
                                    </Link>
                                </>
                            )}
                        </div>
                    </div>
                </section>

                <section aria-labelledby="capabilities-heading" className="space-y-4">
                    <h2 id="capabilities-heading" className="text-xl font-bold">
                        Clear access and transparent memberships
                    </h2>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="cp-card p-6 space-y-2">
                            <Lock className="h-5 w-5" style={{ color: 'var(--cp-link)' }} />
                            <h3 className="font-semibold">Flexible Access Rules</h3>
                            <p className="text-sm cp-text-muted">
                                Follow creators for free, choose weekly or monthly subscriptions with identical member benefits, or unlock individual pay-per-view releases.
                            </p>
                        </div>
                        <div className="cp-card p-6 space-y-2">
                            <MessageSquare className="h-5 w-5" style={{ color: 'var(--cp-link)' }} />
                            <h3 className="font-semibold">Direct Messaging</h3>
                            <p className="text-sm cp-text-muted">
                                Persistent one-to-one creator conversations with clear pricing disclosures and cross-device unread sync.
                            </p>
                        </div>
                        <div className="cp-card p-6 space-y-2">
                            <Radio className="h-5 w-5" style={{ color: 'var(--cp-link)' }} />
                            <h3 className="font-semibold">Live & Private Sessions</h3>
                            <p className="text-sm cp-text-muted">
                                Real-time live broadcasts and private audio/video calls across Web, Android, and iOS.
                            </p>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="featured-creators-heading" className="space-y-4">
                    <div className="flex items-center justify-between">
                        <h2 id="featured-creators-heading" className="text-xl font-bold">
                            Featured Creators
                        </h2>
                        <Link href="/discover" className="text-sm font-medium cp-link">
                            View directory
                        </Link>
                    </div>
                    {featuredCreators.length === 0 ? (
                        <div className="cp-card p-8 text-center space-y-2">
                            <p className="font-medium">No featured creators published yet.</p>
                            <p className="text-sm cp-text-muted">
                                Approved public creator profiles will appear here once onboarded.
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {featuredCreators.map((creator) => (
                                <div key={creator.public_id} className="cp-card p-5 flex items-center justify-between">
                                    <div className="flex items-center gap-3">
                                        <div
                                            className="flex h-11 w-11 items-center justify-center rounded-full font-bold"
                                            style={{
                                                backgroundColor: 'var(--cp-primary-subtle)',
                                                color: 'var(--cp-link)',
                                            }}
                                        >
                                            {creator.display_name.slice(0, 1).toUpperCase()}
                                        </div>
                                        <div>
                                            <p className="font-semibold inline-flex items-center gap-1.5">
                                                <span>{creator.display_name}</span>
                                                <CheckCircle2 className="h-4 w-4" style={{ color: 'var(--cp-link)' }} />
                                            </p>
                                            <p className="text-xs cp-text-muted">@{creator.username}</p>
                                        </div>
                                    </div>
                                    <Link
                                        href={`/login?redirect=/discover`}
                                        className="cp-btn-secondary inline-flex min-h-[38px] items-center rounded-[10px] px-3 text-xs font-semibold"
                                    >
                                        Follow
                                    </Link>
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </PublicLayout>
    );
}
