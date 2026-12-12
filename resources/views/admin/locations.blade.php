@extends('components.default')
@section('title', 'Laboratories & Offices - CICT Equipment Borrower System')
@section('content')
@include('components.admin.navbar')

@php
    $active = $locations->filter(fn ($location) => $location->isActive());
@endphp

<div class="min-h-[100dvh] page-bg md:ml-64">

    <a href="#main-content"
       class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-toast focus:rounded-md focus:border focus:border-primary-200 focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-primary-700">
        Skip to content
    </a>

    <x-ui.page-header eyebrow="Equipment" title="Laboratories & Offices">
        {{ $active->count() }} active · every item belongs to exactly one
        <x-slot:actions>
            <button type="button" data-location-add
                    class="inline-flex items-center gap-2 min-h-[44px] px-5 py-3 text-base font-semibold text-white rounded-md bg-primary-600 hover:bg-primary-700">
                <i class="text-base fas fa-plus" aria-hidden="true"></i> Add location
            </button>
        </x-slot:actions>
    </x-ui.page-header>

    <main id="main-content" class="p-4 mx-auto space-y-5 sm:p-6 max-w-content">
        <x-ui.panel id="location-list">
            <div class="hidden gap-4 px-5 py-2.5 text-xs font-semibold uppercase tracking-wider text-neutral-600 bg-neutral-50 border-b border-neutral-200 md:grid md:grid-cols-[minmax(0,2fr)_minmax(0,1.3fr)_9rem_8rem_7rem]">
                <div>Laboratory / office</div>
                <div>Custodian</div>
                <div class="text-right">Holds</div>
                <div>Status</div>
                <div class="text-right">Actions</div>
            </div>

            <div class="divide-y divide-neutral-200">
                @foreach($locations as $location)
                    @php
                        $items = $location->activeEquipmentCount();
                        $units = (int) $location->units_sum;
                    @endphp
                    <div data-location-row="{{ $location->id }}"
                         class="grid gap-3 px-4 py-4 sm:px-5 md:grid-cols-[minmax(0,2fr)_minmax(0,1.3fr)_9rem_8rem_7rem] md:items-center md:gap-4 hover:bg-neutral-50">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                                <p class="text-base font-semibold text-neutral-900">{{ $location->name }}</p>
                                <x-ui.badge variant="neutral" class="!px-2 !py-0.5">
                                    <x-slot:status>
                                        <i class="text-xs fas {{ $location->type === 'lab' ? 'fa-flask' : 'fa-building' }}" aria-hidden="true"></i>
                                        {{ $location->typeLabel() }}
                                    </x-slot:status>
                                </x-ui.badge>
                            </div>
                            <p class="mt-0.5 text-sm text-neutral-600">{{ $location->room ? 'Room '.$location->room : 'No room set' }}</p>
                        </div>

                        <p class="text-sm text-neutral-700">{{ $location->custodian->name ?? 'No custodian' }}</p>

                        <p class="text-sm text-neutral-700 md:text-right tabular-nums" data-location-holds>
                            {{ $items }} {{ str('item')->plural($items) }} · {{ $units }} {{ str('unit')->plural($units) }}
                        </p>

                        <div>
                            <x-ui.status :label="$location->isActive() ? 'Active' : 'Deactivated'" :tone="$location->isActive() ? 'success' : 'neutral'" />
                        </div>

                        <div class="flex items-center gap-2 md:justify-end">
                            <button type="button"
                                    class="grid w-10 h-10 border rounded-md place-items-center border-neutral-300 bg-white text-neutral-700 hover:border-primary-300 hover:text-primary-700"
                                    title="Edit {{ $location->name }}" aria-label="Edit {{ $location->name }}"
                                    data-location-edit
                                    data-id="{{ $location->id }}"
                                    data-name="{{ $location->name }}"
                                    data-type="{{ $location->type }}"
                                    data-room="{{ $location->room }}"
                                    data-custodian="{{ $location->custodian_user_id }}">
                                <i class="text-base fas fa-pen" aria-hidden="true"></i>
                            </button>

                            @if($location->isActive())
                                <button type="button"
                                        class="grid w-10 h-10 border rounded-md place-items-center border-neutral-300 bg-white text-neutral-600 hover:border-danger-300 hover:bg-danger-50 hover:text-danger-700 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:border-neutral-300 disabled:hover:bg-white disabled:hover:text-neutral-600"
                                        title="{{ $items > 0 ? 'Holds '.$items.' '.str('item')->plural($items).' — transfer or retire them first' : 'Deactivate '.$location->name }}"
                                        aria-label="Deactivate {{ $location->name }}"
                                        @disabled($items > 0)
                                        data-remove-trigger data-dialog="location-dialog"
                                        data-title="Deactivate {{ $location->name }}?"
                                        data-body="It disappears from the Laboratory / Office choices for new equipment and transfers. Past borrows and requests keep showing it."
                                        data-fact-a="{{ $items }}"
                                        data-fact-b="{{ $units }}"
                                        data-blocked="Laboratories and offices are never deleted, so the records that name them stay readable."
                                        data-safe-url="{{ route('admin.locations.deactivate', $location->id) }}">
                                    <i class="text-base fas fa-box-archive" aria-hidden="true"></i>
                                </button>
                            @else
                                <form method="POST" action="{{ route('admin.locations.reactivate', $location->id) }}">
                                    @csrf
                                    <button type="submit"
                                            class="grid w-10 h-10 border rounded-md place-items-center border-neutral-300 bg-white text-neutral-700 hover:border-primary-300 hover:text-primary-700"
                                            title="Reactivate {{ $location->name }}" aria-label="Reactivate {{ $location->name }}">
                                        <i class="text-base fas fa-rotate-left" aria-hidden="true"></i>
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </x-ui.panel>
    </main>
