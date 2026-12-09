import React from 'react';
import { router } from '@inertiajs/react';
import { Server, Trash2 } from 'lucide-react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { StatusChip } from '@/components/ui/FormField';

export default function AdminSystem({
    health,
    failedJobs,
}: {
    health: {
        database: string;
        database_driver: string;
        cache: string;
        php_version: string;
        laravel_version: string;
        pending_jobs_count: number;
        failed_jobs_count: number;
        expired_stories_count: number;
        orphan_uploads_count: number;
        server_time_utc: string;
    };
    failedJobs: Array<{ id: number; uuid: string; queue: string; failed_at: string }>;
}) {
    const runRetention = () => {
        const reason = window.prompt('Mandatory audit reason to run orphan upload & expired export cleanup:');
        if (!reason || reason.trim().length < 5) return;
        router.post('/admin/system/retention-cleanup', { reason });
    };

    return (
        <AdminLayout title="System Health & Queues">
            <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div className="cp-card p-4 space-y-1">
                    <p className="text-xs cp-text-muted">Database ({health.database_driver})</p>
                    <StatusChip label={health.database.toUpperCase()} tone={health.database === 'ok' ? 'success' : 'warning'} />
                </div>
                <div className="cp-card p-4 space-y-1">
                    <p className="text-xs cp-text-muted">Cache / Redis</p>
                    <StatusChip label={health.cache.toUpperCase()} tone={health.cache === 'ok' ? 'success' : 'warning'} />
                </div>
                <div className="cp-card p-4">
                    <p className="text-xs cp-text-muted">Queued / Failed Jobs</p>
                    <p className="text-lg font-bold mt-1">
                        {health.pending_jobs_count} / {health.failed_jobs_count}
                    </p>
                </div>
                <div className="cp-card p-4">
                    <p className="text-xs cp-text-muted">Runtime</p>
                    <p className="text-xs font-mono mt-1">
                        PHP {health.php_version} • Laravel {health.laravel_version}
                    </p>
                </div>
            </section>

            <section className="cp-card p-5 flex flex-wrap items-center justify-between gap-4">
                <div className="flex items-center gap-2">
                    <Server className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                    <div>
                        <h2 className="text-base font-semibold">Retention & Hygiene</h2>
                        <p className="text-xs cp-text-muted">
                            Orphan uploads (&gt;24h): {health.orphan_uploads_count} • Expired stories: {health.expired_stories_count} • Server UTC: {health.server_time_utc}
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    onClick={runRetention}
                    className="cp-btn-primary inline-flex items-center gap-1.5 rounded-[10px] px-4 py-2 text-xs font-medium"
                >
                    <Trash2 className="h-4 w-4" />
                    <span>Run Retention Cleanup</span>
                </button>
            </section>

            <section className="cp-card p-5 space-y-2">
                <h2 className="text-base font-semibold">Recent Failed Jobs ({failedJobs.length})</h2>
                {failedJobs.length === 0 ? (
                    <p className="text-xs cp-text-muted">Zero failed jobs in dead-letter queue.</p>
                ) : (
                    failedJobs.map((j) => (
                        <div
                            key={j.id}
                            className="flex items-center justify-between border-b py-2 text-xs"
                            style={{ borderColor: 'var(--cp-border)' }}
                        >
                            <span className="font-mono">{j.uuid}</span>
                            <span className="cp-text-muted">
                                queue: {j.queue} • {j.failed_at}
                            </span>
                        </div>
                    ))
                )}
            </section>
        </AdminLayout>
    );
}
