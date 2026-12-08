# ADR-0003: Append-Only Double-Entry Ledger & Native Store Catalog Gate

- **Status**: Accepted
- **Date**: 2026-12-08
- **PRD References**: Sections 12, 13, 14, 15 (`SUB-01..03`, `PAY-01..03`, `OUT-01..03`, `DATA-02..04`)

## Context

Creator Platform processes multi-channel digital commerce across Web (marketplace payment provider such as Stripe Connect) and Native Mobile (Apple StoreKit 2 & Google Play Billing) covering weekly/monthly subscriptions, PPV posts, locked messages, and paid outgoing messages.

## Decisions

1. **Append-Only Double-Entry Ledger per Currency**:
   - Every verified payment, settlement fee adjustment, refund, chargeback dispute, reserve hold, and creator withdrawal writes an immutable `journal_entries` record with `journal_lines` whose debits equal credits (`SUM(debit_minor) == SUM(credit_minor)`).
   - Affected `ledger_accounts` rows are locked in ascending `id` order (`SELECT ... FOR UPDATE`) inside the database transaction to prevent deadlocks and concurrent withdrawal double-spends (`INT-05`).
2. **Transactional Outbox**:
   - Payment verification, entitlement mutation, ledger posting, and `outbox_events` persistence execute in a single database transaction. Receipts, push notifications, and analytics dispatch asynchronously after commit.
3. **Per-Creator Native Catalog Readiness Gate (`Section 13`, `INT-14`)**:
   - Native mobile digital purchases never use a single shared global subscription SKU across creators and never embed an unapproved web checkout bypass inside Flutter.
   - Each creator plan version or native price tier maps via `provider_product_mappings` (`inactive | pending | ready | error`). Flutter only renders an active native purchase button when the mapping state is `ready`.
