# FAQ

Last updated: 2026-12-14

## Contents

- [For borrowers](#for-borrowers)
- [For admins](#for-admins)
- [For whoever runs the server](#for-whoever-runs-the-server)

See also: [Admin guide](admin-guide.md) · [Borrower guide](borrower-guide.md) · [Glossary](glossary.md)

---

## For borrowers

**I signed up as an Instructor but my account says Student. Why?**
Every new account starts as a Student. The office confirms Instructor requests by hand. Until then you can borrow as a Student.

**Why can't I send a request?**
There are three possible reasons. You have an overdue item: return it first. Your borrowing is suspended: the message gives the reason, so speak to the office. Or you asked for more than are free.

**How long can I keep an item?**
A normal item is due back by the end of the next day. A Time-Limited item is due 1 hour after the office approves it. Items marked "Given to you" are yours to keep. See [borrower guide §7](borrower-guide.md#7-after-approval-collecting-due-dates-and-returning).

**Can I change my request after sending it?**
Yes, while it is still **Waiting**. Click **Edit** or **Withdraw** on its card.

**How many items can I ask for at once?**
Up to 10 different items in one request.

**I did not get the reset email.**
Check your spam folder. The link works for 60 minutes, and you can ask for a new one once a minute. A deactivated account cannot get a link; ask the office.

**Where is my slip?**
On your dashboard, click **Print slip** on the card, or **Slip** under **Show earlier activity**. The approval email also links to it.

**What are the office hours?**
Monday to Friday, 8:00 AM – 5:00 PM.

## For admins

**Should I retire or delete an item?**
Retire. Delete is only offered when nothing refers to the item, and retiring keeps its history in every report.

**The Approve button says "Can't fill". What do I do?**
There are not enough units on the shelf. Decline with a reason, or wait for units to come back and approve then.

**An item disappeared from the borrower's list after I issued the last units. Why?**
Its balance reached zero, so the system closed it. Add stock with **Add equipment** → **Add to existing** to open it again.

**I recorded a borrow against the wrong person. How do I fix it?**
If it is still open, click the pencil and change the **Borrower**. Otherwise click the bin and **Void borrow** with a reason. The record stays visible as a mistake.

**Why can't I delete a borrow?**
Delete is refused for open borrows, issues and anything with a return log. Use **Void** instead.

**A return was logged with the wrong condition. Can I edit it?**
No. Return logs cannot be edited. Click **Add a correction** and write what is right.

**How do I move items to another laboratory?**
Open the item with the pencil, click **Transfer**, choose **Move to**, the number of units and a reason. Only units on the shelf can move.

**What does "Serviceable" mean on the Inventory Report?**
The item has no damaged or lost returns waiting for an outcome. Record outcomes in **Return Logs** to make it serviceable again.

**Who gets the email alerts?**
The addresses in the server setting `OFFICE_ALERT_EMAILS`, or every active admin when it is empty. See [admin guide §11](admin-guide.md#11-email-alerts).

**The PDF or Print button is greyed out on a report.**
The report has more than 2,000 rows. Narrow the dates or filters, or use **Export CSV**.

**How do I change "Noted By" on the official reports?**
It is a server setting (`OFFICE_NOTED_BY_NAME`, `OFFICE_NOTED_BY_POSITION`). Ask whoever runs the server; see [operations §6](operations.md#6-change-a-setting).

## For whoever runs the server

**After `git pull` the pages have no design.**
Run `npm ci && npm run build`. The built files are not in git. See [operations §9](operations.md#9-troubleshooting).

**Emails stopped. Where do I look?**
Look in **Reports** → Activity Log for "Email failed" entries. Then run `php artisan queue:failed`, and check the `queue:work` cron line. See [operations §5](operations.md#5-failed-emails).

**I changed `.env` but nothing changed.**
Run `php artisan config:cache`, then `php artisan queue:restart`.
