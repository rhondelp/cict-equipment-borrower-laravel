@props(['label' => null])

{{-- One line of long text with a "More" button that appears only when the text is cut (ui.js initClamps). --}}
<p {{ $attributes->merge(['class' => 'flex items-center min-w-0 gap-2 text-base text-neutral-800']) }} data-clamp>
    <span class="list-clip" data-clamp-text>@if($label)<span class="font-medium text-neutral-600">{{ $label }}</span> @endif{{ $slot }}</span>
    <button type="button" data-clamp-toggle aria-expanded="false" hidden
            class="shrink-0 min-h-[40px] px-1 text-sm font-semibold rounded text-primary-700 hover:text-primary-800">More</button>
</p>
