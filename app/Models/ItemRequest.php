<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ItemRequest extends Model
{
    protected $fillable = ['user_id', 'equipment_id', 'quantity', 'status', 'requested_date', 'remarks', 'decision_reason', 'decided_at', 'decided_by', 'location_id', 'batch_code'];

    protected function casts(): array
    {
        return [
            'requested_date' => 'date',
            'decided_at' => 'datetime',
        ];
    }

    // Snapshot of where the item was when this row was made or its item changed, so reports survive a transfer.
    protected static function booted(): void
    {
        static::saving(function (self $row) {
            if ($row->equipment_id && ($row->location_id === null || $row->isDirty('equipment_id'))) {
                $row->location_id = Equipment::whereKey($row->equipment_id)->value('location_id');
            }
        });
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    public function equipment()
    {
        return $this->belongsTo(Equipment::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isPending(): bool
    {
        return $this->status === 'Pending';
    }

    public function canBeFilled(): bool
    {
        $equipment = $this->equipment;

        return $equipment !== null
            && ! $equipment->isRetired()
            && $equipment->available_quantity >= $this->quantity;
    }

    public function decisionLine(): string
    {
        if ($this->isPending()) {
            return 'Awaiting review';
        }

        $when = $this->decided_at ? $this->decided_at->format('M j') : $this->updated_at?->format('M j');
        $who = $this->decider?->name;

        return trim($this->status.($when ? ' '.$when : '').($who ? ' by '.$who : ''));
    }
}
