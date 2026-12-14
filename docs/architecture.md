# Architecture

Last updated: 2026-12-14

How the code is organised, for developers. The app is a plain Laravel 12 project: no starter kit, no SPA framework, no service layer.

## Contents

1. [Folder map](#1-folder-map)
2. [How a request flows](#2-how-a-request-flows)
3. [Conventions](#3-conventions)
4. [Scheduled commands](#4-scheduled-commands)
5. [Mail and the queue](#5-mail-and-the-queue)
6. [Report export pipeline](#6-report-export-pipeline)
7. [Tests](#7-tests)

See also: [Business rules](business-rules.md) · [Data model](data-model.md) · [Deployment](deployment.md)

---

## 1. Folder map

```
app/
  Console/Commands/      BackfillActivityLog (activity:backfill), SendReturnNotifications (notifications:return)
  Http/Controllers/      one controller per area; business logic lives here
  Http/Middleware/       UserTypeMiddleware (alias "userType")
  Mail/                  ReturnNotification (manual email)
  Mail/Alerts/           AlertMail base class + 10 automatic emails
  Models/                ActivityLog, BorrowTransaction, ClassSchedule, Equipment, ItemRequest,
                         Location, Notification, ReturnLog, ReturnLogNote, User
  Providers/             AppServiceProvider (view composer for the Requests badge)
  Support/               Alerts (email alerts), BatchCode, OfficeHours, Spreadsheet (openspout wrapper)
bootstrap/app.php        middleware alias and the daily schedule
config/office.php        office hours, borrow period, Noted By, alert settings
database/migrations/     the schema (see data-model.md)
database/seeders/        DatabaseSeeder (sample data), AdminSeeder (one admin)
resources/css/app.css    Tailwind entry + shared component classes (buttons, compact lists)
resources/js/            app.js (entry), alert.js (SweetAlert helpers), ui.js (lists, modals, dialogs, pickers), bootstrap.js
resources/views/
  admin/                 admin pages (dashboard, equipment, transaction, request, logs, reports, user, locations, notification)
  borrower/              borrower dashboard and the printable slip
  components/ui/         x-ui.* building blocks (badge, status, panel, page-header, stat-strip, empty-state,
                         remove-dialog, pager, clamp, picker-filters)
  components/admin/      the admin menu and per-feature modals
  components/instructor/ the borrower request modals
  emails/                mail templates (emails/alerts/ for automatic alerts)
  layouts/, legal/       the Terms and Privacy pages
routes/web.php           every route (there is no api.php)
tests/Feature, tests/Unit
```

---

## 2. How a request flows

1. **Route** (`routes/web.php`). Everything under `/admin` and `/borrower` is inside the `auth` middleware.
2. **Middleware.** `userType:Admin` or `userType:Instructor,Student` (`App\Http\Middleware\UserTypeMiddleware`) returns 403 when the signed-in user's `user_type` is not allowed.
3. **Controller** method. It validates the input inline with `$request->validate([...])`. Writes run in `DB::transaction()`.
4. **Model**: Eloquent models with `$fillable`. Stock changes go through `Equipment::reserveStock()` / `releaseStock()`. Each change writes `ActivityLog::record()` in the same transaction.
5. **Response**:
   - a Blade view; or
   - a redirect back with a `success` or `error` flash, which `components/alerts.blade.php` shows; or
   - a file download for CSV, PDF and XLSX.

   `POST /send-email/{id}` and `POST /borrower/request-sheet` return JSON.

Example: approving a request.

1. `POST /admin/request/approve` reaches `ItemRequestController::requestActions()`, which branches on the route name.
2. In one `DB::transaction()`, `approveRequest()`:
   1. locks the item (`lockForUpdate()`);
   2. creates the `BorrowTransaction`;
   3. calls `reserveStock()`;
   4. records `request_approved` and `loan_created` / `loan_issued`;
   5. calls `closeIfDepleted()`.
3. After the commit, `Alerts::requestApproved()` queues the email.
4. The controller redirects back with a flash.

---

## 3. Conventions

- **Validation** is inline in controllers. There are no FormRequest classes.
- **No service layer, no repositories, no policies.** Authorization is the `userType` middleware plus checks such as `ItemRequestController::assertOwner()`.
- **Update routes take the id in the body** (`POST /admin/equipment/update` with `id`), apart from the borrower's `PUT /borrower/request`.
- **Stock safety:** every stock change runs in `DB::transaction()` with `lockForUpdate()` on the equipment row. A shortfall is a `ValidationException` that the caller turns into a redirect with errors.
- **Status is never typed in a form.** It is worked out: `Equipment::lendableStatus()`, `BorrowTransaction::derivedStatus()`.
- **Audit:** any new action that changes data must call `ActivityLog::record()` inside its transaction. The log is append-only.
- **Blade components:**
  - `x-ui.*` for the shared pieces;
  - `<x-ui.remove-dialog>` is the only delete/retire dialog. Fields passed to it need `form="<id>-safe-form"`;
  - `<x-ui.pager>` paginates with a 25/50/100 choice;
  - `<x-ui.clamp>` shows one line with **More**.
- **Lists:** admin lists are CSS grids, not tables. The one exception is the Reports tables. They opt into search, chips, sort and date filters with `data-list`, `data-list-row`, `data-search`, `data-chip`, `data-list-sort` and `data-sort-*` attributes. `resources/js/ui.js` does the rest.
- **Density** lives in `app.css`: `.list-row`, `.list-meta`, `.list-clip`, `.list-title`, `.row-btn`, `.row-action`, `.report-table`. The `text-sm` token is 13px, and list rows lift it to 14px.
- **Modals:**
  - each is `div[data-modal] > header + form`;
  - buttons with `data-modal-open="<id>"` open them, and `data-modal-close` closes them (`ui.js`);
  - look up header elements from the modal, never from the form.
- **Flash messages:** `success` / `error` in the session, shown by `components/alerts.blade.php`. SweetAlert helpers (`showSuccess`, `showError`, `showConfirm`) are in `alert.js`.
- **Wording:** screens say "borrow", never "loan". "loan" survives only in code, keys and routes.
- **Style:** Laravel Pint defaults.

---

## 4. Scheduled commands

| Command | When | What it does |
|---|---|---|
| `notifications:return` | daily at 08:00 (`bootstrap/app.php`) | Marks past-due `Borrowed` rows `Overdue`; queues a Return Notice to each borrower with something due back that day (once per person per day) |
| `activity:backfill` | by hand, once | Rebuilds history in `activity_logs` from older tables (`source = backfill`); safe to run again |

The scheduler needs `* * * * * php artisan schedule:run` in cron ([deployment §5](deployment.md#5-scheduler-and-queue-worker-cron)).

---

## 5. Mail and the queue

- **Manual email** (`BorrowTransactionController::sendManualEmail()`): sends `App\Mail\ReturnNotification` at once, so the admin sees success or failure.
- **Automatic emails:**
  - Every one goes through `App\Support\Alerts::send()`. It checks the switch in `config/office.php`, drops invalid addresses, and queues inside `DB::afterCommit()` with try/catch.
  - Each mailable extends `App\Mail\Alerts\AlertMail` (`ShouldQueue`, `afterCommit()`) and holds plain data, not models.
  - `AlertMail::send()` logs `email_sent`. On a real queue a failure is rethrown so the worker retries, and `failed()` logs `email_failed` once. On the sync queue the failure is logged and swallowed.
- **The queue:** `QUEUE_CONNECTION=database` stores jobs in `jobs`. A cron-driven `queue:work --stop-when-empty --tries=3` sends them. A queued job keeps the mailer name chosen when it was queued.

---

## 6. Report export pipeline

All in `App\Http\Controllers\ReportsController`.

1. **Filters.**
   - `resolveFilters()` validates `from`, `to`, `type`, `equipment_id`, `user_id`, `status`, `q` and `location_id`, dropping a bad value with a message.
   - `resolveOfficial()` does the same for each official report's own filters.
2. **Rows.**
   - The Activity Log comes only from `ActivityLog::filter()`.
   - Each official report has a row builder: `borrowerRows()`, `inventoryRows()`, `notReturnedRows()`, `mostBorrowedRows()`, `defectiveRows()`, and one for Inventory by Laboratory.
   - `layoutRows()` adds section and subtotal rows when **Group by laboratory / office** is on.
   - Column headings come from `ReportsController::COLUMNS`.
3. **Outputs.** `?report=<key>` sends each action to its official twin.
   - **Screen:** `index()`, 25/50/100 per page through `perPage()`.
   - **CSV:** `exportCsv()`. Streamed from a cursor, UTF-8 with BOM, formula-safe cells (`csvCell()`), no row limit.
   - **PDF:** `exportPdf()` through `renderPdf()`, with dompdf. Remote resources and PHP are off, DejaVu Sans is the font, tables are split into chunks of 100 rows, and page numbers are stamped after rendering.
   - **Print:** `print()`, a standalone page that opens the print dialog.
   - PDF and Print refuse more than `MAX_PAGED_ROWS` (2,000).
4. **Shared partials** in `resources/views/admin/reports/`: `_header`, `_official_header`, `_table`, `_official_table`, `_signatures` (Prepared By / Noted By) and `_styles`. They are written for dompdf's CSS 2.1, so they use no flexbox.
5. Every export writes `report_exported`.

---

## 7. Tests

Run them with:

```bash
php artisan test
```

or `vendor/bin/phpunit`. `phpunit.xml` uses SQLite in memory, the array mailer and the sync queue. If `bootstrap/cache/config.php` exists, delete it first (`php artisan config:clear`). A cached config makes the tests ignore `phpunit.xml` and run against the real database.

There are 42 feature test files and 2 unit test files. They cover:

| Area | Test files |
|---|---|
| Stock, loan types, borrowing rules | `BorrowingRulesTest`, `LoanTypesModelTest`, `LoanTypesLoansTest`, `EquipmentLoanTypeTest`, `RedesignRulesTest` |
| Equipment | `EquipmentPageTest`, `EquipmentDetailsTest`, `EquipmentCategoryTest`, `EquipmentClosingTest`, `EquipmentReplaceTest`, `MaintenanceLogTest`, `LocationsTest`, `SpreadsheetImportTest` |
| Requests and borrows | `RequestQueuePageTest`, `RequestPickerTest`, `MultiItemBorrowingTest`, `ReleasedUnitsTest`, `LoansPageTest` |
| Returns | `ReturnLogsPageTest` |
| Users and accounts | `UsersPageTest`, `StaffAccountTest`, `RegisterPageTest`, `LoginPageTest`, `ForgotPasswordPageTest`, `ResetPasswordPageTest` |
| Reports | `ReportsPageTest`, `ReportsExportTest`, `OfficialReportsTest`, `OfficialReportDataTest`, `ReportsByLocationTest` |
| Audit trail | `ActivityLogTest`, `ActivityLoggingTest` |
| Email alerts | `EmailAlertsTest` |
| Screens and layout | `AdminDashboardTest`, `BorrowerDashboardTest`, `ScreenSmokeTest`, `CompactListsTest`, `DesignRegressionTest`, `WelcomePageTest`, `LegalPagesTest` |
| Security | `SecurityRegressionTest` |
| Office hours | `tests/Unit/OfficeHoursTest` |

Five tests in `WelcomePageTest` fail on the current code. They still expect the public-page wording that was changed in commit `11d087d`.
