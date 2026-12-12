@props(['item' => null])

@php
    $link = fn ($equipment) => route('admin.equipment', ['location' => $equipment->location_id]).'#equipment-'.$equipment->id;
@endphp

@if($item?->replaced_by_id && $item->replacedBy)
    <span data-replaced-link {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 text-sm font-medium text-neutral-700']) }}>
        <i class="text-xs fas fa-arrow-right-arrow-left" aria-hidden="true"></i>
        {{ $item->isReplaced() ? 'Replaced' : 'Partly replaced' }}
        <a href="{{ $link($item->replacedBy) }}" class="font-semibold underline text-primary-700 underline-offset-2 hover:text-primary-800">→ {{ $item->replacedBy->equipment_name }}</a>
    </span>
@endif
@if($item?->replaces)
    <span data-replaces-link {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 text-sm text-neutral-700']) }}>
        Replaces:
        <a href="{{ $link($item->replaces) }}" class="font-semibold underline text-primary-700 underline-offset-2 hover:text-primary-800">{{ $item->replaces->equipment_name }}</a>
    </span>
@endif
