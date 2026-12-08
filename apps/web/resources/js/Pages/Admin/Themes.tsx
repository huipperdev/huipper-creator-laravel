import React from 'react';
import { router, useForm } from '@inertiajs/react';
import { CheckCircle2, Palette, Plus, Trash2 } from 'lucide-react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { StatusChip } from '@/components/ui/FormField';

interface ThemeItem {
    public_id: string;
    slug: string;
    name: string;
    version: string;
    author: string;
    description: string | null;
    primary_hex: string;
    font_family: string;
    border_radius: string;
    layout_density: string;
    is_system: boolean;
    is_active: boolean;
}

export default function AdminThemes({
    themes,
    defaultPrimaryHex,
    activeBrandVersion,
}: {
    themes: ThemeItem[];
    defaultPrimaryHex: string;
    activeBrandVersion: number;
}) {
    const createForm = useForm({
        name: '',
        primary_hex: defaultPrimaryHex,
        font_family: 'Inter, system-ui, sans-serif',
        border_radius: '12px',
        layout_density: 'comfortable',
        description: '',
        reason: '',
    });

    const activateTheme = (theme: ThemeItem) => {
        const reason = window.prompt(
            `Mandatory audit reason to activate '${theme.name}' live across Web & Mobile:`
        );
        if (!reason || reason.trim().length < 5) return;
        router.post(`/admin/themes/${theme.public_id}/activate`, { reason });
    };

    const deleteTheme = (theme: ThemeItem) => {
        const reason = window.prompt(`Mandatory audit reason to delete custom theme '${theme.name}':`);
        if (!reason || reason.trim().length < 5) return;
        router.delete(`/admin/themes/${theme.public_id}`, { data: { reason } });
    };

    const submitCreate = (e: React.FormEvent) => {
        e.preventDefault();
        createForm.post('/admin/themes', {
            onSuccess: () => createForm.reset('name', 'description', 'reason'),
        });
    };

    return (
        <AdminLayout title="Theme Manager">
            <section className="cp-card p-5 space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                        <Palette className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                        <div>
                            <h2 className="text-base font-semibold">Installed Themes ({themes.length})</h2>
                            <p className="text-xs cp-text-muted">
                                Activating a theme validates WCAG 2.2 AA contrast and publishes live to Web, Admin, and Flutter (Brand v{activeBrandVersion}).
                            </p>
                        </div>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    {themes.map((t) => (
                        <article
                            key={t.public_id}
                            className="rounded-[12px] border p-4 flex flex-col justify-between gap-3"
                            style={{
                                borderColor: t.is_active ? 'var(--cp-primary)' : 'var(--cp-border)',
                            }}
                        >
                            <div className="space-y-2">
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-2.5">
                                        <span
                                            className="h-6 w-6 rounded-full border shrink-0"
                                            style={{
                                                backgroundColor: t.primary_hex,
                                                borderColor: 'var(--cp-border)',
                                            }}
                                            aria-hidden="true"
                                        />
                                        <h3 className="text-sm font-bold">{t.name}</h3>
                                    </div>
                                    <StatusChip
                                        label={t.is_active ? 'Active' : t.is_system ? 'System' : 'Custom'}
                                        tone={t.is_active ? 'success' : 'neutral'}
                                    />
                                </div>
                                <p className="text-xs cp-text-muted">
                                    Primary: {t.primary_hex} • Radius: {t.border_radius} • Density: {t.layout_density}
                                </p>
                                <p className="text-xs">{t.description}</p>
                            </div>

                            <div className="flex items-center justify-between pt-2 border-t" style={{ borderColor: 'var(--cp-border)' }}>
                                <span className="text-[11px] cp-text-muted truncate max-w-[180px]">
                                    {t.font_family}
                                </span>
                                <div className="flex items-center gap-2">
                                    {t.is_active ? (
                                        <span className="inline-flex items-center gap-1 text-xs font-semibold" style={{ color: 'var(--cp-success)' }}>
                                            <CheckCircle2 className="h-4 w-4" />
                                            <span>Live</span>
                                        </span>
                                    ) : (
                                        <button
                                            type="button"
                                            onClick={() => activateTheme(t)}
                                            className="cp-btn-primary rounded-[8px] px-3 py-1 text-xs font-medium"
                                        >
                                            Activate Theme
                                        </button>
                                    )}
                                    {!t.is_system && !t.is_active && (
                                        <button
                                            type="button"
                                            onClick={() => deleteTheme(t)}
                                            aria-label={`Delete ${t.name}`}
                                            className="cp-btn-secondary inline-flex items-center rounded-[8px] px-2 py-1 text-xs"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                        </button>
                                    )}
                                </div>
                            </div>
                        </article>
                    ))}
                </div>
            </section>

            <section className="cp-card p-5 space-y-3">
                <div className="flex items-center gap-2">
                    <Plus className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                    <h2 className="text-base font-semibold">Create Custom Theme Preset</h2>
                </div>
                <form onSubmit={submitCreate} className="grid gap-3 md:grid-cols-3">
                    <input
                        type="text"
                        value={createForm.data.name}
                        onChange={(e) => createForm.setData('name', e.target.value)}
                        placeholder="Theme name (e.g. Midnight Violet)"
                        className="cp-input text-sm"
                        required
                    />
                    <div className="flex items-center gap-2">
                        <input
                            type="color"
                            value={createForm.data.primary_hex}
                            onChange={(e) => createForm.setData('primary_hex', e.target.value.toUpperCase())}
                            aria-label="Primary accent color picker"
                            className="h-10 w-12 rounded cursor-pointer border"
                        />
                        <input
                            type="text"
                            value={createForm.data.primary_hex}
                            onChange={(e) => createForm.setData('primary_hex', e.target.value.toUpperCase())}
                            className="cp-input flex-1 font-mono text-sm"
                            required
                        />
                    </div>
                    <select
                        value={createForm.data.layout_density}
                        onChange={(e) => createForm.setData('layout_density', e.target.value)}
                        className="cp-input text-sm"
                    >
                        <option value="comfortable">Comfortable Density</option>
                        <option value="compact">Compact Density</option>
                        <option value="spacious">Spacious Density</option>
                    </select>
                    <input
                        type="text"
                        value={createForm.data.font_family}
                        onChange={(e) => createForm.setData('font_family', e.target.value)}
                        placeholder="Font family stack"
                        className="cp-input text-sm"
                    />
                    <input
                        type="text"
                        value={createForm.data.border_radius}
                        onChange={(e) => createForm.setData('border_radius', e.target.value)}
                        placeholder="Border radius (e.g. 12px)"
                        className="cp-input text-sm"
                    />
                    <input
                        type="text"
                        value={createForm.data.reason}
                        onChange={(e) => createForm.setData('reason', e.target.value)}
                        placeholder="Mandatory audit reason..."
                        className="cp-input text-sm"
                        required
                    />
                    <textarea
                        rows={2}
                        value={createForm.data.description}
                        onChange={(e) => createForm.setData('description', e.target.value)}
                        placeholder="Theme description..."
                        className="cp-input md:col-span-3 text-sm"
                    />
                    <button
                        type="submit"
                        disabled={createForm.processing}
                        className="cp-btn-primary md:col-span-3 rounded-[10px] py-2 text-sm font-medium"
                    >
                        Create Theme Preset
                    </button>
                </form>
            </section>
        </AdminLayout>
    );
}
