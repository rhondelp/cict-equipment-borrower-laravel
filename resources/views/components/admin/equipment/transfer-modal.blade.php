<div id="transfer-modal" data-modal
     class="fixed inset-0 z-modal items-center justify-center hidden p-4 overflow-y-auto bg-neutral-900/50"
     role="dialog" aria-modal="true" aria-labelledby="transfer-modal-title">
    <div class="w-full max-w-lg my-auto bg-white border border-neutral-200 rounded-xl shadow-pop">
        <div class="flex items-start justify-between gap-4 px-6 pt-5 pb-4">
            <div class="min-w-0">
                <h2 id="transfer-modal-title" class="text-lg font-semibold text-neutral-900">Transfer <span data-transfer-item></span></h2>
                <p class="mt-1 text-sm text-neutral-600 text-pretty">
                    From <strong data-transfer-from class="font-semibold text-neutral-800"></strong>. Only units on the shelf can move; the transfer is logged.
                </p>
            </div>
            <button type="button" data-modal-close="transfer-modal" aria-label="Close"
                    class="grid w-10 h-10 border rounded-md shrink-0 place-items-center border-neutral-200 text-neutral-600 hover:bg-neutral-50">
                <i class="text-base fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <form id="transfer-form" method="POST" action="">
            @csrf
            <div class="px-6 pb-5 space-y-4">
                <div>
                    <label for="transfer-location" class="block text-base font-medium text-neutral-800">Move to</label>
                    <select id="transfer-location" name="location_id" required data-autofocus
                            class="mt-2 w-full min-h-[50px] rounded-md border border-neutral-300 bg-white px-3 py-3 text-base text-neutral-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                        <option value="">Choose a laboratory or office</option>
                        @foreach(($locations ?? collect())->filter(fn ($location) => $location->isActive()) as $location)
                            <option value="{{ $location->id }}">{{ $location->name }}{{ $location->room ? ' · Room '.$location->room : '' }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="transfer-quantity" class="block text-base font-medium text-neutral-800">
                        How many <span data-transfer-unit class="text-sm font-normal text-neutral-600"></span>
                    </label>
                    <input type="number" id="transfer-quantity" name="quantity" min="1" required
                           class="mt-2 h-12 w-full rounded-md border border-neutral-300 px-4 text-base tabular-nums text-neutral-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                    <p data-transfer-limit class="mt-2 text-sm text-neutral-600"></p>
                </div>

                <div>
                    <label for="transfer-reason" class="block text-base font-medium text-neutral-800">Reason</label>
                    <textarea id="transfer-reason" name="reason" rows="2" required minlength="5" maxlength="500"
                              placeholder="e.g. Moved to Lab 2 for the networking classes"
                              class="mt-2 w-full rounded-md border border-neutral-300 px-4 py-3 text-base text-neutral-900 placeholder:text-neutral-500 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30"></textarea>
                </div>

                <p class="flex items-center gap-2.5 rounded-lg bg-neutral-50 px-4 py-3 text-sm text-neutral-700">
                    <span data-transfer-dot class="w-2 h-2 rounded-full shrink-0 bg-neutral-400" aria-hidden="true"></span>
                    <span data-transfer-preview>Choose where the units are going</span>
                </p>
            </div>

            <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-neutral-200 bg-neutral-50">
                <button type="button" data-modal-close="transfer-modal"
                        class="inline-flex min-h-[44px] items-center justify-center rounded-md border border-neutral-300 bg-white px-5 py-3 text-base font-semibold text-neutral-700 hover:bg-neutral-50">
                    Cancel
                </button>
                <button type="submit" data-transfer-submit
                        class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-md bg-primary-600 px-5 py-3 text-base font-semibold text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:bg-primary-600">
                    <i class="text-base fas fa-right-left" aria-hidden="true"></i> Transfer
                </button>
            </div>
        </form>
    </div>
</div>
