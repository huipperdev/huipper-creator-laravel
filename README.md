# Creator Platform (Huipper PRD v1.0)

Production-aligned monorepo for **Creator Platform** — a mainstream creator subscription, content, paid access, persistent/paid messaging, Agora live streaming, private audio/video calling, and mobile platform.

## Repository Layout

| Directory | Purpose | Stack |
| :--- | :--- | :--- |
| `apps/web` | Public SEO website, Fan & Creator Web Studio, Admin Panel, REST `/api/v1`, Reverb WebSockets, Queue Workers | Laravel 13, PHP 8.3+, Inertia.js (SSR), React 19, TypeScript, Vite, PostgreSQL 17, Redis |
| `apps/mobile` | Native Fan & Creator Android/iOS client (no admin screens) | Flutter 3.47+ (Stable), Dart 3.13+, Riverpod, GoRouter, Dio, Secure Storage |
| `docs/adr` | Architecture Decision Records (Dual-ID schema, Dynamic Branding, Balanced Ledger, Native Catalog) | Markdown |
| `docs/openapi` | Versioned `/api/v1` OpenAPI 3.1 contract | YAML |
| `scripts` | Windows PowerShell 5.1 automation for services, local dev stack, and full test verification | PowerShell |

## Quick Start (Windows / Laragon Toolchain)

1. **Ensure Services (PostgreSQL 17, Redis, Mailpit) are running:**
   ```powershell
   .\scripts\setup-env.ps1
   ```
2. **Start Web, Vite, SSR, Queue Worker, and Reverb:**
   ```powershell
   .\scripts\dev.ps1
   ```
3. **Run Full Backend, Frontend, and Mobile Test Suites:**
   ```powershell
   .\scripts\test-all.ps1
   ```

## Core Security & Domain Invariants

- **Single Domain Layer**: Pricing, entitlements, role/permission policies, double-entry ledger entries, and state transitions execute exclusively inside `apps/web/app/Domains/*`.
- **Nonsequential Public IDs**: Internal `bigint` identity keys for relational joins; external ULID (`public_id`) identifiers on all routes, Inertia props, and JSON resources.
- **Integer Minor-Unit Accounting**: Monetary amounts are stored strictly as `bigint` minor units paired with ISO-4217 currency codes inside balanced append-only ledger journals.
- **Dynamic Semantic Branding**: Admin-published primary colors are contrast-checked (WCAG 2.2 AA) and propagated via CSS custom properties (Web/Admin/SSR) and `/api/v1/bootstrap` ETag tokens (Flutter) within 60 seconds without app recompilation.
