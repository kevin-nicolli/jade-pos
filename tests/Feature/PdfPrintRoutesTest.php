<?php

namespace Tests\Feature;

use App\Livewire\Barcode\ProductTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Milon\Barcode\Facades\DNS1DFacade;
use Illuminate\Testing\TestResponse;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchaseDetail;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnDetail;
use Modules\Quotation\Entities\Quotation;
use Modules\Quotation\Entities\QuotationDetails;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnDetail;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class PdfPrintRoutesTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    private Sale $sale;
    private Purchase $purchase;
    private SaleReturn $saleReturn;
    private PurchaseReturn $purchaseReturn;
    private Quotation $quotation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        $this->actingAs($this->adminUser());

        $customer = $this->createCustomer('PDF Customer');
        $supplier = $this->createSupplier('PDF Supplier');
        $product = $this->createProduct([
            'product_name' => 'PDF Test Product',
            'product_code' => 'PDF-001',
            'product_price' => 50,
            'product_quantity' => 20,
        ]);

        $this->sale = Sale::create([
            'date' => '2026-12-22',
            'reference' => 'SL-PDF-001',
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 10000,
            'total_amount' => 10000,
            'due_amount' => 0,
            'change_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
        ]);

        SaleDetails::create([
            'sale_id' => $this->sale->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => 2,
            'price' => 5000,
            'unit_price' => 5000,
            'sub_total' => 10000,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
            'product_tax_type' => 'inclusive',
            'is_wholesale' => false,
        ]);

        $this->purchase = Purchase::create([
            'date' => '2026-12-22',
            'reference' => 'PR-PDF-001',
            'supplier_id' => $supplier->id,
            'supplier_name' => $supplier->supplier_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 4000,
            'total_amount' => 4000,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
        ]);

        PurchaseDetail::create([
            'purchase_id' => $this->purchase->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => 2,
            'price' => 2000,
            'unit_price' => 2000,
            'sub_total' => 4000,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
        ]);

        $this->saleReturn = SaleReturn::create([
            'date' => '2026-12-22',
            'reference' => 'SLRN-PDF-001',
            'sale_id' => $this->sale->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 5000,
            'total_amount' => 5000,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
        ]);

        SaleReturnDetail::create([
            'sale_return_id' => $this->saleReturn->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => 1,
            'price' => 5000,
            'unit_price' => 5000,
            'sub_total' => 5000,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
        ]);

        $this->purchaseReturn = PurchaseReturn::create([
            'date' => '2026-12-22',
            'reference' => 'PRRN-PDF-001',
            'supplier_id' => $supplier->id,
            'supplier_name' => $supplier->supplier_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 2000,
            'total_amount' => 2000,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
        ]);

        PurchaseReturnDetail::create([
            'purchase_return_id' => $this->purchaseReturn->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => 1,
            'price' => 2000,
            'unit_price' => 2000,
            'sub_total' => 2000,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
        ]);

        $this->quotation = Quotation::create([
            'date' => '2026-12-22',
            'reference' => 'QT-PDF-001',
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 5000,
            'status' => 'Pending',
            'created_by' => $this->adminUser()->id,
        ]);

        QuotationDetails::create([
            'quotation_id' => $this->quotation->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => 1,
            'price' => 5000,
            'unit_price' => 5000,
            'sub_total' => 5000,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
        ]);
    }

    public function test_sale_pdf_route_returns_a4_pdf(): void
    {
        $this->assertPdfResponse($this->get(route('sales.pdf', $this->sale->id)));
    }

    public function test_sale_pos_receipt_pdf_route_returns_thermal_pdf(): void
    {
        $this->assertPdfResponse($this->get(route('sales.pos.pdf', $this->sale->id)));
    }

    public function test_purchase_pdf_route_returns_pdf(): void
    {
        $this->assertPdfResponse($this->get(route('purchases.pdf', $this->purchase->id)));
    }

    public function test_sale_return_pdf_route_returns_pdf(): void
    {
        $this->assertPdfResponse($this->get(route('sale-returns.pdf', $this->saleReturn->id)));
    }

    public function test_purchase_return_pdf_route_returns_pdf(): void
    {
        $this->assertPdfResponse($this->get(route('purchase-returns.pdf', $this->purchaseReturn->id)));
    }

    public function test_quotation_pdf_route_returns_pdf(): void
    {
        $this->assertPdfResponse($this->get(route('quotations.pdf', $this->quotation->id)));
    }

    public function test_barcode_print_page_is_browser_printable(): void
    {
        $this->get(route('barcode.print'))
            ->assertOk()
            ->assertSee('data-barcode-print-area', false)
            ->assertSee('@media print', false);
    }

    public function test_barcode_livewire_pdf_action_returns_pdf(): void
    {
        $product = $this->createProduct([
            'product_name' => 'Barcode Label Product',
            'product_code' => '12345',
            'product_barcode_symbology' => 'C128',
            'product_price' => 25,
        ]);

        $component = new ProductTable();
        $component->product = $product;
        $component->barcodes = [
            DNS1DFacade::getBarCodeSVG($product->product_code, 'C128', 2, 60, 'black', false),
        ];

        $response = $component->getPdf();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $this->assertGreaterThan(0, strlen((string) $response->getContent()));
    }

    private function assertPdfResponse(TestResponse $response): void
    {
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');

        $body = $response->getContent();
        $this->assertIsString($body);
        $this->assertGreaterThan(0, strlen($body));
        $this->assertStringStartsWith('%PDF-', $body);
    }
}
