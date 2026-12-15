import React, { useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { BrandMark } from '@/components/ui/BrandMark';
import { Button } from '@/components/ui/Button';
import { FormField } from '@/components/ui/FormField';

export default function Register({
    intended,
    referralCode,
}: {
    intended?: string | null;
    referralCode?: string | null;
}) {
    const { data, setData, post, processing, errors } = useForm({
        display_name: '',
        username: '',
        email: '',
        password: '',
        password_confirmation: '',
        age_confirmed: false,
        terms_accepted: false,
        marketing_opt_in: false,
        referral_code: referralCode ?? '',
        intended: intended ?? '',
    });

    const [showPassword, setShowPassword] = useState(false);
    const [showConfirmPassword, setShowConfirmPassword] = useState(false);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (processing) return;
        post('/register');
    };

    return (
        <PublicLayout title="Create Account">
            <div className="mx-auto max-w-5xl py-2 sm:py-6 cp-enter">
                <div className="cp-glass-panel overflow-hidden grid lg:grid-cols-12">
                    <div
                        className="relative hidden lg:flex lg:col-span-5 flex-col justify-between p-8 border-r overflow-hidden"
                        style={{ borderColor: 'var(--cp-border)' }}
                    >
                        <img
                            src="/images/showcase/avatar-artist.jpg"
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
                                Follow creators for free or open your own studio
                            </p>
                            <p className="text-xs text-white/75 leading-relaxed">
                                Every account starts as a fan. Apply for creator publishing inside your workspace whenever you are ready.
                            </p>
                        </div>
                    </div>

                    <div className="lg:col-span-7 p-6 sm:p-8 space-y-6">
                        <div className="space-y-1.5">
                            <div className="lg:hidden pb-1">
                                <BrandMark size={24} />
                            </div>
                            <h1 className="cp-display text-3xl sm:text-4xl">Create account</h1>
                            <p className="text-sm cp-text-muted leading-relaxed">
                                Join to follow creators, message directly, and manage memberships.
                            </p>
                        </div>

                        <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField id="display_name" label="Display name" required error={errors.display_name}>
                                    <input
                                        id="display_name"
                                        type="text"
                                        required
                                        value={data.display_name}
                                        onChange={(e) => setData('display_name', e.target.value)}
                                        className="cp-input"
                                    />
                                </FormField>

                                <FormField
                                    id="username"
                                    label="Username"
                                    required
                                    helpText="Letters, numbers, and underscores."
                                    error={errors.username}
                                >
                                    <input
                                        id="username"
                                        type="text"
                                        required
                                        value={data.username}
                                        onChange={(e) => setData('username', e.target.value)}
                                        className="cp-input cp-mono"
                                    />
                                </FormField>
                            </div>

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

                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField id="password" label="Password" required error={errors.password}>
                                    <div className="relative">
                                        <input
                                            id="password"
                                            type={showPassword ? 'text' : 'password'}
                                            autoComplete="new-password"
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

                                <FormField id="password_confirmation" label="Confirm password" required>
                                    <div className="relative">
                                        <input
                                            id="password_confirmation"
                                            type={showConfirmPassword ? 'text' : 'password'}
                                            autoComplete="new-password"
                                            required
                                            value={data.password_confirmation}
                                            onChange={(e) => setData('password_confirmation', e.target.value)}
                                            className="cp-input pr-10"
                                        />
                                        <button
                                            type="button"
                                            onClick={() => setShowConfirmPassword((prev) => !prev)}
                                            aria-label={showConfirmPassword ? 'Hide confirm password' : 'Show confirm password'}
                                            className="absolute right-2 top-1/2 -translate-y-1/2 inline-flex h-8 w-8 items-center justify-center rounded-[6px] cp-text-muted hover:opacity-80"
                                        >
                                            {showConfirmPassword ? (
                                                <EyeOff className="h-4 w-4" strokeWidth={1.5} />
                                            ) : (
                                                <Eye className="h-4 w-4" strokeWidth={1.5} />
                                            )}
                                        </button>
                                    </div>
                                </FormField>
                            </div>

                            <FormField
                                id="referral_code"
                                label="Referral code (optional)"
                                error={errors.referral_code}
                            >
                                <input
                                    id="referral_code"
                                    type="text"
                                    value={data.referral_code}
                                    onChange={(e) => setData('referral_code', e.target.value)}
                                    className="cp-input cp-mono"
                                />
                            </FormField>

                            <div className="space-y-3 rounded-[12px] border p-4 text-sm" style={{ borderColor: 'var(--cp-border)' }}>
                                <label className="flex items-start gap-3 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={data.age_confirmed}
                                        onChange={(e) => setData('age_confirmed', e.target.checked)}
                                        className="mt-1 h-4 w-4"
                                    />
                                    <span>
                                        I confirm that I am at least <strong>18 years of age</strong> and eligible to use this service.
                                    </span>
                                </label>
                                {errors.age_confirmed && (
                                    <p className="text-xs font-medium" style={{ color: 'var(--cp-error)' }}>
                                        {errors.age_confirmed}
                                    </p>
                                )}

                                <label className="flex items-start gap-3 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={data.terms_accepted}
                                        onChange={(e) => setData('terms_accepted', e.target.checked)}
                                        className="mt-1 h-4 w-4"
                                    />
                                    <span>
                                        I agree to the{' '}
                                        <Link href="/terms" className="cp-link font-medium">
                                            Terms of Service
                                        </Link>{' '}
                                        and acknowledge the{' '}
                                        <Link href="/privacy" className="cp-link font-medium">
                                            Privacy Notice
                                        </Link>
                                        .
                                    </span>
                                </label>
                                {errors.terms_accepted && (
                                    <p className="text-xs font-medium" style={{ color: 'var(--cp-error)' }}>
                                        {errors.terms_accepted}
                                    </p>
                                )}

                                <label className="flex items-start gap-3 cursor-pointer cp-text-muted">
                                    <input
                                        type="checkbox"
                                        checked={data.marketing_opt_in}
                                        onChange={(e) => setData('marketing_opt_in', e.target.checked)}
                                        className="mt-1 h-4 w-4"
                                    />
                                    <span>Optional: Send product announcements and creator highlights.</span>
                                </label>
                            </div>

                            <Button type="submit" loading={processing} fullWidth className="min-h-[44px]">
                                Create account
                            </Button>
                        </form>

                        <p
                            className="text-center text-sm cp-text-muted pt-4 border-t"
                            style={{ borderColor: 'var(--cp-border)' }}
                        >
                            Already registered?{' '}
                            <Link href="/login" className="cp-link font-medium">
                                Log in
                            </Link>
                        </p>
                    </div>
                </div>
            </div>
        </PublicLayout>
    );
}
