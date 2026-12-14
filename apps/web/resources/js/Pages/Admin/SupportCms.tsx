import React from 'react';
import { router, useForm } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { StatusChip } from '@/components/ui/FormField';

interface EmailTemplateRow {
    template_key: string;
    subject: string;
    body_html: string;
    body_text: string;
    preview_subject: string;
    preview_html: string;
}

export default function AdminSupportCms({
    tickets,
    cmsPages,
    emailTemplates = [],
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
    emailTemplates?: EmailTemplateRow[];
}) {
    const firstPage = cmsPages[0] ?? { slug: 'terms', title: 'Terms of Service', body_markdown: '', version: 1 };
    const cmsForm = useForm({
        slug: firstPage.slug,
        title: firstPage.title,
        body_markdown: firstPage.body_markdown,
        reason: '',
    });

    const firstTpl = emailTemplates[0] ?? {
        template_key: 'welcome_fan',
        subject: '',
        body_html: '',
        body_text: '',
        preview_subject: '',
        preview_html: '',
    };
    const emailForm = useForm({
        template_key: firstTpl.template_key,
        subject: firstTpl.subject,
        body_html: firstTpl.body_html,
        body_text: firstTpl.body_text,
        reason: '',
    });

    const activeEmailPreview = emailTemplates.find((t) => t.template_key === emailForm.data.template_key) ?? firstTpl;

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

    const selectEmailTemplate = (key: string) => {
        const found = emailTemplates.find((t) => t.template_key === key);
        if (found) {
            emailForm.setData({
                template_key: found.template_key,
                subject: found.subject,
                body_html: found.body_html,
                body_text: found.body_text,
                reason: '',
            });
        }
    };

    const [activeTicketId, setActiveTicketId] = React.useState<string | null>(null);
    const [ticketReplyBody, setTicketReplyBody] = React.useState('');
    const [ticketStatus, setTicketStatus] = React.useState<'open' | 'in_progress' | 'resolved' | 'closed'>('in_progress');
    const [ticketInternalNote, setTicketInternalNote] = React.useState(false);
    const [testRecipient, setTestRecipient] = React.useState('');

    const submitTicketUpdate = (e: React.FormEvent, publicId: string) => {
        e.preventDefault();
        router.post(
            `/admin/support-cms/tickets/${publicId}`,
            {
                status: ticketStatus,
                reply_body: ticketReplyBody.trim() || null,
                is_internal_note: ticketInternalNote,
            },
            {
                onSuccess: () => {
                    setActiveTicketId(null);
                    setTicketReplyBody('');
                    setTicketInternalNote(false);
                },
            },
        );
    };

    const sendTestEmail = () => {
        router.post(`/admin/support-cms/email-templates/${emailForm.data.template_key}/test`, {
            recipient_email: testRecipient.trim() || null,
        });
    };

    const publishCms = (e: React.FormEvent) => {
        e.preventDefault();
        cmsForm.post('/admin/support-cms/cms', {
            onSuccess: () => cmsForm.setData('reason', ''),
        });
    };

    const saveEmailTemplate = (e: React.FormEvent) => {
        e.preventDefault();
        emailForm.post(`/admin/support-cms/email-templates/${emailForm.data.template_key}`, {
            onSuccess: () => emailForm.setData('reason', ''),
        });
    };

    return (
        <AdminLayout title="Support Queue, CMS & Branded Emails">
            <section className="cp-card p-5 space-y-3">
                <h2 className="text-base font-semibold">Support Tickets ({tickets.length})</h2>
                {tickets.length === 0 ? (
                    <p className="text-xs cp-text-muted">Support queue is clear.</p>
                ) : (
                    tickets.map((t) => (
                        <div
                            key={t.public_id}
                            className="space-y-3 border-b py-3 text-sm"
                            style={{ borderColor: 'var(--cp-border)' }}
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p className="font-medium">{t.subject}</p>
                                    <p className="text-xs cp-text-muted">
                                        @{t.username} • {t.category} • priority: {t.priority}
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    <StatusChip label={t.status} tone={t.status === 'resolved' ? 'success' : 'primary'} />
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setActiveTicketId(activeTicketId === t.public_id ? null : t.public_id);
                                            setTicketStatus((t.status as 'open' | 'in_progress' | 'resolved' | 'closed') || 'in_progress');
                                        }}
                                        className="cp-btn-secondary rounded-[8px] px-3 py-1 text-xs font-medium"
                                    >
                                        {activeTicketId === t.public_id ? 'Close' : 'Manage / Reply'}
                                    </button>
                                </div>
                            </div>
                            {activeTicketId === t.public_id && (
                                <form
                                    onSubmit={(e) => submitTicketUpdate(e, t.public_id)}
                                    className="rounded-[10px] border p-3 space-y-2.5 text-xs"
                                    style={{ borderColor: 'var(--cp-border)' }}
                                >
                                    <div className="flex flex-wrap items-center gap-3">
                                        <select
                                            value={ticketStatus}
                                            onChange={(e) =>
                                                setTicketStatus(e.target.value as 'open' | 'in_progress' | 'resolved' | 'closed')
                                            }
                                            className="cp-input py-1 text-xs w-40"
                                        >
                                            <option value="open">Open</option>
                                            <option value="in_progress">In Progress</option>
                                            <option value="resolved">Resolved</option>
                                            <option value="closed">Closed</option>
                                        </select>
                                        <label className="inline-flex items-center gap-1.5 cursor-pointer font-medium">
                                            <input
                                                type="checkbox"
                                                checked={ticketInternalNote}
                                                onChange={(e) => setTicketInternalNote(e.target.checked)}
                                            />
                                            <span>Staff-only internal note (hidden from user)</span>
                                        </label>
                                    </div>
                                    <textarea
                                        rows={2}
                                        value={ticketReplyBody}
                                        onChange={(e) => setTicketReplyBody(e.target.value)}
                                        placeholder={
                                            ticketInternalNote
                                                ? 'Write internal staff escalation note...'
                                                : 'Write reply visible to user...'
                                        }
                                        className="cp-input w-full text-xs"
                                    />
                                    <button
                                        type="submit"
                                        className="cp-btn-primary rounded-[8px] px-3 py-1.5 text-xs font-semibold"
                                    >
                                        Save Ticket Update
                                    </button>
                                </form>
                            )}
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

            {/* Branded Email Template Editor & Escaped Preview */}
            {emailTemplates.length > 0 && (
                <section className="cp-card p-5 space-y-4">
                    <div>
                        <h2 className="text-base font-semibold">Branded Transactional Email Templates</h2>
                        <p className="text-xs cp-text-muted">
                            Dynamic placeholders (<code>{'{{app_name}}'}</code>, <code>{'{{primary_color}}'}</code>,{' '}
                            <code>{'{{display_name}}'}</code>) are HTML-escaped on render to prevent XSS.
                        </p>
                    </div>
                    <form onSubmit={saveEmailTemplate} className="space-y-3">
                        <div className="grid gap-3 md:grid-cols-2">
                            <select
                                value={emailForm.data.template_key}
                                onChange={(e) => selectEmailTemplate(e.target.value)}
                                className="cp-input text-sm"
                            >
                                {emailTemplates.map((tpl) => (
                                    <option key={tpl.template_key} value={tpl.template_key}>
                                        {tpl.template_key}
                                    </option>
                                ))}
                            </select>
                            <input
                                type="text"
                                value={emailForm.data.subject}
                                onChange={(e) => emailForm.setData('subject', e.target.value)}
                                placeholder="Email subject..."
                                className="cp-input text-sm"
                                required
                            />
                        </div>
                        <textarea
                            rows={4}
                            value={emailForm.data.body_html}
                            onChange={(e) => emailForm.setData('body_html', e.target.value)}
                            placeholder="HTML body..."
                            className="cp-input w-full text-xs font-mono"
                            required
                        />
                        <textarea
                            rows={2}
                            value={emailForm.data.body_text}
                            onChange={(e) => emailForm.setData('body_text', e.target.value)}
                            placeholder="Plaintext fallback..."
                            className="cp-input w-full text-xs font-mono"
                            required
                        />
                        <input
                            type="text"
                            value={emailForm.data.reason}
                            onChange={(e) => emailForm.setData('reason', e.target.value)}
                            placeholder="Audit reason for template update..."
                            className="cp-input w-full text-sm"
                            required
                        />
                        <div className="flex flex-wrap items-center gap-2">
                            <button
                                type="submit"
                                disabled={emailForm.processing}
                                className="cp-btn-primary rounded-[10px] px-4 py-2 text-sm font-medium"
                            >
                                Save Email Template
                            </button>
                            <input
                                type="email"
                                value={testRecipient}
                                onChange={(e) => setTestRecipient(e.target.value)}
                                placeholder="Test email recipient (defaults to you)"
                                className="cp-input text-xs w-64"
                            />
                            <button
                                type="button"
                                onClick={sendTestEmail}
                                className="cp-btn-secondary rounded-[10px] px-4 py-2 text-xs font-semibold"
                            >
                                Send Test Email
                            </button>
                        </div>
                    </form>

                    <div className="rounded-[12px] border p-4 space-y-2" style={{ borderColor: 'var(--cp-border)' }}>
                        <p className="text-xs font-semibold cp-text-muted">
                            Live Escaped Preview — Subject: {activeEmailPreview.preview_subject}
                        </p>
                        <div
                            className="rounded-[8px] border p-3 text-sm"
                            style={{ borderColor: 'var(--cp-border)' }}
                            dangerouslySetInnerHTML={{ __html: activeEmailPreview.preview_html }}
                        />
                    </div>
                </section>
            )}
        </AdminLayout>
    );
}
