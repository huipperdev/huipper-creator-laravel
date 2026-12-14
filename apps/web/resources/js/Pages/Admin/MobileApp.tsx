import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Copy, Download, KeyRound, Plus, RefreshCw, ShieldOff } from 'lucide-react';
import { AdminLayout } from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { FormField, StatusChip } from '@/components/ui/FormField';

interface MobileClientRow {
    public_id: string;
    name: string;
    environment: 'local' | 'staging' | 'production';
    client_key: string;
    has_rotation_overlap: boolean;
    previous_key_grace_until: string | null;
    website_origin: string;
    api_base_url: string;
    websocket_origin: string;
    domain_verified: boolean;
    last_health_check_at: string | null;
    last_health_status: string | null;
    min_android_build: number;
    recommended_android_build: number;
    min_ios_build: number;
    recommended_ios_build: number;
    android_package_id: string;
    ios_bundle_id: string;
    feature_flags: Record<string, boolean>;
    status: 'active' | 'revoked';
    handoff: Record<string, unknown>;
}

export default function MobileApp({
    clients,
    tabs,
}: {
    clients: MobileClientRow[];
    tabs: string[];
}) {
    const [activeTab, setActiveTab] = useState<string>(tabs[0] ?? 'Overview');
    const [selectedClient, setSelectedClient] = useState<MobileClientRow | null>(clients[0] ?? null);
    const [copiedKey, setCopiedKey] = useState<string | null>(null);

    const genForm = useForm({
        name: '',
        environment: 'staging',
        website_origin: 'https://staging.creatorplatform.example',
        websocket_origin: 'wss://staging.creatorplatform.example',
        reason: 'Provisioned Flutter staging handoff profile',
    });

    const policyForm = useForm({
        min_android_build: selectedClient?.min_android_build ?? 1,
        recommended_android_build: selectedClient?.recommended_android_build ?? 1,
        min_ios_build: selectedClient?.min_ios_build ?? 1,
        recommended_ios_build: selectedClient?.recommended_ios_build ?? 1,
        feature_flags: selectedClient?.feature_flags ?? {},
        reason: '',
    });

    const copyText = (text: string, id: string) => {
        try {
            if (typeof navigator !== 'undefined' && navigator.clipboard && window.isSecureContext) {
                void navigator.clipboard.writeText(text);
            } else {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.focus();
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
            }
            setCopiedKey(id);
            setTimeout(() => setCopiedKey(null), 2000);
        } catch {
            // Clipboard unavailable
        }
    };

    return (
        <AdminLayout title="Dedicated Mobile App Administration">
            <div className="space-y-6">
                <div className="flex flex-wrap gap-2 border-b pb-3" role="tablist" aria-label="Mobile App sections">
                    {tabs.map((tab) => (
                        <button
                            key={tab}
                            type="button"
                            role="tab"
                            aria-selected={activeTab === tab}
                            onClick={() => setActiveTab(tab)}
                            className={`min-h-[40px] rounded-[10px] px-3.5 text-xs font-semibold ${
                                activeTab === tab ? 'cp-btn-primary' : 'cp-btn-secondary'
                            }`}
                        >
                            {tab}
                        </button>
                    ))}
                </div>

                {(activeTab === 'Overview' || activeTab === 'Connection') && (
                    <div className="space-y-6">
                        <section className="cp-card p-6 space-y-4">
                            <div className="flex items-center justify-between">
                                <div>
                                    <h2 className="text-lg font-bold">Generate Mobile Connection Profile</h2>
                                    <p className="text-xs cp-text-muted">
                                        Produces verified origin, /api/v1 base URL, Reverb WebSocket origin, and non-secret public client key. Secrets (APP_KEY, DB, Stripe, Agora Certificate) are never exported.
                                    </p>
                                </div>
                                <Plus className="h-5 w-5 cp-text-muted" />
                            </div>

                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    genForm.post('/admin/mobile-app/generate');
                                }}
                                className="grid gap-4 sm:grid-cols-2"
                            >
                                <FormField id="mob_name" label="Profile name" required error={genForm.errors.name}>
                                    <input
                                        id="mob_name"
                                        type="text"
                                        placeholder="e.g. Flutter Staging Build"
                                        value={genForm.data.name}
                                        onChange={(e) => genForm.setData('name', e.target.value)}
                                        className="cp-input"
                                    />
                                </FormField>

                                <FormField id="mob_env" label="Environment" required error={genForm.errors.environment}>
                                    <select
                                        id="mob_env"
                                        value={genForm.data.environment}
                                        onChange={(e) => genForm.setData('environment', e.target.value)}
                                        className="cp-input"
                                    >
                                        <option value="local">Local Development</option>
                                        <option value="staging">Staging (HTTPS required)</option>
                                        <option value="production">Production (HTTPS required)</option>
                                    </select>
                                </FormField>

                                <FormField
                                    id="website_origin"
                                    label="Verified Website Origin"
                                    required
                                    helpText="Generating a profile does not purchase a domain or provision DNS."
                                    error={genForm.errors.website_origin}
                                >
                                    <input
                                        id="website_origin"
                                        type="url"
                                        value={genForm.data.website_origin}
                                        onChange={(e) => genForm.setData('website_origin', e.target.value)}
                                        className="cp-input"
                                    />
                                </FormField>

                                <FormField
                                    id="websocket_origin"
                                    label="WebSocket Origin"
                                    error={genForm.errors.websocket_origin}
                                >
                                    <input
                                        id="websocket_origin"
                                        type="text"
                                        value={genForm.data.websocket_origin}
                                        onChange={(e) => genForm.setData('websocket_origin', e.target.value)}
                                        className="cp-input"
                                    />
                                </FormField>

                                <div className="sm:col-span-2">
                                    <Button type="submit" loading={genForm.processing}>
                                        Generate Connection Handoff
                                    </Button>
                                </div>
                            </form>
                        </section>

                        <section className="space-y-4">
                            <h2 className="text-lg font-bold">Provisioned Connection Profiles</h2>
                            {clients.map((client) => (
                                <div key={client.public_id} className="cp-card p-6 space-y-4">
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div>
                                            <div className="flex items-center gap-2">
                                                <h3 className="font-bold text-base">{client.name}</h3>
                                                <StatusChip
                                                    label={client.environment.toUpperCase()}
                                                    tone="primary"
                                                />
                                                <StatusChip
                                                    label={client.status}
                                                    tone={client.status === 'active' ? 'success' : 'error'}
                                                />
                                            </div>
                                            <p className="text-xs cp-text-muted mt-1">
                                                API: <code>{client.api_base_url}</code> • WS:{' '}
                                                <code>{client.websocket_origin}</code>
                                            </p>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-2">
                                            <a
                                                href={`/admin/mobile-app/${client.public_id}/handoff.json`}
                                                className="cp-btn-secondary inline-flex min-h-[38px] items-center gap-1.5 rounded-[10px] px-3 text-xs font-semibold"
                                            >
                                                <Download className="h-3.5 w-3.5" />
                                                <span>Download JSON</span>
                                            </a>
                                            {client.status === 'active' && (
                                                <>
                                                    <Button
                                                        variant="secondary"
                                                        onClick={() =>
                                                            router.post(`/admin/mobile-app/${client.public_id}/rotate`, {
                                                                overlap_hours: 48,
                                                                reason: 'Scheduled key rotation with 48h overlap',
                                                            })
                                                        }
                                                    >
                                                        <RefreshCw className="h-3.5 w-3.5 inline mr-1" />
                                                        Rotate Key (48h overlap)
                                                    </Button>
                                                    <Button
                                                        variant="destructive"
                                                        onClick={() =>
                                                            router.post(`/admin/mobile-app/${client.public_id}/revoke`, {
                                                                reason: 'Revoked connection profile from admin console',
                                                            })
                                                        }
                                                    >
                                                        <ShieldOff className="h-3.5 w-3.5 inline mr-1" />
                                                        Revoke
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-[10px] border p-3 text-xs">
                                        <span className="inline-flex items-center gap-2 font-mono break-all">
                                            <KeyRound className="h-4 w-4 shrink-0 cp-text-muted" />
                                            <span>Public Client Key: {client.client_key}</span>
                                        </span>
                                        <button
                                            type="button"
                                            onClick={() => copyText(client.client_key, client.public_id)}
                                            className="inline-flex items-center gap-1 font-semibold cp-link"
                                        >
                                            <Copy className="h-3.5 w-3.5" />
                                            <span>{copiedKey === client.public_id ? 'Copied' : 'Copy'}</span>
                                        </button>
                                    </div>

                                    {client.has_rotation_overlap && (
                                        <p className="text-xs cp-text-muted">
                                            Key rotation overlap active until {client.previous_key_grace_until} so existing Flutter installs migrate smoothly.
                                        </p>
                                    )}
                                </div>
                            ))}
                        </section>
                    </div>
                )}

                {(activeTab === 'Features' || activeTab === 'Versions') && selectedClient && (
                    <section className="cp-card p-6 space-y-5">
                        <div>
                            <h2 className="text-lg font-bold">
                                Runtime Feature Flags & Minimum Build Versions ({selectedClient.name})
                            </h2>
                            <p className="text-xs cp-text-muted">
                                Enforced server-side and exposed via /api/v1/bootstrap. Feature flags never inject remote executable code.
                            </p>
                        </div>

                        <div className="mb-3">
                            <select
                                aria-label="Select connection profile"
                                value={selectedClient.public_id}
                                onChange={(e) => {
                                    const next = clients.find((c) => c.public_id === e.target.value) ?? null;
                                    setSelectedClient(next);
                                    if (next) {
                                        policyForm.setData({
                                            min_android_build: next.min_android_build,
                                            recommended_android_build: next.recommended_android_build,
                                            min_ios_build: next.min_ios_build,
                                            recommended_ios_build: next.recommended_ios_build,
                                            feature_flags: next.feature_flags,
                                            reason: '',
                                        });
                                    }
                                }}
                                className="cp-input max-w-sm"
                            >
                                {clients.map((c) => (
                                    <option key={c.public_id} value={c.public_id}>
                                        {c.name} ({c.environment})
                                    </option>
                                ))}
                            </select>
                        </div>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                policyForm.patch(`/admin/mobile-app/${selectedClient.public_id}/policy`);
                            }}
                            className="space-y-4"
                        >
                            <div className="grid gap-4 sm:grid-cols-4">
                                <FormField id="min_and" label="Min Android Build">
                                    <input
                                        id="min_and"
                                        type="number"
                                        min={1}
                                        value={policyForm.data.min_android_build}
                                        onChange={(e) =>
                                            policyForm.setData('min_android_build', Number(e.target.value))
                                        }
                                        className="cp-input"
                                    />
                                </FormField>
                                <FormField id="rec_and" label="Rec. Android Build">
                                    <input
                                        id="rec_and"
                                        type="number"
                                        min={1}
                                        value={policyForm.data.recommended_android_build}
                                        onChange={(e) =>
                                            policyForm.setData('recommended_android_build', Number(e.target.value))
                                        }
                                        className="cp-input"
                                    />
                                </FormField>
                                <FormField id="min_ios" label="Min iOS Build">
                                    <input
                                        id="min_ios"
                                        type="number"
                                        min={1}
                                        value={policyForm.data.min_ios_build}
                                        onChange={(e) =>
                                            policyForm.setData('min_ios_build', Number(e.target.value))
                                        }
                                        className="cp-input"
                                    />
                                </FormField>
                                <FormField id="rec_ios" label="Rec. iOS Build">
                                    <input
                                        id="rec_ios"
                                        type="number"
                                        min={1}
                                        value={policyForm.data.recommended_ios_build}
                                        onChange={(e) =>
                                            policyForm.setData('recommended_ios_build', Number(e.target.value))
                                        }
                                        className="cp-input"
                                    />
                                </FormField>
                            </div>

                            <div className="grid gap-3 sm:grid-cols-3 rounded-[12px] border p-4">
                                {Object.entries(policyForm.data.feature_flags).map(([flag, enabled]) => (
                                    <label key={flag} className="flex items-center gap-2.5 text-sm cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={Boolean(enabled)}
                                            onChange={(e) =>
                                                policyForm.setData('feature_flags', {
                                                    ...policyForm.data.feature_flags,
                                                    [flag]: e.target.checked,
                                                })
                                            }
                                            className="h-4 w-4"
                                        />
                                        <span className="font-mono text-xs">{flag}</span>
                                    </label>
                                ))}
                            </div>

                            <FormField
                                id="pol_reason"
                                label="Audit reason"
                                required
                                error={policyForm.errors.reason}
                            >
                                <input
                                    id="pol_reason"
                                    type="text"
                                    required
                                    value={policyForm.data.reason}
                                    onChange={(e) => policyForm.setData('reason', e.target.value)}
                                    placeholder="Explain version gate or feature toggle update..."
                                    className="cp-input"
                                />
                            </FormField>

                            <Button type="submit" loading={policyForm.processing}>
                                Publish Mobile Runtime Policy
                            </Button>
                        </form>
                    </section>
                )}

                {['Branding', 'Push', 'Billing', 'Deep Links', 'Diagnostics'].includes(activeTab) && (
                    <MobileAppExtendedTab activeTab={activeTab} primaryClient={clients[0] ?? null} />
                )}
            </div>
        </AdminLayout>
    );
}

