<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class Location extends Model
{
    protected $fillable = ['name', 'type', 'room', 'custodian_user_id', 'deactivated_at'];

    public const TYPES = ['lab' => 'Laboratory', 'office' => 'Office'];

    public const FILTER_SESSION_KEY = 'location_filter';

    protected function casts(): array
    {
        return ['deactivated_at' => 'datetime'];
    }

    public function equipment()
    {
        return $this->hasMany(Equipment::class);
    }

    public function custodian()
    {
        return $this->belongsTo(User::class, 'custodian_user_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('deactivated_at');
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? self::TYPES['office'];
    }

    public function activeEquipmentCount(): int
    {
        return isset($this->attributes['items_count'])
            ? (int) $this->attributes['items_count']
            : $this->equipment()->whereNull('retired_at')->count();
    }

    // The oldest active location ("CICT Office" from the migration) takes equipment created without one.
    public static function defaultId(): ?int
    {
        return static::active()->orderBy('id')->value('id') ?? static::query()->orderBy('id')->value('id');
    }

    // ?location=<id> sets the list filter, ?location=0 clears it; one choice is shared by every list.
    public static function rememberedFilter(Request $request): ?int
    {
        if ($request->has('location')) {
            $id = (int) $request->query('location');
            $id > 0
                ? $request->session()->put(self::FILTER_SESSION_KEY, $id)
                : $request->session()->forget(self::FILTER_SESSION_KEY);
        }

        $id = (int) $request->session()->get(self::FILTER_SESSION_KEY);

        return $id > 0 && static::whereKey($id)->exists() ? $id : null;
    }

    public static function forFilter()
    {
        return static::query()->orderByRaw('deactivated_at is not null')->orderBy('name')->get();
    }
}
