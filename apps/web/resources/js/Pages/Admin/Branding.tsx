import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { CheckCircle2, Eye, History, RotateCcw, Smartphone } from 'lucide-react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { FormField, StatusChip } from '@/components/ui/FormField';
import type { BrandingConfig } from '@/types/platform';

interface BrandHistoryRow {
    public_id: string;
    version: number;
    status: string;
    app_name: string;
    primary_hex: string;
    change_note: string | null;
    rollback_from_version: number | null;
    published_at: string | null;
}

interface NativeBoundaryItem {
    field: string;
    badge: string;
}

export default function Branding({
    activeConfig,
    history,
    nativeBoundaryFields,
}: {
    activeConfig: BrandingConfig;
    history: BrandHistoryRow[];
    nativeBoundaryFields: NativeBoundaryItem[];
}) {
    const form = useForm({
        app_name: activeConfig.app_name,
        default_page_title: activeConfig.default_page_title,
        meta_description: activeConfig.meta_description,
        primary_hex: activeConfig.primary_hex,
        support_email: activeConfig.support_email,
        support_url: activeConfig.support_url,
        footer_text: activeConfig.footer_text,
        logo_light_path: activeConfig.logo_light_url ?? '',
        logo_dark_path: activeConfig.logo_dark_url ?? '',
        square_mark_path: activeConfig.square_mark_url ?? '',
        favicon_path: activeConfig.favicon_url ?? '',
        change_note: '',
        expected_version: activeConfig.version,
    });

    const [uploadingSlot, setUploadingSlot] = useState<string | null>(null);

    const uploadBrandAsset = async (
        slot: 'logo_light_path' | 'logo_dark_path' | 'square_mark_path' | 'favicon_path',
        file: File,
    ) => {
        setUploadingSlot(slot);
        try {
            const fd = new FormData();
            fd.append('slot', slot);
            fd.append('file', file);
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
            const res = await fetch('/admin/branding/upload-asset', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                body: fd,
            });
            const data = await res.json();
            if (res.ok && data.path) {
                form.setData(slot, data.path);
            }
        } finally {
            setUploadingSlot(null);
        }
    };

    const [previewResult, setPreviewResult] = useState<{
        valid: boolean;
        message?: string;
        contrast?: BrandingConfig['contrast_report'];
        sampleTokens?: { primary: string; on_primary: string; primary_subtle: string; link: string };
    } | null>(null);

    const [rollbackVersion, setRollbackVersion] = useState<number | null>(null);
    const [rollbackReason, setRollbackReason] = useState('');

    const runPreview = async () => {
        try {
            const csrf = document.cookie
                .split('; ')
                .find((row) => row.startsWith('XSRF-TOKEN='))
                ?.split('=')[1];
            const res = await fetch('/admin/branding/preview', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    ...(csrf ? { 'X-XSRF-TOKEN': decodeURIComponent(csrf) } : {}),
                },
                body: JSON.stringify({
                    primary_hex: form.data.primary_hex,
                    app_name: form.data.app_name,
                }),
            });
            const json = await res.json();
            if (!res.ok) {
                setPreviewResult({ valid: false, message: json.message ?? 'Contrast check failed.' });
                return;
            }
            setPreviewResult({
                valid: true,
                contrast: json.preview.contrast_report,
                sampleTokens: json.preview.light_tokens,
            });
        } catch {
            setPreviewResult({ valid: false, message: 'Unable to validate preview.' });
        }
    };

    const submitRollback = (e: React.FormEvent) => {
        e.preventDefault();
        if (rollbackVersion === null) return;
        router.post(
            `/admin/branding/rollback/${rollbackVersion}`,
            { reason: rollbackReason },
            {
                onSuccess: () => {
                    setRollbackVersion(null);
                    setRollbackReason('');
                },
            }
        );
    };

    return (
        <AdminLayout title="Dynamic Branding & Global Primary Color">
            <div className="grid gap-6 lg:grid-cols-3">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/admin/branding/publish');
                    }}
                    className="cp-card p-6 space-y-5 lg:col-span-2"
                >
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b pb-4">
                        <div>
                            <h2 className="text-lg font-bold">Brand Identity & Semantic Accent</h2>
                            <p className="text-xs cp-text-muted">
                                Affected channels: Public SSR Web, Fan/Creator Web, Admin Console, Branded Emails, and Flutter Mobile (&lt;= 60s online propagation).
                            </p>
                        </div>
                        <StatusChip label={`Live v${activeConfig.version}`} tone="success" />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="app_name"
                            label="Website & in-app display name"
                            required
                            helpText="2-80 characters."
                            error={form.errors.app_name}
                        >
                            <input
                                id="app_name"
                                type="text"
                                value={form.data.app_name}
                                onChange={(e) => form.setData('app_name', e.target.value)}
                                className="cp-input"
                            />
                        </FormField>

                        <FormField
                            id="primary_hex"
                            label="Global primary accent (6-digit Hex)"
                            required
                            helpText="WCAG AA checked (>= 4.5:1 button text, >= 3.0:1 surface boundary)."
                            error={form.errors.primary_hex}
                        >
                            <div className="flex items-center gap-2">
                                <input
                                    aria-label="Color picker"
                                    type="color"
                                    value={
                                        /^#[0-9A-Fa-f]{6}$/.test(form.data.primary_hex)
                                            ? form.data.primary_hex
                                            : activeConfig.primary_hex
                                    }
                                    onChange={(e) => form.setData('primary_hex', e.target.value.toUpperCase())}
                                    className="h-11 w-14 cursor-pointer rounded-[10px] border p-1"
                                />
                                <input
                                    id="primary_hex"
                                    type="text"
                                    maxLength={7}
                                    value={form.data.primary_hex}
                                    onChange={(e) => form.setData('primary_hex', e.target.value.toUpperCase())}
                                    className="cp-input font-mono"
                                />
                            </div>
                        </FormField>
                    </div>

                    <FormField
                        id="default_page_title"
                        label="Default SEO page title fallback"
                        required
                        helpText="Used only as fallback; public profiles & posts generate contextual metadata."
                        error={form.errors.default_page_title}
                    >
                        <input
                            id="default_page_title"
                            type="text"
                            value={form.data.default_page_title}
                            onChange={(e) => form.setData('default_page_title', e.target.value)}
                            className="cp-input"
                        />
                    </FormField>

                    <FormField
                        id="meta_description"
                        label="Default SEO meta description"
                        required
                        helpText="10-300 characters."
                        error={form.errors.meta_description}
                    >
                        <textarea
                            id="meta_description"
                            rows={2}
                            value={form.data.meta_description}
                            onChange={(e) => form.setData('meta_description', e.target.value)}
                            className="cp-input"
                        />
                    </FormField>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField id="support_email" label="Support contact email" required error={form.errors.support_email}>
                            <input
                                id="support_email"
                                type="email"
                                value={form.data.support_email}
                                onChange={(e) => form.setData('support_email', e.target.value)}
                                className="cp-input"
                            />
                        </FormField>
                        <FormField id="support_url" label="Support URL / path" required error={form.errors.support_url}>
                            <input
                                id="support_url"
                                type="text"
                                value={form.data.support_url}
                                onChange={(e) => form.setData('support_url', e.target.value)}
                                className="cp-input"
                            />
                        </FormField>
                    </div>

                    <FormField id="footer_text" label="Footer legal line" required error={form.errors.footer_text}>
                        <input
                            id="footer_text"
                            type="text"
                            value={form.data.footer_text}
                            onChange={(e) => form.setData('footer_text', e.target.value)}
                            className="cp-input"
                        />
                    </FormField>

                    <div
                        className="grid gap-4 sm:grid-cols-2 rounded-[12px] border p-4"
                        style={{ borderColor: 'var(--cp-border)' }}
                    >
                        {(
                            [
                                ['logo_light_path', 'Light Mode Logo'],
                                ['logo_dark_path', 'Dark Mode Logo'],
                                ['square_mark_path', 'Square Brand Mark'],
                                ['favicon_path', 'Browser Favicon'],
                            ] as const
                        ).map(([slot, label]) => (
                            <FormField key={slot} id={`brand_${slot}`} label={label}>
                                <div className="space-y-1.5">
                                    <input
                                        type="text"
                                        value={form.data[slot]}
                                        onChange={(e) => form.setData(slot, e.target.value)}
                                        placeholder="/brand-assets/..."
                                        className="cp-input text-xs font-mono"
                                    />
                                    <input
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp,image/svg+xml,.ico"
                                        disabled={uploadingSlot === slot}
                                        onChange={(e) => {
                                            const f = e.target.files?.[0];
                                            if (f) void uploadBrandAsset(slot, f);
                                        }}
                                        className="cp-input text-xs"
                                    />
                                </div>
                            </FormField>
                        ))}
                    </div>

                    <FormField
                        id="change_note"
                        label="Publication audit note"
                        helpText="Recorded in version history and audit logs."
                        error={form.errors.change_note ?? form.errors.expected_version}
                    >
                        <input
                            id="change_note"
                            type="text"
                            placeholder="e.g. Updated seasonal brand accent"
                            value={form.data.change_note}
                            onChange={(e) => form.setData('change_note', e.target.value)}
                            className="cp-input"
                        />
                    </FormField>

                    <div className="flex flex-wrap items-center gap-3 pt-2">
                        <Button type="button" variant="secondary" onClick={runPreview}>
                            <Eye className="h-4 w-4 inline mr-1.5" />
                            Validate & Preview Contrast
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            loading={form.processing}
                            onClick={() => form.post('/admin/branding/draft')}
                        >
                            Save Draft
                        </Button>
                        <Button type="submit" loading={form.processing}>
                            Publish Atomically
                        </Button>
                    </div>
                </form>

                <div className="space-y-6">
                    <section className="cp-card p-5 space-y-4">
                        <h3 className="text-base font-bold">Cross-Surface Token Preview</h3>
                        {previewResult && !previewResult.valid && (
                            <div
                                role="alert"
                                className="rounded-[12px] border p-3 text-xs font-medium"
                                style={{ borderColor: 'var(--cp-error)', color: 'var(--cp-error)' }}
                            >
                                {previewResult.message}
                            </div>
                        )}

                        <div className="rounded-[12px] border p-4 space-y-3">
                            <div className="flex items-center justify-between text-xs cp-text-muted">
                                <span className="inline-flex items-center gap-1">
                                    <Smartphone className="h-3.5 w-3.5" />
                                    <span>Web + Flutter Sample</span>
                                </span>
                                <span>{form.data.app_name}</span>
                            </div>
                            <button
                                type="button"
                                className="w-full min-h-[42px] rounded-[10px] text-sm font-semibold"
                                style={{
                                    backgroundColor: previewResult?.sampleTokens?.primary ?? 'var(--cp-primary)',
                                    color: previewResult?.sampleTokens?.on_primary ?? 'var(--cp-on-primary)',
                                }}
                            >
                                Subscribe Monthly
                            </button>
                            <div
                                className="rounded-[10px] px-3 py-2 text-xs font-medium"
                                style={{
                                    backgroundColor:
                                        previewResult?.sampleTokens?.primary_subtle ?? 'var(--cp-primary-subtle)',
                                    color: previewResult?.sampleTokens?.link ?? 'var(--cp-link)',
                                }}
                            >
                                Subscriber-only post badge sample
                            </div>
                        </div>

                        {(previewResult?.contrast ?? activeConfig.contrast_report) && (
                            <div className="text-xs space-y-1 cp-text-muted">
                                <p className="font-semibold inline-flex items-center gap-1" style={{ color: 'var(--cp-success)' }}>
                                    <CheckCircle2 className="h-3.5 w-3.5" />
                                    <span>WCAG 2.2 AA Contrast Verified</span>
                                </p>
                                <p>
                                    Button label ratio:{' '}
                                    {(previewResult?.contrast ?? activeConfig.contrast_report)?.light_on_primary_ratio}:1
                                </p>
                                <p>
                                    Light surface boundary:{' '}
                                    {(previewResult?.contrast ?? activeConfig.contrast_report)?.light_surface_boundary_ratio}:1
                                </p>
                            </div>
                        )}
                    </section>

                    <section className="cp-card p-5 space-y-3">
                        <h3 className="text-sm font-bold">Native OS Asset Boundaries</h3>
                        <p className="text-xs cp-text-muted">
                            In-app splash and every Flutter/Web screen update remotely. OS-level binary metadata below cannot be altered without a store release:
                        </p>
                        <ul className="space-y-2 text-xs">
                            {nativeBoundaryFields.map((item) => (
                                <li key={item.field} className="flex items-center justify-between border-b pb-2">
                                    <span>{item.field}</span>
                                    <StatusChip label={item.badge} tone="warning" />
                                </li>
                            ))}
                        </ul>
                    </section>
                </div>
            </div>

            <section className="cp-card p-6 space-y-4">
                <div className="flex items-center gap-2">
                    <History className="h-5 w-5" style={{ color: 'var(--cp-link)' }} />
                    <h2 className="text-lg font-bold">Configuration Version History & Atomic Rollback</h2>
                </div>

                {rollbackVersion !== null && (
                    <form onSubmit={submitRollback} className="rounded-[12px] border p-4 space-y-3">
                        <FormField
                            id="rollback_reason"
                            label={`Rollback reason (restoring v${rollbackVersion})`}
                            required
                        >
                            <input
                                id="rollback_reason"
                                type="text"
                                required
                                value={rollbackReason}
                                onChange={(e) => setRollbackReason(e.target.value)}
                                placeholder="Why are you rolling back to this prior configuration?"
                                className="cp-input"
                            />
                        </FormField>
                        <div className="flex gap-2">
                            <Button type="submit">Confirm Rollback</Button>
                            <Button variant="secondary" onClick={() => setRollbackVersion(null)}>
                                Cancel
                            </Button>
                        </div>
                    </form>
                )}

                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b text-xs uppercase cp-text-muted">
                            <tr>
                                <th className="px-3 py-2">Version</th>
                                <th className="px-3 py-2">Status</th>
                                <th className="px-3 py-2">Identity & Primary Hex</th>
                                <th className="px-3 py-2">Note</th>
                                <th className="px-3 py-2 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {history.map((item) => (
                                <tr key={item.public_id}>
                                    <td className="px-3 py-2.5 font-mono font-semibold">v{item.version}</td>
                                    <td className="px-3 py-2.5">
                                        <StatusChip
                                            label={item.status}
                                            tone={
                                                item.status === 'published'
                                                    ? 'success'
                                                    : item.status === 'draft'
                                                      ? 'warning'
                                                      : 'neutral'
                                            }
                                        />
                                    </td>
                                    <td className="px-3 py-2.5">
                                        <span className="inline-flex items-center gap-2">
                                            <span
                                                className="inline-block h-4 w-4 rounded border"
                                                style={{ backgroundColor: item.primary_hex }}
                                            />
                                            <span className="font-medium">{item.app_name}</span>
                                            <code className="text-xs cp-text-muted">{item.primary_hex}</code>
                                        </span>
                                    </td>
                                    <td className="px-3 py-2.5 text-xs cp-text-muted">
                                        {item.change_note ?? '—'}
                                    </td>
                                    <td className="px-3 py-2.5 text-right">
                                        {item.status !== 'published' && (
                                            <button
                                                type="button"
                                                onClick={() => setRollbackVersion(item.version)}
                                                className="inline-flex items-center gap-1 text-xs font-semibold cp-link"
                                            >
                                                <RotateCcw className="h-3.5 w-3.5" />
                                                <span>Roll back</span>
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>
        </AdminLayout>
    );
}
