@php
    $field = 'mt-1.5 w-full rounded-md border border-neutral-300 bg-white px-3 py-2.5 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30';
    $label = 'block text-sm font-medium text-neutral-800';
@endphp
<div id="replace-modal" data-modal
     class="fixed inset-0 z-modal items-center justify-center hidden p-4 overflow-y-auto bg-neutral-900/50"
     role="dialog" aria-modal="true" aria-labelledby="replace-modal-title">
    <div class="w-full max-w-xl my-auto bg-white border border-neutral-200 rounded-xl shadow-pop">
        <div class="flex items-start justify-between gap-4 px-6 pt-5 pb-4">
            <div class="min-w-0">
                <h2 id="replace-modal-title" class="text-lg font-semibold text-neutral-900">Replace <span data-replace-old></span></h2>
                <p class="mt-1 text-sm text-neutral-600 text-pretty">
                    The old record keeps its history and is marked Replaced. The new record starts here — change what is different.
                </p>
            </div>
            <button type="button" data-modal-close="replace-modal" aria-label="Close"
                    class="grid w-10 h-10 border rounded-md shrink-0 place-items-center border-neutral-200 text-neutral-600 hover:bg-neutral-50">
                <i class="text-base fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <form id="replace-form" method="POST" action="">
            @csrf
            <input type="hidden" name="return_log_id" data-replace-field="return_log_id">
            <div class="px-6 pb-5 space-y-4">
                <div data-replace-out hidden>
                    <div class="p-4 space-y-2 border rounded-lg border-warning-300 bg-warning-50">
                        <p class="text-sm font-semibold text-warning-800" data-replace-out-text></p>
                        <label for="replace-units" class="{{ $label }}">Replace only this many units from the shelf</label>
                        <input type="number" id="replace-units" name="replace_units" min="1" data-replace-field="replace_units" disabled
                               class="{{ $field }} tabular-nums">
                        <p class="text-sm text-neutral-700">The old record keeps the rest and stays lendable.</p>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="replace-name" class="{{ $label }}">New item name</label>
                        <input type="text" id="replace-name" name="equipment_name" required maxlength="255" data-replace-field="name" class="{{ $field }}">
                    </div>
                    <div>
                        <label for="replace-brand" class="{{ $label }}">Brand</label>
                        <input type="text" id="replace-brand" name="brand" maxlength="100" data-replace-field="brand" class="{{ $field }}">
                    </div>
                    <div>
                        <label for="replace-model" class="{{ $label }}">Model</label>
                        <input type="text" id="replace-model" name="model" maxlength="100" data-replace-field="model" class="{{ $field }}">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="replace-serials" class="{{ $label }}">Serial no(s). of the new units</label>
                        <textarea id="replace-serials" name="serial_numbers" rows="2" maxlength="5000" placeholder="One per line"
                                  data-replace-field="serial_numbers" class="{{ $field }} font-mono text-sm placeholder:font-sans"></textarea>
                    </div>
                    <div>
                        <label for="replace-date" class="{{ $label }}">Date acquired</label>
                        <input type="date" id="replace-date" name="date_acquired" max="{{ today()->toDateString() }}" data-replace-field="date_acquired" class="{{ $field }}">
                    </div>
                    <div>
                        <label for="replace-cost" class="{{ $label }}">Cost (₱)</label>
                        <input type="number" id="replace-cost" name="acquisition_cost" min="0" step="0.01" inputmode="decimal" data-replace-field="acquisition_cost" class="{{ $field }} tabular-nums">
                    </div>
                    <div>
                        <label for="replace-quantity" class="{{ $label }}">Units on the new record</label>
                        <input type="number" id="replace-quantity" name="quantity" min="1" required data-replace-field="quantity" class="{{ $field }} tabular-nums">
                    </div>
                    <div>
                        <label for="replace-location" class="{{ $label }}">Laboratory / Office</label>
                        <select id="replace-location" name="location_id" required data-replace-field="location_id" class="{{ $field }}">
                            @foreach(($locations ?? collect())->filter(fn ($location) => $location->isActive()) as $location)
                                <option value="{{ $location->id }}">{{ $location->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <details class="border rounded-lg border-neutral-200">
                    <summary class="px-4 py-3 text-sm font-medium cursor-pointer text-neutral-800">Kept from the old item — category, borrow type, unit, specifications</summary>
                    <div class="grid gap-3 px-4 pb-4 sm:grid-cols-2">
                        <div>
                            <label for="replace-category" class="{{ $label }}">Category</label>
                            <input type="text" id="replace-category" name="category" maxlength="60" data-replace-field="category" class="{{ $field }}">
                        </div>
                        <div>
                            <label for="replace-unit" class="{{ $label }}">Unit</label>
                            <input type="text" id="replace-unit" name="unit" required maxlength="20" data-replace-field="unit" class="{{ $field }}">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="replace-loan-type" class="{{ $label }}">Borrow type</label>
                            <select id="replace-loan-type" name="loan_type" data-replace-field="loan_type" class="{{ $field }}">
                                @foreach(\App\Models\Equipment::LOAN_TYPES as $type => $typeLabel)
                                    <option value="{{ $type }}">{{ $typeLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label for="replace-specifications" class="{{ $label }}">Specifications</label>
                            <textarea id="replace-specifications" name="specifications" rows="2" maxlength="2000" data-replace-field="specifications" class="{{ $field }}"></textarea>
                        </div>
                        <input type="hidden" name="description" data-replace-field="description">
                    </div>
                </details>

                <div>
                    <label for="replace-reason" class="{{ $label }}">Reason</label>
                    <textarea id="replace-reason" name="reason" rows="2" required minlength="5" maxlength="500" data-replace-field="reason"
                              placeholder="e.g. Lens cracked beyond repair; replaced with the newer model"
                              class="{{ $field }}"></textarea>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-neutral-200 bg-neutral-50">
                <button type="button" data-modal-close="replace-modal"
                        class="inline-flex min-h-[44px] items-center justify-center rounded-md border border-neutral-300 bg-white px-5 py-3 text-base font-semibold text-neutral-700 hover:bg-neutral-50">
                    Cancel
                </button>
                <button type="submit" data-replace-submit
                        class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-md bg-primary-600 px-5 py-3 text-base font-semibold text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50">
                    <i class="text-base fas fa-arrow-right-arrow-left" aria-hidden="true"></i> Replace
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('replace-modal');
    const form = document.getElementById('replace-form');
    if (!modal || !form) return;

    const field = (key) => form.querySelector('[data-replace-field="' + key + '"]');
    const outBox = modal.querySelector('[data-replace-out]');
    const units = field('replace_units');
    const submit = modal.querySelector('[data-replace-submit]');
    let current = null;

    function sync() {
        const reasonOk = field('reason').value.trim().length >= 5;
        const qty = parseInt(field('quantity').value, 10);
        const n = parseInt(units.value, 10);
        const unitsOk = !current || current.out === 0 || (!isNaN(n) && n >= 1 && n <= current.movable);
        submit.disabled = !(reasonOk && qty >= 1 && unitsOk);
    }

    // data: Equipment::replaceDialogData(), optionally with edited brand/model/serial_numbers carried over.
    window.openReplaceModal = function (data) {
        current = data;
        form.action = data.url;
        modal.querySelector('[data-replace-old]').textContent = data.name;
        ['name', 'description', 'category', 'loan_type', 'unit', 'location_id', 'brand', 'model', 'specifications', 'reason']
            .forEach(function (key) { field(key).value = data[key] == null ? '' : data[key]; });
        field('serial_numbers').value = data.serial_numbers || '';
        field('date_acquired').value = '';
        field('acquisition_cost').value = '';
        field('return_log_id').value = data.return_log_id || '';

        const hasOut = data.out > 0;
        outBox.hidden = !hasOut;
        units.disabled = !hasOut;
        units.max = data.movable;
        units.value = hasOut ? data.movable : '';
        modal.querySelector('[data-replace-out-text]').textContent = hasOut
            ? data.out + ' of ' + data.quantity + ' ' + data.unit + ' ' + (data.out === 1 ? 'is' : 'are')
                + ' out with borrowers. Check ' + (data.out === 1 ? 'it' : 'them') + ' in first to replace the whole record, or replace only the '
                + data.movable + ' on the shelf.'
            : '';
        field('quantity').value = hasOut ? data.movable : data.quantity;
        sync();
        window.appUI.openModal('replace-modal');
    };

    form.addEventListener('input', sync);
    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-replace-open]');
        if (!trigger || trigger.disabled || !trigger.dataset.replace) return;
        document.querySelectorAll('[data-modal]:not(.hidden)').forEach(function (open) { window.appUI.closeModal(open.id); });
        window.openReplaceModal(JSON.parse(trigger.dataset.replace));
    });
});
</script>
