@props(['location' => null])

@if($location)
    <span data-item-location {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 text-sm font-normal text-neutral-600']) }}>
        <i class="text-xs fas fa-location-dot" aria-hidden="true"></i>{{ $location->name }}
    </span>
@endif
