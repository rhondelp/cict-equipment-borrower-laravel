@extends('components.default')
@section('title', 'My equipment - CICT Equipment Borrower System')
@section('content')

@php
    $user = Auth::user();

    $openLoans = $transactions->filter(fn ($tx) => $tx->isOut());
    $unitsHeld = $openLoans->sum('quantity');
    $overdueCount = $openLoans->filter(fn ($tx) => $tx->isOverdue())->count();
    $waitingCount = $requests->where('status', 'Pending')->count();
    $dueSoonCount = $openLoans->filter(fn ($tx) => in_array($tx->daysUntilDue(), [0, 1], true))->count();

    if ($overdueCount > 0) {
        $headline = $overdueCount === 1 ? 'One thing is overdue' : $overdueCount.' things are overdue';
        $subline = 'Bring it back to the equipment room today — overdue items hold up your next request.';
    } elseif ($dueSoonCount > 0) {
        $headline = $dueSoonCount === 1 ? 'Something is due back' : $dueSoonCount.' things are due back';
        $subline = 'Return them by the date or time on each card and nothing goes late.';
    } elseif ($waitingCount > 0) {
        $headline = $waitingCount === 1 ? 'One request is waiting' : $waitingCount.' requests are waiting';
        $subline = 'Nothing is held for you until an administrator approves it.';
    } elseif ($unitsHeld > 0) {
        $headline = 'You are all square';
        $subline = 'Everything you hold is still inside its return date.';
    } else {
        $headline = 'Nothing checked out';
        $subline = 'Request something from the shelf when you need it.';
    }

    $nameParts = collect(preg_split('/\s+/', trim((string) $user->name)))->filter()->values();
    $initials = $nameParts->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('') ?: '—';
    $firstName = $nameParts->first() ?? 'Account';

    $bellAlert = $overdueCount > 0;

    $shelfRatio = fn ($item) => $item->quantity > 0 ? $item->available_quantity / $item->quantity : 0;
    $shelf = $equipments->sortBy(function ($item) use ($shelfRatio) {
        $ratio = $shelfRatio($item);
        if ($item->available_quantity < 1) {
            return 0;
        }

        return $ratio <= 0.3 ? 1 + $ratio : 3;
    })->values();
    $shelfLimit = 5;
    $lendableCount = $equipments->where('available_quantity', '>', 0)->count();

    $tones = [
        'danger' => ['border' => 'border-danger-200', 'chip' => 'bg-danger-50 text-danger-700', 'date' => 'text-danger-700'],
        'warning' => ['border' => 'border-warning-200', 'chip' => 'bg-warning-50 text-warning-700', 'date' => 'text-warning-700'],
        'primary' => ['border' => 'border-neutral-200', 'chip' => 'bg-primary-50 text-primary-700', 'date' => 'text-neutral-800'],
        'success' => ['border' => 'border-success-200', 'chip' => 'bg-success-50 text-success-700', 'date' => 'text-success-700'],
    ];
@endphp

