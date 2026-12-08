import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { FormField, StatusChip } from '@/components/ui/FormField';

interface ApplicationRow {
    public_id: string;
    requested_display_name: string;
    requested_username: string;
    bio: string;
    country_code: string;
    category_name: string | null;
    status: string;
    latest_reviewer_feedback: string | null;
    submitted_at_utc: string | null;
}

interface ApprovedCreatorRow {
    public_id: string;
    display_name: string;
    username: string;
    is_verified_badge: boolean;
    profile_mode: string;
    followers_count: number;
}

export default function Creators({
    applications,
    approvedCreators,
}: {
    applications: ApplicationRow[];
    approvedCreators: ApprovedCreatorRow[];
}) {
    const [reviewTarget, setReviewTarget] = useState<ApplicationRow | null>(null);
    const [decision, setDecision] = useState<'approved' | 'changes_requested' | 'rejected'>('approved');
    const [reason, setReason] = useState('');

    const submitReview = (e: React.FormEvent) => {
        e.preventDefault();
        if (!reviewTarget) return;
        router.post(
            `/admin/creators/applications/${reviewTarget.public_id}/review`,
            { decision, reason },
            {
                onSuccess: () => {
                    setReviewTarget(null);
                    setReason('');
                },
            }
        );
    };

    return (
        <AdminLayout title="Creator Onboarding & Verification">
            <div className="space-y-6">
                <section className="cp-card p-6 space-y-4">
                    <h2 className="text-lg font-bold">Creator Application Queue</h2>
                    <div className="divide-y text-sm">
                        {applications.length === 0 ? (
                            <p className="py-4 cp-text-muted">No creator applications submitted yet.</p>
                        ) : (
                            applications.map((app) => (
                                <div key={app.public_id} className="py-4 flex flex-wrap items-center justify-between gap-4">
                                    <div className="space-y-1 max-w-xl">
                                        <div className="flex items-center gap-2">
                                            <span className="font-semibold">{app.requested_display_name}</span>
                                            <span className="text-xs cp-text-muted">
                                                @{app.requested_username} • {app.country_code}
                                            </span>
                                            <StatusChip
                                                label={app.status}
                                                tone={
                                                    app.status === 'approved'
                                                        ? 'success'
                                                        : app.status === 'rejected'
                                                          ? 'error'
                                                          : 'warning'
                                                }
                                            />
                                        </div>
                                        <p className="text-xs cp-text-muted">{app.bio}</p>
                                    </div>
                                    <Button variant="secondary" onClick={() => setReviewTarget(app)}>
                                        Review Application
                                    </Button>
                                </div>
                            ))
                        )}
                    </div>
                </section>

                {reviewTarget && (
                    <form onSubmit={submitReview} className="cp-card p-6 space-y-4">
                        <h3 className="font-bold">Review @{reviewTarget.requested_username}</h3>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField id="rev_dec" label="Decision" required>
                                <select
                                    id="rev_dec"
                                    value={decision}
                                    onChange={(e) =>
                                        setDecision(
                                            e.target.value as 'approved' | 'changes_requested' | 'rejected'
                                        )
                                    }
                                    className="cp-input"
                                >
                                    <option value="approved">Approve Creator Publishing</option>
                                    <option value="changes_requested">Request Changes</option>
                                    <option value="rejected">Reject Application</option>
                                </select>
                            </FormField>
                            <FormField id="rev_reason" label="Actionable feedback / audit reason" required>
                                <input
                                    id="rev_reason"
                                    type="text"
                                    required
                                    value={reason}
                                    onChange={(e) => setReason(e.target.value)}
                                    className="cp-input"
                                />
                            </FormField>
                        </div>
                        <div className="flex gap-2">
                            <Button type="submit">Submit Review</Button>
                            <Button variant="secondary" onClick={() => setReviewTarget(null)}>
                                Cancel
                            </Button>
                        </div>
                    </form>
                )}

                <section className="cp-card p-6 space-y-4">
                    <h2 className="text-lg font-bold">Approved Creators & Verification Badges</h2>
                    <div className="divide-y text-sm">
                        {approvedCreators.map((c) => (
                            <div key={c.public_id} className="py-3 flex items-center justify-between gap-3">
                                <div>
                                    <p className="font-semibold">
                                        {c.display_name} <span className="cp-text-muted">@{c.username}</span>
                                    </p>
                                    <p className="text-xs cp-text-muted">
                                        Mode: {c.profile_mode} • Followers: {c.followers_count}
                                    </p>
                                </div>
                                <Button
                                    variant="secondary"
                                    onClick={() =>
                                        router.post(`/admin/creators/${c.public_id}/verification-badge`, {
                                            verified: !c.is_verified_badge,
                                            explanation: !c.is_verified_badge
                                                ? 'Identity verified by platform operations'
                                                : 'Verification badge revoked by admin review',
                                        })
                                    }
                                >
                                    {c.is_verified_badge ? 'Revoke Badge' : 'Grant Verified Badge'}
                                </Button>
                            </div>
                        ))}
                    </div>
                </section>
            </div>
        </AdminLayout>
    );
}
