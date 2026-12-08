import React from 'react';
import { useForm } from '@inertiajs/react';
import { LifeBuoy } from 'lucide-react';
import { WorkspaceLayout } from '@/layouts/WorkspaceLayout';
import { StatusChip } from '@/components/ui/FormField';

export default function Support({
    tickets,
}: {
    tickets: Array<{ public_id: string; category: string; subject: string; status: string; priority: string }>;
}) {
    const form = useForm({ category: 'billing', subject: '', body: '' });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/support-center/tickets', { onSuccess: () => form.reset('subject', 'body') });
    };

    return (
        <WorkspaceLayout title="Help & Support">
            <section className="cp-card p-5 space-y-3">
                <div className="flex items-center gap-2">
                    <LifeBuoy className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                    <h2 className="text-base font-semibold">Open a Support Ticket</h2>
                </div>
                <form onSubmit={submit} className="space-y-3">
                    <div className="grid gap-3 md:grid-cols-3">
                        <select
                            value={form.data.category}
                            onChange={(e) => form.setData('category', e.target.value)}
                            className="cp-input text-sm"
                        >
                            <option value="billing">Billing & Subscriptions</option>
                            <option value="messaging_refund">Paid Message Refund</option>
                            <option value="account">Account Access</option>
                            <option value="safety">Safety & Abuse</option>
                            <option value="technical">Technical Issue</option>
                            <option value="other">Other</option>
                        </select>
                        <input
                            type="text"
                            value={form.data.subject}
                            onChange={(e) => form.setData('subject', e.target.value)}
                            placeholder="Brief subject..."
                            className="cp-input md:col-span-2 text-sm"
                            required
                        />
                    </div>
                    <textarea
                        rows={4}
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                        placeholder="Describe how we can help..."
                        className="cp-input w-full text-sm"
                        required
                    />
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="cp-btn-primary rounded-[10px] px-4 py-2 text-sm font-medium"
                    >
                        Submit Ticket
                    </button>
                </form>
            </section>

            <section className="cp-card p-4 space-y-2">
                <h3 className="text-sm font-semibold">Your Support Tickets ({tickets.length})</h3>
                {tickets.length === 0 ? (
                    <p className="text-xs cp-text-muted">No support tickets submitted yet.</p>
                ) : (
                    tickets.map((t) => (
                        <div
                            key={t.public_id}
                            className="flex items-center justify-between border-b py-2.5 text-sm"
                            style={{ borderColor: 'var(--cp-border)' }}
                        >
                            <div>
                                <p className="font-medium">{t.subject}</p>
                                <p className="text-xs cp-text-muted">{t.category}</p>
                            </div>
                            <StatusChip label={t.status} tone={t.status === 'resolved' ? 'success' : 'primary'} />
                        </div>
                    ))
                )}
            </section>
        </WorkspaceLayout>
    );
}
