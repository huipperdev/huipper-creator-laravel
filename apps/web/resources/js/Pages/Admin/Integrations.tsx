import React from 'react';
import { router } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { StatusChip } from '@/components/ui/FormField';

export default function AdminIntegrations({
    providers,
    mobileClients,
}: {
    providers: Array<{
        public_id: string;
        provider_key: string;
        display_name: string;
        environment: string;
        enabled: boolean;
        has_secret: boolean;
        secret_fingerprint: string | null;
        last_test_status: string;
        last_test_message: string | null;
    }>;
    mobileClients: Array<{
        public_id: string;
        name: string;
        environment: string;
        status: string;
        min_android_build: number;
        min_ios_build: number;
    }>;
}) {
    const rotateSecret = (providerKey: string, env: string, enabled: boolean) => {
        const secretKey = window.prompt(`Enter new encrypted secret for ${providerKey} (min 8 chars):`);
        if (!secretKey || secretKey.trim().length < 8) return;
        const reason = window.prompt('Mandatory audit reason for secret rotation:');
        if (!reason || reason.trim().length < 5) return;
        router.post(`/admin/integrations/${providerKey}`, {
            environment: env,
            enabled,
            secret_key: secretKey,
            reason,
        });
    };

    const toggleEnvironment = (providerKey: string, currentEnv: string, enabled: boolean) => {
        const nextEnv = currentEnv === 'production' ? 'sandbox' : 'production';
        const reason = window.prompt(`Mandatory audit reason to switch ${providerKey} to ${nextEnv}:`);
        if (!reason || reason.trim().length < 5) return;
        router.post(`/admin/integrations/${providerKey}`, {
            environment: nextEnv,
            enabled,
            secret_key: null,
            reason,
        });
    };

    const toggleEnabled = (providerKey: string, currentEnv: string, currentEnabled: boolean) => {
        const nextEnabled = !currentEnabled;
        const reason = window.prompt(
            `Mandatory audit reason to ${nextEnabled ? 'enable' : 'disable'} ${providerKey}:`
        );
        if (!reason || reason.trim().length < 5) return;
        router.post(`/admin/integrations/${providerKey}`, {
            environment: currentEnv,
            enabled: nextEnabled,
            secret_key: null,
            reason,
        });
    };

    const testConnection = (providerKey: string) => {
        router.post(`/admin/integrations/${providerKey}/test`);
    };

    return (
        <AdminLayout title="Encrypted Integrations & Diagnostics">
            <section className="cp-card p-5 space-y-3">
                <div className="flex items-center gap-2">
                    <KeyRound className="h-5 w-5" style={{ color: 'var(--cp-primary)' }} />
                    <h2 className="text-base font-semibold">External Provider Credentials (Encrypted at Rest)</h2>
                </div>
                <p className="text-xs cp-text-muted">
                    Secrets are encrypted using AES-256-CBC and never returned raw in Inertia props, API responses, or audit logs.
                </p>

                <div className="space-y-3">
                    {providers.map((p) => (
                        <div
                            key={p.provider_key}
                            className="flex flex-wrap items-center justify-between gap-3 border-b pb-3 text-sm"
                            style={{ borderColor: 'var(--cp-border)' }}
                        >
                            <div>
                                <p className="font-semibold">
                                    {p.display_name}{' '}
                                    <span className="cp-mono text-xs cp-text-muted">
                                        ({p.enabled ? 'Enabled' : 'Disabled'})
                                    </span>
                                </p>
                                <p className="text-xs cp-text-muted">
                                    Mode: {p.environment} • Secret: {p.secret_fingerprint ?? 'Not set'} • Test:{' '}
                                    {p.last_test_message ?? p.last_test_status}
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <StatusChip
                                    label={p.last_test_status.toUpperCase()}
                                    tone={p.last_test_status === 'ok' ? 'success' : 'neutral'}
                                />
                                <button
                                    type="button"
                                    onClick={() => toggleEnvironment(p.provider_key, p.environment, p.enabled)}
                                    className="cp-btn-secondary rounded-[8px] px-3 py-1 text-xs font-medium"
                                >
                                    Switch to {p.environment === 'production' ? 'Sandbox' : 'Production'}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => toggleEnabled(p.provider_key, p.environment, p.enabled)}
                                    className="cp-btn-secondary rounded-[8px] px-3 py-1 text-xs font-medium"
                                >
                                    {p.enabled ? 'Disable' : 'Enable'}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => rotateSecret(p.provider_key, p.environment, p.enabled)}
                                    className="cp-btn-secondary rounded-[8px] px-3 py-1 text-xs font-medium"
                                >
                                    Set / Rotate Secret
                                </button>
                                <button
                                    type="button"
                                    onClick={() => testConnection(p.provider_key)}
                                    className="cp-btn-primary rounded-[8px] px-3 py-1 text-xs font-medium"
                                >
                                    Test Connection
                                </button>
                            </div>
                        </div>
                    ))}
                </div>
            </section>

            <section className="cp-card p-5 space-y-2">
                <h2 className="text-base font-semibold">Mobile Client Diagnostics Summary</h2>
                {mobileClients.map((c) => (
                    <div
                        key={c.public_id}
                        className="flex flex-wrap items-center justify-between gap-2 border-b py-2 text-xs"
                        style={{ borderColor: 'var(--cp-border)' }}
                    >
                        <span className="font-medium">{c.name}</span>
                        <span className="cp-text-muted">
                            Env: {c.environment} • Min Android Build: {c.min_android_build} • Min iOS Build: {c.min_ios_build}
                        </span>
                        <StatusChip label={c.status} tone={c.status === 'active' ? 'success' : 'warning'} />
                    </div>
                ))}
            </section>
        </AdminLayout>
    );
}
