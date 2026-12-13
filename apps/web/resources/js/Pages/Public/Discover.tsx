import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { CheckCircle2, Search, Users } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { Button } from '@/components/ui/Button';
import { StatusChip } from '@/components/ui/FormField';

interface CreatorCardItem {
    public_id: string;
    display_name: string;
    username: string;
    headline?: string | null;
    profile_mode?: string;
    is_currently_live?: boolean;
    is_verified_badge?: boolean;
    followers_count?: number;
    category?: { name: string; slug: string } | null;
}

export default function Discover({
    creators = [],
    categories = [],
    filters = { q: '', category: '', profile_mode: '', currently_live: false },
}: {
    creators?: CreatorCardItem[];
    categories?: Array<{ public_id: string; name: string; slug: string }>;
    filters?: { q: string; category: string; profile_mode: string; currently_live?: boolean };
}) {
    const [q, setQ] = useState(filters.q);
    const [category, setCategory] = useState(filters.category);
    const [profileMode, setProfileMode] = useState(filters.profile_mode);
    const [currentlyLive, setCurrentlyLive] = useState(Boolean(filters.currently_live));

    const applySearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            '/discover',
            { q, category, profile_mode: profileMode, currently_live: currentlyLive ? 1 : '' },
            { preserveState: true }
        );
    };

    return (
        <PublicLayout title="Discover Creators" description="Browse approved mainstream creators and free previews.">
            <div className="space-y-6">
                <div>
                    <h1 className="text-2xl font-bold">Discover Creators</h1>
                    <p className="text-sm cp-text-muted">
                        Deterministic directory of approved creator profiles. Following is always free and separate from subscribing.
                    </p>
                </div>

                <form onSubmit={applySearch} className="cp-card p-4 grid gap-3 sm:grid-cols-4 items-center">
                    <div className="relative sm:col-span-2">
                        <Search className="pointer-events-none absolute left-3 top-3.5 h-4 w-4 cp-text-muted" />
                        <input
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Search creator, @username, or public hashtag"
                            aria-label="Search creators"
                            className="cp-input pl-9 text-sm"
                        />
                    </div>
                    <select
                        aria-label="Filter by category"
                        value={category}
                        onChange={(e) => setCategory(e.target.value)}
                        className="cp-input text-sm"
                    >
                        <option value="">All categories</option>
                        {categories.map((c) => (
                            <option key={c.slug} value={c.slug}>
                                {c.name}
                            </option>
                        ))}
                    </select>
                    <div className="flex gap-2">
                        <select
                            aria-label="Filter by profile mode"
                            value={profileMode}
                            onChange={(e) => setProfileMode(e.target.value)}
                            className="cp-input text-sm flex-1"
                        >
                            <option value="">All modes</option>
                            <option value="free">Free profile</option>
                            <option value="subscription">Subscription</option>
                        </select>
                        <Button type="submit" variant="secondary">
                            Go
                        </Button>
                    </div>
                    <label className="sm:col-span-4 inline-flex items-center gap-2 text-xs font-medium cursor-pointer">
                        <input
                            type="checkbox"
                            checked={currentlyLive}
                            onChange={(e) => setCurrentlyLive(e.target.checked)}
                            className="h-4 w-4"
                        />
                        <span>Currently live only</span>
                    </label>
                </form>

                {creators.length === 0 ? (
                    <div className="cp-card p-10 text-center space-y-2">
                        <Users className="mx-auto h-8 w-8 cp-text-muted" />
                        <p className="font-semibold">No matching creators found</p>
                        <p className="text-sm cp-text-muted">
                            Try clearing your search filter or check back as new creators are approved.
                        </p>
                    </div>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {creators.map((creator) => (
                            <article key={creator.public_id} className="cp-card p-6 flex flex-col justify-between gap-4">
                                <div className="space-y-3">
                                    <div className="flex items-center gap-3">
                                        <div
                                            className="flex h-12 w-12 items-center justify-center rounded-full text-base font-bold"
                                            style={{
                                                backgroundColor: 'var(--cp-primary-subtle)',
                                                color: 'var(--cp-link)',
                                            }}
                                        >
                                            {creator.display_name.slice(0, 1).toUpperCase()}
                                        </div>
                                        <div>
                                            <h2 className="font-semibold inline-flex items-center gap-1.5">
                                                <span>{creator.display_name}</span>
                                                {creator.is_verified_badge && (
                                                    <CheckCircle2 className="h-4 w-4" style={{ color: 'var(--cp-link)' }} />
                                                )}
                                            </h2>
                                            <p className="text-xs cp-text-muted">@{creator.username}</p>
                                        </div>
                                    </div>
                                    {creator.headline && (
                                        <p className="text-xs cp-text-muted line-clamp-2">{creator.headline}</p>
                                    )}
                                </div>
                                <div className="flex items-center justify-between border-t pt-4">
                                    <div className="flex items-center gap-1.5">
                                        <StatusChip
                                            label={creator.profile_mode === 'subscription' ? 'Subscription' : 'Free Profile'}
                                            tone="primary"
                                        />
                                        {creator.is_currently_live && <StatusChip label="LIVE" tone="error" />}
                                    </div>
                                    <Link
                                        href={`/c/${creator.username}`}
                                        className="cp-btn-primary inline-flex min-h-[38px] items-center rounded-[10px] px-3.5 text-xs font-semibold"
                                    >
                                        View Profile
                                    </Link>
                                </div>
                            </article>
                        ))}
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
