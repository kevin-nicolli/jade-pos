@php
    $lineKey = ($cart_item->options->is_base_unit ?? ((float) ($cart_item->options->conversion_factor ?? 1) === 1.0))
        ? (string) $cart_item->id
        : $cart_item->id . ':' . ($cart_item->options->unit_id ?? $cart_item->options->unit_short_name);
@endphp
<div class="input-group d-flex justify-content-center">
    <input wire:model="quantity.{{ $lineKey }}" style="min-width: 40px;max-width: 90px;" type="number" class="form-control qty-fld" value="{{ $cart_item->qty }}" min="0.001" step="any">
    <div class="input-group-append">
        <button type="button" wire:click="updateQuantity('{{ $cart_item->rowId }}', {{ $cart_item->id }}, 0)" class="btn btn-md btn-info">
            <i class="bi bi-check"></i>
        </button>
    </div>
</div>
