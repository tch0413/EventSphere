# Phase 02 — Creator promo codes (proposal only)

**Status:** Pending database approval. No SQL or migrations have been run.

The existing promotions table and booking redemption flow can represent creator campaigns without separate creator accounts or commission records. The Phase 01 proposal at [PHASE_01_PROMOTION_CAMPAIGNS_SCHEMA_PROPOSAL.sql](./PHASE_01_PROMOTION_CAMPAIGNS_SCHEMA_PROPOSAL.sql) now also proposes:

- Nullable `promotions.creator_name VARCHAR(120)` and nullable `promotions.creator_platform` (`instagram`, `tiktok`, `youtube`, `facebook`, `x`, or `other`). Creator campaigns require a name in application validation; non-creator campaigns leave both fields null. The platform is optional.
- An index on `(campaign_category, creator_name)` for creator campaign lookup.
- No extra redemption table or creator data model. Redemption counts use `promo_redemptions`; the redeemed discount total is derived from successful `booking_orders.discount_total` records.

Creator campaigns accept percentage discounts only, restricted to 3–5%. They reuse existing minimum spend, maximum discount, validity, usage limits, event/category eligibility, and per-customer controls. Seasonal and custom campaign behavior is retained. The booking flow continues to permit only one monetary discount per booking.

The current schema does not contain the Phase 01 metadata or the proposed creator fields. Campaign creation and the enhanced checkout rules remain gated until the database proposal has been approved and applied by the team. Do not execute the proposal as part of this phase.
