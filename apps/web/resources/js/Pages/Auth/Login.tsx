import React, { useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { BrandMark } from '@/components/ui/BrandMark';
import { Button } from '@/components/ui/Button';
import { FormField } from '@/components/ui/FormField';

export default function Login({ intended }: { intended?: string | null }) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
        mfa_code: '',
        intended: intended ?? '',
    });

    const [showPassword, setShowPassword] = useState(false);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (processing) return;
        post('/login');
    };

    return (
        <PublicLayout title="Log in">
            <div className="mx-auto max-w-4xl py-4 sm:py-8 cp-enter">
                <div className="cp-glass-panel overflow-hidden grid lg:grid-cols-12">
                    <div
                        className="relative hidden lg:flex lg:col-span-5 flex-col justify-between p-8 border-r overflow-hidden"
                        style={{ borderColor: 'var(--cp-border)' }}
                    >
                        <img
                            src="/images/showcase/avatar-chef.jpg"
                            alt=""
                            aria-hidden="true"
                            className="absolute inset-0 h-full w-full object-cover object-top opacity-75"
                        />
                        <div className="cp-portrait-scrim absolute inset-0" />
                        <div className="relative z-10">
                            <BrandMark size={26} />
                        </div>
                        <div className="relative z-10 space-y-2 text-white">
                            <p className="text-2xl font-semibold leading-tight tracking-tight">
                                Your feeds, direct messages, and live rooms in one place
                            </p>
                            <p className="text-xs text-white/75 leading-relaxed">
                                Synced across web and mobile with per-device session controls.
                            </p>
                        </div>
                    </div>

                    <div className="lg:col-span-7 p-6 sm:p-8 space-y-6">
                        <div className="space-y-1.5">
                            <div className="lg:hidden pb-1">
                                <BrandMark size={24} />
                            </div>
                            <h1 className="cp-display text-3xl sm:text-4xl">Sign in</h1>
                            <p className="text-sm cp-text-muted leading-relaxed">
                                Access your memberships, purchased drops, messages, or creator studio.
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
                                <div className="relative">
                                    <input
                                        id="password"
                                        type={showPassword ? 'text' : 'password'}
                                        autoComplete="current-password"
                                        required
                                        value={data.password}
                                        onChange={(e) => setData('password', e.target.value)}
                                        className="cp-input pr-10"
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowPassword((prev) => !prev)}
                                        aria-label={showPassword ? 'Hide password' : 'Show password'}
                                        className="absolute right-2 top-1/2 -translate-y-1/2 inline-flex h-8 w-8 items-center justify-center rounded-[6px] cp-text-muted hover:opacity-80"
                                    >
                                        {showPassword ? (
                                            <EyeOff className="h-4 w-4" strokeWidth={1.5} />
                                        ) : (
                                            <Eye className="h-4 w-4" strokeWidth={1.5} />
                                        )}
                                    </button>
                                </div>
                            </FormField>

                            <FormField
                                id="mfa_code"
                                label="Authenticator or recovery code"
                                helpText="Required only when two-factor authentication is enabled."
                                error={errors.mfa_code}
                            >
                                <input
                                    id="mfa_code"
                                    type="text"
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    placeholder="6-digit code"
                                    value={data.mfa_code}
                                    onChange={(e) => setData('mfa_code', e.target.value)}
                                    className="cp-input cp-mono"
                                />
                            </FormField>

                            <div className="flex items-center justify-between text-xs">
                                <Link href="/forgot-password" className="cp-link font-medium">
                                    Forgot password?
                                </Link>
                            </div>

                            <Button type="submit" loading={processing} fullWidth className="min-h-[44px]">
                                Log in
                            </Button>
                        </form>

                        <p
                            className="text-center text-sm cp-text-muted pt-4 border-t"
                            style={{ borderColor: 'var(--cp-border)' }}
                        >
                            New here?{' '}
                            <Link
                                href={intended ? `/register?redirect=${encodeURIComponent(intended)}` : '/register'}
                                className="cp-link font-medium"
                            >
                                Create an account
                            </Link>
                        </p>
                    </div>
                </div>
            </div>
        </PublicLayout>
    );
}
