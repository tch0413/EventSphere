T4Y - Admin Dashboard Cleanup Patch
Base: T4Y(2).zip plus T4Y_events_first_patch.zip (November 28, 2026).

Install:
1. Back up C:\xampp\htdocs\T4Y (and check for teammates' overlapping edits).
2. Extract this ZIP into a temporary directory. Copy its contents into the
   existing T4Y project, preserving paths. Replace only matching patch files
   after reviewing differences. Do not replace the entire T4Y directory.
3. Open http://localhost/T4Y/ with Apache/MySQL running. Sign in as Admin.
   Press Ctrl+F5; visit Dashboard, Analytics, Financial overview, Event overview.
4. Check sidebar links and analytics filters/drill-down/zoom. Log out and test
   customer navigation and booking sign-in flow.

Changed production files:
 app/layout.php - Admin sidebar across existing admin workspace routes; uses
 existing responsive sidebar CSS, retains account/language menus and public nav.
 shared/Dashboard.php - Four summary metrics and management shortcuts on overview;
 other existing metrics and event/finance details on separate dashboard views.
 shared/AdminAnalytics.php - Admin-only overview; filter and detail return links
 keep the analytics tab selected.

No schema migration, database import, config change or new dummy data required.
No authentication, booking or unrelated module code replaced by this patch.
Test files: tests/admin_dashboard_smoke.php (new); tests/customer_navigation_smoke.php
(updated admin navigation expectation).
Offline syntax, mocked rendering, customer navigation, analytics and zoom smoke
checks passed on PHP 8.4. Live XAMPP/MySQL and browser visual testing not performed.
Use the existing app's data and login credentials.
