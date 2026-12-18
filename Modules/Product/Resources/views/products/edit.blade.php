@php use Modules\Product\Entities\Category; @endphp
@php use Modules\Setting\Entities\Unit; @endphp
@extends('layouts.app')

@section('title', 'Edit Product')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Products</a></li>
        <li class="breadcrumb-item active">Edit</li>
    </ol>
@endsection

@section('content')
    @php $isEdit = true; @endphp
    <form id="product-form" action="{{ route('products.update', $product) }}" method="POST" enctype="multipart/form-data" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <div class="grid gap-5 lg:grid-cols-3">
            <div class="space-y-5 lg:col-span-2">
                <x-ui.card title="Basic Information" subtitle="Name, code, category and barcode symbology.">
                    <div class="admin-form-grid">
                        <x-ui.input label="Product Name" name="product_name" required :value="$isEdit ? $product->product_name : null" placeholder="e.g. Jade Rice 25kg" autocomplete="off" />
                        <x-ui.input label="Code" name="product_code" required :value="$isEdit ? $product->product_code : null" placeholder="e.g. DEMO-001" autocomplete="off" />
                    </div>
                    <div class="admin-form-grid">
                        <div class="space-y-1.5">
                            <label for="category_id" class="block text-sm font-semibold text-stone-700">Category <span class="text-red-500">*</span></label>
                            <div class="flex gap-2">
                                <select name="category_id" id="category_id" required class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                                    <option value="" disabled @selected(!old('category_id', $isEdit ? $product->category_id : null))>Select Category</option>
                                    @foreach(Category::orderBy('category_name')->get() as $category)
                                        <option value="{{ $category->id }}" @selected(old('category_id', $isEdit ? $product->category_id : null) == $category->id)>{{ $category->category_name }}</option>
                                    @endforeach
                                </select>
                                <button type="button" onclick="document.getElementById('categoryCreateModal').classList.add('is-open');document.getElementById('categoryCreateModal').setAttribute('aria-hidden','false')" class="btn btn-secondary shrink-0" title="Add category"><i class="bi bi-plus-lg"></i><span class="hidden sm:inline">Add</span></button>
                            </div>
                            @error('category_id')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <x-ui.select label="Barcode Symbology" name="product_barcode_symbology" id="barcode_symbology" required>
                            <option value="C128" @selected(old('product_barcode_symbology', $isEdit ? $product->product_barcode_symbology : 'EAN13') === 'C128')>Code 128</option>
                            <option value="C39" @selected(old('product_barcode_symbology', $isEdit ? $product->product_barcode_symbology : 'EAN13') === 'C39')>Code 39</option>
                            <option value="UPCA" @selected(old('product_barcode_symbology', $isEdit ? $product->product_barcode_symbology : 'EAN13') === 'UPCA')>UPC-A</option>
                            <option value="UPCE" @selected(old('product_barcode_symbology', $isEdit ? $product->product_barcode_symbology : 'EAN13') === 'UPCE')>UPC-E</option>
                            <option value="EAN13" @selected(old('product_barcode_symbology', $isEdit ? $product->product_barcode_symbology : 'EAN13') === 'EAN13')>EAN-13</option>
                            <option value="EAN8" @selected(old('product_barcode_symbology', $isEdit ? $product->product_barcode_symbology : 'EAN13') === 'EAN8')>EAN-8</option>
                        </x-ui.select>
                    </div>
                </x-ui.card>

                <x-ui.card title="Pricing" subtitle="Cost, retail price and wholesale pricing.">
                    <div class="admin-form-grid-3">
                        <x-ui.input label="Cost" id="product_cost" name="product_cost" required inputmode="decimal" :value="$isEdit ? $product->product_cost : null" placeholder="0.00" />
                        <x-ui.input label="Price" id="product_price" name="product_price" required inputmode="decimal" :value="$isEdit ? $product->product_price : null" placeholder="0.00" />
                        <x-ui.input label="Wholesale Price" id="product_wholesale_price" name="product_wholesale_price" required inputmode="decimal" :value="$isEdit ? $product->product_wholesale_price : old('product_wholesale_price', 0)" placeholder="0.00" />
                    </div>
                    <x-ui.input label="Minimum Purchase As Wholesale" name="product_minimum_purchase_as_wholesale" type="number" min="0" step="1" inputmode="numeric" required :value="$isEdit ? $product->product_minimum_purchase_as_wholesale : null" hint="Quantity at which the wholesale price applies." />
                </x-ui.card>

                <x-ui.card title="Stock, Unit & Tax" subtitle="Inventory levels, unit of measure and tax settings.">
                    <div class="admin-form-grid-3">
                        <x-ui.input label="Quantity" name="product_quantity" type="number" min="0" step="any" inputmode="decimal" required :value="$isEdit ? $product->product_quantity : null" placeholder="0" />
                        <x-ui.input label="Alert Quantity" name="product_stock_alert" type="number" min="0" step="any" inputmode="numeric" required :value="$isEdit ? $product->product_stock_alert : old('product_stock_alert', 0)" />
                        <x-ui.input label="Tax (%)" name="product_order_tax" type="number" min="0" max="100" step="any" inputmode="decimal" :value="$isEdit ? $product->product_order_tax : null" />
                    </div>
                    <div class="admin-form-grid">
                        <x-ui.select label="Tax Type" name="product_tax_type" id="product_tax_type">
                            <option value="" @selected(old('product_tax_type', $isEdit ? $product->product_tax_type : '') === '' || old('product_tax_type', $isEdit ? $product->product_tax_type : '') === null)>None</option>
                            <option value="1" @selected(old('product_tax_type', $isEdit ? $product->product_tax_type : '') == 1)>Exclusive</option>
                            <option value="2" @selected(old('product_tax_type', $isEdit ? $product->product_tax_type : '') == 2)>Inclusive</option>
                        </x-ui.select>
                        <x-ui.select label="Unit" name="product_unit" id="product_unit" required placeholder="Select Unit" hint="Short name is shown after product quantity.">
                            @foreach(Unit::all() as $unit)
                                <option value="{{ $unit->short_name }}" @selected(old('product_unit', $isEdit ? $product->product_unit : '') == $unit->short_name)>{{ $unit->name . ' | ' . $unit->short_name }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                </x-ui.card>
            </div>

            <div class="space-y-5">
                <x-ui.card title="Note">
                    <x-ui.textarea label="Product Note" name="product_note" rows="5" :value="$isEdit ? $product->product_note : null" placeholder="Optional notes shown on product details." />
                </x-ui.card>

                <x-ui.card title="Product Images" subtitle="Up to 3 images, max 1MB each, 400x400 recommended.">
                    <div class="dropzone d-flex flex-wrap align-items-center justify-content-center rounded-xl border border-dashed border-stone-300 bg-stone-50 p-4" id="document-dropzone">
                        <div class="dz-message" data-dz-message>
                            <i class="bi bi-cloud-arrow-up text-2xl text-stone-400"></i>
                            <p class="mt-1 text-xs text-stone-500">Drop images here or click to upload</p>
                        </div>
                    </div>
                </x-ui.card>
            </div>
        </div>

        <div class="admin-sticky-actions">
            <a href="{{ route('products.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Product</button>
        </div>
    </form>

    @include('product::includes.category-modal')
@endsection

@section('third_party_scripts')
    <script src="{{ asset('js/dropzone.js') }}"></script>
@endsection

@push('page_scripts')
    <script>
        var uploadedDocumentMap = {};
        Dropzone.options.documentDropzone = {
            url: '{{ route('dropzone.upload') }}',
            maxFilesize: 1,
            acceptedFiles: '.jpg, .jpeg, .png',
            maxFiles: 3,
            addRemoveLinks: true,
            dictRemoveFile: "<i class='bi bi-x-circle text-danger'></i> remove",
            headers: { "X-CSRF-TOKEN": "{{ csrf_token() }}" },
            success: function (file, response) {
                $('#product-form').append('<input type="hidden" name="document[]" value="' + response.name + '">');
                uploadedDocumentMap[file.name] = response.name;
            },
            removedfile: function (file) {
                file.previewElement.remove();
                var name = typeof file.file_name !== 'undefined' ? file.file_name : uploadedDocumentMap[file.name];
                @if(!$isEdit)
                $.ajax({
                    type: "POST",
                    url: "{{ route('dropzone.delete') }}",
                    data: { '_token': "{{ csrf_token() }}", 'file_name': name },
                });
                @endif
                $('#product-form').find('input[name="document[]"][value="' + name + '"]').remove();
            },
            init: function () {
                @if($isEdit && $product->getMedia('images'))
                var files = {!! json_encode($product->getMedia('images')) !!};
                for (var i in files) {
                    var file = files[i];
                    this.options.addedfile.call(this, file);
                    this.options.thumbnail.call(this, file, file.original_url);
                    file.previewElement.classList.add('dz-complete');
                    $('#product-form').append('<input type="hidden" name="document[]" value="' + file.file_name + '">');
                }
                @endif
            }
        };
    </script>
    <script src="{{ asset('js/jquery-mask-money.js') }}"></script>
    <script>
        $(document).ready(function () {
            $('#product_cost, #product_price, #product_wholesale_price').maskMoney({
                prefix: '{{ settings()->currency->symbol }}',
                thousands: '{{ settings()->currency->thousand_separator }}',
                decimal: '{{ settings()->currency->decimal_separator }}',
            });
            @if($isEdit)
            $('#product_cost').maskMoney('mask');
            $('#product_price').maskMoney('mask');
            $('#product_wholesale_price').maskMoney('mask');
            @endif
            $('#product-form').on('submit', function () {
                $('#product_cost').val($('#product_cost').maskMoney('unmasked')[0]);
                $('#product_price').val($('#product_price').maskMoney('unmasked')[0]);
                $('#product_wholesale_price').val($('#product_wholesale_price').maskMoney('unmasked')[0]);
            });
        });
    </script>
@endpush
