import React from 'react';
import { AlertCircle, CheckCircle2, Clock, Lock, ShieldAlert } from 'lucide-react';

interface FormFieldProps {
    id: string;
    label: string;
    required?: boolean;
    helpText?: string;
    error?: string;
    children: React.ReactNode;
}

export function FormField({ id, label, required = false, helpText, error, children }: FormFieldProps) {
    const helpId = helpText ? `${id}-help` : undefined;
    const errorId = error ? `${id}-error` : undefined;

    return (
        <div className="flex flex-col gap-1.5">
            <label htmlFor={id} className="text-sm font-medium">
                {label}
                {required && (
                    <span className="ml-1" style={{ color: 'var(--cp-error)' }} aria-label="required">
                        *
                    </span>
                )}
            </label>
            {children}
            {helpText && !error && (
                <p id={helpId} className="text-xs cp-text-muted">
                    {helpText}
                </p>
            )}
            {error && (
                <p
                    id={errorId}
                    role="alert"
                    className="inline-flex items-center gap-1.5 text-xs font-medium"
                    style={{ color: 'var(--cp-error)' }}
                >
                    <AlertCircle className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span>{error}</span>
                </p>
            )}
        </div>
    );
}

type StatusTone = 'success' | 'warning' | 'error' | 'neutral' | 'primary';

export function StatusChip({ label, tone = 'neutral' }: { label: string; tone?: StatusTone }) {
    const Icon =
        tone === 'success'
            ? CheckCircle2
            : tone === 'warning'
              ? Clock
              : tone === 'error'
                ? ShieldAlert
                : tone === 'primary'
                  ? Lock
                  : Clock;

    const colorVar =
        tone === 'success'
            ? 'var(--cp-success)'
            : tone === 'warning'
              ? 'var(--cp-warning)'
              : tone === 'error'
                ? 'var(--cp-error)'
                : tone === 'primary'
                  ? 'var(--cp-link)'
                  : 'var(--cp-text-muted)';

    return (
        <span
            className="inline-flex items-center gap-1.5 rounded-[6px] border px-2 py-0.5 text-xs font-medium cp-tabular"
            style={{
                borderColor: 'var(--cp-border)',
                backgroundColor: tone === 'primary' ? 'var(--cp-primary-subtle)' : 'var(--cp-surface)',
                color: colorVar,
            }}
        >
            <Icon className="h-3 w-3 shrink-0 opacity-85" aria-hidden="true" />
            <span>{label}</span>
        </span>
    );
}
