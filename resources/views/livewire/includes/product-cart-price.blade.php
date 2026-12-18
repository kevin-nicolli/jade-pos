@php
    $lineKey = ($cart_item->options->is_base_unit ?? ((float) ($cart_item->options->conversion_factor ?? 1) === 1.0))
        ? (string) $cart_item->id
        : $cart_item->id . ':' . ($cart_item->options->unit_id ?? $cart_item->options->unit_short_name);
@endphp
<div class="input-group d-flex justify-content-center">
    <input wire:model="unit_price.{{ $lineKey }}" style="min-width: 40px;max-width: 120px;" type="text" class="form-control" min="0">
    <div class="input-group-append">
        <button @click="open{{ $cart_item->id }} = !open{{ $cart_item->id }}" type="button" wire:click="updatePrice('{{ $cart_item->rowId }}', {{ $cart_item->id }})" class="btn btn-md btn-info">
            <i class="bi bi-check"></i>
        </button>
    </div>
</div>
