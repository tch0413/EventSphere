# Phase 09 - Consolidated customer rewards and promotions schema proposal

**For:** Tan's review  
**Status:** Proposal only. No database connection, SQL execution, migration, or schema change was performed for this review.

## Recommendation

Treat Phases 01, 02, and 05 as one additive promotion-schema package: Phase 02 adds no fields beyond Phase 01, and Early Bird adds one campaign category plus its deadline. Keep Phase 03 (loyalty expiry/source accounting) and Phase 04 (percentage bundle offers) as separate, independently gated packages. The existing booking, payment, redemption, and refund columns remain the financial snapshots and idempotency foundation; this proposal does not add a competing discount ledger.

Do not execute the Phase 01 SQL file as-is without first establishing which changes are already present in the target database. The live schema state is intentionally unknown.

## Review of the Phase 01-05 proposals

| Phase | Proposal contents | Compatibility, overlap, and dependency |
|---|---|---|
| 01 - Campaigns | Promotion description/category, creator metadata, spend/cap/per-user rules, application mode, event-category scope, creator attribution, and supporting indexes/FKs. | Additive to the existing `promotions` and `promo_redemptions` tables. Requires `event_categories` to exist before adding the category FK. The base [`schema.sql`](../../database/schema.sql) does not create that catalog; existing migration [`0002_event_category_catalog.sql`](../../database/migrations/0002_event_category_catalog.sql) does, with [`0003_event_category_seed.sql`](../../database/migrations/0003_event_category_seed.sql) supplying initial values. |
| 02 - Creator codes | Creator name/platform, 3-5% percentage rules, and attribution/reporting behavior. | No separate schema change: `creator_name`, `creator_platform`, the creator category, and the supporting index are already in Phase 01. Keep creator identity as campaign metadata; do not introduce creator accounts, commission tables, or a duplicate redemption model. |
| 03 - Loyalty | Program expiry days; ledger expiry, source-earning, and reversed-redemption links; supporting indexes and optional self-FKs. | Independent of the promotion and bundle alterations. Existing ledger rows remain valid as non-expiring with `expires_at = NULL`; existing `reference_key` uniqueness remains the idempotency constraint. The source/reversal references must not be unique because consumption/restoration can be partial. |
| 04 - Percentage bundles | Nullable legacy session/price fields; event scope, percentage/validity/usage/quantity fields; and a bundle-redemption table. | Extends the existing fixed-price `bundle_offers` table without replacing `bundle_components`. New percentage-only fields should remain `NULL` on legacy fixed-price rows. The offer FK requires the existing `events` table; the redemption FKs require existing `booking_orders` and `users`. |
| 05 - Early Bird | Add `early_bird` to campaign category and add a booking deadline. | Depends on Phase 01. Fold the enum value into the Phase 01 category alteration and add `booking_deadline` in the same promotion package; a later second enum alteration is unnecessary. |

## Consolidated target requirements

### A. Promotions, creator codes, and Early Bird

Extend `promotions` with the Phase 01 fields, retaining the proposed compatibility defaults:

- `description TEXT NULL`
- `campaign_category ENUM` containing `seasonal`, `special_campaign`, `creator`, `welcome`, `anniversary`, `event_specific`, `early_bird`, and `other`; default existing rows to `other`
- `creator_name VARCHAR(120) NULL`
- `creator_platform ENUM('instagram','tiktok','youtube','facebook','x','other') NULL`
- `minimum_spend DECIMAL(12,2) NOT NULL DEFAULT 0.00`
- `maximum_discount DECIMAL(12,2) NULL`
- `per_user_limit INT UNSIGNED NULL`
- `application_mode ENUM('manual','automatic') NOT NULL DEFAULT 'manual'`
- `event_category_id BIGINT UNSIGNED NULL`
- `created_by BIGINT UNSIGNED NULL`
- `updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`
- `booking_deadline DATETIME NULL`, required by application validation only for Early Bird

Retain the existing unique promo-code hash and `max_uses` column. Add the Phase 01 indexes and FKs only after checking for existing index/constraint names and confirming that `event_categories.id` and `users.id` have matching types. Keep `promo_redemptions.order_id` unique; add the proposed `(promotion_id, user_id)` index for usage checks.

