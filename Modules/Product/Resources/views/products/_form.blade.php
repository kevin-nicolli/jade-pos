@php
    use Modules\Product\Entities\Category;
    use Modules\Setting\Entities\Unit;

    $categories = Category::orderBy('category_name')->get();
    $units = Unit::with('baseUnit')->orderBy('name')->get();
    $categorySelected = old('category_id', $isEdit ? $product->category_id : null);
    $unitSelected = old('product_unit', $isEdit ? $product->product_unit : (optional($units->firstWhere('short_name', 'pc'))->short_name ?? ''));
    $symbology = old('product_barcode_symbology', $isEdit ? $product->product_barcode_symbology : 'EAN13');
    $taxType = old('product_tax_type', $isEdit ? $product->product_tax_type : '');
    $cost = old('product_cost', $isEdit ? $product->product_cost : null);
    $price = old('product_price', $isEdit ? $product->product_price : null);
    $wholesale = old('product_wholesale_price', $isEdit ? $product->product_wholesale_price : null);
    $minWholesale = old('product_minimum_purchase_as_wholesale', $isEdit ? $product->product_minimum_purchase_as_wholesale : 0);
    $quantity = old('product_quantity', $isEdit ? $product->product_quantity : null);
    $alert = old('product_stock_alert', $isEdit ? $product->product_stock_alert : 0);
    $tax = old('product_order_tax', $isEdit ? $product->product_order_tax : 0);
    $existingImages = $isEdit
        ? $product->getMedia('images')->map(fn ($media) => ['name' => $media->file_name, 'url' => $media->getUrl()])->all()
        : [];
    $categoryOptions = $categories->map(fn ($category) => [
        'value' => $category->id,
        'label' => $category->category_name,
    ])->all();
    $unitOptions = $units->map(fn ($unit) => [
        'value' => $unit->short_name,
        'label' => $unit->name . ' | ' . $unit->short_name,
        'subtitle' => ($unit->allow_decimal ? 'Allows decimal quantities' : 'Whole quantities only')
            . ((float) ($unit->conversion_factor ?? 1) !== 1.0 ? ' · factor ' . rtrim(rtrim(number_format((float) $unit->conversion_factor, 4, '.', ''), '0'), '.') : ''),
    ])->all();
    $unitMap = $units->mapWithKeys(fn ($unit) => [
        $unit->short_name => [
            'name' => $unit->name,
            'short' => $unit->short_name,
            'factor' => (float) ($unit->conversion_factor ?? 1),
            'base' => $unit->baseUnit?->short_name,
            'allow_decimal' => (bool) $unit->allow_decimal,
        ],
    ])->all();
@endphp

