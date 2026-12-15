import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { CheckCircle2, Search, Users } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { Button } from '@/components/ui/Button';
import { resolveCreatorAvatar, resolveCreatorCover } from '@/lib/creatorVisuals';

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
        <PublicLayout title="Discover creators" description="Browse verified creators and studio profiles.">
            <div className="space-y-8 cp-enter">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="space-y-1">
                        <h1 className="cp-display text-3xl sm:text-4xl">Discover creators</h1>
                        <p className="text-sm cp-text-muted">
                            Follow free updates or subscribe weekly and monthly for member releases
                        </p>
                    </div>
                    <span className="cp-mono text-xs cp-text-muted">
                        {creators.length} {creators.length === 1 ? 'creator' : 'creators'}
                    </span>
                </div>

                {categories.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => {
                                setCategory('');
                                runFilter({ category: '' });
                            }}
                            className={`rounded-[8px] px-3 py-1.5 text-xs font-medium transition-colors ${
                                category === '' ? 'cp-btn-primary' : 'cp-btn-secondary'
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
                                className={`rounded-[8px] px-3 py-1.5 text-xs font-medium transition-colors ${
                                    category === c.slug ? 'cp-btn-primary' : 'cp-btn-secondary'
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
                            className={`inline-flex items-center gap-1.5 rounded-[8px] px-3 py-1.5 text-xs font-medium transition-colors ${
                                currentlyLive ? 'cp-btn-primary' : 'cp-btn-secondary'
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

                <form onSubmit={applySearch} className="cp-card p-3 grid gap-3 sm:grid-cols-12 items-center">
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
                            <option value="">All modes</option>
                            <option value="free">Free profile</option>
                            <option value="subscription">Members</option>
                        </select>
                    </div>
                    <div className="sm:col-span-3">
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
                            Clear a filter or try another handle.
                        </p>
                    </div>
                ) : (
                    <div className="grid gap-5 grid-cols-2 sm:grid-cols-3 lg:grid-cols-4">
                        {creators.map((creator) => {
                            const portraitSrc = resolveCreatorAvatar(
                                creator.username,
                                creator.avatar_url,
                                creator.cover_url
                            );
                            const coverSrc = resolveCreatorCover(creator.username, creator.cover_url);
                            return (
                                <Link
                                    key={creator.public_id}
                                    href={`/c/${creator.username}`}
                                    className="cp-portrait-card group block aspect-[3/4]"
                                >
                                    <img
                                        src={portraitSrc || coverSrc}
                                        alt={creator.display_name}
                                        loading="lazy"
                                        className="cp-portrait-img h-full w-full object-cover object-top"
                                    />
                                    <div className="cp-portrait-scrim absolute inset-0" />

                                    <div className="absolute top-3 left-3 right-3 flex items-center justify-between gap-2">
                                        {creator.category ? (
                                            <span className="cp-glass rounded-[6px] px-2 py-0.5 text-[11px] font-medium">
                                                {creator.category.name}
                                            </span>
                                        ) : (
                                            <span />
                                        )}
                                        {creator.is_currently_live && (
                                            <span className="cp-glass inline-flex items-center gap-1.5 rounded-[6px] px-2 py-0.5 text-[11px] font-medium">
                                                <span
                                                    className="h-1.5 w-1.5 rounded-full"
                                                    style={{ backgroundColor: 'var(--cp-error)' }}
                                                />
                                                <span>Live</span>
                                            </span>
                                        )}
                                    </div>

                                    <div className="absolute bottom-3 left-3 right-3 cp-glass rounded-[12px] p-3 space-y-1 text-white">
                                        <h2 className="text-sm font-semibold inline-flex items-center gap-1.5 truncate max-w-full">
                                            <span className="truncate">{creator.display_name}</span>
                                            {creator.is_verified_badge && (
                                                <CheckCircle2
                                                    className="h-3.5 w-3.5 shrink-0"
                                                    strokeWidth={1.5}
                                                    style={{ color: 'var(--cp-link)' }}
                                                />
                                            )}
                                        </h2>
                                        <p className="cp-mono text-xs text-white/70 truncate">@{creator.username}</p>
                                        <div className="flex items-center justify-between pt-1 text-[11px] cp-mono text-white/70">
                                            <span>{creator.profile_mode === 'subscription' ? 'Members' : 'Free'}</span>
                                            {typeof creator.followers_count === 'number' && (
                                                <span>{creator.followers_count} followers</span>
                                            )}
                                        </div>
                                    </div>
                                </Link>
                            );
                        })}
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
