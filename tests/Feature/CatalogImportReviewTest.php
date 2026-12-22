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
}
