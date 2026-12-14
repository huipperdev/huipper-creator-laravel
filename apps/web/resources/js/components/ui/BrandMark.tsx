import React from 'react';

interface BrandMarkProps {
    size?: number;
    className?: string;
}

/**
 * Editorial geometric Huipper monogram mark anchored to currentColor/brand token.
 */
export function BrandMark({ size = 24, className = '' }: BrandMarkProps) {
    return (
        <svg
            width={size}
            height={size}
            viewBox="0 0 24 24"
            fill="none"
            aria-hidden="true"
            className={`shrink-0 ${className}`}
        >
            <rect
                x="2"
                y="2"
                width="20"
                height="20"
                rx="6"
                stroke="currentColor"
                strokeWidth="1.75"
            />
            <path
                d="M8.25 7.25V16.75M15.75 7.25V16.75M8.25 12H15.75"
                stroke="var(--cp-primary)"
                strokeWidth="2"
                strokeLinecap="round"
            />
        </svg>
    );
}
