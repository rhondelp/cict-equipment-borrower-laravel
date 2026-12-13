<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Equipment office contact
    |--------------------------------------------------------------------------
    |
    | Where someone is sent when the app cannot help them itself — a locked-out
    | account, an address they cannot remember registering with, equipment due
    | back today. These are read by the public pages rather than written into
    | the templates, because an address that stops working has to be
    | changeable without a deploy.
    |
    | Copy that sends people to a mailbox nobody reads is worse than copy that
    | sends them to the counter: leave OFFICE_EMAIL empty and the pages fall
    | back to "ask at the equipment room".
    |
    */

    'email' => env('OFFICE_EMAIL', 'quincyjil.oliver@nmsc.edu.ph'),

    // Shown on the landing page's visit panel. From design-reference/
    // Landing.dc.html — confirm it before relying on it.
    'location' => env('OFFICE_LOCATION', 'CICT Office'),

    /*
    |--------------------------------------------------------------------------
    | Opening hours
    |--------------------------------------------------------------------------
    |
    | The one source for when the equipment room is open. Every page that
    | states the hours renders them through App\Support\OfficeHours, which also
    | answers "is it open today?" for the landing page's status pill — a
    | display string could not do that, which is why this is structured.
    |
    | `days` are ISO-8601 weekday numbers: 1 = Monday … 7 = Sunday.
    | Times are 24-hour HH:MM in the app timezone (config/app.php).
    |
    */

    'hours' => [
        'days' => [1, 2, 3, 4, 5],
        'open' => '08:00',
        'close' => '17:00',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default loan period
    |--------------------------------------------------------------------------
    |
    | Days between approval and the due date on the loan an approved request
    | creates (ItemRequestController::requestActions); 1 means due tomorrow.
    | The Add Transaction modal's default due date, the approve dialog, the
    | landing page and the Terms all read the same value, so they cannot
    | drift apart.
    |
    */

    'loan_days' => 1,

    /*
    |--------------------------------------------------------------------------
    | Time-limited loan period
    |--------------------------------------------------------------------------
    |
    | Minutes between approval and the due time on the loan an approved
    | request for a Time-Limited item creates. The clock starts at approval,
    | because approval is when the item is handed over. The borrower's request
    | form quotes the same value ("Return within 1 hour").
    |
    */

    'time_limited_minutes' => (int) env('OFFICE_TIME_LIMITED_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | "Noted by" on the official reports
    |--------------------------------------------------------------------------
    |
    | The signatory printed under "Noted by" on the office's official report
    | formats, usually the department head. "Prepared by" is not configured:
    | it is the admin who generates the report. Empty by default, because a
    | name printed above a signature line has to be one somebody confirmed;
    | an empty value prints a blank line to sign over instead.
    |
    */

    'noted_by' => [
        'name' => env('OFFICE_NOTED_BY_NAME', ''),
        'position' => env('OFFICE_NOTED_BY_POSITION', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Email alerts
    |--------------------------------------------------------------------------
    |
    | Automatic emails, all sent through App\Support\Alerts::send(). Each one is
    | queued and goes out after the action's transaction commits, so a mail
    | problem can never block or undo the action; it is logged as
    | email_failed instead. Production needs a queue worker next to
    | schedule:run (see AGENT_CONTEXT.md).
    |
    | `enabled` switches each event on or off. `admin_emails` is who gets the
    | admin alerts: OFFICE_ALERT_EMAILS as a comma-separated list, or every
    | active admin account when it is empty. `low_balance_default` is the
    | threshold for an item whose own "low-balance alert at" field is blank:
    | the alert fires when available units drop to it or below.
    |
    */

    'alerts' => [
        'enabled' => [
            'request_submitted' => true,   // → admins
            'request_approved' => true,    // → borrower
            'request_declined' => true,    // → borrower, with the reason
            'borrow_recorded' => true,     // → borrower, admin New borrow (lent or issued)
            'return_recorded' => true,     // → borrower
            'return_incident' => true,     // → admins, Damaged or Lost
            'low_balance' => true,         // → admins
            'item_closed' => true,         // → admins, zero balance
            'item_replaced' => true,       // → admins
            'overdue' => true,             // → borrower, the daily notifications:return reminder
        ],

        'admin_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('OFFICE_ALERT_EMAILS', ''))))),

        'low_balance_default' => 2,
    ],

];
