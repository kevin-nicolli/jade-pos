<div id="ui-confirm-modal" data-confirm-modal class="fixed inset-0 z-[95] hidden items-end justify-center bg-stone-900/50 p-0 sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-labelledby="ui-confirm-title" data-testid="confirm-modal">
    <div class="w-full max-w-sm rounded-t-2xl bg-white p-5 shadow-xl sm:rounded-2xl">
        <div class="flex items-start gap-3">
            <div class="grid h-11 w-11 shrink-0 place-items-center rounded-xl border border-red-100 bg-red-50 text-red-600">
                <x-ui.icon name="alert" class="h-5 w-5" />
            </div>
            <div class="min-w-0">
                <h2 id="ui-confirm-title" class="text-base font-bold text-stone-900" data-confirm-title>Are you sure?</h2>
                <p class="mt-1.5 text-sm leading-5 text-stone-600" data-confirm-message>This action cannot be undone.</p>
            </div>
        </div>
        <div class="mt-4 hidden" data-confirm-reason-wrap>
            <label for="ui-confirm-reason" class="block text-sm font-semibold text-stone-700">Reason <span class="text-red-500" aria-hidden="true">*</span></label>
            <textarea id="ui-confirm-reason" data-confirm-reason-input rows="3" maxlength="1000" placeholder="Explain why this record is changing" class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"></textarea>
            <p class="mt-1 hidden text-xs font-medium text-red-600" data-confirm-reason-error>Please enter a reason.</p>
        </div>
        <div class="mt-5 grid grid-cols-2 gap-3">
            <button type="button" data-confirm-cancel class="inline-flex min-h-[48px] items-center justify-center rounded-xl border border-stone-300 bg-white px-4 text-sm font-semibold text-stone-700 hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-stone-400 focus-visible:ring-offset-2">Cancel</button>
            <button type="button" data-confirm-accept class="inline-flex min-h-[48px] items-center justify-center rounded-xl border border-red-600 bg-red-600 px-4 text-sm font-semibold text-white shadow-sm hover:bg-red-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2" data-confirm-label>Delete</button>
        </div>
    </div>
</div>
