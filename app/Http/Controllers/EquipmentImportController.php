<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\BorrowTransaction;
use App\Models\Equipment;
use App\Models\Location;
use App\Support\Spreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EquipmentImportController extends Controller
{
    public const MAX_ROWS = 1000;

    private const SESSION = 'equipment_import';

    // Template header => [row key the reader produces, field].
    public const COLUMNS = [
        'Name*' => 'name', 'Category' => 'category', 'Loan type*' => 'loan_type', 'Quantity*' => 'quantity',
        'Unit*' => 'unit', 'Laboratory/Office*' => 'location', 'Brand' => 'brand', 'Model' => 'model',
        'Serial numbers' => 'serial_numbers', 'Property numbers' => 'property_numbers', 'Specifications' => 'specifications',
        'Date acquired' => 'date_acquired', 'Cost' => 'acquisition_cost', 'Notes' => 'notes',
    ];

    public function template()
    {
        $locations = Location::active()->orderBy('name')->pluck('name')->all();
        $types = array_values(Equipment::LOAN_TYPES);
        $lists = [['Loan type', 'Laboratory/Office']];
        for ($i = 0; $i < max(count($types), count($locations)); $i++) {
            $lists[] = [$types[$i] ?? '', $locations[$i] ?? ''];
        }

        return Spreadsheet::download('cict-equipment-import-template.xlsx', [
            'Equipment' => [
                array_keys(self::COLUMNS),
                ['Projector', 'Projectors', 'Returnable', 2, 'pc', $locations[0] ?? 'CICT Office', 'Epson', 'EB-X51',
                    'SN-1001, SN-1002', 'CICT-PRJ-01', '3,600 lumens', today()->toDateString(), 25000, 'Example row — delete it'],
            ],
            'Lists' => $lists,
        ]);
    }

    public function upload(Request $request)
    {
        $request->validate(
            ['file' => 'required|file|max:2048|mimes:csv,txt,xlsx'],
            ['file.max' => 'The file is larger than 2 MB.', 'file.mimes' => 'Upload a .csv or .xlsx file.']
        );

        $raw = Spreadsheet::read($request->file('file'), self::MAX_ROWS);
        if ($raw === []) {
            throw ValidationException::withMessages(['file' => 'The sheet has a header row but no equipment rows.']);
        }

        $locations = Location::active()->get(['id', 'name'])->keyBy(fn ($location) => mb_strtolower($location->name));
        $rows = array_map(fn ($row) => $this->checkRow($row['row'], $row['cells'], $locations), $raw);

        $token = Str::random(24);
        $request->session()->put(self::SESSION.'.'.$token, ['file' => $request->file('file')->getClientOriginalName(), 'rows' => $rows]);

        return redirect()->route('admin.equipment.import.preview', $token);
    }

    public function preview(Request $request, string $token)
    {
        $import = $this->stored($request, $token);

        return view('admin.equipment-import', [
            'token' => $token,
            'file' => $import['file'],
            'rows' => $import['rows'],
        ]);
    }

    public function commit(Request $request, string $token)
    {
        $import = $this->stored($request, $token);
        $choices = (array) $request->input('choices', []);
        $summary = ['added' => 0, 'restocked' => 0, 'skipped' => 0];

        try {
            DB::transaction(function () use ($import, $choices, &$summary) {
                foreach ($import['rows'] as $row) {
                    if ($row['errors'] !== []) {
                        $summary['skipped']++;

                        continue;
                    }
                    $choice = $row['match'] ? ($choices[$row['row']] ?? 'restock') : 'new';
                    $meta = ['source' => 'import', 'row' => $row['row']];

                    if ($choice === 'skip') {
                        $summary['skipped']++;
                    } elseif ($choice === 'restock') {
                        $item = Equipment::whereKey($row['match']['id'])->lockForUpdate()->first();
                        if (! $item || ($item->isRetired() && ! $item->isClosed())) {
                            throw ValidationException::withMessages(['import' => 'Row '.$row['row'].': '.$row['data']['equipment_name']
                                .' can no longer take stock (it was removed or retired). Nothing was imported.']);
                        }
                        $item->restockUnits($row['data']['quantity'], $meta);
                        $summary['restocked']++;
                    } else {
                        if (! Location::active()->whereKey($row['data']['location_id'])->exists()) {
                            throw ValidationException::withMessages(['import' => 'Row '.$row['row'].': its laboratory or office was deactivated. Nothing was imported.']);
                        }
                        $item = new Equipment($row['data']);
                        $item->available_quantity = $item->quantity;
                        $item->status = $item->lendableStatus();
                        $item->save();
                        ActivityLog::record('equipment_added', [
                            'equipment' => $item,
                            'quantity' => $item->quantity,
                            'status_to' => $item->status,
                            'details' => 'Added '.$item->equipment_name.' from a spreadsheet: '.$item->quantity.' '.$item->unit.', '.$item->loanTypeLabel().'.',
                            'meta' => $meta + array_filter($row['data'], fn ($value) => $value !== null),
                        ]);
                        $summary['added']++;
                    }
                }
            });
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        $request->session()->forget(self::SESSION.'.'.$token);

        return redirect()->route('admin.equipment')->with('success', 'Import finished — '.$summary['added'].' added, '
            .$summary['restocked'].' restocked, '.$summary['skipped'].' skipped.');
    }

    private function stored(Request $request, string $token): array
    {
        return $request->session()->get(self::SESSION.'.'.$token)
            ?? abort(redirect()->route('admin.equipment')->with('error', 'That import has expired. Upload the file again.'));
    }

    private function checkRow(int $number, array $cells, $locations): array
    {
        $value = fn (string $field) => $cells[Spreadsheet::key(array_search($field, self::COLUMNS, true))] ?? '';
        $typeInput = mb_strtolower($value('loan_type'));
        $loanType = collect(Equipment::LOAN_TYPES)->search(fn ($label, $key) => in_array($typeInput, [mb_strtolower($label), $key], true));
        $location = $locations->get(mb_strtolower($value('location')));
        $date = $value('date_acquired');

        $input = [
            'equipment_name' => $value('name'),
            'category' => $value('category') ?: null,
            'loan_type' => $loanType ?: $value('loan_type'),
            'quantity' => $value('quantity'),
            'unit' => $value('unit'),
            'location' => $value('location'),
            'brand' => $value('brand') ?: null,
            'model' => $value('model') ?: null,
            'serial_numbers' => BorrowTransaction::parseUnits($value('serial_numbers')),
            'property_numbers' => BorrowTransaction::parseUnits($value('property_numbers')),
            'specifications' => $value('specifications') ?: null,
            'date_acquired' => $date === '' ? null : $date,
            'acquisition_cost' => $value('acquisition_cost') === '' ? null : str_replace(',', '', $value('acquisition_cost')),
            'notes' => $value('notes') ?: null,
        ];

        $labels = array_flip(self::COLUMNS);
        $validator = Validator::make($input, [
            'equipment_name' => 'required|string|max:255',
            'category' => 'nullable|string|max:60',
            'loan_type' => 'required|in:'.implode(',', array_keys(Equipment::LOAN_TYPES)),
            'quantity' => 'required|integer|min:1',
            'unit' => 'required|string|max:20',
            'location' => 'required',
            'brand' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'serial_numbers' => 'nullable|string|max:5000',
            'property_numbers' => 'nullable|string|max:5000',
            'specifications' => 'nullable|string|max:2000',
            'date_acquired' => 'nullable|date|before_or_equal:today',
            'acquisition_cost' => 'nullable|numeric|min:0|max:9999999999.99',
            'notes' => 'nullable|string|max:2000',
        ], [
            'required' => 'Required.',
            'loan_type.in' => 'Use Returnable, Time-Limited or Non-Returnable.',
            'quantity.integer' => 'Enter a whole number.',
            'quantity.min' => 'Enter at least 1.',
            'date_acquired.date' => 'Enter a date such as 2026-10-05.',
            'date_acquired.before_or_equal' => 'Cannot be in the future.',
            'acquisition_cost.numeric' => 'Enter a number.',
            'acquisition_cost.min' => 'Cannot be negative.',
            'max' => 'Too long (at most :max characters).',
        ]);

        $errors = [];
        foreach ($validator->errors()->messages() as $field => $messages) {
            $column = rtrim($labels[$field === 'equipment_name' ? 'name' : $field] ?? $field, '*');
            $errors[] = ['column' => $column, 'message' => $messages[0]];
        }
        if ($input['location'] !== '' && ! $location) {
            $errors[] = ['column' => 'Laboratory/Office', 'message' => 'No active laboratory or office is called “'.$input['location'].'”.'];
        }

        $data = null;
        $match = null;
        if ($errors === []) {
            $data = array_merge(array_diff_key($input, ['location' => true]), [
                'loan_type' => $loanType,
                'quantity' => (int) $input['quantity'],
                'location_id' => $location->id,
                'category' => Equipment::canonicalCategory($input['category']),
                'date_acquired' => $input['date_acquired'] ? Carbon::parse($input['date_acquired'])->toDateString() : null,
            ]);
            $found = Equipment::findMatch($data['equipment_name'], $data['brand'], $data['model'], $location->id);
            if ($found) {
                $match = ['id' => $found->id, 'name' => $found->equipment_name, 'balance' => $found->balance(),
                    'quantity' => (int) $found->quantity, 'unit' => $found->unit, 'closed' => $found->isClosed()];
            }
        }

        return [
            'row' => $number,
            'summary' => trim($input['equipment_name'].' '.trim(($input['brand'] ?? '').' '.($input['model'] ?? ''))),
            'quantity' => $input['quantity'].' '.$input['unit'],
            'location' => $input['location'],
            'errors' => $errors,
            'data' => $data,
            'match' => $match,
        ];
    }
}
