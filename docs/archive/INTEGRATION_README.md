# Tickets4You / EventSphere - Integrated Build

## Integration overview

This build combines the latest committed team contributions
from GitHub main with enhanced Event Management, Session
Scheduling, Staff Task Management and Refund Protection.

## Working environment

- Workspace: C:\xampp\htdocs\T4Y
- Local URL: http://localhost/T4Y/index.php
- Centralized database: eventsphere_db
- Database platform: TiDB Cloud
- Development environment: VS Code and XAMPP

## Database migrations

The following migrations passed isolated TiDB testing:

1. 0001_booking_payment_providers.sql
2. 0002_event_category_catalog.sql
3. 0003_event_category_seed.sql
4. 0004_staff_tasks.sql

Only the designated database maintainer should execute migrations
against the centralized database.

## Verification results

- Secure MariaDB CLI connection: Passed
- Secure PHP PDO connection: Passed
- Database advisory locking: Passed
- Migration execution: 4 of 4 passed
- Database table count: 48 upgraded to 50
- Migration reapplication: All 5 entries skipped correctly
- Backup recovery: 48 tables and 84 records restored
- Record-count comparison: Zero unexpected differences
- Event Management smoke test: 14 of 14 assertions passed

## Security precautions

- Never commit config/database.local.php.
- Never commit storage/app.key.
- Never share database passwords through GitHub.
- Never run installation or demo seed scripts on the shared database.
- Back up the centralized database before executing migrations.
- Preserve the existing shared application key.

## Known limitations

- Full browser and role-based integration testing remains pending.
- Payment and refund settlement remain simulated.
- Concurrent booking behavior requires further validation.
- Event image functionality is not included.
- Additional session ENUM values and poster columns are deferred.
- Automatic staff shift and task rescheduling is not implemented.
- Recovery verification compares record counts, not every field.

## Deployment status

Local integrated system preparation and isolated TiDB migration
rehearsal have been completed.

The main centralized database upgrade and final GitHub main
integration remain pending.