<form id="product-form" action="{{ $isEdit ? route('products.update', $product) : route('products.store') }}" method="POST" enctype="multipart/form-data" class="space-y-5" data-guard-unsaved data-stepper data-product-form>
    @csrf
    @if($isEdit)
        @method('patch')
    @endif

    <x-ui.step-bar :steps="[
        ['number' => 1, 'label' => 'Basics'],
        ['number' => 2, 'label' => 'Pricing'],
        ['number' => 3, 'label' => 'Stock & Tax'],
        ['number' => 4, 'label' => 'Review'],
    ]" :active="old('product_name') || old('product_cost') || old('product_unit') || old('product_quantity') ? 1 : 1" />

    <section data-step="1" class="space-y-5">
        <x-ui.card title="Basic Information" subtitle="Name, code, category and barcode symbology.">
            <div class="admin-form-grid">
                <x-ui.input label="Product Name" name="product_name" required :value="$isEdit ? $product->product_name : null" placeholder="e.g. Jade Rice 25kg" autocomplete="off" enterkeyhint="next" />
                <x-ui.input label="Code" name="product_code" required :value="$isEdit ? $product->product_code : null" placeholder="e.g. DEMO-001" autocomplete="off" enterkeyhint="next" hint="Must be unique. Letters, numbers and dashes work best." />
            </div>
            <div class="admin-form-grid">
                <div class="flex items-start gap-2">
                    <x-ui.combobox class="min-w-0 flex-1" label="Category" name="category_id" required placeholder="Select category" search-placeholder="Search categories…" empty-text="No categories found" :options="$categoryOptions" :selected="$categorySelected" />
                    <button type="button" class="btn btn-secondary mt-[26px] shrink-0" data-toggle="drawer" data-target="#categoryCreateDrawer" title="Add category" aria-label="Add category">
                        <x-ui.icon name="plus" class="h-4 w-4" /><span class="hidden sm:inline">Add</span>
                    </button>
                </div>
                <x-ui.select label="Barcode Symbology" name="product_barcode_symbology" id="barcode_symbology" required>
                    <option value="C128" @selected($symbology === 'C128')>Code 128</option>
                    <option value="C39" @selected($symbology === 'C39')>Code 39</option>
                    <option value="UPCA" @selected($symbology === 'UPCA')>UPC-A</option>
                    <option value="UPCE" @selected($symbology === 'UPCE')>UPC-E</option>
                    <option value="EAN13" @selected($symbology === 'EAN13')>EAN-13</option>
                    <option value="EAN8" @selected($symbology === 'EAN8')>EAN-8</option>
                </x-ui.select>
            </div>
        </x-ui.card>
        <div class="flex justify-end">
            <button type="button" class="btn btn-primary" data-step-next>Next: Pricing <x-ui.icon name="chevron-right" class="h-4 w-4" /></button>
        </div>
    </section>

    <section data-step="2" class="hidden space-y-5">
        <x-ui.card title="Pricing" subtitle="B2C retail and optional B2B wholesale pricing.">
            <div class="admin-form-grid-3">
                <x-ui.currency-input label="Cost" id="product_cost" name="product_cost" required :value="$cost" hint="What you pay per unit." />
                <x-ui.currency-input label="B2C Retail Price" id="product_price" name="product_price" required :value="$price" hint="Regular retail selling price." />
                <x-ui.currency-input label="B2B Wholesale Price (optional)" id="product_wholesale_price" name="product_wholesale_price" :value="$wholesale" placeholder="Same as retail" hint="Leave blank to fall back to the B2C retail price." />
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="rounded-xl border border-stone-200 bg-stone-50 p-3 text-sm text-stone-700">
                    <p class="text-xs font-semibold uppercase tracking-wide text-stone-500">B2C Retail Margin</p>
                    <p class="mt-1">Margin: <strong data-product-margin>—</strong></p>
                </div>
                <div class="rounded-xl border border-stone-200 bg-stone-50 p-3 text-sm text-stone-700">
                    <p class="text-xs font-semibold uppercase tracking-wide text-stone-500">B2B Wholesale Margin</p>
                    <p class="mt-1">Margin: <strong data-wholesale-margin>—</strong></p>
                    <p class="mt-1 hidden text-xs font-medium text-red-600" data-wholesale-warning>Wholesale price is below cost.</p>
                </div>
            </div>
            <x-ui.input label="Minimum Purchase As Wholesale" name="product_minimum_purchase_as_wholesale" type="number" min="0" step="any" inputmode="decimal" :value="$minWholesale" hint="Optional quantity threshold for automatic wholesale pricing. Leave blank to disable it." />
            <div class="mt-4 rounded-xl border border-stone-200 bg-stone-50 p-3 text-sm text-stone-700">
                <p class="mt-1 text-xs text-stone-500" data-unit-conversion>Select a unit to see its conversion.</p>
            </div>
        </x-ui.card>
        <div class="flex flex-wrap justify-between gap-2">
            <button type="button" class="btn btn-secondary" data-step-prev><x-ui.icon name="chevron-left" class="h-4 w-4" /> Back</button>
            <button type="button" class="btn btn-primary" data-step-next>Next: Stock &amp; Tax <x-ui.icon name="chevron-right" class="h-4 w-4" /></button>
        </div>
    </section>

    <section data-step="3" class="hidden space-y-5">
        <x-ui.card title="Stock, Unit & Tax" subtitle="Inventory levels, unit of measure and tax settings.">
            <div class="admin-form-grid-3">
                <x-ui.input label="Quantity" name="product_quantity" type="number" min="0" step="any" inputmode="decimal" required :value="$quantity" placeholder="0" hint="Whole numbers unless the selected unit allows decimals." />
                <x-ui.input label="Alert Quantity" name="product_stock_alert" type="number" min="0" step="1" inputmode="numeric" required :value="$alert" hint="Whole number low-stock threshold." />
                <x-ui.input label="Tax (%)" name="product_order_tax" type="number" min="0" max="100" step="1" inputmode="numeric" :value="$tax" hint="Whole percent from 0 to 100." />
            </div>
            <div class="admin-form-grid">
                <x-ui.select label="Tax Type" name="product_tax_type" id="product_tax_type">
                    <option value="" @selected($taxType === '' || $taxType === null)>None</option>
                    <option value="1" @selected((string) $taxType === '1')>Exclusive</option>
                    <option value="2" @selected((string) $taxType === '2')>Inclusive</option>
                </x-ui.select>
                <x-ui.combobox label="Unit" name="product_unit" required placeholder="Select unit" search-placeholder="Search units…" empty-text="No units found" :options="$unitOptions" :selected="$unitSelected" hint="Short name is shown after product quantity." />
            </div>
        </x-ui.card>
        <div class="flex flex-wrap justify-between gap-2">
            <button type="button" class="btn btn-secondary" data-step-prev><x-ui.icon name="chevron-left" class="h-4 w-4" /> Back</button>
            <button type="button" class="btn btn-primary" data-step-next>Next: Review <x-ui.icon name="chevron-right" class="h-4 w-4" /></button>
        </div>
    </section>

    <section data-step="4" class="hidden space-y-5">
        <x-ui.card title="Note" subtitle="Optional details shown on product pages.">
            <x-ui.textarea label="Product Note" name="product_note" rows="4" :value="$isEdit ? $product->product_note : null" placeholder="Optional notes shown on product details." />
        </x-ui.card>
        <x-ui.card title="Product Images" subtitle="Up to 3 images, max 1 MB each, 400x400 recommended.">
            <x-ui.dropzone variant="gallery" name="document[]" :existing="$existingImages" :max-files="3" :max-size="1024" hint="First image is used as the thumbnail." />
        </x-ui.card>
        @if($isEdit)
            <x-ui.card title="Audit Reason" subtitle="Explain why this product is changing.">
                <x-ui.audit-reason label="Reason for product change" hint="Stored in the audit history. Include price, cost, or stock edits." />
            </x-ui.card>
        @endif
        <div class="admin-sticky-actions">
            <a href="{{ route('products.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="button" class="btn btn-secondary" data-step-prev><x-ui.icon name="chevron-left" class="h-4 w-4" /> Back</button>
            @if($isEdit)
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Product</button>
            @else
                <button type="submit" name="save_action" value="add_another" class="btn btn-secondary">Save &amp; Add Another</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Product</button>
            @endif
        </div>
    </section>
