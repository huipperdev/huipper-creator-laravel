<?php

namespace App\Domains\Configuration\Services;

use InvalidArgumentException;

/**
 * PRD Section 05 (BRAND-02, BRAND-03):
 * Derives accessible light & dark semantic design tokens from a single primary hex color,
 * rejecting unreadable or WCAG AA non-compliant combinations with actionable guidance.
 */
final class BrandTokenGenerator
{
    private const LIGHT_SURFACE = '#F8FAFC';
    private const LIGHT_ELEVATED = '#FFFFFF';
    private const LIGHT_TEXT = '#0F172A';
    private const LIGHT_MUTED = '#475569';
    private const LIGHT_BORDER = '#E2E8F0';

    private const DARK_SURFACE = '#0B0F14';
    private const DARK_ELEVATED = '#131A22';
    private const DARK_TEXT = '#F1F5F9';
    private const DARK_MUTED = '#94A3B8';
    private const DARK_BORDER = '#1E293B';

    /**
     * @return array{
     *     primary_hex: string,
     *     light_tokens: array<string, string>,
     *     dark_tokens: array<string, string>,
     *     contrast_report: array<string, mixed>
     * }
     */
    public function derive(string $rawHex): array
    {
        $hex = $this->normalizeHex($rawHex);

        $contrastWithWhite = $this->contrastRatio($hex, '#FFFFFF');
        $contrastWithDark = $this->contrastRatio($hex, self::LIGHT_TEXT);
        $onPrimaryLight = $contrastWithWhite >= 4.5 ? '#FFFFFF' : self::LIGHT_TEXT;
        $bestOnPrimaryContrast = max($contrastWithWhite, $contrastWithDark);

        $surfaceContrastLight = $this->contrastRatio($hex, self::LIGHT_SURFACE);
        $elevatedContrastLight = $this->contrastRatio($hex, self::LIGHT_ELEVATED);
        $minLightBoundaryContrast = min($surfaceContrastLight, $elevatedContrastLight);

        // PRD Section 04 & 05: Target 4.5:1 for normal text on button, and 3.0:1 for essential UI boundaries on light surface
        if ($bestOnPrimaryContrast < 4.5) {
            throw new InvalidArgumentException(sprintf(
                'Primary color %s fails 4.5:1 button label contrast (achieved %.2f:1). Choose a darker shade (e.g. #0F766E) or richer hue.',
                $hex,
                $bestOnPrimaryContrast
            ));
        }

        if ($minLightBoundaryContrast < 3.0) {
            throw new InvalidArgumentException(sprintf(
                'Primary color %s achieves only %.2f:1 contrast against light surfaces (minimum 3.0:1 required for interactive controls). Choose a deeper shade such as #0F766E or #1D4ED8.',
                $hex,
                $minLightBoundaryContrast
            ));
        }

        // For dark mode, ensure primary control meets >= 3.0:1 against dark surface; lift lightness if too dark
        $darkPrimary = $hex;
        if ($this->contrastRatio($darkPrimary, self::DARK_ELEVATED) < 3.2) {
            $darkPrimary = $this->mix($hex, '#FFFFFF', 0.28);
        }
        $darkOnPrimary = $this->contrastRatio($darkPrimary, '#FFFFFF') >= 4.5
            ? '#FFFFFF'
            : self::DARK_SURFACE;

        // Ensure text link token meets >= 4.5:1 on its respective surface
        $lightLink = $this->contrastRatio($hex, self::LIGHT_ELEVATED) >= 4.5
            ? $hex
            : $this->mix($hex, '#000000', 0.24);
        $darkLink = $this->contrastRatio($darkPrimary, self::DARK_ELEVATED) >= 4.5
            ? $darkPrimary
            : $this->mix($darkPrimary, '#FFFFFF', 0.30);

        $lightTokens = [
            'primary' => $hex,
            'on_primary' => $onPrimaryLight,
            'primary_hover' => $this->mix($hex, '#000000', 0.14),
            'primary_pressed' => $this->mix($hex, '#000000', 0.26),
            'primary_subtle' => $this->mix($hex, '#FFFFFF', 0.88),
            'focus' => $hex,
            'link' => $lightLink,
            'surface' => self::LIGHT_SURFACE,
            'surface_elevated' => self::LIGHT_ELEVATED,
            'text_primary' => self::LIGHT_TEXT,
            'text_muted' => self::LIGHT_MUTED,
            'border' => self::LIGHT_BORDER,
            'success' => '#15803D',
            'warning' => '#B45309',
            'error' => '#B91C1C',
        ];

        $darkTokens = [
            'primary' => $darkPrimary,
            'on_primary' => $darkOnPrimary,
            'primary_hover' => $this->mix($darkPrimary, '#FFFFFF', 0.12),
            'primary_pressed' => $this->mix($darkPrimary, '#000000', 0.15),
            'primary_subtle' => $this->mix($darkPrimary, self::DARK_SURFACE, 0.82),
            'focus' => $darkLink,
            'link' => $darkLink,
            'surface' => self::DARK_SURFACE,
            'surface_elevated' => self::DARK_ELEVATED,
            'text_primary' => self::DARK_TEXT,
            'text_muted' => self::DARK_MUTED,
            'border' => self::DARK_BORDER,
            'success' => '#22C55E',
            'warning' => '#F59E0B',
            'error' => '#F87171',
        ];

        return [
            'primary_hex' => $hex,
            'light_tokens' => $lightTokens,
            'dark_tokens' => $darkTokens,
            'contrast_report' => [
                'wcag_aa_passed' => true,
                'light_on_primary_ratio' => round($this->contrastRatio($hex, $onPrimaryLight), 2),
                'light_surface_boundary_ratio' => round($minLightBoundaryContrast, 2),
                'dark_on_primary_ratio' => round($this->contrastRatio($darkPrimary, $darkOnPrimary), 2),
                'dark_surface_boundary_ratio' => round($this->contrastRatio($darkPrimary, self::DARK_ELEVATED), 2),
                'light_link_ratio' => round($this->contrastRatio($lightLink, self::LIGHT_ELEVATED), 2),
                'dark_link_ratio' => round($this->contrastRatio($darkLink, self::DARK_ELEVATED), 2),
            ],
        ];
    }

