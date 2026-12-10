# EventSphere authentication update

Base: EventSphere_Auth_Base.zip, archive commit acff5e06c750f133ee5f787119bad9bde8cc1493. This update implements the approved authentication UI and account logic without replacing unrelated modules or importing data.

## Behavior

- One shared login. Customer, Organiser and Administrator use email; Staff use their issued login Staff ID (the `users.staff_id` value, not a different display-only account reference).
- Customer and Organiser can register directly; staff/administrator roles cannot be publicly registered. A normalized email identifies one user record. Duplicate registration is rejected inline; self-service workspace addition is removed. Existing role assignments are preserved and only authorised administrators can grant additional public roles. Duplicate roles and privileged self-grants are rejected.
- Existing authenticated dual-role users choose a workspace after any required MFA/password-change checks. Sign out and log in again to change workspaces. Booking-return behavior is retained.
- One Forgot password interface. Customer/Organiser use registered email; Staff use exact issued Staff ID plus registered email. Recovery checks the selected role and Staff ID, requires email OTP, expires after five minutes, rate-limits resend to 60 seconds, and permits at most five code attempts. Successful recovery revokes sessions and outstanding challenges, preserves MFA, and never creates a new account. Administrator recovery remains a separate authorised process; its option explains this and does not issue public recovery codes. Existing mixed privileged accounts are excluded from self-service recovery; the supplied database has no mixed staff/admin accounts.
- Staff overview now has four tabs: Staff account, Staff permission, Staff tasks, Staff shifts. Legacy administrator reset POST is rejected and the GET route redirects to Staff overview. Initial staff provisioning and mandatory first-login password change remain unchanged.
- Registration keeps three steps and consent-based customer preferences; organiser preferences are not collected. Existing registration email-verification and change-email verification behavior is retained. Change-email conflicts are displayed within the field, including database uniqueness conflicts.
- Existing four-language UI, navy/gold theme, authentication throttling, CSRF, password rules, and MFA safeguards retained. The OTP entry and new password remain separate stages rather than combining them into one mockup screen.

## Apply with Git (PowerShell, XAMPP)

Make sure you have a clean working tree; do not overwrite someone else's uncommitted changes. In `C:\xampp\htdocs\T4Y`, fetch and update your main branch according to the team's workflow, then create a feature branch. Use `git apply --check` first; if it fails, do not force the patch. Reconcile with the teammate's current changes.

```powershell
cd C:\xampp\htdocs\T4Y
git status -sb
git fetch origin
git switch main
git pull --ff-only origin main
git switch -c tan-auth-workspaces
git apply --check "$env:USERPROFILE\Downloads\EventSphere_Auth_Update.patch"
git apply "$env:USERPROFILE\Downloads\EventSphere_Auth_Update.patch"
git diff --check
git status -sb
```

If you use the ZIP instead, its `changed-files/` folder contains the exact replacement/addition files relative to T4Y. Do not apply both methods. Do not replace database.local.php, app.key, vendor, or the SQL database. No schema migration is required: supplied SQL already has unique users.email, unique users.staff_id, composite user_roles primary key, unique account codes and auth_email_otps.

## SMTP setup before live recovery

The existing `app/mailer.php` uses PHPMailer and Gmail SMTP for OTP, not the ordinary development mail queue. Install Composer dependencies in the project with `composer install` (or the deployment's normal dependency step). Configure the existing external mail configuration path, `EVENTSPHERE_MAIL_CONFIG`, to a PHP file outside the public document root. It must return an array with `sender` (the authorized mail sender address) and `app_password` (the provider's existing app password). Use a real mailbox you control, keep credentials out of Git and do not put them in htdocs. Test with a real test inbox on the authorized server. The existing registration and change-email verification links still use the existing mail queue; the update does not migrate that queue to production delivery.

## Verify locally

```powershell
& 'C:\xampp\php\php.exe' tests/auth_workspace_registration_unit.php
& 'C:\xampp\php\php.exe' tests/email_otp_unit.php
& 'C:\xampp\php\php.exe' tests/admin_account_workspace_unit.php
& 'C:\xampp\php\php.exe' tests/staff_credentials_unit.php
& 'C:\xampp\php\php.exe' tests/workspace_selection_unit.php
& 'C:\xampp\php\php.exe' tests/role_login_smoke.php
node tests/uam_password_countdown_unit.cjs
```

Open the local application and test with private test accounts: registration of each public role; same email and uppercase email duplicate; confirm the Workspaces tab is absent and stale workspace-add requests cannot change roles; sign out and choose both workspaces for existing dual-role accounts; change email to an existing address; staff recovery with correct and incorrect ID/email; expired, incorrect and replayed codes; MFA after password reset; four staff tabs and old reset URL. For SMTP, test actual receipt, resend and expiry. Do not use genuine customer records for testing. Do not deploy until these runtime tests pass.

## Validation performed

PHP syntax checks for edited PHP files and JavaScript syntax checks for edited JS passed in the Linux test environment (PHP 8.4.24). Sixteen targeted offline suites passed, including the new actual registration and role-add handler fixture and existing OTP/MFA mock fixture. The legacy `uam_email_change_smoke.php` fails with missing `verifyCsrf()` in both the original archive and modified version; duplicate-email rejection was independently exercised in the new fixture. No live MariaDB/XAMPP instance or configured SMTP sender was available, so actual database transactions, mail receipt, and browser deployment acceptance still need local verification. The SQL dump and production secrets are not included or modified.
