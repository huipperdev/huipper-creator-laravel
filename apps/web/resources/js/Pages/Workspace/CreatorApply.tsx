import React, { useState } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { Button } from '@/components/ui/Button';
import { FormField, StatusChip } from '@/components/ui/FormField';
import type { SharedPageProps } from '@/types/platform';

interface CategoryOpt {
    public_id: string;
    name: string;
    slug: string;
}

interface ApplicationInfo {
    public_id: string;
    status: string;
    requested_display_name: string;
    requested_username: string;
    bio: string;
    country_code: string;
    latest_reviewer_feedback: string | null;
    submitted_at_utc: string | null;
}

export default function CreatorApply({
    categories,
    latestApplication,
}: {
    categories: CategoryOpt[];
    latestApplication: ApplicationInfo | null;
}) {
    const { auth } = usePage<SharedPageProps>().props;
    const user = auth.user!;

    const [kycUploading, setKycUploading] = useState(false);
    const [kycStatus, setKycStatus] = useState<string | null>(null);

    const form = useForm({
        requested_display_name: latestApplication?.requested_display_name ?? user.display_name,
        requested_username: latestApplication?.requested_username ?? user.username,
        bio: latestApplication?.bio ?? '',
        country_code: latestApplication?.country_code ?? 'US',
        category_public_id: categories[0]?.public_id ?? '',
        verification_evidence_media_public_id: '',
        creator_terms_accepted: false,
        community_rules_accepted: false,
    });

    const uploadKycDoc = async (file: File) => {
        setKycUploading(true);
        setKycStatus(null);
        try {
            const fd = new FormData();
            fd.append('file', file);
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
            const res = await fetch('/creator/apply/upload-kyc', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                body: fd,
            });
            const data = await res.json();
            if (!res.ok) {
                setKycStatus(data?.message ?? 'Upload failed.');
            } else {
                form.setData('verification_evidence_media_public_id', data.media_public_id);
                setKycStatus(`Uploaded private KYC evidence (${data.media_public_id}).`);
            }
        } catch {
            setKycStatus('Network error while uploading KYC evidence.');
        } finally {
            setKycUploading(false);
        }
    };

    return (
        <WorkspaceLayout title="Apply to Become a Creator">
            <div className="space-y-6">
                {latestApplication && (
                    <section className="cp-glass-panel p-5 space-y-2">
                        <div className="flex items-center justify-between">
                            <h2 className="cp-display text-xl">Application Status</h2>
                            <StatusChip
                                label={latestApplication.status}
                                tone={
                                    latestApplication.status === 'approved'
                                        ? 'success'
                                        : latestApplication.status === 'rejected'
                                          ? 'error'
                                          : 'warning'
                                }
                            />
                        </div>
                        {latestApplication.latest_reviewer_feedback && (
                            <p className="text-sm cp-text-muted">
                                Reviewer feedback: {latestApplication.latest_reviewer_feedback}
                            </p>
                        )}
                    </section>
                )}

                {(!latestApplication ||
                    latestApplication.status === 'changes_requested' ||
                    latestApplication.status === 'rejected') && (
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post('/creator/apply');
                        }}
                        className="cp-glass-panel p-6 space-y-4"
                    >
                        <h2 className="cp-display text-2xl">Creator Onboarding Details</h2>
                        <p className="text-xs cp-text-muted">
                            Mainstream content baseline applies. Approving your creator profile preserves your existing fan purchases and conversations.
                        </p>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField
                                id="req_name"
                                label="Creator display name"
                                required
                                error={form.errors.requested_display_name}
                            >
                                <input
                                    id="req_name"
                                    type="text"
                                    value={form.data.requested_display_name}
                                    onChange={(e) => form.setData('requested_display_name', e.target.value)}
                                    className="cp-input"
                                />
                            </FormField>

                            <FormField
                                id="req_user"
                                label="Creator handle / username"
                                required
                                error={form.errors.requested_username}
                            >
                                <input
                                    id="req_user"
                                    type="text"
                                    value={form.data.requested_username}
                                    onChange={(e) => form.setData('requested_username', e.target.value)}
                                    className="cp-input"
                                />
                            </FormField>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField id="cat_id" label="Primary category">
                                <select
                                    id="cat_id"
                                    value={form.data.category_public_id}
                                    onChange={(e) => form.setData('category_public_id', e.target.value)}
                                    className="cp-input"
                                >
                                    {categories.map((c) => (
                                        <option key={c.public_id} value={c.public_id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                            </FormField>

                            <FormField
                                id="country"
                                label="Country (2-letter ISO)"
                                required
                                error={form.errors.country_code}
                            >
                                <input
                                    id="country"
                                    type="text"
                                    maxLength={2}
                                    value={form.data.country_code}
                                    onChange={(e) => form.setData('country_code', e.target.value.toUpperCase())}
                                    className="cp-input uppercase"
                                />
                            </FormField>
                        </div>

                        <FormField
                            id="creator_bio"
                            label="Creator biography & planned content"
                            required
                            helpText="Minimum 20 characters."
                            error={form.errors.bio}
                        >
                            <textarea
                                id="creator_bio"
                                rows={3}
                                value={form.data.bio}
                                onChange={(e) => form.setData('bio', e.target.value)}
                                className="cp-input"
                            />
                        </FormField>

                        <FormField
                            id="kyc_doc"
                            label="Identity / Verification Document (optional JPG, PNG, WebP)"
                            helpText="Stored privately in encrypted quarantine for admin verification review only."
                            error={form.errors.verification_evidence_media_public_id}
                        >
                            <input
                                id="kyc_doc"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                disabled={kycUploading}
                                onChange={(e) => {
                                    const f = e.target.files?.[0];
                                    if (f) void uploadKycDoc(f);
                                }}
                                className="cp-input text-xs"
                            />
                            {kycUploading && <p className="text-xs cp-text-muted mt-1">Scanning & encrypting document…</p>}
                            {kycStatus && <p className="text-xs mt-1" style={{ color: 'var(--cp-primary)' }}>{kycStatus}</p>}
                        </FormField>

                        <div className="cp-card-subtle space-y-2 p-4 text-sm">
                            <label className="flex items-start gap-2.5 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={form.data.creator_terms_accepted}
                                    onChange={(e) => form.setData('creator_terms_accepted', e.target.checked)}
                                    className="mt-1 h-4 w-4"
                                />
                                <span>I accept the Creator Terms and eligibility requirements.</span>
                            </label>
                            <label className="flex items-start gap-2.5 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={form.data.community_rules_accepted}
                                    onChange={(e) => form.setData('community_rules_accepted', e.target.checked)}
                                    className="mt-1 h-4 w-4"
                                />
                                <span>I agree to abide by the mainstream Community Guidelines before publishing.</span>
                            </label>
                        </div>

                        <Button type="submit" loading={form.processing}>
                            Submit Creator Application
                        </Button>
                    </form>
                )}
            </div>
        </WorkspaceLayout>
    );
}
