@extends('layouts.app')

@section('title', 'Product Details')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Products</a></li>
        <li class="breadcrumb-item active">Details</li>
    </ol>
@endsection

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5 print:hidden">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-lg font-bold text-stone-900">{{ $product->product_name }}</h2>
                    <x-ui.badge variant="stone">{{ $product->product_code }}</x-ui.badge>
                    @if($product->product_quantity <= $product->product_stock_alert)
                        <x-ui.badge variant="amber" dot>Low stock</x-ui.badge>
                    @endif
                </div>
                <p class="mt-0.5 text-xs text-stone-500">{{ $product->category->category_name }} · {{ format_currency($product->product_price) }} · {{ $product->product_quantity . ' ' . $product->product_unit }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('products.index') }}" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Back to list</a>
                @can('access_reports')
                <a href="{{ route('audit-history.index', ['record_type' => $product::class, 'record_id' => $product->getKey()]) }}" class="btn btn-secondary"><i class="bi bi-clock-history"></i> Audit History</a>
                @endcan
                @can('edit_products')
                <button type="button" class="btn btn-secondary" data-inline-edit="#quickProductDrawer"
                        data-action="{{ route('products.quick-update', $product->id) }}"
                        data-title="Quick edit {{ $product->product_name }}"
                        data-fill-label="{{ $product->product_name }}"
                        data-fill="{{ json_encode(['quick_product_id' => $product->id, 'product_price' => $product->product_price, 'product_stock_alert' => $product->product_stock_alert]) }}"><i class="bi bi-lightning-charge"></i> Quick edit</button>
                <a href="{{ route('products.edit', $product->id) }}" class="btn btn-primary"><i class="bi bi-pencil"></i> Edit</a>
                @endcan
            </div>
        </div>

        <div class="grid gap-5 lg:grid-cols-3">
            <x-ui.card title="Product Information" class="lg:col-span-2">
                <div class="mb-4 rounded-xl border border-stone-200 bg-stone-50 p-3">
                    <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-500">Barcode ({{ $product->product_barcode_symbology }})</div>
                    <div class="mt-2 overflow-x-auto">{!! \Milon\Barcode\Facades\DNS1DFacade::getBarCodeSVG($product->product_code, $product->product_barcode_symbology, 2, 80) !!}</div>
                </div>
                <dl class="grid gap-4 sm:grid-cols-2">
                    <div><dt class="admin-detail-label">Product Code</dt><dd class="admin-detail-value mt-1">{{ $product->product_code }}</dd></div>
                    <div><dt class="admin-detail-label">Category</dt><dd class="admin-detail-value mt-1">{{ $product->category->category_name }}</dd></div>
                    <div><dt class="admin-detail-label">Cost</dt><dd class="admin-detail-value mt-1">{{ format_currency($product->product_cost) }}</dd></div>
                    <div><dt class="admin-detail-label">B2C Retail Price</dt><dd class="admin-detail-value mt-1">{{ format_currency($product->product_price) }}</dd></div>
                    <div><dt class="admin-detail-label">B2B Wholesale Price</dt><dd class="admin-detail-value mt-1">{{ format_currency($product->wholesale_price) }}@unless($product->hasExplicitWholesalePrice()) <span class="text-xs text-stone-500">(retail fallback)</span>@endunless</dd></div>
                    <div><dt class="admin-detail-label">Minimum Purchase As Wholesale</dt><dd class="admin-detail-value mt-1">{{ $product->product_minimum_purchase_as_wholesale }}</dd></div>
                    <div><dt class="admin-detail-label">Quantity</dt><dd class="admin-detail-value mt-1">{{ $product->product_quantity . ' ' . $product->product_unit }}</dd></div>
                    <div><dt class="admin-detail-label">Alert Quantity</dt><dd class="admin-detail-value mt-1">{{ $product->product_stock_alert }}</dd></div>
                    <div><dt class="admin-detail-label">Tax (%)</dt><dd class="admin-detail-value mt-1">{{ $product->product_order_tax ?? 'N/A' }}</dd></div>
                    <div>
                        <dt class="admin-detail-label">Tax Type</dt>
                        <dd class="admin-detail-value mt-1">
                            @if($product->product_tax_type == 1) Exclusive @elseif($product->product_tax_type == 2) Inclusive @else N/A @endif
                        </dd>
                    </div>
                    <div class="sm:col-span-2"><dt class="admin-detail-label">Note</dt><dd class="admin-detail-value mt-1">{{ $product->product_note ?? 'N/A' }}</dd></div>
                </dl>
            </x-ui.card>

            <div class="space-y-5">
                <x-ui.card title="Stock Worth">
                    <dl class="space-y-3">
                        <div class="flex items-center justify-between gap-3"><dt class="text-xs text-stone-500">At cost</dt><dd class="text-sm font-semibold text-stone-900 tabular-nums">{{ format_currency($product->product_cost * $product->product_quantity) }}</dd></div>
                        <div class="flex items-center justify-between gap-3"><dt class="text-xs text-stone-500">At regular price</dt><dd class="text-sm font-semibold text-stone-900 tabular-nums">{{ format_currency($product->product_price * $product->product_quantity) }}</dd></div>
                        <div class="flex items-center justify-between gap-3"><dt class="text-xs text-stone-500">At wholesale price</dt><dd class="text-sm font-semibold text-stone-900 tabular-nums">{{ format_currency($product->product_wholesale_price * $product->product_quantity) }}</dd></div>
                    </dl>
                </x-ui.card>
                <x-ui.card title="Images">
                    @php $mediaItems = $product->getMedia('images'); @endphp
                    @if($mediaItems->count())
                        <div class="grid grid-cols-2 gap-2">
                            @foreach($mediaItems as $media)
                                <img src="{{ $media->getUrl() }}" alt="Product image" class="h-32 w-full rounded-xl border border-stone-200 object-cover">
                            @endforeach
                        </div>
                    @else
                        <x-ui.empty-state title="No product images" description="Images uploaded on the edit form will appear here." />
                    @endif
                </x-ui.card>
            </div>
        </div>
    </div>
    @include('product::includes.quick-product-drawer', ['quickProductId' => $product->id])
@endsection
