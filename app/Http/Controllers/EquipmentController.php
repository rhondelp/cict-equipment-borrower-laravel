<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\ReturnLog;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EquipmentController extends Controller
{
    public function index(Request $request)
    {
        $locationFilter = Location::rememberedFilter($request);
        $equipment = $this->withLoanAggregates()
            ->with(['location', 'replacedBy:id,equipment_name,location_id', 'replaces:id,equipment_name,location_id,replaced_by_id,replaced_at'])
            ->when($locationFilter, fn ($query) => $query->where('location_id', $locationFilter))
            ->orderBy('equipment_name')
            ->get();
        $categories = Equipment::categoriesInUse();
        $locations = Location::forFilter();

        return view('admin.equipment', compact('equipment', 'categories', 'locations', 'locationFilter'));
    }

    public function store(Request $request)
    {
        $request->mergeIfMissing([
            'loan_type' => Equipment::LOAN_RETURNABLE, 'unit' => Equipment::DEFAULT_UNIT, 'location_id' => Location::defaultId(),
        ]);

        $validated = $request->validate([
            'equipment_name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:60',
            'loan_type' => ['required', Rule::in(array_keys(Equipment::LOAN_TYPES))],
            'quantity' => 'required|integer|min:1',
            'unit' => 'required|string|max:20',
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')->whereNull('deactivated_at')],
        ], [
            'location_id.required' => 'Choose the laboratory or office this item belongs to.',
            'location_id.exists' => 'Choose an active laboratory or office.',
        ]);
        $validated['category'] = Equipment::canonicalCategory($validated['category'] ?? null);
        $validated += $this->validatedDetails($request);

        $match = Equipment::findMatch($validated['equipment_name'], $validated['brand'] ?? null, $validated['model'] ?? null, (int) $validated['location_id']);
        $action = $request->input('match_action');
        $separateReason = null;

        if ($match && $action === 'restock' && (int) $request->input('match_id') === $match->id) {
            return $this->restock($match->id, (int) $validated['quantity']);
        }
        if ($match && $action === 'separate') {
            $reason = trim((string) $request->input('separate_reason'));
            if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
                return redirect()->back()->withInput()->with('equipment_match', $this->matchSummary($match))
                    ->withErrors(['separate_reason' => 'Say why this needs its own record (5 to 500 characters) — it stays in the log.']);
            }
            $separateReason = $reason;
        } elseif ($match) {
            return redirect()->back()->withInput()->with('equipment_match', $this->matchSummary($match));
        }

        $equipment = new Equipment($validated);
        $equipment->available_quantity = $validated['quantity'];
        $equipment->status = $equipment->lendableStatus();
        $equipment->save();

        ActivityLog::record('equipment_added', [
            'equipment' => $equipment,
            'quantity' => $equipment->quantity,
            'status_to' => $equipment->status,
            'details' => 'Added '.$equipment->equipment_name.': '.$equipment->quantity.' '
                .str('unit')->plural($equipment->quantity).', '.$equipment->loanTypeLabel().'.',
            'meta' => $this->snapshot($equipment) + array_filter([
                'separate_from_equipment_id' => $match?->id,
                'separate_reason' => $separateReason,
            ]),
        ]);

        return redirect()->back()->with('success', $equipment->equipment_name.' added — '.$validated['quantity'].' of '.$validated['quantity'].' available.'
            .$this->serialWarning($equipment));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'id' => 'required|integer|exists:equipment,id',
            'equipment_name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:60',
            'loan_type' => ['sometimes', 'required', Rule::in(array_keys(Equipment::LOAN_TYPES))],
            'quantity' => 'required|integer|min:0',
            'unit' => 'sometimes|required|string|max:20',
        ]);
        $validated['category'] = Equipment::canonicalCategory($validated['category'] ?? null);
        $details = $this->validatedDetails($request);
        $correctionConfirmed = $request->boolean('correction_confirmed');

        $result = DB::transaction(function () use ($validated, $details, $correctionConfirmed) {
            $equipment = Equipment::where('id', $validated['id'])->lockForUpdate()->firstOrFail();
            $out = $equipment->unitsOut();
            $loanType = $validated['loan_type'] ?? $equipment->loan_type;

            if ($loanType !== $equipment->loan_type && $out > 0) {
                return ['field' => 'loan_type', 'error' => $equipment->equipment_name.' has '.$out.' '.str('unit')->plural($out)
                    .' currently borrowed, so its borrow type cannot change from '.$equipment->loanTypeLabel()
                    .' to '.Equipment::LOAN_TYPES[$loanType].'. Check '.($out === 1 ? 'it' : 'them').' in first.'];
            }

            if ($validated['quantity'] < $out) {
                return ['error' => $out.' '.str('unit')->plural($out).' of '.$equipment->equipment_name
                    .' '.($out === 1 ? 'is' : 'are').' still borrowed, so the total cannot go below '.$out.'. Check them in first.'];
            }

            $issued = $equipment->unitsIssued();
            if ($validated['quantity'] < $out + $issued) {
                return ['error' => $issued.' '.str('unit')->plural($issued).' of '.$equipment->equipment_name
                    .' '.($issued === 1 ? 'has' : 'have').' been issued and '.$out.' '.($out === 1 ? 'is' : 'are')
                    .' currently borrowed, so the total cannot go below '.($out + $issued).'.'];
            }

            $identityChanged = collect(['brand', 'model', 'serial_numbers'])
                ->contains(fn ($field) => array_key_exists($field, $details) && (string) $details[$field] !== (string) $equipment->{$field});
            if ($identityChanged && ! $correctionConfirmed && $equipment->borrowTransactions()->exists()) {
                return ['field' => 'correction', 'error' => 'Changing the brand, model or serial numbers of '.$equipment->equipment_name
                    .' rewrites its borrow history. Use Replace if it is a different item, or confirm it is just a correction.'];
            }

            $before = $this->snapshot($equipment);
            $statusBefore = $equipment->status;

            $equipment->equipment_name = $validated['equipment_name'];
            $equipment->description = $validated['description'] ?? null;
            $equipment->category = $validated['category'];
            $equipment->loan_type = $loanType;
            $equipment->quantity = $validated['quantity'];
            $equipment->unit = $validated['unit'] ?? $equipment->unit;
            $equipment->fill($details);
            $equipment->available_quantity = $validated['quantity'] - $out - $issued;
            if ($equipment->isClosed() && $validated['quantity'] - $issued > 0) {
                $equipment->reopen();
            }
            $equipment->status = $equipment->lendableStatus();
            $equipment->save();

            $changes = ActivityLog::changes($before, $this->snapshot($equipment));
            if ($changes !== [] || $statusBefore !== $equipment->status) {
                ActivityLog::record('equipment_updated', [
                    'equipment' => $equipment,
                    'quantity' => $equipment->quantity,
                    'status_from' => $statusBefore,
                    'status_to' => $equipment->status,
                    'details' => 'Edited '.$equipment->equipment_name.': '.(ActivityLog::changeWords($changes, [
                        'equipment_name' => 'name', 'quantity' => 'total', 'available_quantity' => 'available',
                        'loan_type' => 'borrow type', 'acquisition_cost' => 'cost',
                    ]) ?: 'status '.$statusBefore.' → '.$equipment->status).'.',
                    'meta' => ['changes' => $changes],
                ]);
            }

            return ['equipment' => $equipment, 'closed' => $equipment->closeIfDepleted()];
        });

        if (isset($result['error'])) {
            return redirect()->back()->withErrors([$result['field'] ?? 'quantity' => $result['error']])->withInput();
        }

        $equipment = $result['equipment'];

        return redirect()->back()->with('success', $equipment->equipment_name.' updated — now reads '
            .$equipment->available_quantity.' of '.$equipment->quantity.' available.'.$this->serialWarning($equipment)
            .($result['closed'] ? $equipment->closedNotice() : ''));
    }

    public function retire($id)
    {
        $equipment = Equipment::findOrFail($id);

        if ($equipment->isRetired()) {
            return redirect()->back()->with('error', $equipment->equipment_name.' is already retired.');
        }

        $out = $equipment->unitsOut();
        $statusBefore = $equipment->status;
        $equipment->retired_at = now();
        $equipment->retire_reason = Equipment::RETIRE_MANUAL;
        $equipment->status = $equipment->lendableStatus();
        $equipment->save();

        ActivityLog::record('equipment_retired', [
            'equipment' => $equipment,
            'status_from' => $statusBefore,
            'status_to' => 'Retired',
            'details' => 'Retired '.$equipment->equipment_name.' from lending'
                .($out > 0 ? '; '.$out.' '.str('unit')->plural($out).' still out' : '').'.',
            'meta' => ['units_out' => $out, 'available_quantity' => $equipment->available_quantity],
        ]);

        $note = $out > 0
            ? ' '.$out.' '.str('unit')->plural($out).' still out — the borrowed units stay tracked.'
            : '';

        return redirect()->back()->with('success', $equipment->equipment_name.' retired and is no longer lendable.'.$note);
    }

    public function restore($id)
    {
        $equipment = Equipment::findOrFail($id);
        if ($equipment->isReplaced()) {
            return redirect()->back()->with('error', $equipment->equipment_name.' was replaced. The new record carries on; the old one stays as history.');
        }
        if ($equipment->isClosed() && $equipment->balance() <= 0) {
            return redirect()->back()->with('error', $equipment->equipment_name
                .' was closed at zero balance. Add stock to it from Add equipment to reopen it.');
        }
        $wasRetired = $equipment->isRetired();
        $equipment->retired_at = null;
        $equipment->retire_reason = null;
        $equipment->status = $equipment->lendableStatus();
        $equipment->save();

        if ($wasRetired) {
            ActivityLog::record('equipment_restored', [
                'equipment' => $equipment,
                'status_from' => 'Retired',
                'status_to' => $equipment->status,
                'details' => 'Restored '.$equipment->equipment_name.' to lending ('.$equipment->available_quantity.' available).',
                'meta' => ['available_quantity' => $equipment->available_quantity],
            ]);
        }

        return redirect()->back()->with('success', $equipment->equipment_name.' is lendable again.');
    }

    public function logMaintenance(Request $request, $id)
    {
        $equipment = Equipment::findOrFail($id);

        $validated = $request->validate([
            'kind' => 'required|in:maintenance,repair',
            'performed_on' => 'nullable|date|before_or_equal:today',
            'summary' => 'required|string|max:200',
            'notes' => 'nullable|string|max:1000',
            'cost' => 'nullable|numeric|min:0',
        ], [
            'kind.required' => 'Choose maintenance or repair.',
            'performed_on.before_or_equal' => 'The date it was done cannot be in the future.',
            'summary.required' => 'Say what was done — this is the line the report shows.',
            'summary.max' => 'Keep the summary to 200 characters; put the rest in the notes.',
            'cost.min' => 'The cost cannot be negative.',
        ]);

        if ($equipment->isRetired()) {
            return redirect()->back()->with('error', $equipment->equipment_name
                .' is retired. Restore it first if it is being serviced to go back into use.');
        }

        $performedOn = Carbon::parse($validated['performed_on'] ?? today())->setTimeFrom(now());
        $isRepair = $validated['kind'] === 'repair';

        ActivityLog::record($isRepair ? 'repair_logged' : 'maintenance_logged', [
            'occurred_at' => $performedOn,
            'equipment' => $equipment,
            'quantity' => null,
            'details' => $validated['summary'],
            'meta' => [
                'performed_on' => $performedOn->toDateString(),
                'notes' => ($validated['notes'] ?? null) ?: null,
                'cost' => isset($validated['cost']) && $validated['cost'] !== '' ? round((float) $validated['cost'], 2) : null,
            ],
        ]);

        return redirect()->back()->with('success', ($isRepair ? 'Repair' : 'Maintenance').' logged for '
            .$equipment->equipment_name.' on '.$performedOn->format('M j').'. Stock is unchanged.');
    }

    public function transfer(Request $request, $id)
    {
        $validated = $request->validate([
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')->whereNull('deactivated_at')],
            'quantity' => 'required|integer|min:1',
            'reason' => 'required|string|min:5|max:500',
        ], [
            'location_id.required' => 'Choose where the units are going.',
            'location_id.exists' => 'Choose an active laboratory or office.',
            'quantity.required' => 'Say how many units are moving.',
            'quantity.min' => 'Move at least one unit.',
            'reason.required' => 'Say why the units are moving — it stays in the log.',
            'reason.min' => 'Give a reason of at least 5 characters.',
            'reason.max' => 'Keep the reason to 500 characters.',
        ]);

        $result = DB::transaction(function () use ($validated, $id) {
            $source = Equipment::whereKey($id)->lockForUpdate()->firstOrFail();
            $quantity = (int) $validated['quantity'];
            $from = Location::find($source->location_id);
            $to = Location::findOrFail($validated['location_id']);

            if ($source->isRetired()) {
                return ['error' => $source->equipment_name.' is retired. Restore it before transferring it.'];
            }
            if ($to->id === $source->location_id) {
                return ['field' => 'location_id', 'error' => $source->equipment_name.' is already in '.$to->name.'.'];
            }

            $out = $source->unitsOut();
            $issued = $source->unitsIssued();
            $movable = max(0, $source->quantity - $out - $issued);
            if ($quantity > $movable) {
                return ['error' => 'Only '.$movable.' of '.$source->quantity.' '.$source->unit.' of '.$source->equipment_name
                    .' can move: '.collect([$out > 0 ? $out.' out with borrowers' : null, $issued > 0 ? $issued.' issued' : null])
                        ->filter()->join(' and ').($out + $issued > 0 ? '. Check them in first or move fewer.' : '.')];
            }

            if ($quantity === (int) $source->quantity) {
                $source->location_id = $to->id;
                $source->save();
                $target = $source;
            } else {
                $target = Equipment::findMatch($source->equipment_name, $source->brand, $source->model, $to->id, $source->id);
                if ($target && (mb_strtolower($target->unit) !== mb_strtolower($source->unit) || $target->loan_type !== $source->loan_type)) {
                    return ['error' => $target->equipment_name.' in '.$to->name.' is the same item but is counted in '.$target->unit
                        .' as '.$target->loanTypeLabel().'. Make the unit and borrow type match on both records first.'];
                }

                $source->quantity -= $quantity;
                $source->reserveStock($quantity);
                $closed = $source->closeIfDepleted();

                if ($target) {
                    $target->reopen();
                    $target->quantity += $quantity;
                    $target->releaseStock($quantity);
                } else {
                    $target = new Equipment($source->only([
                        'equipment_name', 'description', 'category', 'loan_type', 'unit',
                        'brand', 'model', 'specifications', 'date_acquired',
                    ]) + ['quantity' => $quantity, 'location_id' => $to->id]);
                    $target->available_quantity = $quantity;
                    $target->status = $target->lendableStatus();
                    $target->save();
                }
            }

            ActivityLog::record('equipment_transferred', [
                'equipment' => $source,
                'quantity' => $quantity,
                'details' => 'Moved '.$quantity.' '.$source->unit.' of '.$source->equipment_name.' from '
                    .($from->name ?? 'no location').' to '.$to->name.': '.$validated['reason'],
                'meta' => [
                    'from_location_id' => $from?->id, 'from' => $from?->name,
                    'to_location_id' => $to->id, 'to' => $to->name,
                    'reason' => $validated['reason'],
                    'whole_record' => $target->is($source),
                    'target_equipment_id' => $target->id,
                ],
            ]);

            return ['message' => $target->is($source)
                ? $source->equipment_name.' moved to '.$to->name.'.'
                : $quantity.' '.$source->unit.' of '.$source->equipment_name.' moved to '.$to->name.'; '
                    .$source->quantity.' '.($source->quantity === 1 ? 'stays' : 'stay').' in '.($from->name ?? 'the old location').'.'
                    .(! empty($closed) ? $source->closedNotice() : '')];
        });

        if (isset($result['error'])) {
            return redirect()->back()->withErrors([$result['field'] ?? 'quantity' => $result['error']])->withInput();
        }

        return redirect()->back()->with('success', $result['message']);
    }

    public function replace(Request $request, $id)
    {
        $validated = $request->validate([
            'equipment_name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:60',
            'loan_type' => ['required', Rule::in(array_keys(Equipment::LOAN_TYPES))],
            'unit' => 'required|string|max:20',
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')->whereNull('deactivated_at')],
            'quantity' => 'required|integer|min:1',
            'reason' => 'required|string|min:5|max:500',
            'replace_units' => 'nullable|integer|min:1',
            'return_log_id' => 'nullable|integer|exists:return_logs,id',
        ], [
            'reason.required' => 'Say why the item is being replaced — it stays on both records.',
            'reason.min' => 'Give a reason of at least 5 characters.',
            'quantity.min' => 'The new record needs at least one unit.',
            'location_id.exists' => 'Choose an active laboratory or office.',
        ]);
        $validated['category'] = Equipment::canonicalCategory($validated['category'] ?? null);
        $details = $this->validatedDetails($request);

        $result = DB::transaction(function () use ($validated, $details, $id) {
            $old = Equipment::whereKey($id)->lockForUpdate()->firstOrFail();

            if ($old->isRetired()) {
                return ['error' => $old->equipment_name.' is '.strtolower($old->availabilityState()['label']).' and cannot be replaced.'];
            }

            $out = $old->unitsOut();
            $movable = max(0, $old->quantity - $out - $old->unitsIssued());
            $units = (int) ($validated['replace_units'] ?? $old->quantity);
            $whole = $units >= $old->quantity;

            if ($whole && $out > 0) {
                return ['error' => $out.' '.str('unit')->plural($out).' of '.$old->equipment_name.' '.($out === 1 ? 'is' : 'are')
                    .' out with borrowers. Check them in first, or replace only the '.$movable.' on the shelf.'];
            }
            if (! $whole && $units > $movable) {
                return ['field' => 'replace_units', 'error' => 'Only '.$movable.' '.str('unit')->plural($movable).' of '.$old->equipment_name.' are on the shelf to replace.'];
            }

            $log = isset($validated['return_log_id']) ? ReturnLog::with('borrowTransaction')->find($validated['return_log_id']) : null;
            if ($log && $log->borrowTransaction?->equipment_id !== $old->id) {
                return ['error' => 'That return log is for a different item.'];
            }

            $new = new Equipment(Arr::only($validated, ['equipment_name', 'description', 'category', 'loan_type', 'unit', 'location_id', 'quantity']) + $details);
            $new->available_quantity = $new->quantity;
            $new->status = $new->lendableStatus();
            $new->save();

            $old->replaced_by_id = $new->id;
            $old->replaced_at = now();
            $old->replacement_reason = $validated['reason'];
            $closed = false;
            if ($whole) {
                $old->retired_at = now();
                $old->retire_reason = Equipment::RETIRE_REPLACED;
                $old->status = $old->lendableStatus();
                $old->save();
            } else {
                $old->quantity -= $units;
                $old->reserveStock($units);
                $closed = $old->closeIfDepleted();
            }

            ActivityLog::record('equipment_added', [
                'equipment' => $new,
                'quantity' => $new->quantity,
                'status_to' => $new->status,
                'details' => 'Added '.$new->equipment_name.' as the replacement for '.$old->equipment_name.' (#'.$old->id.').',
                'meta' => $this->snapshot($new) + ['replaces_equipment_id' => $old->id],
            ]);
            ActivityLog::record('equipment_replaced', [
                'equipment' => $old,
                'quantity' => $units,
                'status_from' => 'Available',
                'status_to' => $whole ? 'Replaced' : 'Partly replaced',
                'details' => ($whole ? 'Replaced ' : 'Replaced '.$units.' '.$old->unit.' of ').$old->equipment_name
                    .' with '.$new->equipment_name.' (#'.$new->id.'): '.$validated['reason'],
                'meta' => [
                    'old_equipment_id' => $old->id, 'old' => $old->equipment_name,
                    'new_equipment_id' => $new->id, 'new' => $new->equipment_name,
                    'reason' => $validated['reason'], 'units_replaced' => $units, 'new_quantity' => (int) $new->quantity,
                    'whole_record' => $whole, 'return_log_id' => $log?->id,
                ],
            ]);

            $resolved = false;
            if ($log && $log->isIncident() && ! $log->isResolved()) {
                $log->resolution = 'Replaced by '.$new->equipment_name.' (#'.$new->id.'): '.$validated['reason'];
                $log->resolved_at = now();
                $log->resolved_by = Auth::id();
                $log->save();
                ActivityLog::record('return_incident_resolved', [
                    'loan' => $log->borrowTransaction,
                    'quantity' => $log->borrowTransaction?->quantity,
                    'status_from' => 'Unresolved',
                    'status_to' => 'Resolved',
                    'details' => 'Resolved: '.$log->resolution,
                    'meta' => ['return_log_id' => $log->id, 'condition' => $log->condition, 'resolution' => $log->resolution],
                ]);
                $resolved = true;
            }

            return ['message' => ($whole
                ? $old->equipment_name.' replaced by '.$new->equipment_name.'. The old record keeps its history.'
                : $units.' '.$old->unit.' of '.$old->equipment_name.' replaced by '.$new->equipment_name.'; '
                    .$old->quantity.' '.($old->quantity === 1 ? 'remains' : 'remain').' on the old record.')
                .($closed ? $old->closedNotice() : '')
                .($resolved ? ' The return incident is marked resolved.' : '')];
        });

        if (isset($result['error'])) {
            return redirect()->back()->withErrors([$result['field'] ?? 'quantity' => $result['error']])->withInput();
        }

        return redirect()->back()->with('success', $result['message']);
    }

    public function destroy($id)
    {
        $equipment = Equipment::findOrFail($id);
        $out = $equipment->unitsOut();

        if ($out > 0) {
            return redirect()->back()->with('error',
                'Cannot delete '.$equipment->equipment_name.' — '.$out.' '.str('unit')->plural($out)
                .' '.($out === 1 ? 'is' : 'are').' still out with borrowers. Retire it instead.');
        }

        $references = $equipment->historyCount();
        if ($references > 0) {
            return redirect()->back()->with('error',
                'Cannot delete '.$equipment->equipment_name.' — '.$references.' '.str('record')->plural($references)
                .' reference it. Retire it instead to keep the history.');
        }

        $name = $equipment->equipment_name;

        DB::transaction(function () use ($equipment) {
            $statusBefore = $equipment->isRetired() ? 'Retired' : $equipment->status;
            $equipment->delete();

            ActivityLog::record('equipment_deleted', [
                'equipment' => $equipment,
                'equipment_id' => null,
                'quantity' => $equipment->quantity,
                'status_from' => $statusBefore,
                'details' => 'Deleted '.$equipment->equipment_name.'. It had no borrow history.',
                'meta' => ['equipment_id' => $equipment->id] + $this->snapshot($equipment),
            ]);
        });

        return redirect()->back()->with('success', $name.' deleted. It had no borrow history.');
    }

    private function snapshot(Equipment $equipment): array
    {
        return [
            'equipment_name' => $equipment->equipment_name,
            'description' => $equipment->description,
            'category' => $equipment->category,
            'loan_type' => $equipment->loanTypeLabel(),
            'quantity' => $equipment->quantity,
            'unit' => $equipment->unit,
            'location' => $equipment->location_id ? Location::whereKey($equipment->location_id)->value('name') : null,
            'available_quantity' => $equipment->available_quantity,
            'brand' => $equipment->brand,
            'model' => $equipment->model,
            'serial_numbers' => $equipment->serial_numbers,
            'property_numbers' => $equipment->property_numbers,
            'specifications' => $equipment->specifications,
            'date_acquired' => $equipment->date_acquired?->toDateString(),
            'acquisition_cost' => $equipment->acquisition_cost,
            'notes' => $equipment->notes,
        ];
    }

    private function restock(int $id, int $quantity)
    {
        $result = DB::transaction(function () use ($id, $quantity) {
            $item = Equipment::whereKey($id)->lockForUpdate()->firstOrFail();
            $wasClosed = $item->isClosed();
            $balanceBefore = $item->balance();

            $item->reopen();
            $item->quantity += $quantity;
            $item->releaseStock($quantity);

            ActivityLog::record('equipment_restocked', [
                'equipment' => $item,
                'quantity' => $quantity,
                'status_from' => $wasClosed ? 'Closed' : null,
                'status_to' => $wasClosed ? $item->status : null,
                'details' => 'Added '.$quantity.' '.$item->unit.' to '.$item->equipment_name.' (balance '
                    .$balanceBefore.' → '.$item->balance().')'.($wasClosed ? '; it was closed and is open again' : '').'.',
                'meta' => ['balance_before' => $balanceBefore, 'balance_after' => $item->balance(), 'reopened' => $wasClosed],
            ]);

            return [$item, $wasClosed];
        });

        [$item, $wasClosed] = $result;

        return redirect()->back()->with('success', 'Added '.$quantity.' '.$item->unit.' to the existing '.$item->equipment_name
            .' — balance now '.$item->balance().'.'.($wasClosed ? ' It was closed and is open again.' : ''));
    }

    private function matchSummary(Equipment $match): array
    {
        return [
            'id' => $match->id,
            'name' => $match->equipment_name,
            'brand_model' => $match->brandModel(),
            'location' => Location::whereKey($match->location_id)->value('name'),
            'balance' => $match->balance(),
            'quantity' => (int) $match->quantity,
            'unit' => $match->unit,
            'closed' => $match->isClosed(),
        ];
    }

    private function validatedDetails(Request $request): array
    {
        $details = $request->validate([
            'brand' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'serial_numbers' => 'nullable|string|max:5000',
            'property_numbers' => 'nullable|string|max:5000',
            'specifications' => 'nullable|string|max:2000',
            'date_acquired' => 'nullable|date|before_or_equal:today',
            'acquisition_cost' => 'nullable|numeric|min:0|max:9999999999.99',
            'notes' => 'nullable|string|max:2000',
        ], [
            'brand.max' => 'Keep the brand to 100 characters.',
            'model.max' => 'Keep the model to 100 characters.',
            'serial_numbers.max' => 'The serial number list is too long — 5,000 characters at most.',
            'property_numbers.max' => 'The property number list is too long — 5,000 characters at most.',
            'specifications.max' => 'Keep the specifications to 2,000 characters.',
            'date_acquired.date' => 'Enter the date acquired as a real date.',
            'date_acquired.before_or_equal' => 'The date acquired cannot be in the future.',
            'acquisition_cost.numeric' => 'Enter the cost as a number, such as 12500 or 12500.50.',
            'acquisition_cost.min' => 'The cost cannot be negative.',
            'acquisition_cost.max' => 'That cost is too large to store.',
            'notes.max' => 'Keep the notes to 2,000 characters.',
        ]);

        foreach (['serial_numbers', 'property_numbers'] as $field) {
            if (array_key_exists($field, $details)) {
                $details[$field] = implode("\n", Equipment::lines($details[$field])) ?: null;
            }
        }

        return $details;
    }

    private function serialWarning(Equipment $equipment): string
    {
        $serials = count($equipment->serialList());

        return $serials > $equipment->quantity
            ? ' Note: '.$serials.' serial numbers are listed for '.$equipment->quantity.' '
                .str('unit')->plural($equipment->quantity).' — check the list.'
            : '';
    }

    private function withLoanAggregates()
    {
        return Equipment::query()
            ->withCount(['borrowTransactions', 'itemRequests'])
            ->withSum([
                'borrowTransactions as units_out' => fn ($query) => $query->whereNull('voided_at')
                    ->whereIn('status', ['Borrowed', 'Overdue']),
            ], 'quantity')
            ->withSum([
                'borrowTransactions as units_issued' => fn ($query) => $query->whereNull('voided_at')
                    ->where('status', 'Issued'),
            ], 'quantity');
    }
}
