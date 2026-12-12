<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Equipment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EquipmentController extends Controller
{
    public function index()
    {
        $equipment = $this->withLoanAggregates()->orderBy('equipment_name')->get();
        $categories = Equipment::categoriesInUse();

        return view('admin.equipment', compact('equipment', 'categories'));
    }

    public function store(Request $request)
    {
        $request->mergeIfMissing(['loan_type' => Equipment::LOAN_RETURNABLE, 'unit' => Equipment::DEFAULT_UNIT]);

        $validated = $request->validate([
            'equipment_name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:60',
            'loan_type' => ['required', Rule::in(array_keys(Equipment::LOAN_TYPES))],
            'quantity' => 'required|integer|min:1',
            'unit' => 'required|string|max:20',
        ]);
        $validated['category'] = Equipment::canonicalCategory($validated['category'] ?? null);
        $validated += $this->validatedDetails($request);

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
            'meta' => $this->snapshot($equipment),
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

        $result = DB::transaction(function () use ($validated, $details) {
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

            return ['equipment' => $equipment];
        });

        if (isset($result['error'])) {
            return redirect()->back()->withErrors([$result['field'] ?? 'quantity' => $result['error']])->withInput();
        }

        $equipment = $result['equipment'];

        return redirect()->back()->with('success', $equipment->equipment_name.' updated — now reads '
            .$equipment->available_quantity.' of '.$equipment->quantity.' available.'.$this->serialWarning($equipment));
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
        $wasRetired = $equipment->isRetired();
        $equipment->retired_at = null;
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