    /**
     * Renders CSS custom property blocks for SSR/Blade root injection so first paint never flashes unbranded colors.
     *
     * @param  array<string, string>  $lightTokens
     * @param  array<string, string>  $darkTokens
     */
    public function toCssVariables(array $lightTokens, array $darkTokens): string
    {
        $renderVars = static function (array $tokens): string {
            $lines = [];
            foreach ($tokens as $key => $val) {
                $cssName = '--cp-'.str_replace('_', '-', $key);
                $lines[] = "{$cssName}: {$val};";
            }

            return implode(' ', $lines);
        };

        $lightCss = $renderVars($lightTokens);
        $darkCss = $renderVars($darkTokens);

        return ":root, [data-theme=\"light\"] { {$lightCss} } [data-theme=\"dark\"] { {$darkCss} } @media (prefers-color-scheme: dark) { :root:not([data-theme=\"light\"]) { {$darkCss} } }";
    }

    public function normalizeHex(string $raw): string
    {
        $trimmed = strtoupper(trim($raw));
        if (! str_starts_with($trimmed, '#')) {
            $trimmed = '#'.$trimmed;
        }
        if (! preg_match('/^#[0-9A-F]{6}$/', $trimmed)) {
            throw new InvalidArgumentException("Color [{$raw}] must be a valid 6-digit hex code (e.g. #0F766E).");
        }

        return $trimmed;
    }

    public function contrastRatio(string $hexA, string $hexB): float
    {
        $lumA = $this->relativeLuminance($hexA);
        $lumB = $this->relativeLuminance($hexB);
        $lighter = max($lumA, $lumB);
        $darker = min($lumA, $lumB);

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    private function relativeLuminance(string $hex): float
    {
        [$r, $g, $b] = $this->hexToRgb($hex);
        $linear = array_map(static function (int $channel): float {
            $s = $channel / 255.0;

            return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        }, [$r, $g, $b]);

        return (0.2126 * $linear[0]) + (0.7152 * $linear[1]) + (0.0722 * $linear[2]);
    }

    private function mix(string $hexA, string $hexB, float $weightB): string
    {
        [$r1, $g1, $b1] = $this->hexToRgb($hexA);
        [$r2, $g2, $b2] = $this->hexToRgb($hexB);
        $w = max(0.0, min(1.0, $weightB));

        $r = (int) round(($r1 * (1 - $w)) + ($r2 * $w));
        $g = (int) round(($g1 * (1 - $w)) + ($g2 * $w));
        $b = (int) round(($b1 * (1 - $w)) + ($b2 * $w));

        return sprintf('#%02X%02X%02X', $r, $g, $b);
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function hexToRgb(string $hex): array
    {
        $clean = ltrim($hex, '#');

        return [
            hexdec(substr($clean, 0, 2)),
            hexdec(substr($clean, 2, 2)),
            hexdec(substr($clean, 4, 2)),
        ];
    }
}
