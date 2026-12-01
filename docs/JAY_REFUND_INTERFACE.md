# Jay — Refund Policy Interface handover

Baseline: leader-provided `T4Y(1).zip` (integrated build, including migrations 0001–0004). This is an interface-only update, for integration with the leader's Codex workspace and Ivan's Customer Support & Dispute module.

## Modified and added files

- Modified `features/RefundPolicy.php`: searchable published policy history, scope filters, expanded tier details, existing template list, clearer publication form, original-purchaser ticket refund preview, existing request link, eligibility messaging, structured refund reason selection and optional rebooking guidance for three ticket-selection mistakes. Existing `policyTiers()` and `policyHandle()` are unchanged. The preview calls the existing `refundQuote()`; no alternative refund calculation or new submission endpoint is added.
- Modified `modules/Support.php`: ticket-specific GET view calls `refundPolicyTicketPreview()` instead of the old bare submission form. The existing refund submission handler now validates a reason selection and, for the three ticket-selection mistake reasons, redirects to the newly created case after the original transaction succeeds. The refund case detail shows the optional rebooking prompt to its owner. Refund calculation, authorization, state changes, decision and settlement logic remain unchanged. Coordinate these changes with Ivan.
- Added `assets/refund-reason.js`: scoped conditional details validation and label update for the existing refund form.
- Added `tests/jay_refund_interface_unit.php`: 130 isolated, stubbed checks using the original refund engine (no live DB).
- Added `docs/JAY_REFUND_INTERFACE.md`: this handover.

## Rules and integration

The existing immutable purchased policy, exact seconds thresholds, original/current session start comparison, fee rules, checked-in restrictions, cancellation and postponement exceptions remain authoritative. Preview is read-only, limited to the original purchaser, and uses the actual paid amount and fee. The existing `refund_create` action recalculates eligibility at submission, freezes the amount, and opens the same support case. Approval and simulated financial settlement remain under the existing Support and Booking handlers. Partial booking refunds continue as separate ticket-specific requests; no bulk refund operation introduced. Admin policy history is capped at the most recent 100 matches. Existing category scope validation remains server-side. New UI text is English; translations and browser testing remain pending.

## Database safety

No schema, migrations, config, app key, financial handlers or existing refund calculation rules changed. No installation, migration, live database connection or shared writes were performed during development. Preview/history queries are SELECT-only. Publishing a policy, creating templates, submitting a refund, approving/rejecting or settling a request still writes records as before. Do not exercise these actions on the shared database without leader approval. Do not run installers, migration or seed scripts.

## Apply and verify

Back up the current code outside htdocs. For the exact leader baseline, copy the four files from the changed-files ZIP into the same relative locations. If Ivan or Codex has edited overlapping files, merge the relevant functions rather than overwrite. Preserve private config, application key, SSL paths, and other files. A full source ZIP is provided for leader review; do not replace the leader's independently updated workspace wholesale.

From the T4Y root in PowerShell:

```powershell
C:\xampp\php\php.exe -l features/RefundPolicy.php
C:\xampp\php\php.exe -l modules/Support.php
C:\xampp\php\php.exe tests/jay_refund_interface_unit.php
C:\xampp\php\php.exe tests/unit.php
C:\xampp\php\php.exe tests/jay_booking_unit.php
C:\xampp\php\php.exe tests/jay_payment_unit.php
```

For browser acceptance use an isolated database only until the leader lifts the shared-database freeze. Admin: Customer care > Refund policies (list, template, publish). Customer: My bookings > paid booking > issued ticket > Request refund. Check actual purchased tiers, quote, denied access, existing request, and existing support submission and settlement. Confirm preview does not create a support case. Test narrow screens and the unchanged support queue. Live SQL and browser integration are not verified by stub tests; the current environment lacks PDO MySQL.

## Wrong-ticket rebooking follow-up (revision 2)

