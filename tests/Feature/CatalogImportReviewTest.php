<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Product\Entities\Brand;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class CatalogImportReviewTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    private string $stagingPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        $this->actingAs($this->adminUser());

        Storage::fake('public');

        $dir = storage_path('framework/testing');
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $this->stagingPath = $dir . '/suysing_staging_' . uniqid() . '.json';
        config(['catalog_import.staging_path' => $this->stagingPath]);
    }

    protected function tearDown(): void
    {
        if (isset($this->stagingPath) && is_file($this->stagingPath)) {
            unlink($this->stagingPath);
        }

        parent::tearDown();
    }

    private function writeStaging(array $items): void
    {
        file_put_contents($this->stagingPath, json_encode(['products' => $items], JSON_PRETTY_PRINT));
    }

    private function pngBytes(): string
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);

        return (string) $bytes;
    }

    private function productPageHtml(string $name, string $sku, string $price): string
    {
        return <<<HTML
<!doctype html>
<html>
<head>
    <title>{$name}</title>
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "Product",
        "name": "{$name}",
        "sku": "{$sku}",
        "offers": {"@type": "Offer", "price": "{$price}", "priceCurrency": "PHP"}
    }
    </script>
</head>
<body><h1>{$name}</h1></body>
</html>
HTML;
    }

    public function test_imports_only_checked_items_with_zero_stock_and_skips_existing_products(): void
    {
        $existingBySku = $this->createProduct([
            'product_name' => 'Existing SKU Product',
            'product_code' => 'LIVE-SKU-1',
            'source_sku' => 'SKU-EXISTING',
            'barcode' => '8888888888888',
            'product_price' => 15,
            'product_wholesale_price' => 12,
            'product_quantity' => 7,
        ]);
        $existingByBarcode = $this->createProduct([
            'product_name' => 'Existing Barcode Product',
            'product_code' => 'LIVE-BARCODE-1',
            'source_sku' => null,
            'barcode' => '7777777777777',
            'product_price' => 20,
            'product_quantity' => 3,
        ]);

        $this->writeStaging([
            [
                'source_sku' => 'SKU-NEW',
                'barcode' => '1234567890123',
                'name' => 'New Checked Product',
                'brand' => 'New Brand',
                'category' => 'New Category',
                'unit' => 'box',
                'pack_info' => '72/55G',
                'image_url' => 'https://images.example.test/new.png',
                'retail_price' => null,
                'wholesale_price' => null,
            ],
            [
                'source_sku' => 'SKU-OVERRIDE',
                'barcode' => '1234567890999',
                'name' => 'Override Product',
                'brand' => 'Override Brand',
                'category' => 'Override Category',
                'unit' => 'pc',
                'pack_info' => '24/100G',
                'retail_price' => 0,
                'wholesale_price' => 0,
            ],
            [
                'source_sku' => 'SKU-EXISTING',
                'barcode' => '8888888888888',
                'name' => 'Staging Existing SKU Name',
                'brand' => 'Other Brand',
                'category' => 'Other Category',
                'retail_price' => 999,
                'wholesale_price' => 888,
            ],
            [
                'source_sku' => 'SKU-BARCODE',
                'barcode' => '7777777777777',
                'name' => 'Staging Existing Barcode Name',
                'brand' => 'Other Brand',
                'category' => 'Other Category',
                'retail_price' => 999,
            ],
            [
                'source_sku' => 'SKU-UNCHECKED',
                'barcode' => '1111111111111',
                'name' => 'Unchecked Product',
                'brand' => 'Unchecked Brand',
                'category' => 'Unchecked Category',
            ],
        ]);

        Http::fake([
            'https://images.example.test/*' => Http::response($this->pngBytes(), 200, ['Content-Type' => 'image/png']),
        ]);

        $response = $this->post(route('admin.products.import-review.commit'), [
            'selected' => ['SKU-NEW', 'SKU-OVERRIDE', 'SKU-EXISTING', 'SKU-BARCODE'],
            'overrides' => [
                'SKU-OVERRIDE' => [
                    'retail_price' => '12.50',
                    'wholesale_price' => '10.00',
                    'case_qty' => 24,
                ],
            ],
        ]);

        $response->assertRedirect(route('admin.products.import-review.index'));

        $new = Product::where('source_sku', 'SKU-NEW')->firstOrFail();
        $this->assertSame('New Checked Product', $new->product_name);
        $this->assertSame('1234567890123', $new->barcode);
        $this->assertSame('EAN13', $new->product_barcode_symbology);
        $this->assertSame(0.0, (float) $new->stock_quantity);
        $this->assertSame(0.0, (float) $new->product_quantity);
        $this->assertTrue($new->needs_price_review);
        $this->assertSame('72/55G', $new->pack_info);
        $this->assertSame(72, $new->case_qty);
        $this->assertSame('New Category', Category::findOrFail($new->category_id)->category_name);
        $this->assertSame('New Brand', Brand::findOrFail($new->brand_id)->name);
        $this->assertSame('box', $new->product_unit);
        $this->assertDatabaseHas('units', ['short_name' => 'box']);

        $webpFiles = Storage::disk('public')->allFiles('products');
        $this->assertCount(1, $webpFiles);
        $this->assertStringEndsWith('.webp', $webpFiles[0]);

        $override = Product::where('source_sku', 'SKU-OVERRIDE')->firstOrFail();
        $this->assertEquals(12.5, (float) $override->product_price);
        $this->assertEquals(10.0, (float) $override->product_wholesale_price);
        $this->assertSame(24, $override->case_qty);
        $this->assertFalse($override->needs_price_review);
        $this->assertSame(0.0, (float) $override->stock_quantity);

        $existingBySku->refresh();
        $this->assertSame('Existing SKU Product', $existingBySku->product_name);
        $this->assertEquals(15.0, (float) $existingBySku->product_price);
        $this->assertEquals(12.0, (float) $existingBySku->product_wholesale_price);
        $this->assertEquals(7.0, (float) $existingBySku->product_quantity);

        $existingByBarcode->refresh();
        $this->assertSame('Existing Barcode Product', $existingByBarcode->product_name);
        $this->assertEquals(20.0, (float) $existingByBarcode->product_price);
        $this->assertEquals(3.0, (float) $existingByBarcode->product_quantity);

        $this->assertDatabaseMissing('products', ['source_sku' => 'SKU-UNCHECKED']);
        $this->assertDatabaseMissing('brands', ['name' => 'Unchecked Brand']);
        $this->assertDatabaseMissing('categories', ['category_name' => 'Unchecked Category']);
        $this->assertSame(4, Product::withTrashed()->count());
    }

    public function test_review_filters_and_ignore_updates_the_staging_file(): void
    {
        $existing = $this->createProduct([
            'product_code' => 'LIVE-1',
            'source_sku' => 'SKU-LIVE',
            'barcode' => '2222222222222',
            'product_price' => 9,
        ]);

        $this->writeStaging([
            [
                'source_sku' => 'SKU-LIVE',
                'barcode' => '2222222222222',
                'name' => 'Live Item',
                'brand' => 'Live Brand',
                'category' => 'Live Category',
            ],
            [
                'source_sku' => 'SKU-IGNORE',
                'barcode' => '3333333333333',
                'name' => 'Ignored Item',
                'brand' => 'Ignore Brand',
                'category' => 'Ignore Category',
            ],
        ]);

        $this->get(route('admin.products.import-review.index', ['status' => 'already_exists', 'search' => 'Live']))
            ->assertOk()
            ->assertSee('Live Item')
            ->assertSee('Already in DB')
            ->assertDontSee('Ignored Item');

        $this->post(route('admin.products.import-review.ignore'), [
            'selected' => ['SKU-IGNORE'],
        ])->assertRedirect(route('admin.products.import-review.index'));

        $decoded = json_decode((string) file_get_contents($this->stagingPath), true);
        $this->assertSame('ignored', $decoded['products'][1]['status']);

        $this->get(route('admin.products.import-review.index', ['status' => 'ignored']))
            ->assertOk()
            ->assertSee('Ignored Item')
            ->assertDontSee('Live Item');

        $existing->refresh();
        $this->assertEquals(9.0, (float) $existing->product_price);
    }

    public function test_scrapes_product_url_creates_missing_category_and_saves_images_as_thumbnail(): void
    {
        $pageUrl = 'https://shop.example.test/product/widget';
        $html = <<<'HTML'
<!doctype html>
<html>
<head>
    <title>Scraped Widget - Example Shop</title>
    <meta property="og:site_name" content="Example Shop">
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "Product",
        "name": "Scraped Widget",
        "sku": "WIDGET-100",
        "gtin13": "1234567890123",
        "brand": {"@type": "Brand", "name": "WidgetCo"},
        "category": "Home > Kitchen > Storage",
        "description": "A useful kitchen storage widget.",
        "image": [
            "https://cdn.example.test/img/widget-main.png",
            "https://cdn.example.test/img/widget-side.png"
        ],
        "offers": {"@type": "Offer", "price": "129.95", "priceCurrency": "PHP"}
    }
    </script>
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "BreadcrumbList",
        "itemListElement": [
            {"@type": "ListItem", "position": 1, "name": "Home"},
            {"@type": "ListItem", "position": 2, "name": "Storage"}
        ]
    }
    </script>
