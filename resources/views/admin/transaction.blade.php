@extends('components.default')
@section('title', 'Borrow Transactions - CICT Equipment Borrower System')
@section('content')
@include('components.admin.navbar')

@php
    $live = $transactions->reject(fn ($tx) => $tx->isVoided());
    $open = $live->filter(fn ($tx) => $tx->isOut());
    $overdue = $open->filter(fn ($tx) => $tx->isOverdue());
    $returned = $live->filter(fn ($tx) => $tx->isReturned());
    $issued = $live->filter(fn ($tx) => $tx->isIssued());
    $voided = $transactions->filter(fn ($tx) => $tx->isVoided());
    $unitsOut = $open->sum('quantity');
    $dueToday = $open->filter(fn ($tx) => $tx->daysUntilDue() === 0)->count();
    $worstOverdue = $overdue->sortBy(fn ($tx) => $tx->dueAt()?->timestamp)->first();
@endphp

<div class="min-h-[100dvh] page-bg md:ml-64">

    <a href="#main-content"
       class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-toast focus:rounded-md focus:border focus:border-primary-200 focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-primary-700">
        Skip to content
    </a>

    <x-ui.page-header eyebrow="Circulation" title="Borrow Transactions">
        {{ $unitsOut }} {{ str('unit')->plural($unitsOut) }} out · {{ $overdue->count() }} overdue
        <x-slot:actions>
            <button type="button" data-modal-open="new-loan-modal"
                    class="inline-flex items-center gap-2 min-h-[44px] px-5 py-3 text-base font-semibold text-white rounded-md bg-primary-600 hover:bg-primary-700">
                <i class="text-base fas fa-plus" aria-hidden="true"></i> New transaction
            </button>
        </x-slot:actions>
    </x-ui.page-header>

    <main id="main-content" class="p-4 mx-auto space-y-5 sm:p-6 max-w-content">

        <div class="flex justify-end">
            <x-admin.location-filter :locations="$locations" :selected="$locationFilter" />
        </div>

        @if($transactions->isNotEmpty())
            <x-ui.stat-strip :stats="[
                ['label' => 'Equipment currently released', 'value' => $unitsOut, 'unit' => 'across '.$open->count().' '.str('borrow')->plural($open->count()), 'sub' => $open->isEmpty() ? 'Everything is on the shelf' : 'Tracked until each comes back'],
                ['label' => 'Overdue', 'value' => $overdue->count(), 'unit' => '', 'sub' => $overdue->isEmpty() ? 'Nothing past its due date' : 'Longest: '.$worstOverdue->timingLabel(), 'tone' => $overdue->isEmpty() ? 'neutral' : 'danger'],
                ['label' => 'Due back today', 'value' => $dueToday, 'unit' => '', 'sub' => $dueToday > 0 ? 'Reminders go out at 08:00' : 'Nothing due today', 'tone' => $dueToday > 0 ? 'warning' : 'neutral'],
                ['label' => 'Returned', 'value' => $returned->count(), 'unit' => str('borrow')->plural($returned->count()), 'sub' => 'Logged in Return Logs', 'tone' => 'success', 'url' => route('admin.logs')],
            ]" />
        @endif

        @php
            $defaultChip = $open->isNotEmpty() ? 'active' : 'all';
        @endphp
        <x-ui.panel data-list data-active-chip="{{ $defaultChip }}">
            @if($transactions->isEmpty())
                <x-ui.empty-state icon="fa-right-left" title="No borrows yet"
                                  message="Approving a request creates one automatically, or record a handover by hand.">
                    <x-slot:action>
                        <button type="button" class="btn-primary" data-modal-open="new-loan-modal">
                            <i class="text-base fas fa-plus" aria-hidden="true"></i> New borrow
                        </button>
                    </x-slot:action>
                </x-ui.empty-state>
            @else
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-b sm:px-5 border-neutral-200">
                    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filter borrows">
                        @php
                            $chips = [
                                'active' => 'Active '.$open->count(),
                                'overdue' => 'Overdue '.$overdue->count(),
                                'returned' => 'Returned '.$returned->count(),
                            ];
                            if ($issued->isNotEmpty()) {
                                $chips['issued'] = 'Issued '.$issued->count();
                            }
                            $chips['all'] = 'All '.$transactions->count();
                            if ($voided->isNotEmpty()) {
                                $chips['void'] = 'Void '.$voided->count();
                            }
                        @endphp
                        @foreach($chips as $value => $label)
                            <button type="button" data-list-chip="{{ $value }}"
                                    aria-pressed="{{ $value === $defaultChip ? 'true' : 'false' }}"
                                    class="inline-flex min-h-[36px] items-center rounded-full border px-3.5 py-1.5 text-sm font-semibold transition
                                           {{ $value === $defaultChip ? 'border-primary-300 bg-primary-50 text-primary-700' : 'border-neutral-300 bg-white text-neutral-700' }}">
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                    <div class="flex items-center gap-2 text-sm text-neutral-600">
                        <label for="loan-sort" class="shrink-0">Sort</label>
                        <select id="loan-sort" data-list-sort
                                class="min-h-[40px] rounded-md border border-neutral-300 bg-white px-2.5 py-2 text-sm text-neutral-800 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                            <option value="urgency">Most urgent first</option>
                            <option value="due" data-type="number">Due date</option>
                            <option value="borrowed" data-type="number" data-dir="desc">Recently borrowed</option>
                            <option value="person">Borrower A&ndash;Z</option>
                        </select>
                    </div>

                    <label class="relative flex-1 min-w-[12rem] max-w-xs">
                        <span class="sr-only">Search borrows</span>
                        <i class="absolute text-sm -translate-y-1/2 pointer-events-none fas fa-search left-4 top-1/2 text-neutral-500" aria-hidden="true"></i>
                        <input type="search" data-list-search autocomplete="off" placeholder="Search person or item"
                               class="w-full min-h-[40px] rounded-md border border-neutral-300 py-2 pl-10 pr-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                    </label>
                </div>

                <div class="hidden gap-4 px-5 py-2.5 text-xs font-semibold uppercase tracking-wider text-neutral-600 bg-neutral-50 border-b border-neutral-200 md:grid md:grid-cols-[minmax(0,2fr)_minmax(0,1.3fr)_8rem_10rem]">
                    <div>Borrow</div>
                    <div>Dates</div>
                    <div>Status</div>
                    <div class="text-right">Actions</div>
                </div>

                <div data-list-rows class="divide-y divide-neutral-200">
                    @php
                        $transactionGroups = $transactions->groupBy(fn ($tx) => $tx->batch_code ?: 'single-'.$tx->id);
                        $rowRank = fn ($tx) => $tx->isVoided() ? 4
                            : (($tx->isReturned() || $tx->isIssued()) ? 3
                            : ($tx->isOverdue() ? 0
                            : (($tx->daysUntilDue() !== null && $tx->daysUntilDue() <= 1) ? 1 : 2)));
                        $rowUrgency = fn ($tx) => $rowRank($tx).str_pad((string) ($tx->dueAt()?->timestamp ?? 9999999999), 10, '0', STR_PAD_LEFT);
                        $rowChips = fn ($tx) => match ($tx->derivedStatus()) {
                            'Overdue' => 'all active overdue',
                            'Out' => 'all active',
                            'Returned' => 'all returned',
                            'Issued' => 'all issued',
                            default => 'all void',
                        };
                    @endphp
                    @foreach ($transactionGroups as $groupKey => $group)
                        @if($group->count() === 1)
                            @include('admin.transaction._row', ['tx' => $group->first()])
                        @else
                            @php
                                $lead = $group->sortBy($rowUrgency)->first();
                                $openRows = $group->filter(fn ($tx) => $tx->isOut());
                            @endphp
                            <div data-list-row data-batch="{{ $groupKey }}"
                                 data-chip="{{ $group->flatMap(fn ($tx) => explode(' ', $rowChips($tx)))->unique()->implode(' ') }}"
                                 data-search="{{ strtolower($groupKey.' '.$group->map(fn ($tx) => ($tx->user->name ?? '').' '.($tx->equipment->equipment_name ?? '').' '.$tx->purpose.' '.$tx->location?->name)->join(' ')) }}"
                                 data-sort-urgency="{{ $rowUrgency($lead) }}"
                                 data-sort-due="{{ $lead->dueAt()?->timestamp ?? 0 }}"
                                 data-sort-borrowed="{{ $lead->borrow_date?->timestamp ?? 0 }}"
                                 data-sort-person="{{ $lead->user->name ?? 'zzz' }}">
                                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-b sm:px-5 bg-primary-50/50 border-neutral-200">
                                    <div class="min-w-0">
                                        <p class="text-base font-semibold text-neutral-900">
                                            {{ $lead->user->name ?? 'Deleted user' }} · {{ $group->count() }} items
                                        </p>
                                        <p class="text-sm text-neutral-600">
                                            {{ $lead->dateRangeLabel() }} · <span class="font-mono text-xs">{{ $groupKey }}</span>
                                            @if($openRows->isNotEmpty()) · {{ $openRows->count() }} still out @endif
                                        </p>
                                    </div>
                                    @if($openRows->isNotEmpty())
                                        <button type="button" data-return-all
                                                data-batch="{{ $groupKey }}"
                                                data-who="{{ $lead->user->name ?? 'Deleted user' }}"
                                                data-items="{{ json_encode($openRows->map(fn ($tx) => [
                                                    'id' => $tx->id,
                                                    'label' => ($tx->equipment->equipment_name ?? 'Equipment').($tx->quantity > 1 ? ' ×'.$tx->quantity : ''),
                                                    'expected' => $tx->releasedList() ? 'Expected back: '.implode(', ', $tx->releasedList()) : null,
                                                    'late' => $tx->isOverdue() ? $tx->timingLabel() : null,
                                                ])->values()) }}"
                                                class="inline-flex min-h-[40px] items-center gap-2 rounded-md border border-success-200 bg-success-50 px-4 py-2 text-sm font-semibold text-success-700 hover:bg-success-100">
                                            <i class="text-sm fas fa-check-double" aria-hidden="true"></i> Return all
                                        </button>
                                    @endif
                                </div>
                                <div class="ml-4 border-l-4 divide-y sm:ml-5 border-primary-200 divide-neutral-200" data-batch-rows>
                                    @foreach($group as $tx)
                                        @include('admin.transaction._row', ['tx' => $tx, 'nested' => true])
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>

                <p data-list-empty hidden class="px-5 py-12 text-base text-center text-neutral-600">
                    No borrows match that filter.
                </p>

                <div class="px-5 py-3 text-sm border-t text-neutral-600 border-neutral-200">
                    <span data-list-count data-total="{{ $transactionGroups->count() }}" data-noun="rows"></span>
                </div>
            @endif
        </x-ui.panel>
    </main>
