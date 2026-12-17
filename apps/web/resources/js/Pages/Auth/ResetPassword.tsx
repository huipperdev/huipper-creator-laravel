import React from 'react';
import { Link, useForm } from '@inertiajs/react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { Button } from '@/components/ui/Button';
import { FormField } from '@/components/ui/FormField';

export default function ResetPassword({
    token,
    email,
}: {
    token: string;
    email: string;
}) {
    const { data, setData, post, processing, errors } = useForm({
        token,
        email: email || '',
        password: '',
        password_confirmation: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (processing) return;
        post('/reset-password');
    };

    return (
        <PublicLayout title="Choose New Password">
            <div className="mx-auto max-w-md cp-glass-panel p-6 sm:p-8 space-y-6">
                <div>
                    <h1 className="cp-display text-3xl">Choose a new password</h1>
                    <p className="text-sm cp-text-muted mt-1">
                        Resetting your password revokes all existing active web and mobile sessions for your protection.
                    </p>
                </div>

                <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                    <FormField id="email" label="Account email" required error={errors.email}>
                        <input
                            id="email"
                            type="email"
                            required
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            className="cp-input"
                        />
                    </FormField>

                    <FormField
                        id="password"
                        label="New password (min 10 chars, mixed case + number)"
                        required
                        error={errors.password}
                    >
                        <input
                            id="password"
                            type="password"
                            required
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            className="cp-input"
                        />
                    </FormField>

                    <FormField
                        id="password_confirmation"
                        label="Confirm new password"
                        required
                        error={errors.password_confirmation}
                    >
                        <input
                            id="password_confirmation"
                            type="password"
                            required
                            value={data.password_confirmation}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                            className="cp-input"
                        />
                    </FormField>

                    <Button type="submit" loading={processing} fullWidth>
                        Reset Password
                    </Button>
                </form>

                <p className="text-center text-sm cp-text-muted">
                    <Link href="/login" className="cp-link font-medium">
                        Return to log in
                    </Link>
                </p>
            </div>
        </PublicLayout>
    );
}
