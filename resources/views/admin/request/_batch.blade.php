@php
    $first = $group->first();
    $standing = $queue[$first->id] ?? [];
    $waited = $first->requested_date
        ? (int) $first->requested_date->startOfDay()->diffInDays(now()->startOfDay())
        : 0;
    $blocked = $group->reject(fn ($line) => $line->canBeFilled());
    $who = $first->user->name ?? 'Deleted user';
@endphp

<article data-request-batch="{{ $code }}"
         class="bg-white border rounded-xl border-neutral-200 border-l-[3px] {{ $blocked->isEmpty() ? 'border-l-primary-500' : 'border-l-danger-500' }}">
    <div class="flex flex-wrap items-start justify-between list-row hover:bg-white">
        <div class="flex-1 min-w-0 basis-80">
            <p class="list-meta">
                <span class="text-base font-semibold text-neutral-900">{{ $group->count() }} items requested together</span>
                <span class="list-clip" title="{{ $who }}">{{ $who }}</span>
                @if($first->user)<span class="whitespace-nowrap">{{ $first->user->user_type }}</span>@endif
                <span class="whitespace-nowrap">asked {{ $waited === 0 ? 'today' : $waited.' '.str('day')->plural($waited).' ago' }}</span>
                <span class="font-mono">{{ $code }}</span>
            </p>
            <p class="list-meta" data-borrower-standing>
                @if(($standing['units_out'] ?? 0) > 0)
                    <span class="text-neutral-700 tabular-nums">Holding {{ $standing['units_out'] }} {{ str('unit')->plural($standing['units_out']) }}</span>
                @else
                    <span>Nothing out right now</span>
                @endif
                @if(($standing['overdue_loans'] ?? 0) > 0)
                    <span class="inline-flex items-center gap-1.5 rounded-md bg-danger-50 px-2 py-0.5 font-semibold text-danger-700">
                        <span class="w-1.5 h-1.5 rounded-full bg-danger-600" aria-hidden="true"></span>
                        {{ $standing['overdue_loans'] }} overdue
                    </span>
                @endif
            </p>
            <x-ui.clamp label="Purpose:">{{ $first->remarks ?: 'No reason given for the request.' }}</x-ui.clamp>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <button type="button"
                    class="row-action hover:border-danger-300 hover:bg-danger-50 hover:text-danger-700"
                    data-decline-trigger
                    data-batch="{{ $code }}"
                    data-summary="All {{ $group->count() }} items · {{ $who }}">
                <i class="text-sm fas fa-times" aria-hidden="true"></i> Decline all
            </button>
            <form method="POST" action="{{ route('admin.request.batch.approve') }}" class="js-approve-form" id="approve-all-{{ $code }}"
                  data-confirm-lines="{{ json_encode($group->map(fn ($line) => ['id' => $line->id, 'text' => $line->approvalLine()])->values()) }}">
                @csrf
                <input type="hidden" name="batch_code" value="{{ $code }}">
                <button type="submit"
                        title="{{ $blocked->isEmpty() ? 'Approve every item in one go' : 'Some items cannot be filled — approving all will be refused' }}"
                        class="inline-flex min-h-[40px] items-center gap-2 rounded-md bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">
                    <i class="text-sm fas fa-check-double" aria-hidden="true"></i> Approve all
                </button>
            </form>
        </div>
    </div>

    <ul class="mx-4 mb-2 border divide-y rounded-lg sm:mx-5 border-neutral-200 divide-neutral-200" data-batch-lines>
        @foreach($group as $line)
            @php
                $context = $queue[$line->id] ?? [];
                $fillable = $line->canBeFilled();
                $equipment = $line->equipment;
                $retired = $equipment?->isRetired() ?? false;
                $label = ($equipment->equipment_name ?? 'Deleted equipment').' ×'.$line->quantity;
            @endphp
            <li class="px-3 py-1.5" data-batch-line="{{ $line->id }}">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                    <p class="flex-1 min-w-0 list-meta basis-64">
                        <span class="font-semibold text-neutral-900 list-clip" title="{{ $label }}">
                            {{ $equipment->equipment_name ?? 'Deleted equipment' }}
                            <span class="font-normal text-neutral-700">×{{ $line->quantity }} {{ $equipment->unit ?? '' }}</span>
                        </span>
                        @if($line->location)<span><x-admin.location-tag :location="$line->location" /></span>@endif
                        <span class="tabular-nums {{ $fillable ? '' : 'font-semibold text-danger-700' }}" data-line-stock>
                            @if($retired)
                                {{ $equipment->equipment_name }} is retired
                            @elseif($fillable)
                                {{ $context['leaves'] ?? 0 }} of {{ $context['total'] ?? 0 }} left after approval
                            @else
                                Only {{ $context['available'] ?? 0 }} of {{ $context['total'] ?? 0 }} available
                            @endif
                        </span>
                        @if($equipment && ! $equipment->isReturnable())<span>{{ $equipment->loanTypeLabel() }}</span>@endif
                    </p>
                    <div class="flex items-center gap-2">
                        <button type="button"
                                class="row-action hover:border-danger-300 hover:bg-danger-50 hover:text-danger-700"
                                data-decline-trigger data-id="{{ $line->id }}" data-summary="{{ $label.' · '.$who }}"
                                aria-label="Decline {{ $label }}">
                            <i class="text-xs fas fa-times" aria-hidden="true"></i> Decline
                        </button>
                        <form method="POST" action="{{ route('admin.request.approve') }}" class="js-approve-form"
                              data-confirm-lines="{{ json_encode([['id' => $line->id, 'text' => $line->approvalLine()]]) }}">
                            @csrf
                            <input type="hidden" name="id" value="{{ $line->id }}">
                            <input type="hidden" name="released_units" data-copy-released="{{ $line->id }}">
                            <button type="submit" @disabled(! $fillable) aria-label="Approve {{ $label }}"
                                    class="inline-flex min-h-[40px] items-center gap-1.5 rounded-md bg-primary-600 px-3 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:bg-neutral-300">
                                <i class="text-xs fas fa-check" aria-hidden="true"></i> {{ $fillable ? 'Approve' : ($retired ? 'Retired' : "Can't fill") }}
                            </button>
                        </form>
                    </div>
                </div>
                @if($equipment)
                    <details class="group">
                        <summary class="inline-flex min-h-[40px] cursor-pointer items-center gap-1.5 text-sm font-semibold text-primary-700 hover:text-primary-800">
                            <i class="text-xs transition fas fa-chevron-right group-open:rotate-90" aria-hidden="true"></i>
                            Item facts and units to release
                        </summary>
                        <div class="pt-1 pb-2 space-y-3">
                            @include('admin.request._line_details', ['line' => $line, 'context' => $context])
                            <x-admin.released-units-field :item="$equipment" name="released[{{ $line->id }}]" id="released-{{ $line->id }}"
                                                          form="approve-all-{{ $code }}" :quantity="$line->quantity" :line-id="$line->id" />
                        </div>
                    </details>
                @endif
            </li>
        @endforeach
    </ul>
</article>
