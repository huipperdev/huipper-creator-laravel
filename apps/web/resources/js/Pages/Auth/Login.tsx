import React from 'react';
import { Link, useForm } from '@inertiajs/react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { Button } from '@/components/ui/Button';
import { FormField } from '@/components/ui/FormField';

export default function Login({ intended }: { intended?: string | null }) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
        mfa_code: '',
        intended: intended ?? '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (processing) return;
        post('/login');
    };

    return (
        <PublicLayout title="Log in">
            <div className="mx-auto max-w-md cp-card p-6 sm:p-8 space-y-6">
                <div>
                    <h1 className="text-2xl font-bold">Log in</h1>
                    <p className="text-sm cp-text-muted mt-1">
                        Access your subscriptions, purchased library, messages, or studio.
                    </p>
                </div>

                <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                    <FormField id="email" label="Email address" required error={errors.email}>
                        <input
                            id="email"
                            type="email"
                            autoComplete="email"
                            required
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            className="cp-input"
                        />
                    </FormField>

                    <FormField id="password" label="Password" required error={errors.password}>
                        <input
                            id="password"
                            type="password"
                            autoComplete="current-password"
                            required
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            className="cp-input"
                        />
                    </FormField>

                    <FormField
                        id="mfa_code"
                        label="Authenticator or recovery code"
                        helpText="Required only if two-factor authentication is enabled on your account."
                        error={errors.mfa_code}
                    >
                        <input
                            id="mfa_code"
                            type="text"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            placeholder="6-digit code (if enabled)"
                            value={data.mfa_code}
                            onChange={(e) => setData('mfa_code', e.target.value)}
                            className="cp-input"
                        />
                    </FormField>

                    <div className="flex items-center justify-between text-xs">
                        <Link href="/forgot-password" className="cp-link font-medium">
                            Forgot password?
                        </Link>
                    </div>

                    <Button type="submit" loading={processing} fullWidth>
                        Log in
                    </Button>
                </form>

                <p className="text-center text-sm cp-text-muted">
                    New here?{' '}
                    <Link
                        href={intended ? `/register?redirect=${encodeURIComponent(intended)}` : '/register'}
                        className="cp-link font-semibold"
                    >
                        Create an account
                    </Link>
                </p>
            </div>
        </PublicLayout>
    );
}
