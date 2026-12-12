<div id="return-all-modal" data-modal
     class="fixed inset-0 z-modal items-center justify-center hidden p-4 overflow-y-auto bg-neutral-900/50"
     role="dialog" aria-modal="true" aria-labelledby="return-all-title">
    <div class="w-full max-w-xl my-auto bg-white border border-neutral-200 rounded-xl shadow-pop">
        <div class="flex items-start justify-between gap-4 px-6 pt-5 pb-4">
            <div class="min-w-0">
                <h2 id="return-all-title" class="text-lg font-semibold text-neutral-900">Return all</h2>
                <p data-return-all-summary class="mt-1 text-sm text-neutral-600"></p>
            </div>
            <button type="button" data-modal-close="return-all-modal" aria-label="Close"
                    class="grid w-10 h-10 border rounded-md shrink-0 place-items-center border-neutral-200 text-neutral-600 hover:bg-neutral-50">
                <i class="text-base fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <form id="return-all-form" method="POST" action="{{ route('admin.transaction.checkin.batch') }}">
            @csrf
            <input type="hidden" name="batch_code" data-return-all-batch>
            <ul data-return-all-lines class="mx-6 mb-5 border divide-y rounded-lg border-neutral-200 divide-neutral-200"></ul>

            <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-t border-neutral-200 bg-neutral-50">
                <p data-return-all-hint class="min-w-0 text-sm text-neutral-600">Each item gets its own Return Logs entry</p>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" data-modal-close="return-all-modal"
                            class="inline-flex min-h-[44px] items-center justify-center rounded-md border border-neutral-300 bg-white px-5 py-3 text-base font-semibold text-neutral-700 hover:bg-neutral-50">
                        Cancel
                    </button>
                    <button type="submit" data-return-all-submit
                            class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-md bg-success-700 px-5 py-3 text-base font-semibold text-white hover:bg-success-800 disabled:cursor-not-allowed disabled:opacity-50">
                        <i class="text-base fas fa-check-double" aria-hidden="true"></i> Confirm all returns
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<template id="return-all-line">
    <li class="grid gap-2 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_9rem]" data-return-line>
        <div class="min-w-0">
            <p class="text-sm font-semibold text-neutral-900" data-line-label></p>
            <p class="text-sm text-danger-700" data-line-late hidden></p>
            <p class="font-mono text-sm text-neutral-700" data-line-expected hidden></p>
        </div>
        <label class="sr-only" data-line-condition-label>Condition</label>
        <select data-line-condition class="min-h-[40px] rounded-md border border-neutral-300 bg-white px-2.5 py-2 text-sm text-neutral-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
            @foreach(\App\Models\ReturnLog::CONDITIONS as $condition)
                <option value="{{ $condition }}">{{ $condition }}</option>
            @endforeach
        </select>
        <input type="text" data-line-remarks maxlength="255" placeholder="What is wrong — required unless Good" hidden
               class="sm:col-span-2 min-h-[40px] rounded-md border border-neutral-300 px-3 py-2 text-sm text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
    </li>
</template>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('return-all-form');
    if (!form) return;
    const list = form.querySelector('[data-return-all-lines]');
    const submit = form.querySelector('[data-return-all-submit]');
    const hint = form.querySelector('[data-return-all-hint]');
    const template = document.getElementById('return-all-line');

    function sync() {
        let missing = 0;
        list.querySelectorAll('[data-return-line]').forEach(function (line) {
            const bad = line.querySelector('[data-line-condition]').value !== 'Good';
            const remarks = line.querySelector('[data-line-remarks]');
            remarks.hidden = !bad;
            remarks.required = bad;
            if (bad && remarks.value.trim().length < 3) missing++;
        });
        submit.disabled = missing > 0;
        hint.textContent = missing > 0
            ? 'Describe the problem for ' + missing + ' ' + (missing === 1 ? 'item' : 'items')
            : 'Each item gets its own Return Logs entry';
        hint.classList.toggle('text-danger-700', missing > 0);
        hint.classList.toggle('text-neutral-600', missing === 0);
    }

    form.addEventListener('input', sync);
    form.addEventListener('change', sync);

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-return-all]');
        if (!trigger) return;
        const items = JSON.parse(trigger.dataset.items || '[]');
        form.querySelector('[data-return-all-batch]').value = trigger.dataset.batch;
        document.querySelector('[data-return-all-summary]').textContent =
            items.length + ' ' + (items.length === 1 ? 'item' : 'items') + ' from ' + trigger.dataset.who + ' · ' + trigger.dataset.batch;
        list.replaceChildren();
        items.forEach(function (item) {
            const line = template.content.firstElementChild.cloneNode(true);
            line.querySelector('[data-line-label]').textContent = item.label;
            const late = line.querySelector('[data-line-late]');
            late.hidden = !item.late;
            late.textContent = item.late || '';
            const expected = line.querySelector('[data-line-expected]');
            expected.hidden = !item.expected;
            expected.textContent = item.expected || '';
            const select = line.querySelector('[data-line-condition]');
            select.name = 'items[' + item.id + '][condition]';
            select.id = 'return-all-condition-' + item.id;
            line.querySelector('[data-line-condition-label]').setAttribute('for', select.id);
            line.querySelector('[data-line-remarks]').name = 'items[' + item.id + '][remarks]';
            list.appendChild(line);
        });
        sync();
        window.appUI.openModal('return-all-modal');
    });
});
</script>
