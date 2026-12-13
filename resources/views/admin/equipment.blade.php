@extends('components.default')
@section('title', 'Equipment - CICT Equipment Borrower System')
@section('content')
@include('components.admin.navbar')

@php
    $totalUnits = $equipment->sum('quantity');
    $lendable = $equipment->reject(fn ($item) => $item->isRetired());
    $availableUnits = $lendable->sum('available_quantity');
    $unitsOut = $equipment->sum(fn ($item) => $item->outNow());
    $lowCount = $lendable->filter(fn ($item) => $item->availabilityState()['key'] === 'low')->count();
    $fullyOut = $lendable->filter(fn ($item) => $item->available_quantity <= 0)->count();
    $itemTypesOut = $equipment->filter(fn ($item) => $item->outNow() > 0)->count();
    $retiredCount = $equipment->count() - $lendable->count();
    $replacedCount = $equipment->filter(fn ($item) => $item->isReplaced())->count();
    $loanTypeCounts = $equipment->countBy(fn ($item) => $item->loan_type);
    $loanTypeIcons = [
        \App\Models\Equipment::LOAN_RETURNABLE => 'fa-rotate-left',
        \App\Models\Equipment::LOAN_TIME_LIMITED => 'fa-clock',
        \App\Models\Equipment::LOAN_NON_RETURNABLE => 'fa-box-open',
    ];
@endphp