</form>

@push('page_scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var form = document.getElementById('product-form');
            if (!form) return;
            var unitMap = @json($unitMap);
            var costEl = form.querySelector('[name="product_cost"]');
            var priceEl = form.querySelector('[name="product_price"]');
            var wholesaleEl = form.querySelector('[name="product_wholesale_price"]');
            var unitEl = form.querySelector('[name="product_unit"]');
            var marginEl = form.querySelector('[data-product-margin]');
            var wholesaleMarginEl = form.querySelector('[data-wholesale-margin]');
            var wholesaleWarningEl = form.querySelector('[data-wholesale-warning]');
            var unitHintEl = form.querySelector('[data-unit-conversion]');
            var number = function (el) {
                if (!el) return 0;
                if (window.jadeGetCurrencyNumber) return window.jadeGetCurrencyNumber(el);
                var n = parseFloat(String(el.value || '').replace(/[^0-9.-]/g, ''));
                return Number.isNaN(n) ? 0 : n;
            };
            var symbol = priceEl ? (priceEl.dataset.symbol || '₱') : '₱';
            var renderMargin = function (el, price, cost, alwaysShow) {
                if (!el) return;
                if (price <= 0 && cost <= 0 && !alwaysShow) {
                    el.textContent = '—';
                    el.className = '';
                    return;
                }
                var profit = price - cost;
                var pct = price > 0 ? (profit / price) * 100 : 0;
                el.textContent = symbol + profit.toFixed(2) + ' (' + pct.toFixed(1) + '%)';
                el.className = profit < 0 ? 'text-red-600' : 'text-emerald-700';
            };
            var updateMargin = function () {
                var cost = number(costEl);
                var price = number(priceEl);
                renderMargin(marginEl, price, cost, false);
                var wholesaleRaw = wholesaleEl ? String(wholesaleEl.value || '').trim() : '';
                var usesFallback = !wholesaleRaw || number(wholesaleEl) <= 0;
                var wholesale = usesFallback ? price : number(wholesaleEl);
                renderMargin(wholesaleMarginEl, wholesale, cost, true);
                if (wholesaleWarningEl) {
                    var belowCost = !usesFallback && wholesale < cost;
                    wholesaleWarningEl.classList.toggle('hidden', !belowCost);
                }
                var wholesaleLabel = wholesaleEl ? (wholesaleEl.closest('[class~="space-y-1.5"]')?.querySelector('label') || null) : null;
                if (wholesaleLabel) {
                    var hint = wholesaleLabel.parentElement?.querySelector('[id$="-hint"]');
                    if (hint) hint.textContent = usesFallback ? 'Using B2C retail price (fallback).' : 'Overrides the retail price for B2B sales.';
                }
            };
            var updateUnit = function () {
                if (!unitHintEl) return;
                var unit = unitMap[unitEl ? unitEl.value : ''] || null;
                if (!unit) {
                    unitHintEl.textContent = 'Select a unit to see its conversion.';
                    return;
                }
                var parts = [unit.allow_decimal ? 'Allows decimal quantities.' : 'Whole quantities only.'];
                if (unit.base && unit.factor && unit.factor !== 1) {
                    parts.unshift('1 ' + unit.short + ' = ' + unit.factor + ' ' + unit.base + '.');
                } else if (unit.factor && unit.factor !== 1) {
                    parts.unshift('Conversion factor: ' + unit.factor + '.');
                } else {
                    parts.unshift('Base unit (factor 1).');
                }
                unitHintEl.textContent = parts.join(' ');
            };
            wholesaleEl?.addEventListener('input', updateMargin);
            wholesaleEl?.addEventListener('change', updateMargin);
            priceEl?.addEventListener('input', updateMargin);
            costEl?.addEventListener('input', updateMargin);
            costEl?.addEventListener('change', updateMargin);
            priceEl?.addEventListener('change', updateMargin);
            unitEl?.addEventListener('change', updateUnit);
            updateMargin();
            updateUnit();

            if (window.matchMedia && window.matchMedia('(min-width: 768px)').matches && !document.querySelector('[data-drawer-root].is-open')) {
                var nameInput = form.querySelector('[name="product_name"]');
                if (nameInput && !nameInput.value && document.activeElement === document.body) {
                    setTimeout(function () { nameInput.focus(); }, 80);
                }
            }
        });
    </script>
@endpush
