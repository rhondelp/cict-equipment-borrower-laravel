<div>
    <label for="report-location" class="{{ $label }}">Laboratory / Office</label>
    <select id="report-location" name="location_id" class="mt-1.5 {{ $field }}">
        <option value="">{{ \App\Http\Controllers\ReportsController::ALL_LOCATIONS }}</option>
        @foreach($locationOptions ?? [] as $location)
            <option value="{{ $location->id }}" @selected((string) ($filters['location_id'] ?? '') === (string) $location->id)>
                {{ $location->name }}{{ $location->isActive() ? '' : ' (deactivated)' }}
            </option>
        @endforeach
    </select>
    @isset($filterErrors['location_id'])
        <p class="mt-1.5 text-sm font-medium text-danger-700">{{ $filterErrors['location_id'] }}</p>
    @endisset
</div>
