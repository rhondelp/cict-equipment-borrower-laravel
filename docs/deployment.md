# Deployment

Last updated: 2026-12-14

How to install and update the system on the production server: a Hostinger VPS running MySQL. Values that depend on the server are written as `<fill in>`.

## Contents

1. [What the server needs](#1-what-the-server-needs)
2. [First install](#2-first-install)
3. [Settings (.env)](#3-settings-env)
4. [Web server](#4-web-server)
5. [Scheduler and queue worker (cron)](#5-scheduler-and-queue-worker-cron)
6. [Mail](#6-mail)
7. [Update procedure](#7-update-procedure)
8. [Roll back an update](#8-roll-back-an-update)

See also: [Operations runbook](operations.md) · [Architecture](architecture.md)

---

## 1. What the server needs

| Item | Version or detail |
|---|---|
| OS | `<fill in>` (Hostinger VPS) |
| Web server | The repository ships `public/.htaccess`, so it expects **Apache** with `mod_rewrite`. Nginx also works with the usual Laravel config. Actual server: `<fill in>` |
| PHP | 8.2, 8.3 or 8.4 (openspout supports up to 8.4) |
| PHP extensions | `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `fileinfo`, `filter`, `dom`, `libxml`, `xmlreader`, `zip`, `gd` (PDF logo), `bcmath` optional |
| Composer | 2.x |
| Node.js | 20.19 or newer (needed by Vite 7, only to build the front end) |
| MySQL | `<fill in version>` |
| HTTPS certificate | `<fill in>` (for example Let's Encrypt with certbot) |

Check the PHP side:

```bash
php -v
php -m | grep -iE "pdo_mysql|mbstring|zip|xmlreader|dom|fileinfo|gd"
```

---

## 2. First install

1. Create a MySQL database and a user for it:
   ```sql
   CREATE DATABASE <fill in db name> CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER '<fill in db user>'@'localhost' IDENTIFIED BY '<fill in password>';
   GRANT ALL PRIVILEGES ON <fill in db name>.* TO '<fill in db user>'@'localhost';
   ```
2. Clone the repository into the app folder:
   ```bash
   cd /var/www
   git clone <fill in repository URL> <fill in folder>
   cd <fill in folder>
   ```
3. Install the PHP packages without development tools:
   ```bash
   composer install --no-dev -o
   ```
4. Build the front end:
   ```bash
   npm ci && npm run build
   ```
5. Create the settings file:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
6. Edit `.env` (see [section 3](#3-settings-env)). At least set `APP_ENV`, `APP_DEBUG`, `APP_URL`, the `DB_*` keys, the `MAIL_*` keys and `QUEUE_CONNECTION`.
7. Create the tables:
   ```bash
   php artisan migrate --force
   ```
   This also creates the first location, **CICT Office**.
8. Create the first admin account:
   ```bash
   php artisan db:seed --class=AdminSeeder --force
   ```
   The account and its starting password are in `database/seeders/AdminSeeder.php`. **Change the password at once.** Either use **Forgot password?** on the sign-in page, or create your own admin account and deactivate the seeded one. Do not run the full `db:seed` on production: it adds sample people and equipment.
9. Let the web server write to the storage and cache folders:
   ```bash
   sudo chown -R <fill in web user, e.g. www-data>:<fill in web user> storage bootstrap/cache
   sudo chmod -R ug+rwX storage bootstrap/cache
   ```
10. Cache the settings, routes and views:
    ```bash
    php artisan optimize
    ```
11. Point the web server at the `public/` folder ([section 4](#4-web-server)).
12. Add the cron lines ([section 5](#5-scheduler-and-queue-worker-cron)).
13. Open the site over HTTPS and sign in.

---

## 3. Settings (.env)

These are the keys this app reads. Example values only; never put real passwords in documents.

### App

| Key | Example | Notes |
|---|---|---|
| `APP_NAME` | `"CICT Equipment Borrower"` | Shown in email footers |
| `APP_ENV` | `production` | |
| `APP_KEY` | (made by `php artisan key:generate`) | Never share or change it after go-live |
| `APP_DEBUG` | `false` | Must be `false` in production |
| `APP_URL` | `https://<fill in domain>` | Used in email links (slip, Return Logs) |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE` | `en` | |
| `APP_MAINTENANCE_DRIVER` | `file` | |
| `BCRYPT_ROUNDS` | `12` | |

The time zone is set in `config/app.php` (`Asia/Manila`), not in `.env`.

### Database

| Key | Example |
|---|---|
| `DB_CONNECTION` | `mysql` (`.env.example` says `sqlite`; change it) |
| `DB_HOST` | `127.0.0.1` |
| `DB_PORT` | `3306` |
| `DB_DATABASE` | `<fill in>` |
| `DB_USERNAME` | `<fill in>` |
| `DB_PASSWORD` | `<fill in>` |

### Sessions, cache, queue, logs

| Key | Example | Notes |
|---|---|---|
| `SESSION_DRIVER` | `database` | A password reset signs the user out of their other sessions only with this driver |
| `SESSION_LIFETIME` | `120` | minutes |
| `SESSION_SECURE_COOKIE` | `true` | once HTTPS works |
| `CACHE_STORE` | `database` | |
| `QUEUE_CONNECTION` | `database` | Needs the queue worker in cron. `sync` also works without a worker, but each action then waits for the email to send. |
| `LOG_CHANNEL` | `stack` | |
| `LOG_STACK` | `daily` | keeps one file per day in `storage/logs` |
| `LOG_LEVEL` | `error` | |
| `FILESYSTEM_DISK` | `local` | |

### Mail

| Key | Example | Notes |
|---|---|---|
| `MAIL_MAILER` | `smtp` | `log` writes mail to the log file instead (for testing) |
| `MAIL_SCHEME` | `smtp` | Laravel 12 reads `MAIL_SCHEME`, not `MAIL_ENCRYPTION`. Port 587 upgrades to TLS by itself. Use `smtps` for port 465. |
| `MAIL_HOST` | `smtp.gmail.com` | |
| `MAIL_PORT` | `587` | |
| `MAIL_USERNAME` | `<fill in mailbox>` | |
| `MAIL_PASSWORD` | `<fill in app password>` | see [section 6](#6-mail) |
| `MAIL_FROM_ADDRESS` | `<fill in mailbox>` | |
| `MAIL_FROM_NAME` | `"CICT Office"` | |

### Office settings (`config/office.php`)

| Key | Example | What it controls |
|---|---|---|
| `OFFICE_EMAIL` | `<fill in office address>` | Contact address on the public pages. Not in `.env.example`; when unset, a built-in default from `config/office.php` is used. Leave it empty to fall back to "ask at the equipment room". |
| `OFFICE_LOCATION` | `"CICT Office"` | The place named on the landing page |
| `OFFICE_TIME_LIMITED_MINUTES` | `60` | Length of a Time-Limited borrow |
| `OFFICE_NOTED_BY_NAME` | `"<fill in>"` | "Noted By" name on official reports |
| `OFFICE_NOTED_BY_POSITION` | `"<fill in>"` | "Noted By" position |
| `OFFICE_ALERT_EMAILS` | `office@example.edu, custodian@example.edu` | Who gets admin alerts; empty = all active admins |

Office hours, the default borrow period (`loan_days`), the alert switches and the default low-balance level are set in `config/office.php` itself, not in `.env`. See [operations.md](operations.md#6-change-a-setting).

Other keys in `config/` (Redis, Memcached, AWS, SQS, Postmark, Resend, Slack and so on) have defaults and are not used by this app.

**After any change to `.env`, run `php artisan config:cache`.** Otherwise the old values stay in effect.

---

## 4. Web server

Point the site at the **`public/`** folder, never at the project root.

Apache example (`<fill in>` the real names):

```apache
<VirtualHost *:443>
    ServerName <fill in domain>
    DocumentRoot /var/www/<fill in folder>/public
    <Directory /var/www/<fill in folder>/public>
        AllowOverride All
        Require all granted
    </Directory>
    SSLEngine on
    SSLCertificateFile <fill in>
    SSLCertificateKeyFile <fill in>
</VirtualHost>
```

`AllowOverride All` lets `public/.htaccess` do the URL rewriting. Redirect port 80 to 443.

---

## 5. Scheduler and queue worker (cron)

Two cron lines are needed, run as the web server user:

```bash
sudo crontab -u <fill in web user> -e
```

```cron
* * * * * cd /var/www/<fill in folder> && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
* * * * * cd /var/www/<fill in folder> && /usr/bin/php artisan queue:work --stop-when-empty --tries=3 >> /dev/null 2>&1
```

- `schedule:run` runs `notifications:return` every day at 08:00 (`bootstrap/app.php`). It marks overdue borrows and queues the "Return Notice" emails.
- `queue:work` sends the queued emails. Without it, emails wait in the `jobs` table and nobody gets them.
- Add `schedule:run` only once. Two copies would send the reminders twice.

Check them with `sudo crontab -u <fill in web user> -l`.

The files `schedule.bat` and `send_alert.bat` in the repository are for a Windows development machine. They are not used on the server.

---

## 6. Mail

**With Gmail or Google Workspace:**

1. Turn on 2-Step Verification for the sending mailbox.
2. Create an **App Password** in the Google account's security settings.
3. Put the 16-character App Password in `MAIL_PASSWORD`. The normal password will not work: Gmail answers with error `535`.
4. Set `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587` and `MAIL_SCHEME=smtp`.
5. Run `php artisan config:cache`.
6. Test: submit a request as a borrower, wait a minute, then look for "Email sent" in **Reports** → Activity Log (group "Account & system").

---

## 7. Update procedure

Run these on the server, in this order, every time new code is pulled.

1. Turn on maintenance mode:
   ```bash
   cd /var/www/<fill in folder>
   php artisan down
   ```
2. Back up the database (see [operations.md](operations.md#3-database-backup-and-restore)).
3. Pull the code:
   ```bash
   git pull
   ```
4. Install the PHP packages:
   ```bash
   composer install --no-dev -o
   ```
5. Build the front end:
   ```bash
   npm ci && npm run build
   ```
   **Do not skip this.** The built files in `public/build/assets/` are not in git; only `public/build/manifest.json` is. Without a build, the manifest points at files that do not exist and every page loads without its design.
6. Run the migrations:
   ```bash
   php artisan migrate --force
   ```
7. Clear the old caches:
   ```bash
   php artisan optimize:clear
   ```
8. Build the new caches:
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
9. Restart the queue worker, so it loads the new code:
   ```bash
   php artisan queue:restart
   ```
10. Fix permissions if new files were created as another user:
    ```bash
    sudo chown -R <fill in web user>:<fill in web user> storage bootstrap/cache
    ```
11. Turn maintenance mode off:
    ```bash
    php artisan up
    ```
12. Sign in and open Equipment, Requests and Reports to check that they load with their design.

---

## 8. Roll back an update

1. Run `php artisan down`.
2. Restore the database backup taken in step 2 (see [operations.md](operations.md#3-database-backup-and-restore)).
3. Go back to the previous code: `git checkout <previous commit>`.
4. Repeat steps 4, 5, 7, 8 and 9 of the update procedure.
5. Run `php artisan up`.

Restoring the backup is safer than `php artisan migrate:rollback`. Some migrations move existing data, and some refuse to roll back while that data exists.
