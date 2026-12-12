@props(['categories' => [], 'locations' => [], 'id' => 'picker'])

@php
    $select = 'min-h-[40px] w-full min-w-0 rounded-md border border-neutral-300 bg-white px-2.5 py-2 text-sm text-neutral-800 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30';
@endphp

<div class="space-y-2" data-picker-filters>
    <div class="relative">
        <label for="{{ $id }}-search" class="sr-only">Search by name, brand, model or category</label>
        <i class="absolute text-sm -translate-y-1/2 pointer-events-none fas fa-search left-3.5 top-1/2 text-neutral-500" aria-hidden="true"></i>
        <input type="search" size="1" id="{{ $id }}-search" data-picker-search data-autofocus autocomplete="off"
               placeholder="Search by name, brand, model or category"
               aria-describedby="{{ $id }}-count"
               class="w-full min-h-[44px] rounded-md border border-neutral-300 py-2 pl-10 pr-10 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30 [&::-webkit-search-cancel-button]:hidden">
        <button type="button" data-picker-search-clear aria-label="Clear search" style="display: none"
                class="absolute grid w-8 h-8 -translate-y-1/2 rounded-md right-1.5 top-1/2 place-items-center text-neutral-600 hover:bg-neutral-100">
            <i class="text-sm fas fa-times" aria-hidden="true"></i>
        </button>
    </div>
    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
        <div class="min-w-0">
            <label for="{{ $id }}-category" class="sr-only">Category</label>
            <select id="{{ $id }}-category" data-picker-category class="{{ $select }}">
                <option value="">All categories</option>
                @foreach($categories as $category)
                    <option value="{{ $category }}">{{ $category }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-0">
            <label for="{{ $id }}-location" class="sr-only">Laboratory / Office</label>
            <select id="{{ $id }}-location" data-picker-location class="{{ $select }}">
                <option value="">All locations</option>
                @foreach($locations as $location)
                    <option value="{{ $location->id }}">{{ $location->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-0 col-span-2 sm:col-span-1">
            <label for="{{ $id }}-show" class="sr-only">Show</label>
            <select id="{{ $id }}-show" data-picker-show class="{{ $select }}">
                <option value="available">Show: Available only</option>
                <option value="all">Show: All</option>
            </select>
        </div>
    </div>
    <p id="{{ $id }}-count" data-picker-count class="text-sm text-neutral-600" aria-live="polite"></p>
</div>
