# Admin Guide

Last updated: 2026-12-14

This guide is for office staff with an **Admin** account. Each section is one task. Words in **bold** are the exact words you see on the screen.

## Contents

1. [Sign in and sign out](#1-sign-in-and-sign-out)
2. [The menu](#2-the-menu)
3. [The dashboard](#3-the-dashboard)
4. [Equipment](#4-equipment)
5. [Laboratories & Offices](#5-laboratories--offices)
6. [Users](#6-users)
7. [Requests](#7-requests)
8. [Borrow Transactions](#8-borrow-transactions)
9. [Return Logs](#9-return-logs)
10. [Reports](#10-reports)
11. [Email alerts](#11-email-alerts)
12. [Screenshots to capture](#12-screenshots-to-capture)

See also: [Glossary](glossary.md) · [FAQ](faq.md) · [Business rules](business-rules.md)

---

## 1. Sign in and sign out

**To sign in:**

1. Open the system's web address.
2. Click **Sign in**.
3. Type your school email in **School email**.
4. Type your password in **Password**.
5. Tick **Keep me signed in on this computer** only on your own computer.
6. Click **Sign in**.

You land on the dashboard.

![The sign-in page](images/sign-in.png)

**If you forgot your password:**

1. On the sign-in page, click **Forgot password?**.
2. Type your school email.
3. Open the email you receive and click the link. The link works for 60 minutes.
4. Type a new password. It needs at least 8 characters, with letters and numbers. It must not contain the part of your email before the @.

**To sign out:**

1. At the bottom of the menu, click the three dots next to your name.
2. Click **Logout**.

---

## 2. The menu

The menu on the left has these links:

| Link | What it opens |
|---|---|
| **Dashboard** | What needs your attention today |
| **Equipment** | The inventory |
| **Users** | All accounts |
| **Laboratories & Offices** | Where equipment is kept |
| **Borrow Transactions** | Everything lent out or issued |
| **Requests** | Requests from borrowers. The red number is how many are waiting. |
| **Return Logs** | Every return, and the damaged or lost ones |
| **Reports** | The activity log and the official reports |

Most lists have a **Location** drop-down at the top right. It shows one laboratory or office at a time. The choice is remembered on Equipment, Borrow Transactions, Requests and Return Logs until you change it.

---

## 3. The dashboard

The dashboard shows four panels:

- **Needs your attention**: borrows that are overdue or due back today, requests awaiting review, items that are fully out, damaged or lost returns with no outcome, instructor requests, and restricted accounts. Click an entry to go to those records.
- **Currently released**: what is out with borrowers now.
- **Stock to watch**: items that are running low or fully out.
- **Activity**: the latest things that happened.

To record a borrow straight away, click **New transaction**.

![The admin dashboard](images/admin-dashboard.png)

---

## 4. Equipment

Click **Equipment** in the menu. Each row is one record: the name and borrow type, then the location, brand/model and description, then how many units are available, the status, and the action buttons.

The row buttons, from left to right:

| Button | What it does |
|---|---|
| ⓘ (Details) | Shows every detail of the item |
| Pencil (Edit) | Opens the item to change it |
| Arrows (Replace) | Replaces the item with a new one |
| Wrench (Log maintenance / repair) | Records maintenance or a repair |
| Bin (Remove) | Retires or deletes the item. On a retired item it becomes **Restore**. |

Use the chips (**All**, **Lendable**, **Running low**, **Fully out**, **Returnable**, **Time-Limited**, **Non-Returnable**, **Replaced**), the **Sort** box and **Search equipment** to narrow the list.

![The equipment list](images/equipment-list.png)

### 4.1 Words used on this page

- **Borrow type** sets how an item goes out:
  - **Returnable**: lent for days, due back on a date.
  - **Time-Limited**: lent for a short time, due back at an exact time (1 hour by default).
  - **Non-Returnable**: given out for good, for example paper or cables. Handing one out is called an **issue**, and the record shows **Issued**.
- **Unit** is what the quantity is counted in: pc, set, box, pair, pack or roll.
- **Available** is how many units are on the shelf right now.
- **Balance** is how many units the office still owns: the total minus the units issued. Borrowed units still count, because they come back.
- **Running low** means 30% or fewer of the units are on the shelf (the stat card says "Under 30% available"). **Fully out** means none are.
- **Retired** means the item is no longer lent out, but its history is kept.
- **Closed — zero balance** means every unit was issued, so the system closed the item by itself.
- **Replaced** means the item was swapped for a new record, which carries on in its place.
- **Serviceable** means the item has no unresolved damaged or lost returns. It is worked out by the system; you never type it.

### 4.2 Add an item

1. Click **Add equipment**.
2. Type the name in **Equipment name**.
3. Choose the **Laboratory / Office** where it is kept.
4. Under **Borrow type**, click **Returnable**, **Time-Limited** or **Non-Returnable**.
5. Optional: type a **Category**, for example "Projectors". Borrowers see items grouped by category.
6. Set **Units to add**.
7. Check **Unit**. It starts as "pc".
8. Optional: set **Low-balance alert at**. When the available units drop to this number or below, the office gets one email. Leave it blank to use the default (2).
9. Optional: type a **Description**.
10. Optional: under **Specifications**, fill in **Brand**, **Model**, **Serial no(s).** (one per line), **Property no(s).** (one per line), **Specifications**, **Date acquired** and **Cost (₱)**.
11. Optional: open **Extra notes** and type anything staff should know.
12. Click **Add to inventory**.

![The Add equipment form](images/equipment-add.png)

**If the item already exists** in that laboratory or office (same name, brand and model), the form shows "This item already exists". Choose one:

- **Add to existing**: adds the units to the existing record. A closed item opens again.
- **Create separate record**: makes a new record anyway. You must type why in **Why does this need its own record?**.

More serial numbers than units is only a warning. The item is still saved.

### 4.3 Import many items from a spreadsheet

1. Click **Import**.
2. Click **Download template (XLSX)**.
3. Fill in one row per item. The columns marked * are required. The "Lists" sheet shows the allowed borrow types and laboratories.
4. Save the file as XLSX or CSV. It can be at most 2 MB and 1,000 rows.
5. Click **Import** again, choose the file, and click **Upload and preview**.
6. Read the preview. Rows with errors show what is wrong, for example "Row 3, Quantity: Enter at least 1." They are skipped.
7. For a row that matches an existing item, choose **Add to existing**, **Create new** or **Skip**.
8. Click **Import**.

The import is all or nothing: if anything changed since the preview, nothing is saved and you are told why. To stop, click **Cancel import**.

![The import preview](images/equipment-import-preview.png)

### 4.4 Edit an item

1. Click the pencil on the item's row.
2. Change what you need. **Total units owned** cannot go below the units that are out or issued.
3. Click **Save changes**.

Some changes are refused or need a choice:

- **Borrow type** cannot change while units are out.
- **Brand, model or serial numbers** of an item that has been borrowed: the form asks "Changing these rewrites history. Is this a replacement?". Click **Replace instead** if it is a different item. Click **Just a correction** if you are fixing a typo.

### 4.5 Move an item to another laboratory or office (Transfer)

1. Click the pencil on the item's row.
2. Next to the location, click **Transfer**.
3. Choose the place in **Move to**.
4. Type **How many** units to move. Only units on the shelf can move.
5. Type a **Reason** (5 to 500 characters).
6. Click **Transfer**.

Moving every unit moves the whole record, with its history. Moving some units creates or adds to a record at the new place. Serial numbers, property numbers, cost and notes are not copied, so edit both records afterwards.

### 4.6 Retire, restore or delete an item

1. Click the bin on the item's row.
2. Read the dialog. It shows units owned, units out with borrowers, and how many borrows and requests refer to the item.
3. Click one:
   - **Retire item**: the item stops being lendable, and its history stays. Use this in almost every case.
   - **Delete permanently**: removes the record. This only appears when nothing refers to the item.
   - **Keep item**: cancels.

**To restore** a retired item, click the restore button (circular arrow) on its row, then click **Restore item**.

A closed item cannot be restored this way. Add stock instead (see below).

### 4.7 Closing at zero balance

You do not close items yourself. When the last units of an item are issued, the system closes it. The status reads **Closed — zero balance**, borrowers stop seeing it, and the office gets an email.

**To open it again**, add stock: click **Add equipment**, enter the same name, brand, model and place, then click **Add to existing**. Raising the total on the edit form also reopens it.

### 4.8 Replace an item

Use this when an item is swapped for a new one, for example a broken projector replaced by a new model. The old record keeps its history. It is never edited into the new item.

1. Click the arrows (Replace) on the item's row. You can also click **Replace** in the Details window.
2. Fill in the new item: **New item name**, **Brand**, **Model**, **Serial no(s). of the new units**, **Date acquired**, **Cost (₱)**, **Units on the new record** and **Laboratory / Office**. Category, borrow type, unit and specifications are copied from the old item.
3. Type a **Reason**.
4. If some units are out with borrowers, you can only replace units on the shelf. Type the number in **Replace only this many units from the shelf**.
5. Click **Replace**.

Replacing every unit retires the old record as **Replaced**. Replacing some units lowers the old record's total and links it to the new one. Both records show links to each other. The office gets an email.

### 4.9 Log maintenance or a repair

1. Click the wrench on the item's row.
2. Under **What kind of work**, click **Maintenance** (routine care) or **Repair** (something was broken).
3. Type **What was done**.
4. Check **Date done**. It cannot be in the future.
5. Optional: type the **Cost (₱)** and **Notes**.
6. Click **Save record**.

This is a record only. It does not change stock or status. You find it later in **Reports** (Activity Log, type "Maintenance logged" or "Repair logged"). Retired items cannot get a record.

---

## 5. Laboratories & Offices

Every item belongs to exactly one laboratory or office. It changes place only by a transfer. The first location, **CICT Office**, was created by the system.

**To add one:**

1. Click **Laboratories & Offices** in the menu.
2. Click **Add location**.
3. Type the **Name**.
4. Choose the **Type**: Laboratory or Office.
5. Optional: type the **Room**, and choose a **Custodian** (the staff member in charge).
6. Click **Add location**.

**To edit one:** click the pencil on its row, change the details, and click **Save changes**.

**To deactivate one:** click the deactivate button on its row, then click **Deactivate** (or **Keep it active** to cancel). This is refused while the place still holds equipment that is not retired, so transfer the items first. Locations are never deleted. To bring one back, click the reactivate button on its row.

---

## 6. Users

Click **Users** in the menu. Each row shows the person, their role, contact details, what they hold now, and their class schedules.

### 6.1 Add an account

1. Click **Add user**.
2. Type the **Full name** and **Email address**. It must end in `@nmsc.edu.ph`.
3. Optional: type a **Contact** number.
4. Choose the **Role**: **Instructor**, **Student** or **Admin (staff)**.
5. For a student, you can fill in **Course** and **Year level**.
6. Type a **Password** (at least 4 characters) and **Confirm password**.
7. Click **Create account**.

**Adding another admin** needs three more things:

- the password must be at least 8 characters, with letters and numbers;
- a reason in **Why this role change**;
- your own password in **Your password**.

### 6.2 Edit an account

1. Click the pencil on the person's row.
2. Change the details.
3. To set a new password for them, type it in **Password** and **Confirm password**. Leave both blank to keep the current one.
4. If you change the **Role**, you must type a reason.
5. Click **Save changes**.

### 6.3 Instructor requests

People who pick Instructor when they sign up start as Students. They appear under **Instructor requests** on the Users page and on the dashboard.

1. Check that the person really teaches.
2. Click **Confirm instructor** to make them an Instructor, or **Keep as student** to decline.

### 6.4 Class schedules

Class schedules belong to instructors. You can attach one to a borrow.

1. Click **Add schedule** at the top of the page.
2. Choose the **Instructor**.
3. Fill in **Subject code**, **Subject name**, **Year level**, **Block**, **Meets** (for example "MWF 8:00 AM – 10:00 AM") and **Room**.
4. Click **Save schedule**.

To see, edit or delete an instructor's schedules, click "N class schedules" on their row.

### 6.5 Suspend borrowing

A suspended person can still sign in, but cannot send new requests.

1. Click the ban button on the person's row.
2. Type **Why**.
3. Click **Suspend borrowing**.

To undo it, find the person under **Restricted accounts** and click **Let them borrow again**.

### 6.6 Deactivate or delete an account

A deactivated person cannot sign in. Their history stays.

1. Click the bin on the person's row.
2. Click **Deactivate account**, or **Keep account** to cancel.

**Delete permanently** only appears when the person has no borrows or requests on record. You cannot delete your own account. To bring a deactivated account back, click **Reactivate** under **Restricted accounts**.

---

## 7. Requests

Click **Requests** in the menu. **Waiting on you** lists the requests to decide, oldest first. **Decided** lists past decisions.

Each waiting request shows:

- the item, laboratory or office, borrower, role, and how long ago they asked;
- what approving leaves on the shelf, the brand and model, and what the borrower already holds;
- warnings, for example "Earlier requests in this queue already claim 4 of the 6 available", or that the borrower has overdue items;
- the **Purpose** on one line. Click **More** to read all of it.

![A waiting request](images/request-pending.png)

### 7.1 Check the exact item

1. Click **Item facts and units to release**.
2. Read the brand and model, category, laboratory or office, borrow type, quantity, stock now and after approval, and the serial and property numbers on record.

### 7.2 Approve one request

1. Optional: in **Units released (serial/property no., optional)**, type or tap the serial or property numbers you are handing over.
2. Click **Approve**.
3. Read the confirmation. It lists each item and its due date.
4. Click **Yes, approve**.

Approving takes the units off the shelf and creates the borrow:

- **Returnable**: due at the end of tomorrow. The period is set in `config/office.php` (`loan_days`, currently 1 day).
- **Time-Limited**: due 1 hour after approval.
- **Non-Returnable**: **Issued**. Nothing is due back.

If the number of units released does not match the quantity, you see a note. It is only a warning.

The button reads **Can't fill** when there is not enough stock, and **Retired** when the item was retired. Both cannot be clicked.

### 7.3 Approve a request for several items

A request for several items shows as one card ("3 items requested together").

- To approve everything, click **Approve all**, then **Yes, approve**. If any item cannot be filled, nothing is approved and you are told which item.
- To approve one item, click **Approve** on its line.

### 7.4 Decline

1. Click **Decline** (or **Decline all** for a multi-item request).
2. In **Why are you declining?**, write a reason the borrower will read. It needs at least 5 characters.
3. Click **Decline request**.

---

## 8. Borrow Transactions

Click **Borrow Transactions** in the menu. Overdue borrows come first. Items borrowed together are grouped under one heading.

The chips **Active**, **Overdue**, **Returned**, **All**, and **Issued** and **Void** when there are any, narrow the list. Use **Sort** and **Search borrows** too.

The row buttons are **Check in** (tick), **Email borrower** (envelope), **Edit borrow** (pencil) and **Remove record** (bin). Click the arrow at the start of a row to see the purpose, remarks, class schedule and return details.

![The borrow list](images/borrow-list.png)

### 8.1 Record a borrow directly (without a request)

1. Click **New transaction**.
2. Choose the **Borrower**.
3. Under **Equipment**, tick each item being handed over and set its quantity. You can search by name.
4. Optional: type the serial or property numbers for each item.
5. Set **Taken out**. Set **Due back** for anything that must come back. Time-Limited items need a time.
6. Type the **Purpose**.
7. Optional: choose a **Class schedule** and type **Remarks**.
8. Click **Record borrow**.

Each item is recorded by its own borrow type. Non-Returnable items are recorded as **Issued**.

### 8.2 Edit a borrow

1. Click the pencil on the row.
2. Change the **Borrower**, **Equipment**, **Taken out**, **Due back**, **Units**, **Purpose**, **Class schedule** or **Remarks**.
3. Click **Save changes**.

Only open borrows can be edited. Issued records cannot be edited: void them instead.

### 8.3 Check in one item

1. Click the tick on the row.
2. Choose the condition: **Good**, **Minor damage**, **Damaged** or **Lost**.
3. For anything but Good, describe the problem in **Remarks**.
4. Click **Confirm return**.

The units go back on the shelf. A return log is written. Damaged and lost returns appear under **Needs follow-up** in Return Logs.

### 8.4 Return all items of a multi-item borrow

1. On the group heading, click **Return all**.
2. Choose a **Condition** for each item. Describe the problem for each item that is not Good.
3. Click **Confirm all returns**.

### 8.5 Email the borrower

1. Click the envelope on the row.
2. In the drop-down, choose **Return reminder (written for this borrow)**, or choose **Write my own** and type **Your message**. Issued items can only get your own message.
3. Click **Send email**.

This sends at once, and you see whether it worked.

### 8.6 Void or delete a borrow

- **Void** marks a record as a mistake. It stays visible with the reason, and if the units were still out or issued, they go back on the shelf. Use Void in almost every case.
- **Delete** erases the record. It is refused while the borrow is open, while it is an issue, and once it has a return log. In practice only old records with no return log can be deleted.

1. Click the bin on the row.
2. To void: type the **Reason for voiding** (at least 5 characters), then click **Void borrow**.
3. To delete, when the dialog offers it: click **Delete permanently**.
4. To cancel: click **Keep record**.

A voided record has no bin button any more.

---

## 9. Return Logs

Click **Return Logs** in the menu. Return logs cannot be edited or deleted. A mistake is corrected by adding a note.

### 9.1 Damaged and lost returns (incidents)

**Needs follow-up** lists every return that was not in Good condition and has no outcome yet. This includes Minor damage.

1. Click **Record outcome** on the incident.
2. Either click **Replaced** to replace the item (see [4.8](#48-replace-an-item)), or type **What happened**, for example "Repaired the lens cap; no charge".
3. Click **Record outcome**.

The incident moves to the list below. An outcome cannot be changed later; add a note instead.

### 9.2 Add a correction

1. Click **Add a correction** on the return.
2. Type the **Correction**.
3. Click **Append note**.

### 9.3 Item history

Click **Item history** on a return to see every return of that item and how often it came back damaged or lost. **Borrow record** opens the borrow itself.

Use the chips, **Returned between** and **Search return logs** to narrow the list.

---

## 10. Reports

Click **Reports** in the menu. The tabs at the top are:

| Tab | What it lists |
|---|---|
| **Activity Log** | Everything that happened, newest first |
| **Borrower Report** | Each borrow in a date range |
| **Inventory Report** | Every item that is not retired, with its condition |
| **Not Yet Returned** | Everything still out, soonest due first |
| **Most Borrowed** | Items ranked by how often they were borrowed |
| **Defective Items** | Unresolved damaged or lost returns, newest first |
| **Inventory by Laboratory** | One row per laboratory or office, with totals |

![The Reports screen](images/reports.png)

### 10.1 Filter a report

1. Pick a tab.
2. Set the filters. Different reports have different filters:
   - **From** and **To (whole day included)**, or the quick links **Last 7 days**, **Last 30 days**, **This month** and **All time**;
   - **Laboratory / Office** (every report);
   - Activity Log only: **Activity**, **Equipment**, **Person (acted or affected)**, **Status after** and **Search**;
   - Inventory Report: **Category**, **Status** (serviceable or non-serviceable) and **Show closed**;
   - Most Borrowed: **Show** (top 10, 25 or 50).
3. Optional: tick **Group by laboratory / office** to split the rows into one section per place, with subtotals.
4. Click **Apply filters**.

To start again, click **Clear filters**. Each screen shows 25 rows per page. Change **Rows per page** to 50 or 100.

The laboratory filter works two ways. Borrower Report, Not Yet Returned and Most Borrowed use the place **at the time of borrowing**. Inventory and Defective Items use where the item is **now**.

### 10.2 Print or export

- **Export CSV** downloads every matching row, for Excel.
- **Export PDF** downloads a PDF.
- **Print** opens a print view in a new tab.

PDF and Print stop at 2,000 rows. If there are more, narrow the filters or use CSV. Each export is written to the Activity Log.

The official reports print a signature block:

- **Prepared By:** the admin who generated the report.
- **Noted By:** the name and position set in the server settings (`OFFICE_NOTED_BY_NAME` and `OFFICE_NOTED_BY_POSITION`). If they are empty, a blank line is printed to sign over. To change them, see [operations.md](operations.md#6-change-a-setting).

---

## 11. Email alerts

The system sends these emails by itself. They go out a minute or so after the action, so a mail problem never stops your work.

| When | Who gets it |
|---|---|
| A borrower sends a request | The office (see below) |
| A request is approved | The borrower: items, due date and time, and a link to the slip |
| A request is declined | The borrower, with your reason |
| You record a borrow or an issue on **New transaction** | The borrower |
| A return is recorded | The borrower |
| A return is **Damaged** or **Lost** | The office |
| An item's available units drop to its low-balance alert | The office, once, until stock rises above it again |
| An item closes at zero balance | The office |
| An item is replaced | The office |
| Every morning at 8:00, for borrows due back that day | The borrower ("Return Notice") |

**"The office"** means the addresses in the `OFFICE_ALERT_EMAILS` setting, or every active admin account when that setting is empty.

Each email sent or failed is recorded in the Activity Log as "Email sent" or "Email failed". Filter the Activity Log by "Account & system" to see them.

The morning reminders also appear on the Notifications page, at the address `/admin/notifications`. The menu has no link to it. Click **Run reminders now** there to run the morning reminders at once.

---

## 12. Screenshots to capture

Save each one in `docs/images/` with the name shown.

| File | Page | State |
|---|---|---|
| `sign-in.png` | Sign-in page | Empty form |
| `admin-dashboard.png` | Dashboard | With some requests waiting and an overdue borrow |
| `equipment-list.png` | Equipment | List with several items, one running low |
| `equipment-add.png` | Equipment → **Add equipment** | Form filled in, with Specifications open |
| `equipment-import-preview.png` | Equipment → **Import** → preview | One good row, one error row, one matched row |
| `request-pending.png` | Requests | One waiting request with **Item facts and units to release** open |
| `borrow-list.png` | Borrow Transactions | A multi-item group and an overdue row |
| `reports.png` | Reports → Inventory Report | **Group by laboratory / office** ticked |