<div class="flex flex-col min-h-[100dvh] page-bg">

    <a href="#main-content"
       class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-toast focus:rounded-md focus:border focus:border-primary-200 focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-primary-700">
        Skip to content
    </a>

    <x-ui.page-header logo :menu="false">
        <x-slot:actions>
            <div class="relative">
                <button type="button" id="notif-btn"
                        class="relative inline-flex items-center justify-center transition bg-white border rounded-md w-11 h-11 text-neutral-700 border-neutral-300 hover:bg-neutral-50 hover:border-neutral-400"
                        aria-haspopup="true" aria-expanded="false"
                        aria-label="Notifications ({{ $notifications->count() }})">
                    <i class="text-lg fas fa-bell" aria-hidden="true"></i>
                    @if($bellAlert)
                        <span class="absolute top-2 right-2.5 w-2 h-2 rounded-full bg-danger-600 ring-2 ring-white" data-bell-alert aria-hidden="true"></span>
                    @endif
                </button>

                <div id="notif-panel"
                     class="absolute right-0 z-overlay mt-2 hidden w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-xl border border-neutral-200 bg-white shadow-pop sm:w-96">
                    <div class="flex items-center justify-between px-4 py-3 border-b border-neutral-200 bg-neutral-50">
                        <p class="text-base font-semibold text-neutral-900">Notifications</p>
                        <button type="button" id="notif-close"
                                class="grid transition rounded-md w-9 h-9 place-items-center text-neutral-600 hover:bg-neutral-200 hover:text-neutral-900"
                                aria-label="Close notifications">
                            <i class="text-base fas fa-times" aria-hidden="true"></i>
                        </button>
                    </div>

                    @if($notifications->isEmpty())
                        <div class="px-4 py-10 text-center">
                            <span class="grid w-12 h-12 mx-auto mb-3 border rounded-xl bg-neutral-50 border-neutral-200 place-items-center">
                                <i class="text-lg fas fa-bell-slash text-neutral-400" aria-hidden="true"></i>
                            </span>
                            <p class="text-base font-semibold text-neutral-800">No notifications yet</p>
                            <p class="mt-1 text-sm text-neutral-600">Return reminders will show up here.</p>
                        </div>
                    @else
                        <ul class="overflow-y-auto divide-y max-h-80 divide-neutral-200">
                            @foreach($notifications as $notification)
                                <li class="px-4 py-3 transition hover:bg-neutral-50">
                                    <p class="text-sm leading-relaxed text-neutral-800 text-pretty">{{ $notification->message }}</p>
                                    <p class="mt-1 text-xs text-neutral-600">
                                        {{ \Carbon\Carbon::parse($notification->send_date ?? $notification->created_at)->diffForHumans() }}
                                    </p>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>

            <div class="relative">
                <button type="button" id="user-btn"
                        class="inline-flex items-center gap-2 h-9 pl-1.5 pr-2.5 rounded-[9px] border border-neutral-200 bg-white text-[13px] font-medium text-neutral-700 whitespace-nowrap transition hover:bg-neutral-50"
                        aria-haspopup="true" aria-expanded="false" aria-controls="user-panel">
                    <span class="grid w-[22px] h-[22px] rounded-full bg-primary-100 text-primary-700 text-[10px] font-semibold place-items-center" aria-hidden="true">{{ $initials }}</span>
                    {{ $firstName }}
                </button>
                <div id="user-panel" class="absolute right-0 z-overlay mt-2 hidden w-60 overflow-hidden rounded-xl border border-neutral-200 bg-white shadow-pop">
                    <div class="px-4 py-3 border-b border-neutral-200">
                        <p class="text-[11px] font-semibold tracking-wider uppercase text-neutral-500">Profile</p>
                        <p class="mt-1 text-sm font-semibold truncate text-neutral-900">{{ $user->name }}</p>
                        <p class="text-xs truncate text-neutral-600" title="{{ $user->email }}">{{ $user->email }}</p>
                        <p class="text-xs text-neutral-600">{{ $user->user_type }}</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="flex items-center w-full gap-2 px-4 py-3 text-sm text-left min-h-[44px] text-neutral-700 hover:bg-neutral-100">
                            <i class="text-sm fas fa-right-from-bracket text-neutral-600" aria-hidden="true"></i> Log out
                        </button>
                    </form>
                </div>
            </div>
        </x-slot:actions>
    </x-ui.page-header>

    <main id="main-content" class="flex-1 w-full p-4 mx-auto space-y-5 sm:p-6 max-w-content">

        <section class="p-5 text-white anim-rise rounded-xl bg-[oklch(0.32_0.09_262)] sm:p-6">
            <div class="flex flex-wrap items-end justify-between gap-6">
                <div class="min-w-0">
                    <p class="text-xs font-semibold tracking-widest uppercase text-white/60">Your standing</p>
                    <h2 class="mt-2 text-2xl font-semibold text-balance">{{ $headline }}</h2>
                    <p class="mt-1 text-base {{ $overdueCount > 0 ? 'text-danger-200' : 'text-white/70' }} text-pretty">{{ $subline }}</p>
                </div>
                <dl class="flex overflow-hidden rounded-lg bg-white/10">
                    <div class="px-5 py-3 min-w-[6.5rem]">
                        <dd class="text-2xl font-semibold tabular-nums {{ $unitsHeld > 0 ? 'text-white' : 'text-white/50' }}">{{ $unitsHeld }}</dd>
                        <dt class="text-sm text-white/70">units held</dt>
                    </div>
                    <div class="px-5 py-3 min-w-[6.5rem] border-l border-white/10">
                        <dd class="text-2xl font-semibold tabular-nums {{ $overdueCount > 0 ? 'text-[oklch(0.78_0.14_25)]' : 'text-white/50' }}">{{ $overdueCount }}</dd>
                        <dt class="text-sm text-white/70">overdue</dt>
                    </div>
                    <div class="px-5 py-3 min-w-[6.5rem] border-l border-white/10">
                        <dd class="text-2xl font-semibold tabular-nums {{ $waitingCount > 0 ? 'text-[oklch(0.86_0.13_85)]' : 'text-white/50' }}">{{ $waitingCount }}</dd>
                        <dt class="text-sm text-white/70">awaiting reply</dt>
                    </div>
                </dl>
            </div>
        </section>

        <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-start">

            <section aria-labelledby="agenda-heading" class="min-w-0 space-y-3 anim-rise [animation-delay:70ms]">
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                    <h2 id="agenda-heading" class="text-lg font-semibold text-neutral-900">What needs doing</h2>
                    <p class="text-sm text-neutral-600">
                        {{ count($agenda) }} open {{ str('item')->plural(count($agenda)) }}
                    </p>
                </div>

                <div>
                @php $previousDate = null; @endphp
                @forelse($agenda as $item)
                    @php
                        $tone = $tones[$item['tone']] ?? $tones['primary'];
                        $dateKey = $item['date']?->toDateString();
                        $showDate = $dateKey === null || $dateKey !== $previousDate;
                        $previousDate = $dateKey;
                    @endphp
                    <article class="grid grid-cols-[3.25rem_minmax(0,1fr)] gap-3 sm:gap-4" data-agenda-row>
                        <div class="flex flex-col items-center {{ $showDate ? 'pt-4' : '' }}" data-agenda-rail>
                            @if($showDate)
                                <span class="text-xs font-semibold tracking-wider uppercase text-neutral-500">
                                    {{ $item['date']?->format('M') ?? '—' }}
                                </span>
                                <span class="text-xl font-semibold leading-tight tabular-nums {{ $tone['date'] }}">
                                    {{ $item['date']?->format('d') ?? '' }}
                                </span>
                            @endif
                            <span class="flex-1 w-0.5 {{ $showDate ? 'mt-2' : '' }} rounded bg-neutral-200" aria-hidden="true" data-agenda-line></span>
                        </div>

                        <div class="pb-3">
                            <div class="flex flex-wrap items-start justify-between gap-4 p-4 bg-white border rounded-xl {{ $tone['border'] }}">
                                <div class="min-w-0 flex-1 basis-56">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded px-2 py-0.5 text-xs font-bold uppercase tracking-wider {{ $tone['chip'] }}">
                                            {{ $item['tag'] }}
                                        </span>
                                        <span class="text-sm text-neutral-600">{{ $item['when'] }}</span>
                                    </div>
                                    <h3 class="mt-1.5 text-base font-semibold text-neutral-900 text-pretty">{{ $item['title'] }}</h3>
                                    @if(! empty($item['items']))
                                        <ul class="mt-1 text-[13px] leading-relaxed text-neutral-500" data-booking-items>
                                            @foreach($item['items'] as $line)
                                                <li>{{ $line['name'] }} ×{{ $line['quantity'] }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    <p class="mt-1 text-sm leading-relaxed text-neutral-600 text-pretty">{{ $item['detail'] }}</p>
                                </div>

                                <div class="max-w-full shrink-0">
                                    @if($item['kind'] === 'pending' && ! empty($item['batch']))
                                        <div class="space-y-2" data-request-batch="{{ $item['batch'] }}">
                                            <ul class="space-y-1.5">
                                                @foreach($item['lines'] as $line)
                                                    <li class="flex flex-wrap items-center justify-end text-sm gap-x-2 gap-y-1" data-request-line>
                                                        <span class="w-full text-right sm:w-auto sm:mr-1 text-neutral-800">{{ $line->equipment->equipment_name ?? 'Equipment' }} ×{{ $line->quantity }}</span>
                                                        <button type="button"
                                                                class="inline-flex min-h-[36px] items-center gap-1.5 rounded-md border border-neutral-300 bg-white px-2.5 py-1.5 text-sm font-semibold text-neutral-700 hover:bg-neutral-50"
                                                                data-request-edit
                                                                data-id="{{ $line->id }}"
                                                                data-equipment="{{ $line->equipment?->equipment_name }}"
                                                                data-quantity="{{ $line->quantity }}"
                                                                data-remarks="{{ $line->remarks }}"
                                                                data-available="{{ $line->equipment?->available_quantity }}"
                                                                data-loan-note="{{ $line->equipment?->borrowerReturnNote() }}"
                                                                aria-label="Edit {{ $line->equipment->equipment_name ?? 'item' }}">
                                                            <i class="text-xs fas fa-pen" aria-hidden="true"></i> Edit
                                                        </button>
                                                        <button type="button"
                                                                class="inline-flex min-h-[36px] items-center gap-1.5 rounded-md border border-neutral-300 bg-white px-2.5 py-1.5 text-sm font-semibold text-neutral-700 hover:border-danger-300 hover:bg-danger-50 hover:text-danger-700"
                                                                data-request-withdraw
                                                                data-id="{{ $line->id }}"
                                                                data-label="{{ ($line->equipment->equipment_name ?? 'This item').' ×'.$line->quantity }}"
                                                                data-url="{{ route('borrower.request.destroy', $line->id) }}"
                                                                aria-label="Withdraw {{ $line->equipment->equipment_name ?? 'item' }}">
                                                            <i class="text-xs fas fa-times" aria-hidden="true"></i> Withdraw
                                                        </button>
                                                    </li>
                                                @endforeach
                                            </ul>
                                            <div class="flex justify-end">
                                                <button type="button"
                                                        class="inline-flex min-h-[40px] items-center gap-2 rounded-md border border-danger-200 bg-white px-3.5 py-2 text-sm font-semibold text-danger-700 hover:bg-danger-50"
                                                        data-request-withdraw
                                                        data-label="All {{ count($item['lines']) }} items in this request"
                                                        data-url="{{ route('borrower.request.batch.destroy', $item['batch']) }}">
                                                    <i class="text-sm fas fa-times" aria-hidden="true"></i> Withdraw all
                                                </button>
                                            </div>
                                        </div>
                                    @elseif($item['kind'] === 'pending')
                                        <div class="flex items-center gap-2">
                                            <button type="button"
                                                    class="inline-flex min-h-[40px] items-center gap-2 rounded-md border border-neutral-300 bg-white px-3.5 py-2 text-sm font-semibold text-neutral-700 hover:bg-neutral-50"
                                                    data-request-edit
                                                    data-id="{{ $item['id'] }}"
                                                    data-equipment="{{ $requests->firstWhere('id', $item['id'])?->equipment?->equipment_name }}"
                                                    data-quantity="{{ $requests->firstWhere('id', $item['id'])?->quantity }}"
                                                    data-remarks="{{ $requests->firstWhere('id', $item['id'])?->remarks }}"
                                                    data-available="{{ $requests->firstWhere('id', $item['id'])?->equipment?->available_quantity }}"
                                                    data-loan-note="{{ $requests->firstWhere('id', $item['id'])?->equipment?->borrowerReturnNote() }}">
                                                <i class="text-sm fas fa-pen" aria-hidden="true"></i> Edit
                                            </button>
                                            <button type="button"
                                                    class="inline-flex min-h-[40px] items-center gap-2 rounded-md border border-neutral-300 bg-white px-3.5 py-2 text-sm font-semibold text-neutral-700 hover:border-danger-300 hover:bg-danger-50 hover:text-danger-700"
                                                    data-request-withdraw
                                                    data-id="{{ $item['id'] }}"
                                                    data-label="{{ $item['title'] }}"
                                                    data-url="{{ route('borrower.request.destroy', $item['id']) }}">
                                                <i class="text-sm fas fa-times" aria-hidden="true"></i> Withdraw
                                            </button>
                                        </div>
                                    @elseif($item['url'])
                                        <a href="{{ $item['url'] }}" target="_blank" rel="noopener"
                                           class="inline-flex min-h-[40px] items-center gap-2 rounded-md border border-neutral-300 bg-white px-3.5 py-2 text-sm font-semibold text-neutral-700 hover:bg-neutral-50">
                                            <i class="text-sm fas fa-print" aria-hidden="true"></i> {{ $item['action'] }}
                                        </a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="px-6 py-12 text-center bg-white border border-dashed rounded-xl border-neutral-300">
                        <span class="grid w-14 h-14 mx-auto mb-3 border rounded-2xl bg-neutral-50 border-neutral-200 place-items-center">
                            <i class="text-xl fas fa-check text-success-600" aria-hidden="true"></i>
                        </span>
                        <p class="text-lg font-semibold text-neutral-800">Nothing outstanding</p>
                        <p class="max-w-sm mx-auto mt-1 text-base text-neutral-600 text-pretty">
                            You have nothing borrowed and nothing waiting. Request something from the shelf when you need it.
                        </p>
                        <button type="button" data-modal-open="request-modal" class="mt-5 btn-primary">
                            <i class="text-base fas fa-plus" aria-hidden="true"></i> Request equipment
                        </button>
                    </div>
                @endforelse
                </div>

                @if(count($history) > 0)
                    <div class="pt-1">
                        <button type="button" id="history-toggle" aria-expanded="false" aria-controls="history-panel"
                                class="inline-flex items-center gap-2 py-1 text-sm font-semibold rounded text-neutral-600 hover:text-neutral-900">
                            <span class="text-[10px]" data-history-caret aria-hidden="true">▶</span>
                            <span id="history-label">Show earlier activity ({{ count($history) }})</span>
                        </button>

                        <div id="history-panel" hidden class="mt-3 overflow-hidden bg-white border divide-y rounded-xl border-neutral-200 divide-neutral-200">
                            @foreach($history as $entry)
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5">
                                    <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ ['danger' => 'bg-danger-600', 'neutral' => 'bg-neutral-400'][$entry['tone']] ?? 'bg-success-600' }}" aria-hidden="true"></span>
                                    <span class="text-sm font-medium truncate text-neutral-900">{{ $entry['title'] }}</span>
                                    <span class="flex-1 min-w-0 text-sm text-neutral-600 text-pretty">{{ $entry['note'] }}</span>
                                    <span class="text-sm shrink-0 text-neutral-500 tabular-nums">{{ $entry['when']?->format('M j') ?? '' }}</span>
                                    @if($entry['receipt'])
                                        <a href="{{ $entry['receipt'] }}" target="_blank" rel="noopener"
                                           class="text-sm font-semibold shrink-0 text-primary-700 hover:text-primary-800">Slip</a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </section>

            <aside class="space-y-4 min-w-0 anim-rise [animation-delay:140ms] lg:sticky lg:top-24">
                <button type="button" data-modal-open="request-modal"
                        class="flex w-full items-center justify-center gap-2 rounded-xl bg-primary-600 px-5 py-3.5 text-base font-semibold text-white transition hover:bg-primary-700">
                    <i class="text-base fas fa-plus" aria-hidden="true"></i> Request equipment
                </button>

                <section aria-labelledby="shelf-heading" class="overflow-hidden bg-white border rounded-xl border-neutral-200">
                    <div class="flex items-baseline justify-between gap-3 px-4 py-3 border-b border-neutral-200">
                        <h2 id="shelf-heading" class="text-base font-semibold text-neutral-900">On the shelf now</h2>
                        <span class="text-sm text-neutral-600" data-shelf-count>{{ $lendableCount }} of {{ $equipments->count() }} types</span>
                    </div>

                    @forelse($shelf as $item)
                        @php
                            $none = $item->available_quantity < 1;
                            $ratio = $shelfRatio($item);
                            $percent = round($ratio * 100);
                            $barTone = $none ? 'bg-danger-500' : ($ratio <= 0.3 ? 'bg-warning-500' : 'bg-success-500');
                        @endphp
                        <button type="button" @disabled($none) @if($loop->index >= $shelfLimit) hidden data-shelf-extra @endif
                                data-request-equipment="{{ $item->id }}"
                                class="flex w-full items-center gap-3 border-b border-neutral-100 px-4 py-2.5 text-left transition {{ $shelf->count() > $shelfLimit ? '' : 'last:border-b-0' }} disabled:cursor-not-allowed enabled:hover:bg-neutral-50">
                            <span class="flex-1 min-w-0">
                                <span class="block text-sm font-medium truncate {{ $none ? 'text-neutral-500' : 'text-neutral-900' }}">{{ $item->equipment_name }}</span>
                                <span class="block text-xs truncate">
                                    <span class="{{ $none ? 'text-danger-700' : 'text-neutral-600' }}">{{ $none ? 'None left' : $item->available_quantity.' of '.$item->quantity.' free' }}</span>
                                    @if($item->category)
                                        <span class="text-neutral-500" data-shelf-category>· {{ $item->category }}</span>
                                    @endif
                                </span>
                            </span>
                            <span class="w-[42px] h-1 overflow-hidden rounded-full shrink-0 bg-[oklch(0.94_0.006_258)]" aria-hidden="true" data-shelf-track>
                                <span class="block h-full rounded-full {{ $barTone }}" style="width: {{ max($percent, 0) }}%"></span>
                            </span>
                        </button>
                    @empty
                        <p class="px-4 py-8 text-sm text-center text-neutral-600">No equipment has been added yet.</p>
                    @endforelse

                    @if($shelf->count() > $shelfLimit)
                        <button type="button" id="shelf-more" aria-expanded="false"
                                class="w-full px-4 py-2.5 text-sm font-semibold text-left text-primary-700 hover:bg-neutral-50 hover:text-primary-800">
                            See all {{ $shelf->count() }} →
                        </button>
                    @endif
                </section>

                <section class="p-4 space-y-2 bg-white border rounded-xl border-neutral-200">
                    <h2 class="text-xs font-semibold tracking-widest uppercase text-neutral-600">Equipment room</h2>
                    @php($officeHours = \App\Support\OfficeHours::fromConfig())
                    <p class="text-sm font-medium text-neutral-900">Open {{ $officeHours->timeRange() }}, {{ $officeHours->dayRange(short: true) }}</p>
                    <p class="text-sm text-neutral-600 break-words">Bring your student or faculty ID when collecting.</p>
                    <a href="{{ route('legal.terms') }}" class="inline-block text-sm font-semibold text-primary-700 hover:text-primary-800">
                        Borrowing rules →
                    </a>
                </section>
            </aside>
        </div>
    </main>
