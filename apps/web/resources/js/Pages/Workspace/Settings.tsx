import React, { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Bell, Download, KeyRound, Laptop, Lock, Mail, ShieldBan, ShieldCheck, Smartphone, Trash2 } from 'lucide-react';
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

interface ManagedAccountItem {
    public_id: string;
    username: string;
    display_name: string;
}

interface NotificationPrefs {
    social_in_app: boolean;
    social_email: boolean;
    social_push: boolean;
    messages_push: boolean;
    commerce_email: boolean;
    marketing_email: boolean;
}

export default function Settings({
    devices,
    pendingEmail = null,
    notificationPreferences = {
        social_in_app: true,
        social_email: true,
        social_push: true,
        messages_push: true,
        commerce_email: true,
        marketing_email: false,
    },
    blockedUsers = [],
    mutedUsers = [],
}: {
    devices: ConnectedDeviceItem[];
    pendingEmail?: string | null;
    notificationPreferences?: NotificationPrefs;
    blockedUsers?: ManagedAccountItem[];
    mutedUsers?: ManagedAccountItem[];
}) {
    const { auth, flash } = usePage<SharedPageProps>().props;
    const { setMode } = useBrandTheme();
    const user = auth.user!;

    const prefForm = useForm({
        display_name: user.display_name,
        theme_preference: user.theme_preference,
        presence_visible: user.presence_visible,
    });

    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const emailForm = useForm({
        current_password: '',
        new_email: '',
    });

    const notifForm = useForm<NotificationPrefs>(notificationPreferences);

    const mfaConfirmForm = useForm({ code: '' });
    const stepUpForm = useForm({ password: '', mfa_code: '' });
    const deletionForm = useForm({ current_password: '', reason: '' });
    const [showDeleteConfirm, setShowDeleteConfirm] = useState(false);

    const submitPrefs = (e: React.FormEvent) => {
        e.preventDefault();
        setMode(prefForm.data.theme_preference);
        prefForm.patch('/settings/preferences');
    };

    const submitPassword = (e: React.FormEvent) => {
        e.preventDefault();
        passwordForm.post('/settings/password', {
            onSuccess: () => passwordForm.reset(),
        });
    };

    const submitEmailChange = (e: React.FormEvent) => {
        e.preventDefault();
        emailForm.post('/settings/email', {
            onSuccess: () => emailForm.reset(),
        });
    };

    const submitNotifications = (e: React.FormEvent) => {
        e.preventDefault();
        notifForm.patch('/settings/notifications');
    };

    const mfaRequiredBanner =
        typeof window !== 'undefined' &&
        new URLSearchParams(window.location.search).get('mfa_required') === '1' &&
        !auth.user?.mfa_enabled;

    return (
        <WorkspaceLayout title="Account & Security Settings">
            <div className="space-y-8">
                {mfaRequiredBanner && (
                    <section
                        role="alert"
                        className="cp-card p-4 space-y-1 text-sm"
                        style={{ borderColor: 'var(--cp-warning)' }}
                    >
                        <p className="font-bold">Two-Factor Authentication Required for Staff Admin Access</p>
                        <p className="text-xs cp-text-muted">
                            Enable TOTP two-factor authentication below to unlock the isolated Admin Console (`/admin`).
                        </p>
                    </section>
                )}

                <section className="cp-glass-panel p-6 space-y-4">
                    <h2 className="cp-display text-2xl">Profile &amp; Display Preferences</h2>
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

                {/* Change Password & Email */}
                <div className="grid gap-6 md:grid-cols-2">
                    <section className="cp-card p-6 space-y-4">
                        <div className="flex items-center gap-2">
                            <Lock className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                            <h2 className="cp-display text-xl">Change Password</h2>
                        </div>
                        <form onSubmit={submitPassword} className="space-y-3">
                            <FormField
                                id="current_pw"
                                label="Current password"
                                required
                                error={passwordForm.errors.current_password}
                            >
                                <input
                                    id="current_pw"
                                    type="password"
                                    value={passwordForm.data.current_password}
                                    onChange={(e) => passwordForm.setData('current_password', e.target.value)}
                                    className="cp-input"
                                    required
                                />
                            </FormField>
                            <FormField
                                id="new_pw"
                                label="New password (min 10 chars)"
                                required
                                error={passwordForm.errors.password}
                            >
                                <input
                                    id="new_pw"
                                    type="password"
                                    value={passwordForm.data.password}
                                    onChange={(e) => passwordForm.setData('password', e.target.value)}
                                    className="cp-input"
                                    required
                                />
                            </FormField>
                            <FormField
                                id="confirm_pw"
                                label="Confirm new password"
                                required
                                error={passwordForm.errors.password_confirmation}
                            >
                                <input
                                    id="confirm_pw"
                                    type="password"
                                    value={passwordForm.data.password_confirmation}
                                    onChange={(e) => passwordForm.setData('password_confirmation', e.target.value)}
                                    className="cp-input"
                                    required
                                />
                            </FormField>
                            <Button type="submit" loading={passwordForm.processing}>
                                Update Password
                            </Button>
                        </form>
                    </section>

                    <section className="cp-card p-6 space-y-4">
                        <div className="flex items-center gap-2">
                            <Mail className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                            <h2 className="cp-display text-xl">Email Address</h2>
                        </div>
                        <p className="text-xs cp-text-muted">
                            Current email: <strong>{user.email}</strong>
                            {pendingEmail && (
                                <span className="block mt-1">
                                    Pending confirmation: <strong>{pendingEmail}</strong>
                                </span>
                            )}
                        </p>
                        <form onSubmit={submitEmailChange} className="space-y-3">
                            <FormField
                                id="email_curr_pw"
                                label="Current password"
                                required
                                error={emailForm.errors.current_password}
                            >
                                <input
                                    id="email_curr_pw"
                                    type="password"
                                    value={emailForm.data.current_password}
                                    onChange={(e) => emailForm.setData('current_password', e.target.value)}
                                    className="cp-input"
                                    required
                                />
                            </FormField>
                            <FormField
                                id="new_email"
                                label="New email address"
                                required
                                error={emailForm.errors.new_email}
                            >
                                <input
                                    id="new_email"
                                    type="email"
                                    value={emailForm.data.new_email}
                                    onChange={(e) => emailForm.setData('new_email', e.target.value)}
                                    className="cp-input"
                                    required
                                />
                            </FormField>
                            <Button type="submit" variant="secondary" loading={emailForm.processing}>
                                Send Confirmation Link
                            </Button>
                        </form>
                    </section>
                </div>

                {/* Notification Preferences */}
                <section className="cp-card p-6 space-y-4">
                    <div className="flex items-center gap-2">
                        <Bell className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                        <h2 className="cp-display text-xl">Notification Preferences</h2>
                    </div>
                    <form onSubmit={submitNotifications} className="space-y-3">
                        <div className="grid gap-3 sm:grid-cols-2 text-sm">
                            {(
                                [
                                    ['social_in_app', 'In-app social activity (follows, likes, comments)'],
                                    ['social_email', 'Email digests for creator updates'],
                                    ['social_push', 'Mobile push for new posts & live streams'],
                                    ['messages_push', 'Privacy-safe mobile push for 1:1 messages & calls'],
                                    ['commerce_email', 'Receipts, renewals & payout alerts'],
                                    ['marketing_email', 'Optional product news & referral offers'],
                                ] as Array<[keyof NotificationPrefs, string]>
                            ).map(([key, label]) => (
                                <label key={key} className="flex items-center gap-2.5 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={notifForm.data[key]}
                                        onChange={(e) => notifForm.setData(key, e.target.checked)}
                                        className="h-4 w-4"
                                    />
                                    <span>{label}</span>
                                </label>
                            ))}
                        </div>
                        <Button type="submit" variant="secondary" loading={notifForm.processing}>
                            Save Notification Preferences
                        </Button>
                    </form>
                </section>

                {/* Blocked & Muted Accounts */}
                <section className="cp-card p-6 space-y-4">
                    <div className="flex items-center gap-2">
                        <ShieldBan className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                        <h2 className="cp-display text-xl">Blocked &amp; Muted Accounts</h2>
                    </div>
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="space-y-2">
                            <h3 className="text-sm font-semibold">Blocked ({blockedUsers.length})</h3>
                            {blockedUsers.length === 0 ? (
                                <p className="text-xs cp-text-muted">You have not blocked any accounts.</p>
                            ) : (
                                <div className="divide-y rounded-[10px] border" style={{ borderColor: 'var(--cp-border)' }}>
                                    {blockedUsers.map((b) => (
                                        <div key={b.public_id} className="flex items-center justify-between p-3 text-sm">
                                            <div>
                                                <p className="font-medium">{b.display_name}</p>
                                                <p className="text-xs cp-text-muted">@{b.username}</p>
                                            </div>
                                            <Button
                                                variant="secondary"
                                                onClick={() => router.delete(`/users/${b.public_id}/block`)}
                                            >
                                                Unblock
                                            </Button>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>

                        <div className="space-y-2">
                            <h3 className="text-sm font-semibold">Muted ({mutedUsers.length})</h3>
                            {mutedUsers.length === 0 ? (
                                <p className="text-xs cp-text-muted">You have not muted any accounts.</p>
                            ) : (
                                <div className="divide-y rounded-[10px] border" style={{ borderColor: 'var(--cp-border)' }}>
                                    {mutedUsers.map((m) => (
                                        <div key={m.public_id} className="flex items-center justify-between p-3 text-sm">
                                            <div>
                                                <p className="font-medium">{m.display_name}</p>
                                                <p className="text-xs cp-text-muted">@{m.username}</p>
                                            </div>
                                            <Button
                                                variant="secondary"
                                                onClick={() => router.delete(`/users/${m.public_id}/mute`)}
                                            >
                                                Unmute
                                            </Button>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>
                </section>

                <section className="cp-glass-panel p-6 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            <ShieldCheck className="h-5 w-5" style={{ color: 'var(--cp-link)' }} />
                            <h2 className="cp-display text-2xl">Two-Factor &amp; Step-Up Authentication</h2>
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
                            <h2 className="cp-display text-xl">Connected Devices &amp; Active Sessions</h2>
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

                <section className="cp-card p-6 space-y-3">
                    <div className="flex items-center gap-2">
                        <Download className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                        <h2 className="cp-display text-xl">Personal Data Export (GDPR Archive)</h2>
                    </div>
                    <p className="text-sm cp-text-muted">
                        Download a complete machine-readable JSON copy of your profile, creator settings, posts, subscriptions, orders, devices, referrals, and support tickets.
                    </p>
                    <div>
                        <a
                            href="/settings/data-export"
                            className="cp-btn-secondary inline-flex min-h-[40px] items-center gap-2 rounded-[10px] px-4 text-sm font-semibold"
                        >
                            <Download className="h-4 w-4" />
                            <span>Download Personal Data (.json)</span>
                        </a>
                    </div>
                </section>

                <section className="cp-card p-6 space-y-4" style={{ borderColor: 'var(--cp-error)' }}>
                    <div className="flex items-center gap-2">
                        <Trash2 className="h-5 w-5" style={{ color: 'var(--cp-error)' }} />
                        <h2 className="cp-display text-xl">Account Deletion</h2>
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
