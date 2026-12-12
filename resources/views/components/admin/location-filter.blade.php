@props(['locations', 'selected' => null])

<form method="GET" action="{{ url()->current() }}" class="flex items-center gap-2 text-sm text-neutral-600" data-location-filter>
    <label for="location-filter" class="shrink-0">
        <i class="mr-1 fas fa-location-dot" aria-hidden="true"></i>Location
    </label>
    <select id="location-filter" name="location" onchange="this.form.submit()"
            class="min-h-[40px] max-w-[14rem] rounded-md border bg-white px-2.5 py-2 text-sm text-neutral-800 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30 {{ $selected ? 'border-primary-400 bg-primary-50' : 'border-neutral-300' }}">
        <option value="0">All locations</option>
        @foreach($locations as $location)
            <option value="{{ $location->id }}" @selected($selected === $location->id)>
                {{ $location->name }}{{ $location->isActive() ? '' : ' (deactivated)' }}
            </option>
        @endforeach
    </select>
    <noscript><button type="submit" class="px-3 py-2 border rounded-md border-neutral-300">Apply</button></noscript>
</form>
