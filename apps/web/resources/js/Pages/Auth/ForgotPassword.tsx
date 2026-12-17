import React from 'react';
import { Link, useForm } from '@inertiajs/react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { Button } from '@/components/ui/Button';
import { FormField } from '@/components/ui/FormField';

export default function ForgotPassword() {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (processing) return;
        post('/forgot-password');
    };

    return (
        <PublicLayout title="Reset Password">
            <div className="mx-auto max-w-md cp-glass-panel p-6 sm:p-8 space-y-6">
                <div>
                    <h1 className="cp-display text-3xl">Account recovery</h1>
                    <p className="text-sm cp-text-muted mt-1">
                        Enter your email address. If an eligible account exists, we will send a one-use expiring reset link.
                    </p>
                </div>

                <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                    <FormField id="email" label="Email address" required error={errors.email}>
                        <input
                            id="email"
                            type="email"
                            required
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            className="cp-input"
                        />
                    </FormField>

                    <Button type="submit" loading={processing} fullWidth>
                        Send Recovery Link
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
