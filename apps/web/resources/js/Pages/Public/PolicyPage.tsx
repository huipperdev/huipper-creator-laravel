import React from 'react';
import { usePage } from '@inertiajs/react';
import { PublicLayout } from '@/layouts/PublicLayout';
import type { SharedPageProps } from '@/types/platform';

interface PolicyData {
    title: string;
    version: string;
    summary: string;
}

export default function PolicyPage({ page }: { slug: string; page: PolicyData }) {
    const { branding } = usePage<SharedPageProps>().props;

    return (
        <PublicLayout title={page.title} description={page.summary}>
            <article className="cp-card mx-auto max-w-3xl p-8 space-y-6">
                <div className="border-b pb-4">
                    <p className="text-xs font-semibold uppercase tracking-wider cp-text-muted">
                        Version {page.version}
                    </p>
                    <h1 className="mt-1 text-2xl font-bold">{page.title}</h1>
                </div>
                <p className="text-base leading-relaxed">{page.summary}</p>
                <div className="rounded-[12px] border p-4 text-sm cp-text-muted">
                    Questions or formal requests regarding {page.title.toLowerCase()} can be submitted to{' '}
                    <a href={`mailto:${branding.support_email}`} className="cp-link font-medium">
                        {branding.support_email}
                    </a>
                    .
                </div>
            </article>
        </PublicLayout>
    );
}
