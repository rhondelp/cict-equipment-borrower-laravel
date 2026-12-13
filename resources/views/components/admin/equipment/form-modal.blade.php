<div id="equipment-modal" data-modal
     class="fixed inset-0 z-modal items-center justify-center hidden p-4 overflow-y-auto bg-neutral-900/50"
     role="dialog" aria-modal="true" aria-labelledby="equipment-modal-title">
    <div class="w-full max-w-lg my-auto bg-white border border-neutral-200 rounded-xl shadow-pop">
        <div class="flex items-start justify-between gap-4 px-6 pt-5 pb-4">
            <div class="min-w-0">
                <h2 id="equipment-modal-title" data-equipment-title class="text-lg font-semibold text-neutral-900">Add equipment</h2>
                <p data-equipment-subtitle class="mt-1 text-sm text-neutral-600 text-pretty">
                    New items start fully available. Availability updates itself as things are lent out.
                </p>
            </div>
            <button type="button" data-modal-close="equipment-modal" aria-label="Close"
                    class="grid w-10 h-10 border rounded-md shrink-0 place-items-center border-neutral-200 text-neutral-600 hover:bg-neutral-50">
                <i class="text-base fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <form id="equipment-form" method="POST" action="{{ route('admin.equipment.store') }}">
            @csrf
            <input type="hidden" name="id" id="equipment-id">

            <div class="px-6 pb-5 space-y-4">
                <div data-match-panel hidden role="status" aria-live="polite">
                    <div class="p-4 space-y-3 border rounded-lg border-warning-300 bg-warning-50">
                        <div>
                            <p class="flex items-center gap-2 text-base font-semibold text-warning-800">
                                <i class="text-sm fas fa-triangle-exclamation" aria-hidden="true"></i> This item already exists
                            </p>
                            <p data-match-text class="mt-1 text-sm text-neutral-800 text-pretty"></p>
                        </div>
                        <input type="hidden" name="match_id" data-match-id disabled>
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" name="match_action" value="restock" data-match-restock
                                    class="inline-flex min-h-[44px] items-center gap-2 rounded-md bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50">
                                <i class="text-sm fas fa-plus" aria-hidden="true"></i> Add <span data-match-qty></span> to existing
                            </button>
                            <button type="button" data-match-separate
                                    class="inline-flex min-h-[44px] items-center gap-2 rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold text-neutral-700 hover:bg-neutral-50">
                                Create separate record
                            </button>
                        </div>
                        <div data-match-reason hidden>
                            <label for="equipment-separate-reason" class="block text-sm font-medium text-neutral-800">Why does this need its own record?</label>
                            <textarea id="equipment-separate-reason" name="separate_reason" rows="2" minlength="5" maxlength="500" disabled
                                      placeholder="e.g. Different batch bought for the capstone lab, tracked on its own property card"
                                      class="mt-1.5 w-full rounded-md border border-neutral-300 bg-white px-3 py-2 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30"></textarea>
                            <button type="submit" name="match_action" value="separate" data-match-separate-submit disabled
                                    class="mt-2 inline-flex min-h-[44px] items-center gap-2 rounded-md border border-neutral-800 bg-neutral-800 px-4 py-2 text-sm font-semibold text-white hover:bg-neutral-900 disabled:cursor-not-allowed disabled:opacity-50">
                                Create separate record
                            </button>
                        </div>
                    </div>
                </div>

                <div>
                    <label for="equipment-name" class="block text-base font-medium text-neutral-800">Equipment name</label>
                    <input type="text" id="equipment-name" name="equipment_name" required maxlength="255" data-autofocus
                           placeholder="e.g. Projector (Epson)"
                           class="mt-2 w-full rounded-md border border-neutral-300 px-4 py-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                    <p data-error-for="equipment-name" class="mt-2 text-sm font-medium text-danger-700" hidden></p>
                </div>

                @php
                    $activeLocations = ($locations ?? collect())->filter(fn ($location) => $location->isActive())->values();
                    $defaultLocation = $activeLocations->count() === 1
                        ? $activeLocations->first()->id
                        : ($activeLocations->contains('id', $locationFilter ?? null) ? $locationFilter : null);
                @endphp
                <div data-location-pick>
                    <label for="equipment-location" class="block text-base font-medium text-neutral-800">Laboratory / Office</label>
                    <select id="equipment-location" name="location_id" required data-default="{{ $defaultLocation }}"
                            class="mt-2 w-full min-h-[50px] rounded-md border border-neutral-300 bg-white px-3 py-3 text-base text-neutral-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                        <option value="">Choose where it belongs</option>
                        @foreach($activeLocations as $location)
                            <option value="{{ $location->id }}">{{ $location->name }}{{ $location->room ? ' · Room '.$location->room : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div data-location-fixed hidden>
                    <span class="block text-base font-medium text-neutral-800">Laboratory / Office</span>
                    <div class="flex items-center justify-between gap-3 px-4 py-2 mt-2 border rounded-md min-h-[50px] border-neutral-200 bg-neutral-50">
                        <span class="flex items-center gap-2 text-base text-neutral-900">
                            <i class="text-sm fas fa-location-dot text-neutral-600" aria-hidden="true"></i>
                            <span data-location-current></span>
                        </span>
                        <button type="button" data-transfer-from-edit
                                class="inline-flex min-h-[36px] items-center gap-2 rounded-md border border-neutral-300 bg-white px-3 py-1.5 text-sm font-semibold text-neutral-700 hover:border-primary-300 hover:text-primary-700">
                            <i class="text-xs fas fa-right-left" aria-hidden="true"></i> Transfer
                        </button>
                    </div>
                    <p class="mt-2 text-sm text-neutral-600">Equipment changes location only through a logged transfer.</p>
                </div>

                <fieldset>
                    <legend class="block text-base font-medium text-neutral-800">Borrow type</legend>
                    <div class="grid gap-2 mt-2">
                        @foreach([
                            \App\Models\Equipment::LOAN_RETURNABLE => ['fa-rotate-left', 'Comes back by a date'],
                            \App\Models\Equipment::LOAN_TIME_LIMITED => ['fa-clock', 'Comes back by an exact time, such as within 1 hour'],
                            \App\Models\Equipment::LOAN_NON_RETURNABLE => ['fa-box-open', 'Given out and not expected back; the issue is still recorded'],
                        ] as $type => [$icon, $hint])
                            <label class="flex items-start gap-3 px-4 py-3 border rounded-lg cursor-pointer border-neutral-300 hover:border-primary-300 has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50 has-[:disabled]:cursor-not-allowed has-[:disabled]:bg-neutral-50 has-[:disabled]:opacity-60">
                                <input type="radio" name="loan_type" value="{{ $type }}" data-loan-type-option
                                       aria-describedby="loan-type-hint-{{ $type }}"
                                       @checked($type === \App\Models\Equipment::LOAN_RETURNABLE)
                                       class="w-5 h-5 mt-0.5 shrink-0 accent-primary-600">
                                <span class="min-w-0">
                                    <span class="flex items-center gap-2 text-base font-semibold text-neutral-900">
                                        <i class="w-4 text-sm text-center fas {{ $icon }} text-neutral-600" aria-hidden="true"></i>
                                        {{ \App\Models\Equipment::LOAN_TYPES[$type] }}
                                    </span>
                                    <span id="loan-type-hint-{{ $type }}" class="block mt-0.5 text-sm text-neutral-700 text-pretty">{{ $hint }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <p data-loan-type-locked class="mt-2 text-sm font-medium text-warning-700" hidden></p>
                </fieldset>

                <div>
                    <label for="equipment-category" class="flex items-baseline gap-2 text-base font-medium text-neutral-800">
                        Category <span class="text-sm font-normal text-neutral-600">optional</span>
                    </label>
                    <input type="text" id="equipment-category" name="category" maxlength="60" list="equipment-categories"
                           autocomplete="off" placeholder="e.g. Projectors"
                           class="mt-2 w-full rounded-md border border-neutral-300 px-4 py-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                    <datalist id="equipment-categories">
                        @foreach($categories ?? [] as $category)
                            <option value="{{ $category }}"></option>
                        @endforeach
                    </datalist>
                    <p class="mt-2 text-sm text-neutral-600">Borrowers see equipment grouped by this when they make a request.</p>
                </div>

                <div class="grid grid-cols-[minmax(0,1fr)_7.5rem] gap-3">
                <div class="min-w-0">
                    <label for="equipment-quantity" data-quantity-label class="block text-base font-medium text-neutral-800">Units to add</label>
                    <div class="flex items-center gap-2 mt-2">
                        <button type="button" data-step="-1" aria-label="Fewer units"
                                class="grid w-12 border rounded-md h-12 shrink-0 place-items-center border-neutral-300 text-neutral-700 hover:bg-neutral-50">
                            <i class="fas fa-minus" aria-hidden="true"></i>
                        </button>
                        <input type="number" id="equipment-quantity" name="quantity" min="1" value="1" required
                               class="h-12 w-full min-w-0 rounded-md border border-neutral-300 px-4 text-center text-base tabular-nums text-neutral-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                        <button type="button" data-step="1" aria-label="More units"
                                class="grid w-12 border rounded-md h-12 shrink-0 place-items-center border-neutral-300 text-neutral-700 hover:bg-neutral-50">
                            <i class="fas fa-plus" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
                <div>
                    <label for="equipment-unit" class="block text-base font-medium text-neutral-800">Unit</label>
                    <input type="text" id="equipment-unit" name="unit" required maxlength="20" value="{{ \App\Models\Equipment::DEFAULT_UNIT }}"
                           list="equipment-units" autocomplete="off" aria-describedby="equipment-unit-error"
                           class="mt-2 h-12 w-full rounded-md border border-neutral-300 px-4 text-base text-neutral-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                    <datalist id="equipment-units">
                        @foreach(['pc', 'set', 'pair', 'box', 'pack', 'roll'] as $unit)
                            <option value="{{ $unit }}"></option>
                        @endforeach
                    </datalist>
                </div>
                </div>
                <p id="equipment-unit-error" data-error-for="equipment-unit" class="-mt-2 text-sm font-medium text-danger-700" hidden></p>

                <div>
                    <label for="equipment-low-balance" class="flex items-baseline gap-2 text-base font-medium text-neutral-800">
                        Low-balance alert at <span class="text-sm font-normal text-neutral-600">optional</span>
                    </label>
                    <input type="number" id="equipment-low-balance" name="low_balance_threshold" min="0" step="1" inputmode="numeric"
                           placeholder="{{ config('office.alerts.low_balance_default') }}" aria-describedby="equipment-low-balance-hint"
                           class="mt-2 h-12 w-full max-w-[12rem] rounded-md border border-neutral-300 px-4 text-base tabular-nums text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                    <p id="equipment-low-balance-hint" class="mt-2 text-sm text-neutral-600">Admins get one email when available units drop to this number or below. Leave blank for the default ({{ config('office.alerts.low_balance_default') }}).</p>
                </div>

                <p data-equipment-preview
                   class="flex items-center gap-2.5 rounded-lg bg-neutral-50 px-4 py-3 text-sm text-neutral-700">
                    <span data-equipment-preview-dot class="w-2 h-2 rounded-full shrink-0 bg-success-600" aria-hidden="true"></span>
                    <span data-equipment-preview-text>Will be listed as 1 of 1 available</span>
                </p>

                <div>
                    <label for="equipment-description" class="flex items-baseline gap-2 text-base font-medium text-neutral-800">
                        Description <span class="text-sm font-normal text-neutral-600">optional</span>
                    </label>
                    <textarea id="equipment-description" name="description" rows="2" maxlength="500"
                              placeholder="What it is and what it is used for"
                              class="mt-2 w-full rounded-md border border-neutral-300 px-4 py-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30"></textarea>
                </div>

                <fieldset class="pt-4 space-y-4 border-t border-neutral-200">
                    <legend class="float-left w-full text-base font-semibold text-neutral-900">
                        Specifications <span class="text-sm font-normal text-neutral-600">all optional</span>
                    </legend>

                    <div class="grid gap-3 clear-left sm:grid-cols-2">
                        <div>
                            <label for="equipment-brand" class="block text-base font-medium text-neutral-800">Brand</label>
                            <input type="text" id="equipment-brand" name="brand" maxlength="100" autocomplete="off" placeholder="e.g. Epson"
                                   class="mt-2 w-full rounded-md border border-neutral-300 px-4 py-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                        </div>
                        <div>
                            <label for="equipment-model" class="block text-base font-medium text-neutral-800">Model</label>
                            <input type="text" id="equipment-model" name="model" maxlength="100" autocomplete="off" placeholder="e.g. EB-X51"
                                   class="mt-2 w-full rounded-md border border-neutral-300 px-4 py-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                        </div>
                    </div>

                    <div>
                        <label for="equipment-serials" class="block text-base font-medium text-neutral-800">Serial no(s).</label>
                        <textarea id="equipment-serials" name="serial_numbers" rows="3" maxlength="5000" aria-describedby="equipment-serials-hint"
                                  placeholder="One per line"
                                  class="mt-2 w-full rounded-md border border-neutral-300 px-4 py-3 font-mono text-sm text-neutral-900 placeholder:font-sans placeholder:text-base placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30"></textarea>
                        <p id="equipment-serials-hint" class="mt-2 text-sm text-neutral-600">One per line, one for each unit. Blank lines are dropped.</p>
                        <p data-serial-warning class="mt-1 text-sm font-medium text-warning-700" hidden></p>
                    </div>

                    <div>
                        <label for="equipment-properties" class="block text-base font-medium text-neutral-800">Property no(s).</label>
                        <textarea id="equipment-properties" name="property_numbers" rows="2" maxlength="5000"
                                  placeholder="One per line"
                                  class="mt-2 w-full rounded-md border border-neutral-300 px-4 py-3 font-mono text-sm text-neutral-900 placeholder:font-sans placeholder:text-base placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30"></textarea>
                    </div>

                    <div>
                        <label for="equipment-specifications" class="block text-base font-medium text-neutral-800">Specifications</label>
                        <textarea id="equipment-specifications" name="specifications" rows="3" maxlength="2000"
                                  placeholder="e.g. 3,600 lumens, XGA, HDMI + VGA"
                                  class="mt-2 w-full rounded-md border border-neutral-300 px-4 py-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30"></textarea>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="equipment-date-acquired" class="block text-base font-medium text-neutral-800">Date acquired</label>
                            <input type="date" id="equipment-date-acquired" name="date_acquired" max="{{ today()->toDateString() }}"
                                   class="mt-2 w-full min-h-[48px] rounded-md border border-neutral-300 px-4 py-3 text-base text-neutral-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                        </div>
                        <div>
                            <label for="equipment-cost" class="block text-base font-medium text-neutral-800">Cost (₱)</label>
                            <input type="number" id="equipment-cost" name="acquisition_cost" min="0" step="0.01" inputmode="decimal" placeholder="0.00"
                                   class="mt-2 w-full min-h-[48px] rounded-md border border-neutral-300 px-4 py-3 text-base tabular-nums text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                        </div>
                    </div>
                </fieldset>

                <details data-notes-panel class="border rounded-lg group border-neutral-200">
                    <summary class="flex items-center justify-between gap-3 px-4 py-3 text-base font-medium list-none cursor-pointer min-h-[44px] text-neutral-800 [&::-webkit-details-marker]:hidden">
                        <span>Extra notes <span class="text-sm font-normal text-neutral-600">optional</span></span>
                        <i class="text-sm transition-transform fas fa-chevron-down text-neutral-600 group-open:rotate-180" aria-hidden="true"></i>
                    </summary>
                    <div class="px-4 pb-4">
                        <label for="equipment-notes" class="sr-only">Extra notes</label>
                        <textarea id="equipment-notes" name="notes" rows="3" maxlength="2000"
                                  placeholder="Where it is kept, accessories that come with it, anything staff should know"
                                  class="w-full rounded-md border border-neutral-300 px-4 py-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30"></textarea>
                    </div>
                </details>
            </div>

            <div data-correction-panel hidden class="px-6 pb-4">
                <div class="p-4 space-y-3 border rounded-lg border-warning-300 bg-warning-50" role="alertdialog" aria-labelledby="correction-title">
                    <p id="correction-title" class="text-base font-semibold text-warning-800">Changing these rewrites history. Is this a replacement?</p>
                    <p class="text-sm text-neutral-800 text-pretty">This item has been borrowed before. A new brand, model or serial number would change what those past borrows say was lent.</p>
                    <input type="hidden" name="correction_confirmed" value="1" data-correction-flag disabled>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" data-correction-replace
                                class="inline-flex min-h-[44px] items-center gap-2 rounded-md bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">
                            <i class="text-sm fas fa-arrow-right-arrow-left" aria-hidden="true"></i> Replace instead
                        </button>
                        <button type="button" data-correction-confirm
                                class="inline-flex min-h-[44px] items-center rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold text-neutral-700 hover:bg-neutral-50">
                            Just a correction
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-t border-neutral-200 bg-neutral-50">
                <p data-equipment-hint class="text-sm min-w-0 text-neutral-600"></p>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" data-modal-close="equipment-modal"
                            class="inline-flex min-h-[44px] items-center justify-center rounded-md border border-neutral-300 bg-white px-5 py-3 text-base font-semibold text-neutral-700 hover:bg-neutral-50">
                        Cancel
                    </button>
                    <button type="submit" data-equipment-submit
                            class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-md bg-primary-600 px-5 py-3 text-base font-semibold text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:bg-primary-600">
                        <i class="text-base fas fa-save" aria-hidden="true"></i>
                        <span data-equipment-submit-label>Add to inventory</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
