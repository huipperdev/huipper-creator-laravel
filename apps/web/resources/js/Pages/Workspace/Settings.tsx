import React, { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { KeyRound, Laptop, ShieldCheck, Smartphone, Trash2 } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { Button } from '@/components/ui/Button';
import { FormField, StatusChip } from '@/components/ui/FormField';
import { useBrandTheme } from '@/theme/ThemeProvider';
import type { SharedPageProps } from '@/types/platform';

interface ConnectedDeviceItem {
    public_id: string;
    device_name: string;
    platform: string;
    ip_address: string | null;
    last_active_at: string | null;
    is_current: boolean;
}

export default function Settings({ devices }: { devices: ConnectedDeviceItem[] }) {
    const { auth, flash } = usePage<SharedPageProps>().props;
    const { setMode } = useBrandTheme();
    const user = auth.user!;

    const prefForm = useForm({
        display_name: user.display_name,
        theme_preference: user.theme_preference,
        presence_visible: user.presence_visible,
    });

    const mfaConfirmForm = useForm({ code: '' });
    const stepUpForm = useForm({ password: '', mfa_code: '' });
    const deletionForm = useForm({ current_password: '', reason: '' });
    const [showDeleteConfirm, setShowDeleteConfirm] = useState(false);

    const submitPrefs = (e: React.FormEvent) => {
        e.preventDefault();
        setMode(prefForm.data.theme_preference);
        prefForm.patch('/settings/preferences');
    };

    return (
        <WorkspaceLayout title="Account & Security Settings">
            <div className="space-y-8">
                <section className="cp-card p-6 space-y-4">
                    <h2 className="text-lg font-bold">Profile & Display Preferences</h2>
                    <form onSubmit={submitPrefs} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField
                                id="display_name"
                                label="Display name"
                                required
                                error={prefForm.errors.display_name}
                            >
                                <input
                                    id="display_name"
                                    type="text"
                                    value={prefForm.data.display_name}
                                    onChange={(e) => prefForm.setData('display_name', e.target.value)}
                                    className="cp-input"
                                />
                            </FormField>

                            <FormField id="theme_preference" label="Theme appearance">
                                <select
                                    id="theme_preference"
                                    value={prefForm.data.theme_preference}
                                    onChange={(e) =>
                                        prefForm.setData(
                                            'theme_preference',
                                            e.target.value as 'system' | 'light' | 'dark'
                                        )
                                    }
                                    className="cp-input"
                                >
                                    <option value="system">Match system setting</option>
                                    <option value="light">Light theme</option>
                                    <option value="dark">Dark theme</option>
                                </select>
                            </FormField>
                        </div>

                        <label className="flex items-center gap-3 text-sm cursor-pointer">
                            <input
                                type="checkbox"
                                checked={prefForm.data.presence_visible}
                                onChange={(e) => prefForm.setData('presence_visible', e.target.checked)}
                                className="h-4 w-4"
                            />
                            <span>Allow eligible contacts to see when I am active online</span>
                        </label>

                        <Button type="submit" loading={prefForm.processing}>
                            Save Preferences
                        </Button>
                    </form>
                </section>

                <section className="cp-card p-6 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            <ShieldCheck className="h-5 w-5" style={{ color: 'var(--cp-link)' }} />
                            <h2 className="text-lg font-bold">Two-Factor & Step-Up Authentication</h2>
                        </div>
                        <StatusChip
                            label={user.mfa_enabled ? 'Authenticator Active' : 'Not Configured'}
                            tone={user.mfa_enabled ? 'success' : 'warning'}
                        />
                    </div>

                    {!user.mfa_enabled && !flash.mfaSetup && (
                        <div className="space-y-3">
                            <p className="text-sm cp-text-muted">
                                Protect your account and sensitive payout or admin actions with an RFC 6238 authenticator app and one-time recovery codes.
                            </p>
                            <Button
                                variant="secondary"
                                onClick={() => router.post('/settings/mfa/begin')}
                            >
                                Generate Authenticator Secret
                            </Button>
                        </div>
                    )}

                    {flash.mfaSetup && (
                        <div className="rounded-[12px] border p-4 space-y-4">
                            <div>
                                <p className="text-sm font-semibold">1. Add secret key to your authenticator app</p>
                                <code className="mt-1 block rounded-lg border p-2.5 text-xs font-mono break-all">
                                    {flash.mfaSetup.secret}
                                </code>
                            </div>
                            <div>
                                <p className="text-sm font-semibold">2. Save your one-time recovery codes offline</p>
                                <div className="mt-1 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    {flash.mfaSetup.recovery_codes.map((code) => (
                                        <code key={code} className="rounded border px-2 py-1 text-xs font-mono">
                                            {code}
                                        </code>
                                    ))}
                                </div>
                            </div>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    mfaConfirmForm.post('/settings/mfa/confirm');
                                }}
                                className="flex flex-wrap items-end gap-3"
                            >
                                <FormField
                                    id="mfa_confirm_code"
                                    label="3. Enter 6-digit code to activate"
                                    required
                                    error={mfaConfirmForm.errors.code}
                                >
                                    <input
                                        id="mfa_confirm_code"
                                        type="text"
                                        maxLength={6}
                                        value={mfaConfirmForm.data.code}
                                        onChange={(e) => mfaConfirmForm.setData('code', e.target.value)}
                                        className="cp-input w-44"
                                    />
                                </FormField>
                                <Button type="submit" loading={mfaConfirmForm.processing}>
                                    Confirm MFA
                                </Button>
                            </form>
                        </div>
                    )}

                    <div className="border-t pt-4 space-y-3">
                        <div className="flex items-center justify-between">
                            <span className="text-sm font-semibold inline-flex items-center gap-2">
                                <KeyRound className="h-4 w-4" />
                                <span>Step-Up Reauthentication</span>
                            </span>
                            <StatusChip
                                label={user.step_up_active ? 'Verified (15m window)' : 'Inactive'}
                                tone={user.step_up_active ? 'success' : 'neutral'}
                            />
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                stepUpForm.post('/settings/step-up');
                            }}
                            className="grid gap-3 sm:grid-cols-3 items-end"
                        >
                            <FormField
                                id="step_up_password"
                                label="Current password"
                                required
                                error={stepUpForm.errors.password}
                            >
                                <input
                                    id="step_up_password"
                                    type="password"
                                    value={stepUpForm.data.password}
                                    onChange={(e) => stepUpForm.setData('password', e.target.value)}
                                    className="cp-input"
                                />
                            </FormField>
                            <FormField
                                id="step_up_mfa"
                                label="MFA code (if enabled)"
                                error={stepUpForm.errors.mfa_code}
                            >
                                <input
                                    id="step_up_mfa"
                                    type="text"
                                    value={stepUpForm.data.mfa_code}
                                    onChange={(e) => stepUpForm.setData('mfa_code', e.target.value)}
                                    className="cp-input"
                                />
                            </FormField>
                            <Button type="submit" variant="secondary" loading={stepUpForm.processing}>
                                Verify Step-Up
                            </Button>
                        </form>
                    </div>
                </section>

                <section className="cp-card p-6 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="text-lg font-bold">Connected Devices & Active Sessions</h2>
                            <p className="text-xs cp-text-muted">
                                Revoke individual mobile/web sessions or sign out everywhere.
                            </p>
                        </div>
                        <Button
                            variant="secondary"
                            onClick={() => router.post('/logout', { all_devices: true })}
                        >
                            Log Out All Devices
                        </Button>
                    </div>

                    <div className="divide-y rounded-[12px] border">
                        {devices.map((device) => (
                            <div key={device.public_id} className="flex items-center justify-between p-4 gap-3">
                                <div className="flex items-center gap-3">
                                    {device.platform === 'web' ? (
                                        <Laptop className="h-5 w-5 cp-text-muted" />
                                    ) : (
                                        <Smartphone className="h-5 w-5 cp-text-muted" />
                                    )}
                                    <div>
                                        <p className="text-sm font-semibold">
                                            {device.device_name}{' '}
                                            {device.is_current && (
                                                <span className="ml-1.5 rounded px-1.5 py-0.5 text-[11px] cp-badge-primary">
                                                    This session
                                                </span>
                                            )}
                                        </p>
                                        <p className="text-xs cp-text-muted">
                                            Platform: {device.platform} {device.ip_address ? `• IP ${device.ip_address}` : ''}
                                        </p>
                                    </div>
                                </div>
                                {!device.is_current && (
                                    <Button
                                        variant="secondary"
                                        onClick={() => router.delete(`/settings/devices/${device.public_id}`)}
                                    >
                                        Revoke
                                    </Button>
                                )}
                            </div>
                        ))}
                    </div>
                </section>

                <section className="cp-card p-6 space-y-4" style={{ borderColor: 'var(--cp-error)' }}>
                    <div className="flex items-center gap-2">
                        <Trash2 className="h-5 w-5" style={{ color: 'var(--cp-error)' }} />
                        <h2 className="text-lg font-bold">Account Deletion</h2>
                    </div>
                    <p className="text-sm cp-text-muted">
                        Requesting account deletion immediately hides your profile and revokes all signed-in sessions. Note: Deleting your account or uninstalling the mobile app does <strong>not</strong> automatically cancel external Apple App Store or Google Play subscriptions — cancel active store renewals in your device store settings first. Statutory financial ledger records are retained per accounting policy.
                    </p>

                    {!showDeleteConfirm ? (
                        <Button variant="destructive" onClick={() => setShowDeleteConfirm(true)}>
                            Request Account Deletion
                        </Button>
                    ) : (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                deletionForm.post('/settings/account-deletion');
                            }}
                            className="space-y-4 rounded-[12px] border p-4"
                        >
                            <FormField
                                id="del_password"
                                label="Confirm current password"
                                required
                                error={deletionForm.errors.current_password}
                            >
                                <input
                                    id="del_password"
                                    type="password"
                                    required
                                    value={deletionForm.data.current_password}
                                    onChange={(e) => deletionForm.setData('current_password', e.target.value)}
                                    className="cp-input"
                                />
                            </FormField>
                            <FormField id="del_reason" label="Reason (optional)" error={deletionForm.errors.reason}>
                                <input
                                    id="del_reason"
                                    type="text"
                                    value={deletionForm.data.reason}
                                    onChange={(e) => deletionForm.setData('reason', e.target.value)}
                                    className="cp-input"
                                />
                            </FormField>
                            <div className="flex items-center gap-3">
                                <Button type="submit" variant="destructive" loading={deletionForm.processing}>
                                    Confirm Permanent Deletion Request
                                </Button>
                                <Button variant="secondary" onClick={() => setShowDeleteConfirm(false)}>
                                    Cancel
                                </Button>
                            </div>
                        </form>
                    )}
                </section>
            </div>
        </WorkspaceLayout>
    );
}
