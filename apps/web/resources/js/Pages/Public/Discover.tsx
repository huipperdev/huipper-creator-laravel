import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { CheckCircle2, Search, Users } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { Button } from '@/components/ui/Button';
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

    const runFilter = (next: {
        q?: string;
        category?: string;
        profileMode?: string;
        currentlyLive?: boolean;
    }) => {
        const nextQ = next.q ?? q;
        const nextCat = next.category ?? category;
        const nextMode = next.profileMode ?? profileMode;
        const nextLive = next.currentlyLive ?? currentlyLive;
        router.get(
            '/discover',
            { q: nextQ, category: nextCat, profile_mode: nextMode, currently_live: nextLive ? 1 : '' },
            { preserveState: true }
        );
    };

    const applySearch = (e: React.FormEvent) => {
        e.preventDefault();
        runFilter({});
    };

    return (
        <PublicLayout title="Discover Creators" description="Browse verified creators and public previews.">
            <div className="space-y-8 cp-enter">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="space-y-1">
                        <h1 className="cp-display text-4xl sm:text-5xl">Discover creators</h1>
                        <p className="text-sm cp-text-muted">
                            Follow public updates or subscribe weekly and monthly for private releases and live rooms
                        </p>
                    </div>
                    <span className="cp-mono text-xs cp-text-muted">
                        {creators.length} {creators.length === 1 ? 'creator' : 'creators'}
                    </span>
                </div>

                {/* Quick category & live strip */}
                {categories.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => {
                                setCategory('');
                                runFilter({ category: '' });
                            }}
                            className={`rounded-[8px] border px-3 py-1.5 text-xs font-medium transition-colors ${
                                category === '' ? 'cp-btn-primary border-transparent' : 'cp-btn-secondary'
                            }`}
                        >
                            All
                        </button>
                        {categories.map((c) => (
                            <button
                                key={c.slug}
                                type="button"
                                onClick={() => {
                                    setCategory(c.slug);
                                    runFilter({ category: c.slug });
                                }}
                                className={`rounded-[8px] border px-3 py-1.5 text-xs font-medium transition-colors ${
                                    category === c.slug ? 'cp-btn-primary border-transparent' : 'cp-btn-secondary'
                                }`}
                            >
                                {c.name}
                            </button>
                        ))}
                        <button
                            type="button"
                            onClick={() => {
                                const toggled = !currentlyLive;
                                setCurrentlyLive(toggled);
                                runFilter({ currentlyLive: toggled });
                            }}
                            className={`inline-flex items-center gap-1.5 rounded-[8px] border px-3 py-1.5 text-xs font-medium transition-colors ${
                                currentlyLive ? 'cp-btn-primary border-transparent' : 'cp-btn-secondary'
                            }`}
                        >
                            <span
                                className="h-1.5 w-1.5 rounded-full"
                                style={{ backgroundColor: currentlyLive ? 'currentColor' : 'var(--cp-error)' }}
                            />
                            <span>Live now</span>
                        </button>
                    </div>
                )}

                <form onSubmit={applySearch} className="cp-card p-4 grid gap-3 sm:grid-cols-12 items-center">
                    <div className="relative sm:col-span-6">
                        <Search
                            className="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 cp-text-muted"
                            strokeWidth={1.5}
                            aria-hidden="true"
                        />
                        <input
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Search creators or @handles"
                            aria-label="Search creators"
                            className="cp-input pl-10 text-sm"
                        />
                    </div>
                    <div className="sm:col-span-3">
                        <select
                            aria-label="Filter by profile mode"
                            value={profileMode}
                            onChange={(e) => setProfileMode(e.target.value)}
                            className="cp-input text-sm"
                        >
                            <option value="">All access modes</option>
                            <option value="free">Free profile</option>
                            <option value="subscription">Members only</option>
                        </select>
                    </div>
                    <div className="sm:col-span-3 flex gap-2">
                        <Button type="submit" variant="primary" fullWidth className="min-h-[44px]">
                            Search
                        </Button>
                    </div>
                </form>

                {creators.length === 0 ? (
                    <div className="cp-card p-12 text-center space-y-2">
                        <Users className="mx-auto h-6 w-6 cp-text-muted" strokeWidth={1.5} />
                        <p className="text-sm font-medium">No matching creators found</p>
                        <p className="text-sm cp-text-muted">
                            Clear a filter or try another handle to view more creator studios.
                        </p>
                    </div>
                ) : (
                    <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {creators.map((creator) => {
                            const coverSrc = resolveCreatorCover(creator.username, creator.cover_url);
                            const avatarSrc = creator.avatar_url || coverSrc;
                            return (
                                <article
                                    key={creator.public_id}
                                    className="cp-card cp-card-interactive overflow-hidden flex flex-col justify-between"
                                >
                                    <div>
                                        <div className="relative h-36 w-full overflow-hidden">
                                            <img
                                                src={coverSrc}
                                                alt={`${creator.display_name} cover`}
                                                loading="lazy"
                                                className="h-full w-full object-cover"
                                            />
                                            <div className="cp-media-scrim absolute inset-0" />
                                            <div className="absolute top-3 right-3 flex items-center gap-1.5">
                                                {creator.is_currently_live && (
                                                    <span className="cp-glass inline-flex items-center gap-1.5 rounded-[6px] px-2 py-0.5 text-xs font-medium">
                                                        <span
                                                            className="h-1.5 w-1.5 rounded-full"
                                                            style={{ backgroundColor: 'var(--cp-error)' }}
                                                        />
                                                        Live
                                                    </span>
                                                )}
                                                {creator.category && (
                                                    <span className="cp-glass rounded-[6px] px-2 py-0.5 text-xs">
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
                                                    loading="lazy"
                                                    className="h-16 w-16 rounded-full object-cover border-4"
                                                    style={{ borderColor: 'var(--cp-surface-elevated)' }}
                                                />
                                                {typeof creator.followers_count === 'number' && (
                                                    <span className="cp-mono text-xs cp-text-muted pb-1">
                                                        {creator.followers_count} followers
                                                    </span>
                                                )}
                                            </div>

                                            <div className="mt-3 space-y-1">
                                                <h2 className="text-base font-medium inline-flex items-center gap-1.5 truncate max-w-full">
                                                    <span className="truncate">{creator.display_name}</span>
                                                    {creator.is_verified_badge && (
                                                        <CheckCircle2
                                                            className="h-4 w-4 shrink-0"
                                                            strokeWidth={1.5}
                                                            style={{ color: 'var(--cp-link)' }}
                                                        />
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
                                        <span className="cp-mono text-xs cp-text-muted">
                                            {creator.profile_mode === 'subscription' ? 'Members' : 'Free'}
                                        </span>
                                        <Link
                                            href={`/c/${creator.username}`}
                                            className="cp-btn-primary inline-flex h-9 items-center rounded-[10px] px-4 text-xs font-medium"
                                        >
                                            View profile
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
