# Huipper Creator Platform — Production Handoff & Operations Runbook (PRD Sections 32–36)

## 1. Architecture & Monorepo Map
- `apps/web/`: **Laravel 13.45** (PHP 8.3.33) + **Inertia.js v3** + **React 19** + **TypeScript 6** + **Vite 8 SSR** + **Sanctum v4.5** + **Reverb v1.14** + **PostgreSQL 17.4** + **Redis 5.0**.
- `apps/mobile/`: **Flutter 3.47.9** (Dart 3.13.7, Riverpod 3, Dio 5, Secure Storage 11) for Fans & Creators (no native admin screens, no web-checkout WebView bypass).
- `docs/openapi/v1.yaml`: Complete OpenAPI 3.1 REST contract for `/api/v1/*`.
- `scripts/`: Windows PowerShell 5.1 automation (`setup-env.ps1`, `dev.ps1`, `test-all.ps1`).

## 2. Database Schema (PostgreSQL 17, UTC, Dual-ID ULID)
All 62+ operational tables use `bigIncrements('id')` internally, `char('public_id', 26)` ULIDs externally, `timestampTz` UTC timestamps, and `bigInteger` minor units with ISO-4217 currency:
- **Identity & Governance (M1)**: `users`, `user_consents`, `user_devices`, `user_restrictions`, `staff_permissions`, `account_deletion_requests`, `brand_configurations`, `mobile_clients`, `platform_settings`, `audit_logs`, `idempotency_keys`, `outbox_events`.
- **Content, Media & Moderation (M2)**: `categories`, `upload_sessions`, `media_assets`, `creator_profiles`, `creator_username_redirects`, `creator_applications`, `creator_review_events`, `posts`, `post_versions`, `post_media`, `stories`, `story_views`, `entitlements`, `follows`, `post_likes`, `post_bookmarks`, `comments`, `reports`, `moderation_actions`, `moderation_appeals`.
- **Commerce, Ledger & Payouts (M3)**: `payment_gateways`, `subscription_plans`, `subscription_plan_versions`, `provider_product_mappings`, `quotes`, `orders`, `payment_attempts`, `subscriptions`, `provider_webhook_events`, `ledger_accounts`, `journal_entries`, `journal_lines`, `refunds`, `disputes`, `payout_destinations`, `payout_requests`.
- **Communication & Growth (M4)**: `conversations`, `messages`, `message_attachments`, `message_purchase_links`, `live_sessions`, `live_participants`, `live_chat_messages`, `call_sessions`, `call_participants`, `referral_programs`, `referral_codes`, `referral_attributions`, `referral_qualifying_events`, `referral_rewards`, `notifications`, `email_templates`, `support_tickets`, `support_ticket_replies`, `cms_pages`, `cms_page_revisions`.
- **Operations & Hardening (M5)**: `integration_configs`, `export_jobs`, `backup_reconciliation_drills`.

## 3. Local Pilot Seed Credentials (Local/Staging Only)
Run `php artisan migrate --seed` (idempotent):
- **Owner Admin** (Web `/admin` only): `admin@creatorplatform.local` / `AdminLocal#2026!`
- **Approved Creator** (`@aria_creates`): `creator@creatorplatform.local` / `CreatorLocal#2026!`
- **Fan** (`@rafiul_fan`): `fan@creatorplatform.local` / `FanLocal#2026!`
- **Default Local Mobile Client Key**: `cp_pub_local_default_client`

## 4. PRD Acceptance & Integration Matrix (`UAT-01..20` & `INT-01..14`)

| ID | Requirement / Scenario | Automated Verification |
| --- | --- | --- |
| `UAT-01..03` | Auth, consent, non-enumerating recovery, MFA, mobile admin denial, last-owner protection | `FoundationSecurityAndAuthTest` |
| `UAT-04` | Dynamic branding WCAG AA contrast validation, publish, rollback, `<=60s` propagation, zero hardcoded hexes | `BrandTokenGeneratorTest`, `BrandingAndMobileBootstrapTest`, Flutter `widget_test.dart` |
| `UAT-05..07` | Creator onboarding/approval, private chunked upload + EXIF strip + 5-min signed URLs, 4-mode posts + UTC schedule, 24h stories + 30d archive | `ContentCommunityAndModerationTest` |
| `UAT-08..09` | Weekly/monthly subscriptions, PPV posts, balanced double-entry ledger, period-end cancel, scoped refunds preserving independent PPV grants | `CommerceLedgerAndPayoutTest` |
| `UAT-10..11` | 1:1 messaging UUID dedupe, Mode A locked creator unlock, Mode B fan pay-to-send non-guaranteed reply disclosure | `CommunicationAndGrowthTest` |
| `UAT-12..13` | Agora live streaming (`public`/`followers`/`subscribers`, 60s reconnect), Free 1:1 audio/video calls (30s timeout, mutual video upgrade) | `CommunicationAndGrowthTest` |
| `UAT-14` | Referrals (30-day window, non-cash rewards, refund reversal), cross-device notifications, XSS-safe branded email, support IDOR, versioned CMS | `CommunicationAndGrowthTest` |
| `UAT-15..20` | Admin RBAC capability isolation, Mobile App module key rotation/handoff, Analytics KPIs, Encrypted integration secrets, OWASP headers | `FoundationSecurityAndAuthTest`, `BrandingAndMobileBootstrapTest`, `OperationsHardeningAndDrillsTest` |
| `INT-01` | Payment webhook replay deduplication & single ledger posting | `CommerceLedgerAndPayoutTest` |
| `INT-04` | Paid message post-payment delivery failure compensation (auto refund + support ticket) | `CommunicationAndGrowthTest` |
| `INT-05` | Atomic `FOR UPDATE` payout withdrawal preventing concurrent overdraws | `CommerceLedgerAndPayoutTest` |
| `INT-08` | Moderator live termination immediately revoking joins/tokens + audit log | `CommunicationAndGrowthTest` |
| `INT-11` | Disabling payment gateway blocks new checkouts while keeping webhooks active | `CommerceLedgerAndPayoutTest` |
| `INT-12` | Permissioned formula-safe CSV exports (`=`, `+`, `-`, `@` neutralized) | `OperationsHardeningAndDrillsTest` |
| `INT-13` | Backup/restore & webhook-replay ledger reconciliation drill | `OperationsHardeningAndDrillsTest` |
| `INT-14` | Native mobile store catalog readiness gate suppressing unready purchase CTA | `CommerceLedgerAndPayoutTest`, Flutter `widget_test.dart` |

## 5. Production Operations Checklists
1. **Scheduled Cron Jobs**: Run Laravel scheduler (`* * * * * php artisan schedule:run`) to execute `posts:publish-scheduled` every minute (UTC).
2. **Queue & Reverb Workers**: Run Supervisor-managed `php artisan queue:work` (media processing, outbox, notifications) and `php artisan reverb:start`.
3. **Backup & Reconciliation Drill**: Run PostgreSQL `pg_dump --format=custom` daily and execute `/admin/analytics` -> **Run Reconciliation Drill** (`INT-13`) after every staging restore.
4. **Secret Rotation**: Rotate provider credentials exclusively via `/admin/integrations` (AES-256-CBC encrypted at rest) and mobile client keys via `/admin/mobile-app` (48h overlap window).
