# CICT Equipment Borrower System

Last updated: 2026-12-14

A web app that the College of Information and Communications Technology (CICT) office uses to lend out its equipment. Borrowers ask for items online. Office staff approve the requests, hand the items over, check them back in, and print reports.

## Contents

- [Who uses it](#who-uses-it)
- [What it does](#what-it-does)
- [Tech stack](#tech-stack)
- [Run it on your own computer](#run-it-on-your-own-computer)
- [Documentation](#documentation)

## Who uses it

There are three kinds of account.

| Role | What they do | Where they land after signing in |
|---|---|---|
| **Admin** | Office staff. They manage equipment, laboratories and offices, users, requests, borrows, returns and reports. | `/admin/dashboard` |
| **Instructor** | A borrower. Instructors can also have class schedules attached to their borrows. | `/borrower/dashboard` |
| **Student** | A borrower. | `/borrower/dashboard` |

Anyone with an `@nmsc.edu.ph` address can sign up. Every new account starts as a **Student**. A person who picks Instructor at sign-up becomes an Instructor only after an admin confirms it. Only an admin can create another admin.

## What it does

**For borrowers**

- Sign up, sign in, and reset a forgotten password by email.
- Request one item, or up to 10 items in one request. They can search and filter the list, or upload a filled-in request sheet (Excel or CSV).
- Edit or withdraw a request while it is still waiting.
- See what is due and what is overdue, and print a borrowing slip.
- Get email when a request is approved or declined, when a borrow or return is recorded, and on the day an item is due.

**For admins**

- **Equipment:** add items with full details. Each item has a unit, a laboratory or office, and a borrow type (Returnable, Time-Limited or Non-Returnable). Items can be added one by one or imported from a spreadsheet. Admins can transfer items between laboratories, retire and restore them, and replace them, and keep a maintenance and repair log. An item whose last units were issued is closed automatically.
- **Laboratories & Offices:** every item belongs to exactly one location.
- **Users:** add and edit accounts, attach class schedules, confirm Instructor requests, suspend borrowing, and deactivate accounts.
- **Requests:** check the exact item, then approve or decline it, one at a time or a whole request at once. Admins can record the serial or property numbers of the units handed out.
- **Borrow Transactions:** record a borrow or an issue directly, edit it, check items in (one or all), and void or delete mistakes.
- **Return Logs:** see damaged and lost returns, record what happened, and add corrections.
- **Reports:** an activity log plus six official reports. Each can be filtered by laboratory or office, grouped by laboratory, and exported to CSV, PDF or print, with Prepared By / Noted By signatures.
- **Email alerts:** new requests, damaged or lost returns, low stock, closed items and replacements are emailed to the office.
- **Audit trail:** every change is written to an activity log that cannot be edited.

## Tech stack

| Part | Version |
|---|---|
| PHP | 8.2 or newer (`composer.json`: `^8.2`) |
| Laravel | 12 (`laravel/framework` v12.32.0 in `composer.lock`) |
| Database | MySQL in production. The tests use SQLite in memory. |
| PDF export | `barryvdh/laravel-dompdf` v3.1.2 (dompdf v3.1.6) |
| Spreadsheet import and export | `openspout/openspout` v4.28.5. It needs the PHP `zip`, `xmlreader`, `dom` and `fileinfo` extensions. |
| Front end | Blade templates, Tailwind CSS 3.4, plain JavaScript, SweetAlert2 11 |
| Build tool | Vite 7 with `laravel-vite-plugin` 2. Vite 7 needs Node.js 20.19 or newer. |
| Tests | PHPUnit 11 |
| Code style | Laravel Pint |

## Run it on your own computer

You need PHP 8.2+ (with `pdo_mysql`, `mbstring`, `gd`, `zip`, `xmlreader`, `dom`), Composer, Node.js 20.19+ and MySQL.

1. Clone the repository and open the folder.
2. Install the PHP packages:
   ```bash
   composer install
   ```
3. Install the JavaScript packages:
   ```bash
   npm ci
   ```
4. Copy the example settings file:
   ```bash
   cp .env.example .env
   ```
5. Create the app key:
   ```bash
   php artisan key:generate
   ```
6. Create an empty MySQL database.
7. In `.env`, set `DB_CONNECTION=mysql` and fill in `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`. The example file says `sqlite`; change it.
8. Create the tables and the sample data:
   ```bash
   php artisan migrate --seed
   ```
   This adds one admin account, sample instructors, students and equipment, and the **CICT Office** location. The sign-in details are in `database/seeders/DatabaseSeeder.php`.
9. Build the styles and scripts:
   ```bash
   npm run build
   ```
   For live reloading while you work, run `npm run dev` instead.
10. Start the app:
    ```bash
    php artisan serve
    ```
11. Open `http://127.0.0.1:8000` and sign in.

To run the tests:

```bash
php artisan test
```

Production setup is different. Do not run the sample seeder there. See [docs/deployment.md](docs/deployment.md).

## Documentation

| File | For | What is in it |
|---|---|---|
| [docs/admin-guide.md](docs/admin-guide.md) | Office staff | Every admin task, step by step |
| [docs/borrower-guide.md](docs/borrower-guide.md) | Students and instructors | Signing up, requesting, returning, rules |
| [docs/business-rules.md](docs/business-rules.md) | Developers, office head | Every rule the system enforces, and where |
| [docs/data-model.md](docs/data-model.md) | Developers | Every table, column and allowed value |
| [docs/deployment.md](docs/deployment.md) | Whoever runs the server | First install and the update procedure |
| [docs/operations.md](docs/operations.md) | Whoever runs the server | Daily checks, backups, settings, troubleshooting |
| [docs/architecture.md](docs/architecture.md) | Developers | How the code is organised |
| [docs/glossary.md](docs/glossary.md) | Everyone | The words used on screen |
| [docs/faq.md](docs/faq.md) | Everyone | Common questions |
