<?php

namespace App\Models;

use App\Support\Alerts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Equipment extends Model
{
    protected $table = 'equipment';

    protected $fillable = [
        'equipment_name', 'description', 'category', 'location_id', 'loan_type', 'quantity', 'unit', 'available_quantity', 'status', 'retired_at', 'retire_reason', 'replaced_by_id', 'replaced_at', 'replacement_reason',
        'brand', 'model', 'serial_numbers', 'property_numbers', 'specifications', 'date_acquired', 'acquisition_cost', 'notes',
        'low_balance_threshold',
    ];

    public const DETAIL_FIELDS = [
        'brand', 'model', 'serial_numbers', 'property_numbers', 'specifications', 'date_acquired', 'acquisition_cost', 'notes',
    ];

    public const LOAN_RETURNABLE = 'returnable';

    public const LOAN_TIME_LIMITED = 'time_limited';

    public const LOAN_NON_RETURNABLE = 'non_returnable';

    public const LOAN_TYPES = [
        self::LOAN_RETURNABLE => 'Returnable',
        self::LOAN_TIME_LIMITED => 'Time-Limited',
        self::LOAN_NON_RETURNABLE => 'Non-Returnable',
    ];

    public const DEFAULT_UNIT = 'pc';

    public const RETIRE_MANUAL = 'manual';

    public const RETIRE_BALANCE_ZERO = 'balance_zero';

    public const RETIRE_REPLACED = 'replaced';

    protected $attributes = ['loan_type' => self::LOAN_RETURNABLE, 'unit' => self::DEFAULT_UNIT];

    protected function casts(): array
    {
        return ['retired_at' => 'datetime', 'replaced_at' => 'datetime', 'date_acquired' => 'date', 'acquisition_cost' => 'decimal:2', 'low_balance_alerted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $equipment) {
            $equipment->location_id ??= Location::defaultId();
        });
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    public function replacedBy()
    {
        return $this->belongsTo(self::class, 'replaced_by_id');
    }

    // The record this one replaced (latest, if several partial replacements pointed here).
    public function replaces()
    {
        return $this->hasOne(self::class, 'replaced_by_id')->orderByDesc('replaced_at')->orderByDesc('id');
    }

    public function isReplaced(): bool
    {
        return $this->isRetired() && $this->retire_reason === self::RETIRE_REPLACED;
    }

    public function isPartlyReplaced(): bool
    {
        return $this->replaced_by_id !== null && ! $this->isReplaced();
    }

    // Everything the Replace modal prefills, as one JSON-able array.
    public function replaceDialogData(array $extra = []): array
    {
        $out = $this->outNow();

        return $extra + [
            'id' => $this->id,
            'url' => route('admin.equipment.replace', $this->id),
            'name' => $this->equipment_name,
            'description' => $this->description,
            'category' => $this->category,
            'loan_type' => $this->loan_type,
            'unit' => $this->unit,
            'location_id' => $this->location_id,
            'brand' => $this->brand,
            'model' => $this->model,
            'specifications' => $this->specifications,
            'quantity' => (int) $this->quantity,
            'out' => $out,
            'movable' => max(0, (int) $this->quantity - $out - $this->issuedNow()),
            'reason' => '',
            'return_log_id' => null,
        ];
    }

    // Same name + brand + model + location, ignoring case and spaces; open or closed (never manually retired).
    public static function findMatch(string $name, ?string $brand, ?string $model, int $locationId, ?int $exceptId = null): ?self
    {
        $key = fn (?string $value) => str_replace(' ', '', mb_strtolower(trim((string) $value)));
        $column = fn (string $column) => "replace(lower(coalesce({$column}, '')), ' ', '') = ?";

        return static::query()
            ->where('location_id', $locationId)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->where(fn ($query) => $query->whereNull('retired_at')->orWhere('retire_reason', self::RETIRE_BALANCE_ZERO))
            ->whereRaw($column('equipment_name'), [$key($name)])
            ->whereRaw($column('brand'), [$key($brand)])
            ->whereRaw($column('model'), [$key($model)])
            ->orderByRaw('retired_at is not null')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();
    }

    // Units the office still holds. Borrowed units count; issued ones are gone.
    public function balance(): int
    {
        return (int) $this->quantity - $this->unitsIssued();
    }

    public function isClosed(): bool
    {
        return $this->isRetired() && $this->retire_reason === self::RETIRE_BALANCE_ZERO;
    }

    // Call inside the transaction that lowered the balance. Returns true when it closed the item.
    public function closeIfDepleted(): bool
    {
        if ($this->isRetired() || $this->balance() > 0) {
            return false;
        }

        $before = $this->status;
        $this->retired_at = now();
        $this->retire_reason = self::RETIRE_BALANCE_ZERO;
        $this->status = $this->lendableStatus();
        $this->save();

        ActivityLog::record('equipment_closed', [
            'equipment' => $this,
            'quantity' => (int) $this->quantity,
            'status_from' => $before,
            'status_to' => 'Closed',
            'details' => $this->equipment_name.' reached zero balance and was closed: all '.$this->quantity.' '.$this->unit.' issued.',
            'meta' => ['quantity' => (int) $this->quantity, 'issued' => $this->unitsIssued()],
        ]);
        Alerts::itemClosed($this);

        return true;
    }

    public function closedNotice(): string
    {
        return ' '.$this->equipment_name.' reached zero balance and was closed.';
    }

    // Adds units to this record (reopening it if closed) and logs equipment_restocked. Call inside a transaction on a locked row.
    public function restockUnits(int $quantity, array $extraMeta = []): bool
    {
        $wasClosed = $this->isClosed();
        $balanceBefore = $this->balance();

        $this->reopen();
        $this->quantity += $quantity;
        $this->releaseStock($quantity);

        ActivityLog::record('equipment_restocked', [
            'equipment' => $this,
            'quantity' => $quantity,
            'status_from' => $wasClosed ? 'Closed' : null,
            'status_to' => $wasClosed ? $this->status : null,
            'details' => 'Added '.$quantity.' '.$this->unit.' to '.$this->equipment_name.' (balance '
                .$balanceBefore.' → '.$this->balance().')'.($wasClosed ? '; it was closed and is open again' : '').'.',
            'meta' => ['balance_before' => $balanceBefore, 'balance_after' => $this->balance(), 'reopened' => $wasClosed] + $extraMeta,
        ]);

        return $wasClosed;
    }

    // Clears a zero-balance close before stock is added back; the caller saves.
    public function reopen(): void
    {
        if ($this->isClosed()) {
            $this->retired_at = null;
            $this->retire_reason = null;
        }
    }

    // The borrow an approval creates for this item, by borrow type. The request page previews the same values.
    public function approvalSchedule(): array
    {
        return match ($this->loan_type) {
            self::LOAN_TIME_LIMITED => [
                'borrow_date' => now(),
                'return_date' => now()->addMinutes((int) config('office.time_limited_minutes', 60)),
                'timed' => true,
                'status' => 'Borrowed',
            ],
            self::LOAN_NON_RETURNABLE => [
                'borrow_date' => today(),
                'return_date' => null,
                'timed' => false,
                'status' => 'Issued',
            ],
            default => [
                'borrow_date' => today(),
                'return_date' => today()->addDays((int) config('office.loan_days', 1)),
                'timed' => false,
                'status' => 'Borrowed',
            ],
        };
    }

    public function brandModel(): ?string
    {
        return trim($this->brand.' '.$this->model) ?: null;
    }

    public function serialList(): array
    {
        return static::lines($this->serial_numbers);
    }

    public function propertyList(): array
    {
        return static::lines($this->property_numbers);
    }

    public static function lines(?string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $text)), fn ($line) => $line !== ''));
    }

    public function releaseStock(int $quantity, ?BorrowTransaction $loan = null): void
    {
        $before = $this->status;

        $this->available_quantity += $quantity;
        $this->status = $this->lendableStatus();
        $this->save();

        $this->recordStatusFlip($before, $quantity, $loan);
        $this->checkLowBalance();
    }

    public function reserveStock(int $quantity, ?string $message = null, ?BorrowTransaction $loan = null): void
    {
        if ($this->available_quantity < $quantity) {
            throw ValidationException::withMessages([
                'quantity' => $message ?? 'Not enough equipment available.',
            ]);
        }

        $before = $this->status;

        $this->available_quantity -= $quantity;
        $this->status = $this->lendableStatus();
        $this->save();

        $this->recordStatusFlip($before, $quantity, $loan);
        $this->checkLowBalance();
    }

    public function lowBalanceThreshold(): int
    {
        return $this->low_balance_threshold ?? (int) config('office.alerts.low_balance_default', 2);
    }

    // Alerts the admins once when available units drop to the threshold, and re-arms when they rise
    // above it. Skips a retired item and one about to close at zero balance (that has its own alert).
    public function checkLowBalance(): void
    {
        $low = ! $this->isRetired() && $this->available_quantity <= $this->lowBalanceThreshold();

        if ($low && ! $this->low_balance_alerted_at && $this->balance() > 0) {
            $this->low_balance_alerted_at = now();
            $this->save();
            Alerts::lowBalance($this);
        } elseif (! $low && $this->low_balance_alerted_at) {
            $this->low_balance_alerted_at = null;
            $this->save();
        }
    }

    private function recordStatusFlip(?string $before, int $quantity, ?BorrowTransaction $loan): void
    {
        if ($before === $this->status) {
            return;
        }

        ActivityLog::record('equipment_status_changed', [
            'equipment' => $this,
            'loan' => $loan,
            'quantity' => $quantity,
            'status_from' => $before,
            'status_to' => $this->status,
            'details' => $this->status === 'Available'
                ? $this->equipment_name.' is back on the shelf ('.$this->available_quantity.' available).'
                : $this->equipment_name.' is no longer lendable — '.($this->isRetired() ? 'it is retired.' : 'none left on the shelf.'),
            'meta' => ['available_quantity' => $this->available_quantity, 'quantity' => $this->quantity],
        ]);
    }

    public function lendableStatus(): string
    {
        return (! $this->isRetired() && $this->available_quantity > 0) ? 'Available' : 'Unavailable';
    }

    public static function canonicalCategory(?string $category): ?string
    {
        $category = trim(preg_replace('/\s+/u', ' ', (string) $category));

        if ($category === '') {
            return null;
        }

        return static::categoriesInUse()
            ->first(fn ($existing) => mb_strtolower($existing) === mb_strtolower($category))
            ?? $category;
    }

    public static function categoriesInUse()
    {
        return static::query()
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');
    }

    public function isReturnable(): bool
    {
        return $this->loan_type === self::LOAN_RETURNABLE;
    }

    public function isTimeLimited(): bool
    {
        return $this->loan_type === self::LOAN_TIME_LIMITED;
    }

    public function isNonReturnable(): bool
    {
        return $this->loan_type === self::LOAN_NON_RETURNABLE;
    }

    public function loanTypeLabel(): string
    {
        return self::LOAN_TYPES[$this->loan_type] ?? self::LOAN_TYPES[self::LOAN_RETURNABLE];
    }

    public function borrowerReturnNote(): string
    {
        return match ($this->loan_type) {
            self::LOAN_TIME_LIMITED => 'Return within '.static::timeLimitLabel(),
            self::LOAN_NON_RETURNABLE => 'Given to you — no return needed',
            default => 'Return by a date',
        };
    }

    public static function timeLimitLabel(): string
    {
        $minutes = max(1, (int) config('office.time_limited_minutes', 60));

        if ($minutes % 60 === 0) {
            $hours = intdiv($minutes, 60);

            return $hours.' '.str('hour')->plural($hours);
        }

        return $minutes.' '.str('minute')->plural($minutes);
    }

    public function isRetired(): bool
    {
        return $this->retired_at !== null;
    }

    public function scopeLendable(Builder $query): Builder
    {
        return $query->whereNull('retired_at');
    }

    public function unitsOut(): int
    {
        return (int) $this->borrowTransactions()
            ->whereNull('voided_at')
            ->whereIn('status', ['Borrowed', 'Overdue'])
            ->sum('quantity');
    }

    public function unitsIssued(): int
    {
        return (int) $this->borrowTransactions()
            ->whereNull('voided_at')
            ->where('status', 'Issued')
            ->sum('quantity');
    }

    public function derivedAvailableQuantity(): int
    {
        return (int) $this->quantity - $this->unitsOut() - $this->unitsIssued();
    }

    public function historyCount(): int
    {
        return $this->borrowTransactions()->count() + $this->itemRequests()->count();
    }

    public function outNow(): int
    {
        return isset($this->attributes['units_out']) ? (int) $this->attributes['units_out'] : $this->unitsOut();
    }

    public function issuedNow(): int
    {
        return isset($this->attributes['units_issued']) ? (int) $this->attributes['units_issued'] : $this->unitsIssued();
    }

    public function referencesCount(): int
    {
        if (isset($this->attributes['borrow_transactions_count'], $this->attributes['item_requests_count'])) {
            return (int) $this->attributes['borrow_transactions_count'] + (int) $this->attributes['item_requests_count'];
        }

        return $this->historyCount();
    }

    public function availabilityState(): array
    {
        if ($this->isRetired()) {
            return ['key' => 'retired', 'label' => $this->isClosed() ? 'Closed — zero balance' : ($this->isReplaced() ? 'Replaced' : 'Retired'), 'tone' => 'neutral'];
        }

        $available = (int) $this->available_quantity;
        $total = max(1, (int) $this->quantity);
        $share = $available / $total;

        if ($available <= 0) {
            return ['key' => 'out', 'label' => 'Fully out', 'tone' => 'danger'];
        }
        if ($share <= 0.3) {
            return ['key' => 'low', 'label' => 'Running low', 'tone' => 'warning'];
        }
        if ($available < (int) $this->quantity) {
            return ['key' => 'partial', 'label' => 'Partly out', 'tone' => 'primary'];
        }

        return ['key' => 'all-in', 'label' => 'All in', 'tone' => 'success'];
    }

    public function isServiceable(): bool
    {
        if (isset($this->attributes['has_open_defects'])) {
            return ! $this->attributes['has_open_defects'];
        }

        return ! $this->returnLogs()->needsFollowUp()->exists();
    }

    public function scopeServiceable(Builder $query): Builder
    {
        return $query->whereDoesntHave('returnLogs', fn ($logs) => $logs->needsFollowUp());
    }

    public function scopeNonServiceable(Builder $query): Builder
    {
        return $query->whereHas('returnLogs', fn ($logs) => $logs->needsFollowUp());
    }

    public function defects()
    {
        return ReturnLog::defects()->whereHas('borrowTransaction', fn ($loan) => $loan->where('equipment_id', $this->id));
    }

    public function borrowTransactions()
    {
        return $this->hasMany(BorrowTransaction::class);
    }

    public function returnLogs()
    {
        return $this->hasManyThrough(ReturnLog::class, BorrowTransaction::class);
    }

    public function itemRequests()
    {
        return $this->hasMany(ItemRequest::class);
    }
}