<div class="min-h-[100dvh] page-bg md:ml-64">

    <a href="#main-content"
       class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-toast focus:rounded-md focus:border focus:border-primary-200 focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-primary-700">
        Skip to content
    </a>

    <x-ui.page-header eyebrow="Equipment" title="Inventory">
        {{ $equipment->count() }} item {{ str('type')->plural($equipment->count()) }} · {{ $totalUnits }} {{ str('unit')->plural($totalUnits) }}
        <x-slot:actions>
            <button type="button" data-modal-open="import-modal"
                    class="inline-flex items-center gap-2 min-h-[44px] px-4 py-3 text-base font-semibold border rounded-md border-neutral-300 bg-white text-neutral-800 hover:bg-neutral-50">
                <i class="text-base fas fa-file-import" aria-hidden="true"></i> Import
            </button>
            <button type="button" data-equipment-add
                    class="inline-flex items-center gap-2 min-h-[44px] px-5 py-3 text-base font-semibold text-white rounded-md bg-primary-600 hover:bg-primary-700">
                <i class="text-base fas fa-plus" aria-hidden="true"></i> Add equipment
            </button>
        </x-slot:actions>
    </x-ui.page-header>

    <main id="main-content" class="p-4 mx-auto space-y-5 sm:p-6 max-w-content">

        <div class="flex justify-end">
            <x-admin.location-filter :locations="$locations" :selected="$locationFilter" />
        </div>

        @if($equipment->isNotEmpty())
            <x-ui.stat-strip :stats="[
                ['label' => 'Units on the shelf', 'value' => $availableUnits, 'unit' => 'of '.$totalUnits, 'sub' => 'Ready to lend right now'],
                ['label' => 'Checked out', 'value' => $unitsOut, 'unit' => $unitsOut === 1 ? 'unit' : 'units', 'sub' => 'Across '.$itemTypesOut.' item '.str('type')->plural($itemTypesOut)],
                ['label' => 'Running low', 'value' => $lowCount, 'unit' => '', 'sub' => 'Under 30% available', 'tone' => $lowCount > 0 ? 'warning' : 'neutral', 'chip' => 'low', 'list' => '#equipment-list'],
                ['label' => 'Fully out', 'value' => $fullyOut, 'unit' => '', 'sub' => 'Nothing left to lend', 'tone' => $fullyOut > 0 ? 'danger' : 'neutral', 'chip' => 'out', 'list' => '#equipment-list'],
            ]" />
        @endif

        <x-ui.panel id="equipment-list" data-list data-active-chip="all">
            @if($equipment->isEmpty())
                <x-ui.empty-state icon="fa-toolbox" :title="$locationFilter ? 'Nothing in this location' : 'No equipment yet'"
                                  :message="$locationFilter ? 'No equipment belongs to this laboratory or office. Choose All locations to see everything.' : 'Add your first item to start tracking what the department lends out.'">
                    <x-slot:action>
                        <button type="button" class="btn-primary" data-equipment-add>
                            <i class="text-base fas fa-plus" aria-hidden="true"></i> Add equipment
                        </button>
                    </x-slot:action>
                </x-ui.empty-state>
            @else
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-b sm:px-5 border-neutral-200">
                    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filter equipment">
                        @php
                            $chips = [
                                'all' => 'All '.$equipment->count(),
                                'lendable' => 'Lendable',
                                'low' => 'Running low',
                                'out' => 'Fully out',
                            ];
                            if ($retiredCount > 0) {
                                $chips['retired'] = 'Retired '.$retiredCount;
                            }
                            if ($replacedCount > 0) {
                                $chips['replaced'] = 'Replaced '.$replacedCount;
                            }
                        @endphp
                        @foreach($chips as $value => $label)
                            <button type="button" data-list-chip="{{ $value }}"
                                    aria-pressed="{{ $value === 'all' ? 'true' : 'false' }}"
                                    class="inline-flex min-h-[36px] items-center rounded-full border px-3.5 py-1.5 text-sm font-semibold transition
                                           {{ $value === 'all' ? 'border-primary-300 bg-primary-50 text-primary-700' : 'border-neutral-300 bg-white text-neutral-700' }}">
                                {{ $label }}
                            </button>
                        @endforeach

                        <span class="hidden w-px h-6 mx-1 sm:block bg-neutral-300" aria-hidden="true"></span>
                        @foreach(\App\Models\Equipment::LOAN_TYPES as $type => $typeLabel)
                            @php
                                $typeCount = $loanTypeCounts->get($type, 0);
                            @endphp
                            <button type="button" data-list-chip="{{ $type }}" aria-pressed="false"
                                    @disabled($typeCount === 0)
                                    class="inline-flex min-h-[36px] items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-sm font-semibold transition border-neutral-300 bg-white text-neutral-700 disabled:cursor-not-allowed disabled:border-neutral-200 disabled:text-neutral-500">
                                <i class="text-xs fas {{ $loanTypeIcons[$type] }}" aria-hidden="true"></i>
                                {{ $typeLabel }} <span class="tabular-nums">{{ $typeCount }}</span>
                            </button>
                        @endforeach
                    </div>
                    <div class="flex items-center gap-2 text-sm text-neutral-600">
                        <label for="equipment-sort" class="shrink-0">Sort</label>
                        <select id="equipment-sort" data-list-sort
                                class="min-h-[40px] rounded-md border border-neutral-300 bg-white px-2.5 py-2 text-sm text-neutral-800 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                            <option value="name">Name A&ndash;Z</option>
                            <option value="available" data-type="number">Least available first</option>
                            <option value="quantity" data-type="number" data-dir="desc">Largest stock first</option>
                        </select>
                    </div>

                    <label class="relative flex-1 min-w-[12rem] max-w-xs">
                        <span class="sr-only">Search equipment</span>
                        <i class="absolute text-sm -translate-y-1/2 pointer-events-none fas fa-search left-4 top-1/2 text-neutral-500" aria-hidden="true"></i>
                        <input type="search" data-list-search autocomplete="off" placeholder="Search equipment"
                               class="w-full min-h-[40px] rounded-md border border-neutral-300 py-2 pl-10 pr-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                    </label>
                </div>

                <div class="hidden gap-4 px-5 py-2.5 text-xs font-semibold uppercase tracking-wider text-neutral-600 bg-neutral-50 border-b border-neutral-200 md:grid md:grid-cols-[minmax(0,2.2fr)_minmax(0,1.4fr)_9rem_15rem]">
                    <div>Equipment</div>
                    <div class="text-right">Availability</div>
                    <div>Status</div>
                    <div class="text-right">Actions</div>
                </div>

                <div data-list-rows class="divide-y divide-neutral-200">
                    @foreach ($equipment as $item)
                        @php
                            $state = $item->availabilityState();
                            $out = $item->outNow();
                            $references = $item->referencesCount();
                            $percent = $item->quantity > 0 ? round(($item->available_quantity / $item->quantity) * 100) : 0;
                            $barTone = [
                                'out' => 'bg-danger-500', 'low' => 'bg-warning-500',
                                'partial' => 'bg-primary-500', 'all-in' => 'bg-success-500',
                                'retired' => 'bg-neutral-300',
                            ][$state['key']];
                            $chipKeys = collect([$state['key'], $item->loan_type]);
                            if (! $item->isRetired()) {
                                if ($item->available_quantity > 0) { $chipKeys->push('lendable'); }
                            }
                            if ($item->isReplaced()) { $chipKeys->push('replaced'); }
                            $blocked = $out > 0
                                ? "Can't delete — ".$out.' '.str('unit')->plural($out).' '.($out === 1 ? 'is' : 'are').' still out'
                                : ($references > 0
                                    ? "Can't delete — ".$references.' '.str('record')->plural($references).' reference this item'
                                    : '');
                        @endphp
                        <div id="equipment-{{ $item->id }}" data-list-row data-chip="{{ $chipKeys->implode(' ') }}"
                             data-search="{{ strtolower($item->equipment_name.' '.$item->brandModel().' '.$item->description.' '.$item->loanTypeLabel().' '.implode(' ', $item->serialList()).' '.implode(' ', $item->propertyList()).' '.$item->location?->name) }}"
                             data-sort-name="{{ $item->equipment_name }}"
                             data-sort-available="{{ $item->available_quantity }}"
                             data-sort-quantity="{{ $item->quantity }}"
                             class="grid gap-3 px-4 py-4 sm:px-5 md:grid-cols-[minmax(0,2.2fr)_minmax(0,1.4fr)_9rem_15rem] md:items-center md:gap-4 hover:bg-neutral-50">

                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                                    <p class="text-base font-semibold text-neutral-900">{{ $item->equipment_name }}</p>
                                    <x-ui.badge variant="neutral" data-loan-type="{{ $item->loan_type }}" class="!px-2 !py-0.5">
                                        <x-slot:status>
                                            <i class="text-xs fas {{ $loanTypeIcons[$item->loan_type] ?? 'fa-rotate-left' }}" aria-hidden="true"></i>
                                            {{ $item->loanTypeLabel() }}
                                        </x-slot:status>
                                    </x-ui.badge>
                                    <x-admin.location-tag :location="$item->location" />
                                </div>
                                @if($item->brandModel())
                                    <p data-brand-model class="mt-0.5 text-sm font-medium text-neutral-700">{{ $item->brandModel() }}</p>
                                @endif
                                @if($item->replaced_by_id || $item->replaces)
                                    <p class="mt-0.5 flex flex-wrap gap-x-3"><x-admin.replacement-links :item="$item" /></p>
                                @endif
                                <p class="mt-0.5 text-sm text-neutral-600 text-pretty">{{ $item->description ?: 'No description yet' }}</p>
                            </div>

                            <div class="min-w-0">
                                <p class="text-sm text-right text-neutral-700 tabular-nums">
                                    <span class="font-semibold">{{ $item->available_quantity }}</span> of {{ $item->quantity }} <span data-unit>{{ $item->unit }}</span> available
                                    @if($out > 0)
                                        <span class="text-neutral-600">· {{ $out }} out</span>
                                    @endif
                                </p>
                                <div class="h-1.5 mt-2 overflow-hidden rounded-full bg-neutral-200" role="presentation">
                                    <div class="h-full rounded-full {{ $barTone }}" style="width: {{ max($percent, 0) }}%"></div>
                                </div>
                            </div>

                            <div>
                                <x-ui.status :label="$state['label']" :tone="$state['tone']" />
                            </div>

                            <div class="flex items-center gap-2 md:justify-end">
                                @php
                                    $serials = $item->serialList();
                                    $properties = $item->propertyList();
                                    $detailRows = [
                                        'Category' => $item->category,
                                        'Borrow type' => $item->loanTypeLabel(),
                                        'Stock' => $item->available_quantity.' of '.$item->quantity.' '.$item->unit.' available'.($out > 0 ? ' · '.$out.' out' : ''),
                                        'Status' => $state['label'],
                                        'Description' => $item->description,
                                        'Brand' => $item->brand,
                                        'Model' => $item->model,
                                        'Serial no(s).' => $serials,
                                        'Property no(s).' => $properties,
                                        'Specifications' => $item->specifications,
                                        'Date acquired' => $item->date_acquired?->format('M j, Y'),
                                        'Cost' => $item->acquisition_cost !== null ? '₱'.number_format((float) $item->acquisition_cost, 2) : null,
                                        'Extra notes' => $item->notes,
                                    ];
                                @endphp
                                <button type="button"
                                        class="grid w-10 h-10 border rounded-md place-items-center border-neutral-300 bg-white text-neutral-700 hover:border-primary-300 hover:text-primary-700"
                                        title="Details for {{ $item->equipment_name }}" aria-label="Details for {{ $item->equipment_name }}"
                                        data-equipment-details-open
                                        data-name="{{ $item->equipment_name }}"
                                        data-subtitle="{{ $item->brandModel() }}">
                                    <i class="text-base fas fa-circle-info" aria-hidden="true"></i>
                                </button>
                                <template data-equipment-details>
                                    @if($item->replaced_by_id || $item->replaces)
                                        <p class="flex flex-wrap pb-3 mb-3 border-b gap-x-3 border-neutral-200">
                                            <x-admin.replacement-links :item="$item" />
                                            @if($item->replacement_reason)
                                                <span class="w-full text-sm text-neutral-600">Reason: {{ $item->replacement_reason }}</span>
                                            @endif
                                        </p>
                                    @endif
                                    <dl class="grid gap-x-4 gap-y-1 sm:gap-y-3 sm:grid-cols-[9rem_minmax(0,1fr)]">
                                        @foreach($detailRows as $label => $value)
                                            <dt class="pt-2 text-sm font-semibold text-neutral-600 sm:pt-0">{{ $label }}</dt>
                                            <dd class="min-w-0 text-base break-words text-neutral-900">
                                                @if(is_array($value))
                                                    @if($value)
                                                        <ul class="font-mono text-sm space-y-0.5">
                                                            @foreach($value as $line)
                                                                <li>{{ $line }}</li>
                                                            @endforeach
                                                        </ul>
                                                        @if($label === 'Serial no(s).' && count($value) > $item->quantity)
                                                            <p class="mt-1 text-sm font-medium text-warning-700">{{ count($value) }} serial numbers for {{ $item->quantity }} {{ str('unit')->plural($item->quantity) }}.</p>
                                                        @endif
                                                    @else
                                                        <span class="text-neutral-500">—</span>
                                                    @endif
                                                @elseif(filled($value))
                                                    <span class="whitespace-pre-line">{{ $value }}</span>
                                                @else
                                                    <span class="text-neutral-500">—</span>
                                                @endif
                                            </dd>
                                        @endforeach
                                    </dl>
                                </template>

                                <button type="button"
                                        class="grid w-10 h-10 border rounded-md place-items-center border-neutral-300 bg-white text-neutral-700 hover:border-primary-300 hover:text-primary-700"
                                        title="Edit {{ $item->equipment_name }}" aria-label="Edit {{ $item->equipment_name }}"
                                        data-equipment-edit
                                        data-id="{{ $item->id }}"
                                        data-name="{{ $item->equipment_name }}"
                                        data-description="{{ $item->description }}"
                                        data-category="{{ $item->category }}"
                                        data-loan-type="{{ $item->loan_type }}"
                                        data-quantity="{{ $item->quantity }}"
                                        data-unit="{{ $item->unit }}"
                                        data-brand="{{ $item->brand }}"
                                        data-model="{{ $item->model }}"
                                        data-serials="{{ $item->serial_numbers }}"
                                        data-properties="{{ $item->property_numbers }}"
                                        data-specifications="{{ $item->specifications }}"
                                        data-date-acquired="{{ $item->date_acquired?->toDateString() }}"
                                        data-cost="{{ $item->acquisition_cost }}"
                                        data-notes="{{ $item->notes }}"
                                        data-threshold="{{ $item->low_balance_threshold }}"
                                        data-location-id="{{ $item->location_id }}"
                                        data-location-name="{{ $item->location->name ?? '' }}"
                                        data-movable="{{ max(0, $item->quantity - $out - $item->issuedNow()) }}"
                                        data-retired="{{ $item->isRetired() ? '1' : '0' }}"
                                        data-history="{{ (int) $item->borrow_transactions_count > 0 ? '1' : '0' }}"
                                        data-out="{{ $out }}">
                                    <i class="text-base fas fa-pen" aria-hidden="true"></i>
                                </button>

                                <button type="button"
                                        class="grid w-10 h-10 border rounded-md place-items-center border-neutral-300 bg-white text-neutral-700 hover:border-primary-300 hover:text-primary-700 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:border-neutral-300 disabled:hover:text-neutral-700"
                                        title="{{ $item->isRetired() ? $state['label'].' — nothing to replace' : 'Replace '.$item->equipment_name }}"
                                        aria-label="Replace {{ $item->equipment_name }}"
                                        @disabled($item->isRetired())
                                        data-replace-open data-item-id="{{ $item->id }}"
                                        data-replace="{{ json_encode($item->replaceDialogData()) }}">
                                    <i class="text-base fas fa-arrow-right-arrow-left" aria-hidden="true"></i>
                                </button>

                                <button type="button"
                                        class="grid w-10 h-10 border rounded-md place-items-center border-neutral-300 bg-white text-neutral-700 hover:border-primary-300 hover:text-primary-700 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:border-neutral-300 disabled:hover:text-neutral-700"
                                        title="{{ $item->isRetired() ? 'Retired — restore it before logging maintenance or a repair' : 'Log maintenance / repair for '.$item->equipment_name }}"
                                        aria-label="Log maintenance / repair for {{ $item->equipment_name }}"
                                        @disabled($item->isRetired())
                                        data-maintenance-open
                                        data-name="{{ $item->equipment_name }}"
                                        data-url="{{ route('admin.equipment.maintenance', $item->id) }}">
                                    <i class="text-base fas fa-screwdriver-wrench" aria-hidden="true"></i>
                                </button>

                                <button type="button"
                                        class="grid w-10 h-10 border rounded-md place-items-center border-neutral-300 bg-white text-neutral-600 hover:border-danger-300 hover:bg-danger-50 hover:text-danger-700 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:border-neutral-300 disabled:hover:bg-white disabled:hover:text-neutral-600"
                                        title="{{ $item->isClosed() ? 'Closed at zero balance — add stock from Add equipment to reopen it' : ($item->isReplaced() ? 'Replaced — the new record carries on' : 'Remove '.$item->equipment_name) }}" aria-label="Remove {{ $item->equipment_name }}"
                                        @disabled($item->isClosed() || $item->isReplaced())
                                        data-remove-trigger data-dialog="remove-dialog"
                                        data-title="{{ $item->isRetired() ? 'Restore '.$item->equipment_name.'?' : 'Remove '.$item->equipment_name.'?' }}"
                                        data-body="{{ $item->isRetired()
                                            ? 'This item is retired: it keeps its history but cannot be lent out. Restoring puts it back on the shelf.'
                                            : ($out > 0
                                                ? 'Units of this item are still with borrowers. Retire it and it stops being lendable, but the outstanding borrowed units stay tracked until they come back.'
                                                : 'Retiring keeps every past borrow and return in the logs — the item simply stops appearing as lendable. Deleting erases it from those records too.') }}"
                                        data-fact-a="{{ $item->quantity }}"
                                        data-fact-b="{{ $out }}" data-fact-b-alert="{{ $out > 0 ? '1' : '0' }}"
                                        data-fact-c="{{ $references }}"
                                        data-blocked="{{ $blocked }}"
                                        data-delete-url="{{ route('admin.equipment.destroy', $item->id) }}"
                                        data-safe-url="{{ $item->isRetired() ? route('admin.equipment.restore', $item->id) : route('admin.equipment.retire', $item->id) }}"
                                        data-safe-label="{{ $item->isRetired() ? 'Restore item' : 'Retire item' }}"
                                        data-safe-icon="{{ $item->isRetired() ? 'fa-rotate-left' : 'fa-box-archive' }}">
                                    <i class="text-base fas {{ $item->isRetired() ? 'fa-rotate-left' : 'fa-trash' }}" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>

                <p data-list-empty hidden class="px-5 py-12 text-base text-center text-neutral-600">
                    No equipment matches that filter.
                </p>

                <div class="px-5 py-3 text-sm border-t text-neutral-600 border-neutral-200">
                    <span data-list-count data-total="{{ $equipment->count() }}" data-noun="items"></span>
                </div>
            @endif
        </x-ui.panel>
    </main>
