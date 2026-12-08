import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Plus, Puzzle, Settings2, Trash2 } from 'lucide-react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { StatusChip } from '@/components/ui/FormField';

interface PluginItem {
    public_id: string;
    slug: string;
    name: string;
    version: string;
    author: string;
    category: string;
    description: string | null;
    is_core: boolean;
    is_enabled: boolean;
    capabilities: string[];
    settings: Record<string, unknown>;
}

export default function AdminPlugins({ plugins }: { plugins: PluginItem[] }) {
    const [categoryFilter, setCategoryFilter] = useState<string>('all');
    const [search, setSearch] = useState<string>('');

    const installForm = useForm({
        name: '',
        slug: '',
        version: '1.0.0',
        author: '',
        category: 'extensions',
        description: '',
        reason: '',
    });

    const filtered = plugins.filter((p) => {
        const matchesCat = categoryFilter === 'all' || p.category === categoryFilter;
        const q = search.trim().toLowerCase();
        const matchesQuery =
            q === '' ||
            p.name.toLowerCase().includes(q) ||
            p.slug.toLowerCase().includes(q) ||
            (p.description ?? '').toLowerCase().includes(q);
        return matchesCat && matchesQuery;
    });

    const togglePlugin = (plugin: PluginItem) => {
        const nextState = !plugin.is_enabled;
        const reason = window.prompt(
            `Mandatory audit reason to ${nextState ? 'enable' : 'disable'} ${plugin.name}:`
        );
        if (!reason || reason.trim().length < 5) return;
        router.post(`/admin/plugins/${plugin.public_id}/toggle`, {
            is_enabled: nextState,
            reason,
        });
    };

    const editSettings = (plugin: PluginItem) => {
        const currentJson = JSON.stringify(plugin.settings ?? {}, null, 2);
        const updatedJson = window.prompt(`Edit JSON settings for ${plugin.name}:`, currentJson);
        if (!updatedJson) return;
        const reason = window.prompt('Mandatory audit reason for settings update:');
        if (!reason || reason.trim().length < 5) return;
        router.post(`/admin/plugins/${plugin.public_id}/settings`, {
            settings_json: updatedJson,
            reason,
        });
    };

    const uninstallPlugin = (plugin: PluginItem) => {
        const reason = window.prompt(`Mandatory audit reason to uninstall ${plugin.name}:`);
        if (!reason || reason.trim().length < 5) return;
        router.delete(`/admin/plugins/${plugin.public_id}`, { data: { reason } });
    };

    const submitInstall = (e: React.FormEvent) => {
        e.preventDefault();
        installForm.post('/admin/plugins', {
            onSuccess: () => installForm.reset('name', 'slug', 'author', 'description', 'reason'),
        });
    };

    return (
        <AdminLayout title="Plugin Manager">
            <section className="cp-card p-5 space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-2">
                        <Puzzle className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                        <div>
                            <h2 className="text-base font-semibold">Installed Plugins ({plugins.length})</h2>
                            <p className="text-xs cp-text-muted">
                                Enable, configure, or uninstall platform extensions. Core plugins are protected from removal.
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search plugins..."
                            className="cp-input text-xs"
                        />
                        <select
                            value={categoryFilter}
                            onChange={(e) => setCategoryFilter(e.target.value)}
                            className="cp-input text-xs"
                        >
                            <option value="all">All Categories</option>
                            <option value="payments">Payments</option>
                            <option value="media">Media</option>
                            <option value="security">Security</option>
                            <option value="seo">SEO</option>
                            <option value="analytics">Analytics</option>
                            <option value="community">Community</option>
                            <option value="extensions">Extensions</option>
                        </select>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    {filtered.map((p) => (
                        <article
                            key={p.public_id}
                            className="rounded-[12px] border p-4 flex flex-col justify-between gap-3"
                            style={{ borderColor: 'var(--cp-border)' }}
                        >
                            <div className="space-y-1.5">
                                <div className="flex items-center justify-between gap-2">
                                    <h3 className="text-sm font-bold">{p.name}</h3>
                                    <StatusChip
                                        label={p.is_enabled ? 'Enabled' : 'Disabled'}
                                        tone={p.is_enabled ? 'success' : 'neutral'}
                                    />
                                </div>
                                <p className="text-xs cp-text-muted">
                                    v{p.version} • {p.author} • {p.category} {p.is_core ? '• Core' : ''}
                                </p>
                                <p className="text-xs">{p.description}</p>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-2 pt-2 border-t" style={{ borderColor: 'var(--cp-border)' }}>
                                <span className="font-mono text-[11px] cp-text-muted">{p.slug}</span>
                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() => editSettings(p)}
                                        className="cp-btn-secondary inline-flex items-center gap-1 rounded-[8px] px-2.5 py-1 text-xs font-medium"
                                    >
                                        <Settings2 className="h-3.5 w-3.5" />
                                        <span>Configure</span>
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => togglePlugin(p)}
                                        className="cp-btn-primary rounded-[8px] px-3 py-1 text-xs font-medium"
                                    >
                                        {p.is_enabled ? 'Disable' : 'Enable'}
                                    </button>
                                    {!p.is_core && (
                                        <button
                                            type="button"
                                            onClick={() => uninstallPlugin(p)}
                                            aria-label={`Uninstall ${p.name}`}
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
                    <h2 className="text-base font-semibold">Install New Plugin</h2>
                </div>
                <form onSubmit={submitInstall} className="grid gap-3 md:grid-cols-3">
                    <input
                        type="text"
                        value={installForm.data.name}
                        onChange={(e) => installForm.setData('name', e.target.value)}
                        placeholder="Plugin name (e.g. Custom Webhook Bridge)"
                        className="cp-input text-sm"
                        required
                    />
                    <input
                        type="text"
                        value={installForm.data.slug}
                        onChange={(e) => installForm.setData('slug', e.target.value)}
                        placeholder="Slug (optional, auto-generated)"
                        className="cp-input text-sm"
                    />
                    <select
                        value={installForm.data.category}
                        onChange={(e) => installForm.setData('category', e.target.value)}
                        className="cp-input text-sm"
                    >
                        <option value="extensions">Extensions</option>
                        <option value="payments">Payments</option>
                        <option value="media">Media</option>
                        <option value="security">Security</option>
                        <option value="seo">SEO</option>
                        <option value="analytics">Analytics</option>
                        <option value="community">Community</option>
                    </select>
                    <input
                        type="text"
                        value={installForm.data.author}
                        onChange={(e) => installForm.setData('author', e.target.value)}
                        placeholder="Author / Vendor"
                        className="cp-input text-sm"
                    />
                    <input
                        type="text"
                        value={installForm.data.version}
                        onChange={(e) => installForm.setData('version', e.target.value)}
                        placeholder="Version (e.g. 1.0.0)"
                        className="cp-input text-sm"
                    />
                    <input
                        type="text"
                        value={installForm.data.reason}
                        onChange={(e) => installForm.setData('reason', e.target.value)}
                        placeholder="Mandatory audit reason..."
                        className="cp-input text-sm"
                        required
                    />
                    <textarea
                        rows={2}
                        value={installForm.data.description}
                        onChange={(e) => installForm.setData('description', e.target.value)}
                        placeholder="Plugin description & hook summary..."
                        className="cp-input md:col-span-3 text-sm"
                    />
                    <button
                        type="submit"
                        disabled={installForm.processing}
                        className="cp-btn-primary md:col-span-3 rounded-[10px] py-2 text-sm font-medium"
                    >
                        Install Plugin
                    </button>
                </form>
            </section>
        </AdminLayout>
    );
}
