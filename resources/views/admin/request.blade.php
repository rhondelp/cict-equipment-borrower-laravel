@extends('components.default')
@section('title', 'Requests - CICT Equipment Borrower System')
@section('content')
@include('components.admin.navbar')

@php
    $blockedCount = $pending->reject(fn ($request) => $request->canBeFilled())->count();
    $approvedCount = $decided->where('status', 'Approved')->count();
    $declinedCount = $decided->where('status', 'Declined')->count();
@endphp

<div class="min-h-[100dvh] page-bg md:ml-64">

    <a href="#main-content"
       class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-toast focus:rounded-md focus:border focus:border-primary-200 focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-primary-700">
        Skip to content
    </a>

    <x-ui.page-header eyebrow="Requests" title="Item requests">
        {{ $pending->count() }} awaiting review · {{ $decided->count() }} decided
    </x-ui.page-header>

    <main id="main-content" class="p-4 mx-auto space-y-6 sm:p-6 max-w-content">

        <div class="flex justify-end">
            <x-admin.location-filter :locations="$locations" :selected="$locationFilter" />
        </div>

        <section aria-labelledby="pending-heading" class="space-y-2">
            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <h2 id="pending-heading" class="text-lg font-semibold text-neutral-900">Waiting on you</h2>
                <p class="text-sm text-neutral-600">
                    @if($pending->isEmpty())
                        Nothing in the queue
                    @elseif($blockedCount > 0)
                        {{ $blockedCount }} cannot be filled from current stock
                    @else
                        All fillable from current stock
                    @endif
                </p>
            </div>

            @forelse ($pending->groupBy(fn ($pendingRequest) => $pendingRequest->batch_code ?: 'single-'.$pendingRequest->id) as $groupKey => $group)
                @if($group->count() > 1)
                    @include('admin.request._batch', ['group' => $group, 'code' => $groupKey])
                @else
                @php
                    $request = $group->first();
                    $equipment = $request->equipment;
                    $context = $queue[$request->id] ?? [];
                    $available = $context['available'] ?? 0;
                    $total = $context['total'] ?? 0;
                    $retired = $equipment?->isRetired() ?? false;
                    $fillable = $request->canBeFilled();
                    $conflicts = $context['conflicts'] ?? [];
                    $unitsOut = $context['units_out'] ?? 0;
                    $overdueLoans = $context['overdue_loans'] ?? 0;
                    $waited = $request->requested_date
                        ? (int) $request->requested_date->startOfDay()->diffInDays(now()->startOfDay())
                        : 0;
                    $label = ($equipment->equipment_name ?? 'Deleted equipment').($request->quantity > 1 ? ' ×'.$request->quantity : '');
                @endphp

                <article class="list-row flex flex-wrap items-start justify-between bg-white border rounded-xl border-neutral-200 border-l-[3px] hover:bg-white {{ $fillable ? 'border-l-primary-500' : 'border-l-danger-500' }}">
                    <div class="flex-1 min-w-0 basis-80">
                        <div class="flex flex-wrap items-center min-w-0 gap-x-1.5">
                            <h3 class="list-title" title="{{ $label }}">{{ $label }}</h3>
                            <x-admin.location-tag :location="$request->location" class="shrink-0" />
                            <x-admin.replacement-links :item="$equipment" class="shrink-0" />
                            <p class="min-w-0 list-meta flex-nowrap before:content-['·'] before:mx-1.5 before:text-neutral-400">
                                <span class="list-clip" title="{{ $request->user->name ?? 'Deleted user' }}">{{ $request->user->name ?? 'Deleted user' }}</span>
                                @if($request->user)<span class="whitespace-nowrap">{{ $request->user->user_type }}</span>@endif
                                <span class="whitespace-nowrap">asked {{ $waited === 0 ? 'today' : $waited.' '.str('day')->plural($waited).' ago' }}</span>
                            </p>
                        </div>

                        <div class="list-meta md:flex-wrap">
                            <span data-approval-effect
                                  class="inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 font-semibold tabular-nums {{ $fillable ? 'bg-success-50 text-success-700' : 'bg-danger-50 text-danger-700' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $fillable ? 'bg-success-600' : 'bg-danger-600' }}" aria-hidden="true"></span>
                                @if($retired)
                                    {{ $equipment->equipment_name }} is retired
                                @elseif($fillable)
                                    Approving leaves {{ $context['leaves'] ?? 0 }} of {{ $total }} on the shelf
                                @else
                                    Only {{ $available }} of {{ $total }} available
                                @endif
                            </span>
                            @if($equipment?->brandModel())
                                <span class="font-medium list-clip text-neutral-700" title="{{ $equipment->brandModel() }}" data-brand-model>{{ $equipment->brandModel() }}</span>
                            @endif
                            <span class="whitespace-nowrap">requested {{ $request->requested_date?->format('M j') ?? '—' }}</span>
                            <span class="flex flex-wrap items-center gap-x-2" data-borrower-standing>
                                @if($unitsOut > 0)
                                    <span class="text-neutral-700 tabular-nums">Holding {{ $unitsOut }} {{ str('unit')->plural($unitsOut) }}</span>
                                @else
                                    <span>Nothing out right now</span>
                                @endif
                                @if($overdueLoans > 0)
                                    <span class="inline-flex items-center gap-1.5 rounded-md bg-danger-50 px-2 py-0.5 font-semibold text-danger-700">
                                        <span class="w-1.5 h-1.5 rounded-full bg-danger-600" aria-hidden="true"></span>
                                        {{ $overdueLoans }} overdue
                                    </span>
                                @endif
                            </span>
                        </div>

                        @if(! empty($conflicts))
                            <ul class="space-y-0.5" data-request-conflicts>
                                @foreach($conflicts as $conflict)
                                    <li class="flex items-start gap-2 text-sm text-warning-800 text-pretty"
                                        data-conflict="{{ $conflict['key'] }}">
                                        <i class="fa-solid fa-triangle-exclamation mt-0.5 text-[12px] text-warning-600" aria-hidden="true"></i>
                                        <span>{{ $conflict['text'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        <x-ui.clamp label="Purpose:">{{ $request->remarks ?: 'No reason given for the request.' }}</x-ui.clamp>

                        @if($equipment)
                            <details class="group">
                                <summary class="inline-flex min-h-[40px] cursor-pointer items-center gap-1.5 text-sm font-semibold text-primary-700 hover:text-primary-800">
                                    <i class="text-xs transition fas fa-chevron-right group-open:rotate-90" aria-hidden="true"></i>
                                    Item facts and units to release
                                </summary>
                                <div class="pt-1 pb-2 space-y-3">
                                    @include('admin.request._line_details', ['line' => $request, 'context' => $context])
                                    <x-admin.released-units-field :item="$equipment" name="released_units" id="released-{{ $request->id }}"
                                                                  form="approve-{{ $request->id }}" :quantity="$request->quantity" :line-id="$request->id" />
                                </div>
                            </details>
                        @endif
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <button type="button"
                                class="row-action hover:border-danger-300 hover:bg-danger-50 hover:text-danger-700"
                                data-decline-trigger
                                data-id="{{ $request->id }}"
                                data-summary="{{ $label.' · '.($request->user->name ?? 'Deleted user') }}">
                            <i class="text-sm fas fa-times" aria-hidden="true"></i> Decline
                        </button>

                        <form method="POST" action="{{ route('admin.request.approve') }}" class="js-approve-form" id="approve-{{ $request->id }}"
                              data-confirm-lines="{{ json_encode([['id' => $request->id, 'text' => $request->approvalLine()]]) }}">
                            @csrf
                            <input type="hidden" name="id" value="{{ $request->id }}">
                            <button type="submit" @disabled(! $fillable)
                                    title="{{ $fillable ? 'Approve and hand over' : ($retired ? 'This item has been retired' : 'Not enough stock to fill this request') }}"
                                    class="inline-flex min-h-[40px] items-center gap-2 rounded-md bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:bg-neutral-300 disabled:hover:bg-neutral-300">
                                <i class="text-sm fas fa-check" aria-hidden="true"></i>
                                {{ $fillable ? 'Approve' : ($retired ? 'Retired' : "Can't fill") }}
                            </button>
                        </form>
                    </div>
                </article>
                @endif
            @empty
                <div class="bg-white border rounded-xl border-neutral-200">
                    <x-ui.empty-state icon="fa-check" title="Queue is clear"
                                      message="Every request has been decided. New ones land here as borrowers send them." />
                </div>
            @endforelse
        </section>

        <section aria-labelledby="decided-heading">
            <x-ui.panel data-list data-active-chip="all">
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-2 border-b sm:px-5 border-neutral-200">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 id="decided-heading" class="mr-1 text-lg font-semibold text-neutral-900">Decided</h2>
                        @foreach(['all' => 'All '.$decided->count(), 'approved' => 'Approved '.$approvedCount, 'declined' => 'Declined '.$declinedCount] as $value => $label)
                            <button type="button" data-list-chip="{{ $value }}"
                                    aria-pressed="{{ $value === 'all' ? 'true' : 'false' }}"
                                    class="inline-flex min-h-[36px] items-center rounded-full border px-3.5 py-1.5 text-sm font-semibold transition
                                           {{ $value === 'all' ? 'border-primary-300 bg-primary-50 text-primary-700' : 'border-neutral-300 bg-white text-neutral-700' }}">
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                    @if($decided->isNotEmpty())
                        <label class="relative flex-1 min-w-[12rem] max-w-xs">
                            <span class="sr-only">Search decided requests</span>
                            <i class="absolute text-sm -translate-y-1/2 pointer-events-none fas fa-search left-4 top-1/2 text-neutral-500" aria-hidden="true"></i>
                            <input type="search" data-list-search autocomplete="off" placeholder="Search decided"
                                   class="w-full min-h-[40px] rounded-md border border-neutral-300 py-2 pl-10 pr-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                        </label>
                    @endif
                </div>

                @if($decided->isEmpty())
                    <x-ui.empty-state icon="fa-clipboard-list" title="Nothing decided yet"
                                      message="Approvals and declines are archived here with who decided and why." />
                @else
                    <div class="divide-y divide-neutral-200">
                        @foreach ($decided as $request)
                            @php
                                $approved = $request->status === 'Approved';
                                $label = ($request->equipment->equipment_name ?? 'Deleted equipment')
                                    .($request->quantity > 1 ? ' ×'.$request->quantity : '');
                            @endphp
                            <div data-list-row data-chip="all {{ strtolower($request->status) }}"
                                 data-search="{{ strtolower($label.' '.($request->user->name ?? '').' '.$request->decision_reason) }}"
                                 class="grid list-row grid-cols-[minmax(0,1fr)_auto] md:grid-cols-[minmax(0,1.6fr)_minmax(0,2.4fr)_7rem] md:items-center md:gap-4">
                                <div class="min-w-0">
                                    <p class="list-title" title="{{ $label }}">{{ $label }}</p>
                                    <p class="list-meta">
                                        <span class="list-clip" title="{{ $request->user->name ?? 'Deleted user' }}">{{ $request->user->name ?? 'Deleted user' }}</span>
                                        @if($request->location)<span class="list-clip"><x-admin.location-tag :location="$request->location" /></span>@endif
                                    </p>
                                </div>
                                <p class="col-start-1 row-start-2 min-w-0 md:col-start-auto md:row-start-auto list-meta">
                                    <span class="list-clip text-neutral-700" title="{{ $request->decisionLine() }}">{{ $request->decisionLine() }}</span>
                                    <span class="list-clip {{ $approved ? '' : 'text-neutral-700' }}" title="{{ $approved ? 'Released for temporary use' : ($request->decision_reason ?: 'No reason recorded — decided before reasons were required') }}">{{ $approved
                                            ? 'Released for temporary use'
                                            : ($request->decision_reason ?: 'No reason recorded — decided before reasons were required') }}</span>
                                </p>
                                <div class="row-span-2 self-center text-right md:row-span-1">
                                    <x-ui.status :label="$request->status" :tone="$approved ? 'success' : 'danger'" />
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <p data-list-empty hidden class="px-5 py-12 text-base text-center text-neutral-600">
                        Nothing decided matches that filter.
                    </p>

                    <div class="px-5 py-3 text-sm border-t text-neutral-600 border-neutral-200">
                        <span data-list-count data-total="{{ $decided->count() }}" data-noun="requests"></span>
                    </div>
                @endif
            </x-ui.panel>
        </section>
    </main>
</div>

<div id="decline-modal" data-modal
     class="fixed inset-0 items-center justify-center hidden p-4 overflow-y-auto z-modal bg-neutral-900/50"
     role="dialog" aria-modal="true" aria-labelledby="decline-title">
    <div class="w-full max-w-lg my-auto bg-white border border-neutral-200 rounded-xl shadow-pop">
        <div class="flex items-start justify-between gap-4 px-6 pt-5 pb-4">
            <div class="min-w-0">
                <h2 id="decline-title" class="text-lg font-semibold text-neutral-900">Decline this request</h2>
                <p data-decline-summary class="mt-1 text-sm text-neutral-600"></p>
            </div>
            <button type="button" data-modal-close="decline-modal" aria-label="Close"
                    class="grid w-10 h-10 border rounded-md shrink-0 place-items-center border-neutral-200 text-neutral-600 hover:bg-neutral-50">
                <i class="text-base fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <form id="decline-form" method="POST" action="{{ route('admin.request.decline') }}">
            @csrf
            <input type="hidden" name="id" id="decline-id">

            <div class="px-6 pb-5 space-y-2">
                <label for="decline-reason" class="block text-base font-medium text-neutral-800">
                    Why are you declining?
                </label>
                <p class="text-sm text-neutral-600">The borrower reads this on their dashboard, so write it to them.</p>
                <textarea id="decline-reason" name="reason" rows="3" minlength="5" maxlength="500" required data-autofocus
                          placeholder="e.g. A cable already comes with the projector you borrowed."
                          class="w-full px-4 py-3 text-base border rounded-md border-neutral-300 text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30"></textarea>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-t border-neutral-200 bg-neutral-50">
                <p data-decline-hint class="min-w-0 text-sm text-danger-700">A reason is required</p>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" data-modal-close="decline-modal"
                            class="inline-flex min-h-[44px] items-center justify-center rounded-md border border-neutral-300 bg-white px-5 py-3 text-base font-semibold text-neutral-700 hover:bg-neutral-50">
                        Cancel
                    </button>
                    <button type="submit" data-decline-submit disabled
                            class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-md bg-danger-600 px-5 py-3 text-base font-semibold text-white hover:bg-danger-700 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:bg-danger-600">
                        <i class="text-base fas fa-times" aria-hidden="true"></i> Decline request
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('decline-form');
    if (form) {
        const reason = document.getElementById('decline-reason');
        const submit = form.querySelector('[data-decline-submit]');
        const hint = form.querySelector('[data-decline-hint]');

        function sync() {
            const ok = reason.value.trim().length >= 5;
            submit.disabled = !ok;
            hint.textContent = ok
                ? 'Sent to the borrower with the decline'
                : 'A reason of at least 5 characters is required';
            hint.classList.toggle('text-danger-700', !ok);
            hint.classList.toggle('text-neutral-600', ok);
        }

        reason.addEventListener('input', sync);

        document.addEventListener('click', function (event) {
            const trigger = event.target.closest('[data-decline-trigger]');
            if (!trigger) return;
            const idField = document.getElementById('decline-id');
            const batch = trigger.dataset.batch || '';
            form.action = batch ? @json(route('admin.request.batch.decline')) : @json(route('admin.request.decline'));
            idField.name = batch ? 'batch_code' : 'id';
            idField.value = batch || trigger.dataset.id;
            const summary = document.querySelector('#decline-modal [data-decline-summary]');
            if (summary) summary.textContent = trigger.dataset.summary || '';
            reason.value = '';
            sync();
            window.appUI.openModal('decline-modal');
        });

        sync();
    }

    document.addEventListener('submit', function (event) {
        const approveForm = event.target.closest('.js-approve-form');
        if (!approveForm || approveForm.dataset.confirmed === '1') return;

        event.preventDefault();
        const copy = approveForm.querySelector('[data-copy-released]');
        if (copy) {
            const source = document.querySelector('[data-released-for="' + copy.dataset.copyReleased + '"]');
            copy.value = source ? source.value : '';
        }
        if (!window.showConfirm) { approveForm.submit(); return; }

        // Built from text nodes: item names never become markup.
        const lines = JSON.parse(approveForm.dataset.confirmLines || '[]');
        const body = document.createElement('div');
        body.className = 'text-left';
        const intro = document.createElement('p');
        intro.textContent = 'Stock is deducted straight away and a borrow record is created for:';
        const list = document.createElement('ul');
        list.className = 'pl-5 mt-2 space-y-1 text-base list-disc text-neutral-900';
        lines.forEach(function (line) {
            const item = document.createElement('li');
            item.textContent = line.text;
            const field = document.querySelector('[data-released-for="' + line.id + '"]');
            const units = field ? field.value.split(/[\n,]+/).map(function (unit) { return unit.trim(); }).filter(Boolean) : [];
            const note = document.createElement('span');
            note.className = 'block text-sm text-neutral-600';
            note.textContent = units.length ? 'Units: ' + units.join(', ') : 'Units not noted';
            item.appendChild(note);
            list.appendChild(item);
        });
        body.append(intro, list);

        window.showConfirm({
            title: lines.length > 1 ? 'Approve ' + lines.length + ' items?' : 'Approve this request?',
            html: body,
            icon: 'question',
            confirmText: 'Yes, approve',
        }).then(function (result) {
            if (result.isConfirmed) {
                approveForm.dataset.confirmed = '1';
                approveForm.submit();
            }
        });
    });
});
</script>
@endsection
