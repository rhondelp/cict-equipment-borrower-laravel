# Operations Runbook

Last updated: 2026-12-14

How to keep the live system healthy. Commands are run in the app folder on the server (`cd /var/www/<fill in folder>`), as the web server user or with `sudo -u <fill in web user>`.

## Contents

1. [Daily checks](#1-daily-checks)
2. [Weekly checks](#2-weekly-checks)
3. [Database backup and restore](#3-database-backup-and-restore)
4. [Reading the logs](#4-reading-the-logs)
5. [Failed emails](#5-failed-emails)
6. [Change a setting](#6-change-a-setting)
7. [Add an admin](#7-add-an-admin)
8. [Start of semester](#8-start-of-semester)
9. [Troubleshooting](#9-troubleshooting)

See also: [Deployment](deployment.md) · [Admin guide](admin-guide.md)

---

## 1. Daily checks

1. Sign in as an admin and open the **Dashboard**. Read **Needs your attention**.
2. Open **Requests** and decide what is waiting.
3. Open **Borrow Transactions** and click the **Overdue** chip. Follow up as needed.
4. Check that emails are going out. Open **Reports**, set **Activity** to "Account & system", and look for "Email sent" entries from today. "Email failed" entries give the reason.
5. Check that the morning reminders ran: open `/admin/notifications` and look for today's "Return Notice" entries (only when something was due today).

## 2. Weekly checks

1. Open **Return Logs** and clear **Needs follow-up** by recording outcomes.
2. Look for stuck or failed email jobs:
   ```bash
   php artisan queue:failed
   php artisan tinker --execute="echo DB::table('jobs')->count();"
   ```
   The `jobs` count should be 0 or close to it.
3. Check the disk space: `df -h`.
4. Check that last week's database backups exist and are not empty (see below).
5. Look in `storage/logs/` for new errors (see [section 4](#4-reading-the-logs)).

---

## 3. Database backup and restore

**Back up** (run daily from cron, and always before an update):

```bash
mysqldump --single-transaction --routines -u <fill in db user> -p <fill in db name> \
  | gzip > /var/backups/cict/cict-$(date +%F).sql.gz
```

For cron, put the credentials in a `~/.my.cnf` file readable only by that user instead of typing `-p`:

```cron
0 2 * * * mysqldump --single-transaction --routines <fill in db name> | gzip > /var/backups/cict/cict-$(date +\%F).sql.gz
```

**Where to keep copies:**

- on the server, in `/var/backups/cict/` (`<fill in>`), keeping at least 14 days;
- off the server too, for example a weekly download to an office computer or cloud drive (`<fill in>`). A backup that only lives on the server is lost with the server.

Delete old local copies, for example after 30 days:

```bash
find /var/backups/cict -name "*.sql.gz" -mtime +30 -delete
```

**Restore:**

1. Run `php artisan down`.
2. Restore the file:
   ```bash
   gunzip < /var/backups/cict/cict-<date>.sql.gz | mysql -u <fill in db user> -p <fill in db name>
   ```
3. Run `php artisan optimize:clear` and then `php artisan optimize`.
4. Run `php artisan up`.

Try a restore into a spare database once a term, to prove the backups work.

---

## 4. Reading the logs

Errors are written to `storage/logs/`. That is `laravel.log`, or one file per day (`laravel-YYYY-MM-DD.log`) when `LOG_STACK=daily`.

```bash
ls -lh storage/logs/
tail -n 100 storage/logs/laravel.log
grep -n "ERROR" storage/logs/laravel.log | tail -20
```

Lines to look for:

- `Alert email "<event>" to <address> failed: ...`: an automatic email failed. The reason follows.
- `production.ERROR: ...`: an error behind a 500 page. The lines after it show where.

Activity in the app (who did what) is in **Reports** → **Activity Log**, not in these files.

---

## 5. Failed emails

Emails are queued and sent by the queue worker ([deployment §5](deployment.md#5-scheduler-and-queue-worker-cron)). A send is tried 3 times. After that, the job goes to `failed_jobs` and "Email failed" is written to the Activity Log.

```bash
php artisan queue:failed          # list failed jobs with their IDs
php artisan queue:retry all       # try every failed job again
php artisan queue:retry <id>      # try one again
php artisan queue:forget <id>     # drop one
php artisan queue:flush           # drop all failed jobs
```

Fix the cause first, usually the mail settings, before you retry.

---

## 6. Change a setting

| Setting | Where | Notes |
|---|---|---|
| Office hours (days, opening and closing time) | `config/office.php` → `hours` | `days` uses 1 = Monday … 7 = Sunday; times are 24-hour, for example `'08:00'` |
| Default borrow period | `config/office.php` → `loan_days` | currently `1` (due at the end of the next day) |
| Length of a Time-Limited borrow | `.env` → `OFFICE_TIME_LIMITED_MINUTES` | default 60 |
| "Noted By" on official reports | `.env` → `OFFICE_NOTED_BY_NAME`, `OFFICE_NOTED_BY_POSITION` | |
| Who gets admin alerts | `.env` → `OFFICE_ALERT_EMAILS` | comma-separated; empty = all active admins |
| Turn one email alert on or off | `config/office.php` → `alerts.enabled` | `true` / `false` per event |
| Default low-balance level | `config/office.php` → `alerts.low_balance_default` | currently 2 |
| Office contact address on public pages | `.env` → `OFFICE_EMAIL` | |
| Mail server | `.env` → `MAIL_*` | see [deployment §6](deployment.md#6-mail) |

Values in `config/office.php` are part of the code. Change them in the repository, commit, and deploy with the [update procedure](deployment.md#7-update-procedure). Editing the file on the server works too, but the next `git pull` may conflict with it.

**After every change to `.env` or `config/`, run:**

```bash
php artisan config:cache
php artisan queue:restart
```

Without `config:cache`, the old values stay in effect.

---

## 7. Add an admin

1. Sign in as an admin.
2. Open **Users** and click **Add user**.
3. Choose **Admin (staff)** as the **Role**.
4. Fill in the name and an `@nmsc.edu.ph` email.
5. Set a password of at least 8 characters with letters and numbers.
6. Type a reason in **Why this role change**.
7. Type your own password in **Your password**.
8. Click **Create account**.

If no admin can sign in at all, run `php artisan db:seed --class=AdminSeeder --force` on the server. It creates or resets the seeded admin from `database/seeders/AdminSeeder.php`. Change that password right after.

---

## 8. Start of semester

1. **Old accounts:** there is no bulk tool. In **Users**, deactivate each graduated or departed person with the bin button, then **Deactivate account**. Their history stays. Check first that they hold nothing; the row shows what they hold.
2. **Instructor requests:** confirm or decline everything under **Instructor requests**.
3. **Class schedules:** for each instructor, open "N class schedules" on their row. Delete last term's schedules and add the new ones (**Add schedule**).
4. **Suspensions:** review **Restricted accounts** and lift suspensions that no longer apply.
5. **Stock count:** print the **Inventory Report** (tick **Show closed** if needed) and compare it with the shelves. Fix totals with the pencil (Edit) on Equipment.
6. **Laboratories:** check **Laboratories & Offices** for new rooms or custodians.
7. **Settings:** check office hours, the borrow period and "Noted By" ([section 6](#6-change-a-setting)).

---

## 9. Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| Pages load with no design (plain text, big icons) after a pull | The front end was not rebuilt. `public/build/manifest.json` (in git) points at asset files that do not exist on the server. | `npm ci && npm run build` |
| Error "Vite manifest not found" or "Unable to locate file in Vite manifest" | Same: missing or stale build | `npm ci && npm run build`, then `php artisan view:clear` |
| 500 error after a pull | Missing PHP packages, a pending migration, or a stale cache | `composer install --no-dev -o`, `php artisan migrate --force`, `php artisan optimize:clear`, then `php artisan optimize`. Read `storage/logs` for the exact error. |
| Error mentioning a missing table or column | Migrations not run | `php artisan migrate:status`, then `php artisan migrate --force` |
| Old values still used after editing `.env` | The config is cached | `php artisan config:cache` |
| A new page or button gives 404 after a pull | The route cache is stale | `php artisan route:clear`, then `php artisan route:cache` |
| Emails not sending; "Email failed" with `535` | Gmail refused the login: a normal password instead of an App Password, or 2-Step Verification is off | Create an App Password ([deployment §6](deployment.md#6-mail)), put it in `MAIL_PASSWORD`, run `php artisan config:cache`, then `php artisan queue:retry all` |
| Emails not sending; no "Email failed" either | The queue worker is not running, so jobs wait in `jobs` | Check `crontab -l` for the `queue:work` line; run `php artisan queue:work --stop-when-empty` once by hand |
| Emails go to the log file instead of out | `MAIL_MAILER=log` | Set `MAIL_MAILER=smtp`, then `php artisan config:cache`. Jobs already queued keep the old mailer; send new test mail. |
| "Permission denied" for `storage/` or `bootstrap/cache` | Files created by another user (often after running artisan as root) | `sudo chown -R <web user>:<web user> storage bootstrap/cache` and `sudo chmod -R ug+rwX storage bootstrap/cache` |
| Borrowers get the morning reminder twice | `schedule:run` is in cron twice, or in two users' crontabs | Keep one line |
| No morning reminders at all | `schedule:run` missing from cron | Add it ([deployment §5](deployment.md#5-scheduler-and-queue-worker-cron)) |
| Spreadsheet import fails with a class or zip error | PHP `zip` or `xmlreader` extension missing | Install the extension and restart PHP |
| PDF export is slow or fails on a big report | Over 2,000 rows is refused; near the limit dompdf is heavy | Narrow the filters, or use **Export CSV** |
