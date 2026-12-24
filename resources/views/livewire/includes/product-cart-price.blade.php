@php
    $lineKey = ($cart_item->options->is_base_unit ?? ((float) ($cart_item->options->conversion_factor ?? 1) === 1.0))
        ? (string) $cart_item->id
        : $cart_item->id . ':' . ($cart_item->options->unit_id ?? $cart_item->options->unit_short_name);
@endphp
<div class="flex items-center justify-center gap-1">
    <input wire:model="unit_price.{{ $lineKey }}" type="text" inputmode="decimal" min="0" class="min-h-[44px] w-[100px] rounded-l-xl border border-stone-300 bg-white px-2 py-1 text-right text-xs text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
    <button @click="open{{ $cart_item->id }} = !open{{ $cart_item->id }}" type="button" wire:click="updatePrice('{{ $cart_item->rowId }}', {{ $cart_item->id }})" class="btn btn-primary min-h-[44px] min-w-[44px] rounded-l-none px-3" aria-label="Update price">
        <i class="bi bi-check"></i>
    </button>
</div>