Customers explicitly select **Bought the wrong ticket** or **Other reason** and provide details. The selected wrong-ticket reason is stored as a text prefix in the existing `support_cases.description` field, not a new column. Other reasons preserve the existing description format, and legacy submissions without a reason selector default to Other. After successful submission, wrong-ticket requests open the existing case detail page, which asks whether the original purchaser wants to purchase another ticket. Yes opens the existing public event browser; No returns to the support queue. No automatic reservation, payment, ticket exchange, refund credit, price change or extra write is performed by these links. The prompt can appear again when the owner revisits a wrong-ticket case; no preference is persisted. Eligibility and submission remain controlled by the existing engine. This does not offer a rebooking prompt for ineligible tickets or classify free-text Other reasons automatically.

Revision 2 keeps the same four-file change list. The submission handler's only new behavior is reason validation/formatting, returning the new case ID and conditional redirect; no migration is needed. Offline tests cover reason validation, owner-only prompt rendering, the two existing routes, and integration wiring. Live browser and SQL tests are pending; coordinate acceptance with Ivan and the database owner on an isolated database.

## Eight refund reasons (revision 3)

The reason selector now offers exactly eight options: Bought the wrong ticket; Selected the wrong session or date; Selected the wrong ticket category; Accidental or duplicate purchase; Unable to attend the event; Personal emergency; Event postponed or rescheduled; Other reason. This supersedes the two-option selector in revision 2. All eight use the same existing `refund_create` action and purchased-policy engine; the selected reason is informational and cannot override eligibility, amount, approval or settlement. The postponed/rescheduled option does not assert that an event was actually postponed; the existing engine checks recorded event/session data. In revision 3 details were required (superseded by revision 4 below); the form advises against including sensitive personal or medical information.

The first three reasons redirect to the existing refund case after successful submission and offer an owner-only optional new-purchase prompt. Session/category errors display tailored advice to check session dates/times or categories/prices. All three Yes links use normal Explore Events navigation; No links return to Support. No automatic exchange, reservation or credit is introduced. The other five reasons do not trigger the prompt. All new descriptions now include the fixed reason label as a prefix in the existing text field, including Other (legacy submissions without a reason default to Other). Previously stored records are not rewritten; the revision 2 wrong-ticket prefix remains compatible. The maximum details input is 2400 characters, and the existing server-side 2500-byte total description limit remains enforced. No schema or migration changes.

Testing: 77 refund-interface checks, 22 booking checks, 32 payment checks and 9 original unit checks passed; all 81 PHP files passed lint. Tests were database-free. Live browser/SQL testing remains pending. The same four files constitute the complete change set against the leader baseline; coordinate overlapping Support.php changes with Ivan and the Codex integration owner.

## Conditional explanation (revision 4 — current)

The eight choices remain unchanged. Additional details may be omitted, empty or whitespace for the seven predefined reasons; Other reason requires a nonblank explanation, including legacy requests that default to Other. The browser label and required attribute update on selection, and PHP independently enforces the rule before any refund transaction starts. Optional explanations can still be provided. The existing 2500-byte total description limit and 2400-character form limit remain unchanged. Reason-only descriptions are stored in the existing support case description, with no blank line; old records with a reason prefix and details remain compatible. The first three reasons still trigger optional rebooking even without details. No refund engine, Support.php, database schema, migrations or settlement logic changed in revision 4.

Revision 4 modifies `features/RefundPolicy.php`, `tests/jay_refund_interface_unit.php`, and this handover, and adds `assets/refund-reason.js` compared with V3. The cumulative changed-files ZIP contains those four files plus the unchanged V3 `modules/Support.php` (five files against the leader baseline). Coordinate Support.php with Ivan. Offline validation passed: 130 refund checks, 22 booking checks, 32 payment checks, 9 original checks; JS syntax and conditional behavior checked with a stubbed DOM. No live database or browser integration was run.

## Revision 5 — current handover (supersedes earlier apply instructions)

Baseline for this delivery: `JAY_T4Y_Refund_Updated_v4.zip`, itself based on the leader's `T4Y(1).zip`. The full ZIP is a review build, not a merge of the leader's separate Codex workspace. The small ZIP is cumulative against the leader baseline. Merge overlapping changes with Ivan and the Codex owner instead of overwriting their newer work.