</head>
<body><h1>Scraped Widget</h1></body>
</html>
HTML;

        Http::fake([
            $pageUrl => Http::response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            'https://cdn.example.test/img/widget-main.png' => Http::response($this->pngBytes(), 200, ['Content-Type' => 'image/png']),
            'https://cdn.example.test/img/widget-side.png' => Http::response($this->pngBytes(), 200, ['Content-Type' => 'image/png']),
        ]);

        $this->post(route('admin.products.import-review.url'), ['url' => $pageUrl])
            ->assertRedirect(route('admin.products.import-review.index', ['search' => 'WIDGET-100']));

        $staged = json_decode((string) file_get_contents($this->stagingPath), true);
        $item = $staged['products'][0];
        $this->assertSame('WIDGET-100', $item['source_sku']);
        $this->assertSame('Scraped Widget', $item['name']);
        $this->assertSame('WidgetCo', $item['brand']);
        $this->assertSame('Storage', $item['category']);
        $this->assertSame('A useful kitchen storage widget.', $item['description']);
        $this->assertSame($pageUrl, $item['source_url']);
        $this->assertCount(2, $item['image_urls']);

        $this->get(route('admin.products.import-review.index', ['search' => 'WIDGET-100']))
            ->assertOk()
            ->assertSee('Scraped Widget')
            ->assertSee('Storage')
            ->assertSee('WidgetCo');

        $this->post(route('admin.products.import-review.commit'), [
            'selected' => ['WIDGET-100'],
        ])->assertRedirect(route('admin.products.import-review.index'));

        $product = Product::where('source_sku', 'WIDGET-100')->firstOrFail();
        $this->assertSame('Scraped Widget', $product->product_name);
        $this->assertSame('1234567890123', $product->barcode);
        $this->assertEquals(129.95, (float) $product->product_price);
        $this->assertSame('A useful kitchen storage widget.', $product->product_note);
        $this->assertSame('Storage', Category::findOrFail($product->category_id)->category_name);
        $this->assertSame('WidgetCo', Brand::findOrFail($product->brand_id)->name);
        $this->assertStringStartsWith('products/', (string) $product->product_image);
        $this->assertCount(2, Storage::disk('public')->allFiles('products'));
        $this->assertCount(2, $product->getMedia('images'));
        $this->assertNotSame('', $product->getFirstMediaUrl('images'));
    }

    public function test_url_scrape_reports_an_error_when_the_page_cannot_be_loaded(): void
    {
        Http::fake([
            'https://shop.example.test/missing' => Http::response('Not found', 404),
        ]);

        $this->from(route('admin.products.import-review.index'))
            ->post(route('admin.products.import-review.url'), ['url' => 'https://shop.example.test/missing'])
            ->assertRedirect(route('admin.products.import-review.index'))
            ->assertSessionHas('error');

        $this->assertFileDoesNotExist($this->stagingPath);
    }

    public function test_scrapes_list_page_product_links_in_one_batch_and_caps_items(): void
    {
        config(['catalog_import.max_list_items' => 2]);

        $listUrl = 'https://shop.example.test/category/snacks';
        $listHtml = <<<'HTML'
<!doctype html>
<html>
<head><title>Snacks - Example Shop</title></head>
<body>
<header><a href="/cart"><img src="/img/cart.png" alt="Cart"></a></header>
<main class="product-grid">
    <article class="product-card"><a href="/product/chips"><img src="https://cdn.example.test/chips.png" alt="Chips"></a><h3>Chips</h3></article>
    <article class="product-card"><a href="/product/cookies"><img src="https://cdn.example.test/cookies.png" alt="Cookies"></a><h3>Cookies</h3></article>
    <article class="product-card"><a href="/product/candy"><img src="https://cdn.example.test/candy.png" alt="Candy"></a><h3>Candy</h3></article>
</main>
</body>
</html>
HTML;

        Http::fake([
            $listUrl => Http::response($listHtml, 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            'https://shop.example.test/product/chips' => Http::response($this->productPageHtml('Sea Salt Chips', 'CHIPS-1', '45.50'), 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            'https://shop.example.test/product/cookies' => Http::response($this->productPageHtml('Butter Cookies', 'COOKIE-1', '89.00'), 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            'https://shop.example.test/product/candy' => Http::response($this->productPageHtml('Fruit Candy', 'CANDY-1', '12.00'), 200, ['Content-Type' => 'text/html; charset=UTF-8']),
        ]);

        $this->post(route('admin.products.import-review.url'), ['url' => $listUrl])
            ->assertRedirect(route('admin.products.import-review.index'))
            ->assertSessionHas('success', function ($message) {
                return str_contains($message, 'Staged 2 items')
                    && str_contains($message, 'first 2 of 3 links');
            });

        $staged = json_decode((string) file_get_contents($this->stagingPath), true);
        $this->assertCount(2, $staged['products']);
        $this->assertSame(['CHIPS-1', 'COOKIE-1'], array_column($staged['products'], 'source_sku'));
        $this->assertSame('Sea Salt Chips', $staged['products'][0]['name']);
        $this->assertEquals(45.5, $staged['products'][0]['retail_price']);
        $this->assertSame('https://shop.example.test/product/chips', $staged['products'][0]['source_url']);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/product/candy'));
    }

    public function test_scrapes_item_list_entries_and_fetches_only_url_entries(): void
    {
        $listUrl = 'https://shop.example.test/catalog/beverages';
        $directUrl = 'https://shop.example.test/product/coffee';
        $linkedUrl = 'https://shop.example.test/product/tea';
        $listHtml = <<<HTML
<!doctype html>
<html>
<head>
    <title>Beverages</title>
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "ItemList",
        "itemListElement": [
            {
                "@type": "ListItem",
                "position": 1,
                "item": {
                    "@type": "Product",
                    "name": "Ground Coffee",
                    "sku": "COFFEE-1",
                    "url": "{$directUrl}",
                    "offers": {"@type": "Offer", "price": "250.00", "priceCurrency": "PHP"}
                }
            },
            {
                "@type": "ListItem",
                "position": 2,
                "url": "{$linkedUrl}"
            }
        ]
    }
    </script>
</head>
<body><h1>Beverages</h1></body>
</html>
HTML;

        Http::fake([
            $listUrl => Http::response($listHtml, 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            $linkedUrl => Http::response($this->productPageHtml('Green Tea', 'TEA-1', '99.00'), 200, ['Content-Type' => 'text/html; charset=UTF-8']),
        ]);

        $this->post(route('admin.products.import-review.url'), ['url' => $listUrl])
            ->assertRedirect(route('admin.products.import-review.index'))
            ->assertSessionHas('success', function ($message) {
                return str_contains($message, 'Staged 2 items');
            });

        $staged = json_decode((string) file_get_contents($this->stagingPath), true);
        $this->assertCount(2, $staged['products']);
        $this->assertSame(['COFFEE-1', 'TEA-1'], array_column($staged['products'], 'source_sku'));
        $this->assertSame('Ground Coffee', $staged['products'][0]['name']);
        $this->assertEquals(250.0, $staged['products'][0]['retail_price']);
        $this->assertSame($directUrl, $staged['products'][0]['source_url']);
        $this->assertSame('Green Tea', $staged['products'][1]['name']);
        $this->assertEquals(99.0, $staged['products'][1]['retail_price']);
        $this->assertSame($linkedUrl, $staged['products'][1]['source_url']);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/product/coffee'));
    }

    public function test_list_page_limit_input_controls_how_many_items_are_staged(): void
    {
        $listUrl = 'https://shop.example.test/category/limited';
        $listHtml = <<<'HTML'
<!doctype html>
<html>
<head><title>Limited - Example Shop</title></head>
<body>
<main class="product-grid">
    <article class="product-card"><a href="/product/one"><img src="https://cdn.example.test/one.png" alt="One"></a><h3>One</h3></article>
    <article class="product-card"><a href="/product/two"><img src="https://cdn.example.test/two.png" alt="Two"></a><h3>Two</h3></article>
    <article class="product-card"><a href="/product/three"><img src="https://cdn.example.test/three.png" alt="Three"></a><h3>Three</h3></article>
    <article class="product-card"><a href="/product/four"><img src="https://cdn.example.test/four.png" alt="Four"></a><h3>Four</h3></article>
</main>
</body>
</html>
HTML;

        Http::fake([
            $listUrl => Http::response($listHtml, 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            'https://shop.example.test/product/one' => Http::response($this->productPageHtml('Product One', 'ONE-1', '10.00'), 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            'https://shop.example.test/product/two' => Http::response($this->productPageHtml('Product Two', 'TWO-1', '20.00'), 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            'https://shop.example.test/product/three' => Http::response($this->productPageHtml('Product Three', 'THREE-1', '30.00'), 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            'https://shop.example.test/product/four' => Http::response($this->productPageHtml('Product Four', 'FOUR-1', '40.00'), 200, ['Content-Type' => 'text/html; charset=UTF-8']),
        ]);

        $this->get(route('admin.products.import-review.index'))
            ->assertOk()
            ->assertSee('name="limit"', false);

        $this->post(route('admin.products.import-review.url'), [
            'url' => $listUrl,
            'limit' => 2,
        ])->assertRedirect(route('admin.products.import-review.index'))
            ->assertSessionHas('success', function ($message) {
                return str_contains($message, 'Staged 2 items')
                    && str_contains($message, 'first 2 of 4 links');
            });

        $staged = json_decode((string) file_get_contents($this->stagingPath), true);
        $this->assertCount(2, $staged['products']);
        $this->assertSame(['ONE-1', 'TWO-1'], array_column($staged['products'], 'source_sku'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/product/three'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/product/four'));
    }

    public function test_list_scrape_skips_failed_product_links(): void
    {
        $listUrl = 'https://shop.example.test/category/drinks';
        $listHtml = <<<'HTML'
<!doctype html>
<html>
<head><title>Drinks</title></head>
<body>
<main class="product-grid">
    <article class="product-card"><a href="/product/good">Good Juice</a></article>
    <article class="product-card"><a href="/product/broken">Broken Juice</a></article>
</main>
</body>
</html>
HTML;

        Http::fake([
            $listUrl => Http::response($listHtml, 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            'https://shop.example.test/product/good' => Http::response($this->productPageHtml('Good Juice', 'GOOD-1', '35.00'), 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            'https://shop.example.test/product/broken' => Http::response('Not found', 404),
        ]);

        $this->post(route('admin.products.import-review.url'), ['url' => $listUrl])
            ->assertRedirect(route('admin.products.import-review.index'))
            ->assertSessionHas('success', function ($message) {
                return str_contains($message, 'Staged 1 item')
                    && str_contains($message, '1 link could not be scraped');
            });

        $staged = json_decode((string) file_get_contents($this->stagingPath), true);
        $this->assertCount(1, $staged['products']);
        $this->assertSame('GOOD-1', $staged['products'][0]['source_sku']);
    }
}
