<?php

namespace App\Support;

use App\Mail\Alerts\AlertMail;
use App\Mail\Alerts\BorrowRecorded;
use App\Mail\Alerts\ItemClosed;
use App\Mail\Alerts\ItemReplaced;
use App\Mail\Alerts\LowBalance;
use App\Mail\Alerts\RequestApproved;
use App\Mail\Alerts\RequestDeclined;
use App\Mail\Alerts\RequestSubmitted;
use App\Mail\Alerts\ReturnIncident;
use App\Mail\Alerts\ReturnRecorded;
use App\Models\ActivityLog;
use App\Models\BorrowTransaction;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

// The one way the app sends automatic email. Every message is queued after the current
// transaction commits, and nothing here ever throws, so mail can neither block nor undo an action.
class Alerts
{
    // Incident conditions that also alert the admins.
    public const INCIDENT_CONDITIONS = ['Damaged', 'Lost'];

    /**
     * Queues one copy of $mail per recipient. Skips the event when its toggle is off, and any
     * recipient without a usable address. Returns true when at least one copy was handed to the
     * queue; inside a transaction the hand-off waits for the commit, so it returns false there.
     *
     * @param  User|string|iterable<User|string|null>|null  $recipients
     */
    public static function send(AlertMail $mail, $recipients): bool
    {
        if (! config('office.alerts.enabled.'.$mail::EVENT, false)) {
            return false;
        }

        $queued = false;
        foreach (self::addresses($recipients) as $address) {
            $copy = (clone $mail)->to($address);
            DB::afterCommit(function () use ($copy, &$queued) {
                try {
                    Mail::queue($copy);
                    $queued = true;
                } catch (\Throwable $e) {
                    self::log('email_failed', $copy, $e);
                }
            });
        }

        return $queued;
    }

    // Writes email_sent / email_failed. Never throws.
    public static function log(string $type, AlertMail $mail, ?\Throwable $error = null): void
    {
        $to = $mail->recipientList();
        $reason = $error ? Str::limit($error->getMessage(), 300) : null;

        if ($error) {
            Log::error('Alert email "'.$mail::EVENT.'" to '.$to.' failed: '.$error->getMessage());
        }

        try {
            ActivityLog::record($type, [
                'actor' => null,
                'details' => ($error ? 'Could not email' : 'Emailed').' "'.$mail->subjectLine().'" to '.$to
                    .($error ? ' — '.$reason : '').'.',
                'meta' => array_filter(['event' => $mail::EVENT, 'to' => $to, 'subject' => $mail->subjectLine(), 'error' => $reason]),
            ]);
        } catch (\Throwable $e) {
            Log::error('Could not log '.$type.' for "'.$mail::EVENT.'": '.$e->getMessage());
        }
    }

    // OFFICE_ALERT_EMAILS when set, otherwise every active admin.
    public static function admins(): array
    {
        $configured = (array) config('office.alerts.admin_emails', []);

        return $configured !== [] ? $configured : User::where('user_type', 'Admin')
            ->whereNull('deactivated_at')->pluck('email')->all();
    }

    /* ---- Events ----------------------------------------------------------- */

    public static function requestSubmitted(Collection $requests, User $borrower): void
    {
        $first = $requests->first();

        self::send(new RequestSubmitted([
            'borrower' => $borrower->name,
            'role' => $borrower->user_type,
            'lines' => $requests->map(fn ($request) => self::itemLine($request->quantity, $request->equipment, $request->location))->all(),
            'purpose' => $first->remarks,
            'batch' => $first->batch_code,
            'url' => route('admin.request'),
        ]), self::admins());
    }

    public static function requestApproved(Collection $loans): void
    {
        self::send(new RequestApproved(self::loanData($loans)), $loans->first()->user);
    }

    public static function requestDeclined(Collection $requests, string $reason): void
    {
        $first = $requests->first();

        self::send(new RequestDeclined([
            'name' => $first->user?->name,
            'lines' => $requests->map(fn ($request) => self::itemLine($request->quantity, $request->equipment, $request->location))->all(),
            'reason' => $reason,
            'url' => route('borrower.dashboard'),
        ]), $first->user);
    }

    public static function borrowRecorded(Collection $loans): void
    {
        self::send(new BorrowRecorded(self::loanData($loans)), $loans->first()->user);
    }

