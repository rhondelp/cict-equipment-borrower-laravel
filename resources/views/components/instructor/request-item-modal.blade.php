<div id="request-modal" data-modal
     class="fixed inset-0 z-modal items-center justify-center hidden p-4 overflow-y-auto bg-neutral-900/50"
     role="dialog" aria-modal="true" aria-labelledby="request-modal-title">
    <div class="w-full max-w-lg my-auto bg-white border border-neutral-200 rounded-xl shadow-pop">
        <div class="flex items-start justify-between gap-4 px-6 pt-5 pb-4">
            <div class="min-w-0">
                <h2 id="request-modal-title" class="text-lg font-semibold text-neutral-900">Request equipment</h2>
                <p class="mt-1 text-sm text-neutral-600 text-pretty">
                    An administrator reviews this before anything is set aside for you.
                </p>
            </div>
            <button type="button" data-modal-close="request-modal" aria-label="Close"
                    class="grid w-10 h-10 border rounded-md shrink-0 place-items-center border-neutral-200 text-neutral-600 hover:bg-neutral-50">
                <i class="text-base fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <form id="request-form" method="POST" action="{{ route('borrower.request.store') }}">
            @csrf

            <div class="px-6 pb-5 space-y-4">
                <div>
                    <span class="block text-base font-medium text-neutral-800">What do you need? <span class="text-sm font-normal text-neutral-600">tick one or more</span></span>
                    @php
                        $groups = $equipments
                            ->groupBy(fn ($item) => $item->category ?? '')
                            ->sortBy(fn ($items, $category) => $category === '' ? [1, ''] : [0, mb_strtolower($category)]);
                        $showHeadings = $groups->count() > 1 || $groups->keys()->first() !== '';
                        $pickerCategories = $equipments->pluck('category')->filter()->unique()->sortBy(fn ($category) => mb_strtolower($category))->values();
                        $pickerLocations = $equipments->pluck('location')->filter()->unique('id')->sortBy('name')->values();
                    @endphp
                    <div class="flex flex-wrap items-center gap-2 px-3 py-2 mt-2 text-sm border rounded-lg border-neutral-200 bg-neutral-50" data-request-sheet>
                        <span class="text-neutral-700">Have a list?</span>
                        <a href="{{ route('borrower.request.sheet') }}" data-sheet-download
                           class="inline-flex min-h-[36px] items-center gap-1.5 rounded-md border border-neutral-300 bg-white px-3 py-1.5 font-semibold text-neutral-800 hover:bg-neutral-100">
                            <i class="fas fa-file-excel text-success-700" aria-hidden="true"></i> Download request sheet
                        </a>
                        <label class="inline-flex min-h-[36px] cursor-pointer items-center gap-1.5 rounded-md border border-neutral-300 bg-white px-3 py-1.5 font-semibold text-neutral-800 hover:bg-neutral-100 focus-within:ring-2 focus-within:ring-primary-500/40">
                            <i class="fas fa-upload text-neutral-600" aria-hidden="true"></i> Upload list
                            <input type="file" accept=".xlsx,.csv" data-sheet-file class="sr-only" data-url="{{ route('borrower.request.sheet.upload') }}">
                        </label>
                        <div data-sheet-result class="w-full" aria-live="polite" hidden></div>
                    </div>
                    <div data-picker class="mt-2 space-y-2">
                    <x-ui.picker-filters id="request-picker" :categories="$pickerCategories" :locations="$pickerLocations" />
                    <div class="flex flex-col gap-2 overflow-y-auto max-h-72" data-picker-list>
                        @forelse ($groups as $category => $items)
                            <div class="flex flex-col gap-2" @if($showHeadings) role="group" aria-labelledby="request-group-{{ $loop->index }}" @endif data-request-group data-picker-group>
                                @if($showHeadings)
                                    <p id="request-group-{{ $loop->index }}"
                                       class="sticky top-0 z-10 pt-1 pb-0.5 text-xs font-semibold tracking-widest uppercase bg-white text-neutral-600 {{ $loop->first ? '' : 'mt-2' }}">
                                        {{ $category === '' ? 'Other' : $category }}
                                    </p>
                                @endif
                                @foreach ($items as $item)
                                    @php
                                        $none = $item->available_quantity < 1;
                                        $oldQty = old('items.'.$item->id);
                                    @endphp
                                    <div data-request-item="{{ $item->id }}" data-picker-row
                                         data-name="{{ $item->equipment_name }}" data-brand="{{ $item->brand }}" data-model="{{ $item->model }}"
                                         data-category="{{ $item->category }}" data-location="{{ $item->location_id }}" data-available="{{ $item->available_quantity }}"
                                         class="rounded-lg border transition {{ $none ? 'border-neutral-200 bg-neutral-50' : 'border-neutral-300 has-[:checked]:border-primary-400 has-[:checked]:bg-primary-50' }} @error('items.'.$item->id) !border-danger-400 @enderror">
                                        <label class="flex items-center gap-3 px-3 py-2.5 {{ $none ? 'cursor-not-allowed' : 'cursor-pointer' }}">
                                            <input type="checkbox" value="{{ $item->id }}" @disabled($none) @checked($oldQty !== null && ! $none)
                                                   data-available="{{ $item->available_quantity }}"
                                                   data-name="{{ $item->equipment_name }}"
                                                   data-loan-type="{{ $item->loan_type }}"
                                                   data-loan-note="{{ $item->borrowerReturnNote() }}"
                                                   class="w-4 h-4 shrink-0 accent-primary-600 request-equipment">
                                            <span class="flex-1 min-w-0">
                                                <span data-picker-label class="block text-base {{ $none ? 'text-neutral-500' : 'text-neutral-900' }}">{{ $item->equipment_name }}</span>
                                                @if($item->brandModel())
                                                    <span class="block text-sm text-neutral-600" data-request-brand-model>{{ $item->brandModel() }}</span>
                                                @endif
                                                <x-admin.location-tag :location="$item->location" />
                                                @unless($item->isReturnable())
                                                    <span class="flex items-center gap-1.5 text-sm text-neutral-700" data-request-row-note>
                                                        <i class="text-xs fas {{ $item->isTimeLimited() ? 'fa-clock' : 'fa-box-open' }}" aria-hidden="true"></i>
                                                        {{ $item->borrowerReturnNote() }}
                                                    </span>
                                                @endunless
                                            </span>
                                            <span class="text-sm shrink-0 {{ $none ? 'text-danger-700' : 'text-neutral-600' }}">
                                                {{ $none ? 'None left' : $item->available_quantity.' of '.$item->quantity.' free' }}
                                            </span>
                                        </label>
                                        @unless($none)
                                            <div data-request-stepper class="{{ $oldQty === null ? 'hidden' : 'flex' }} items-center gap-2 px-3 pb-3 pl-10">
                                                <span class="text-sm text-neutral-700">How many</span>
                                                <button type="button" data-request-step="-1" aria-label="Fewer {{ $item->equipment_name }}"
                                                        class="grid w-9 h-9 bg-white border rounded-md shrink-0 place-items-center border-neutral-300 text-neutral-700 hover:bg-neutral-50">
                                                    <i class="text-xs fas fa-minus" aria-hidden="true"></i>
                                                </button>
                                                <input type="number" name="items[{{ $item->id }}]" min="1" max="{{ $item->available_quantity }}"
                                                       value="{{ $oldQty ?? 1 }}" @disabled($oldQty === null) aria-label="How many {{ $item->equipment_name }}"
                                                       class="w-16 h-9 text-center text-base bg-white border rounded-md tabular-nums border-neutral-300 text-neutral-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                                                <button type="button" data-request-step="1" aria-label="More {{ $item->equipment_name }}"
                                                        class="grid w-9 h-9 bg-white border rounded-md shrink-0 place-items-center border-neutral-300 text-neutral-700 hover:bg-neutral-50">
                                                    <i class="text-xs fas fa-plus" aria-hidden="true"></i>
                                                </button>
                                                <span class="text-sm text-neutral-600">max {{ $item->available_quantity }}</span>
                                            </div>
                                        @endunless
                                        @error('items.'.$item->id)
                                            <p class="px-3 pb-3 pl-10 text-sm font-medium text-danger-700" data-request-item-error>{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endforeach
                            </div>
                        @empty
                            <p class="px-3 py-4 text-base text-neutral-600">There is no equipment on the shelf right now.</p>
                        @endforelse
                    </div>
                    <div data-picker-empty hidden class="px-3 py-6 text-center border border-dashed rounded-lg border-neutral-300">
                        <p class="text-base text-neutral-700">No items match <span data-picker-term class="font-semibold"></span></p>
                        <button type="button" data-picker-reset
                                class="mt-2 inline-flex min-h-[40px] items-center gap-2 rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold text-neutral-700 hover:bg-neutral-50">
                            <i class="text-sm fas fa-filter-circle-xmark" aria-hidden="true"></i> Clear filters
                        </button>
                    </div>
                    </div>

                    <p data-request-loan-note class="items-center hidden gap-2 px-3 py-2 mt-2 text-base font-medium rounded-lg bg-neutral-50 text-neutral-800">
                        <i data-request-loan-note-icon class="text-sm fas fa-rotate-left text-neutral-600" aria-hidden="true"></i>
                        <span data-request-loan-note-text></span>
                    </p>
                </div>

                <div data-request-selected @if(! old('items')) hidden @endif>
                    <p class="text-base font-medium text-neutral-800">Selected (<span data-request-count>0</span>) <span class="text-sm font-normal text-neutral-600">· up to 10 items</span></p>
                    <ul data-request-selected-list class="flex flex-wrap gap-2 mt-2"></ul>
                </div>
                @error('items')
                    <p class="text-sm font-medium text-danger-700" data-request-error>{{ $message }}</p>
                @enderror

                <div>
                    <label for="request-remarks" class="block text-base font-medium text-neutral-800">What is it for?</label>
                    <textarea id="request-remarks" name="remarks" rows="3" maxlength="1000"
                              placeholder="e.g. Capstone presentation dry run in AVR 2"
                              class="mt-2 w-full rounded-md border border-neutral-300 px-4 py-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">{{ old('remarks') }}</textarea>
                </div>

                <p data-request-preview class="flex items-center gap-2.5 rounded-lg bg-neutral-50 px-4 py-3 text-sm text-neutral-700">
                    <span data-request-preview-dot class="w-2 h-2 rounded-full shrink-0 bg-neutral-400" aria-hidden="true"></span>
                    <span data-request-preview-text>Pick an item from the list</span>
                </p>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-t border-neutral-200 bg-neutral-50">
                <p data-request-hint class="text-sm min-w-0 text-neutral-600"></p>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" data-modal-close="request-modal"
                            class="inline-flex min-h-[44px] items-center justify-center rounded-md border border-neutral-300 bg-white px-5 py-3 text-base font-semibold text-neutral-700 hover:bg-neutral-50">
                        Cancel
                    </button>
                    <button type="submit" data-request-submit
                            class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-md bg-primary-600 px-5 py-3 text-base font-semibold text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:bg-primary-600">
                        <i class="text-base fas fa-paper-plane" aria-hidden="true"></i> Send request
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