### Complete cumulative modified-file register (8 files)

| File | Compared with leader baseline | V5 purpose |
|---|---|---|
| `features/RefundPolicy.php` | Modified | Existing admin policy and customer preview views, localized labels, confirmation form, existing rebooking prompt and original-event links. |
| `features/RefundInterface.php` | New | Read-only quote breakdown/deadlines, status summary, reason classification/filtering, replacement navigation, tier-editor markup. |
| `modules/Support.php` | Modified | Validate explicit confirmation before refund transaction; redirect successful requests to existing case; render tracker and filter within existing authorized queue. No decision/settlement changes. |
| `assets/refund-reason.js` | New (updated from V4) | Existing conditional explanation, visual tier editor and scoped print action. |
| `assets/refund-interface.css` | New | Scoped responsive layout and print rules. |
| `app/i18n.php` | Modified | Extend existing `tr()` dictionary for English fallback, Bahasa Melayu, Simplified Chinese and Traditional Chinese; no replacement of the localization system. |
| `tests/jay_refund_interface_unit.php` | New (updated from V4) | Existing regression checks plus V5 isolated tests. |
| `docs/JAY_REFUND_INTERFACE.md` | New (updated from V4) | This handover and cumulative file log. |

### Behavior and implementation decisions

- The detailed breakdown reconciles integer-cent values to the existing `refundQuote()` result, including refundable fee and cancellation treatment. It is an estimate, not a settlement or new calculation engine. Previously submitted requests display their frozen estimate rather than a new breakdown using current policy data.
- The status tracker derives its display from existing `approval_status` and `financial_status`. Rejection and failed payouts are distinct from completion. Print uses the existing authorized case page and prints the request summary, excluding conversation and other page content. It does not generate a financial receipt or prove a payout.
- Customer confirmation is a required checkbox plus PHP validation before the existing transaction; after any successful submission the existing case page opens. Requests sent by a stale pre-V5 form must be reopened and confirmed. The existing eight reasons remain; details are optional except for Other. Reasons are stored with the same English text prefix for backward-compatible filtering; display uses translations. No user-entered free text is translated automatically.
- Wrong-ticket requests can browse events. Wrong-session/date and wrong-category requests offer the original public event's session and category listing when at least one active public category has inventory and sales are open; otherwise they fall back to Explore Events. Inventory is checked again in the normal booking flow. This does not preselect a replacement, reserve inventory, change payment or credit the expected refund.
- The visual tier editor serializes to the existing `tiers` input and preserves server validation, the zero-day tier, threshold ordering, rate limits and immutable version publication. With JavaScript unavailable the original text editor remains usable. Publication still writes using the original policy handler.
- Inclusive MYT ordinary tier deadlines use the later of original/current start, matching when a threshold can still be reached on either date. They are threshold references, not promises of eligibility; for unusual non-monotonic custom tiers the engine still decides the actual maximum applicable rate. Zero-day fallback is not shown as a deadline because the engine clamps negative elapsed seconds to zero. Current session start, whole days remaining, original start when present, and recorded postponement-window deadline are shown. Fees and exceptions can independently affect eligibility. The exact server-side calculation and quote remain authoritative.
- Reason filtering/search works within the already-authorized case list, not across all shared records. The administrator's existing 250-case cap is retained. Legacy descriptions without a recognized prefix remain unclassified; no migration or rewriting old records. General-support admin list retains its original columns and query. New refund presentation labels and validation prompts reuse the existing dictionary; older unrelated support messages, event content and user-entered text are not fully translated by this change.
- `app/domain.php`, `modules/Booking.php`, database schema/migrations, DB configuration and application key handling are unchanged byte-for-byte. Existing refund submission SQL, policy publication SQL, decision/settlement logic and access controls are unchanged. Only the confirmation guard, success destination and refund-specific presentation were added/updated. No DB or migration scripts were run. New replacement lookups are read-only.

### Verification

