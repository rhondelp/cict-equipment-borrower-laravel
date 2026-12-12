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
    <div class="flex flex-wrap items-start justify-between gap-4 px-5 pt-4">
        <div class="min-w-0">
            <h3 class="text-base font-semibold text-neutral-900">{{ $group->count() }} items requested together</h3>
            <p class="mt-0.5 text-sm text-neutral-600">
                {{ $who }}
                @if($first->user) · {{ $first->user->user_type }} @endif
                · asked {{ $waited === 0 ? 'today' : $waited.' '.str('day')->plural($waited).' ago' }}
                · <span class="font-mono text-xs">{{ $code }}</span>
            </p>
            <p class="flex flex-wrap items-center mt-1 text-sm gap-x-2 gap-y-1" data-borrower-standing>
                @if(($standing['units_out'] ?? 0) > 0)
                    <span class="text-neutral-700 tabular-nums">Holding {{ $standing['units_out'] }} {{ str('unit')->plural($standing['units_out']) }}</span>
                @else
                    <span class="text-neutral-600">Nothing out right now</span>
                @endif
                @if(($standing['overdue_loans'] ?? 0) > 0)
                    <span class="inline-flex items-center gap-1.5 rounded-md bg-danger-50 px-2 py-0.5 font-semibold text-danger-700">
                        <span class="w-1.5 h-1.5 rounded-full bg-danger-600" aria-hidden="true"></span>
                        {{ $standing['overdue_loans'] }} overdue
                    </span>
                @endif
            </p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <button type="button"
                    class="inline-flex min-h-[40px] items-center gap-2 rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold text-neutral-700 hover:border-danger-300 hover:bg-danger-50 hover:text-danger-700"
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

    <ul class="mx-5 mt-3 border divide-y rounded-lg border-neutral-200 divide-neutral-200" data-batch-lines>
        @foreach($group as $line)
            @php
                $context = $queue[$line->id] ?? [];
                $fillable = $line->canBeFilled();
                $equipment = $line->equipment;
                $retired = $equipment?->isRetired() ?? false;
                $label = ($equipment->equipment_name ?? 'Deleted equipment').' ×'.$line->quantity;
            @endphp
            <li class="px-4 py-3 space-y-3" data-batch-line="{{ $line->id }}">
                <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-neutral-900">
                        {{ $equipment->equipment_name ?? 'Deleted equipment' }}
                        <span class="font-normal text-neutral-700">×{{ $line->quantity }} {{ $equipment->unit ?? '' }}</span>
                        <x-admin.location-tag :location="$line->location" class="ml-1" />
                    </p>
                    <p class="text-sm tabular-nums {{ $fillable ? 'text-neutral-600' : 'font-semibold text-danger-700' }}" data-line-stock>
                        @if($retired)
                            {{ $equipment->equipment_name }} is retired
                        @elseif($fillable)
                            {{ $context['leaves'] ?? 0 }} of {{ $context['total'] ?? 0 }} left after approval
                        @else
                            Only {{ $context['available'] ?? 0 }} of {{ $context['total'] ?? 0 }} available
                        @endif
                        @if($equipment && ! $equipment->isReturnable()) · {{ $equipment->loanTypeLabel() }} @endif
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button"
                            class="inline-flex min-h-[36px] items-center gap-1.5 rounded-md border border-neutral-300 bg-white px-3 py-1.5 text-sm font-semibold text-neutral-700 hover:border-danger-300 hover:bg-danger-50 hover:text-danger-700"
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
                                class="inline-flex min-h-[36px] items-center gap-1.5 rounded-md bg-primary-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:bg-neutral-300">
                            <i class="text-xs fas fa-check" aria-hidden="true"></i> {{ $fillable ? 'Approve' : ($retired ? 'Retired' : "Can't fill") }}
                        </button>
                    </form>
                </div>
                </div>
                @if($equipment)
                    @include('admin.request._line_details', ['line' => $line, 'context' => $context])
                    <x-admin.released-units-field :item="$equipment" name="released[{{ $line->id }}]" id="released-{{ $line->id }}"
                                                  form="approve-all-{{ $code }}" :quantity="$line->quantity" :line-id="$line->id" />
                @endif
            </li>
        @endforeach
    </ul>

    <p class="px-5 py-3 mt-3 text-base border-t text-neutral-800 border-neutral-100 text-pretty">
        <span class="font-medium text-neutral-600">Purpose:</span> {{ $first->remarks ?: 'No reason given for the request.' }}
    </p>
</article>
