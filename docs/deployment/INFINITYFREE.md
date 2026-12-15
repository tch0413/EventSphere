# InfinityFree hosted demonstration

Use only synthetic academic demo data; do not use real customer or payment information on this hosting setup. Public HTTPS does not establish encryption of the separate database connection. The provider's account-internal database service may not support verified TLS. Do not enable the internal DB acknowledgement for real operational data.

## Private configuration

1. Back up the active database and all of `htdocs` locally. Keep these backups private. Preserve the old database until rollback is no longer needed; do not discard online records when switching datasets.
2. Use the account's exact MySQL host, database name, username and password. See `config/database.hosted.example.php`; populate `config/database.local.php` privately. Set `DB_MODE=hosted_demo` and explicitly set `HOSTED_DEMO_INTERNAL_DB_ACK=1` only for the accepted internal-demo transport. If the host supports verified TLS, configure a readable trusted `DB_SSL_CA`; failed verification is not retried without TLS. Shared mode retains its mandatory verified TLS and local mode retains its loopback restriction.
3. Retain the existing application key and `APP_KEY_FILE` (or protected `storage/app.key`). Do not replace, generate or commit a different key for existing signed/encrypted records. Set `T4Y_BASE_URL` to the real HTTPS `index.php` URL. Environment variables still take precedence. Hosted sessions always use Secure cookies.
4. Do not upload local development locks, demonstration opt-in markers, private credentials, test fixtures, SQL exports, seeders, migration scripts or operational worker scripts. CLI development and operational worker guards remain unchanged and refuse hosted targets. Verify the applied migrations against the matching release before switching code.

## Files and deployment

- Export the reviewed Git commit to a fresh staging folder. Upload application code (`app`, `assets`, `features`, `modules`, `shared`, `index.php`, `config.php`, `config/database.php`, `config/development.php` and necessary dependencies). Preserve private `config/database.local.php`, any configured external mail/key files, and runtime storage and uploaded assets. Review differences before replacing server-specific files; do not delete unknown remote files blindly. Install locked Composer dependencies locally before deployment where needed (`composer install --no-dev`); PDF rendering has separate optional locked dependencies under `shared/report-pdf`. Check PHP version, extensions, file limits and transfer results.
- Preserve the working InfinityFree `.htaccess` HTTPS redirection and access restrictions. Compare with the current root `.htaccess`, including the blocks for configuration, Composer metadata, dotfiles, scripts, tests, dumps and keys. Keep `config/.htaccess` and `storage/.htaccess` access denials. Do not blindly copy Apache directives unsupported by the hosting plan. Test HTTP to HTTPS redirection, non-indexed directories, and denied direct access to private files before permitting use. Do not leave a public diagnostic endpoint.
- Use a maintenance window or a separate test site where practical; updating PHP files in place is not atomic. Test the homepage, admin and other role logins, registration, booking, QR validation, reports and permission enforcement. If the upgrade fails, restore the backed-up code and matching private settings; if writes were made, reconcile the data before any database rollback.

## Email and jobs

Security email uses PHPMailer with authenticated SMTP on port 587 and STARTTLS. The existing mail configuration requires a private file outside both application and document roots (override via the `EVENTSPHERE_MAIL_CONFIG` environment variable if supported). Retain or configure this file through an authorised private hosting path. If unavailable, security email must fail closed; never enable the local verification bypass or expose OTPs in logs or public files. Test with a real controlled mailbox, not a `.test` address. Queued email and automated lifecycle jobs need a supported authorised worker; this patch does not provide one on free hosting. Free hosting does not offer cron or shell access; do not expose CLI scripts over HTTP to compensate.

## Offline verification

From the repository root on the development computer, run `php tests/hosted_demo_config_unit.php`, `php tests/shared_database_config_unit.php`, `php tests/local_worker_gate_unit.php`, and `php tests/uam_direct_password_demo_unit.php`. These are configuration/guard and regression checks, not a hosted connectivity test. Do not point development tests at the hosted database.
