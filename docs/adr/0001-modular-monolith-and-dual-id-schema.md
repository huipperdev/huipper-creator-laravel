# ADR-0001: Modular Domain Monolith & Dual-ID PostgreSQL Schema

- **Status**: Accepted
- **Date**: 2026-12-08
- **PRD References**: Sections 02, 26, 27 (`ROLE-01..04`, `DATA-01..05`)

## Context

Creator Platform serves four synchronized surfaces (Public SEO SSR Web, Authenticated Fan/Creator Web, Admin Console, and Flutter Android/iOS) that must share one authoritative business-rule layer for identity, entitlements, subscriptions, media access, messaging, live/calls, and double-entry financial accounting.

## Decisions

1. **Modular Monolith (`apps/web/app/Domains/*`)**:
   - All business logic resides in 14 explicit domain modules (`Identity`, `Configuration`, `Creator`, `Social`, `Content`, `Subscription`, `Commerce`, `Ledger`, `Payout`, `Messaging`, `RealtimeRtc`, `Referral`, `ModerationSupport`, `Reporting`).
   - Web Inertia controllers and `/api/v1` REST controllers are thin transport adapters invoking shared domain actions and policies.
2. **Dual-ID PostgreSQL Strategy (`DATA-01`)**:
   - Every relational table uses `bigint generated always as identity` as its internal primary key for compact B-tree indexes and fast foreign-key joins without UUIDv4 random page splits.
   - Every externally addressable entity carries a unique, indexed `public_id char(26)` (ULID — lexicographically sortable, nonsequential, URL-safe). External URLs, Inertia props, WebSocket payloads, and `/api/v1` JSON resources expose only `public_id`.
3. **UTC & Integer Minor Units (`DATA-05`, `PAY-02`)**:
   - All timestamps use `timestamptz` stored in UTC.
   - All monetary amounts use `bigint` minor units paired with explicit ISO-4217 `currency char(3)`. Floating-point arithmetic on money is prohibited.
4. **Non-Destructive Retention**:
   - Account deletion anonymizes/removes personal profile fields according to retention schedules while preserving immutable financial ledger entries, order receipts, moderation actions, and audit logs.