</div>

@include('components.admin.equipment.form-modal')
@include('components.admin.equipment.maintenance-modal')
@include('components.admin.equipment.transfer-modal')
@include('components.admin.equipment.replace-modal')
@include('components.admin.equipment.import-modal')
@include('components.admin.equipment.details-modal')

<x-ui.remove-dialog
    id="remove-dialog"
    safe-label="Retire item"
    safe-icon="fa-box-archive"
    cancel-label="Keep item"
    :facts="['Units owned', 'Out with borrowers', 'Borrows and requests referencing it']" />

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('equipment-modal');
    if (!modal) return;

    const form = document.getElementById('equipment-form');
    const idField = document.getElementById('equipment-id');
    const nameField = document.getElementById('equipment-name');
    const descField = document.getElementById('equipment-description');
    const categoryField = document.getElementById('equipment-category');
    const qtyField = document.getElementById('equipment-quantity');
    const unitField = document.getElementById('equipment-unit');
    const unitError = modal.querySelector('[data-error-for="equipment-unit"]');
    const submit = modal.querySelector('[data-equipment-submit]');
    const hint = modal.querySelector('[data-equipment-hint]');
    const previewText = modal.querySelector('[data-equipment-preview-text]');
    const previewDot = modal.querySelector('[data-equipment-preview-dot]');
    const nameError = modal.querySelector('[data-error-for="equipment-name"]');
    const loanTypeOptions = modal.querySelectorAll('[data-loan-type-option]');
    const loanTypeLocked = modal.querySelector('[data-loan-type-locked]');
    const serialField = document.getElementById('equipment-serials');
    const serialWarning = modal.querySelector('[data-serial-warning]');
    const notesPanel = modal.querySelector('[data-notes-panel]');
    const detailFields = {
        brand: document.getElementById('equipment-brand'),
        model: document.getElementById('equipment-model'),
        serials: serialField,
        properties: document.getElementById('equipment-properties'),
        specifications: document.getElementById('equipment-specifications'),
        dateAcquired: document.getElementById('equipment-date-acquired'),
        cost: document.getElementById('equipment-cost'),
        notes: document.getElementById('equipment-notes'),
        threshold: document.getElementById('equipment-low-balance'),
    };

    const locationPick = modal.querySelector('[data-location-pick]');
    const locationFixed = modal.querySelector('[data-location-fixed]');
    const locationSelect = document.getElementById('equipment-location');
    const locationCurrent = modal.querySelector('[data-location-current]');
    let current = null;

    const matchPanel = modal.querySelector('[data-match-panel]');
    const matchId = modal.querySelector('[data-match-id]');
    const matchReasonWrap = modal.querySelector('[data-match-reason]');
    const matchReason = document.getElementById('equipment-separate-reason');
    const matchSeparateSubmit = modal.querySelector('[data-match-separate-submit]');
    const matchRestock = modal.querySelector('[data-match-restock]');
    const MATCH = @json(session('equipment_match'));
    const OLD = @json(session('equipment_match') ? session()->getOldInput() : null);

    function showMatch(match) {
        modal.querySelector('[data-match-text]').textContent = match.name
            + (match.brand_model ? ' · ' + match.brand_model : '') + ' in ' + (match.location || 'this location')
            + ' — balance ' + match.balance + ' of ' + match.quantity + ' ' + match.unit
            + (match.closed ? '. It is closed at zero balance; adding stock reopens it.' : '.');
        matchId.value = match.id;
        matchId.disabled = false;
        matchPanel.hidden = false;
        submit.style.display = 'none';
        syncMatch();
    }

    function hideMatch() {
        matchPanel.hidden = true;
        matchId.disabled = true;
        matchReasonWrap.hidden = true;
        matchReason.disabled = true;
        matchReason.value = '';
        submit.style.display = '';
    }

    function syncMatch() {
        const qty = parseInt(qtyField.value, 10);
        modal.querySelector('[data-match-qty]').textContent = isNaN(qty) ? '' : qty;
        matchRestock.disabled = isNaN(qty) || qty < 1;
        matchSeparateSubmit.disabled = matchReason.value.trim().length < 5;
    }

    const ADD_URL = @json(route('admin.equipment.store'));
    const UPDATE_URL = @json(route('admin.equipment.update'));
    const DEFAULT_UNIT = @json(\App\Models\Equipment::DEFAULT_UNIT);

    let unitsOut = 0;
    let editing = false;

    function sync() {
        const name = nameField.value.trim();
        const qty = parseInt(qtyField.value, 10);
        const nameOk = name.length > 1;
        const qtyOk = !isNaN(qty) && qty >= (editing ? 0 : 1);
        const tooFew = editing && qtyOk && qty < unitsOut;
        const unitOk = unitField.value.trim().length > 0;

        unitError.hidden = unitOk;
        unitError.textContent = 'Say what the quantity is counted in — pc, set, box.';

        const serials = serialField.value.split(/\r?\n/).filter(function (line) { return line.trim() !== ''; }).length;
        serialWarning.hidden = !(qtyOk && serials > qty);
        serialWarning.textContent = serials + ' serial numbers for ' + qty + ' ' + (qty === 1 ? 'unit' : 'units')
            + ' — you can still save, but check the list.';

        nameError.hidden = nameOk || name.length === 0;
        nameError.textContent = 'Give the item a name of at least two characters.';

        if (tooFew) {
            previewText.textContent = unitsOut + ' ' + (unitsOut === 1 ? 'unit is' : 'units are')
                + ' currently borrowed — the total cannot go below that.';
            previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-danger-600';
        } else if (!qtyOk) {
            previewText.textContent = 'Enter how many units the department owns.';
            previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-neutral-400';
        } else if (editing) {
            previewText.textContent = unitsOut + ' borrowed · will read '
                + (qty - unitsOut) + ' of ' + qty + ' available';
            previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-success-600';
        } else {
            previewText.textContent = 'Will be listed as ' + qty + ' of ' + qty + ' available';
            previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-success-600';
        }

        const locationOk = editing || locationSelect.value !== '';
        const ok = nameOk && qtyOk && !tooFew && unitOk && locationOk;
        submit.disabled = !ok;
        hint.textContent = !nameOk ? 'Name required'
            : tooFew ? 'Check the units back in first'
            : !qtyOk ? 'Enter a unit count'
            : !unitOk ? 'Unit required'
            : !locationOk ? 'Choose a laboratory or office'
            : editing ? 'Saves immediately' : 'Appears in the list at once';
        hint.classList.toggle('text-danger-700', !ok);
        hint.classList.toggle('text-neutral-600', ok);
    }

    function open(data) {
        editing = !!(data && data.id);
        hideMatch();
        correctionPanel.hidden = true;
        correctionFlag.disabled = true;
        current = editing ? data : null;
        locationPick.hidden = editing;
        locationFixed.hidden = !editing;
        locationSelect.disabled = editing;
        locationSelect.value = editing ? '' : (locationSelect.dataset.default || '');
        locationCurrent.textContent = editing ? (data.locationName || '—') : '';
        modal.querySelector('[data-transfer-from-edit]').disabled = editing && data.retired === '1';
        unitsOut = parseInt((data && data.out) || '0', 10) || 0;

        form.action = editing ? UPDATE_URL : ADD_URL;
        idField.value = editing ? data.id : '';
        nameField.value = editing ? data.name : '';
        descField.value = editing ? (data.description || '') : '';
        categoryField.value = editing ? (data.category || '') : '';
        qtyField.value = editing ? data.quantity : 1;
        unitField.value = editing ? (data.unit || DEFAULT_UNIT) : DEFAULT_UNIT;
        qtyField.min = editing ? Math.max(unitsOut, 0) : 1;
        Object.keys(detailFields).forEach(function (key) {
            detailFields[key].value = editing ? (data[key] || '') : '';
        });
        notesPanel.open = detailFields.notes.value.trim() !== '';

        const currentType = (editing && data.loanType) || 'returnable';
        const typeLocked = editing && unitsOut > 0;
        loanTypeOptions.forEach(function (option) {
            option.checked = option.value === currentType;
            option.disabled = typeLocked && option.value !== currentType;
        });
        loanTypeLocked.hidden = !typeLocked;
        loanTypeLocked.textContent = typeLocked
            ? unitsOut + ' ' + (unitsOut === 1 ? 'unit is' : 'units are')
                + ' currently borrowed, so the borrow type is locked until ' + (unitsOut === 1 ? 'it is' : 'they are') + ' checked in.'
            : '';

        modal.querySelector('[data-equipment-title]').textContent = editing ? 'Edit equipment' : 'Add equipment';
        modal.querySelector('[data-equipment-subtitle]').textContent = editing
            ? 'Availability is tracked from borrowed units — adjust the total only when units are added, retired or lost.'
            : 'New items start fully available. Availability updates itself as things are lent out.';
        modal.querySelector('[data-quantity-label]').textContent = editing ? 'Total units owned' : 'Units to add';
        modal.querySelector('[data-equipment-submit-label]').textContent = editing ? 'Save changes' : 'Add to inventory';

        sync();
        window.appUI.openModal('equipment-modal');
    }

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-equipment-add]')) { open(null); return; }

        const edit = event.target.closest('[data-equipment-edit]');
        if (edit) { open(edit.dataset); return; }

        if (event.target.closest('[data-transfer-from-edit]') && current) {
            window.appUI.closeModal('equipment-modal');
            openTransfer(current);
            return;
        }

        const step = event.target.closest('[data-step]');
        if (step && modal.contains(step)) {
            const floor = parseInt(qtyField.min, 10) || 0;
            const next = (parseInt(qtyField.value, 10) || 0) + parseInt(step.dataset.step, 10);
            qtyField.value = Math.max(floor, next);
            sync();
        }
    });

    locationSelect.addEventListener('change', sync);

    const correctionPanel = modal.querySelector('[data-correction-panel]');
    const correctionFlag = modal.querySelector('[data-correction-flag]');
    const lines = (text) => (text || '').split(/\r?\n/).map(function (line) { return line.trim(); }).filter(Boolean).join('\n');

    function identityChanged() {
        return detailFields.brand.value.trim() !== (current.brand || '')
            || detailFields.model.value.trim() !== (current.model || '')
            || lines(detailFields.serials.value) !== lines(current.serials);
    }

    form.addEventListener('submit', function (event) {
        if (!editing || !current || current.history !== '1' || !correctionFlag.disabled || !identityChanged()) return;
        event.preventDefault();
        correctionPanel.hidden = false;
        correctionPanel.scrollIntoView({ block: 'nearest' });
    });
    modal.querySelector('[data-correction-confirm]').addEventListener('click', function () {
        correctionFlag.disabled = false;
        form.requestSubmit();
    });
    modal.querySelector('[data-correction-replace]').addEventListener('click', function () {
        const source = document.querySelector('[data-replace-open][data-item-id="' + current.id + '"]');
        if (!source) return;
        const data = JSON.parse(source.dataset.replace);
        data.brand = detailFields.brand.value.trim();
        data.model = detailFields.model.value.trim();
        data.serial_numbers = detailFields.serials.value;
        window.appUI.closeModal('equipment-modal');
        window.openReplaceModal(data);
    });

    // Changing what identifies the item means the server has to look for a match again.
    [nameField, detailFields.brand, detailFields.model, locationSelect].forEach(function (field) {
        field.addEventListener('input', function () { if (!matchPanel.hidden) hideMatch(); });
        field.addEventListener('change', function () { if (!matchPanel.hidden) hideMatch(); });
    });
    qtyField.addEventListener('input', syncMatch);
    matchReason.addEventListener('input', syncMatch);
    modal.querySelector('[data-match-separate]').addEventListener('click', function () {
        matchReasonWrap.hidden = false;
        matchReason.disabled = false;
        matchReason.focus();
        syncMatch();
    });

    const transferModal = document.getElementById('transfer-modal');
    const transferForm = document.getElementById('transfer-form');
    const transferLocation = document.getElementById('transfer-location');
    const transferQty = document.getElementById('transfer-quantity');
    const transferReason = document.getElementById('transfer-reason');
    const TRANSFER_URL = @json(route('admin.equipment.transfer', '__ID__'));
    let transferring = null;

    function openTransfer(data) {
        transferring = {
            quantity: parseInt(data.quantity, 10) || 0,
            movable: parseInt(data.movable, 10) || 0,
            unit: data.unit || DEFAULT_UNIT,
            from: data.locationName || 'its current location',
        };
        transferForm.action = TRANSFER_URL.replace('__ID__', data.id);
        transferModal.querySelector('[data-transfer-item]').textContent = data.name;
        transferModal.querySelector('[data-transfer-from]').textContent = transferring.from;
        transferModal.querySelector('[data-transfer-unit]').textContent = '(' + transferring.unit + ')';
        Array.from(transferLocation.options).forEach(function (option) {
            option.disabled = option.value !== '' && option.value === data.locationId;
        });
        transferLocation.value = '';
        transferQty.max = transferring.movable;
        transferQty.value = transferring.movable;
        transferReason.value = '';

        const held = transferring.quantity - transferring.movable;
        transferModal.querySelector('[data-transfer-limit]').textContent = held > 0
            ? transferring.movable + ' of ' + transferring.quantity + ' can move now; ' + held + ' ' + (held === 1 ? 'is' : 'are')
                + ' out or issued and stay' + (held === 1 ? 's' : '') + ' here.'
            : 'All ' + transferring.quantity + ' can move.';
        syncTransfer();
        window.appUI.openModal('transfer-modal');
    }

    function syncTransfer() {
        if (!transferring) return;
        const qty = parseInt(transferQty.value, 10);
        const qtyOk = !isNaN(qty) && qty >= 1 && qty <= transferring.movable;
        const target = transferLocation.selectedOptions[0];
        const locationOk = transferLocation.value !== '';
        const reasonOk = transferReason.value.trim().length >= 5;
        const preview = transferModal.querySelector('[data-transfer-preview]');
        const dot = transferModal.querySelector('[data-transfer-dot]');

        if (transferring.movable === 0) {
            preview.textContent = 'Nothing can move: every unit is out or issued.';
        } else if (!qtyOk) {
            preview.textContent = 'Move between 1 and ' + transferring.movable + ' ' + transferring.unit + '.';
        } else if (!locationOk) {
            preview.textContent = 'Choose where the units are going';
        } else if (qty === transferring.quantity) {
            preview.textContent = 'The whole record moves to ' + target.textContent.trim() + '.';
        } else {
            preview.textContent = qty + ' ' + transferring.unit + ' go to ' + target.textContent.trim() + '; '
                + (transferring.quantity - qty) + (transferring.quantity - qty === 1 ? ' stays in ' : ' stay in ') + transferring.from + '.';
        }
        const ok = qtyOk && locationOk && reasonOk;
        dot.className = 'w-2 h-2 rounded-full shrink-0 ' + (ok ? 'bg-success-600' : (qtyOk ? 'bg-neutral-400' : 'bg-danger-600'));
        transferModal.querySelector('[data-transfer-submit]').disabled = !ok;
    }

    [transferLocation, transferQty, transferReason].forEach(function (field) {
        field.addEventListener('input', syncTransfer);
        field.addEventListener('change', syncTransfer);
    });

    [nameField, qtyField, unitField, serialField].forEach(function (field) {
        field.addEventListener('input', sync);
    });

    sync();

    if (MATCH && OLD) {
        open(null);
        nameField.value = OLD.equipment_name || '';
        categoryField.value = OLD.category || '';
        descField.value = OLD.description || '';
        qtyField.value = OLD.quantity || 1;
        unitField.value = OLD.unit || DEFAULT_UNIT;
        locationSelect.value = OLD.location_id || locationSelect.value;
        loanTypeOptions.forEach(function (option) { option.checked = option.value === (OLD.loan_type || 'returnable'); });
        const oldKeys = { brand: 'brand', model: 'model', serials: 'serial_numbers', properties: 'property_numbers',
            specifications: 'specifications', dateAcquired: 'date_acquired', cost: 'acquisition_cost', notes: 'notes', threshold: 'low_balance_threshold' };
        Object.keys(oldKeys).forEach(function (key) { detailFields[key].value = OLD[oldKeys[key]] || ''; });
        notesPanel.open = detailFields.notes.value.trim() !== '';
        sync();
        showMatch(MATCH);
        if (OLD.match_action === 'separate') {
            modal.querySelector('[data-match-separate]').click();
            matchReason.value = OLD.separate_reason || '';
            syncMatch();
        }
    }
});

