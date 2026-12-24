<div class="space-y-4">
    @if (session()->has('message'))
        <div class="flex items-start justify-between gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert" data-alert>
            <span>{{ session('message') }}</span>
            <button type="button" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-red-700 hover:bg-red-100" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    @endif
    <x-ui.card title="Selected Product" subtitle="Choose a product and quantity.">
        <div class="admin-table-wrap">
            <table class="w-full text-sm">
                <thead>
                <tr>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wide text-stone-500">Product Name</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wide text-stone-500">Code</th>
                    <th class="border-b border-stone-200 bg-stone-50 px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wide text-stone-500">
                        Quantity <i class="bi bi-question-circle-fill text-sky-600" title="Max Quantity: 100"></i>
                    </th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    @if(!empty($product))
                        <td class="border-b border-stone-100 px-3 py-2.5 align-middle text-stone-700">{{ $product->product_name }}</td>
                        <td class="border-b border-stone-100 px-3 py-2.5 align-middle text-stone-700">{{ $product->product_code }}</td>
                        <td class="border-b border-stone-100 px-3 py-2.5 align-middle text-stone-700">
                            <input wire:model.live="quantity" class="min-h-[48px] w-full max-w-[200px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100" type="number" min="1" max="100" step="1" inputmode="numeric" value="{{ $quantity }}">
                        </td>
                    @else
                        <td colspan="3" class="px-3 py-8 text-center text-sm text-stone-500">
                            Please search &amp; select a product!
                        </td>
                    @endif
                </tr>
                </tbody>
            </table>
        </div>
        <div class="mt-4">
            <button wire:click="generateBarcodes({{ $product }}, {{ $quantity }})" type="button" class="btn btn-primary">
                <i class="bi bi-upc-scan"></i> Generate Barcodes
            </button>
        </div>
    </x-ui.card>

    <div wire:loading wire:target="generateBarcodes" class="flex justify-center py-2">
        <span class="inline-block h-5 w-5 animate-spin rounded-full border-2 border-emerald-200 border-t-emerald-600" role="status">
            <span class="sr-only">Loading...</span>
        </span>
    </div>

    @if(!empty($barcodes))
        <div class="no-print flex flex-wrap justify-end gap-2">
            <button type="button" onclick="window.print()" class="btn btn-secondary">
                <i class="bi bi-printer"></i> Print Labels
            </button>
            <button wire:click="getPdf" wire:loading.attr="disabled" type="button" class="btn btn-primary">
                <span wire:loading wire:target="getPdf" class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" role="status" aria-hidden="true"></span>
                <i wire:loading.remove wire:target="getPdf" class="bi bi-file-earmark-pdf"></i> Download PDF
            </button>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4" data-barcode-print-area>
            @foreach($barcodes as $barcode)
                <div class="rounded-xl border border-dashed border-stone-300 bg-sky-50 p-3 text-center">
                    <p class="mb-1 text-sm font-semibold text-stone-900">{{ $product->product_name }}</p>
                    <div>{!! preg_replace('/^\s*<\?xml[^>]*\?>\s*|<!DOCTYPE[^>]*>\s*/i', '', (string) $barcode) !!}</div>
                    <p class="mt-1 text-sm font-semibold text-stone-900 tabular-nums">Price: {{ format_currency($product->product_price) }}</p>
                </div>
            @endforeach
        </div>
    @endif
</div>
