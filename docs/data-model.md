# Data Model

Last updated: 2026-12-14

Every table the app uses, taken from `database/migrations/`. Types are Laravel column types. "FK" gives the table pointed at and what happens to this row when that row is deleted.

## Contents

1. [Diagram](#1-diagram)
2. [Application tables](#2-application-tables)
3. [Framework tables](#3-framework-tables)
4. [Allowed values](#4-allowed-values)
5. [Values that are worked out, never stored](#5-values-that-are-worked-out-never-stored)

See also: [Business rules](business-rules.md) · [Architecture](architecture.md)

---

## 1. Diagram

```mermaid
erDiagram
    users ||--o{ item_requests : "asks"
    users ||--o{ borrow_transactions : "borrows"
    users ||--o{ class_schedules : "teaches"
    users ||--o{ notifications : "receives"
    users |o--o{ locations : "custodian of"
    users |o--o{ return_logs : "received by"
    users |o--o{ return_log_notes : "wrote"
    users |o--o{ activity_logs : "actor / subject"
    locations ||--o{ equipment : "holds"
    locations |o--o{ borrow_transactions : "snapshot"
    locations |o--o{ item_requests : "snapshot"
    equipment ||--o{ item_requests : "requested"
    equipment ||--o{ borrow_transactions : "lent"
    equipment |o--o{ equipment : "replaced by"
    equipment |o--o{ activity_logs : "about"
    class_schedules |o--o{ borrow_transactions : "for class"
    borrow_transactions ||--o| return_logs : "returned"
    borrow_transactions |o--o{ notifications : "reminder for"
    borrow_transactions |o--o{ activity_logs : "about"
    return_logs ||--o{ return_log_notes : "corrections"
```

---

## 2. Application tables

### users

| Column | Type | Null | Notes |
|---|---|---|---|
| id | bigint, PK | no | |
| user_type | enum | no | `Admin`, `Instructor`, `Student` |
| name | string | no | |
| email | string, unique | no | must be on `@nmsc.edu.ph` |
| password | string | no | hashed |
| contact_number | string | yes | |
| course | string(50) | yes | Students only |
| year_level | string(20) | yes | Students only; see [allowed values](#4-allowed-values) |
| deactivated_at | timestamp | yes | set = cannot sign in |
| suspended_at | timestamp | yes | set = cannot request |
| suspension_reason | string(500) | yes | |
| suspended_by | FK users, null on delete | yes | |
| role_overridden_at | timestamp | yes | last role change |
| role_override_reason | string(500) | yes | |
| role_overridden_by | FK users, null on delete | yes | |
| instructor_requested_at | timestamp | yes | asked for Instructor at sign-up |
| remember_token | string(100) | yes | |
| created_at, updated_at | timestamp | yes | |

### locations

| Column | Type | Null | Notes |
|---|---|---|---|
| id | bigint, PK | no | |
| name | string(100), unique | no | |
| type | string(10) | no | `lab` or `office` |
| room | string(50) | yes | |
| custodian_user_id | FK users, null on delete | yes | |
| deactivated_at | timestamp | yes | |
| created_at, updated_at | timestamp | yes | |

The migration creates **CICT Office** (`office`) and assigns every existing item to it.

### equipment

| Column | Type | Null | Notes |
|---|---|---|---|
| id | bigint, PK | no | |
| equipment_name | string | no | |
| description | text | yes | |
| category | string(60), indexed | yes | free text |
| location_id | FK locations, **restrict** on delete | **no** | changes only by transfer |
| loan_type | string(20), indexed | no | default `returnable` |
| quantity | integer | no | units owned, issued units included |
| unit | string(20) | no | default `pc` |
| low_balance_threshold | unsigned int | yes | blank = config default (2) |
| low_balance_alerted_at | timestamp | yes | set while the alert has fired |
| brand, model | string(100) | yes | |
| serial_numbers, property_numbers | text | yes | one per line |
| specifications | text | yes | |
| date_acquired | date | yes | |
| acquisition_cost | decimal(12,2) | yes | |
| notes | text | yes | |
| available_quantity | integer | no | units on the shelf; kept in step by the stock helpers |
| status | enum | no | `Available`, `Unavailable`; set by the system |
| retired_at | timestamp | yes | set = retired, closed or replaced |
| retire_reason | string(30) | yes | `manual`, `balance_zero`, `replaced` |
| replaced_by_id | FK equipment, null on delete | yes | |
| replaced_at | timestamp | yes | |
| replacement_reason | string(500) | yes | |
| created_at, updated_at | timestamp | yes | |

### item_requests

| Column | Type | Null | Notes |
|---|---|---|---|
| id | bigint, PK | no | |
| batch_code | string(20), indexed | yes | shared by items requested together |
| user_id | FK users, cascade | no | the borrower |
| equipment_id | FK equipment, cascade | no | |
| location_id | FK locations, null on delete | yes | snapshot of the item's place |
| quantity | integer | no | |
| status | string | no | `Pending`, `Approved`, `Declined`. The column default is lowercase `pending`; the app always writes `Pending`. |
| requested_date | date | no | |
| remarks | text | yes | the purpose |
| decision_reason | string(500) | yes | the decline reason |
| decided_at | timestamp | yes | |
| decided_by | FK users, null on delete | yes | |
| created_at, updated_at | timestamp | yes | |

### borrow_transactions

| Column | Type | Null | Notes |
|---|---|---|---|
| id | bigint, PK | no | |
| batch_code | string(20), indexed | yes | |
| user_id | FK users, cascade | no | the borrower |
| equipment_id | FK equipment, cascade | no | |
| location_id | FK locations, null on delete | yes | snapshot at borrowing |
| borrow_date | datetime | no | 00:00 for untimed borrows |
| return_date | datetime | yes | due date; null for Issued |
| timed | boolean | no | default false; true for Time-Limited |
| quantity | integer | no | |
| released_units | text | yes | serial/property numbers, one per line |
| purpose | string | no | |
| status | enum | no | `Borrowed`, `Returned`, `Overdue`, `Issued` |
| remarks | text | yes | |
| voided_at | timestamp | yes | set = void |
| void_reason | string(500) | yes | |
| class_schedule_id | FK class_schedules, set null | yes | |
| created_at, updated_at | timestamp | yes | |

### return_logs

| Column | Type | Null | Notes |
|---|---|---|---|
| id | bigint, PK | no | |
| user_id | FK users, set null | yes | the **staff member who received** the item |
| borrow_transaction_id | FK borrow_transactions, cascade | no | |
| return_date | date | no | no time of day |
| condition | string | no | see [allowed values](#4-allowed-values) |
| remarks | text | yes | required unless Good |
| resolution | text | yes | the outcome of an incident |
| resolved_at | timestamp | yes | |
| resolved_by | FK users, null on delete | yes | |
| created_at, updated_at | timestamp | yes | `created_at` is the moment of check-in |

No route updates or deletes a return log.

### return_log_notes

| Column | Type | Null | Notes |
|---|---|---|---|
| id | bigint, PK | no | |
| return_log_id | FK return_logs, cascade | no | |
| user_id | FK users, null on delete | yes | author |
| body | text | no | the correction |
| created_at, updated_at | timestamp | yes | |

### class_schedules

| Column | Type | Null | Notes |
|---|---|---|---|
| id | bigint, PK | no | |
| user_id | FK users, cascade | no | the instructor |
| year_level, block_name, subject_code, subject_name, schedule_time, room | string | no | |
| created_at, updated_at | timestamp | yes | |

### notifications

The app's own table of reminders sent. It is not Laravel's notification system.

| Column | Type | Null | Notes |
|---|---|---|---|
| id | bigint, PK | no | |
| user_id | FK users, cascade | no | recipient |
| borrow_transaction_id | FK borrow_transactions, null on delete | yes | |
| message | text | no | |
| notification_type | string | no | for example `Return Notice`, `Return Reminder`, `Overdue notice`, `Message from Admin` |
| send_date | datetime | no | |
| created_at, updated_at | timestamp | yes | |

### activity_logs

The audit trail. It is append-only: the model refuses updates and deletes.

| Column | Type | Null | Notes |
|---|---|---|---|
| id | bigint, PK | no | |
| occurred_at | datetime, indexed | no | |
| type | string(40), indexed | no | a key of `ActivityLog::TYPES` |
| actor_id | FK users, null on delete | yes | who did it; null = System |
| actor_name | string(120) | yes | snapshot |
| actor_role | string(20) | yes | snapshot |
| subject_user_id | FK users, null on delete | yes | the person affected |
| subject_name | string | yes | snapshot |
| equipment_id | FK equipment, null on delete | yes | |
| equipment_name | string | yes | snapshot |
| borrow_transaction_id | FK borrow_transactions, null on delete | yes | |
| quantity | unsigned int | yes | |
| status_from, status_to | string(30) | yes | labels |
| details | text | yes | a plain sentence |
| meta | json | yes | extra facts, for example `changes`, `batch_code`, `reason` |
| ip_address | string(45) | yes | none for console runs |
| source | string(12) | no | `live` or `backfill` |
| backfill_key | string(80), unique | yes | stops `activity:backfill` writing twice |
| created_at, updated_at | timestamp | yes | |

Indexes: (`equipment_id`, `occurred_at`), (`actor_id`, `occurred_at`), (`subject_user_id`, `occurred_at`).

---

## 3. Framework tables

| Table | Used for |
|---|---|
| `password_reset_tokens` | password reset links (`email` PK, `token`, `created_at`) |
| `sessions` | signed-in sessions when `SESSION_DRIVER=database` |
| `cache`, `cache_locks` | cache when `CACHE_STORE=database` |
| `jobs` | queued emails when `QUEUE_CONNECTION=database` |
| `job_batches` | unused by the app |
| `failed_jobs` | emails that failed after every try |

---

## 4. Allowed values

| Field | Values | Defined in |
|---|---|---|
| `users.user_type` | `Admin`, `Instructor`, `Student` | migration enum |
| `users.year_level` | `1st Year`, `2nd Year`, `3rd Year`, `4th Year` | `User::YEAR_LEVELS` |
| `locations.type` | `lab` (Laboratory), `office` (Office) | `Location::TYPES` |
| `equipment.loan_type` | `returnable` (Returnable), `time_limited` (Time-Limited), `non_returnable` (Non-Returnable) | `Equipment::LOAN_TYPES` |
| `equipment.unit` | free text, max 20; the form suggests `pc`, `set`, `pair`, `box`, `pack`, `roll` | form |
| `equipment.status` | `Available`, `Unavailable` | migration enum |
| `equipment.retire_reason` | `manual`, `balance_zero`, `replaced` | `Equipment::RETIRE_*` |
| `item_requests.status` | `Pending`, `Approved`, `Declined` | `ItemRequestController` |
| `borrow_transactions.status` | `Borrowed`, `Overdue`, `Returned`, `Issued` | migration enum |
| `return_logs.condition` | `Good`, `Minor damage`, `Damaged`, `Lost` (older rows may have `Missing parts`) | `ReturnLog::CONDITIONS`, `LEGACY_CONDITIONS` |
| `activity_logs.type` | see `ActivityLog::TYPES`, in groups Loans (shown as "Borrows"), Requests, Equipment, Users, Returns, Account & system | `app/Models/ActivityLog.php` |
| `activity_logs.source` | `live`, `backfill` | `ActivityLog` |
| `batch_code` | `B-YYYYMMDD-NNNN` | `App\Support\BatchCode::next()` |

---

## 5. Values that are worked out, never stored

| Value | Method |
|---|---|
| A borrow's on-screen status (Void, Issued, Returned, Overdue, Out) | `BorrowTransaction::derivedStatus()` |
| Due moment | `BorrowTransaction::dueAt()` |
| Overdue | `BorrowTransaction::isOverdue()`, `scopeOverdue()` |
| Balance | `Equipment::balance()` |
| Availability label | `Equipment::availabilityState()` |
| Serviceable | `Equipment::isServiceable()` |
| Closed / Replaced | `Equipment::isClosed()`, `isReplaced()` |
| Needs follow-up | `ReturnLog::needsFollowUp()` |