Local offline checks: 185 refund interface checks, 22 booking regression checks, 32 payment regression checks, 9 original units, 88 administrator navigation checks, syntax lint of all 82 PHP files, JavaScript syntax check. 21 headless Chromium checks used isolated fictional HTML/PHP fixtures (no database or network): conditional explanation/confirmation, localized labels, add/remove/duplicate/zero-day tier validation and serialization, 360px tier/tracker layout, scoped print action and print stylesheet. This is not full live browser/SQL testing. PHP environment has PDO but no MySQL driver, and no shared database was connected. Live end-to-end refund creation, policy publication, authorization, settlement and actual print dialog must be tested with Ivan and the leader on an isolated database. Translation wording should be reviewed by native speakers.

Apply the cumulative changed-files ZIP to a backup copy of the exact leader baseline; if V4 is already applied, it also replaces all changed V4 files. Do not blindly overwrite newer `Support.php` or `app/i18n.php`. The full archive excludes private configuration/key files and is for leader review, not for replacing his independent workspace. Do not run migrations or installers. From project root, execute the offline tests listed earlier and `C:\xampp\php\php.exe tests/admin_feature_navigation_smoke.php`. Verify acceptance locally using isolated data before approval to use the shared database.

## Revision 6 — review build (supersedes earlier handover)

Jay selected the customer-side improvements (same-booking multi-ticket selection and changed-amount reconfirmation), original payment information, pending request withdrawal, a simpler customer layout, and refund analytics. No additional admin policy editor features beyond V5 were requested. The complete archive is based on the supplied V5, not the leader's independent Codex changes. **Do not apply or test the new state-changing actions on the shared database before the leader and Ivan review and approve them.** No new schema or migrations, installation scripts or shared database operations were executed.

### Customer flow

1. Open an eligible purchased ticket from My Bookings. Select one or more eligible tickets from the same booking (up to 100, matching the existing event order limit). The selected ticket is checked by default; ineligible tickets are disabled. Each row shows its own authoritative estimated refund and a link to its individual terms. JavaScript enhances select-all and total; without it, the individual estimates and normal form still work.
2. Choose one of the existing eight reasons. The same reason applies to all selected tickets in a batch. Details remain optional except for Other. Confirm once. Technical breakdown, purchased policy, deadlines and original payment information are collapsible. The normal responsive CSS adapts automatically, without a view selector.
3. The original refund engine recalculates every selected ticket at a single server request timestamp, using its purchased policy. Displayed quote values are only a stale-form check, never the stored amount. If any quote differs, no cases are created and a refreshed preview asks for confirmation again; the customer must select their tickets again. If any ticket is no longer eligible, all changes roll back. The legacy single-ticket form remains compatible and uses the original recalculation; the new quote-match requirement applies to the new batch form. The original ownership, active request and confirmation checks remain. Event/session rows and selected tickets are locked, and duplicates or cross-booking selections are rejected. One existing support case per ticket is created, preserving the settlement model. A successful batch opens the first case with a message and a link to refund history; rebooking remains optional and separate from payment.
4. The payment section displays only the successful recorded original payment method and total booking payment, not bank details, payment credentials or an assumed refund destination. No actual transfer or timeline is promised; the existing payment and refund flows are simulations.
5. Withdrawal is a new candidate state transition, not a change to financial settlement. Only the original verified purchaser can explicitly confirm withdrawal of an ordinary open/in-review pending case with pending financial status, no payout attempt, no competing active refund, an unscanned refund-pending ticket from a paid order, a future scheduled session and a published/ongoing event. Cancellation-created or upgraded cases, cancelled/archived/postponed sessions or events, expired/checked-in tickets, approved/rejected cases and any payout attempt are excluded. Event/session/ticket/case locks and current locking checks precede updates. Existing `support_cases` enum values are reused: subject `Ticket refund (withdrawn)`, approval `none`, financial `none`, status `closed`; estimate and reason remain in history, ticket returns to `valid`, and `refund_withdrawn` audit record is added. A new distinct tracker label is derived from that exact marker. There is no new enum or table. This encoding is a design decision requiring leader/Ivan approval; other integrations must recognize it. It is not a rejection and the approval/settlement handlers remain unchanged. Concurrent database locking, deadlocks, cancellation/approval races, state restoration and access control require actual isolated TiDB acceptance before use. No refunds are paid by this action.

