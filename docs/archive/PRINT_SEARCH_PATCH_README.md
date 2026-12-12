# EventSphere — Print Preview and Live Search patch

Base: EventSphere_20261211-125130(1).zip. Copy the folders into the existing project root, overwriting only files in this patch. Keep the existing database, config files, storage/app.key, and .git directory. No SQL migration is required.

## What changed
- Dedicated preview pages for admission tickets, receipts and PDF reports. Print / Save as PDF opens the browser print dialog. Admission QR is prepared before printing and rendered as an image in the print output. Refund summary opens a preview dialog. Excel and CSV remain downloadable.
- Existing GET searches refresh after a 250 ms typing debounce, retain filters and use server-side authorization. Results highlight the literal substring ignoring case, with native browser search highlights or a mark fallback. Clearing the input restores the unsearched view.
- SQL uses bound literal substring matching, including names and IDs, rather than wildcard patterns or exact ID matching. Existing role and owner scopes remain. Customer event search runs before its existing 200-result limit. Booking/payment pagination uses record_page rather than overwriting the routing page.

## Verification
- PHP syntax checks across app, modules, features and shared application files (84 files before adding the new focused test).
- Existing offline tests: jay_booking_unit, admission_control_offline, admin_account_workspace_unit, care_dashboard_ui_unit, insights_consolidation_unit, admin_feature_navigation_smoke, report_export_unit, report_preview_unit, customer_ticket_qr_unit.js. New live_search_unit.php.
- Chromium fixture: mocked search response updates case-insensitive name/reference results, preserves focus, clears results, highlights matches; print PDF fixture contains ticket text and QR image, excludes controls.
- Existing to02_event_booking_offline.php also fails in the original archive at the booking/payment tab URL assertion; unchanged here. This environment lacks a configured MariaDB database and PHP PDO MySQL driver, so no authenticated end-to-end or hosted test was performed. Actual database integration, language variations and real deployment should be checked locally.

## Local verification
1. Back up or commit your current changes. Copy patch folders into C:\xampp\htdocs\T4Y, preserving existing config/database and application key.
2. Hard refresh (Ctrl+F5). Test a name, lowercase and uppercase substring, reference ID, no match, clearing, and pagination.
3. Customer: My Tickets > View tickets > Print / save ticket PDF. Check ticket and QR on preview, then click Print / Save as PDF, check the browser preview, and save. Open the saved PDF directly before printing/sharing it.
4. Test receipt, refund summary, administrator and organiser reports. Check authorised roles and existing filters.
5. Run php tests/live_search_unit.php and node tests/customer_ticket_qr_unit.js.