</div>

<div id="location-modal" data-modal
     class="fixed inset-0 z-modal items-center justify-center hidden p-4 overflow-y-auto bg-neutral-900/50"
     role="dialog" aria-modal="true" aria-labelledby="location-modal-title">
    <div class="w-full max-w-lg my-auto bg-white border border-neutral-200 rounded-xl shadow-pop">
        <div class="flex items-start justify-between gap-4 px-6 pt-5 pb-4">
            <h2 id="location-modal-title" data-location-title class="text-lg font-semibold text-neutral-900">Add laboratory or office</h2>
            <button type="button" data-modal-close="location-modal" aria-label="Close"
                    class="grid w-10 h-10 border rounded-md shrink-0 place-items-center border-neutral-200 text-neutral-600 hover:bg-neutral-50">
                <i class="text-base fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <form id="location-form" method="POST" action="{{ route('admin.locations.store') }}">
            @csrf
            <div class="px-6 pb-5 space-y-4">
                <div>
                    <label for="location-name" class="block text-base font-medium text-neutral-800">Name</label>
                    <input type="text" id="location-name" name="name" required maxlength="100" data-autofocus
                           placeholder="e.g. Computer Laboratory 1"
                           class="mt-2 w-full rounded-md border border-neutral-300 px-4 py-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                </div>

                <fieldset>
                    <legend class="block text-base font-medium text-neutral-800">Type</legend>
                    <div class="grid grid-cols-2 gap-2 mt-2">
                        @foreach(\App\Models\Location::TYPES as $type => $label)
                            <label class="flex items-center gap-3 px-4 py-3 border rounded-lg cursor-pointer border-neutral-300 hover:border-primary-300 has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50">
                                <input type="radio" name="type" value="{{ $type }}" data-location-type @checked($type === 'lab')
                                       class="w-5 h-5 shrink-0 accent-primary-600">
                                <span class="text-base font-semibold text-neutral-900">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="grid gap-3 sm:grid-cols-[8rem_minmax(0,1fr)]">
                    <div>
                        <label for="location-room" class="flex items-baseline gap-2 text-base font-medium text-neutral-800">
                            Room <span class="text-sm font-normal text-neutral-600">optional</span>
                        </label>
                        <input type="text" id="location-room" name="room" maxlength="50" placeholder="e.g. 204"
                               class="mt-2 w-full rounded-md border border-neutral-300 px-4 py-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                    </div>
                    <div>
                        <label for="location-custodian" class="flex items-baseline gap-2 text-base font-medium text-neutral-800">
                            Custodian <span class="text-sm font-normal text-neutral-600">optional</span>
                        </label>
                        <select id="location-custodian" name="custodian_user_id"
                                class="mt-2 w-full min-h-[50px] rounded-md border border-neutral-300 bg-white px-3 py-3 text-base text-neutral-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                            <option value="">No custodian</option>
                            @foreach($custodians as $custodian)
                                <option value="{{ $custodian->id }}">{{ $custodian->name }} · {{ $custodian->user_type }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-neutral-200 bg-neutral-50">
                <button type="button" data-modal-close="location-modal"
                        class="inline-flex min-h-[44px] items-center justify-center rounded-md border border-neutral-300 bg-white px-5 py-3 text-base font-semibold text-neutral-700 hover:bg-neutral-50">
                    Cancel
                </button>
                <button type="submit"
                        class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-md bg-primary-600 px-5 py-3 text-base font-semibold text-white hover:bg-primary-700">
                    <i class="text-base fas fa-save" aria-hidden="true"></i>
                    <span data-location-submit-label>Add location</span>
                </button>
            </div>
        </form>
    </div>
</div>

<x-ui.remove-dialog
    id="location-dialog"
    safe-label="Deactivate"
    safe-icon="fa-box-archive"
    cancel-label="Keep it active"
    :facts="['Items it holds', 'Units it holds']" />

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('location-form');
    if (!form) return;

    const STORE_URL = @json(route('admin.locations.store'));
    const UPDATE_URL = @json(route('admin.locations.update', '__ID__'));
    const fields = {
        name: document.getElementById('location-name'),
        room: document.getElementById('location-room'),
        custodian: document.getElementById('location-custodian'),
    };

    function open(data) {
        const editing = !!(data && data.id);
        form.action = editing ? UPDATE_URL.replace('__ID__', data.id) : STORE_URL;
        fields.name.value = editing ? data.name : '';
        fields.room.value = editing ? (data.room || '') : '';
        fields.custodian.value = editing ? (data.custodian || '') : '';
        form.querySelectorAll('[data-location-type]').forEach(function (radio) {
            radio.checked = radio.value === ((editing && data.type) || 'lab');
        });
        document.querySelector('[data-location-title]').textContent = editing ? 'Edit ' + data.name : 'Add laboratory or office';
        document.querySelector('[data-location-submit-label]').textContent = editing ? 'Save changes' : 'Add location';
        window.appUI.openModal('location-modal');
    }

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-location-add]')) { open(null); return; }
        const edit = event.target.closest('[data-location-edit]');
        if (edit) open(edit.dataset);
    });
});
</script>
@endsection
