<div id="import-modal" data-modal
     class="fixed inset-0 z-modal items-center justify-center hidden p-4 overflow-y-auto bg-neutral-900/50"
     role="dialog" aria-modal="true" aria-labelledby="import-modal-title">
    <div class="w-full max-w-lg my-auto bg-white border border-neutral-200 rounded-xl shadow-pop">
        <div class="flex items-start justify-between gap-4 px-6 pt-5 pb-4">
            <div class="min-w-0">
                <h2 id="import-modal-title" class="text-lg font-semibold text-neutral-900">Import equipment from a spreadsheet</h2>
                <p class="mt-1 text-sm text-neutral-600 text-pretty">
                    Fill in the template, upload it, and check the preview. Nothing is saved until you press Import on the next page.
                </p>
            </div>
            <button type="button" data-modal-close="import-modal" aria-label="Close"
                    class="grid w-10 h-10 border rounded-md shrink-0 place-items-center border-neutral-200 text-neutral-600 hover:bg-neutral-50">
                <i class="text-base fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('admin.equipment.import') }}" enctype="multipart/form-data">
            @csrf
            <div class="px-6 pb-5 space-y-4">
                <a href="{{ route('admin.equipment.import.template') }}" data-import-template
                   class="inline-flex min-h-[44px] items-center gap-2 rounded-md border border-neutral-300 bg-white px-4 py-2 text-base font-semibold text-neutral-800 hover:bg-neutral-50">
                    <i class="fas fa-file-excel text-success-700" aria-hidden="true"></i> Download template (XLSX)
                </a>
                <p class="text-sm text-neutral-600">
                    Required columns are marked *. The second sheet, “Lists”, has the borrow types and laboratory / office names to use.
                    Separate several serial or property numbers with commas.
                </p>
                <div>
                    <label for="import-file" class="block text-base font-medium text-neutral-800">Spreadsheet <span class="text-sm font-normal text-neutral-600">(.xlsx or .csv, up to 2 MB and {{ number_format(\App\Http\Controllers\EquipmentImportController::MAX_ROWS) }} rows)</span></label>
                    <input type="file" id="import-file" name="file" required accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                           class="mt-2 block w-full text-base text-neutral-800 file:mr-3 file:min-h-[44px] file:rounded-md file:border file:border-neutral-300 file:bg-white file:px-4 file:py-2 file:font-semibold file:text-neutral-800 hover:file:bg-neutral-50">
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-neutral-200 bg-neutral-50">
                <button type="button" data-modal-close="import-modal"
                        class="inline-flex min-h-[44px] items-center justify-center rounded-md border border-neutral-300 bg-white px-5 py-3 text-base font-semibold text-neutral-700 hover:bg-neutral-50">
                    Cancel
                </button>
                <button type="submit"
                        class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-md bg-primary-600 px-5 py-3 text-base font-semibold text-white hover:bg-primary-700">
                    <i class="text-base fas fa-upload" aria-hidden="true"></i> Upload and preview
                </button>
            </div>
        </form>
    </div>
</div>