</div>

@include('components.admin.transaction.new-loan-modal')
@include('components.admin.transaction.edit-modal')
@include('components.admin.transaction.checkin-modal')
@include('components.admin.transaction.return-all-modal')
@include('components.admin.transaction.email-modal')

<x-ui.remove-dialog
    id="remove-dialog"
    safe-label="Void borrow"
    safe-icon="fa-ban"
    cancel-label="Keep record"
    delete-label="Delete permanently"
    :facts="['Borrower', 'Units involved', 'Status']"
    ready-hint="The record stays in the log, marked as voided."
    blocked-hint="Say why this record is being voided — it stays in the log.">
    <x-slot:safeFields>
        <label for="void-reason" class="block text-base font-semibold text-neutral-800">Reason for voiding</label>
        <textarea id="void-reason" name="void_reason" form="remove-dialog-safe-form" rows="3" minlength="5" maxlength="500" required
                  data-requires-reason data-autofocus placeholder="e.g. Recorded against the wrong borrower"
                  aria-describedby="void-reason-error"
                  class="w-full px-4 py-3 text-base border rounded-md border-neutral-300 text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">{{ old('void_reason') }}</textarea>
        <input type="hidden" name="void_for" form="remove-dialog-safe-form" value="{{ old('void_for') }}" data-void-for-field>
        @error('void_reason')
            <p id="void-reason-error" data-void-error class="text-sm font-medium text-danger-700">{{ $message }}</p>
        @enderror
    </x-slot:safeFields>
