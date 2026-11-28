T4Y — Administrator feature workspace patch
============================================
Base: T4Y(2).zip with the events-first, admin-dashboard, event-application-validation and floor-directory-navigation patches applied in that order.

INSTALL
1. Back up your current C:\xampp\htdocs\T4Y folder outside htdocs. Keep private config and storage files private.
2. Extract this ZIP into a temporary folder. Check if teammates have edited any overlapping files since the base above; merge their changes instead of overwriting them.
3. Copy the extracted contents into C:\xampp\htdocs\T4Y, preserving the relative paths. Replace only matching files from the patch after checking conflicts. Do not replace the whole project folder.
4. Start Apache and use your existing configured database connection. Refresh with Ctrl+F5. Sign in as administrator.

CHANGES
- Feature-based expandable sidebar: Insights; Events & venues; Ticket operations; People & staffing; Customer care; Rewards & offers.
- Dedicated screens for booking records, issued tickets, payment attempts, complimentary ticket issuance, and QR/manual admission/history.
- Separate event application and event directory; event editing, status, translations and sessions are separate record-detail views.
- Separate venue list, add/edit venue, layouts, layout form, unavailable periods and block form.
- Separate lists/forms for sessions, ticket types, staff shifts, account creation, role assignment, permissions, password reset, organiser assignment/revocation, support, refund policies, loyalty, promotions and bundles.
- Analytics grouped into sales/refunds, attendance and breakdown. Existing filters, detail links, chart zoom, PDF exports and backend authorization remain.
- Administrator-only CSS, larger labels, readable text, narrower two-column forms on desktop and single-column forms on narrow screens.
- New navigation labels are English unless the existing translations cover them. No new full translation catalogue.
- Lists retain existing record limits; new ticket/payment lists show the latest 100. Pagination is not added.

DATABASE
No SQL migrations, configuration, credentials or records included. Existing queries and mutation rules retained; new ticket/payment queries are read-only. No installation script needs to be run. Test against your existing configured database before distributing to teammates. New task links change only presentation; module handlers retain their authorization/CSRF checks.

TESTING
CLI PHP syntax and isolated tests passed (admin feature navigation, admin dashboard, customer navigation, venue directory selector, event application validation, booking unit tests and analytics smoke tests). Empty-data feature views were rendered with stubs; this is not a live browser or database test. Existing translations are retained, but new labels may be English. No claim of complete browser visual verification.

Manual checklist: browse as guest, login as admin, expand each group, open lists and add/edit screens, confirm existing rows and links, check back navigation, filter analytics and export a report. Check user creation/deactivation, venue creation/availability, event approval, checkout and support on test records only. Avoid testing mutations on real or shared production records unless coordinated.
