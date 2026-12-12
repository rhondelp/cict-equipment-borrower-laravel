<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Location;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocationController extends Controller
{
    public function index()
    {
        $locations = Location::query()
            ->with('custodian:id,name')
            ->withCount(['equipment as items_count' => fn ($query) => $query->whereNull('retired_at')])
            ->withSum(['equipment as units_sum' => fn ($query) => $query->whereNull('retired_at')], 'quantity')
            ->orderByRaw('deactivated_at is not null')
            ->orderBy('name')
            ->get();

        $custodians = User::whereNull('deactivated_at')
            ->whereIn('user_type', ['Admin', 'Instructor'])
            ->orderBy('name')
            ->get(['id', 'name', 'user_type']);

        return view('admin.locations', compact('locations', 'custodians'));
    }

    public function store(Request $request)
    {
        $location = Location::create($this->validated($request));

        ActivityLog::record('location_added', [
            'details' => 'Added '.$location->typeLabel().' '.$location->name.'.',
            'meta' => ['location_id' => $location->id] + $this->snapshot($location),
        ]);

        return redirect()->back()->with('success', $location->name.' added. It can now hold equipment.');
    }

    public function update(Request $request, $id)
    {
        $location = Location::findOrFail($id);
        $before = $this->snapshot($location);

        $location->update($this->validated($request, $location));

        $changes = ActivityLog::changes($before, $this->snapshot($location));
        if ($changes !== []) {
            ActivityLog::record('location_updated', [
                'details' => 'Edited '.$location->name.': '.ActivityLog::changeWords($changes, ['custodian' => 'custodian']).'.',
                'meta' => ['location_id' => $location->id, 'changes' => $changes],
            ]);
        }

        return redirect()->back()->with('success', $location->name.' saved.');
    }

    public function deactivate($id)
    {
        $location = Location::findOrFail($id);

        if (! $location->isActive()) {
            return redirect()->back()->with('error', $location->name.' is already deactivated.');
        }

        $items = $location->activeEquipmentCount();
        if ($items > 0) {
            return redirect()->back()->with('error', $location->name.' still holds '.$items.' '.str('item')->plural($items)
                .'. Transfer or retire '.($items === 1 ? 'it' : 'them').' first.');
        }

        $location->update(['deactivated_at' => now()]);

        ActivityLog::record('location_deactivated', [
            'details' => 'Deactivated '.$location->name.'.',
            'meta' => ['location_id' => $location->id],
        ]);

        return redirect()->back()->with('success', $location->name.' deactivated. Its history stays in the records.');
    }

    public function reactivate($id)
    {
        $location = Location::findOrFail($id);

        if ($location->isActive()) {
            return redirect()->back()->with('error', $location->name.' is already active.');
        }

        $location->update(['deactivated_at' => null]);

        ActivityLog::record('location_reactivated', [
            'details' => 'Reactivated '.$location->name.'.',
            'meta' => ['location_id' => $location->id],
        ]);

        return redirect()->back()->with('success', $location->name.' is active again.');
    }

    private function validated(Request $request, ?Location $location = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('locations', 'name')->ignore($location?->id)],
            'type' => ['required', Rule::in(array_keys(Location::TYPES))],
            'room' => 'nullable|string|max:50',
            'custodian_user_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->whereNull('deactivated_at')->whereIn('user_type', ['Admin', 'Instructor']),
            ],
        ], [
            'name.required' => 'Give the laboratory or office a name.',
            'name.unique' => 'A laboratory or office with that name already exists.',
            'name.max' => 'Keep the name to 100 characters.',
            'type.required' => 'Choose laboratory or office.',
            'type.in' => 'Choose laboratory or office.',
            'room.max' => 'Keep the room to 50 characters.',
            'custodian_user_id.exists' => 'The custodian must be an active admin or instructor.',
        ]);
    }

    private function snapshot(Location $location): array
    {
        return [
            'name' => $location->name,
            'type' => $location->typeLabel(),
            'room' => $location->room,
            'custodian' => $location->custodian_user_id ? User::whereKey($location->custodian_user_id)->value('name') : null,
        ];
    }
}
