@php
    $lineKey = ($cart_item->options->is_base_unit ?? ((float) ($cart_item->options->conversion_factor ?? 1) === 1.0))
        ? (string) $cart_item->id
        : $cart_item->id . ':' . ($cart_item->options->unit_id ?? $cart_item->options->unit_short_name);
@endphp
<div class="inline-block">
    <button type="button" wire:click="$dispatch('discountModalRefresh', { product_id: {{ $cart_item->id }}, row_id: '{{ $cart_item->rowId }}' })" class="inline-flex items-center rounded-lg border border-amber-200 bg-amber-50 px-2 py-1 text-amber-700 hover:bg-amber-100" data-toggle="modal" data-target="#discountModal{{ $cart_item->rowId }}" aria-label="Edit discount">
        <i class="bi bi-pencil-square"></i>
    </button>
    <div wire:ignore.self id="discountModal{{ $cart_item->rowId }}" class="fixed inset-0 z-[85] hidden items-end justify-center bg-stone-900/50 p-0 sm:items-center sm:p-4" data-modal tabindex="-1" role="dialog" aria-labelledby="discountModalLabel" aria-hidden="true">
        <div class="max-h-[92dvh] w-full overflow-y-auto sm:max-w-md">
            <div class="rounded-t-2xl border border-stone-200 bg-white p-5 shadow-2xl sm:rounded-2xl">
                <div class="mb-4 flex items-center justify-between gap-3 border-b border-stone-200 pb-3">
                    <h5 class="text-base font-bold text-stone-900" id="discountModalLabel">
                        {{ $cart_item->name }}
                        <br>
                        <x-ui.badge variant="emerald" class="mt-1">{{ $cart_item->options->code }}</x-ui.badge>
                    </h5>
                    <button type="button" class="inline-flex h-12 w-12 items-center justify-center rounded-xl text-xl text-stone-500 hover:bg-stone-100" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="space-y-3">
                    @if (session()->has('discount_message' . $cart_item->id))
                        <div class="flex items-start justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800" role="alert" data-alert>
                            <span>{{ session('discount_message' . $cart_item->id) }}</span>
                            <button type="button" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-emerald-700 hover:bg-emerald-100" data-dismiss="alert" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                    @endif
                    @if (session()->has('discount_error_message' . $cart_item->id))
                        <div class="flex items-start justify-between gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert" data-alert>
                            <span>{{ session('discount_error_message' . $cart_item->id) }}</span>
                            <button type="button" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-red-700 hover:bg-red-100" data-dismiss="alert" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                    @endif
                    <div class="space-y-1.5">
                        <label class="block text-sm font-semibold text-stone-700">Discount Type <span class="text-red-500">*</span></label>
                        <select wire:model.live="discount_type.{{ $lineKey }}" class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100" required>
                            <option value="fixed">Fixed</option>
                            <option value="percentage">Percentage</option>
                        </select>
                    </div>
                    <div class="space-y-1.5">
                        @if(($discount_type[$lineKey] ?? 'fixed') == 'percentage')
                            <label class="block text-sm font-semibold text-stone-700">Discount(%) <span class="text-red-500">*</span></label>
                            <input wire:model="item_discount.{{ $lineKey }}" type="number" inputmode="decimal" class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100" value="{{ $item_discount[$lineKey] ?? 0 }}" min="0" max="100">
                        @elseif(($discount_type[$lineKey] ?? 'fixed') == 'fixed')
                            <label class="block text-sm font-semibold text-stone-700">Discount <span class="text-red-500">*</span></label>
                            <input wire:model="item_discount.{{ $lineKey }}" type="number" inputmode="decimal" class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100" value="{{ $item_discount[$lineKey] ?? 0 }}" min="0">
                        @endif
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                    <button wire:click="setProductDiscount('{{ $cart_item->rowId }}', {{ $cart_item->id }})" type="button" class="btn btn-primary">Save changes</button>
                </div>
            </div>
        </div>
    </div>
</div>
