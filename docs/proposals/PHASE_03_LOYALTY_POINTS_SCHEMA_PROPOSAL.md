# Phase 03 — Loyalty points schema proposal

**Status:** Pending team approval. This proposal has not been executed. No database connection, SQL statement, or migration was used for this implementation.

The existing `reward_programs` and `reward_ledger` tables support basic earning and redemption. The implementation uses the current schema as a compatibility fallback; expiry controls and source-linked accounting stay disabled until all proposed columns are present.

## Proposed additions

- Add `reward_programs.points_expiry_days SMALLINT UNSIGNED NOT NULL DEFAULT 0`. A value of `0` means points do not expire; supported application values are 0–3650.
- Add nullable `reward_ledger.expires_at DATETIME` for the expiry instant of an earning or restored allocation. Existing ledger rows should remain `NULL` and therefore retain their current non-expiring behavior.
- Add nullable `reward_ledger.source_ledger_id BIGINT UNSIGNED` to associate redemptions and refund reversals with the earning entry they consume.
- Add nullable `reward_ledger.reverses_ledger_id BIGINT UNSIGNED` to associate restored points with the redemption entry they restore.
- Add indexes for `(user_id, expires_at)`, `source_ledger_id`, and `reverses_ledger_id`. Optional self-referencing foreign keys should use restrictive deletion behavior so ledger history cannot be cascaded away.

The `reward_ledger.reference_key` uniqueness remains the idempotency constraint. The new references are not unique because an earning can be consumed in multiple redemptions and a redemption can be restored across multiple ticket refunds.

## Behavior after approval

The application can configure expiry in Admin loyalty settings, exclude expired points from the spendable balance, consume earliest-expiring allocations first, and restore points against their original earning/redemption entries. Restored points retain the source earning's expiry instant. Existing rows remain non-expiring.

Until all four columns are installed through the team's separately approved migration, the Admin UI explains that expiry is unavailable and existing ledger operations continue using the legacy schema. Partial installation does not enable the new queries.
