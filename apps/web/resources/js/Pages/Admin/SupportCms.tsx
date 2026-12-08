import React from 'react';
import { router, useForm } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { StatusChip } from '@/components/ui/FormField';

export default function AdminSupportCms({
    tickets,
    cmsPages,
}: {
    tickets: Array<{
        public_id: string;
        username: string;
        category: string;
        subject: string;
        status: string;
        priority: string;
    }>;
    cmsPages: Array<{
        public_id: string;
        slug: string;
        title: string;
        body_markdown: string;
        version: number;
    }>;
}) {
    const firstPage = cmsPages[0] ?? { slug: 'terms', title: 'Terms of Service', body_markdown: '', version: 1 };
    const cmsForm = useForm({
        slug: firstPage.slug,
        title: firstPage.title,
        body_markdown: firstPage.body_markdown,
        reason: '',
    });

    const selectSlug = (slug: string) => {
        const found = cmsPages.find((p) => p.slug === slug);
        if (found) {
            cmsForm.setData({
                slug: found.slug,
                title: found.title,
                body_markdown: found.body_markdown,
                reason: '',
            });
        }
    };

    const resolveTicket = (publicId: string) => {
        const replyBody = window.prompt('Optional reply to user (leave blank to just resolve):') ?? '';
        router.post(`/admin/support-cms/tickets/${publicId}`, {
            status: 'resolved',
            reply_body: replyBody || null,
        });
    };

    const publishCms = (e: React.FormEvent) => {
        e.preventDefault();
        cmsForm.post('/admin/support-cms/cms', {
            onSuccess: () => cmsForm.setData('reason', ''),
        });
    };

    return (
        <AdminLayout title="Support Queue & Versioned CMS">
            <section className="cp-card p-5 space-y-3">
                <h2 className="text-base font-semibold">Support Tickets ({tickets.length})</h2>
                {tickets.length === 0 ? (
                    <p className="text-xs cp-text-muted">Support queue is clear.</p>
                ) : (
                    tickets.map((t) => (
                        <div
                            key={t.public_id}
                            className="flex flex-wrap items-center justify-between gap-2 border-b py-2.5 text-sm"
                            style={{ borderColor: 'var(--cp-border)' }}
                        >
                            <div>
                                <p className="font-medium">{t.subject}</p>
                                <p className="text-xs cp-text-muted">
                                    @{t.username} • {t.category} • priority: {t.priority}
                                </p>
                            </div>
                            <div className="flex items-center gap-2">
                                <StatusChip label={t.status} tone={t.status === 'resolved' ? 'success' : 'primary'} />
                                {t.status !== 'resolved' && (
                                    <button
                                        type="button"
                                        onClick={() => resolveTicket(t.public_id)}
                                        className="cp-btn-secondary rounded-[8px] px-3 py-1 text-xs font-medium"
                                    >
                                        Reply & Resolve
                                    </button>
                                )}
                            </div>
                        </div>
                    ))
                )}
            </section>

            <section className="cp-card p-5 space-y-3">
                <h2 className="text-base font-semibold">Versioned Policy & CMS Editor</h2>
                <form onSubmit={publishCms} className="space-y-3">
                    <div className="grid gap-3 md:grid-cols-2">
                        <select
                            value={cmsForm.data.slug}
                            onChange={(e) => selectSlug(e.target.value)}
                            className="cp-input text-sm"
                        >
                            {cmsPages.map((p) => (
                                <option key={p.slug} value={p.slug}>
                                    /{p.slug} (v{p.version})
                                </option>
                            ))}
                        </select>
                        <input
                            type="text"
                            value={cmsForm.data.title}
                            onChange={(e) => cmsForm.setData('title', e.target.value)}
                            className="cp-input text-sm"
                            required
                        />
                    </div>
                    <textarea
                        rows={5}
                        value={cmsForm.data.body_markdown}
                        onChange={(e) => cmsForm.setData('body_markdown', e.target.value)}
                        className="cp-input w-full text-sm font-mono"
                        required
                    />
                    <input
                        type="text"
                        value={cmsForm.data.reason}
                        onChange={(e) => cmsForm.setData('reason', e.target.value)}
                        placeholder="Mandatory audit change reason..."
                        className="cp-input w-full text-sm"
                        required
                    />
                    <button
                        type="submit"
                        disabled={cmsForm.processing}
                        className="cp-btn-primary rounded-[10px] px-4 py-2 text-sm font-medium"
                    >
                        Publish Revision
                    </button>
                </form>
            </section>
        </AdminLayout>
    );
}
