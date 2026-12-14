@php
    $status = $tx->derivedStatus();
    $rank = $tx->isVoided() ? 4
        : (($tx->isReturned() || $tx->isIssued()) ? 3
        : ($tx->isOverdue() ? 0
        : (($tx->daysUntilDue() !== null && $tx->daysUntilDue() <= 1) ? 1 : 2)));
    $lastReminder = $tx->reminders->first();
    $chipKeys = match ($status) {
        'Overdue' => 'all active overdue',
        'Out' => 'all active',
        'Returned' => 'all returned',
        'Issued' => 'all issued',
        default => 'all void',
    };
    $isOpen = $tx->isOut();
    $isIssued = $tx->isIssued();
    $log = $tx->returnLog;
    $blocked = $isOpen
        ? "Can't delete — the borrow is still open"
        : ($isIssued ? "Can't delete — its units are counted as given out"
        : ($log ? "Can't delete — it is part of the return history" : ''));
    $dueStamp = $tx->dueAt()?->timestamp;
    $dueLabel = $tx->return_date?->format($tx->timed ? 'M j, g:i A' : 'M j');
@endphp
<div id="loan-{{ $tx->id }}" @unless($nested ?? false) data-list-row data-chip="{{ $chipKeys }}"
     data-search="{{ strtolower(($tx->user->name ?? '').' '.($tx->equipment->equipment_name ?? '').' '.$tx->purpose.' '.$tx->location?->name) }}"
     data-sort-urgency="{{ $rank }}{{ str_pad((string) ($dueStamp ?? 9999999999), 10, '0', STR_PAD_LEFT) }}"
     data-sort-due="{{ $dueStamp ?? 0 }}"
     data-sort-borrowed="{{ $tx->borrow_date?->timestamp ?? 0 }}"
     data-sort-person="{{ $tx->user->name ?? 'zzz' }}"
     @endunless
     class="scroll-mt-24 {{ $tx->isOverdue() ? 'bg-danger-50/40' : '' }}">

    <div class="grid list-row grid-cols-[minmax(0,1fr)_auto] md:grid-cols-[minmax(0,2fr)_minmax(0,1.5fr)_8rem_11rem] md:items-center md:gap-4">
        <div class="flex items-center min-w-0 col-span-2 gap-2 md:col-span-1">
            <button type="button" data-loan-toggle="loan-details-{{ $tx->id }}"
                    aria-expanded="false" aria-controls="loan-details-{{ $tx->id }}"
                    class="grid w-10 h-10 rounded-md shrink-0 place-items-center text-neutral-500 hover:bg-neutral-100 hover:text-neutral-800">
                <i class="text-xs fas fa-chevron-right" aria-hidden="true"></i>
                <span class="sr-only">Show details</span>
            </button>
            <div class="min-w-0">
                <p class="flex items-center min-w-0 gap-x-1.5">
                    <span class="list-title" title="{{ ($tx->equipment->equipment_name ?? 'Deleted equipment').($tx->quantity > 1 ? ' ×'.$tx->quantity : '') }}">{{ $tx->equipment->equipment_name ?? 'Deleted equipment' }}@if($tx->quantity > 1) <span class="font-normal text-neutral-600">×{{ $tx->quantity }}</span>@endif</span>
                    <x-admin.replacement-links :item="$tx->equipment" class="shrink-0" />
                </p>
                <p class="list-meta">
                    <span class="list-clip" title="{{ $tx->user->name ?? 'Deleted user' }}">{{ $tx->user->name ?? 'Deleted user' }}</span>
                    @if($tx->location)<span class="list-clip"><x-admin.location-tag :location="$tx->location" /></span>@endif
                    @if($tx->releasedList())
                        <span class="list-clip text-neutral-700" title="Units released: {{ implode(', ', $tx->releasedList()) }}" data-released-units>
                            Units released: <span class="font-mono">{{ implode(', ', $tx->releasedList()) }}</span>
                        </span>
                    @endif
                </p>
            </div>
        </div>

        <div class="min-w-0">
        <p class="text-sm list-clip text-neutral-700 tabular-nums" title="{{ $tx->dateRangeLabel() }}">{{ $tx->dateRangeLabel() }}</p>
        <p class="min-w-0 list-meta">
            <span class="whitespace-nowrap {{ $tx->isOverdue() ? 'font-semibold text-danger-700' : 'text-neutral-600' }}">{{ $isIssued ? 'Not expected back' : $tx->timingLabel() }}</span>
            @if($lastReminder)
                <span class="list-clip text-neutral-600" data-last-reminder>
                    <i class="mr-1 text-xs fa-regular fa-paper-plane" aria-hidden="true"></i>Reminded {{ $lastReminder->send_date?->format('M j') }}@if($tx->reminders->count() > 1) ({{ $tx->reminders->count() }} sent)@endif
                </span>
            @elseif($tx->isOverdue())
                <span class="list-clip text-warning-700" data-last-reminder>
                    <i class="mr-1 text-xs fa-regular fa-paper-plane" aria-hidden="true"></i>Not chased yet
                </span>
            @endif
        </p>
        </div>

        <div class="justify-self-end md:justify-self-start">
            <x-ui.status :label="$status" :tone="$tx->statusTone()" />
        </div>

        <div class="flex items-center col-span-2 gap-2 md:col-span-1 md:justify-end">
            @if($isOpen)
                <button type="button"
                        class="row-btn border-success-200 bg-success-50 text-success-700 hover:bg-success-100 hover:text-success-700"
                        title="Check in" aria-label="Check in this borrow"
                        data-checkin-trigger
                        data-id="{{ $tx->id }}"
                        data-summary="{{ ($tx->equipment->equipment_name ?? 'Equipment').($tx->quantity > 1 ? ' ×'.$tx->quantity : '').' · '.($tx->user->name ?? 'Deleted user') }}"
                        data-timing="{{ $tx->isOverdue() ? $tx->timingLabel().' — due '.$dueLabel : 'Due '.($dueLabel ?? '—').' · on time' }}"
                        data-late="{{ $tx->isOverdue() ? '1' : '0' }}"
        data-expected="{{ $tx->releasedList() ? 'Expected back: '.implode(', ', $tx->releasedList()) : '' }}">
                    <i class="text-base fas fa-check" aria-hidden="true"></i>
                </button>
            @endif

            @if($tx->user && ! $isIssued)
                <button type="button"
                        class="row-btn"
                        title="Email borrower" aria-label="Email the borrower"
                        data-email-trigger data-id="{{ $tx->id }}" data-email="{{ $tx->user->email }}"
                        data-summary="{{ ($tx->equipment->equipment_name ?? 'Equipment').($tx->quantity > 1 ? ' ×'.$tx->quantity : '').' · '.($tx->user->name ?? 'Deleted user') }}"
                        data-timing="{{ $tx->timingLabel() }}"
                        data-reminders="{{ $tx->reminders->count() }}"
                        data-last-reminded="{{ $lastReminder?->send_date?->format('M j') ?? '' }}">
                    <i class="text-base fas fa-envelope" aria-hidden="true"></i>
                </button>
            @endif

            @if($isOpen)
                <button type="button"
                        class="row-btn"
                        title="Edit borrow" aria-label="Edit this borrow"
                        data-loan-edit
                        data-id="{{ $tx->id }}"
                        data-user="{{ $tx->user_id }}"
                        data-equipment="{{ $tx->equipment_id }}"
                        data-timed="{{ $tx->timed ? '1' : '0' }}"
                        data-borrow="{{ $tx->borrow_date?->format($tx->timed ? 'Y-m-d\TH:i' : 'Y-m-d') }}"
                        data-return="{{ $tx->return_date?->format($tx->timed ? 'Y-m-d\TH:i' : 'Y-m-d') }}"
                        data-quantity="{{ $tx->quantity }}"
                        data-purpose="{{ $tx->purpose }}"
                        data-remarks="{{ $tx->remarks }}"
                        data-class="{{ $tx->class_schedule_id }}"
                        data-summary="{{ ($tx->equipment->equipment_name ?? 'Equipment').' · '.($tx->user->name ?? 'Deleted user') }}">
                    <i class="text-base fas fa-pen" aria-hidden="true"></i>
                </button>
            @endif

            @unless($tx->isVoided())
                <button type="button"
                        class="row-btn text-neutral-600 hover:border-danger-300 hover:bg-danger-50 hover:text-danger-700"
                        title="Remove record" aria-label="Remove this borrow record"
                        data-remove-trigger data-dialog="remove-dialog"
                        data-title="Remove borrow #{{ $tx->id }}?"
                        data-body="{{ $isOpen
                            ? 'This borrow is still open — the equipment is with the borrower. Voiding puts its units back in stock and keeps the record visible, marked as an error.'
                            : ($isIssued
                                ? 'This item was issued — given out for good. Voiding puts its units back in stock and keeps the record visible, marked as an error.'
                                : 'Returned borrows are the department\'s audit trail. Voiding keeps the record and marks it as an error; deleting erases it from the logs and the return history.') }}"
                        data-fact-a="{{ $tx->user->name ?? 'Deleted user' }}"
                        data-fact-b="{{ $tx->quantity }}" data-fact-b-alert="{{ $isOpen || $isIssued ? '1' : '0' }}"
                        data-fact-c="{{ $status }}"
                        data-blocked="{{ $blocked }}"
                        data-void-for="{{ $tx->id }}"
                        data-delete-url="{{ route('admin.transaction.destroy', $tx->id) }}"
                        data-safe-url="{{ route('admin.transaction.void', $tx->id) }}">
                    <i class="text-base fas fa-trash" aria-hidden="true"></i>
                </button>
            @endunless
        </div>
    </div>

    <div id="loan-details-{{ $tx->id }}" hidden
         class="grid gap-3 px-4 pb-3 sm:px-5 sm:pl-16 md:grid-cols-2 lg:grid-cols-4 bg-neutral-50/60">
        <div>
            <p class="text-sm font-semibold text-neutral-600">Purpose</p>
            <p class="mt-1 text-sm text-neutral-800 text-pretty">{{ $tx->purpose ?: 'Not stated' }}</p>
        </div>
        <div>
            <p class="text-sm font-semibold text-neutral-600">Remarks</p>
            <p class="mt-1 text-sm text-pretty {{ $tx->remarks ? 'text-neutral-800' : 'text-neutral-500' }}">
                {{ $tx->remarks ?: 'None recorded' }}
            </p>
        </div>
        <div>
            <p class="text-sm font-semibold text-neutral-600">Class schedule</p>
            <p class="mt-1 text-sm {{ $tx->classSchedule ? 'text-neutral-800' : 'text-neutral-500' }}">
                @if($tx->classSchedule)
                    {{ $tx->classSchedule->subject_code }} · {{ $tx->classSchedule->schedule_time }} ·
                    {{ $tx->classSchedule->room }}
                @else
                    Not tied to a class
                @endif
            </p>
        </div>
        <div>
            <p class="text-sm font-semibold text-neutral-600">
                {{ $tx->isVoided() ? 'Voided' : ($isIssued ? 'Issued' : 'Returned') }}
            </p>
            <p class="mt-1 text-sm text-pretty {{ $tx->isVoided() || $log || $isIssued ? 'text-neutral-800' : 'text-neutral-500' }}">
                @if($tx->isVoided())
                    {{ $tx->voided_at->format('M j') }} — {{ $tx->void_reason }}
                @elseif($isIssued)
                    Given out for good · not expected back
                @elseif($log)
                    {{ $log->timingLine() }} · {{ $log->condition }}
                    @if($log->receiver) · received by {{ $log->receiver->name }} @endif
                @else
                    Still out
                @endif
            </p>
        </div>
    </div>
</div>
