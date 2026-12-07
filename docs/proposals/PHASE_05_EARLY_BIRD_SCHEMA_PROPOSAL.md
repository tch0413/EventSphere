# Phase 05 — Early Bird discounts schema proposal

**Status:** Pending team approval. This proposal has not been executed. No database connection, SQL statement, or migration was used for this implementation.

Early Bird offers reuse the existing `promotions` and `promo_redemptions` model. Phase 01's proposed promotion category enum does not include Early Bird, and the current schema has no booking deadline. The application keeps Early Bird creation and checkout disabled until both schema requirements below are present; other promotion categories do not depend on these additions.

## Proposed additions

- Extend `promotions.campaign_category` to include `early_bird`, preserving all existing enum values and rows.
- Add nullable `promotions.booking_deadline DATETIME`. Require a value for Early Bird campaigns and require it to be after `starts_at` and no later than `ends_at`.
- No new redemption table is needed. Existing `promo_redemptions` provides total and per-customer redemption counts.

## Behavior after approval

Admins and authorized Organizers can configure automatic percentage offers from 5% to 10%, with the existing minimum spend, maximum discount, validity dates, event scope, and redemption limits. Organizers remain limited to events they operate. Checkout only considers an Early Bird offer before its booking deadline and revalidates the deadline, eligibility, discount amount, and usage limits before payment. The existing campaign discount ledger and one-discount-per-booking rule remain in force.

Deploy this only after the Phase 01 promotion campaign schema is separately approved and installed. Until then, existing seasonal, custom, creator, and other campaigns remain on their existing compatibility path; Early Bird is unavailable.