    // The borrower always; the admins too when anything came back Damaged or Lost.
    public static function returnRecorded(Collection $loans): void
    {
        $loans->each->loadMissing(['returnLog', 'equipment', 'location', 'user']);
        $first = $loans->first();
        $line = fn (BorrowTransaction $loan) => self::itemLine($loan->quantity, $loan->equipment, $loan->location)
            .' — '.($loan->returnLog->condition ?? 'Returned').($loan->returnLog?->remarks ? ': '.$loan->returnLog->remarks : '');

        self::send(new ReturnRecorded([
            'name' => $first->user?->name,
            'lines' => $loans->map(fn ($loan) => $line($loan).' ('.$loan->timingLabel().')')->all(),
            'url' => route('borrower.dashboard'),
        ]), $first->user);

        $incidents = $loans->filter(fn ($loan) => in_array($loan->returnLog?->condition, self::INCIDENT_CONDITIONS, true));
        if ($incidents->isNotEmpty()) {
            self::send(new ReturnIncident([
                'borrower' => $first->user?->name ?? 'A deleted account',
                'lines' => $incidents->map($line)->all(),
                'url' => route('admin.logs'),
            ]), self::admins());
        }
    }

    public static function lowBalance(Equipment $item): void
    {
        self::send(new LowBalance(self::itemData($item) + [
            'available' => (int) $item->available_quantity,
            'quantity' => (int) $item->quantity,
            'threshold' => $item->lowBalanceThreshold(),
        ]), self::admins());
    }

    public static function itemClosed(Equipment $item): void
    {
        self::send(new ItemClosed(self::itemData($item) + ['quantity' => (int) $item->quantity]), self::admins());
    }

    public static function itemReplaced(Equipment $old, Equipment $new, int $units, bool $whole, string $reason): void
    {
        self::send(new ItemReplaced([
            'old' => $old->equipment_name,
            'new' => $new->equipment_name,
            'units' => $units,
            'unit' => $old->unit,
            'whole' => $whole,
            'remaining' => (int) $old->quantity,
            'reason' => $reason,
            'location' => Location::whereKey($new->location_id)->value('name'),
            'url' => self::itemUrl($new),
        ]), self::admins());
    }

    /* ---- Building blocks -------------------------------------------------- */

    private static function addresses($recipients): array
    {
        $list = $recipients instanceof User || is_string($recipients) || $recipients === null
            ? [$recipients]
            : collect($recipients)->all();

        return collect($list)
            ->map(fn ($recipient) => trim((string) ($recipient instanceof User ? $recipient->email : $recipient)))
            ->filter(fn ($address) => filter_var($address, FILTER_VALIDATE_EMAIL) !== false)
            ->unique(fn ($address) => mb_strtolower($address))
            ->values()
            ->all();
    }

    private static function itemLine(int $quantity, ?Equipment $item, ?Location $location): string
    {
        if (! $item) {
            return $quantity.' × deleted equipment';
        }

        return $quantity.' '.$item->unit.' × '.$item->equipment_name
            .($item->brandModel() ? ' ('.$item->brandModel().')' : '')
            .($location ? ' — '.$location->name : '');
    }

    // Items, due date and time, and a link to the slip — for an approval or an admin-recorded borrow.
    private static function loanData(Collection $loans): array
    {
        $loans->each->loadMissing(['equipment', 'location', 'user']);
        $first = $loans->first();

        return [
            'name' => $first->user?->name,
            'issued_only' => $loans->every(fn ($loan) => $loan->isIssued()),
            'lines' => $loans->map(function (BorrowTransaction $loan) {
                $due = match (true) {
                    $loan->isIssued() => 'issued to you, no return needed',
                    $loan->timed => 'due back '.$loan->return_date->format('M j, Y \a\t g:i A'),
                    default => 'due back '.$loan->return_date->format('M j, Y').' (end of day)',
                };
                $units = $loan->releasedList();

                return self::itemLine($loan->quantity, $loan->equipment, $loan->location).' — '.$due
                    .($units !== [] ? ' — units: '.implode(', ', $units) : '');
            })->all(),
            'url' => route('borrower.transaction.receipt', $first->id),
        ];
    }

    private static function itemData(Equipment $item): array
    {
        return [
            'name' => $item->equipment_name.($item->brandModel() ? ' ('.$item->brandModel().')' : ''),
            'unit' => $item->unit,
            'location' => Location::whereKey($item->location_id)->value('name'),
            'url' => self::itemUrl($item),
        ];
    }

    private static function itemUrl(Equipment $item): string
    {
        return route('admin.equipment', ['location' => $item->location_id]).'#equipment-'.$item->id;
    }
}
