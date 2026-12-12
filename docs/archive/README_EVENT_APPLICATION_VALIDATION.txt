T4Y — Event application validation patch
Based on T4Y(2).zip + events-first and admin-dashboard patches previously supplied.

INSTALL
1. Back up C:\xampp\htdocs\T4Y outside htdocs. If teammates have changed modules/Event.php since the supplied version, merge rather than overwrite it.
2. Extract this ZIP to Downloads. Copy the contents (modules, assets, tests and this README) into C:\xampp\htdocs\T4Y, maintaining the structure.
3. Replace matching files only after checking for conflicting changes. No Git or SQL import required.
4. Start Apache; start MySQL if using local MySQL. Keep your current database configuration. Open http://localhost/T4Y/ and Ctrl+F5.

CHANGES
- A proposed start must be in the future in Malaysia time (Asia/Kuching). End must be later than start and at least 120 minutes after start, including overnight/multi-day requests. Calendar confirmation and server submission enforce the rules. Changing start after choosing end requires revalidation; invalid end is highlighted and submission blocked.
- Venue selection is explicit. Submit is disabled if no active positive-capacity venues are configured. No dummy venues are inserted. Admin must configure a real bookable venue and verified capacity under Venue Management; the public floor directory is informational, not the live venue table.
- Required fields, title/category/description/remarks limits, contact phone (7–15 digits, common separators), integer attendance, selected staffing quantities (1–100 each, 200 total, inherited limits) are validated. Empty staffing is allowed. Chinese and other Unicode titles are accepted.
- Active venue, capacity, confirmed/blocked timeslot, parent/subdivision conflicts and setup/teardown are checked server-side at submission and approval. Requests remain pending and do not reserve a venue before approval. The existing venue mutex is used; application checks use locking reads. Edits/withdrawals use row locks. Closed applications do not show review actions. Verified customers/organisers may apply; approval also checks an active verified applicant. Existing role-grant-on-event-approval behavior is unchanged.
- Domain validation failures on submission redirect to the form with a warning and retain entered details in the signed-in session. Browser feedback is immediate for date/capacity/required-field issues. A valid submit disables its button to reduce double clicks. This is not a guarantee of server-side idempotency.
- No changes to ticket purchase duration, event categories schema, organiser registration, login, dashboard, DB configuration or existing database records. No new opening-hours, lead-time or maximum-duration business rules assumed.

TESTS
From VS Code terminal (PowerShell), if desired:
& 'C:\xampp\php\php.exe' tests/event_application_validation_unit.php
& 'C:\xampp\php\php.exe' tests/event_application_phase2_smoke.php
PHP lint, JS syntax, 32 validation assertions with mock venue queries, and existing application UI smoke test passed in the build environment. No live MySQL/TiDB or browser interaction test was performed. On your own system test with an active venue, a verified account, and future dates, then test approval. Use a test database or coordinate any test records with teammates if using a shared cloud database. SQL locking compatibility and cross-module concurrency must be tested on the actual database. No automatic seed/install required.
