@props(['item', 'name', 'id', 'form' => null, 'quantity' => null, 'qtySource' => null, 'disabled' => false, 'lineId' => null])

@php
    $onRecord = collect($item->serialList())->merge($item->propertyList())->unique()->values();
@endphp

<div data-released-wrap {{ $attributes }}>
    <label for="{{ $id }}" class="block text-sm font-medium text-neutral-800">
        Units released <span class="font-normal text-neutral-600">(serial/property no., optional)</span>
    </label>
    <input type="text" id="{{ $id }}" name="{{ $name }}" autocomplete="off" maxlength="2000" @disabled($disabled)
           @if($form) form="{{ $form }}" @endif
           @if($lineId) data-released-for="{{ $lineId }}" @endif
           data-released-field
           data-serials-on-record="{{ count($item->serialList()) }}"
           @if($quantity !== null) data-qty="{{ $quantity }}" @endif
           @if($qtySource) data-qty-source="{{ $qtySource }}" @endif
           placeholder="{{ $onRecord->isNotEmpty() ? 'Tap the numbers below, or type them separated by commas' : 'e.g. SN-1234, SN-1235' }}"
           class="mt-1 w-full min-h-[44px] rounded-md border border-neutral-300 bg-white px-3 py-2 font-mono text-base text-neutral-900 placeholder:font-sans placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
    @if($onRecord->isNotEmpty())
        <div class="flex flex-wrap items-center gap-1.5 mt-2" role="group" aria-label="Numbers on record for {{ $item->equipment_name }}">
            <span class="text-sm text-neutral-600">On record:</span>
            @foreach($onRecord as $unit)
                <button type="button" data-released-chip="{{ $unit }}"
                        class="inline-flex min-h-[32px] items-center rounded-full border border-neutral-300 bg-white px-2.5 py-1 font-mono text-sm text-neutral-800 hover:border-primary-300 hover:bg-primary-50"
                        aria-label="Add {{ $unit }}">{{ $unit }}</button>
            @endforeach
        </div>
    @endif
    <p data-released-warning class="mt-1 text-sm font-medium text-warning-800" hidden></p>
</div>
