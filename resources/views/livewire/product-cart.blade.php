<div>
    @if (session()->has('message'))
        <div class="mb-4 flex items-start justify-between gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert" data-alert>
            <span>{{ session('message') }}</span>
            <button type="button" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-red-700 hover:bg-red-100" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    @endif
    <div class="relative">
        <div wire:loading.flex class="absolute inset-0 z-10 items-center justify-center rounded-2xl bg-white/70">
            <span class="inline-block h-5 w-5 animate-spin rounded-full border-2 border-emerald-200 border-t-emerald-600" role="status">
                <span class="sr-only">Loading...</span>
            </span>
        </div>
        <div class="admin-table-wrap">
            <table class="w-full text-sm">
                <thead>
                <tr>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wide text-stone-500">Product</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-center text-[11px] font-semibold uppercase tracking-wide text-stone-500">Net Unit Price</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-center text-[11px] font-semibold uppercase tracking-wide text-stone-500">Stock</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-center text-[11px] font-semibold uppercase tracking-wide text-stone-500">Unit</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-center text-[11px] font-semibold uppercase tracking-wide text-stone-500">Quantity</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-center text-[11px] font-semibold uppercase tracking-wide text-stone-500">Discount</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-center text-[11px] font-semibold uppercase tracking-wide text-stone-500">Tax</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-center text-[11px] font-semibold uppercase tracking-wide text-stone-500">Sub Total</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-center text-[11px] font-semibold uppercase tracking-wide text-stone-500">Action</th>
                </tr>
                </thead>
                <tbody>
                <?php
                $total_item_tax = 0;
                $total_item_discount = 0;
                $gross_sub_total = 0;
                ?>
                @if($cart_items->isNotEmpty())
                    @foreach($cart_items as $cart_item)
                        <?php
                        $total_item_tax += $cart_item->options->product_tax;
                        $total_item_discount += $cart_item->options->product_discount;
                        $gross_sub_total += $cart_item->options->unit_price * $cart_item->qty;
                        ?>
                        <tr>
                            <td class="border-b border-stone-100 px-3 py-2.5 align-middle text-stone-700">
                                {{ $cart_item->name }} <br>
                                <x-ui.badge variant="emerald">{{ $cart_item->options->code }}</x-ui.badge>
                                @include('livewire.includes.product-cart-modal')
                            </td>

                            <td x-data="{ open{{ $cart_item->id }}: false }" class="border-b border-stone-100 px-3 py-2.5 text-center align-middle text-stone-700">
                                <span x-show="!open{{ $cart_item->id }}" @click="open{{ $cart_item->id }} = !open{{ $cart_item->id }}">
                                    @if(($cart_instance == 'sale' || $cart_instance == 'sale_return') &&
                                    $cart_item->qty >= $cart_item->options->wholesale_min_qty || $cart_item->options->product_discount)
                                        <span class="line-through">
                                            {{ format_currency($cart_item->options->base_price) }}
                                        </span>
                                    @endif
                                    @if(($cart_instance == 'sale' || $cart_instance == 'sale_return') && $cart_item->qty >= $cart_item->options->wholesale_min_qty)
                                        <span>{{ format_currency($cart_item->price) }}</span>
                                        <x-ui.badge variant="emerald" class="ml-1">Wholesale Price</x-ui.badge>
                                    @else
                                        {{ format_currency($cart_item->price) }}
                                    @endif
                                    @if($cart_item->options->product_discount)
                                        <x-ui.badge variant="sky" class="ml-1">Discounted Price</x-ui.badge>
                                    @endif
                                </span>

                                <div x-show="open{{ $cart_item->id }}">
                                    @include('livewire.includes.product-cart-price')
                                </div>
                            </td>

                            <td class="border-b border-stone-100 px-3 py-2.5 text-center align-middle text-stone-700">
                                <x-ui.badge variant="sky">{{ $cart_item->options->stock . ' ' . $cart_item->options->unit }}</x-ui.badge>
                            </td>

                            <td class="border-b border-stone-100 px-3 py-2.5 text-center align-middle text-stone-700">
                                @include('livewire.includes.product-cart-unit')
                            </td>

                            <td class="border-b border-stone-100 px-3 py-2.5 text-center align-middle text-stone-700">
                                @include('livewire.includes.product-cart-quantity')
                            </td>

                            <td class="border-b border-stone-100 px-3 py-2.5 text-center align-middle text-stone-700 tabular-nums">
                                {{ format_currency($cart_item->options->product_discount) }}
                            </td>

                            <td class="border-b border-stone-100 px-3 py-2.5 text-center align-middle text-stone-700 tabular-nums">
                                {{ format_currency($cart_item->options->product_tax) }}
                            </td>

                            <td class="border-b border-stone-100 px-3 py-2.5 text-center align-middle text-stone-700 tabular-nums">
                                {{ format_currency($cart_item->options->sub_total) }}
                            </td>

                            <td class="border-b border-stone-100 px-3 py-2.5 text-center align-middle text-stone-700">
                                <a href="#" wire:click.prevent="removeItem('{{ $cart_item->rowId }}')" class="inline-flex h-10 w-10 items-center justify-center rounded-lg text-red-600 hover:bg-red-50" aria-label="Remove item">
                                    <i class="bi bi-x-circle text-lg"></i>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                @else
                    <tr>
                        <td colspan="9" class="px-3 py-8 text-center text-sm text-stone-500">
                            Please search &amp; select products!
                        </td>
                    </tr>
                @endif
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-4 flex justify-end">
        <div class="admin-table-wrap w-full sm:max-w-md">
            <table class="w-full text-sm">
                <tbody>
                <tr>
                    <th class="border-b border-stone-100 px-3 py-2.5 text-left font-semibold text-stone-700">Gross Amount</th>
                    <td class="border-b border-stone-100 px-3 py-2.5 text-right tabular-nums">{{ format_currency($gross_sub_total) }}</td>
                </tr>

                @if($total_item_tax)
                    <tr>
                        <th class="border-b border-stone-100 px-3 py-2.5 text-left font-semibold text-stone-700">VAT ({{ config('cart.product_tax') }}%)</th>
                        <td class="border-b border-stone-100 px-3 py-2.5 text-right tabular-nums">(+) {{ format_currency($total_item_tax) }}</td>
                    </tr>
                @endif

                @if($total_item_discount)
                    <tr>
                        <th class="border-b border-stone-100 px-3 py-2.5 text-left font-semibold text-stone-700">Discount</th>
                        <td class="border-b border-stone-100 px-3 py-2.5 text-right tabular-nums">(-) {{ format_currency($total_item_discount) }}</td>
                    </tr>
                @endif
                <tr>
                    <th class="border-b border-stone-100 px-3 py-2.5 text-left font-semibold text-stone-700">Net Amount</th>
                    <td class="border-b border-stone-100 px-3 py-2.5 text-right tabular-nums">{{ format_currency(Cart::instance($cart_instance)->subtotal()) }}</td>
                </tr>
                @if(settings()->enable_order_tax)
                    <tr>
                        <th class="border-b border-stone-100 px-3 py-2.5 text-left font-semibold text-stone-700">Checkout VAT ({{ $global_tax }}%)</th>
                        <td class="border-b border-stone-100 px-3 py-2.5 text-right tabular-nums">(+) {{ format_currency(Cart::instance($cart_instance)->tax()) }}</td>
                    </tr>
                @endif
                @if(settings()->enable_order_discount)
                    <tr>
                        <th class="border-b border-stone-100 px-3 py-2.5 text-left font-semibold text-stone-700">Checkout Discount ({{ $global_discount }}%)</th>
                        <td class="border-b border-stone-100 px-3 py-2.5 text-right tabular-nums">(-) {{ format_currency(Cart::instance($cart_instance)->discount()) }}</td>
                    </tr>
                @endif
                @if(settings()->enable_shipping)
                    <tr>
                        <th class="border-b border-stone-100 px-3 py-2.5 text-left font-semibold text-stone-700">Shipping</th>
                        <td class="border-b border-stone-100 px-3 py-2.5 text-right tabular-nums">(+) {{ format_currency($shipping) }}</td>
                    </tr>
                @endif

                <tr>
                    <th class="px-3 py-2.5 text-left font-bold text-stone-900">Grand Total</th>
                    @php
                        $total_with_shipping = Cart::instance($cart_instance)->total() + (float) $shipping
                    @endphp
                    <th class="px-3 py-2.5 text-right font-bold text-stone-900 tabular-nums" data-cart-grand-total data-cart-total-value="{{ $total_with_shipping }}">
                        (=) {{ format_currency($total_with_shipping) }}
                    </th>
                </tr>
                </tbody>
            </table>
        </div>
    </div>

    @if(settings()->enable_shipping)
        <input type="hidden" value="{{ $shipping }}" name="shipping_amount">
    @else
        <input type="hidden" value="0" name="shipping_amount">
    @endif
    <input type="hidden" name="total_amount" value="{{ $total_with_shipping }}" data-cart-total>

    <div class="mt-4 grid gap-4 sm:grid-cols-3">
        @if(settings()->enable_order_tax)
            <div class="space-y-1.5">
                <label for="tax_percentage" class="block text-sm font-semibold text-stone-700">Checkout VAT (%)</label>
                <input id="tax_percentage" wire:model.blur="global_tax" type="number" class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100" min="0" max="100"
                       value="{{ $global_tax }}" name="tax_percentage" required>
            </div>
        @else
            <input type="hidden" name="tax_percentage" value="0">
        @endif
        @if(settings()->enable_order_discount)
            <div class="space-y-1.5">
                <label for="discount_percentage" class="block text-sm font-semibold text-stone-700">Checkout Discount (%)</label>
                <input id="discount_percentage" wire:model.blur="global_discount" type="number" class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100" min="0" max="100"
                       value="{{ $global_discount }}" name="discount_percentage" required>
            </div>
        @else
            <input type="hidden" name="discount_percentage" value="0">
        @endif
        @if(settings()->enable_shipping)
            <div class="space-y-1.5">
                <label for="shipping_amount" class="block text-sm font-semibold text-stone-700">Shipping</label>
                <input id="shipping_amount" wire:model.blur="shipping" type="number" name="shipping_amount" min="0" value="{{ $shipping }}" required step="0.01" class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
            </div>
        @endif
    </div>
</div>
