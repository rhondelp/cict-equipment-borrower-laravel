@php
    $equipment = $line->equipment;
    $serials = $equipment?->serialList() ?? [];
    $properties = $equipment?->propertyList() ?? [];
    $available = $context['available'] ?? ($equipment->available_quantity ?? 0);
    $total = $context['total'] ?? ($equipment->quantity ?? 0);
    $facts = [
        'Brand / model' => $equipment?->brandModel(),
        'Category' => $equipment?->category,
        'Laboratory / office' => $line->location?->name ?? $equipment?->location?->name,
        'Borrow type' => $equipment?->loanTypeLabel(),
        'Quantity' => $line->quantity.' '.($equipment->unit ?? ''),
        'Stock now' => $available.' of '.$total.' on the shelf',
        'After approval' => ($available - $line->quantity).' of '.$total.' on the shelf',
    ];
@endphp

<dl class="grid gap-x-6 gap-y-1.5 text-base sm:grid-cols-2" data-line-facts>
    @foreach($facts as $label => $value)
        <div class="flex flex-wrap gap-x-2">
            <dt class="font-medium text-neutral-600">{{ $label }}:</dt>
            <dd class="{{ $label === 'After approval' && $available - $line->quantity < 0 ? 'font-semibold text-danger-700' : 'text-neutral-900' }}">
                {{ filled($value) ? $value : '—' }}
                @if($label === 'After approval' && $available - $line->quantity < 0) (not enough) @endif
            </dd>
        </div>
    @endforeach
    <div class="flex flex-wrap gap-x-2 sm:col-span-2">
        <dt class="font-medium text-neutral-600">Serial no(s). on record:</dt>
        <dd class="font-mono text-sm text-neutral-900 self-center">{{ $serials ? implode(', ', $serials) : '—' }}</dd>
    </div>
    <div class="flex flex-wrap gap-x-2 sm:col-span-2">
        <dt class="font-medium text-neutral-600">Property no(s). on record:</dt>
        <dd class="font-mono text-sm text-neutral-900 self-center">{{ $properties ? implode(', ', $properties) : '—' }}</dd>
    </div>
</dl>
