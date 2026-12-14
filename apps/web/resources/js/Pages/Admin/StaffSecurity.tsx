import React, { useState } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { FormField, StatusChip } from '@/components/ui/FormField';
import type { SharedPageProps } from '@/types/platform';

interface StaffRow {
    public_id: string;
    display_name: string;
    username: string;
    email: string;
    is_owner_admin: boolean;
    mfa_enabled: boolean;
    capabilities: string[];
}

export default function StaffSecurity({
    staffMembers,
    availableCapabilities,
}: {
    staffMembers: StaffRow[];
    availableCapabilities: string[];
}) {
    const { auth } = usePage<SharedPageProps>().props;
    const [editing, setEditing] = useState<StaffRow | null>(null);
    const form = useForm<{ capabilities: string[]; reason: string }>({
        capabilities: [],
        reason: '',
    });

    const toggleCap = (cap: string) => {
        const has = form.data.capabilities.includes(cap);
        form.setData(
            'capabilities',
            has
                ? form.data.capabilities.filter((c) => c !== cap)
                : [...form.data.capabilities, cap]
        );
    };

    return (
        <AdminLayout title="Staff Capabilities & Access Security">
            <div className="space-y-6">
                <div className="cp-card p-5 text-sm space-y-1">
                    <p className="font-semibold">Deny-by-default RBAC & Step-Up Enforcement</p>
                    <p className="text-xs cp-text-muted">
                        Staff capabilities are isolated from public roles. Modifying staff permissions requires an active Owner Admin with verified Step-Up reauthentication. The last owner-level admin cannot be deleted or suspended.
                    </p>
                </div>

                <div className="cp-card overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b text-xs uppercase cp-text-muted">
                            <tr>
                                <th className="px-4 py-3">Staff Member</th>
                                <th className="px-4 py-3">MFA</th>
                                <th className="px-4 py-3">Capabilities</th>
                                <th className="px-4 py-3 text-right">Manage</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {staffMembers.map((staff) => (
                                <tr key={staff.public_id}>
                                    <td className="px-4 py-3">
                                        <p className="font-semibold">{staff.display_name}</p>
                                        <p className="text-xs cp-text-muted">
                                            @{staff.username} • {staff.email}
                                        </p>
                                    </td>
                                    <td className="px-4 py-3">
                                        <StatusChip
                                            label={staff.mfa_enabled ? 'Active' : 'Required'}
                                            tone={staff.mfa_enabled ? 'success' : 'warning'}
                                        />
                                    </td>
                                    <td className="px-4 py-3">
                                        {staff.is_owner_admin ? (
                                            <StatusChip label="Owner (All Capabilities)" tone="primary" />
                                        ) : (
                                            <div className="flex flex-wrap gap-1.5">
                                                {staff.capabilities.map((c) => (
                                                    <span
                                                        key={c}
                                                        className="rounded px-2 py-0.5 text-xs font-mono border"
                                                    >
                                                        {c}
                                                    </span>
                                                ))}
                                            </div>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {!staff.is_owner_admin && auth.user?.is_owner_admin && (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setEditing(staff);
                                                    form.setData({
                                                        capabilities: staff.capabilities,
                                                        reason: '',
                                                    });
                                                }}
                                                className="text-xs font-semibold cp-link"
                                            >
                                                Edit Permissions
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {editing && (
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(`/admin/staff-security/${editing.public_id}/permissions`, {
                                onSuccess: () => setEditing(null),
                            });
                        }}
                        className="cp-card p-6 space-y-4"
                    >
                        <h2 className="text-base font-bold">
                            Edit Capabilities for @{editing.username}
                        </h2>
                        <div className="grid gap-3 sm:grid-cols-3">
                            {availableCapabilities.map((cap) => (
                                <label key={cap} className="flex items-center gap-2 text-sm cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={form.data.capabilities.includes(cap)}
                                        onChange={() => toggleCap(cap)}
                                        className="h-4 w-4"
                                    />
                                    <span className="font-mono text-xs">{cap}</span>
                                </label>
                            ))}
                        </div>
                        <FormField id="perm_reason" label="Audit reason" required error={form.errors.reason}>
                            <input
                                id="perm_reason"
                                type="text"
                                required
                                value={form.data.reason}
                                onChange={(e) => form.setData('reason', e.target.value)}
                                className="cp-input"
                            />
                        </FormField>
                        <div className="flex gap-2">
                            <Button
                                type="submit"
                                loading={form.processing}
                                disabled={!auth.user?.step_up_active}
                                disabledReason="Click Verify Step-Up in the top bar before editing staff permissions."
                            >
                                Save Capabilities
                            </Button>
                            <Button variant="secondary" onClick={() => setEditing(null)}>
                                Cancel
                            </Button>
                        </div>
                    </form>
                )}

                {auth.user?.is_owner_admin && (
                    <PromoteStaffForm
                        availableCapabilities={availableCapabilities}
                        stepUpActive={Boolean(auth.user?.step_up_active)}
                    />
                )}
            </div>
        </AdminLayout>
    );
}

function PromoteStaffForm({
    availableCapabilities,
    stepUpActive,
}: {
    availableCapabilities: string[];
    stepUpActive: boolean;
}) {
    const promoteForm = useForm({
        identifier: '',
        capabilities: ['moderation'] as string[],
        reason: '',
    });

    const toggle = (cap: string) => {
        const has = promoteForm.data.capabilities.includes(cap);
        promoteForm.setData(
            'capabilities',
            has ? promoteForm.data.capabilities.filter((c) => c !== cap) : [...promoteForm.data.capabilities, cap],
        );
    };

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                promoteForm.post('/admin/staff-security/promote', {
                    onSuccess: () => promoteForm.reset('identifier', 'reason'),
                });
            }}
            className="cp-card p-6 space-y-4"
        >
            <div>
                <h2 className="text-base font-bold">Promote User to Sub-Admin (Owner Only + Step-Up)</h2>
                <p className="text-xs cp-text-muted">
                    Grant least-privilege staff capabilities to an existing account by email or @username.
                </p>
            </div>
            <FormField id="promote_id" label="User email or username" required error={promoteForm.errors.identifier}>
                <input
                    id="promote_id"
                    type="text"
                    required
                    value={promoteForm.data.identifier}
                    onChange={(e) => promoteForm.setData('identifier', e.target.value)}
                    placeholder="e.g. moderator@example.com or @username"
                    className="cp-input"
                />
            </FormField>
            <div className="grid gap-3 sm:grid-cols-3">
                {availableCapabilities.map((cap) => (
                    <label key={cap} className="flex items-center gap-2 text-sm cursor-pointer">
                        <input
                            type="checkbox"
                            checked={promoteForm.data.capabilities.includes(cap)}
                            onChange={() => toggle(cap)}
                            className="h-4 w-4"
                        />
                        <span className="font-mono text-xs">{cap}</span>
                    </label>
                ))}
            </div>
            <FormField id="promote_reason" label="Audit reason" required error={promoteForm.errors.reason}>
                <input
                    id="promote_reason"
                    type="text"
                    required
                    value={promoteForm.data.reason}
                    onChange={(e) => promoteForm.setData('reason', e.target.value)}
                    placeholder="Role assignment justification..."
                    className="cp-input"
                />
            </FormField>
            <Button
                type="submit"
                loading={promoteForm.processing}
                disabled={!stepUpActive}
                disabledReason="Click Verify Step-Up in the top bar first."
            >
                Promote to Staff Admin
            </Button>
        </form>
    );
}
