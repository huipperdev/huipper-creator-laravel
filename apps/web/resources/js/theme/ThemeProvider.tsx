import React, { createContext, useContext, useEffect, useState } from 'react';
import type { BrandingConfig, SemanticTokens } from '@/types/platform';

type ThemeMode = 'system' | 'light' | 'dark';

interface ThemeContextValue {
    mode: ThemeMode;
    setMode: (mode: ThemeMode) => void;
    liveBranding: BrandingConfig;
}

const ThemeContext = createContext<ThemeContextValue | null>(null);

function buildCssVariables(light: SemanticTokens, dark: SemanticTokens): string {
    const toCss = (tokens: SemanticTokens) =>
        Object.entries(tokens)
            .map(([k, v]) => `--cp-${k.replace(/_/g, '-')}: ${v};`)
            .join(' ');
    const lightCss = toCss(light);
    const darkCss = toCss(dark);
    return `:root, [data-theme="light"] { ${lightCss} } [data-theme="dark"] { ${darkCss} } @media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) { ${darkCss} } }`;
}

export function BrandThemeProvider({
    branding,
    initialPreference = 'system',
    children,
}: {
    branding: BrandingConfig;
    initialPreference?: ThemeMode;
    children: React.ReactNode;
}) {
    const [mode, setModeState] = useState<ThemeMode>(initialPreference);
    const [liveBranding, setLiveBranding] = useState<BrandingConfig>(branding);

    useEffect(() => {
        setLiveBranding(branding);
    }, [branding]);

    useEffect(() => {
        if (typeof document === 'undefined') return;
        const stored = window.localStorage.getItem('cp_theme_mode') as ThemeMode | null;
        if (stored && ['system', 'light', 'dark'].includes(stored)) {
            setModeState(stored);
        }
    }, []);

    useEffect(() => {
        if (typeof document === 'undefined') return;
        const root = document.documentElement;
        if (mode === 'system') {
            root.removeAttribute('data-theme');
        } else {
            root.setAttribute('data-theme', mode);
        }

        let styleTag = document.getElementById('cp-brand-tokens') as HTMLStyleElement | null;
        if (!styleTag) {
            styleTag = document.createElement('style');
            styleTag.id = 'cp-brand-tokens';
            document.head.appendChild(styleTag);
        }
        styleTag.textContent = buildCssVariables(liveBranding.light_tokens, liveBranding.dark_tokens);
    }, [mode, liveBranding]);

    const setMode = (next: ThemeMode) => {
        setModeState(next);
        if (typeof window !== 'undefined') {
            window.localStorage.setItem('cp_theme_mode', next);
        }
    };

    return (
        <ThemeContext.Provider value={{ mode, setMode, liveBranding }}>
            {children}
        </ThemeContext.Provider>
    );
}

export function useBrandTheme() {
    const ctx = useContext(ThemeContext);
    if (!ctx) {
        throw new Error('useBrandTheme must be used inside BrandThemeProvider');
    }
    return ctx;
}