document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('equipment-details-modal');
    if (!modal) return;

    const title = modal.querySelector('[data-details-title]');
    const subtitle = modal.querySelector('[data-details-subtitle]');
    const body = modal.querySelector('[data-details-body]');

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-equipment-details-open]');
        if (!trigger) return;

        const template = trigger.parentElement.querySelector('template[data-equipment-details]');
        const rowReplace = trigger.parentElement.querySelector('[data-replace-open]');
        const detailsReplace = modal.querySelector('[data-replace-open]');
        detailsReplace.dataset.replace = rowReplace ? rowReplace.dataset.replace : '';
        detailsReplace.disabled = !rowReplace || rowReplace.disabled;
        title.textContent = trigger.dataset.name;
        subtitle.textContent = trigger.dataset.subtitle || '';
        subtitle.hidden = !trigger.dataset.subtitle;
        body.replaceChildren(template.content.cloneNode(true));
        window.appUI.openModal('equipment-details-modal');
    });
});

document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('maintenance-modal');
    const form = document.getElementById('maintenance-form');
    if (!modal || !form) return;

    const itemName = modal.querySelector('[data-maintenance-item]');
    const dateField = document.getElementById('maintenance-date');
    const today = dateField.max;

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-maintenance-open]');
        if (!trigger || trigger.disabled) return;

        form.reset();
        form.action = trigger.dataset.url;
        itemName.textContent = trigger.dataset.name;
        dateField.value = today;
        window.appUI.openModal('maintenance-modal');
    });
});
</script>
@endsection
