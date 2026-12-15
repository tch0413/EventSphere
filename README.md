# EventSphere — SICC Integrated Event Management System

**Version 1.1.0 · Academic mini project · PHP / MySQL-compatible database**

EventSphere is a web-based event management application for the Sabah International Convention Centre (SICC), Kota Kinabalu, Sabah, Malaysia. It connects event organisers, customers, operational staff and administrators through a shared system for event applications, venue availability, ticket booking, simulated payment, admission, staffing, customer care, rewards and reporting.

> **Demonstration only:** EventSphere is an academic software prototype, not an official SICC ticketing service or a production payment platform. All payments and refund settlements are simulated. Never enter actual card numbers, online banking credentials, payment OTPs or other real financial information. Venue details and capacities are application records, not independent confirmation of venue approval or availability.

## Contents

- [System overview](#system-overview)
  - [Functional modules](#functional-modules)
  - [Supporting and integrated features](#supporting-and-integrated-features)
- [Technology stack](#technology-stack)
- [Installation on Windows and XAMPP](#installation-on-windows-and-xampp)
- [Demo accounts](#demo-accounts)
  - [Login instructions](#login-instructions)
- [Email and background operations](#email-and-background-operations)
- [User guide](#user-guide)
- [Customer workspace](#customer-workspace)
- [Organiser workspace](#organiser-workspace)
- [Staff workspace](#staff-workspace)
- [Administrator workspace](#administrator-workspace)
- [Important operating rules](#important-operating-rules)
- [Interface and language support](#interface-and-language-support)
- [Project structure](#project-structure)
- [Testing and troubleshooting](#testing-and-troubleshooting)
- [Repository maintenance and release packaging](#repository-maintenance-and-release-packaging)
- [Security and known limitations](#security-and-known-limitations)
- [Development team](#development-team)


## System overview

### Functional modules

EventSphere consists of the following eight official project modules. These names are used consistently in the project documentation. Menu labels, implementation files and individual features may use shorter or more specific names; these do not represent additional official modules.

| Official module name | Implemented purpose |
| --- | --- |
| User Account Module | Shared sign-in, customer/organiser registration, staff onboarding, profile management, role and permission management, email-based recovery and MFA. |
| Venue Management Module | SICC venue and floor directories, capacity and layout records, availability calendars, blocking and reservation holds. |
| Booking Management Module | Session and ticket selection, quantities, temporary reservations, eligible discounts, simulated checkout, receipts, issued tickets and booking admission QR. |
| Event Category Management Module | Event classification and category maintenance, separate from ticket categories. |
| Event Management Module | Event details, scheduling, sales periods, ticket categories, allocations, prices, eligibility settings, publication, event status transitions and performance reporting. |
| Customer Support and Dispute Management Module | Support conversations, evidence, refund review, disputes, appeals, FAQ and service-level monitoring. |
| Event Request Management Module | Organiser applications for SICC events, venue and staffing requirements, application tracking, review, revisions, withdrawal and approval decisions. |
| Staff Task Management Module | Staff task assignment, progress updates, shift scheduling and operational responsibilities, subject to account and event permissions. |

#### Supporting and integrated features

The following capabilities are documented to explain how the system operates across its eight official modules. They are features, not additional official project modules. This grouping describes functional relationships rather than assigning development ownership.

| Feature | Implemented purpose |
| --- | --- |
| Admission control | Signed QR validation, partial group admission, restricted-category confirmation, manual admission and history. Connects booking records with authorised staff operations. |
| Rewards and offers | Loyalty points, promotional campaigns, automatic eligible discounts and ticket bundles used during eligible booking workflows. |
| Analytics and reporting | Administrator overview, sales and attendance analytics, report previews and exports, and organiser event performance. |
| Recommendations and notifications | Saved events, personalised suggestions, in-app notices and queued operational notifications. |
| Smart operations | Live venue/ticket availability, configurable application approval rules, expiring holds and automatic event lifecycle processing. |

### User roles

| Role | Typical activities |
| --- | --- |
| Visitor (not signed in) | Browse eligible public events and SICC information, explore venue/floor directories, open event details and begin sign-in or registration. |
| Customer | Book tickets, view bookings and admission QR codes, save events, use eligible rewards and request help or refunds. |
| Organiser | Submit SICC event requests, manage authorised event details and campaigns, review sessions, ticket categories and shifts, and inspect event performance. |
| Staff | Manage assigned tasks and shifts, perform authorised admission or support duties, and view the floor directory. |
| Administrator | Review event applications, manage event/venue/account records, supervise staffing, bookings, customer care, rewards, automation and reports. |

Visitor is an unauthenticated access state, not an additional registered account role. Access is determined by the active account role, event assignments, staff category permissions and record ownership. Not every menu or action is available to every account.

## Technology stack

| Layer | Technology |
| --- | --- |
| Server-side application | PHP 8.x; PHP 8.3 is the recommended local development baseline. |
| Browser interface | HTML, CSS, vanilla JavaScript and bundled Bootstrap assets. |
| Database | MySQL-compatible MariaDB/MySQL, InnoDB, UTF-8 (`utf8mb4`), PHP PDO with prepared statements. |
| Local web server | Apache and MariaDB/MySQL through XAMPP. |
| PHP packages | Composer; PHPMailer and mPDF, with versions locked by `composer.lock`. |
| QR processing | Local QR rendering and bundled JavaScript QR decoding (`jsQR`). |
| Reporting | Application-generated Excel (`.xlsx`), CSV and PDF/print workflows. |
| Version control | Git and GitHub. |
| Application time zone | `Asia/Kuching` (Malaysia time, UTC+8). |
| Currency | Malaysian ringgit (MYR / RM). |

This repository is a PHP application using a MySQL-compatible database. It is not a Node.js, Laravel, React or PostgreSQL application. A different database engine or serverless runtime would require a compatibility review and potentially code changes.

## Installation on Windows and XAMPP

### Requirements

- XAMPP with Apache, MariaDB/MySQL and PHP 8.3 or another version compatible with the locked dependencies.
- PHP extensions required by the application and dependencies, including `pdo_mysql`, `openssl`, `mbstring`, `gd` and `zlib`; let Composer check platform requirements.
- Git, Composer and a modern browser. Node.js is useful for JavaScript development tests, not required to serve ordinary PHP pages.
- A matching EventSphere V1.1.0 database export (schema and data), supplied privately by the project team, and the matching application key where existing encrypted/signed records are involved.

The source archive does not include the team's full operational/demo database, private application key, SMTP credentials or installed Composer `vendor/` directory. Obtain these through an authorised setup process. A GitHub ZIP does not include `.git` history and is not a working Git clone.

### 1. Obtain the source code

For a new Git-connected installation, open PowerShell:

```powershell
cd C:\xampp\htdocs
git clone https://github.com/tch0413/EventSphere.git EventSphere
cd EventSphere
```

If you already have the Git-connected project, do not clone over it. Open its existing folder and inspect `git status -sb` and `git remote -v` before updating. The folder name `EventSphere` is recommended; existing `T4Y` installations can still work if their configured URL matches their folder.

Alternatively, extract the release source ZIP into `C:\xampp\htdocs\EventSphere`. Verify that `index.php` is directly inside that folder, not inside an extra nested directory.

### 2. Install PHP dependencies

From the project root:

```powershell
composer install
composer check-platform-reqs
```

Make sure Composer uses the intended XAMPP PHP installation. If necessary, inspect `php -v` and `php --ini`, or use the XAMPP PHP executable explicitly when running PHP scripts. Do not run `composer update` merely to install the release; it changes resolved dependency versions.

For direct PDF report downloads, the separate optional PDF renderer also needs its own dependencies. From the project root, run:

```powershell
composer --working-dir=shared/report-pdf install
```

Without this renderer, the report interface can use browser print / Save as PDF rather than promising a direct PDF file.

### 3. Start the server and import the matching database

1. Open XAMPP Control Panel. Start Apache and MySQL.
2. Open `http://localhost/phpmyadmin/` (adjust the port if needed).
3. Create a database named `eventsphere_db` with a UTF-8-compatible collation such as `utf8mb4_unicode_ci`, if the supplied SQL does not create it itself.
4. Select the intended database and import the matching V1.1.0 SQL dump using phpMyAdmin's **Import** tab. Check whether the dump contains `CREATE DATABASE` or `USE` statements first.
5. Confirm the import completed successfully and inspect the tables. Use the account information supplied privately by the project team.

Back up an existing database before importing or upgrading. Do not import an older baseline or demo dump over existing operational records. The included `database/schema.sql` and `database/migrations/` are development baselines and migration history, not a replacement for the current release's populated database export. The CLI installer, migration tools and seeders have explicit development isolation checks; do not bypass them to initialise or update the operational database. If the matching SQL export is unavailable, request it or arrange a separate authorised development setup rather than assuming the schema alone provides a complete working system.

### 4. Configure the database and local URL

Copy the example file **only if** no private configuration already exists:

```powershell
if (-not (Test-Path config/database.local.php)) {
    Copy-Item config/database.example.php config/database.local.php
}
```

Edit `config/database.local.php` to match your installation. Example for a default local XAMPP database only:

```php
<?php
return [
    'DB_MODE' => 'local',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_NAME' => 'eventsphere_db',
    'DB_USER' => 'root', // local XAMPP example, not a hosting configuration
    'DB_PASSWORD' => '', // replace if your local database has a password
    'DB_SSL_CA' => '',
    'APP_KEY_FILE' => '',
    'T4Y_BASE_URL' => 'http://localhost/EventSphere/index.php',
];
```

`T4Y_BASE_URL` is an existing internal configuration name, not the product name. It must match the actual installation, particularly for generated email links. Environment variables override values in the private configuration. The local mode requires a loopback database host. For an authorised remote MySQL-compatible database, shared mode additionally requires a named password-protected account, `eventsphere_db`, a readable trusted CA certificate and the matching private application key. Do not reuse the local root example for hosted environments.

### 5. Restore the application key securely

The default key path is `storage/app.key`; a private absolute path can be supplied with `APP_KEY_FILE`. The application expects a base64-encoded 32-byte key. Restore the matching key privately for an existing database. Do not replace it with a new random key when preserving existing encrypted information or signed admission data. Do not paste its contents into chat, README, GitHub issues or public configuration.

### 6. Open the application

Visit [http://localhost/EventSphere/index.php](http://localhost/EventSphere/index.php).

Check the public homepage, sign in with an authorised demo account, and inspect the relevant workspace. Use the language selector as required. If pages load but email-dependent flows do not work, see the email section below. If there are no events, check that the matching data was imported and that the events are published with eligible current/future sessions.

## Email and background operations

## Demo accounts

The following accounts are provided for system demonstration and testing.

| Role | Email / Staff ID | Password |
| --- | --- | --- |
| Customer 1 | `JPO@gmail.come` | `Jpo1234_Organizer` |
| Customer 2 | `rafiq.mahmud@example.com` | `Es7!076c296f8a0de3f35cf2a0df` |
| Organiser | `JPO@gmail.com` | `Jpo1234_Organizer` |
| Staff | `SA00002` | `OngWenHui_2026` |
| Administrator | `admin@eventsphere.test` | `EventSphere_Admin1234` |

### Login instructions

1. Open the EventSphere login page.
2. Enter the email address or Staff ID and corresponding password.
3. Select Sign In to access the corresponding workspace.
4. Sign out before accessing another demo account.

> These accounts are strictly for academic demonstration and testing in an isolated demo environment. Do not use these credentials in production.

### Security email (OTP and MFA)

The current security-email sender uses PHPMailer with Gmail SMTP, STARTTLS on port 587. It requires an authorised sender and App Password stored outside both the project directory and web root. On the recommended XAMPP layout the default path is `C:\xampp\eventsphere-secrets\mail.php`; an absolute path may be specified through `EVENTSPHERE_MAIL_CONFIG`.

The private PHP configuration returns an array with `sender` and `app_password` keys. Have the authorised project maintainer configure this privately, restrict file access, and verify the SMTP service with the provided `scripts/test_mail_service.php` using its actual prerequisites. Do not commit, publish or distribute a mail secret. Recovery and MFA codes are sent immediately via the security-mail sender; they are not intended to appear in the development outbox.

### Operational messages and automation

The repository's `scripts/jobs.php` processes queued operational messages into the private local `storage/email_outbox/`, expires booking and venue holds, checks reminders, updates eligible support cases and advances event lifecycle where enabled. The local outbox is not proof that a message was delivered to a real recipient. Initial registration also queues a verification link; some actions (such as saving a favourite) still check verification even though ordinary booking does not require it.

The worker is optional for basic page browsing, but time-based automation and queued notifications depend on it. Configure a dedicated non-root local database account and the private worker authorisation settings in `config/database.local.php` (`T4Y_LOCAL_WORKER_ENABLED`, `T4Y_LOCAL_WORKER_DB_NAME`, `T4Y_LOCAL_WORKER_DB_USER`). These must match the actual approved database configuration; the worker requires local `127.0.0.1:3306`, a password-protected account, and no conflicting environment overrides or development lock. The project maintainer should review `config/development.php` before enabling it.

After authorised configuration, check the connection without job writes:

```powershell
& 'C:\xampp\php\php.exe' scripts/jobs.php --check-local-operational
```

Only after checking the intended database, run the operational worker or schedule it through Windows Task Scheduler using:

```powershell
& 'C:\xampp\php\php.exe' scripts/jobs.php --run-local-operational
```

This second command **changes database records** as part of normal job processing. Do not run it against an unapproved database. Do not disable safety gates to make a command succeed.

## User guide

### Browse before signing in

Open EventSphere to see eligible upcoming SICC events. Select an event to review its description, location, schedule and available ticket information. The homepage also exposes SICC information, previous eligible events, venue information and the floor directory. Previous event listings are informational, not available for new bookings.

### Register an account

1. Select **Register** or the account creation option on the sign-in page.
2. Choose **Customer** for attending events or **Organiser** for applying to organise SICC events.
3. Enter your full name, email, phone number, password and confirmation. Follow the displayed validation rules. Optional customer preference/research information is consent-based.
4. Submit and sign in after confirmation. A verification email may be queued; follow the account verification process for features that still require verified email.

The password rule in the current registration code requires at least 12 characters, an uppercase letter, a digit and a supported special character. Email addresses are normalised and unique across the user table, not merely within each role. Staff and administrator roles are not available for public self-registration.

### Sign in and sign out

Use the shared sign-in page. Customers, organisers and administrators enter their registered email; staff enter their Staff ID. Enter the correct password, complete MFA if requested and open the assigned workspace. Staff with temporary passwords must complete the first-login password change. Use **Sign out** before using another account. All roles currently have a 60-minute inactivity timeout. Protected features require a new sign-in after session expiry.

### Recover a password or manage security

- Select **Forgot?** / password recovery on the sign-in page. Choose the account type and enter the registered email; staff also provide their Staff ID. Eligible accounts receive a six-digit email OTP. Verify the code and set a new password. Administrator recovery requires an authorised process; it is not a public self-service recovery flow.
- Email OTPs expire after five minutes, have a 60-second resend cooldown and permit up to five verification attempts. A generic recovery message does not guarantee an account exists or that SMTP succeeded.
- Use **My Account** for available profile, email and password settings. Use its security settings to enable/disable MFA where eligible. Existing MFA users complete the verification challenge during login; the MFA login challenge is not a password-reset form. Older authenticator configurations may require an additional legacy verification step.

## Customer workspace

| Menu | How to use it |
| --- | --- |
| Overview | View the customer's starting workspace and event discovery information. |
| Explore events | Browse public events, search/filter where offered and open event details. |
| My bookings | Review order references, statuses, payment details and available booking actions. |
| My tickets | Open issued booking cards, receipts, admission QR, individual tickets and refund options. |
| Floor directory | Explore SICC floors and location information. |
| Saved events | Return to favourited events; saving requires an eligible verified account. |
| Rewards | Review loyalty information, balances, redemption history and offers. |
| Recommendations | Discover suggested events based on the application's recommendation inputs. |
| Help & refunds | Access customer care, submit enquiries, view cases and track refund requests. |

### Book tickets and complete checkout

1. Open an eligible event in **Explore events** and start the booking process. If signed out, sign in as a customer when prompted.
2. Choose an available session and ticket type, then enter quantities. The application checks the sales window, remaining allocation, venue/session capacity and the event's per-order quantity limit.
3. Review the booking and cost breakdown. A pending order temporarily holds inventory. Review the displayed deadline; the hold duration is configured per event.
4. Review available discounts. Apply an eligible promotion, bundle or loyalty option as offered; checkout maintains a single selected discount source per order and validates its eligibility.
5. For a zero-total order, confirm free checkout. For a paid order, choose the simulated payment method and use only the designated non-financial test identities. Confirm before the hold expires.
6. After a successful transaction, open **My bookings** or **My tickets**. A failed payment is not an issued admission ticket; retry only if the order still permits it.

### Simulated payment methods

| Method | Available demonstration choices |
| --- | --- |
| Online banking (FPX) | Choose a listed bank and enter the designated fictional FPX test identity. |
| Credit / debit card | Choose Visa or Mastercard and enter a fictional demo identity, not a real card number. |
| E-wallet / DuitNow ID | Choose a listed wallet or test transfer and enter the supplied fictional identity. |
| DuitNow QR | Use the application's non-payable demo QR and the appropriate test reference before expiry. |
| Free checkout | Available for a zero-total order without paid-provider credentials. |

For approved and declined scenarios, ask the project team for the synthetic payment fixture sheet, or refer to `bookingDemoIdentityResult()` in [modules/BookingPayment.php](modules/BookingPayment.php). These are fixed simulation inputs, not bank accounts, and arbitrary invented values may be rejected. No live payment gateway is contacted.

### Access tickets, receipts and admission QR

1. Open **My tickets** and locate the relevant booking reference.
2. Select **View receipt** to inspect the original simulated payment receipt, or **Receipt PDF / print** where offered.
3. Select **View tickets** to expand the booking card and reveal the shared booking admission QR when eligible admissions remain.
4. Present that QR at the appropriate SICC session. You may manually share the same QR with your group; staff select the number of people actually present. Keep the QR private from anyone outside your booking group.
5. Review total tickets, admitted quantity and remaining admissions. Each individual ticket record is retained. Use **Print / save ticket PDF** if required.

Payment QR and admission QR are different. The payment QR is a simulated checkout challenge; the signed admission QR is used for entry after validation. A screenshot or printed QR is not a guarantee of entry: the server checks its current validity and remaining admissions.

### Request a refund or contact support

Open an eligible ticket in **My tickets** and choose **Request refund**. Review the calculated amount, refund policy and ticket information, provide the requested reason/details, and submit. Use **View refund status** or **Help & refunds** to track the request. Approval and simulated settlement are separate steps; a submitted request is not a guarantee of repayment.

For another issue, open **Help & refunds**, create a support case using the relevant category and subject, describe the problem, attach permitted evidence if necessary, and follow the case conversation. Use the existing case rather than repeatedly submitting the same issue. Where available, confirm resolution, reopen an eligible case or submit an eligible dispute appeal within the configured deadline.

## Organiser workspace

| Menu | How to use it |
| --- | --- |
| Dashboard | View the organiser's operational summary. |
| My events | Find authorised events and open details or performance. |
| Event requests | Submit and track applications, make permitted revisions or withdraw eligible requests. |
| Venue Directory | Inspect bookable spaces, capacity and date availability. |
| Floor Directory | Locate SICC facilities and event spaces. |
| Event sessions | Review schedules for assigned events; session creation and modification are administrator actions. |
| Ticket categories | Review ticket types, prices and allocations for assigned events; changes are administrator actions. |
| Promotional campaigns | Manage permitted promotions for assigned event scope. |
| Staff shifts | View shifts for assigned events; shift creation and modification are administrator actions. |
| Support | Submit or follow cases and respond where authorised. |

### Apply to organise an event

1. Open **Event requests** and begin a new application.
2. Enter the event title, description, category, contact phone, expected attendance and preferred event dates/times. Select a requestable SICC venue, indicate staffing requirements and add remarks where relevant.
3. Check venue capacity and date availability. The system checks blocks, overlapping sessions, related venue spaces and pending reservation holds; selecting a venue does not itself guarantee approval.
4. Submit the request. Track its status in the application list. Under configured smart-operations rules, eligible applications may be approved automatically; other requests require administrator review.
5. If a revision is requested, edit and resubmit the application. If an eligible pending request is no longer required, use the withdrawal action. Approved applications proceed to event setup rather than automatically guaranteeing public sale.

### Manage an approved event

Open **My events** and locate the assigned event. Double-click the event row or select its name on touch devices to open details. Editable upcoming events expose the permitted update controls. Review the assigned event’s sessions and ticket categories; coordinate any required changes with an administrator, because the current mutation handlers are administrator-only. Publication requires a valid sales window, scheduled session, capacity and active category; the administrator controls publication/status decisions. Coordinate postponements, cancellations or rescheduling with administration instead of creating a replacement event that loses the original booking history.

Completed events are read-only for ordinary organiser editing. Open **Event performance** for available metrics and export options. Exports are limited to authorised records.

## Staff workspace

| Menu | How to use it |
| --- | --- |
| Dashboard | Review available operational information. |
| My tasks | View assigned tasks and update permitted progress. |
| My shifts | Check assigned shift, event/session and duty information. |
| Admission control | Validate admissions if the staff account has check-in permission. |
| Event categories | Visible only where the account has category-management access. |
| Support | Handle authorised support duties or contact the appropriate support channel. |
| Floor Directory | Find event locations and facilities. |

### Complete assigned tasks

Open **My tasks**, review the event/session, due time and instructions, then use the available progress action. The current task transitions are Pending → Accepted or In progress; Accepted → In progress; In progress → Completed. Add a note where appropriate. Cancelled and completed tasks are not ordinary editable assignments. Review **My shifts** separately for the assigned duty period.

### Validate admission

1. Sign in using an authorised staff account with check-in permission. Be assigned to the appropriate duty/session where required.
2. Open **Admission control** and choose the relevant event/session.
3. Scan the booking QR with the camera, upload a QR image, or use the supported QR payload entry. Camera access depends on browser permission and a secure context (HTTPS or supported localhost). A separate manual ticket-code admission requires a recorded justification of at least ten characters.
4. Review server validation. For a shared booking QR, select the quantity by ticket category for attendees actually present. Confirm restricted-category eligibility where required.
5. Confirm admission. A successful operation records first entry for the selected tickets; the remaining valid quantity stays available for later attendees. A stale preview, duplicate, incorrect session, invalid signature or excessive quantity is rejected.
6. Use **Admission history** for accessible records and investigation. Never manually bypass a failed eligibility or permission check.

## Administrator workspace

| Navigation | Main operations |
| --- | --- |
| Overview | Review system overview, Decision centre, Automation centre, Sales & analytics and Reports. |
| Events | Review Event applications, Event directory, Event categories and Event sessions. |
| Venue directory | Manage permitted venue records, layouts, facility status and availability blocks. |
| Booking Management | Review bookings, issued tickets, payment transactions, complimentary issuance and Admission control. |
| User account | Staff, Organizer and Customer workspaces, account status, permissions, event access, staffing and task/shift tabs. |
| Customer care | Support cases, Refund requests, Refund policies; additional authorised care tools include disputes, appeals, FAQ, SLA and care analytics. |
| Rewards & offers | Loyalty settings, Promotional campaigns and Ticket bundles. |

### Review requests and publish events

Open **Events → Event applications**, review the request, venue conflict/capacity information and staffing plan. Use the applicable review action (under review, request revision, reject or approve); give a reason where required. On approval, check the resulting event and its sessions/ticket configuration in **Event directory**. Publish only when the required conditions are satisfied. Use the event status controls for postponement, cancellation, completion or archiving as permitted. Review notifications and resulting refund cases after event or session cancellation.

### Maintain venues and event categories

Use **Venue directory** to review the catalogue and available layout/block management controls. Configure accurate capacities, statuses and date periods. Avoid removing records referenced by existing events; use the permitted archive/inactive controls where appropriate. The venue's record status is not equivalent to availability for a selected date. Use the availability calendar and related-space conflict checks.

Use **Events → Event categories** to maintain event classifications. Ticket categories are a separate operational concept: they represent ticket types, prices, capacity and admission eligibility within event sessions. Do not confuse the two.

### Manage accounts and staffing

1. Open **User account → Staff** and select **Create staff account**. Enter the required staff information and staff category. Provide the initial Staff ID and temporary password privately to the intended staff member.
2. Use **Staff permission** to maintain category permissions; **Staff tasks** and **Staff shifts** to assign operational work with the correct event/session context.
3. Use **User account → Organizer** for organiser records, event assignment and permission revocation. Verify the assigned event before granting access.
4. Use **User account → Customer** for customer record management. Review account status and permitted actions rather than creating public registration accounts on behalf of users unnecessarily.
5. Use the authorised all-accounts/role controls where needed. Staff password recovery is self-service through the recovery flow; the former administrator staff-reset action is rejected by current code.

### Supervise bookings and customer care

Use **Booking Management → Bookings** to search/filter records and inspect individual orders, ticket records and payment attempts. Review admission records and complimentary issuance only where appropriate. A failed or pending payment is not confirmation of issued tickets.

Use **Customer care → Support cases** to triage enquiries and disputes, respond, assign/escalate eligible cases and review evidence. Use **Refund requests** for eligibility review, approval/rejection and simulated settlement. Use **Refund policies** to review or publish versioned policies; ordinary fees and refund tiers depend on the applicable policy. Care utilities include FAQ management, service-level targets and care analytics. Apply dispute decisions and appeals through their authorised review process, not direct database editing.

### Configure rewards and operational automation

Use **Rewards & offers** to manage loyalty programme settings, promotional campaigns and bundles. Set campaign scope, validity and limits; review existing redemptions before editing. Check **Overview → Automation centre** for configurable automatic approval, lifecycle and hold rules. Automatic approval is conditional, not a blanket approval of every event. Use the Decision centre to review operational exceptions. Scheduled execution requires the authorised worker described earlier.

### Analyse and export reports

Open **Overview → Sales & analytics** for available metrics and trends. Choose the relevant reporting period, event or filter, and inspect the displayed data. Open **Overview → Reports** for event performance, revenue, ticket and attendance, support cases, refund requests and refund policies.

Select the report format (Excel `.xlsx`, PDF or CSV) and available scope (current page, matching records or all authorised records). Review the preview, then download/print. CSV contains raw data; Excel and PDF can include summaries. The shared report exporter rejects requests above 20,000 records, with a stricter 5,000-row limit for PDF. Narrow filters or export the current page when necessary. Report information may be incomplete if matching demo data is absent. Organiser performance exports have their own event scope.

## Important operating rules

### Event and venue lifecycle

- A single event record references one SICC venue. Multiple sessions belong to that event; session allocation and venue-related conflicts are enforced.
- Event statuses: Draft, Published, Ongoing, Completed, Postponed, Cancelled and Archived. Status transitions are restricted; archived events are terminal in the event status handler.
- Public browsing is limited to eligible published upcoming events and selected historical events. The current database schema has no independent invitation-only/open-admission event-mode field. Do not treat planned private/open-admission modes as fully implemented. Complimentary tickets exist as a ticket workflow, not an independent private-event visibility guarantee.
- Approved applications, available venues, scheduled sessions and valid ticket arrangements are separate requirements. A venue hold is temporary, not a completed event booking.

### Ticket and refund rules

- Ticket quantity is limited per booking/order, in addition to session and category stock. New orders are subject to remaining capacity and applicable rules.
- Booking QR is signed and validated against the server. One QR can cover multiple ticket records and partial admissions. Only first valid check-in is recorded; repeated scans cannot admit the same individual ticket again.
- The default ordinary refund tier example below is configured through policy versions. Actual eligibility follows the ticket's applicable policy, circumstances and submitted request time; review the amount shown in the refund interface.

| Time before applicable session start | Default ticket refund percentage |
| --- | ---: |
| 31 days or more | 100% |
| 16 days to less than 31 days | 50% |
| 8 days to less than 16 days | 25% |
| Less than 8 days | 0% |

Ordinary additional fees are refundable only if the applicable policy permits it. Event/session cancellation creates or updates refund-review cases for affected eligible paid tickets using the paid amount plus customer-paid fee. Cancellation is not an automatic real-money settlement. Checked-in tickets are generally excluded from ordinary refunds; exceptional cancellation handling is separate.

## Interface and language support

The existing EventSphere identity uses navy, gold and neutral backgrounds. Workspaces use role-specific navigation, shared controls, status indicators and form validation. Relevant lists support search/filter/sort and pagination; the exact controls vary by screen. Use descriptive buttons, review confirmation prompts before consequential actions, and use the mobile navigation when screen space is limited.

The selector supports English, Bahasa Melayu, Simplified Chinese and Traditional Chinese, plus Indonesian, French, German, Spanish, Arabic, Japanese and Korean. The additional seven language packs are partial and fall back to English. Arabic includes right-to-left document direction but has not received a complete RTL audit. User-entered content is not automatically translated; approved event translations are managed separately.

If the professional UI/UX refinement is merged, it additionally improves shared table responsiveness, focus visibility, selected confirmation dialogs, field indicators and shared empty states. These enhancements do not imply that every individual page has been independently accessibility-tested. See the actual merged commit before describing the refinement as part of a release.

## Project structure

```text
EventSphere/
├── app/                 Core, authentication, UI, operations and locale helpers
├── assets/              CSS, JavaScript, brand images and bundled libraries
├── config/              Database configuration and development safety gates
├── database/            Baseline schema and numbered migrations
├── docs/                Technical notes and historical documentation
├── features/            MFA, rewards, recommendations, refunds and customer care
├── modules/             Main account, event, venue, booking and staff modules
├── scripts/             CLI tools, installation, jobs and maintenance scripts
├── shared/              Dashboards, tickets, check-in, directories and reports
├── storage/             Private runtime directory structure
├── tests/               PHP and JavaScript verification scripts
├── .gitignore           Exclusions for secrets and generated files
├── .htaccess            Apache routing/access protections
├── composer.json        PHP dependency declaration
├── composer.lock        Locked dependency versions
├── config.php           Application identity and configuration loader
├── index.php            Main request entry point
└── README.md            Current setup and usage guide
```

Legacy upgrade notes, including any relocated to `docs/archive/`, describe previous development stages, not current installation instructions. Internal identifiers such as `T4Y_BASE_URL` and older CSS class names remain for compatibility. Do not replace every occurrence of `T4Y` with `EventSphere` without a dependency review.

## Testing and troubleshooting

### Suggested release verification

Use a separate authorised test environment and fictional data. Verify sign-in for each role, registration validation, password recovery and MFA with configured SMTP, event request and review, venue conflict prevention, session/ticket setup, free and paid simulation, successful and declined transactions, partial group admission and duplicate rejection, refunds, case management, staff tasks, reporting and desktop/mobile layouts. Verify the before/after UI screenshots in the actual running system if needed for coursework evidence.

Examples of repository offline tests (read each file's prerequisites first):

```powershell
& 'C:\xampp\php\php.exe' tests/booking_qr_admission_unit.php
& 'C:\xampp\php\php.exe' tests/list_sort_unit.php
& 'C:\xampp\php\php.exe' tests/live_search_unit.php
node tests/customer_ticket_qr_unit.js
```

These are selected tests, not a full acceptance suite. Some tests require an isolated database and/or a running test server. Do not point development tests, installers or seeders at the operational database. No claim of a complete passing suite is made by this README.

### Common problems

| Problem | Checks |
| --- | --- |
| Website is not found | Start Apache, verify folder name and port, check that `index.php` is directly in the project directory. |
| Application or database error | Start MySQL, check `config/database.local.php`, database name, credentials, imported schema and PHP error log. Do not expose stack traces or credentials publicly. |
| Login does not work on another computer | Confirm both installations use the matching SQL data and intended key/configuration; check account status and role-appropriate identifier. |
| Duplicate email error | The current user table enforces global email uniqueness. Use the existing account or another unregistered email. |
| No upcoming events or unavailable tickets | Check event publication, future session, sales window, venue status, stock and imported data. |
| OTP does not arrive | Check authorised SMTP configuration, Composer dependencies and delivery eligibility; respect resend cooldown. Registration-link outbox and immediate security OTP delivery are different mechanisms. |
| QR scanner does not open | Check camera permission, secure browser context and selected session; use the supported image or manual admission alternative where authorised. |
| QR is rejected | Check event/session, signed payload, remaining tickets, staff permissions and matching application key. Do not bypass validation. |
| PDF fails or is incomplete | Check the optional `shared/report-pdf/` Composer installation, required PHP extensions and report size; use browser print / Save as PDF when direct rendering is unavailable. |
| Automated statuses or queued notices do not update | Check worker authorisation, schedule and job error output. A functioning homepage does not prove background jobs are running. |
| Images or styles are missing | Verify the release assets exist and the URL/path is correct. Local-only files excluded from Git must be restored separately if required. |

## Repository maintenance and release packaging

The project repository is [tch0413/EventSphere](https://github.com/tch0413/EventSphere). Keep work on separate branches and merge through reviewed pull requests. Preserve numbered migration history, `composer.lock`, tests and Apache access rules. Archive historical root documentation under `docs/archive/` where appropriate; do not remove functional files merely because their names are old.

For a Git-connected checkout, verify the remote and fetch the latest main branch:

```powershell
git remote -v
git fetch origin
if ($LASTEXITCODE -ne 0) { throw 'Git fetch failed.' }
git log -1 --oneline origin/main
```

After verifying that the intended release changes have been merged, create a source-only ZIP from that fetched branch:

```powershell
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$docs = [Environment]::GetFolderPath('MyDocuments')
$zip = Join-Path $docs "EventSphere_V1.1.0_$stamp.zip"
git archive --format=zip --prefix=EventSphere/ --output="$zip" origin/main
if ($LASTEXITCODE -ne 0) { throw 'Git archive failed.' }
Get-Item -LiteralPath $zip
```

Use the version label only when the selected commit is the intended V1.1.0 release. A Git archive contains committed files (subject to archive attributes), not untracked local configuration, ignored files or Git history. For a reproducible release, create an authorised version tag after review and archive that tag. Distribute the matching sanitised demonstration SQL separately and provide private setup material only through approved channels.

## InfinityFree hosted demonstration

For the explicit `hosted_demo` database mode, private configuration, file deployment, security restrictions and rollback checks, see [InfinityFree deployment](docs/deployment/INFINITYFREE.md). This mode is intended for synthetic academic demonstration data only. Do not deploy real customer data or live payment credentials.

## Security and known limitations

- Keep `config/database.local.php`, `storage/app.key`, SMTP credentials, `.env` files, database backups, private outbox contents and runtime secrets outside public sharing. A `.gitignore` does not remove previously committed secrets; review tracked files and rotate exposed credentials if necessary.
- Preserve server-side role checks, event permissions, CSRF checks, prepared SQL statements and password hashing. Do not treat hidden UI controls as the sole authorisation mechanism.
- Apache must enforce the supplied access rules; prevent direct public access to configuration, storage, database dumps, scripts, tests and internal PHP files. Verify actual hosting configuration, especially if Apache overrides or an alternative server is used.
- Use HTTPS for public hosting and perform an independent deployment/privacy/security review. The local development demonstration bypass marker is not for hosting and can deliberately block non-local requests.
- The code contains legacy routes and identifiers retained for compatibility; a route or schema field does not establish that a feature is exposed in the current supported interface.
- Payments, refunds and QR checkout are simulations. No live payment gateway or official SICC integration is claimed.
- Email verification, SMTP delivery, automatic lifecycle processing, reports and user workflows depend on matching configuration, current database records, permissions and job execution. Additional language packs are incomplete.
- The V1.1.0 documentation is based on the source snapshot supplied by the project team and the separate UI/UX refinement snapshot. The live GitHub branch, imported database, hosting environment and complete end-to-end behavior must be verified by the release maintainer before publication.

## Development team

EventSphere was developed collaboratively by four student team members as an academic mini project. See the [repository contributors](https://github.com/tch0413/EventSphere/graphs/contributors) for recorded Git contributions.

**System:** EventSphere — SICC Integrated Event Management System  
**Release:** V1.1.0  
**Repository:** [github.com/tch0413/EventSphere](https://github.com/tch0413/EventSphere)
