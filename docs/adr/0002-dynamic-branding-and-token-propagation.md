# ADR-0002: Dynamic Semantic Branding & 60-Second Cross-Surface Propagation

- **Status**: Accepted
- **Date**: 2026-12-08
- **PRD References**: Sections 04, 05, 24 (`BRAND-01..04`, `APP-01..02`)

## Context

Administrators must be able to preview, publish, and roll back brand identity (display name, logos, SEO metadata, and global primary accent color) so every platform-controlled UI surface across Public SSR Web, Fan/Creator Web, Admin Console, Branded Emails, and Flutter Android/iOS updates within 60 seconds without recompiling code, while rejecting inaccessible color combinations.

## Decisions

1. **WCAG 2.2 AA Contrast Validation & Token Derivation (`BRAND-02`)**:
   - When an admin previews or publishes a `primary_hex` color, `BrandTokenGenerator` calculates relative luminance and derives accessible light and dark semantic token palettes (`primary`, `onPrimary`, `primaryHover`, `primaryPressed`, `primarySubtle`, `focus`, `link`, `surface`, `surfaceElevated`, `textPrimary`, `textMuted`, `border`, `success`, `warning`, `error`).
   - Primary accent choices that cannot achieve at least `4.5:1` contrast with derived `onPrimary` text or `3:1` interactive boundary contrast are rejected with actionable contrast guidance.
2. **Versioned Draft -> Publish -> Rollback Lifecycle (`BRAND-04`)**:
   - Configurations are versioned monotonically (`config_version`) with optimistic concurrency (`expected_version`) so stale admin edits cannot silently overwrite newer publications.
3. **Propagation Mechanics**:
   - **Web & Admin & SSR**: Root Blade/SSR shell injects `--cp-*` CSS custom properties for the active `config_version`; Inertia shared props carry `branding` metadata; `ConfigPublished` broadcasts on Reverb to update open browser tabs within seconds.
   - **Flutter Mobile**: Consumes `GET /api/v1/bootstrap` with `ETag` (`"cfg-v{version}"`) on cold start, foreground resume, Reverb invalidation event, and a 60-second foreground conditional polling timer, persisted locally as last-known-good offline fallback.
