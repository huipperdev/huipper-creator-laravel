import React from 'react';
import { router } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { StatusChip } from '@/components/ui/FormField';

export default function AdminReferrals({
    program,
    attributions,
}: {
    program: {
        public_id: string;
        name: string;
        status: string;
        attribution_window_days: number;
        reward_type: string;
        reward_value: number;
    };
    attributions: Array<{
        public_id: string;
        referrer_username: string;
        invitee_username: string;
        status: string;
        fraud_flags: string[];
    }>;
}) {
    const toggleStatus = () => {
        const nextStatus = program.status === 'active' ? 'paused' : 'active';
        const reason = window.prompt(`Reason to set referral program to ${nextStatus}:`);
        if (!reason || reason.trim().length < 5) return;
        router.post(`/admin/referrals/${program.public_id}/toggle`, { status: nextStatus, reason });
    };

    return (
        <AdminLayout title="Referrals & Fraud Governance">
            <section className="cp-card p-5 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 className="text-base font-semibold">{program.name}</h2>
                    <p className="text-xs cp-text-muted">
                        Window: {program.attribution_window_days} days • Reward: +{program.reward_value}{' '}
                        {program.reward_type} (Non-cash P0)
                    </p>
                </div>
                <div className="flex items-center gap-3">
                    <StatusChip label={program.status} tone={program.status === 'active' ? 'success' : 'warning'} />
                    <button
                        type="button"
                        onClick={toggleStatus}
                        className="cp-btn-secondary rounded-[10px] px-3 py-1.5 text-xs font-medium"
                    >
                        {program.status === 'active' ? 'Pause Program' : 'Activate Program'}
                    </button>
                </div>
            </section>

            <section className="cp-card p-5 space-y-2">
                <h3 className="text-sm font-semibold">Recent Attributions ({attributions.length})</h3>
                {attributions.length === 0 ? (
                    <p className="text-xs cp-text-muted">No referral attributions recorded yet.</p>
                ) : (
                    attributions.map((a) => (
                        <div
                            key={a.public_id}
                            className="flex flex-wrap items-center justify-between gap-2 border-b py-2 text-sm"
                            style={{ borderColor: 'var(--cp-border)' }}
                        >
                            <span>
                                @{a.referrer_username} → @{a.invitee_username}
                            </span>
                            <div className="flex items-center gap-2">
                                {a.fraud_flags.length > 0 && (
                                    <StatusChip label={a.fraud_flags.join(', ')} tone="warning" />
                                )}
                                <StatusChip
                                    label={a.status}
                                    tone={a.status === 'rewarded' ? 'success' : 'neutral'}
                                />
                            </div>
                        </div>
                    ))
                )}
            </section>
        </AdminLayout>
    );
}