function MobileAppExtendedTab({
    activeTab,
    primaryClient,
}: {
    activeTab: string;
    primaryClient: MobileClientRow | null;
}) {
    const [diagResult, setDiagResult] = useState<string | null>(null);
    const [probing, setProbing] = useState(false);

    const runBootstrapProbe = async () => {
        if (!primaryClient) {
            setDiagResult('Create a mobile client first to probe /api/v1/bootstrap.');
            return;
        }
        setProbing(true);
        try {
            const res = await fetch('/api/v1/bootstrap', {
                headers: {
                    Accept: 'application/json',
                    'X-Mobile-Client-Key': primaryClient.client_key,
                },
            });
            const etag = res.headers.get('ETag') ?? 'none';
            const body = await res.json();
            const version = body?.data?.config_version ?? '?';
            setDiagResult(`HTTP ${res.status} • config_version=v${version} • ETag=${etag}`);
        } catch {
            setDiagResult('Bootstrap probe failed — verify API server reachability.');
        } finally {
            setProbing(false);
        }
    };

    return (
        <section className="cp-card p-6 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-bold">Mobile App — {activeTab}</h2>
                <StatusChip label={primaryClient ? primaryClient.environment.toUpperCase() : 'NO CLIENT'} tone="primary" />
            </div>

            {activeTab === 'Branding' && (
                <div className="space-y-3 text-sm">
                    <p className="cp-text-muted">
                        Flutter clients consume dynamic semantic tokens from <code>GET /api/v1/bootstrap</code> with ETag caching (&lt;= 60s foreground convergence). Native app icon and bundle IDs remain build-time assets.
                    </p>
                    <a href="/admin/branding" className="cp-btn-primary inline-flex rounded-[10px] px-4 py-2 text-xs font-semibold">
                        Open Global Branding &amp; Asset Manager
                    </a>
                </div>
            )}

            {activeTab === 'Push' && (
                <div className="space-y-3 text-sm">
                    <p className="cp-text-muted">
                        FCM HTTP v1 (RS256 OAuth2) and APNs HTTP/2 (ES256 JWT) transport dispatches device notifications via <code>POST /api/v1/devices/push-token</code> and automatically prunes invalid/unregistered tokens.
                    </p>
                    <a href="/admin/integrations" className="cp-btn-primary inline-flex rounded-[10px] px-4 py-2 text-xs font-semibold">
                        Configure FCM &amp; APNs Credentials
                    </a>
                </div>
            )}

            {activeTab === 'Billing' && (
                <div className="space-y-3 text-sm">
                    <p className="cp-text-muted">
                        StoreKit 2 (Apple App Store Server Notifications v2 JWS) and Google Play Billing (RTDN Pub/Sub) verify subscriptions, renewals, grace periods, and restores with INT-14 catalog gating.
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <a href="/admin/commerce" className="cp-btn-primary inline-flex rounded-[10px] px-4 py-2 text-xs font-semibold">
                            Manage Store Catalog &amp; Gateways
                        </a>
                        <a href="/admin/integrations" className="cp-btn-secondary inline-flex rounded-[10px] px-4 py-2 text-xs font-semibold">
                            Store API Keys
                        </a>
                    </div>
                </div>
            )}

            {activeTab === 'Deep Links' && (
                <div className="space-y-3 text-sm">
                    <p className="cp-text-muted">
                        Android App Links (<code>AndroidManifest.xml</code> autoVerify) and iOS Universal Links (<code>Info.plist</code> + <code>Runner.entitlements</code>) route creator profiles, posts, and live rooms through server entitlement checks.
                    </p>
                    <div className="rounded-[10px] border p-3 font-mono text-xs space-y-1" style={{ borderColor: 'var(--cp-border)' }}>
                        <p>Android: {primaryClient?.website_origin ?? 'https://app.huipper.example'}/.well-known/assetlinks.json</p>
                        <p>iOS: {primaryClient?.website_origin ?? 'https://app.huipper.example'}/.well-known/apple-app-site-association</p>
                    </div>
                </div>
            )}

            {activeTab === 'Diagnostics' && (
                <div className="space-y-3 text-sm">
                    <p className="cp-text-muted">
                        Run a live probe against <code>GET /api/v1/bootstrap</code> using your active mobile client key to verify ETag headers, semantic branding payload, and version gates.
                    </p>
                    <Button type="button" loading={probing} onClick={runBootstrapProbe}>
                        Run Live Bootstrap Probe
                    </Button>
                    {diagResult && (
                        <div className="rounded-[10px] border p-3 font-mono text-xs" style={{ borderColor: 'var(--cp-border)' }}>
                            {diagResult}
                        </div>
                    )}
                </div>
            )}
        </section>
    );
}