The application remains responsible for creator percentage bounds (3-5%), Early Bird bounds (5-10%), deadline ordering, and the existing promotion eligibility and usage rules. Do not rewrite existing campaign values during migration. In particular, campaigns outside newly accepted percentage ranges require a reviewed data disposition before activation, not silent normalization.

### B. Loyalty points

Extend `reward_programs` with `points_expiry_days SMALLINT UNSIGNED NOT NULL DEFAULT 0`. Extend `reward_ledger` with nullable `expires_at DATETIME`, `source_ledger_id BIGINT UNSIGNED`, and `reverses_ledger_id BIGINT UNSIGNED`.

Add indexes on `(user_id, expires_at)`, `source_ledger_id`, and `reverses_ledger_id`. If the team approves self-referencing FKs, use restrictive deletion behavior so ledger history cannot be cascaded away. Retain the existing unique `reference_key`; do not make either source-link column unique. Historical ledger rows should remain untouched and `NULL` expiry continues to mean non-expiring.

### C. Percentage bundle offers

On `bundle_offers`, make `session_id` and `price` nullable while preserving their values for existing fixed-price offers. Add nullable `event_id BIGINT UNSIGNED`, `discount_percent DECIMAL(4,2)`, `starts_at DATETIME`, `ends_at DATETIME`, `max_uses INT UNSIGNED`, and `minimum_quantity INT UNSIGNED`. Keep the percentage-specific columns `NULL` on fixed-price records; application validation must require them for percentage offers and enforce 3-8%, at least two eligible paid tickets, and a valid time window.

Create `bundle_redemptions` with an identifier, `bundle_offer_id`, `order_id`, `user_id`, and `created_at`; make `order_id` unique and index `bundle_offer_id`. Add restrictive FKs to the offer, booking order, and user. This preserves the existing fixed-price bundle flow and makes percentage-redemption recording idempotent for a booking.

## Cross-feature invariants and unresolved decisions

- `booking_orders` already stores one `discount_source`, `discount_ref`, `discount_total`, and the subtotal/fees/grand total snapshot. Preserve this as the authoritative confirmed price snapshot; no duplicate snapshot table is proposed.
- The existing payment attempt key and ledger reference key are unique; promo redemption is unique per order, and the proposed bundle redemption is also unique per order. A replay of the same payment attempt should remain a no-op.
- Separate promo and bundle redemption tables cannot, by themselves, prevent one order from receiving rows in both tables. The current one-discount rule therefore depends on the application selecting and recording exactly one source in the booking transaction. If Tan requires a database-level cross-source constraint, that needs a separately reviewed shared redemption design; it is not included here.
- Global/per-customer usage limits require transactional revalidation/serialization when payment is confirmed. A unique order key prevents duplicate recording but does not alone prevent concurrent oversubscription of a campaign or bundle.
- The Phase 04 proposal leaves the nullability/default for `minimum_quantity` unspecified. This consolidated recommendation makes it nullable for legacy rows and requires a valid value for percentage offers in application validation.
- The target database's current migration state is unknown. A deployment owner must inventory installed columns, indexes, constraints, and existing campaign values first. Do not apply a second `ADD COLUMN`/constraint operation where an equivalent Phase 01/02/05 change is already installed.

## Suggested approval and deployment order

1. Confirm the target database baseline and whether event-category migrations `0002` and `0003` are installed; verify existing promotion values and constraint/index names.
2. Approve and stage the combined promotion package (Phase 01 + Phase 02 reuse + Phase 05 Early Bird) as an additive migration.
3. Approve and stage the loyalty package (Phase 03) and percentage-bundle package (Phase 04) separately. They do not depend on one another.
4. Back up and rehearse each approved migration against a representative staging copy. Preserve all existing booking, payment, redemption, and ledger rows; verify foreign-key compatibility and counts after each package.
5. Deploy/enable each application feature only after its complete schema readiness check passes. Do not enable a partially installed feature.

These are review and rollout recommendations only, not executable migration instructions.
