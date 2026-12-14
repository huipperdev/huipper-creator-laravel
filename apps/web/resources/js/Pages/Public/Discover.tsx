import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { CheckCircle2, Radio, Search, Users } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { Button } from '@/components/ui/Button';
import { StatusChip } from '@/components/ui/FormField';
import { resolveCreatorCover } from '@/lib/creatorVisuals';

interface CreatorCardItem {
    public_id: string;
    display_name: string;
    username: string;
    headline?: string | null;
    avatar_url?: string | null;
    cover_url?: string | null;
    profile_mode?: string;
    is_currently_live?: boolean;
    is_verified_badge?: boolean;
    followers_count?: number;
    posts_count?: number;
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
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="space-y-1">
                        <p className="cp-mono text-xs font-medium" style={{ color: 'var(--cp-primary)' }}>
                            CREATOR DIRECTORY
                        </p>
                        <h1 className="text-3xl font-semibold tracking-tight">Discover Creators</h1>
                        <p className="text-sm cp-text-muted">
                            Follow free updates or subscribe weekly/monthly to unlock VIP member feeds and live streams.
                        </p>
                    </div>
                    <span className="cp-mono rounded-full border px-3 py-1 text-xs cp-text-muted" style={{ borderColor: 'var(--cp-border)' }}>
                        {creators.length} {creators.length === 1 ? 'creator' : 'creators'}
                    </span>
                </div>

                <form onSubmit={applySearch} className="cp-card p-4 grid gap-3 sm:grid-cols-4 items-center">
                    <div className="relative sm:col-span-2">
                        <Search className="pointer-events-none absolute left-3.5 top-3.5 h-4 w-4 cp-text-muted" />
                        <input
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Search creator, @username, or public hashtag"
                            aria-label="Search creators"
                            className="cp-input rounded-full pl-10 text-sm"
                        />
                    </div>
                    <select
                        aria-label="Filter by category"
                        value={category}
                        onChange={(e) => setCategory(e.target.value)}
                        className="cp-input rounded-full text-sm"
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
                            className="cp-input rounded-full text-sm flex-1"
                        >
                            <option value="">All modes</option>
                            <option value="free">Free profile</option>
                            <option value="subscription">Subscription</option>
                        </select>
                        <Button type="submit" variant="primary" className="rounded-full px-5">
                            Search
                        </Button>
                    </div>
                    <label className="sm:col-span-4 inline-flex items-center gap-2 text-xs font-medium cursor-pointer w-fit pt-1">
                        <input
                            type="checkbox"
                            checked={currentlyLive}
                            onChange={(e) => setCurrentlyLive(e.target.checked)}
                            className="h-4 w-4"
                        />
                        <span className="inline-flex items-center gap-1.5">
                            <Radio className="h-3.5 w-3.5" style={{ color: 'var(--cp-error)' }} />
                            Currently live only
                        </span>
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
                    <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {creators.map((creator) => {
                            const coverSrc = resolveCreatorCover(creator.username, creator.cover_url);
                            const avatarSrc = creator.avatar_url || coverSrc;
                            return (
                                <article key={creator.public_id} className="cp-card cp-card-lift overflow-hidden flex flex-col justify-between">
                                    <div>
                                        <div className="relative h-28 w-full overflow-hidden">
                                            <img
                                                src={coverSrc}
                                                alt={`${creator.display_name} cover`}
                                                className="h-full w-full object-cover"
                                            />
                                            <div
                                                className="absolute inset-0"
                                                style={{
                                                    background:
                                                        'linear-gradient(to top, var(--cp-surface-elevated) 2%, transparent 72%)',
                                                }}
                                            />
                                            <div className="absolute top-3 right-3 flex items-center gap-1.5">
                                                {creator.is_currently_live && (
                                                    <span
                                                        className="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-semibold"
                                                        style={{
                                                            backgroundColor: 'var(--cp-error)',
                                                            color: 'var(--cp-on-primary)',
                                                        }}
                                                    >
                                                        <span className="h-1.5 w-1.5 rounded-full bg-current animate-pulse" />
                                                        LIVE
                                                    </span>
                                                )}
                                                {creator.category && (
                                                    <span className="cp-glass rounded-full px-2.5 py-0.5 text-[10px] font-medium">
                                                        {creator.category.name}
                                                    </span>
                                                )}
                                            </div>
                                        </div>

                                        <div className="px-5 pb-4">
                                            <div className="-mt-9 relative z-10 flex items-end justify-between gap-2">
                                                <img
                                                    src={avatarSrc}
                                                    alt={creator.display_name}
                                                    className="h-16 w-16 rounded-full object-cover border-4"
                                                    style={{ borderColor: 'var(--cp-surface-elevated)' }}
                                                />
                                                {typeof creator.followers_count === 'number' && (
                                                    <span className="cp-mono text-xs cp-text-muted pb-1">
                                                        {creator.followers_count} fans
                                                    </span>
                                                )}
                                            </div>

                                            <div className="mt-3 space-y-1">
                                                <h2 className="text-base font-semibold inline-flex items-center gap-1.5 truncate max-w-full">
                                                    <span className="truncate">{creator.display_name}</span>
                                                    {creator.is_verified_badge && (
                                                        <CheckCircle2 className="h-4 w-4 shrink-0" style={{ color: 'var(--cp-link)' }} />
                                                    )}
                                                </h2>
                                                <p className="cp-mono text-xs cp-text-muted truncate">@{creator.username}</p>
                                                {creator.headline && (
                                                    <p className="text-xs cp-text-muted line-clamp-2 pt-1 leading-relaxed">
                                                        {creator.headline}
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    </div>

                                    <div
                                        className="flex items-center justify-between border-t px-5 py-3.5"
                                        style={{ borderColor: 'var(--cp-border)' }}
                                    >
                                        <StatusChip
                                            label={creator.profile_mode === 'subscription' ? 'Subscription' : 'Free Profile'}
                                            tone="primary"
                                        />
                                        <Link
                                            href={`/c/${creator.username}`}
                                            className="cp-btn-primary inline-flex min-h-[34px] items-center rounded-full px-4 text-xs font-semibold"
                                        >
                                            View Profile
                                        </Link>
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
