<?php

namespace Modules\Product\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Product\Entities\Brand;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Setting\Entities\Unit;

class CatalogImportService
{
    private ?string $loadError = null;

    public function __construct(private CatalogImageService $images)
    {
    }

    public function path(): string
    {
        return (string) config('catalog_import.staging_path', storage_path('app/imports/suysing_staging.json'));
    }

    public function exists(): bool
    {
        return is_file($this->path());
    }

    public function error(): ?string
    {
        return $this->loadError;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function loadItems(): array
    {
        $this->loadError = null;
        $path = $this->path();

        if (!is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->loadError = 'Staging JSON is not valid: ' . json_last_error_msg();

            return [];
        }

        $list = $this->extractItemList($decoded);
        if ($list === null) {
            $this->loadError = 'Staging JSON has no product list.';

            return [];
        }

        $items = [];
        $seen = [];
        foreach ($list as $index => $raw) {
            if (!is_array($raw)) {
                continue;
            }

            $item = $this->normalizeItem($raw, (int) $index);
            $key = $item['source_sku'] !== '' ? $item['source_sku'] : 'row-' . $index;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $items[] = $item;
        }

        return $items;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public function decorate(array $items): array
    {
        $existing = $this->existingMap($items);

        foreach ($items as &$item) {
            if ($item['status'] === 'ignored') {
                $item['selectable'] = false;
                continue;
            }

            $item['status'] = ($existing[$item['source_sku']] ?? false) ? 'already_exists' : 'pending';
            $item['selectable'] = $item['status'] === 'pending';
        }
        unset($item);

        return $items;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, bool>
     */
    public function existingMap(array $items): array
    {
        $skus = [];
        $barcodes = [];
        foreach ($items as $item) {
            if (($item['source_sku'] ?? '') !== '') {
                $skus[] = (string) $item['source_sku'];
            }
            if (($item['barcode'] ?? '') !== '') {
                $barcodes[] = (string) $item['barcode'];
            }
        }

        $skus = array_values(array_unique($skus));
        $barcodes = array_values(array_unique($barcodes));
        $codes = array_values(array_unique(array_merge($skus, $barcodes)));

        $bySource = [];
        $byBarcode = [];
        $byCode = [];

        if ($skus !== [] || $barcodes !== []) {
            $products = Product::withTrashed()
                ->select(['id', 'source_sku', 'barcode', 'product_code'])
                ->where(function ($query) use ($skus, $barcodes, $codes) {
                    $started = false;
                    if ($skus !== []) {
                        $query->whereIn('source_sku', $skus);
                        $started = true;
                    }
                    if ($barcodes !== []) {
                        $started ? $query->orWhereIn('barcode', $barcodes) : $query->whereIn('barcode', $barcodes);
                        $started = true;
                    }
                    if ($codes !== []) {
                        $started ? $query->orWhereIn('product_code', $codes) : $query->whereIn('product_code', $codes);
                    }
                })
                ->get();

            foreach ($products as $product) {
                if ($product->source_sku !== null && $product->source_sku !== '') {
                    $bySource[(string) $product->source_sku] = $product->id;
                }
                if ($product->barcode !== null && $product->barcode !== '') {
                    $byBarcode[(string) $product->barcode] = $product->id;
                }
                if ($product->product_code !== null && $product->product_code !== '') {
                    $byCode[(string) $product->product_code] = $product->id;
                }
            }
        }

        $result = [];
        foreach ($items as $item) {
            $sku = (string) ($item['source_sku'] ?? '');
            $barcode = (string) ($item['barcode'] ?? '');
            $result[$sku] = ($sku !== '' && (isset($bySource[$sku]) || isset($byCode[$sku])))
                || ($barcode !== '' && (isset($byBarcode[$barcode]) || isset($byCode[$barcode])));
        }

        return $result;
    }

    /**
     * @param  array<int, string>  $skus
     */
    public function ignoreSkus(array $skus): int
    {
        $path = $this->path();
        if (!is_file($path)) {
            return 0;
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            return 0;
        }

        $wanted = array_fill_keys(array_map('strval', $skus), true);
        if ($wanted === []) {
            return 0;
        }

        if (array_is_list($decoded)) {
            $items = &$decoded;
        } else {
            $listKey = $this->findListKey($decoded);
            if ($listKey === null) {
                return 0;
            }
            $items = &$decoded[$listKey];
        }

        $count = 0;
        foreach ($items as $index => &$raw) {
            if (!is_array($raw)) {
                continue;
            }
            $item = $this->normalizeItem($raw, (int) $index);
            if (!isset($wanted[$item['source_sku']])) {
                continue;
            }
            $raw['status'] = 'ignored';
            $raw['ignored_at'] = now()->toIso8601String();
            $count++;
        }
        unset($raw);

        if ($count > 0) {
            file_put_contents(
                $path,
                json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL,
                LOCK_EX
            );
        }

        return $count;
    }

    /**
     * Add a scraped item to the staging file, replacing a matching SKU or barcode.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public function stageItem(array $raw): array
    {
        $staged = $this->stageItems([$raw]);

        return $staged[0] ?? $this->normalizeItem($raw, 0);
    }

    /**
     * Add a batch of scraped items to the staging file in one write.
     *
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<int, array<string, mixed>>
     */
    public function stageItems(array $rawItems): array
    {
        $path = $this->path();
        $decoded = [];

        if (is_file($path)) {
            $contents = (string) file_get_contents($path);
            if (trim($contents) !== '') {
                $decoded = json_decode($contents, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new \RuntimeException('Staging JSON is not valid: ' . json_last_error_msg());
                }
            }
        }

        if (!is_array($decoded) || $decoded === []) {
            $decoded = ['products' => []];
        }

        if (array_is_list($decoded)) {
            $items = &$decoded;
        } else {
            $listKey = $this->findListKey($decoded);
            if ($listKey === null) {
                $listKey = 'products';
                $decoded[$listKey] = [];
            } elseif (!is_array($decoded[$listKey])) {
                $decoded[$listKey] = [];
            }
            $items = &$decoded[$listKey];
        }

        $staged = [];
        foreach ($rawItems as $raw) {
            if (!is_array($raw) || $raw === []) {
                continue;
            }

            $item = $this->normalizeItem($raw, count($items));
            $matchedIndex = null;
            foreach ($items as $index => $existingRaw) {
                if (!is_array($existingRaw)) {
                    continue;
                }

                $existing = $this->normalizeItem($existingRaw, (int) $index);
                $sameSku = $item['source_sku'] !== '' && $item['source_sku'] === $existing['source_sku'];
                $sameBarcode = $item['barcode'] !== '' && $item['barcode'] === $existing['barcode'];
                if ($sameSku || $sameBarcode) {
                    $matchedIndex = $index;
                    break;
                }
            }

            $raw['status'] = 'pending';
            if ($matchedIndex !== null) {
                $items[$matchedIndex] = $raw;
            } else {
                $items[] = $raw;
            }

            $staged[] = $item;
        }
        unset($items);

        if ($staged === []) {
            return [];
        }

        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        file_put_contents(
            $path,
            json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL,
            LOCK_EX
        );

        return $staged;
    }

    /**
     * @param  array<int, string>  $selectedSkus
     * @param  array<string, array<string, mixed>>  $overrides
     * @return array{imported: int, skipped_existing: int, skipped_ignored: int, skipped_missing: int, images: int, products: array<int, array<string, mixed>>}
     */
    public function importSelected(array $selectedSkus, array $overrides = []): array
    {
        $items = $this->loadItems();
        if ($this->loadError !== null) {
            throw new \RuntimeException($this->loadError);
        }

        $keyed = [];
        foreach ($items as $item) {
            $keyed[$item['source_sku']] = $item;
        }

        $existing = $this->existingMap($items);
        $summary = [
            'imported' => 0,
            'skipped_existing' => 0,
            'skipped_ignored' => 0,
            'skipped_missing' => 0,
            'images' => 0,
            'products' => [],
        ];

        $plan = [];
        $seenBarcodes = [];
        $selectedSkus = array_values(array_unique(array_map('strval', $selectedSkus)));

        foreach ($selectedSkus as $sku) {
            if (!isset($keyed[$sku])) {
                $summary['skipped_missing']++;
                continue;
            }

            $item = $keyed[$sku];
            if ($item['status'] === 'ignored') {
                $summary['skipped_ignored']++;
                continue;
            }

            if ($existing[$sku] ?? false) {
                $summary['skipped_existing']++;
                continue;
            }

            $override = $overrides[$sku] ?? [];
            if (!is_array($override)) {
                $override = [];
            }

            $retail = array_key_exists('retail_price', $override) && $override['retail_price'] !== null && $override['retail_price'] !== ''
                ? $this->moneyValue($override['retail_price'])
                : $item['retail_price'];
            $wholesale = array_key_exists('wholesale_price', $override) && $override['wholesale_price'] !== null && $override['wholesale_price'] !== ''
                ? $this->moneyValue($override['wholesale_price'])
                : $item['wholesale_price'];
            $caseQty = array_key_exists('case_qty', $override) && $override['case_qty'] !== null && $override['case_qty'] !== ''
                ? max(1, (int) $override['case_qty'])
                : $item['case_qty'];

            if ($item['barcode'] !== '') {
                if (isset($seenBarcodes[$item['barcode']])) {
                    $summary['skipped_existing']++;
                    continue;
                }
                $seenBarcodes[$item['barcode']] = true;
            }

            $item['retail_price'] = $retail;
            $item['wholesale_price'] = $wholesale;
            $item['case_qty'] = $caseQty;
            $item['unit'] = $item['unit'] ?: 'pc';
            $plan[] = $item;
        }

        foreach ($plan as &$row) {
            $row['image_paths'] = [];
            $imageSources = $row['image_urls'] ?? [];
            if ($imageSources === [] && $row['image_url'] !== '') {
                $imageSources = [$row['image_url']];
            }

            foreach (array_slice($imageSources, 0, 3) as $index => $source) {
                $baseName = $row['source_sku'] . ($index > 0 ? '-' . ($index + 1) : '');
                $stored = $this->images->fetchAndStoreWebp($source, $baseName);
                if ($stored !== null) {
                    $row['image_paths'][] = $stored;
                }
            }
            $row['image_path'] = $row['image_paths'][0] ?? null;
        }
        unset($row);

        DB::transaction(function () use (&$plan, &$summary) {
            foreach ($plan as $row) {
                if ($this->productExistsFor($row)) {
                    $summary['skipped_existing']++;
                    continue;
                }

                $category = $this->findOrCreateCategory($row['category']);
                $brand = $this->findOrCreateBrand($row['brand']);
                $unit = $this->findOrCreateUnit($row['unit']);
                $code = $this->uniqueProductCode($row);
                $needsPriceReview = $row['retail_price'] === null || (float) $row['retail_price'] <= 0;
                $wholesalePrice = $row['wholesale_price'] !== null && (float) $row['wholesale_price'] > 0
                    ? (float) $row['wholesale_price']
                    : null;

                $product = Product::create([
                    'category_id' => $category->id,
                    'brand_id' => $brand?->id,
                    'product_name' => $row['name'] ?: $row['source_sku'],
                    'product_code' => $code,
                    'source_sku' => $row['source_sku'] !== '' ? $row['source_sku'] : null,
                    'barcode' => $row['barcode'] !== '' ? $row['barcode'] : null,
                    'product_barcode_symbology' => $this->symbology($row['barcode']),
                    'product_quantity' => 0,
                    'stock_quantity' => 0,
                    'product_cost' => 0,
                    'product_price' => $row['retail_price'] ?? 0,
                    'product_wholesale_price' => $wholesalePrice,
                    'product_unit' => $unit->short_name,
                    'base_unit_id' => $unit->id,
                    'pack_info' => $row['pack_info'] ?: null,
                    'case_qty' => $row['case_qty'] ?: null,
                    'product_stock_alert' => 0,
                    'product_minimum_purchase_as_wholesale' => $row['case_qty'] ?: null,
                    'product_order_tax' => 0,
                    'product_tax_type' => 0,
                    'product_note' => $row['description'] ?: null,
                    'product_image' => $row['image_path'] ?: null,
                    'needs_price_review' => $needsPriceReview,
                    'created_by' => auth()->id() ?? 1,
                ]);

                foreach ($row['image_paths'] as $imagePath) {
                    if (!empty($imagePath)) {
                        $this->images->attachToProduct($product, $imagePath);
                        $summary['images']++;
                    }
                }

                $summary['imported']++;
                $summary['products'][] = [
                    'id' => $product->id,
                    'name' => $product->product_name,
                    'source_sku' => $product->source_sku,
                ];
            }
        });

        return $summary;
    }

    private function productExistsFor(array $row): bool
    {
        $sku = (string) ($row['source_sku'] ?? '');
        $barcode = (string) ($row['barcode'] ?? '');

        if ($sku === '' && $barcode === '') {
            return false;
        }

        return Product::withTrashed()
            ->where(function ($query) use ($sku, $barcode) {
                $started = false;
                if ($sku !== '') {
                    $query->where('source_sku', $sku)->orWhere('product_code', $sku);
                    $started = true;
                }
                if ($barcode !== '') {
                    $started
                        ? $query->orWhere('barcode', $barcode)->orWhere('product_code', $barcode)
                        : $query->where('barcode', $barcode)->orWhere('product_code', $barcode);
                }
            })
            ->exists();
    }

    private function findOrCreateCategory(string $name): Category
    {
        $name = trim($name) ?: 'Uncategorized';
        $existing = Category::whereRaw('LOWER(category_name) = ?', [mb_strtolower($name)])->first();
        if ($existing) {
            return $existing;
        }

        $base = 'CAT-' . strtoupper(substr(sha1($name), 0, 8));
        $code = $base;
        $suffix = 2;
        while (Category::withTrashed()->where('category_code', $code)->exists()) {
            $code = $base . '-' . $suffix++;
        }

        return Category::create([
            'category_code' => $code,
            'category_name' => $name,
            'created_by' => auth()->id() ?? 1,
        ]);
    }

    private function findOrCreateBrand(string $name): ?Brand
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        $existing = Brand::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        if ($existing) {
            return $existing;
        }

        return Brand::create(['name' => $name]);
    }

    private function findOrCreateUnit(string $name): Unit
    {
        $original = trim($name) ?: 'pc';
        $short = strtolower((string) preg_replace('/\s+/', '', $original));
        $short = (string) preg_replace('/[^a-z0-9_-]/', '', $short);
        $short = $short !== '' ? substr($short, 0, 20) : 'pc';

        $existing = Unit::where('short_name', $short)->first();
        if ($existing) {
            return $existing;
        }

        return Unit::create([
            'name' => $original,
            'short_name' => $short,
            'conversion_factor' => 1,
            'allow_decimal' => $short === 'kg',
            'is_active' => true,
            'created_by' => auth()->id() ?? 1,
        ]);
    }

    private function uniqueProductCode(array $row): string
    {
        $base = trim((string) ($row['source_sku'] ?: ($row['barcode'] ?: 'IMP-' . strtoupper(substr(sha1($row['name'] ?? ''), 0, 8)))));
        $base = substr($base, 0, 200) ?: 'IMPORTED';
        $code = $base;
        $suffix = 2;

        while (Product::withTrashed()->where('product_code', $code)->exists()) {
            $code = $base . '-' . $suffix++;
        }

        return $code;
    }

    private function symbology(string $barcode): string
    {
        if (preg_match('/^\d{13}$/', $barcode) === 1) {
            return 'EAN13';
        }
        if (preg_match('/^\d{12}$/', $barcode) === 1) {
            return 'UPCA';
        }
        if (preg_match('/^\d{8}$/', $barcode) === 1) {
            return 'EAN8';
        }

        return 'C128';
    }

    private function extractItemList(mixed $data): ?array
    {
        if (!is_array($data)) {
            return null;
        }

        if (array_is_list($data)) {
            return $data;
        }

        $listKey = $this->findListKey($data);
        if ($listKey !== null) {
            return array_values($data[$listKey]);
        }

        if (isset($data['name']) || isset($data['product_name']) || isset($data['source_sku'])) {
            return [$data];
        }

        return null;
    }

    private function findListKey(array $data): ?string
    {
        foreach (['products', 'items', 'data', 'skus', 'records'] as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                return $key;
            }
        }

        return null;
    }

    private function normalizeItem(array $raw, int $index): array
    {
        $packRaw = $this->text($raw['pack_info'] ?? $raw['pack'] ?? $raw['packing'] ?? $raw['pack_size'] ?? $raw['pack_description'] ?? '');
        $pack = $this->parsePackInfo($packRaw);
        $sourceSku = $this->text($raw['source_sku'] ?? $raw['sku'] ?? $raw['supplier_sku'] ?? $raw['item_code'] ?? '');
        $barcode = $this->text($raw['barcode'] ?? $raw['ean'] ?? $raw['upc'] ?? $raw['gtin'] ?? '');
        if ($sourceSku === '') {
            $sourceSku = $barcode !== '' ? $barcode : 'row-' . $index;
        }

        $imageUrl = $this->text($raw['image_url'] ?? $raw['image'] ?? $raw['imageUrl'] ?? $raw['img'] ?? $raw['thumbnail'] ?? $raw['photo'] ?? $raw['photo_url'] ?? '');
        $imageUrls = [];
        if (is_array($raw['image_urls'] ?? null)) {
            foreach ($raw['image_urls'] as $candidate) {
                $candidate = $this->text($candidate);
                if ($candidate !== '') {
                    $imageUrls[] = $candidate;
                }
            }
        }
        if ($imageUrl !== '') {
            array_unshift($imageUrls, $imageUrl);
        }
        $imageUrls = array_values(array_unique($imageUrls));
        $imageUrl = $imageUrls[0] ?? '';

        $caseQty = $this->intValue($raw['case_qty'] ?? $raw['pcs_per_case'] ?? $raw['case_pack'] ?? null) ?? $pack['case_qty'];
        $status = strtolower($this->text($raw['status'] ?? 'pending'));
        if (!in_array($status, ['pending', 'ignored', 'already_exists'], true)) {
            $status = 'pending';
        }

        return [
            'source_sku' => $sourceSku,
            'sku' => $sourceSku,
            'barcode' => $barcode,
            'name' => $this->text($raw['name'] ?? $raw['product_name'] ?? $raw['title'] ?? $raw['description'] ?? '') ?: $sourceSku,
            'brand' => $this->text($raw['brand'] ?? $raw['brand_name'] ?? $raw['manufacturer'] ?? ''),
            'category' => $this->text($raw['category'] ?? $raw['category_name'] ?? $raw['product_category'] ?? ''),
            'unit' => $this->text($raw['unit'] ?? $raw['uom'] ?? $raw['unit_short_name'] ?? ''),
            'pack_info' => $packRaw,
            'pack' => $pack,
            'case_qty' => $caseQty,
            'description' => $this->text($raw['description'] ?? $raw['note'] ?? $raw['product_note'] ?? ''),
            'retail_price' => $this->moneyValue($raw['retail_price'] ?? $raw['price'] ?? $raw['srp'] ?? $raw['unit_price'] ?? null),
            'wholesale_price' => $this->moneyValue($raw['wholesale_price'] ?? $raw['wholesale'] ?? $raw['b2b_price'] ?? null),
            'image_url' => $imageUrl,
            'image_urls' => $imageUrls,
            'source_url' => $this->text($raw['source_url'] ?? $raw['url'] ?? ''),
            'status' => $status,
            'raw_index' => $index,
        ];
    }

    private function parsePackInfo(string $raw): array
    {
        $raw = trim($raw);
        $caseQty = null;
        $size = null;

        if ($raw !== '' && preg_match('/^\s*(\d+)\s*[\/\-xX×*]\s*(\d+(?:\.\d+)?)\s*([a-zA-Z]+)?\s*$/', $raw, $matches) === 1) {
            $caseQty = (int) $matches[1];
            $size = trim($matches[2] . ($matches[3] ?? ''));
        }

        return [
            'raw' => $raw,
            'case_qty' => $caseQty,
            'size' => $size !== '' ? $size : null,
        ];
    }

    private function text(mixed $value): string
    {
        if (is_string($value) || is_int($value)) {
            return trim((string) $value);
        }
        if (is_float($value)) {
            return floor($value) === $value ? sprintf('%.0f', $value) : trim((string) $value);
        }

        return '';
    }

    private function intValue(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            return null;
        }
        $number = (int) $value;

        return $number > 0 ? $number : null;
    }

    private function moneyValue(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value)) {
            $value = preg_replace('/[^0-9.\-]/', '', $value);
            if ($value === '' || $value === null) {
                return null;
            }
        }
        if (!is_numeric($value)) {
            return null;
        }

        $amount = (float) $value;

        return $amount >= 0 ? round($amount, 2) : null;
    }
}
