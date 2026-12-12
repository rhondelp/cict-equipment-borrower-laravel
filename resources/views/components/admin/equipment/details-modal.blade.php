<div id="equipment-details-modal" data-modal
     class="fixed inset-0 z-modal items-center justify-center hidden p-4 overflow-y-auto bg-neutral-900/50"
     role="dialog" aria-modal="true" aria-labelledby="equipment-details-title">
    <div class="w-full max-w-lg my-auto bg-white border border-neutral-200 rounded-xl shadow-pop">
        <div class="flex items-start justify-between gap-4 px-6 pt-5 pb-4 border-b border-neutral-200">
            <div class="min-w-0">
                <h2 id="equipment-details-title" data-details-title class="text-lg font-semibold text-neutral-900">Equipment details</h2>
                <p data-details-subtitle class="mt-1 text-sm font-medium text-neutral-700" hidden></p>
            </div>
            <button type="button" data-modal-close="equipment-details-modal" aria-label="Close" data-autofocus
                    class="grid w-10 h-10 border rounded-md shrink-0 place-items-center border-neutral-200 text-neutral-600 hover:bg-neutral-50">
                <i class="text-base fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <div data-details-body class="px-6 py-5"></div>

        <div class="flex justify-end gap-2 px-6 py-4 border-t border-neutral-200 bg-neutral-50">
            <button type="button" data-replace-open data-replace=""
                    class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-md border border-neutral-300 bg-white px-5 py-3 text-base font-semibold text-neutral-700 hover:border-primary-300 hover:text-primary-700 disabled:cursor-not-allowed disabled:opacity-40">
                <i class="text-base fas fa-arrow-right-arrow-left" aria-hidden="true"></i> Replace
            </button>
            <button type="button" data-modal-close="equipment-details-modal"
                    class="inline-flex min-h-[44px] items-center justify-center rounded-md border border-neutral-300 bg-white px-5 py-3 text-base font-semibold text-neutral-700 hover:bg-neutral-50">
                Close
            </button>
        </div>
    </div>
</div>