</x-ui.remove-dialog>

<script>
document.addEventListener('DOMContentLoaded', function () {

    document.addEventListener('click', function (event) {
        const toggle = event.target.closest('[data-loan-toggle]');
        if (!toggle) return;
        const panel = document.getElementById(toggle.getAttribute('data-loan-toggle'));
        if (!panel) return;
        const open = panel.hidden;
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.querySelector('i').className = open ? 'fas fa-chevron-down text-xs' : 'fas fa-chevron-right text-xs';
    });

    const voidFor = document.querySelector('[data-void-for-field]');
    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-remove-trigger][data-void-for]');
        if (!trigger || !voidFor) return;
        voidFor.value = trigger.dataset.voidFor;
        if (event.isTrusted) document.querySelector('[data-void-error]')?.remove();
    });
    document.getElementById('void-reason')?.addEventListener('input', function (event) {
        if (event.isTrusted) document.querySelector('[data-void-error]')?.remove();
    });

    @if($errors->has('void_reason') && old('void_for'))
        window.addEventListener('load', function () {
            const trigger = document.querySelector('[data-remove-trigger][data-void-for="{{ (int) old('void_for') }}"]');
            const field = document.getElementById('void-reason');
            if (!trigger || !field) return;
            trigger.click();
            field.value = @json((string) old('void_reason', ''));
            field.dispatchEvent(new Event('input', { bubbles: true }));
        });
    @endif

    const pad = function (n) { return String(n).padStart(2, '0'); };
    const localDay = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
    const localMoment = function (d) { return localDay(d) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); };
    const readField = function (value) {
        if (!value) return null;
        const d = new Date(value.length <= 10 ? value + 'T00:00' : value);
        return isNaN(d.getTime()) ? null : d;
    };
    const spanLabel = function (minutes) {
        if (minutes < 60) return minutes + ' min';
        const hours = Math.floor(minutes / 60);
        const rest = minutes % 60;
        return hours + ' hr' + (rest ? ' ' + rest + ' min' : '');
    };

    const loanForm = document.getElementById('new-loan-form');
    if (loanForm) {
        const list = document.getElementById('loan-equipment-list');
        const submit = loanForm.querySelector('[data-loan-submit]');
        const hint = loanForm.querySelector('[data-loan-hint]');
        const previewText = loanForm.querySelector('[data-loan-preview-text]');
        const previewDot = loanForm.querySelector('[data-loan-preview-dot]');
        const returnWrap = loanForm.querySelector('[data-loan-return-wrap]');
        const presets = loanForm.querySelector('[data-loan-presets]');
        const datesNote = loanForm.querySelector('[data-loan-dates-note]');
        const who = document.getElementById('loan-user');
        const from = document.getElementById('loan-borrow-date');
        const until = document.getElementById('loan-return-date');
        const purpose = document.getElementById('loan-purpose');
        const defaultDue = until.dataset.defaultDue || '';

        let mode = 'date';

        function setMode(next) {
            if (next === mode) return;
            mode = next;

            if (next === 'time') {
                const picked = readField(from.value);
                const now = new Date();
                const start = (!picked || localDay(picked) === localDay(now))
                    ? now
                    : new Date(picked.getFullYear(), picked.getMonth(), picked.getDate(), now.getHours(), now.getMinutes());
                from.type = 'datetime-local';
                from.value = localMoment(start);
                until.type = 'datetime-local';
                until.value = localMoment(new Date(start.getTime() + 60 * 60000));
            } else {
                const picked = readField(from.value);
                const due = readField(until.value);
                from.type = 'date';
                from.value = picked ? localDay(picked) : localDay(new Date());
                until.type = 'date';
                until.value = due && localDay(due) !== from.value ? localDay(due) : defaultDue;
            }

            returnWrap.classList.toggle('hidden', next === 'none');
            until.disabled = next === 'none';
            presets.classList.toggle('hidden', next !== 'time');
            presets.classList.toggle('flex', next === 'time');
        }

        function syncRow(checkbox) {
            const row = checkbox.closest('.equipment-option');
            const wrap = row?.querySelector('.equipment-qty-wrap');
            const qty = row?.querySelector('.equipment-qty');
            if (!wrap || !qty) return;
            wrap.classList.toggle('hidden', !checkbox.checked);
            qty.disabled = !checkbox.checked;
            const released = row.querySelector('[data-released-field]');
            if (released) released.disabled = !checkbox.checked;
            if (checkbox.checked && !qty.value) qty.value = 1;
        }

        function validateQty(qty) {
            const max = parseInt(qty.getAttribute('max'), 10);
            const value = parseInt(qty.value, 10);
            const msg = qty.closest('.equipment-qty-wrap')?.querySelector('.equipment-qty-msg');
            const over = !isNaN(max) && !isNaN(value) && value > max;
            if (msg) {
                msg.textContent = over ? 'Only ' + max + ' available right now — lower the quantity.' : '';
                msg.classList.toggle('hidden', !over);
            }
            qty.classList.toggle('border-danger-300', over);
            return !over && !isNaN(value) && value >= 1;
        }

        function sync() {
            const picked = Array.from(list?.querySelectorAll('.equipment-checkbox:checked') || []);
            const typeOf = function (box) { return box.dataset.loanType || 'returnable'; };
            const timedCount = picked.filter(function (box) { return typeOf(box) === 'time_limited'; }).length;
            const issuedCount = picked.filter(function (box) { return typeOf(box) === 'non_returnable'; }).length;
            const datedCount = picked.length - timedCount - issuedCount;

            setMode(timedCount > 0 ? 'time' : (picked.length > 0 && issuedCount === picked.length ? 'none' : 'date'));

            const quantities = picked.map(function (box) {
                return box.closest('.equipment-option').querySelector('.equipment-qty');
            });
            const quantitiesOk = quantities.every(validateQty);
            const units = quantities.reduce(function (sum, qty) {
                return sum + (parseInt(qty.value, 10) || 0);
            }, 0);

            const start = readField(from.value);
            const due = readField(until.value);
            let datesOk = true;
            let span = '';
            if (mode === 'time') {
                datesOk = !!start && !!due && due > start;
                if (datesOk) {
                    const minutes = Math.round((due - start) / 60000);
                    span = minutes < 24 * 60 ? 'out for ' + spanLabel(minutes) : 'due back ' + until.value.replace('T', ' at ');
                }
            } else if (mode === 'date') {
                const days = (start && due) ? Math.round((due - start) / 86400000) : NaN;
                datesOk = !isNaN(days) && days >= 0;
                span = 'out for ' + days + ' ' + (days === 1 ? 'day' : 'days');
            }

            const ok = !!who.value && picked.length > 0 && quantitiesOk && datesOk && purpose.value.trim().length > 2;

            const notes = [];
            if (mode === 'time' && datedCount > 0) {
                notes.push('Time-limited items are due at this exact time; returnable items in the same borrow are due by the end of that day.');
            }
            if (issuedCount > 0) {
                notes.push(issuedCount === picked.length
                    ? 'Non-returnable items are given out for good, so there is no due date. The issue is still recorded.'
                    : issuedCount + ' non-returnable ' + (issuedCount === 1 ? 'item is' : 'items are') + ' given out for good and need no due date.');
            }
            datesNote.textContent = notes.join(' ');
            datesNote.classList.toggle('hidden', notes.length === 0);

            if (picked.length === 0) {
                previewText.textContent = 'Tick the items being handed over';
                previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-neutral-400';
            } else if (!datesOk) {
                previewText.textContent = mode === 'time'
                    ? 'The due time must be after the moment it is taken out'
                    : 'The due date must fall on or after the day it is taken out';
                previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-danger-600';
            } else if (!quantitiesOk) {
                previewText.textContent = 'One of the quantities is more than the shelf has';
                previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-danger-600';
            } else {
                previewText.textContent = units + ' ' + (units === 1 ? 'unit' : 'units') + ' across '
                    + picked.length + ' ' + (picked.length === 1 ? 'item' : 'items')
                    + (mode === 'none' ? ' · issued, not expected back' : ' · ' + span);
                previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-success-600';
            }

            submit.disabled = !ok;
            hint.textContent = !who.value ? 'Pick who is borrowing'
                : picked.length === 0 ? 'Pick at least one item'
                : !quantitiesOk ? 'Lower the highlighted quantity'
                : !datesOk ? (mode === 'time' ? 'Check the times' : 'Check the dates')
                : purpose.value.trim().length <= 2 ? 'Say what it is for'
                : mode === 'none' ? 'Recorded as issued the moment you save'
                : 'Marked as out the moment you save';
            hint.classList.toggle('text-danger-700', !ok);
            hint.classList.toggle('text-neutral-600', ok);
        }

        list?.addEventListener('change', function (event) {
            const box = event.target.closest('.equipment-checkbox');
            if (box) syncRow(box);
            const qty = event.target.closest('.equipment-qty');
            if (qty) {
                const max = parseInt(qty.getAttribute('max'), 10);
                const value = parseInt(qty.value, 10);
                if (!isNaN(max) && !isNaN(value) && value > max) qty.value = max;
            }
            sync();
        });
        list?.addEventListener('input', sync);
        [who, from, until, purpose].forEach(function (field) {
            field?.addEventListener('input', sync);
            field?.addEventListener('change', sync);
        });

        presets.addEventListener('click', function (event) {
            const preset = event.target.closest('[data-loan-preset]');
            if (!preset) return;
            const base = readField(from.value) || new Date();
            until.value = localMoment(new Date(base.getTime() + parseInt(preset.dataset.loanPreset, 10) * 60000));
            sync();
        });

        const search = document.getElementById('loan-equipment-search');
        const noMatch = document.getElementById('loan-equipment-no-match');
        search?.addEventListener('input', function () {
            const term = this.value.trim().toLowerCase();
            let matched = 0;
            list.querySelectorAll('.equipment-option').forEach(function (row) {
                const matches = !term || (row.dataset.name || '').indexOf(term) !== -1;
                const ticked = !!row.querySelector('.equipment-checkbox:checked');
                row.classList.toggle('hidden', !(matches || ticked));
                if (matches) matched++;
            });
            if (noMatch) noMatch.classList.toggle('hidden', matched > 0);
        });

        sync();
    }

    const editForm = document.getElementById('edit-loan-form');
    if (editForm) {
        const equipmentSelect = document.getElementById('edit-loan-equipment');
        const qtyField = document.getElementById('edit-loan-quantity');
        const maxNote = editForm.querySelector('[data-edit-quantity-max]');
        const kindIcon = editForm.querySelector('[data-edit-kind-icon]');
        const kindText = editForm.querySelector('[data-edit-kind-text]');
        const datesGrid = editForm.querySelector('[data-edit-dates]');
        const borrow = document.getElementById('edit-loan-borrow');
        const due = document.getElementById('edit-loan-return');
        const submit = editForm.querySelector('[data-edit-submit]');
        const hint = editForm.querySelector('[data-edit-hint]');
        const previewText = editForm.querySelector('[data-edit-preview-text]');
        const previewDot = editForm.querySelector('[data-edit-preview-dot]');
        let originalEquipment = null;
        let originalQty = 0;
        let timed = false;

        function ceiling() {
            const option = equipmentSelect.selectedOptions[0];
            const available = parseInt(option?.dataset.available || '0', 10) || 0;
            const sameItem = String(equipmentSelect.value) === String(originalEquipment);
            return available + (sameItem ? originalQty : 0);
        }

        function sync() {
            const max = ceiling();
            const qty = parseInt(qtyField.value, 10);
            qtyField.max = max;
            maxNote.textContent = '(max ' + max + ')';

            const qtyOk = !isNaN(qty) && qty >= 1 && qty <= max;
            const start = readField(borrow.value);
            const end = readField(due.value);
            let datesOk;
            let span = '';
            if (timed) {
                datesOk = !!start && !!end && end > start;
                if (datesOk) {
                    const minutes = Math.round((end - start) / 60000);
                    span = minutes < 24 * 60 ? spanLabel(minutes) : Math.floor(minutes / 1440) + ' ' + (minutes < 2880 ? 'day' : 'days');
                }
            } else {
                const days = (start && end) ? Math.round((end - start) / 86400000) : NaN;
                datesOk = !isNaN(days) && days >= 0;
                span = days + ' ' + (days === 1 ? 'day' : 'days');
            }
            const ok = qtyOk && datesOk;

            if (!qtyOk) {
                previewText.textContent = 'Only ' + max + ' ' + (max === 1 ? 'unit is' : 'units are') + ' coverable for this item';
                previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-danger-600';
            } else if (!datesOk) {
                previewText.textContent = timed
                    ? 'The due time must be after the moment it was taken out'
                    : 'The due date must fall on or after the day it was taken out';
                previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-danger-600';
            } else {
                previewText.textContent = qty + ' ' + (qty === 1 ? 'unit' : 'units') + ' out for ' + span;
                previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-success-600';
            }

            submit.disabled = !ok;
            hint.textContent = ok ? 'Stock adjusts to match' : 'Fix the highlighted detail';
            hint.classList.toggle('text-danger-700', !ok);
            hint.classList.toggle('text-neutral-600', ok);
        }

        [equipmentSelect, qtyField, borrow, due].forEach(function (field) {
            field.addEventListener('input', sync);
            field.addEventListener('change', sync);
        });

        document.addEventListener('click', function (event) {
            const trigger = event.target.closest('[data-loan-edit]');
            if (!trigger) return;
            const d = trigger.dataset;
            originalEquipment = d.equipment;
            originalQty = parseInt(d.quantity, 10) || 0;

            timed = d.timed === '1';
            borrow.type = timed ? 'datetime-local' : 'date';
            due.type = timed ? 'datetime-local' : 'date';
            datesGrid.classList.toggle('sm:grid-cols-3', !timed);
            datesGrid.classList.toggle('sm:grid-cols-2', timed);
            kindIcon.className = 'text-xs fas ' + (timed ? 'fa-clock' : 'fa-rotate-left');
            kindText.textContent = timed
                ? 'Time-limited borrow · due back at an exact time'
                : 'Returnable borrow · due back by the end of the day';

            const wanted = timed ? 'time_limited' : 'returnable';
            Array.from(equipmentSelect.options).forEach(function (option) {
                option.disabled = option.value !== String(d.equipment) && (option.dataset.loanType || 'returnable') !== wanted;
            });

            document.getElementById('edit-loan-id').value = d.id;
            document.getElementById('edit-loan-user').value = d.user || '';
            equipmentSelect.value = d.equipment || '';
            borrow.value = d.borrow || '';
            due.value = d.return || '';
            qtyField.value = d.quantity || 1;
            document.getElementById('edit-loan-purpose').value = d.purpose || '';
            document.getElementById('edit-loan-remarks').value = d.remarks || '';
            document.getElementById('edit-loan-class').value = d.class || '';
            document.querySelector('#edit-loan-modal [data-edit-summary]').textContent = d.summary || '';

            sync();
            window.appUI.openModal('edit-loan-modal');
        });
    }

    const checkinForm = document.getElementById('checkin-form');
    if (checkinForm) {
        const conditionField = document.getElementById('checkin-condition');
        const remarks = document.getElementById('checkin-remarks');
        const submit = checkinForm.querySelector('[data-checkin-submit]');
        const hint = checkinForm.querySelector('[data-checkin-hint]');
        const remarksNote = checkinForm.querySelector('[data-checkin-remarks-note]');

        function sync() {
            const needsNote = conditionField.value !== 'Good';
            const ok = !needsNote || remarks.value.trim().length > 2;

            remarksNote.textContent = needsNote ? 'required' : 'optional';
            remarksNote.classList.toggle('text-danger-700', needsNote && !ok);
            submit.disabled = !ok;
            hint.textContent = ok
                ? 'Writes a dated entry in Return Logs'
                : 'Describe the problem for the log';
            hint.classList.toggle('text-danger-700', !ok);
            hint.classList.toggle('text-neutral-600', ok);
        }

        checkinForm.addEventListener('click', function (event) {
            const chip = event.target.closest('[data-condition]');
            if (!chip) return;
            conditionField.value = chip.dataset.condition;
            checkinForm.querySelectorAll('[data-condition]').forEach(function (other) {
                const on = other === chip;
                other.setAttribute('aria-pressed', on ? 'true' : 'false');
                other.classList.toggle('border-primary-300', on);
                other.classList.toggle('bg-primary-50', on);
                other.classList.toggle('text-primary-700', on);
                other.classList.toggle('border-neutral-300', !on);
                other.classList.toggle('bg-white', !on);
                other.classList.toggle('text-neutral-700', !on);
            });
            sync();
        });

        remarks.addEventListener('input', sync);

        document.addEventListener('click', function (event) {
            const trigger = event.target.closest('[data-checkin-trigger]');
            if (!trigger) return;
            document.getElementById('checkin-id').value = trigger.dataset.id;
            const modal = document.getElementById('checkin-modal');
            modal.querySelector('[data-checkin-summary]').textContent = trigger.dataset.summary || '';
            const timing = modal.querySelector('[data-checkin-timing]');
            timing.textContent = trigger.dataset.timing || '';
            timing.classList.toggle('text-danger-700', trigger.dataset.late === '1');
            timing.classList.toggle('text-neutral-600', trigger.dataset.late !== '1');
            const expected = modal.querySelector('[data-checkin-expected]');
            expected.hidden = !trigger.dataset.expected;
            expected.textContent = trigger.dataset.expected || '';
            remarks.value = '';
            checkinForm.querySelector('[data-condition="Good"]').click();
            window.appUI.openModal('checkin-modal');
        });

        sync();
    }

    let emailTransactionId = null;
    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-email-trigger]');
        if (!trigger) return;
        emailTransactionId = trigger.dataset.id;
        const to = document.getElementById('modalEmail');
        const message = document.getElementById('modalMessage');
        const summary = document.querySelector('[data-email-summary]');
        const history = document.querySelector('[data-email-history]');

        if (to) to.value = trigger.dataset.email || '';
        if (message) message.value = '';

        if (summary) {
            const loan = trigger.dataset.summary;
            const timing = trigger.dataset.timing;
            summary.textContent = loan
                ? loan + (timing ? ' · ' + timing : '')
                : 'Sent from the equipment office address.';
        }

        if (history) {
            const sent = parseInt(trigger.dataset.reminders || '0', 10) || 0;
            const last = trigger.dataset.lastReminded || '';
            history.hidden = sent === 0;
            history.textContent = sent === 0
                ? ''
                : (sent === 1
                    ? 'One reminder already sent' + (last ? ' on ' + last : '') + '.'
                    : sent + ' reminders already sent' + (last ? ', the last on ' + last : '') + '.');
        }

        window.appUI.openModal('emailModal');
    });

    document.getElementById('emailType')?.addEventListener('change', function () {
        document.getElementById('customMessageBox')?.classList.toggle('hidden', this.value !== 'custom');
    });

    document.getElementById('sendEmailConfirm')?.addEventListener('click', function () {
        const type = document.getElementById('emailType').value;
        const message = document.getElementById('modalMessage').value;
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
            || document.querySelector('input[name="_token"]')?.value;

        fetch('/send-email/' + emailTransactionId, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf || '',
                'Accept': 'application/json',
            },
            body: JSON.stringify({ type: type, message: message }),
            credentials: 'same-origin',
        })
        .then(function (response) { return response.json().then(function (data) { return { ok: response.ok, data: data }; }); })
        .then(function (result) {
            if (!result.ok) throw new Error((result.data && result.data.message) || 'Failed to send email');
            window.appUI.closeModal('emailModal');
            if (window.showAlert) window.showAlert('success', result.data.message, { title: 'Email sent' });
        })
        .catch(function (error) {
            if (window.showAlert) window.showAlert('error', error.message || 'Failed to send email');
        });
    });
});
</script>
@endsection
