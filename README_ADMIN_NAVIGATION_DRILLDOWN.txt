Tickets4You - Admin dashboard drill-down and consistent navigation
Apply AFTER T4Y_admin_feature_workspace_patch.zip (and its prerequisites).
Back up the project; merge any teammate changes to the same files rather than overwrite them.
Copy contents into C:\xampp\htdocs\T4Y preserving paths. Refresh Ctrl+F5.
No SQL migration, installer, database reset, or Git operation required.

Changes:
- Overview metrics are full native links: Events -> event directory; Pending proposals -> applications filtered to pending/under_review; Bookings -> booking list; Active users -> active account list.
- Pending filter can be cleared on the application page; language selection retains it.
- Admin top bar consistently displays Dashboard, Explore events, Floor directory, language and account controls; old duplicate management menus do not reappear on public pages.
- Public pages retain public layout with direct Dashboard return link; customer workspace unchanged.
- Card hover/focus and quick-action contrast improvements. Other analytics/finance metrics remain informational.

Local checks (PHP CLI, mocked data; no live database or browser):
  php tests/admin_navigation_drilldown_smoke.php
  php tests/admin_dashboard_smoke.php
  php tests/admin_feature_navigation_smoke.php
  php tests/customer_navigation_smoke.php
  php tests/event_application_validation_unit.php
  php tests/application_directory_smoke.php
Manual verification: click each overview card, check selected filters and counts, switch between Dashboard/Explore events/Floor directory, check mobile nav and keyboard tab/Enter, sign out and check guest header.
