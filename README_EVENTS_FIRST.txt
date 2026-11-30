T4Y - Events-first and unified booking sign-in patch

Apply to the exact T4Y(2).zip source snapshot or review/merge into your team's newer branch.
1. Back up or commit your existing work, then create a feature branch.
2. Extract this ZIP to a temporary folder. Copy the listed paths to C:\xampp\htdocs\T4Y, keeping subfolders intact. If teammates changed a listed file, merge instead of overwriting.
3. Start Apache and MySQL in XAMPP. Open http://localhost/T4Y/ and hard refresh.
4. No database schema migration, database reset, config change, .git replacement or credentials are included.

Expected flow: guest opens home -> events -> Book now -> booking_signin -> one portal link -> login -> verified customer returns to selected event booking. Existing authenticated customers skip the gateway. Regular sign-in routes users to an authorised workspace; Staff use Staff ID, other roles use email. Existing MFA and privileged password recovery policy retained. Event return expires in 30 minutes and is cleared when browsing back to home/event details.

Tests: PHP lint, offline portal UI, mock role authentication, customer navigation and throttle tests passed. Full XAMPP/MySQL, real accounts, MFA and browser end-to-end were not run here. Original SICC background image is not included in this workflow patch.

Manual test: browse as guest; view details; click Book now; click portal; test invalid credentials then verified customer; confirm booking event is unchanged. Repeat as already signed-in customer, unverified customer, staff, organiser and admin. Test sign-in with MFA if enabled. Test deactivated account. Test old login links redirect to one form.

Changed paths:
index.php
app/auth.php
app/login_ui.php
modules/UserAccount.php
features/MFA.php
modules/Event.php
modules/Booking.php
assets/style.css
tests/portal_ui_smoke.php
tests/role_login_smoke.php
