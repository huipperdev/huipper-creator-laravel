import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { FormField, StatusChip } from '@/components/ui/FormField';
import type { Paginated } from '@/types/platform';

interface AdminUserRow {
    public_id: string;
    display_name: string;
    username: string;
    email: string;
    primary_role: string;
    account_state: string;
    creator_review_state: string;
    is_staff_admin: boolean;
    is_owner_admin: boolean;
    mfa_enabled: boolean;
    restrictions: string[];
    created_at: string | null;
}

export default function Users({
    users,
    filters,
}: {
    users: Paginated<AdminUserRow>;
    filters: { q: string; state: string };
}) {
    const [q, setQ] = useState(filters.q);
    const [stateFilter, setStateFilter] = useState(filters.state);
    const [selectedUser, setSelectedUser] = useState<AdminUserRow | null>(null);
    const [modalAction, setModalAction] = useState<'restrict' | 'suspend' | 'reactivate' | 'notes'>('restrict');

    const actionForm = useForm({
        scope: 'publishing',
        duration_hours: '24',
        reason: '',
        notes: '',
    });

    const applyFilters = (e: React.FormEvent) => {
        e.preventDefault();
        router.get('/admin/users', { q, state: stateFilter }, { preserveState: true });
    };

    const submitGovernanceAction = (e: React.FormEvent) => {
        e.preventDefault();
        if (!selectedUser) return;
        const endpoint =
            modalAction === 'notes'
                ? `/admin/users/${selectedUser.public_id}/support-notes`
                : modalAction === 'restrict'
                  ? `/admin/users/${selectedUser.public_id}/restrict`
                  : modalAction === 'suspend'
                    ? `/admin/users/${selectedUser.public_id}/suspend`
                    : `/admin/users/${selectedUser.public_id}/reactivate`;

        actionForm.post(endpoint, {
            onSuccess: () => {
                setSelectedUser(null);
                actionForm.reset('reason', 'notes');
            },
        });
    };

    return (
        <AdminLayout title="Users & Account Governance">
            <div className="space-y-6">
                <form onSubmit={applyFilters} className="cp-card p-4 flex flex-wrap items-end gap-3">
                    <div className="flex-1 min-w-[220px]">
                        <FormField id="user_search" label="Search username, email, or name">
                            <input
                                id="user_search"
                                type="search"
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                placeholder="e.g. aria_creates"
                                className="cp-input"
                            />
                        </FormField>
                    </div>
                    <div className="w-48">
                        <FormField id="state_filter" label="Account state">
                            <select
                                id="state_filter"
                                value={stateFilter}
                                onChange={(e) => setStateFilter(e.target.value)}
                                className="cp-input"
                            >
                                <option value="">All states</option>
                                <option value="active">Active</option>
                                <option value="unverified">Unverified</option>
                                <option value="restricted">Restricted</option>
                                <option value="suspended">Suspended</option>
                                <option value="deletion_requested">Deletion requested</option>
                            </select>
                        </FormField>
                    </div>
                    <Button type="submit" variant="secondary">
                        Filter
                    </Button>
                </form>

                <div className="cp-card overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b text-xs uppercase cp-text-muted">
                            <tr>
                                <th className="px-4 py-3">Identity</th>
                                <th className="px-4 py-3">Role</th>
                                <th className="px-4 py-3">State & Restrictions</th>
                                <th className="px-4 py-3">MFA</th>
                                <th className="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {users.data.map((u) => (
                                <tr key={u.public_id}>
                                    <td className="px-4 py-3">
                                        <p className="font-semibold">{u.display_name}</p>
                                        <p className="text-xs cp-text-muted">
                                            @{u.username} • {u.email}
                                        </p>
                                    </td>
                                    <td className="px-4 py-3">
                                        <span>{u.primary_role}</span>
                                        {u.is_staff_admin && (
                                            <span className="ml-1.5 rounded px-1.5 py-0.5 text-[11px] cp-badge-primary">
                                                {u.is_owner_admin ? 'Owner Admin' : 'Staff'}
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 space-y-1">
                                        <StatusChip
                                            label={u.account_state}
                                            tone={
                                                u.account_state === 'active'
                                                    ? 'success'
                                                    : u.account_state === 'suspended'
                                                      ? 'error'
                                                      : 'warning'
                                            }
                                        />
                                        {u.restrictions.length > 0 && (
                                            <p className="text-xs cp-text-muted">
                                                Scopes: {u.restrictions.join(', ')}
                                            </p>
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        {u.mfa_enabled ? 'Yes' : 'No'}
                                    </td>
                                    <td className="px-4 py-3 text-right space-x-2">
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setSelectedUser(u);
                                                setModalAction('notes');
                                            }}
                                            className="text-xs font-semibold cp-text-muted hover:underline"
                                        >
                                            Notes
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setSelectedUser(u);
                                                setModalAction('restrict');
                                            }}
                                            className="text-xs font-semibold cp-link"
                                        >
                                            Restrict
                                        </button>
                                        {u.account_state !== 'suspended' ? (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setSelectedUser(u);
                                                    setModalAction('suspend');
                                                }}
                                                className="text-xs font-semibold"
                                                style={{ color: 'var(--cp-error)' }}
                                            >
                                                Suspend
                                            </button>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setSelectedUser(u);
                                                    setModalAction('reactivate');
                                                }}
                                                className="text-xs font-semibold"
                                                style={{ color: 'var(--cp-success)' }}
                                            >
                                                Reactivate
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {selectedUser && (
                    <form onSubmit={submitGovernanceAction} className="cp-card p-6 space-y-4">
                        <h2 className="text-base font-bold">
                            {modalAction === 'notes'
                                ? `Internal Admin Support Notes for @${selectedUser.username}`
                                : modalAction === 'restrict'
                                  ? `Impose Scoped Restriction on @${selectedUser.username}`
                                  : modalAction === 'suspend'
                                    ? `Suspend @${selectedUser.username} (Revokes Sessions Immediately)`
                                    : `Reactivate @${selectedUser.username}`}
                        </h2>

                        {modalAction === 'notes' && (
                            <FormField id="support_notes" label="Internal support / compliance notes" required error={actionForm.errors.notes}>
                                <textarea
                                    id="support_notes"
                                    rows={3}
                                    required
                                    value={actionForm.data.notes}
                                    onChange={(e) => actionForm.setData('notes', e.target.value)}
                                    placeholder="Staff-only context, verification history, or escalation details..."
                                    className="cp-input"
                                />
                            </FormField>
                        )}

                        {modalAction === 'restrict' && (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField id="scope" label="Restriction scope" required>
                                    <select
                                        id="scope"
                                        value={actionForm.data.scope}
                                        onChange={(e) => actionForm.setData('scope', e.target.value)}
                                        className="cp-input"
                                    >
                                        <option value="publishing">Publishing</option>
                                        <option value="messaging">Messaging</option>
                                        <option value="live">Live Streaming & Calls</option>
                                        <option value="purchases">Purchases</option>
                                        <option value="withdrawals">Payout Withdrawals</option>
                                    </select>
                                </FormField>
                                <FormField id="duration_hours" label="Duration (hours)">
                                    <input
                                        id="duration_hours"
                                        type="number"
                                        min={1}
                                        value={actionForm.data.duration_hours}
                                        onChange={(e) => actionForm.setData('duration_hours', e.target.value)}
                                        className="cp-input"
                                    />
                                </FormField>
                            </div>
                        )}

                        <FormField
                            id="gov_reason"
                            label="Mandatory audit reason"
                            required
                            error={actionForm.errors.reason}
                        >
                            <input
                                id="gov_reason"
                                type="text"
                                required
                                placeholder="Provide human-readable policy or support justification..."
                                value={actionForm.data.reason}
                                onChange={(e) => actionForm.setData('reason', e.target.value)}
                                className="cp-input"
                            />
                        </FormField>

                        <div className="flex items-center gap-3">
                            <Button
                                type="submit"
                                variant={modalAction === 'suspend' ? 'destructive' : 'primary'}
                                loading={actionForm.processing}
                            >
                                Confirm Action
                            </Button>
                            <Button variant="secondary" onClick={() => setSelectedUser(null)}>
                                Cancel
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </AdminLayout>
    );
}
