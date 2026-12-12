@extends('components.default')
@section('title', 'Import preview - CICT Equipment Borrower System')
@section('content')
@include('components.admin.navbar')

@php
    $rows = collect($rows);
    $bad = $rows->filter(fn ($row) => $row['errors'] !== []);
    $matches = $rows->filter(fn ($row) => $row['errors'] === [] && $row['match']);
    $fresh = $rows->count() - $bad->count() - $matches->count();
@endphp

<div class="min-h-[100dvh] page-bg md:ml-64">
    <x-ui.page-header eyebrow="Equipment" title="Import preview">
        {{ $file }} · {{ $rows->count() }} {{ str('row')->plural($rows->count()) }}
        <x-slot:actions>
            <a href="{{ route('admin.equipment') }}"
               class="inline-flex items-center gap-2 min-h-[44px] px-5 py-3 text-base font-semibold border rounded-md border-neutral-300 bg-white text-neutral-700 hover:bg-neutral-50">
                Cancel import
            </a>
        </x-slot:actions>
    </x-ui.page-header>

    <main id="main-content" class="p-4 mx-auto space-y-5 sm:p-6 max-w-content">
        <x-ui.stat-strip :stats="[
            ['label' => 'Ready to add', 'value' => $fresh, 'unit' => '', 'sub' => 'New records'],
            ['label' => 'Already exist', 'value' => $matches->count(), 'unit' => '', 'sub' => 'Choose for each below'],
            ['label' => 'With errors', 'value' => $bad->count(), 'unit' => '', 'sub' => $bad->isEmpty() ? 'None' : 'Skipped on import', 'tone' => $bad->isEmpty() ? 'neutral' : 'danger'],
        ]" />

        <form method="POST" action="{{ route('admin.equipment.import.commit', $token) }}" class="space-y-5">
            @csrf
            <x-ui.panel>
                <div class="overflow-auto">
                    <table class="w-full min-w-[48rem] text-base text-left border-collapse" data-import-preview>
                        <thead class="bg-neutral-100 text-neutral-700">
                            <tr>
                                <th scope="col" class="px-3 py-3 text-sm font-semibold uppercase">Row</th>
                                <th scope="col" class="px-3 py-3 text-sm font-semibold uppercase">Item</th>
                                <th scope="col" class="px-3 py-3 text-sm font-semibold uppercase">Quantity</th>
                                <th scope="col" class="px-3 py-3 text-sm font-semibold uppercase">Laboratory / Office</th>
                                <th scope="col" class="px-3 py-3 text-sm font-semibold uppercase">Result</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral-200">
                            @foreach($rows as $row)
                                <tr class="align-top" data-import-row="{{ $row['row'] }}">
                                    <td class="px-3 py-3 tabular-nums text-neutral-600">{{ $row['row'] }}</td>
                                    <td class="px-3 py-3 font-medium text-neutral-900">{{ $row['summary'] ?: '—' }}</td>
                                    <td class="px-3 py-3 tabular-nums">{{ trim($row['quantity']) ?: '—' }}</td>
                                    <td class="px-3 py-3">{{ $row['location'] ?: '—' }}</td>
                                    <td class="px-3 py-3">
                                        @if($row['errors'] !== [])
                                            <p class="font-semibold text-danger-700"><i class="mr-1 text-sm fas fa-circle-exclamation" aria-hidden="true"></i>Error — will be skipped</p>
                                            <ul class="mt-1 space-y-0.5 text-sm text-danger-700" data-import-errors>
                                                @foreach($row['errors'] as $error)
                                                    <li>Row {{ $row['row'] }}, {{ $error['column'] }}: {{ $error['message'] }}</li>
                                                @endforeach
                                            </ul>
                                        @elseif($row['match'])
                                            <p class="font-semibold text-warning-800"><i class="mr-1 text-sm fas fa-clone" aria-hidden="true"></i>Already exists</p>
                                            <p class="text-sm text-neutral-700">{{ $row['match']['name'] }} — balance {{ $row['match']['balance'] }} of {{ $row['match']['quantity'] }} {{ $row['match']['unit'] }}{{ $row['match']['closed'] ? ' (closed; adding reopens it)' : '' }}</p>
                                            <label for="choice-{{ $row['row'] }}" class="sr-only">What to do with row {{ $row['row'] }}</label>
                                            <select id="choice-{{ $row['row'] }}" name="choices[{{ $row['row'] }}]" data-import-choice
                                                    class="mt-1.5 min-h-[40px] rounded-md border border-neutral-300 bg-white px-2.5 py-2 text-sm text-neutral-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                                                <option value="restock">Add to existing</option>
                                                <option value="new">Create new</option>
                                                <option value="skip">Skip</option>
                                            </select>
                                        @else
                                            <p class="font-semibold text-success-700"><i class="mr-1 text-sm fas fa-check" aria-hidden="true"></i>OK — new record</p>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panel>

            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 bg-white border rounded-xl border-neutral-200">
                <p class="text-base text-neutral-800">
                    Importing saves every row without errors in one go — if anything fails, nothing is saved.
                    @if($bad->isNotEmpty()) <span class="font-semibold text-danger-700">{{ $bad->count() }} {{ str('row')->plural($bad->count()) }} with errors will be skipped.</span> @endif
                </p>
                <button type="submit" @disabled($rows->count() === $bad->count())
                        class="inline-flex min-h-[48px] items-center gap-2 rounded-md bg-primary-600 px-6 py-3 text-base font-semibold text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50">
                    <i class="text-base fas fa-file-import" aria-hidden="true"></i> Import
                </button>
            </div>
        </form>
    </main>
</div>
@endsection
