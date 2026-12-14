# Business Rules

Last updated: 2026-12-14

Every rule the system enforces, with the place in the code that enforces it. Paths are relative to the project root. "Refused" means the action is rejected with a message and nothing is saved.

## Contents

1. [Stock, availability and balance](#1-stock-availability-and-balance)
2. [Borrow types](#2-borrow-types)
3. [Borrow statuses and how they change](#3-borrow-statuses-and-how-they-change)
4. [Requests and approval](#4-requests-and-approval)
5. [Due dates, overdue and the daily sweep](#5-due-dates-overdue-and-the-daily-sweep)
6. [Who may borrow](#6-who-may-borrow)
7. [Closing at zero balance](#7-closing-at-zero-balance)
8. [Replacement](#8-replacement)
9. [Laboratories, transfers and the location snapshot](#9-laboratories-transfers-and-the-location-snapshot)
10. [Editing equipment](#10-editing-equipment)
11. [Void and delete](#11-void-and-delete)
12. [Returns and incidents](#12-returns-and-incidents)
13. [Accounts and roles](#13-accounts-and-roles)
14. [Audit trail](#14-audit-trail)
15. [Email alerts](#15-email-alerts)
16. [Reports](#16-reports)

See also: [Data model](data-model.md) · [Architecture](architecture.md) · [Glossary](glossary.md)

---

## 1. Stock, availability and balance

| Term | Formula | Code |
|---|---|---|
| **Out** | units of borrows with status `Borrowed` or `Overdue` and `voided_at` null | `BorrowTransaction::isOut()`, `scopeOut()`, `Equipment::unitsOut()` |
| **Issued** | units of borrows with status `Issued` and `voided_at` null | `BorrowTransaction::isIssued()`, `Equipment::unitsIssued()` |
| **Available** | `quantity − out − issued` | `Equipment::derivedAvailableQuantity()`; stored in `equipment.available_quantity` |
| **Balance** | `quantity − issued`. Borrowed units still count. | `Equipment::balance()` |
| **Lendable status** | `Available` when not retired and available > 0, otherwise `Unavailable` | `Equipment::lendableStatus()` |

- `available_quantity` changes only through `Equipment::reserveStock()` (take) and `Equipment::releaseStock()` (give back). `reserveStock()` refuses when available is less than asked.
- `quantity` (units owned) changes only in `EquipmentController` (add, edit, restock, transfer, replace). Borrows never change it.
- A move between `Borrowed` and `Overdue` is not a stock change.
- Every stock write runs in `DB::transaction` with `lockForUpdate()` on the equipment row, so two admins cannot take the same last unit.
- **Availability label** (`Equipment::availabilityState()`): **All in**; **Partly out**; **Running low** when available is 30% or less of the total; **Fully out** at 0; **Retired**.
- **Serviceable** (`Equipment::isServiceable()`): false while any return of the item has a condition other than Good and no `resolved_at`. Recording an outcome makes it serviceable again. It is never stored.

## 2. Borrow types

`equipment.loan_type`, one of `Equipment::LOAN_TYPES`. The borrow's shape always comes from the item, never from the request.

| Key | Label | Borrow created | Due |
|---|---|---|---|
| `returnable` | Returnable | `Borrowed`, `timed` false, dates at 00:00 | end of the due day |
| `time_limited` | Time-Limited | `Borrowed`, `timed` true | the exact `return_date` |
| `non_returnable` | Non-Returnable | `Issued`, no `return_date` | never |

- On approval, `Equipment::approvalSchedule()` sets the dates:
  - returnable: today + `config('office.loan_days')` (1);
  - time-limited: now + `config('office.time_limited_minutes')` (60, env `OFFICE_TIME_LIMITED_MINUTES`);
  - non-returnable: Issued today.
- On the admin **New borrow** form, `BorrowTransactionController::handoverMoments()` checks the dates against the chosen items:
  - a due date is required when anything must come back;
  - a time-limited item needs times on both fields, and the due moment must be after the borrow moment;
  - a returnable item is due on or after the borrow day.

## 3. Borrow statuses and how they change

Stored `borrow_transactions.status`: `Borrowed`, `Overdue`, `Returned`, `Issued`. A void is `voided_at` set, not a status.

The screens show `BorrowTransaction::derivedStatus()`. It checks in this order: **Void**, **Issued**, **Returned**, **Overdue** (out and past `dueAt()`), **Out**.

| From | Event | To | Stock | Code |
|---|---|---|---|---|
| — | Approve a returnable or time-limited request, or record a borrow | `Borrowed` | − quantity | `ItemRequestController::approveRequest()`, `BorrowTransactionController::store()` |
| — | Approve a non-returnable request, or record an issue | `Issued` | − quantity | same |
| `Borrowed` | Daily sweep finds it past due | `Overdue` | none | `BorrowTransactionController::sendReturnAlertNotification()` |
| `Borrowed` / `Overdue` | Check in | `Returned` + a return log | + quantity | `BorrowTransactionController::checkInRow()` |
| `Borrowed` / `Overdue` / `Issued` | Void | same status, `voided_at` set | + quantity | `BorrowTransactionController::void()` |
| `Returned` | Void | same status, `voided_at` set | none | `BorrowTransactionController::void()` |
| any open | Edit | same | moves the difference | `BorrowTransactionController::update()` |

Refused:

- checking in a voided, returned or issued borrow (`checkInRow()`);
- editing a returned, voided or issued borrow, or moving it to an item of another borrow type (`update()`).

A returned borrow is never reopened. Lending again is a new borrow.

## 4. Requests and approval

- **Statuses** (`item_requests.status`): `Pending`, `Approved`, `Declined`. Only `Pending` can be approved, declined, edited or withdrawn (`isPending()` checks in `ItemRequestController`).
- **Sending** (`ItemRequestController::store()`):
  - at most 10 items, each at least 1;
  - refused for a suspended account, or one with any overdue borrow (see [6](#6-who-may-borrow));
  - each line is checked against stock (`availabilityError()`): retired items and quantities above what is free are refused, with the error next to that item;
  - if any line fails, nothing is saved;
  - several items share one `batch_code` (`App\Support\BatchCode::next()`, `B-YYYYMMDD-NNNN`); one item has none.
  - Sending holds no stock.
- **Ownership:** a borrower can change or withdraw only their own requests (`assertOwner()`).
- **Approve one** (`approveRequest()`):
  1. It locks the item.
  2. It refuses a retired item.
  3. It creates the borrow from `approvalSchedule()`, before taking stock.
  4. It takes stock with `reserveStock()`, which refuses if short.
  5. It logs the decision and the hand-over.
  6. It calls `closeIfDepleted()`.
  All of this runs in one transaction.
- **Approve all** (`approveBatch()`): runs `approveRequest()` for every pending line in one transaction. If any line fails, the whole batch rolls back and the error names the line.
- **Decline** (`declineRequest()`, `declineBatch()`): a reason of 5–500 characters is required. No stock moves.
- **Released units:** `BorrowTransaction::parseUnits()` stores them one per line. A count that differs from the quantity only adds a warning (`releasedMismatchNote()`).

## 5. Due dates, overdue and the daily sweep

- `BorrowTransaction::dueAt()`: the exact `return_date` for a timed borrow, and the end of the `return_date` day otherwise. Issued borrows have none.
- **Overdue** is worked out on every page view (`isOverdue()`, `scopeOverdue()`). No screen waits for the sweep.
- **Daily sweep:** the `notifications:return` command runs at 08:00 (`bootstrap/app.php`).
  1. It marks `Borrowed` rows that are past due as `Overdue` (never `Issued`).
  2. It queues a Return Notice to each borrower with a borrow due back that day, at most once per person per day.
  - Code: `App\Console\Commands\SendReturnNotifications`, which calls `BorrowTransactionController::sendReturnAlertNotification()`.
  - An admin can run it from `/admin/notifications` (**Run reminders now**).

## 6. Who may borrow

| Rule | Code |
|---|---|
| A **suspended** account can sign in but cannot send requests. | `ItemRequestController::store()` checks `User::isSuspended()` |
| A borrower with **any overdue borrow** cannot send requests, judged by `dueAt()`, not the stored status. Editing a waiting request is still allowed. | `ItemRequestController::store()` with `BorrowTransaction::overdue()` |
| A **deactivated** account cannot sign in or get a reset link. | `AuthenticateUser::login()`, `PasswordResetController::email()` |
| Only Instructors and Students reach the borrower pages; only Admins reach `/admin`. | `App\Http\Middleware\UserTypeMiddleware` (`userType:` in `routes/web.php`) |

## 7. Closing at zero balance

- `Equipment::closeIfDepleted()` closes an item when its balance is 0 or less. Closing sets `retired_at` and `retire_reason = 'balance_zero'`, logs `equipment_closed`, and sends the **Closed** email.
- It is called inside the same transaction:
  - after approving a non-returnable request;
  - after recording an issue;
  - after lowering the quantity on edit;
  - after a partial transfer;
  - after a partial replacement.
- A closed item counts as retired, so it cannot be lent and is hidden from pickers.
- **Reopening:** adding stock (`restockUnits()`, or an edit that raises the balance above 0) clears the close. **Restore** is refused for a closed item with nothing left. Voiding an issue does not reopen it.

## 8. Replacement

`EquipmentController::replace()`, in one transaction with the old row locked.

- The new record is always created. It does not go through `findMatch()`.
- **Whole replacement** (no `replace_units`, or all units): refused while any unit is out. The old row gets `replaced_by_id`, `replaced_at`, `replacement_reason`, `retired_at` and `retire_reason = 'replaced'`.
- **Partial replacement:** at most the units on the shelf. It lowers the old quantity with `reserveStock()`, sets the pointer and reason but does not retire, then calls `closeIfDepleted()`.
- A replaced item cannot be restored, replaced again or transferred.
- From an incident (`return_log_id`): the log must belong to that item, and the incident is marked resolved.
- **Edit guard:** changing brand, model or serial numbers of an item that has borrows is refused unless `correction_confirmed=1` is posted (`EquipmentController::update()`).

## 9. Laboratories, transfers and the location snapshot

- Every item has exactly one `location_id` (NOT NULL). An item created without one gets `Location::defaultId()`, the oldest active location (`Equipment::booted()`).
- **Edit never changes the location.** Only a transfer does.
- **Transfer** (`EquipmentController::transfer()`):
  - only units on the shelf can move (`quantity − out − issued`);
  - retired items are refused;
  - the target must be active and different;
  - a reason of 5–500 characters is required;
  - moving every unit moves the row; moving some lowers the source and adds to `findMatch()` at the target, or creates a copy;
  - a match with another unit or borrow type is refused.
- **Location snapshot:** when a borrow or request is created, or its item changes, a `saving` hook copies the item's current `location_id` onto it (`BorrowTransaction::booted()`, `ItemRequest::booted()`). Transfers never rewrite it, so reports show where the borrow happened.
- **Deactivating a location** is refused while it holds any item that is not retired (`LocationController::deactivate()`). Locations are never deleted.

## 10. Editing equipment

`EquipmentController::update()`, with a row lock:

- the total cannot go below units out + issued;
- the borrow type cannot change while units are out;
- `available_quantity` is recalculated from the totals, which also repairs drift;
- a field missing from the post keeps its value (borrow type, unit, details);
- an item that has borrows or requests cannot be deleted (`destroy()`); retire it instead.

**Matching on add** (`Equipment::findMatch()`): same name, brand and model, ignoring case and spaces, in the same location. Open items come before closed ones; manually retired items never match. A match must be answered with **Add to existing** or **Create separate record**, the latter with a reason of 5–500 characters (`EquipmentController::store()`).

**Low-balance alert** (`Equipment::checkLowBalance()`, after every `reserveStock()`, `releaseStock()` and edit):

- When available ≤ threshold (`low_balance_threshold`, or `config('office.alerts.low_balance_default')` = 2), it alerts once and stamps `low_balance_alerted_at`.
- When available rises above the threshold, it clears the stamp.
- Retired items are skipped, and so are items whose balance is 0 (they get the Closed email instead).

## 11. Void and delete

| | Void | Delete |
|---|---|---|
| Borrow | `BorrowTransactionController::void()`: needs a reason of 5–500 characters; gives stock back if the borrow was out or issued; keeps the row with `voided_at`. | `destroy()`: refused while open, while an un-voided issue, or once a return log exists. |
| Equipment | **Retire** (`retire()`, `retire_reason = 'manual'`) / **Restore** | `destroy()`: refused while any borrow or request refers to it |
| User | **Deactivate** / **Reactivate** | `UserController::destroy()`: refused for yourself, or while any borrow or request refers to the person |
| Location | **Deactivate** / **Reactivate** | not possible |

## 12. Returns and incidents

- Check-in conditions (`ReturnLog::CONDITIONS`): `Good`, `Minor damage`, `Damaged`, `Lost`. The older value `Missing parts` is still accepted.
- Remarks are required unless the condition is Good (`checkIn()`, `checkInBatch()`).
- **Return all** (`checkInBatch()`) refuses a list that no longer matches the batch's open borrows, and checks in every line in one transaction.
- **Return logs are immutable.** There is no update or delete route. Corrections are appended as notes (`ReturnLogsController::addNote()`).
- **Incident** = any condition but Good (`ReturnLog::isIncident()`). **Needs follow-up** = an incident with no outcome (`needsFollowUp()`).
- An outcome needs 5–1000 characters and can be recorded once (`ReturnLogsController::resolve()`). A Good return cannot get one.

## 13. Accounts and roles

- **Roles:** `Admin`, `Instructor`, `Student` (`users.user_type`).
- **School email:** must be on `nmsc.edu.ph`, matched as the whole domain (`User::isSchoolEmail()`).
- **Public sign-up** (`AuthenticateUser::registerPublic()`):
  - always creates a **Student**;
  - choosing Instructor only sets `instructor_requested_at`;
  - the password needs at least 8 characters with a letter and a number.
- **Admin form** (`AuthenticateUser::register()`):
  - can create Instructor, Student or Admin;
  - the password needs at least 4 characters;
  - creating an **Admin** also needs a password of at least 8 characters with letters and numbers, a reason, and the creating admin's own password.
- **Role change on edit** (`UserController::update()`): any change of role needs a reason, and who, when and why are stored. Course and year level are kept only for Students.
- **Instructor confirmation** (`confirmInstructor()` / `declineInstructor()`).
- **Password reset** (`PasswordResetController`):
  - the link lasts 60 minutes (`config/auth.php`);
  - a new link can be asked for once every 60 seconds;
  - the new password needs at least 8 characters with letters and numbers, and must not contain the email name;
  - the user's other sessions are signed out.

## 14. Audit trail

- Every action that changes data or access writes `ActivityLog::record()` inside the same transaction. A rolled-back action leaves no entry.
- The type must be a key of `ActivityLog::TYPES`, otherwise it throws.
- **Append-only:** `ActivityLog::booted()` and its query builder throw on update, save of an existing row, delete, increment and upsert. A wrong entry is answered by a later one.
- Refused actions are not logged. The one exception is `login_failed`.
- Passwords, tokens and reset links are never written. A password change is recorded only as `meta.password_changed`.

## 15. Email alerts

`App\Support\Alerts::send()`:

- checks `config('office.alerts.enabled.<event>')`;
- skips recipients without a valid address;
- queues one copy per address after the transaction commits, inside try/catch.

Mail can never block or roll back an action. Admin alerts go to `OFFICE_ALERT_EMAILS`, or to every active admin when that is empty. Each send writes `email_sent` or `email_failed` (see [admin guide §11](admin-guide.md#11-email-alerts) for the list of events).

## 16. Reports

- Filters are validated without failing the page: a bad value is dropped with a message (`ReportsController::resolveFilters()`, `resolveOfficial()`).
- The screen shows 25 rows per page, or 50 or 100 with `?per_page=` (`ReportsController::perPage()`).
- PDF and Print stop at 2,000 rows (`MAX_PAGED_ROWS`). CSV has no limit.
- CSV cells that start with `= + - @`, a tab or a carriage return get an apostrophe in front (`csvCell()`), so a spreadsheet cannot run them as formulas.
- Every export writes `report_exported`.
