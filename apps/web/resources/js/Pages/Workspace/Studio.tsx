import React, { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { Crop, Eye, Upload } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { Button } from '@/components/ui/Button';
import { FormField, StatusChip } from '@/components/ui/FormField';
import { ImageCropperModal } from '@/components/ui/ImageCropperModal';
import type { SerializedPost } from '@/components/content/PostCard';

interface StudioProfile {
    display_name: string;
    username: string;
    headline: string;
    bio: string;
    category_public_id: string;
    profile_mode: 'free' | 'subscription';
    message_policy: 'off' | 'free_eligible' | 'subscribers_only' | 'paid_sending';
    paid_message_send_price_minor?: number;
    paid_send_subscriber_exempt?: boolean;
    call_policy: 'off' | 'approved_contacts' | 'subscribers_only';
    location_label?: string;
    location_visible?: boolean;
    external_links_text?: string;
    followers_count: number;
    posts_count: number;
}

interface ReadyAsset {
    public_id: string;
    purpose: string;
    media_kind: string;
    detected_mime: string;
    source_bytes: number;
    exif_stripped: boolean;
}

interface StudioStory {
    public_id: string;
    caption: string | null;
    access_mode: string;
    views_count: number;
    is_active: boolean;
    media_kind?: 'image' | 'video';
    playback_url?: string | null;
    expires_at_utc: string | null;
    archive_until_utc: string | null;
}

interface CohortAnalytics {
    active_subscribers: number;
    canceling_at_period_end: number;
    new_subscribers_30d: number;
    gross_revenue_30d_formatted: string;
    retention_rate_percent: number;
}

export default function Studio({
    profile,
    posts = [],
    stories = [],
    readyAssets = [],
    categories = [],
    cohortAnalytics = null,
}: {
    profile: StudioProfile;
    posts?: SerializedPost[];
    stories?: StudioStory[];
    readyAssets?: ReadyAsset[];
    categories?: Array<{ public_id: string; name: string }>;
    cohortAnalytics?: CohortAnalytics | null;
}) {
    const [tab, setTab] = useState<'compose' | 'stories' | 'profile'>('compose');
    const [cropTarget, setCropTarget] = useState<{ file: File; aspect: 'square' | 'cover' } | null>(null);

    const uploadForm = useForm<{ purpose: string; file: File | null; alt_text: string }>({
        purpose: 'post_image',
        file: null,
        alt_text: '',
    });

    const postForm = useForm({
        caption: '',
        teaser_text: '',
        category_public_id: profile.category_public_id,
        access_mode: 'public_free',
        ppv_price_minor: 500,
        comments_enabled: true,
        media_public_ids: [] as string[],
        publish_action: 'publish',
        scheduled_for_utc: '',
    });

    const storyForm = useForm({
        media_public_id: '',
        caption: '',
        access_mode: 'public_free',
    });

    const profileForm = useForm({
        display_name: profile.display_name,
        username: profile.username,
        category_public_id: profile.category_public_id,
        headline: profile.headline,
        bio: profile.bio,
        profile_mode: profile.profile_mode,
        message_policy: profile.message_policy,
        paid_message_send_price_minor: profile.paid_message_send_price_minor ?? 500,
        paid_send_subscriber_exempt: Boolean(profile.paid_send_subscriber_exempt),
        call_policy: profile.call_policy,
        location_label: profile.location_label ?? '',
        location_visible: Boolean(profile.location_visible),
        external_links_text: profile.external_links_text ?? '',
    });

    const uploadCroppedAsset = (
        croppedFile: File,
        aspect: 'square' | 'cover',
        focalMeta: { zoom: number; offsetX: number; offsetY: number }
    ) => {
        setCropTarget(null);
        router.post(
            '/studio/media',
            {
                purpose: aspect === 'square' ? 'avatar' : 'cover',
                file: croppedFile,
                focal_json: JSON.stringify(focalMeta),
            },
            { forceFormData: true }
        );
    };

    const editStudioPost = (p: SerializedPost) => {
        const nextCaption = window.prompt('Edit post caption:', p.caption ?? '');
        if (!nextCaption || !nextCaption.trim()) return;
        router.patch(`/studio/posts/${p.public_id}`, {
            caption: nextCaption.trim(),
            teaser_text: p.teaser_text,
            ppv_price_minor: p.ppv_price?.amount_minor ?? null,
        });
    };

    const archiveStudioPost = (p: SerializedPost) => {
        if (
            !window.confirm(
                'Archive this post? Sold posts stop new discovery/sales while preserving existing buyer access.'
            )
        ) {
            return;
        }
        router.delete(`/studio/posts/${p.public_id}`);
    };

    const toggleMediaAttachment = (publicId: string) => {
        const exists = postForm.data.media_public_ids.includes(publicId);
        postForm.setData(
            'media_public_ids',
            exists
                ? postForm.data.media_public_ids.filter((id) => id !== publicId)
                : [...postForm.data.media_public_ids, publicId]
        );
    };

    return (
        <WorkspaceLayout title="Creator Studio">
            <div className="space-y-6">
                <section className="cp-glass-panel p-6 flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <p className="text-xs cp-text-muted">@{profile.username}</p>
                        <h2 className="cp-display text-2xl sm:text-3xl leading-tight mt-0.5">
                            {profile.followers_count} Followers &middot; {profile.posts_count} Published Posts
                        </h2>
                    </div>
                    <div className="flex flex-wrap items-center gap-2.5">
                        <Link
                            href={`/c/${profile.username}`}
                            className="cp-btn-secondary inline-flex min-h-[40px] items-center rounded-[10px] px-3.5 text-xs font-semibold"
                        >
                            View Public Profile
                        </Link>
                        <div
                            className="inline-flex flex-wrap gap-1 rounded-[12px] border p-1"
                            style={{ borderColor: 'var(--cp-border)', backgroundColor: 'var(--cp-surface)' }}
                        >
                            <Button
                                variant={tab === 'compose' ? 'primary' : 'secondary'}
                                onClick={() => setTab('compose')}
                            >
                                Posts &amp; media
                            </Button>
                            <Button
                                variant={tab === 'stories' ? 'primary' : 'secondary'}
                                onClick={() => setTab('stories')}
                            >
                                24h stories &amp; archive
                            </Button>
                            <Button
                                variant={tab === 'profile' ? 'primary' : 'secondary'}
                                onClick={() => setTab('profile')}
                            >
                                Profile editor
                            </Button>
                        </div>
                    </div>
                </section>

                {cohortAnalytics && (
                    <section className="cp-glass-panel cp-density-pad space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p className="text-xs cp-text-muted">Creator cohort analytics</p>
                                <h3 className="cp-display text-xl">30-Day Retention &amp; Subscriber Health</h3>
                            </div>
                            <StatusChip label={`${cohortAnalytics.retention_rate_percent}% Retention`} tone="success" />
                        </div>
                        <div className="grid gap-3 sm:grid-cols-4 text-sm">
                            <div className="cp-card-subtle p-4">
                                <p className="text-xs cp-text-muted">Active Subscribers</p>
                                <p className="cp-mono text-xl font-medium mt-1">{cohortAnalytics.active_subscribers}</p>
                            </div>
                            <div className="cp-card-subtle p-4">
                                <p className="text-xs cp-text-muted">New (30d)</p>
                                <p className="cp-mono text-xl font-medium mt-1">{cohortAnalytics.new_subscribers_30d}</p>
                            </div>
                            <div className="cp-card-subtle p-4">
                                <p className="text-xs cp-text-muted">Canceling</p>
                                <p className="cp-mono text-xl font-medium mt-1">{cohortAnalytics.canceling_at_period_end}</p>
                            </div>
                            <div className="cp-card-subtle p-4" style={{ borderColor: 'var(--cp-primary)' }}>
                                <p className="text-xs cp-text-muted">30d Gross Sales</p>
                                <p className="cp-mono text-xl font-medium mt-1">{cohortAnalytics.gross_revenue_30d_formatted}</p>
                            </div>
                        </div>
                    </section>
                )}

                {tab === 'compose' && (
                    <div className="space-y-6">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                uploadForm.post('/studio/media', { forceFormData: true });
                            }}
                            className="cp-card p-6 space-y-4"
                        >
                            <h3 className="text-base font-bold inline-flex items-center gap-2">
                                <Upload className="h-4 w-4" />
                                <span>1. Upload Private Media (Auto Magic-Byte Scan & EXIF Strip)</span>
                            </h3>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <FormField id="up_purpose" label="Media purpose">
                                    <select
                                        id="up_purpose"
                                        value={uploadForm.data.purpose}
                                        onChange={(e) => uploadForm.setData('purpose', e.target.value)}
                                        className="cp-input"
                                    >
                                        <option value="post_image">Post Image (max 20 MB)</option>
                                        <option value="post_video">Post Video (max 2 GB)</option>
                                        <option value="story_photo">Story Photo (max 15 MB)</option>
                                        <option value="story_video">Story Video (max 60s)</option>
                                    </select>
                                </FormField>
                                <FormField id="up_file" label="Select file" required error={uploadForm.errors.file}>
                                    <input
                                        id="up_file"
                                        type="file"
                                        onChange={(e) => uploadForm.setData('file', e.target.files?.[0] ?? null)}
                                        className="cp-input text-xs"
                                    />
                                </FormField>
                                <FormField id="up_alt" label="Accessible alt text">
                                    <input
                                        id="up_alt"
                                        type="text"
                                        value={uploadForm.data.alt_text}
                                        onChange={(e) => uploadForm.setData('alt_text', e.target.value)}
                                        className="cp-input"
                                    />
                                </FormField>
                            </div>
                            <Button type="submit" variant="secondary" loading={uploadForm.processing}>
                                Upload & Process Asset
                            </Button>
                        </form>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                postForm.post('/studio/posts', {
                                    onSuccess: () => postForm.reset('caption', 'teaser_text', 'media_public_ids'),
                                });
                            }}
                            className="cp-card p-6 space-y-4"
                        >
                            <h3 className="text-base font-bold">2. Compose Post (4 Access Modes & UTC Schedule)</h3>
                            <FormField id="p_caption" label="Post caption" error={postForm.errors.caption}>
                                <textarea
                                    id="p_caption"
                                    rows={3}
                                    value={postForm.data.caption}
                                    onChange={(e) => postForm.setData('caption', e.target.value)}
                                    placeholder="Share updates, behind-the-scenes stories, or exclusive content..."
                                    className="cp-input"
                                />
                            </FormField>

                            <div className="grid gap-4 sm:grid-cols-3">
                                <FormField id="p_mode" label="Access mode">
                                    <select
                                        id="p_mode"
                                        value={postForm.data.access_mode}
                                        onChange={(e) => postForm.setData('access_mode', e.target.value)}
                                        className="cp-input"
                                    >
                                        <option value="public_free">Public Free</option>
                                        <option value="followers_free">Followers Free</option>
                                        <option value="subscribers">Subscribers Only</option>
                                        <option value="ppv">Pay-Per-View (PPV)</option>
                                    </select>
                                </FormField>

                                {postForm.data.access_mode === 'ppv' && (
                                    <FormField
                                        id="p_price"
                                        label="PPV Price (minor cents)"
                                        helpText="e.g. 500 = $5.00"
                                        error={postForm.errors.ppv_price_minor}
                                    >
                                        <input
                                            id="p_price"
                                            type="number"
                                            min={100}
                                            value={postForm.data.ppv_price_minor}
                                            onChange={(e) =>
                                                postForm.setData('ppv_price_minor', Number(e.target.value))
                                            }
                                            className="cp-input"
                                        />
                                    </FormField>
                                )}

                                <FormField id="p_action" label="Publish action">
                                    <select
                                        id="p_action"
                                        value={postForm.data.publish_action}
                                        onChange={(e) => postForm.setData('publish_action', e.target.value)}
                                        className="cp-input"
                                    >
                                        <option value="publish">Publish Now</option>
                                        <option value="draft">Save Draft</option>
                                        <option value="schedule">Schedule (UTC)</option>
                                    </select>
                                </FormField>
                            </div>

                            {postForm.data.access_mode !== 'public_free' && (
                                <FormField
                                    id="p_teaser"
                                    label="Public teaser label (visible when locked)"
                                    error={postForm.errors.teaser_text}
                                >
                                    <input
                                        id="p_teaser"
                                        type="text"
                                        value={postForm.data.teaser_text}
                                        onChange={(e) => postForm.setData('teaser_text', e.target.value)}
                                        placeholder="Safe public teaser description..."
                                        className="cp-input"
                                    />
                                </FormField>
                            )}

                            {postForm.data.publish_action === 'schedule' && (
                                <FormField
                                    id="p_sched"
                                    label="Scheduled time (ISO UTC)"
                                    error={postForm.errors.scheduled_for_utc}
                                >
                                    <input
                                        id="p_sched"
                                        type="datetime-local"
                                        value={postForm.data.scheduled_for_utc}
                                        onChange={(e) => postForm.setData('scheduled_for_utc', e.target.value)}
                                        className="cp-input"
                                    />
                                </FormField>
                            )}

                            {readyAssets.filter((a) => a.purpose.startsWith('post_')).length > 0 && (
                                <div className="space-y-2">
                                    <p className="text-xs font-semibold cp-text-muted">
                                        Attach Processed Media ({postForm.data.media_public_ids.length} selected)
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        {readyAssets
                                            .filter((a) => a.purpose.startsWith('post_'))
                                            .map((asset) => {
                                                const active = postForm.data.media_public_ids.includes(asset.public_id);
                                                return (
                                                    <button
                                                        key={asset.public_id}
                                                        type="button"
                                                        onClick={() => toggleMediaAttachment(asset.public_id)}
                                                        className={`rounded-[10px] border px-3 py-1.5 text-xs font-mono ${
                                                            active ? 'cp-btn-primary' : 'cp-btn-secondary'
                                                        }`}
                                                    >
                                                        {asset.media_kind} • {asset.public_id.slice(-6)}
                                                    </button>
                                                );
                                            })}
                                    </div>
                                </div>
                            )}

                            <Button type="submit" loading={postForm.processing}>
                                Save Post
                            </Button>
                        </form>

                        <section className="cp-card p-6 space-y-3">
                            <h3 className="text-base font-bold">Recent Studio Posts</h3>
                            <div className="divide-y">
                                {posts.map((p) => (
                                <div key={p.public_id} className="py-3 flex flex-wrap items-center justify-between gap-3 text-sm">
                                        <div>
                                            <p className="font-medium truncate max-w-md">
                                                {p.caption ?? p.teaser_text ?? p.public_id}
                                            </p>
                                            <p className="text-xs cp-text-muted">
                                                {p.access_mode} • {p.counts.likes} likes • {p.counts.comments} comments
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={`/posts/${p.public_id}?preview_as_fan=1`}
                                                className="cp-btn-secondary inline-flex items-center gap-1 rounded-[8px] px-2.5 py-1 text-xs"
                                            >
                                                <Eye className="h-3.5 w-3.5" />
                                                <span>Preview as Fan</span>
                                            </Link>
                                            <button
                                                type="button"
                                                onClick={() => editStudioPost(p)}
                                                className="cp-btn-secondary rounded-[8px] px-2.5 py-1 text-xs"
                                            >
                                                Edit
                                            </button>
                                            {p.state !== 'archived' && (
                                                <button
                                                    type="button"
                                                    onClick={() => archiveStudioPost(p)}
                                                    className="cp-btn-secondary rounded-[8px] px-2.5 py-1 text-xs"
                                                >
                                                    Archive
                                                </button>
                                            )}
                                            <StatusChip label={p.state} tone={p.state === 'published' ? 'success' : 'warning'} />
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </section>
                    </div>
                )}

                {tab === 'stories' && (
                    <div className="space-y-6">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                storyForm.post('/studio/stories', {
                                    onSuccess: () => storyForm.reset('caption', 'media_public_id'),
                                });
                            }}
                            className="cp-card p-6 space-y-4"
                        >
                            <h3 className="text-base font-bold">Publish 24-Hour Story</h3>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField
                                    id="st_media"
                                    label="Processed story asset"
                                    required
                                    error={storyForm.errors.media_public_id}
                                >
                                    <select
                                        id="st_media"
                                        value={storyForm.data.media_public_id}
                                        onChange={(e) => storyForm.setData('media_public_id', e.target.value)}
                                        className="cp-input"
                                    >
                                        <option value="">Select uploaded story photo/video...</option>
                                        {readyAssets
                                            .filter((a) => a.purpose.startsWith('story_'))
                                            .map((a) => (
                                                <option key={a.public_id} value={a.public_id}>
                                                    {a.purpose} — {a.public_id.slice(-8)}
                                                </option>
                                            ))}
                                    </select>
                                </FormField>
                                <FormField id="st_mode" label="Story audience">
                                    <select
                                        id="st_mode"
                                        value={storyForm.data.access_mode}
                                        onChange={(e) => storyForm.setData('access_mode', e.target.value)}
                                        className="cp-input"
                                    >
                                        <option value="public_free">Public Free</option>
                                        <option value="followers_free">Followers Only</option>
                                        <option value="subscribers">Subscribers Only</option>
                                    </select>
                                </FormField>
                            </div>
                            <FormField id="st_caption" label="Short caption (optional)">
                                <input
                                    id="st_caption"
                                    type="text"
                                    maxLength={280}
                                    value={storyForm.data.caption}
                                    onChange={(e) => storyForm.setData('caption', e.target.value)}
                                    className="cp-input"
                                />
                            </FormField>
                            <Button type="submit" loading={storyForm.processing}>
                                Publish Story (Expires in 24h)
                            </Button>
                        </form>

                        <section className="cp-card p-6 space-y-3">
                            <h3 className="text-base font-bold">Active & Private 30-Day Creator Archive</h3>
                            <p className="text-xs cp-text-muted">
                                Private creator archive is never visible to fans and shows aggregate reach only.
                            </p>
                            <div className="divide-y text-sm">
                                {stories.map((s) => (
                                    <div key={s.public_id} className="py-3 flex flex-wrap items-center justify-between gap-3">
                                        <div className="flex items-center gap-3">
                                            {s.playback_url && s.media_kind === 'video' ? (
                                                <video
                                                    src={s.playback_url}
                                                    muted
                                                    playsInline
                                                    className="h-14 w-14 rounded-[10px] object-cover border"
                                                />
                                            ) : s.playback_url ? (
                                                <img
                                                    src={s.playback_url}
                                                    alt={s.caption ?? 'Story preview'}
                                                    className="h-14 w-14 rounded-[10px] object-cover border"
                                                />
                                            ) : null}
                                            <div>
                                                <p className="font-medium">{s.caption ?? s.public_id}</p>
                                                <p className="text-xs cp-text-muted">
                                                    {s.access_mode} • Reach: {s.views_count} unique viewer(s)
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <StatusChip
                                                label={s.is_active ? 'Live (24h)' : 'Private Archive'}
                                                tone={s.is_active ? 'success' : 'neutral'}
                                            />
                                            <Button
                                                variant="destructive"
                                                onClick={() => router.delete(`/stories/${s.public_id}`)}
                                            >
                                                Delete
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </section>
                    </div>
                )}

                {tab === 'profile' && (
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            profileForm.patch('/studio/profile');
                        }}
                        className="cp-card p-6 space-y-4"
                    >
                        <h3 className="text-base font-bold">Creator Profile & Policies</h3>
                        <div className="grid gap-4 sm:grid-cols-2 rounded-[12px] border p-4" style={{ borderColor: 'var(--cp-border)' }}>
                            <FormField id="cp_avatar_crop" label="Avatar Photo (1:1 Interactive Crop)">
                                <div className="flex items-center gap-2">
                                    <Crop className="h-4 w-4 shrink-0 cp-text-muted" />
                                    <input
                                        id="cp_avatar_crop"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        onChange={(e) => {
                                            const f = e.target.files?.[0];
                                            if (f) setCropTarget({ file: f, aspect: 'square' });
                                        }}
                                        className="cp-input text-xs"
                                    />
                                </div>
                            </FormField>
                            <FormField id="cp_cover_crop" label="Cover Banner (16:9 Focal Crop)">
                                <div className="flex items-center gap-2">
                                    <Crop className="h-4 w-4 shrink-0 cp-text-muted" />
                                    <input
                                        id="cp_cover_crop"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        onChange={(e) => {
                                            const f = e.target.files?.[0];
                                            if (f) setCropTarget({ file: f, aspect: 'cover' });
                                        }}
                                        className="cp-input text-xs"
                                    />
                                </div>
                            </FormField>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField id="cp_name" label="Display name" required error={profileForm.errors.display_name}>
                                <input
                                    id="cp_name"
                                    type="text"
                                    value={profileForm.data.display_name}
                                    onChange={(e) => profileForm.setData('display_name', e.target.value)}
                                    className="cp-input"
                                />
                            </FormField>
                            <FormField
                                id="cp_user"
                                label="Username (old links redirect safely)"
                                required
                                error={profileForm.errors.username}
                            >
                                <input
                                    id="cp_user"
                                    type="text"
                                    value={profileForm.data.username}
                                    onChange={(e) => profileForm.setData('username', e.target.value)}
                                    className="cp-input"
                                />
                            </FormField>
                        </div>

                        <FormField id="cp_headline" label="Headline">
                            <input
                                id="cp_headline"
                                type="text"
                                value={profileForm.data.headline}
                                onChange={(e) => profileForm.setData('headline', e.target.value)}
                                className="cp-input"
                            />
                        </FormField>

                        <FormField id="cp_bio" label="Biography">
                            <textarea
                                id="cp_bio"
                                rows={3}
                                value={profileForm.data.bio}
                                onChange={(e) => profileForm.setData('bio', e.target.value)}
                                className="cp-input"
                            />
                        </FormField>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <FormField id="cp_cat" label="Category">
                                <select
                                    id="cp_cat"
                                    value={profileForm.data.category_public_id}
                                    onChange={(e) => profileForm.setData('category_public_id', e.target.value)}
                                    className="cp-input"
                                >
                                    {categories.map((c) => (
                                        <option key={c.public_id} value={c.public_id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                            </FormField>
                            <FormField id="cp_mode" label="Profile mode">
                                <select
                                    id="cp_mode"
                                    value={profileForm.data.profile_mode}
                                    onChange={(e) =>
                                        profileForm.setData('profile_mode', e.target.value as 'free' | 'subscription')
                                    }
                                    className="cp-input"
                                >
                                    <option value="free">Free Profile (+ PPV)</option>
                                    <option value="subscription">Subscription Profile</option>
                                </select>
                            </FormField>
                            <FormField id="cp_msg" label="Messaging policy">
                                <select
                                    id="cp_msg"
                                    value={profileForm.data.message_policy}
                                    onChange={(e) =>
                                        profileForm.setData(
                                            'message_policy',
                                            e.target.value as StudioProfile['message_policy']
                                        )
                                    }
                                    className="cp-input"
                                >
                                    <option value="off">Off</option>
                                    <option value="free_eligible">Free for eligible users</option>
                                    <option value="subscribers_only">Subscribers only</option>
                                    <option value="paid_sending">Paid sending</option>
                                </select>
                            </FormField>
                            <FormField id="cp_call" label="1:1 Call policy">
                                <select
                                    id="cp_call"
                                    value={profileForm.data.call_policy}
                                    onChange={(e) =>
                                        profileForm.setData(
                                            'call_policy',
                                            e.target.value as StudioProfile['call_policy']
                                        )
                                    }
                                    className="cp-input"
                                >
                                    <option value="off">Calls Disabled</option>
                                    <option value="approved_contacts">All Eligible Fans</option>
                                    <option value="subscribers_only">Active Subscribers Only</option>
                                </select>
                            </FormField>
                        </div>

                        {profileForm.data.message_policy === 'paid_sending' && (
                            <div
                                className="grid gap-4 sm:grid-cols-2 rounded-[12px] border p-4"
                                style={{ borderColor: 'var(--cp-border)' }}
                            >
                                <FormField
                                    id="cp_paid_msg_price"
                                    label="Paid message price (minor cents)"
                                    helpText="e.g. 500 = $5.00 per fan message"
                                >
                                    <input
                                        id="cp_paid_msg_price"
                                        type="number"
                                        min={100}
                                        max={50000}
                                        value={profileForm.data.paid_message_send_price_minor}
                                        onChange={(e) =>
                                            profileForm.setData('paid_message_send_price_minor', Number(e.target.value))
                                        }
                                        className="cp-input"
                                    />
                                </FormField>
                                <label className="flex items-center gap-2.5 pt-6 text-sm cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={profileForm.data.paid_send_subscriber_exempt}
                                        onChange={(e) =>
                                            profileForm.setData('paid_send_subscriber_exempt', e.target.checked)
                                        }
                                        className="h-4 w-4"
                                    />
                                    <span>Exempt active subscribers from pay-to-send fee</span>
                                </label>
                            </div>
                        )}

                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField id="cp_loc" label="Location label (optional)">
                                <input
                                    id="cp_loc"
                                    type="text"
                                    value={profileForm.data.location_label}
                                    onChange={(e) => profileForm.setData('location_label', e.target.value)}
                                    placeholder="e.g. Dhaka, BD"
                                    className="cp-input"
                                />
                            </FormField>
                            <label className="flex items-center gap-2.5 pt-6 text-sm cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={profileForm.data.location_visible}
                                    onChange={(e) => profileForm.setData('location_visible', e.target.checked)}
                                    className="h-4 w-4"
                                />
                                <span>Display location on public profile</span>
                            </label>
                        </div>

                        <FormField
                            id="cp_links"
                            label="External links (one per line: Label|https://example.com)"
                        >
                            <textarea
                                id="cp_links"
                                rows={2}
                                value={profileForm.data.external_links_text}
                                onChange={(e) => profileForm.setData('external_links_text', e.target.value)}
                                placeholder="Portfolio|https://example.com"
                                className="cp-input font-mono text-xs"
                            />
                        </FormField>

                        <Button type="submit" loading={profileForm.processing}>
                            Save Profile Changes
                        </Button>
                    </form>
                )}

                {cropTarget && (
                    <ImageCropperModal
                        file={cropTarget.file}
                        aspect={cropTarget.aspect}
                        onCancel={() => setCropTarget(null)}
                        onConfirm={(croppedFile, focalMeta) =>
                            uploadCroppedAsset(croppedFile, cropTarget.aspect, focalMeta)
                        }
                    />
                )}
            </div>
        </WorkspaceLayout>
    );
}
