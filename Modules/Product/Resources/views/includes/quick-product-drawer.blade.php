@php
    $quickProductId = old('quick_product_id', $quickProductId ?? null);
    $quickOpen = old('_quick_product_form') === '1';
@endphp
<x-ui.drawer id="quickProductDrawer" title="Quick edit product" subtitle="Update the sell price and stock alert without the full form." :open="$quickOpen" max-width="sm:max-w-md">
    <form action="{{ $quickProductId ? route('products.quick-update', $quickProductId) : '#' }}" method="POST" class="space-y-4" data-admin-form>
        @csrf
        @method('patch')
        <input type="hidden" name="quick_product_id" value="{{ $quickProductId }}">
        <input type="hidden" name="_quick_product_form" value="1">
        <p class="rounded-xl border border-stone-200 bg-stone-50 px-3 py-2.5 text-sm font-semibold text-stone-800" data-drawer-fill-label>Selected product</p>
        <x-ui.currency-input id="quick_product_price" label="Sell Price" name="product_price" required :value="old('product_price')" />
        <x-ui.input id="quick_product_stock_alert" label="Stock Alert" name="product_stock_alert" type="number" min="0" step="1" inputmode="numeric" required :value="old('product_stock_alert', 0)" hint="Show a low-stock warning at or below this quantity." />
        <x-ui.audit-reason label="Reason for price change" hint="Stored in the audit history." />
        <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
            <button type="button" class="btn btn-secondary" data-drawer-close>Cancel</button>
            <x-ui.button type="submit" icon="check">Save changes</x-ui.button>
        </div>
    </form>
</x-ui.drawer>
