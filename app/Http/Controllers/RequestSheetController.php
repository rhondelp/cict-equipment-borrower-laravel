<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Support\Spreadsheet;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A borrower's request list as a spreadsheet. Uploading only fills the request
 * modal (the browser ticks the items); nothing is requested until they press Send.
 */
class RequestSheetController extends Controller
{
    public const MAX_ITEMS = 10;

    public function download()
    {
        $rows = [['ID', 'Name', 'Brand/Model', 'Laboratory/Office', 'Available', 'Quantity']];
        foreach (Equipment::lendable()->with('location:id,name')->orderBy('equipment_name')->get() as $item) {
            $rows[] = [$item->id, $item->equipment_name, $item->brandModel() ?? '', $item->location->name ?? '', (int) $item->available_quantity, ''];
        }

        return Spreadsheet::download('cict-request-sheet.xlsx', ['Request' => $rows]);
    }

    public function upload(Request $request)
    {
        try {
            $request->validate(
                ['file' => 'required|file|max:2048|mimes:csv,txt,xlsx'],
                ['file.max' => 'The file is larger than 2 MB.', 'file.mimes' => 'Upload a .csv or .xlsx file.']
            );
            $rows = Spreadsheet::read($request->file('file'), 500);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        }

        $lendable = Equipment::lendable()->get(['id', 'equipment_name', 'available_quantity']);
        $byId = $lendable->keyBy('id');
        $byName = $lendable->keyBy(fn ($item) => mb_strtolower($item->equipment_name));
        $items = [];
        $warnings = [];

        foreach ($rows as $row) {
            $cells = $row['cells'];
            $quantity = $cells['quantity'] ?? '';
            if ($quantity === '' || $quantity === '0') {
                continue;
            }
            $label = 'Row '.$row['row'];
            $item = $byId->get((int) ($cells['id'] ?? 0)) ?? $byName->get(mb_strtolower($cells['name'] ?? ''));

            if (! $item) {
                $warnings[] = $label.': no item “'.($cells['name'] ?? $cells['id'] ?? '?').'” on the shelf list.';
            } elseif (! ctype_digit($quantity) || (int) $quantity < 1) {
                $warnings[] = $label.': “'.$quantity.'” is not a whole number for '.$item->equipment_name.'.';
            } elseif ($item->available_quantity < 1) {
                $warnings[] = $label.': '.$item->equipment_name.' has none available right now.';
            } elseif (isset($items[$item->id])) {
                $warnings[] = $label.': '.$item->equipment_name.' is listed twice; the first row was used.';
            } elseif (count($items) >= self::MAX_ITEMS) {
                $warnings[] = $label.': '.$item->equipment_name.' was left out — one request holds at most '.self::MAX_ITEMS.' items.';
            } else {
                $take = min((int) $quantity, (int) $item->available_quantity);
                if ($take < (int) $quantity) {
                    $warnings[] = $label.': only '.$take.' of '.$item->equipment_name.' available, so '.$take.' was filled in.';
                }
                $items[$item->id] = ['id' => $item->id, 'quantity' => $take];
            }
        }

        return response()->json(['items' => array_values($items), 'warnings' => $warnings]);
    }
}
