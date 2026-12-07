# Phase 04 — Percentage bundle offers schema proposal

**Status:** Pending team approval. This proposal has not been executed. No database connection, SQL statement, or migration was used for this implementation.

The existing `bundle_offers` and `bundle_components` tables support fixed-price bundles tied to one session. They cannot represent event-scoped percentage offers, validity periods, minimum paid-ticket quantities, or redemption limits. The existing fixed-price flow remains intact.

## Proposed additions

- Allow `bundle_offers.session_id` and `bundle_offers.price` to be `NULL` for percentage offers; retain their current values and fixed-price behavior for legacy rows.
- Add nullable `bundle_offers.event_id BIGINT UNSIGNED` to scope an offer to one event. `NULL` means any eligible event. Add a foreign key to `events(id)`.
- Add nullable `bundle_offers.discount_percent DECIMAL(4,2)`, `starts_at DATETIME`, `ends_at DATETIME`, and `max_uses INT UNSIGNED`; require these values for percentage offers in application validation. The supported discount range is 3–8%.
- Add `bundle_offers.minimum_quantity INT UNSIGNED`, with percentage offers requiring at least two eligible paid tickets.
- Create `bundle_redemptions` with `id`, `bundle_offer_id`, `order_id`, `user_id`, and `created_at`; make `order_id` unique to enforce one bundle discount per booking, and index `bundle_offer_id` for redemption-limit checks. Add foreign keys to the offer, booking order, and user.

Percentage offers apply to the eligible paid-ticket subtotal for a single event/session booking. Eligibility and usage are checked again while confirming payment. Existing inventory and capacity controls remain authoritative. Organizers may manage only offers scoped to events they operate; Admin offers may target a selected event or all eligible events.

Until every required column and the redemption table are approved and installed, percentage offer management and automatic checkout application remain disabled with an explanatory notice. Existing session-based fixed-price offers continue to work.
