import React from 'react';
import { Loader2 } from 'lucide-react';

export type ButtonVariant = 'primary' | 'secondary' | 'destructive' | 'text';

interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: ButtonVariant;
    loading?: boolean;
    disabledReason?: string;
    fullWidth?: boolean;
}

export function Button({
    variant = 'primary',
    loading = false,
    disabledReason,
    fullWidth = false,
    disabled,
    children,
    className = '',
    type = 'button',
    ...rest
}: ButtonProps) {
    const isDisabled = Boolean(disabled || loading);

    const variantClass =
        variant === 'primary'
            ? 'cp-btn-primary'
            : variant === 'secondary'
              ? 'cp-btn-secondary'
              : variant === 'destructive'
                ? 'cp-btn-destructive'
                : 'cp-link bg-transparent hover:opacity-80';

    return (
        <div className={fullWidth ? 'w-full' : 'inline-flex flex-col'}>
            <button
                type={type}
                disabled={isDisabled}
                aria-busy={loading}
                title={isDisabled && disabledReason ? disabledReason : undefined}
                className={`inline-flex min-h-[38px] cursor-pointer items-center justify-center gap-2 rounded-[10px] px-4 py-2 text-sm font-medium cp-tabular disabled:cursor-not-allowed disabled:opacity-55 ${variantClass} ${fullWidth ? 'w-full' : ''} ${className}`}
                {...rest}
            >
                {loading && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />}
                <span>{children}</span>
            </button>
            {isDisabled && disabledReason && (
                <span className="mt-1 text-xs cp-text-muted" role="note">
                    {disabledReason}
                </span>
            )}
        </div>
    );
}