### Analytics

The existing Admin Analytics Sales & refunds section includes counts of cases submitted within the existing date/event filters, current pending/completed/withdrawn statuses and a reason breakdown. Counts are per ticket/case, not per booking or distinct customer. Older unmatched descriptions remain unclassified. The aggregate query projects only whitelisted reason prefixes, not personal explanations. Completed refund amount uses the existing completed-transaction time-series and its processed-date filter; it is deliberately not the frozen estimate or the same submission-date cohort. The new query and locking SQL have not been exercised on TiDB. No new export or settlement operation is added.

### Cumulative modified-file register — 11 files relative to `T4Y(1).zip`

| File | Baseline status | Purpose |
|---|---|---|
| `app/i18n.php` | Modified | Extend existing four-language dictionary with V5/V6 interface labels and validation messages. |
| `assets/refund-interface.css` | New | Scoped responsive/print and ticket-list styles. |
| `assets/refund-reason.js` | New | Conditional explanation, tier editor, print and multi-ticket total/selection. |
| `features/RefundPolicy.php` | Modified | Existing customer/policy pages; simpler collapsible details and same-booking selection. |
| `features/RefundInterface.php` | New | V5 display helpers; distinct withdrawn status and printable summary. |
| `features/RefundV6.php` | New | V6 selection/quote checks, payment read, withdrawal validation/transaction, read-only analytics. |
| `modules/Support.php` | Modified | Atomic batch submission using the existing refund engine, stale quote guard, new withdrawal action and detail/status presentation. Approval and payout handlers unchanged. |
| `shared/AdminAnalytics.php` | Modified | Include refund analytics in existing Sales & refunds section. |
| `tests/jay_refund_interface_unit.php` | New | V1–V6 offline rendering, policy and validation checks. |
| `tests/jay_refund_v6_workflow_unit.php` | New | Offline in-memory workflow simulation, including no-write rejection cases and withdrawal. |
| `docs/JAY_REFUND_INTERFACE.md` | New | Complete cumulative change log and acceptance instructions. |

No files removed. Source schema, migration files, configuration, `app/domain.php`, `modules/Booking.php`, event/session modules and existing refund decision/payout logic are unchanged. Compare and merge shared Support.php, i18n.php and AdminAnalytics.php with Ivan and the leader's latest separate workspace. The small archive is cumulative against T4Y(1).zip; backup and compare before applying, even if V5 is already installed.

### Offline verification and acceptance

Passed 244 refund interface checks, 14 in-memory workflow checks, 22 booking checks, 32 payment checks, 9 original unit checks, 88 administrator navigation checks, 16 administrator analytics checks, 84 PHP syntax checks, and JS syntax check. The in-memory workflow simulates the transaction and SQL dispatch, not the database engine, actual isolation or locking. No full browser test for V6 was run; prior V5 fixture results do not verify new controls. PHP has PDO but no MySQL driver. No network or shared DB access, migrations, or installer runs. The source-only ZIP excludes private key/config files. Native-speaker translation review remains advisable.

Run from an isolated source copy (PowerShell):

```
C:\xampp\php\php.exe tests/jay_refund_interface_unit.php
C:\xampp\php\php.exe tests/jay_refund_v6_workflow_unit.php
```

Leader/Ivan acceptance on an isolated database: compare current Codex states and enum mappings; test two eligible categories under different policies, selecting one/all and no selection; no-JS and mobile layouts; stale amount and partial failure rollback; duplicate/cross-owner requests; confirmation before withdrawal; pending/approved/failed/completed/cancelled/archived/checked-in/expired requests; concurrent withdrawal versus decision/cancellation/check-in and subsequent cancellation-generated full refund; original case/estimate and audit preservation; resubmit withdrawn ticket only if currently eligible; correct aggregate grouping and completed payout amount; translations and permissions. Do not run migrations or write to shared database unless explicitly authorised. This is an offline-verified review build, not production approval.
