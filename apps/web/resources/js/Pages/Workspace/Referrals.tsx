import React, { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Check, Copy, Gift } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { Button } from '@/components/ui/Button';
import { StatusChip } from '@/components/ui/FormField';

export default function Referrals({
    referralCode,
    program,
    attributions,
    rewards,
}: {
    referralCode: string;
    program: { name: string; window_days: number; reward_type: string; reward_value: number };
    attributions: Array<{ public_id: string; status: string; attributed_at_utc: string; expires_at_utc: string }>;
    rewards: Array<{ public_id: string; reward_type: string; reward_value: number; status: string; redeemed_at_utc?: string | null }>;
}) {
    const [copied, setCopied] = useState(false);
    const claimForm = useForm({ code: '' });

    const copyLink = async () => {
        const shareUrl = `${window.location.origin}/register?ref=${encodeURIComponent(referralCode)}`;
        try {
            if (typeof navigator !== 'undefined' && navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(shareUrl);
            } else {
                const ta = document.createElement('textarea');
                ta.value = shareUrl;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.focus();
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
            }
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        } catch {
            // Clipboard unavailable
        }
    };

    return (
        <WorkspaceLayout title="Referrals">
            <section className="cp-card p-5 space-y-3">
                <div className="flex items-center gap-2">
                    <Gift className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                    <h2 className="text-base font-semibold">{program.name}</h2>
                </div>
                <p className="text-sm cp-text-muted">
                    Share your personal referral code. When an invitee completes a qualifying purchase within{' '}
                    {program.window_days} days, you unlock {program.reward_value} ({program.reward_type}). Non-cash
                    rewards are automatically applied to your next subscription period.
                </p>
                <div className="flex flex-wrap items-center gap-3">
                    <div
                        className="flex-1 rounded-[12px] border px-4 py-3 font-mono text-lg font-bold tracking-wider"
                        style={{ borderColor: 'var(--cp-border)' }}
                    >
                        {referralCode}
                    </div>
                    <Button type="button" variant="secondary" onClick={copyLink}>
                        {copied ? <Check className="h-4 w-4" /> : <Copy className="h-4 w-4" />}
                        <span className="ml-1.5">{copied ? 'Copied Link' : 'Copy Share Link'}</span>
                    </Button>
                </div>
            </section>

            <section className="cp-card p-5 space-y-3">
                <h3 className="text-sm font-semibold">Have an Invite Code? Claim Referral</h3>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        claimForm.post('/referrals/claim', { onSuccess: () => claimForm.reset('code') });
                    }}
                    className="flex flex-wrap gap-2"
                >
                    <input
                        type="text"
                        value={claimForm.data.code}
                        onChange={(e) => claimForm.setData('code', e.target.value.toUpperCase())}
                        placeholder="Enter friend's referral code"
                        className="cp-input flex-1 text-sm uppercase"
                        required
                    />
                    <Button type="submit" loading={claimForm.processing}>
                        Claim Code
                    </Button>
                </form>
                {claimForm.errors.code && (
                    <p className="text-xs" style={{ color: 'var(--cp-error)' }}>
                        {claimForm.errors.code}
                    </p>
                )}
            </section>

            <div className="grid gap-4 md:grid-cols-2">
                <section className="cp-card p-4 space-y-2">
                    <h3 className="text-sm font-semibold">Attributions ({attributions.length})</h3>
                    {attributions.length === 0 ? (
                        <p className="text-xs cp-text-muted">No attributed invitees yet.</p>
                    ) : (
                        attributions.map((a) => (
                            <div
                                key={a.public_id}
                                className="flex items-center justify-between border-b py-2 text-xs"
                                style={{ borderColor: 'var(--cp-border)' }}
                            >
                                <span className="font-mono">{a.public_id.slice(0, 10)}</span>
                                <StatusChip label={a.status} tone={a.status === 'rewarded' ? 'success' : 'neutral'} />
                            </div>
                        ))
                    )}
                </section>

                <section className="cp-card p-4 space-y-2">
                    <h3 className="text-sm font-semibold">Rewards ({rewards.length})</h3>
                    {rewards.length === 0 ? (
                        <p className="text-xs cp-text-muted">No rewards unlocked yet.</p>
                    ) : (
                        rewards.map((r) => (
                            <div
                                key={r.public_id}
                                className="flex items-center justify-between border-b py-2 text-xs"
                                style={{ borderColor: 'var(--cp-border)' }}
                            >
                                <span>
                                    +{r.reward_value} {r.reward_type}
                                </span>
                                <StatusChip label={r.status} tone={r.status === 'granted' ? 'success' : 'warning'} />
                            </div>
                        ))
                    )}
                </section>
            </div>
        </WorkspaceLayout>
    );
}
