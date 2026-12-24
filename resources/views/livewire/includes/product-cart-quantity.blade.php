@php
    $allowsDecimal = (bool) ($cart_item->options->allow_decimal ?? false);
    $lineKey = ($cart_item->options->is_base_unit ?? ((float) ($cart_item->options->conversion_factor ?? 1) === 1.0))
        ? (string) $cart_item->id
        : $cart_item->id . ':' . ($cart_item->options->unit_id ?? $cart_item->options->unit_short_name);
@endphp
<div class="flex items-center justify-center gap-1">
    <input wire:key="cart-quantity-{{ $cart_item->rowId }}" wire:model="quantity.{{ $lineKey }}" type="number" value="{{ $cart_item->qty }}" min="{{ $allowsDecimal ? '0.001' : '1' }}" step="{{ $allowsDecimal ? 'any' : '1' }}" inputmode="{{ $allowsDecimal ? 'decimal' : 'numeric' }}" class="min-h-[44px] w-[88px] rounded-l-xl border border-stone-300 bg-white px-2 py-1 text-right text-xs text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
    <button type="button" wire:click="updateQuantity('{{ $cart_item->rowId }}', {{ $cart_item->id }}, 0)" class="btn btn-primary min-h-[44px] min-w-[44px] rounded-l-none px-3" aria-label="Update quantity">
        <i class="bi bi-check"></i>
    </button>
</div>
