<div class="relative space-y-3">
    @if (session()->has('message'))
        <div class="flex items-start justify-between gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert" data-alert>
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
            <table class="adjustment-table w-full text-sm">
                <thead>
                <tr>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wide text-stone-500">#</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wide text-stone-500">Product</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wide text-stone-500">Current Stock</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wide text-stone-500">Quantity</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wide text-stone-500">Type</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wide text-stone-500">Result</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wide text-stone-500">Action</th>
                </tr>
                </thead>
                <tbody>
                @if(!empty($products))
                    @foreach($products as $key => $product)
                        @php
                            $item = $product['product'] ?? $product;
                            $currentStock = (float) ($item['product_quantity'] ?? 0);
                            $unit = $item['product_unit'] ?? '';
                            $allowDecimal = (bool) ($unitAllowsDecimal[$unit] ?? false);
                            $quantity = $product['quantity'] ?? 1;
                            $type = $product['type'] ?? 'add';
                            $resulting = $type === 'sub' ? $currentStock - (float) $quantity : $currentStock + (float) $quantity;
                        @endphp
                        <tr data-adjustment-row data-stock="{{ $currentStock }}">
                            <td data-adjustment-cell="index" class="border-b border-stone-100 px-3 py-2.5 align-middle text-stone-700">{{ $key + 1 }}</td>
                            <td data-adjustment-cell="product" class="border-b border-stone-100 px-3 py-2.5 align-middle text-stone-700">
                                <span class="font-semibold text-stone-900">{{ $item['product_name'] ?? '' }}</span>
                                <span class="block text-xs text-stone-500">{{ $item['product_code'] ?? '' }}</span>
                                <input type="hidden" name="product_ids[]" value="{{ $item['id'] ?? '' }}">
                            </td>
                            <td data-adjustment-cell="stock" data-label="Current stock" class="border-b border-stone-100 px-3 py-2.5 align-middle text-stone-700">
                                <x-ui.badge variant="sky"><span data-adjustment-stock>{{ $currentStock }}</span> {{ $unit }}</x-ui.badge>
                            </td>
                            <td data-adjustment-cell="quantity" data-label="Quantity" class="border-b border-stone-100 px-3 py-2.5 align-middle text-stone-700">
                                <input type="number" name="quantities[]" data-adjustment-qty step="{{ $allowDecimal ? 'any' : '1' }}" inputmode="{{ $allowDecimal ? 'decimal' : 'numeric' }}" required aria-label="Quantity for {{ $item['product_name'] ?? 'product' }}" class="min-h-[48px] w-full min-w-[90px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100" value="{{ $quantity }}" min="{{ $allowDecimal ? '0.001' : '1' }}">
                            </td>
                            <td data-adjustment-cell="type" data-label="Type" class="border-b border-stone-100 px-3 py-2.5 align-middle text-stone-700">
                                <select name="types[]" data-adjustment-type aria-label="Adjustment type for {{ $item['product_name'] ?? 'product' }}" class="min-h-[48px] w-full min-w-[130px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                                    <option value="add" @selected($type === 'add')>(+) Add stock</option>
                                    <option value="sub" @selected($type === 'sub')>(−) Subtract stock</option>
                                </select>
                            </td>
                            <td data-adjustment-cell="result" data-label="Result" class="border-b border-stone-100 px-3 py-2.5 align-middle text-stone-700">
                                <span data-adjustment-result class="whitespace-nowrap font-semibold tabular-nums {{ $resulting < 0 ? 'text-red-700' : 'text-stone-900' }}">{{ $currentStock }} → {{ $resulting }}</span>
                                <span data-adjustment-warning class="mt-0.5 block text-xs font-medium text-red-600 {{ $resulting < 0 ? '' : 'hidden' }}">Stock would go negative.</span>
                            </td>
                            <td data-adjustment-cell="action" class="border-b border-stone-100 px-3 py-2.5 align-middle text-stone-700">
                                <button type="button" class="btn btn-danger min-h-[40px] px-3" wire:click="removeProduct({{ $key }})" aria-label="Remove product">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </td>
                        </tr>
                    @endforeach
                @else
                    <tr class="adjustment-empty-row">
                        <td colspan="7" class="px-3 py-8 text-center text-sm text-stone-500">
                            Please search &amp; select products!
                        </td>
                    </tr>
                @endif
                </tbody>
            </table>
        </div>
    </div>
</div>
