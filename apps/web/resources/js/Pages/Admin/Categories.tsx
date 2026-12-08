import React from 'react';
import { router, useForm } from '@inertiajs/react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { FormField, StatusChip } from '@/components/ui/FormField';

interface CategoryRow {
    public_id: string;
    name: string;
    slug: string;
    description: string | null;
    sort_order: number;
    is_active: boolean;
}

export default function Categories({ categories }: { categories: CategoryRow[] }) {
    const form = useForm({ name: '', description: '', sort_order: 0 });

    return (
        <AdminLayout title="Content / Categories">
            <div className="space-y-6">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/admin/categories', { onSuccess: () => form.reset() });
                    }}
                    className="cp-card p-6 grid gap-4 sm:grid-cols-3 items-end"
                >
                    <FormField id="cat_name" label="Category name" required error={form.errors.name}>
                        <input
                            id="cat_name"
                            type="text"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            className="cp-input"
                        />
                    </FormField>
                    <FormField id="cat_order" label="Sort order">
                        <input
                            id="cat_order"
                            type="number"
                            min={0}
                            value={form.data.sort_order}
                            onChange={(e) => form.setData('sort_order', Number(e.target.value))}
                            className="cp-input"
                        />
                    </FormField>
                    <Button type="submit" loading={form.processing}>
                        Add Category
                    </Button>
                </form>

                <div className="cp-card divide-y text-sm">
                    {categories.map((c) => (
                        <div key={c.public_id} className="p-4 flex items-center justify-between gap-3">
                            <div>
                                <p className="font-semibold">
                                    {c.name} <code className="text-xs cp-text-muted">({c.slug})</code>
                                </p>
                                <p className="text-xs cp-text-muted">Order: {c.sort_order}</p>
                            </div>
                            <div className="flex items-center gap-3">
                                <StatusChip label={c.is_active ? 'Active' : 'Disabled'} tone={c.is_active ? 'success' : 'neutral'} />
                                <Button
                                    variant="secondary"
                                    onClick={() => router.post(`/admin/categories/${c.public_id}/toggle`)}
                                >
                                    {c.is_active ? 'Disable' : 'Enable'}
                                </Button>
                            </div>
                        </div>
                    ))}
                </div>
            </div>
        </AdminLayout>
    );
}