</div>

@include('components.instructor.request-item-modal')
@include('components.instructor.update-request-modal')

<form id="withdraw-form" method="POST" action="" class="hidden">
    @csrf
    @method('DELETE')
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const notifBtn = document.getElementById('notif-btn');
    const notifPanel = document.getElementById('notif-panel');
    if (notifBtn && notifPanel) {
        const setOpen = function (open) {
            notifPanel.hidden = !open;
            notifPanel.classList.toggle('hidden', !open);
            notifBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        };

        notifBtn.addEventListener('click', function () {
            setOpen(notifPanel.classList.contains('hidden'));
        });
        document.getElementById('notif-close')?.addEventListener('click', function () { setOpen(false); });
        document.addEventListener('click', function (event) {
            if (!notifBtn.contains(event.target) && !notifPanel.contains(event.target)) setOpen(false);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') setOpen(false);
        });
    }

    const historyToggle = document.getElementById('history-toggle');
    if (historyToggle) {
        const panel = document.getElementById('history-panel');
        const label = document.getElementById('history-label');
        const count = label.textContent.match(/\((\d+)\)/)?.[1] || '';
        historyToggle.addEventListener('click', function () {
            const open = panel.hidden;
            panel.hidden = !open;
            historyToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            historyToggle.querySelector('[data-history-caret]').textContent = open ? '▼' : '▶';
            label.textContent = (open ? 'Hide' : 'Show') + ' earlier activity (' + count + ')';
        });
    }

    const requestForm = document.getElementById('request-form');
    if (requestForm) {
        const MAX_ITEMS = 10;
        const remarks = document.getElementById('request-remarks');
        const submit = requestForm.querySelector('[data-request-submit]');
        const hint = requestForm.querySelector('[data-request-hint]');
        const previewText = requestForm.querySelector('[data-request-preview-text]');
        const previewDot = requestForm.querySelector('[data-request-preview-dot]');
        const loanNote = requestForm.querySelector('[data-request-loan-note]');
        const loanNoteText = requestForm.querySelector('[data-request-loan-note-text]');
        const loanNoteIcon = requestForm.querySelector('[data-request-loan-note-icon]');
        const selectedBox = requestForm.querySelector('[data-request-selected]');
        const selectedList = requestForm.querySelector('[data-request-selected-list]');
        const countLabel = requestForm.querySelector('[data-request-count]');
        const noteIcons = { returnable: 'fa-rotate-left', time_limited: 'fa-clock', non_returnable: 'fa-box-open' };
        let lastPicked = null;

        const boxes = function () { return Array.from(requestForm.querySelectorAll('.request-equipment')); };
        const rowOf = function (box) { return box.closest('[data-request-item]'); };
        const qtyOf = function (box) { return rowOf(box).querySelector('input[type="number"]'); };
        const stepperOf = function (box) { return rowOf(box).querySelector('[data-request-stepper]'); };

        function sync() {
            const picked = boxes().filter(function (box) { return box.checked; });
            let quantitiesOk = true;
            let units = 0;

            boxes().forEach(function (box) {
                const stepper = stepperOf(box);
                if (!stepper) return;
                stepper.classList.toggle('hidden', !box.checked);
                stepper.classList.toggle('flex', box.checked);
                qtyOf(box).disabled = !box.checked;
                if (!box.checked) {
                    box.disabled = picked.length >= MAX_ITEMS;
                    return;
                }
                const qty = parseInt(qtyOf(box).value, 10);
                const max = parseInt(box.dataset.available, 10) || 0;
                if (isNaN(qty) || qty < 1 || qty > max) quantitiesOk = false;
                else units += qty;
            });

            selectedBox.hidden = picked.length === 0;
            countLabel.textContent = picked.length;
            selectedList.replaceChildren.apply(selectedList, picked.map(function (box) {
                const li = document.createElement('li');
                li.className = 'inline-flex items-center gap-1.5 rounded-full border border-primary-200 bg-white px-3 py-1 text-sm text-neutral-800';
                li.textContent = box.dataset.name + ' ×' + (qtyOf(box).value || '?') + ' ';
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.dataset.requestRemove = box.value;
                remove.setAttribute('aria-label', 'Remove ' + box.dataset.name);
                remove.className = 'grid w-6 h-6 rounded-full place-items-center text-neutral-600 hover:bg-neutral-100';
                remove.innerHTML = '<i class="text-xs fas fa-times" aria-hidden="true"></i>';
                li.appendChild(remove);
                return li;
            }));

            const noteFrom = (lastPicked && lastPicked.checked) ? lastPicked : picked[0];
            loanNote.classList.toggle('hidden', !noteFrom);
            loanNote.classList.toggle('flex', !!noteFrom);
            if (noteFrom) {
                loanNoteText.textContent = noteFrom.dataset.name + ': ' + (noteFrom.dataset.loanNote || '');
                loanNoteIcon.className = 'text-sm fas ' + (noteIcons[noteFrom.dataset.loanType] || noteIcons.returnable) + ' text-neutral-600';
            }

            const purposeOk = remarks.value.trim().length > 3;
            const ok = picked.length > 0 && quantitiesOk && purposeOk;

            if (picked.length === 0) {
                previewText.textContent = 'Pick one or more items from the list';
                previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-neutral-400';
            } else if (!quantitiesOk) {
                previewText.textContent = 'Check the quantities — each must be within what is free';
                previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-danger-600';
            } else {
                previewText.textContent = 'Asking for ' + picked.length + ' ' + (picked.length === 1 ? 'item' : 'items')
                    + ', ' + units + ' ' + (units === 1 ? 'unit' : 'units') + ' in all';
                previewDot.className = 'w-2 h-2 rounded-full shrink-0 bg-success-600';
            }

            submit.disabled = !ok;
            hint.textContent = picked.length === 0 ? 'Choose what you need'
                : !quantitiesOk ? 'Fix the quantities'
                : !purposeOk ? 'Say what it is for'
                : picked.length >= MAX_ITEMS ? 'That is the 10-item limit'
                : 'Nothing is held until an admin approves it';
            hint.classList.toggle('text-danger-700', !ok);
            hint.classList.toggle('text-neutral-600', ok);
        }

        requestForm.addEventListener('change', function (event) {
            if (event.target.matches('.request-equipment')) lastPicked = event.target;
            sync();
        });
        requestForm.addEventListener('input', sync);
        requestForm.addEventListener('click', function (event) {
            const remove = event.target.closest('[data-request-remove]');
            if (remove) {
                const box = requestForm.querySelector('.request-equipment[value="' + remove.dataset.requestRemove + '"]');
                if (box) box.checked = false;
                sync();
                return;
            }
            const step = event.target.closest('[data-request-step]');
            if (!step) return;
            const box = step.closest('[data-request-item]').querySelector('.request-equipment');
            const max = parseInt(box.dataset.available, 10) || 1;
            const field = qtyOf(box);
            field.value = Math.min(Math.max(1, (parseInt(field.value, 10) || 0) + parseInt(step.dataset.requestStep, 10)), max);
            sync();
        });

        document.addEventListener('click', function (event) {
            const trigger = event.target.closest('[data-request-equipment]');
            if (!trigger) return;
            const box = requestForm.querySelector('.request-equipment[value="' + trigger.getAttribute('data-request-equipment') + '"]');
            if (box && !box.disabled && !box.checked) {
                box.checked = true;
                qtyOf(box).value = 1;
                lastPicked = box;
            }
            sync();
            window.appUI.openModal('request-modal');
        });

        // "Upload list": the server matches the sheet; here the items are only ticked. The borrower still presses Send.
        const sheetInput = requestForm.querySelector('[data-sheet-file]');
        const sheetResult = requestForm.querySelector('[data-sheet-result]');
        function showSheet(message, warnings, tone) {
            const note = document.createElement('p');
            note.className = 'mt-1 font-medium ' + (tone === 'error' ? 'text-danger-700' : 'text-neutral-800');
            note.textContent = message;
            const list = document.createElement('ul');
            list.className = 'mt-1 space-y-0.5 text-warning-800 list-disc pl-5';
            warnings.forEach(function (text) {
                const item = document.createElement('li');
                item.textContent = text;
                list.appendChild(item);
            });
            sheetResult.replaceChildren(note);
            if (warnings.length) sheetResult.appendChild(list);
            sheetResult.hidden = false;
        }
        sheetInput?.addEventListener('change', function () {
            if (!sheetInput.files.length) return;
            const body = new FormData();
            body.append('file', sheetInput.files[0]);
            body.append('_token', requestForm.querySelector('input[name="_token"]').value);
            showSheet('Reading the list…', [], 'info');
            fetch(sheetInput.dataset.url, { method: 'POST', body: body, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (response) { return response.json().then(function (json) { return { ok: response.ok, json: json }; }); })
                .then(function (result) {
                    if (!result.ok) { showSheet(result.json.message || 'That file could not be read.', [], 'error'); return; }
                    const warnings = result.json.warnings.slice();
                    let ticked = 0;
                    result.json.items.forEach(function (item) {
                        const box = requestForm.querySelector('.request-equipment[value="' + item.id + '"]');
                        if (!box || (box.disabled && !box.checked)) {
                            warnings.push((box ? box.dataset.name : 'Item #' + item.id) + ' could not be ticked here.');
                            return;
                        }
                        box.checked = true;
                        qtyOf(box).disabled = false;
                        qtyOf(box).value = item.quantity;
                        lastPicked = box;
                        ticked++;
                        sync();
                    });
                    sync();
                    showSheet(ticked
                        ? 'Ticked ' + ticked + ' ' + (ticked === 1 ? 'item' : 'items') + ' from the sheet. Check them and say what they are for, then send.'
                        : 'Nothing from the sheet could be ticked.', warnings, ticked ? 'info' : 'error');
                })
                .catch(function () { showSheet('That file could not be uploaded. Try again.', [], 'error'); })
                .finally(function () { sheetInput.value = ''; });
        });

        sync();
        if (requestForm.querySelector('[data-request-item-error], [data-request-error]')) {
            window.appUI.openModal('request-modal');
        }
    }

    const editForm = document.getElementById('edit-request-form');
    if (editForm) {
        const quantity = document.getElementById('edit-request-quantity');
        const submit = editForm.querySelector('[data-edit-request-submit]');
        const hint = editForm.querySelector('[data-edit-request-hint]');
        const maxNote = editForm.querySelector('[data-edit-request-max]');
        let available = 0;

        function sync() {
            const qty = parseInt(quantity.value, 10);
            const ok = !isNaN(qty) && qty >= 1 && qty <= available;
            quantity.max = Math.max(available, 1);
            maxNote.textContent = '(max ' + available + ')';
            submit.disabled = !ok;
            hint.textContent = ok ? 'The office sees the change straight away' : 'Only ' + available + ' available right now';
            hint.classList.toggle('text-danger-700', !ok);
            hint.classList.toggle('text-neutral-600', ok);
        }

        quantity.addEventListener('input', sync);

        document.addEventListener('click', function (event) {
            const trigger = event.target.closest('[data-request-edit]');
            if (!trigger) return;
            available = parseInt(trigger.dataset.available, 10) || 0;
            document.getElementById('edit-request-id').value = trigger.dataset.id;
            document.getElementById('edit-request-equipment').textContent = trigger.dataset.equipment || '';
            document.getElementById('edit-request-loan-note').textContent = trigger.dataset.loanNote || '';
            quantity.value = trigger.dataset.quantity || 1;
            document.getElementById('edit-request-remarks').value = trigger.dataset.remarks || '';
            sync();
            window.appUI.openModal('edit-request-modal');
        });
    }

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-request-withdraw]');
        if (!trigger) return;
        const form = document.getElementById('withdraw-form');
        form.action = trigger.dataset.url;

        window.showConfirm({
            title: 'Withdraw this request?',
            text: trigger.dataset.label + ' will be removed from the queue. Nothing was held for you, so nothing changes on the shelf.',
            icon: 'warning',
            confirmText: 'Yes, withdraw',
        }).then(function (result) {
            if (result.isConfirmed) form.submit();
        });
    });

    const userBtn = document.getElementById('user-btn');
    const userPanel = document.getElementById('user-panel');
    if (userBtn && userPanel) {
        const setUserOpen = function (open) {
            userPanel.classList.toggle('hidden', !open);
            userBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        };
        userBtn.addEventListener('click', function () {
            setUserOpen(userPanel.classList.contains('hidden'));
        });
        document.addEventListener('click', function (event) {
            if (!userBtn.contains(event.target) && !userPanel.contains(event.target)) setUserOpen(false);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !userPanel.classList.contains('hidden')) {
                setUserOpen(false);
                userBtn.focus();
            }
        });
    }

    document.getElementById('shelf-more')?.addEventListener('click', function () {
        document.querySelectorAll('[data-shelf-extra]').forEach(function (row) { row.hidden = false; });
        this.remove();
    });
});
</script>
@endsection
