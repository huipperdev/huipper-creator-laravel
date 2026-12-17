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
            <article className="cp-glass-panel mx-auto max-w-3xl p-8 space-y-6">
                <div className="border-b pb-4" style={{ borderColor: 'var(--cp-border)' }}>
                    <p className="cp-mono text-xs cp-text-muted">
                        Version {page.version}
                    </p>
                    <h1 className="cp-display mt-1 text-3xl">{page.title}</h1>
                </div>
                <p className="text-base leading-relaxed">{page.summary}</p>
                <div className="cp-card-subtle p-4 text-sm cp-text-muted">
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
