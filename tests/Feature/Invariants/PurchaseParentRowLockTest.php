<?php

namespace Tests\Feature\Invariants;

use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Support\Facades\DB;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;
use Throwable;

class PurchaseParentRowLockTest extends TestCase
{
    use InteractsWithPos;

    private const CONNECTION = 'mysql_lock_test';

    private static bool $schemaReady = false;

    private bool $transactionStarted = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('pdo_mysql')) {
            $this->markTestSkipped('The pdo_mysql extension is required to assert SELECT ... FOR UPDATE.');
        }

        config([
            'database.connections.' . self::CONNECTION => [
                'driver' => 'mysql',
                'host' => getenv('LOCK_TEST_DB_HOST') ?: '127.0.0.1',
                'port' => getenv('LOCK_TEST_DB_PORT') ?: '3306',
                'database' => getenv('LOCK_TEST_DB_DATABASE') ?: 'jade_pos_lock_test',
                'username' => getenv('LOCK_TEST_DB_USERNAME') ?: 'root',
                'password' => getenv('LOCK_TEST_DB_PASSWORD') ?: '',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'prefix_indexes' => true,
                'strict' => true,
                'engine' => null,
                'options' => [\PDO::ATTR_TIMEOUT => 3],
            ],
        ]);

        try {
            DB::connection(self::CONNECTION)->getPdo();
        } catch (Throwable $e) {
            $this->markTestSkipped('MySQL lock test database is unavailable: ' . $e->getMessage());
        }

        config(['database.default' => self::CONNECTION]);
        DB::setDefaultConnection(self::CONNECTION);

        if (! self::$schemaReady) {
            $this->artisan('migrate:fresh', ['--database' => self::CONNECTION, '--force' => true]);
            self::$schemaReady = true;
        }

        DB::connection(self::CONNECTION)->beginTransaction();
        $this->transactionStarted = true;

        $this->setUpPos();
        $this->actingAs($this->adminUser());

        foreach (['sale', 'sale_return', 'purchase', 'purchase_return'] as $instance) {
            Cart::instance($instance)->destroy();
        }
    }

    protected function tearDown(): void
    {
        if ($this->transactionStarted && DB::connection(self::CONNECTION)->transactionLevel() > 0) {
            DB::connection(self::CONNECTION)->rollBack();
        }

        $this->transactionStarted = false;

        parent::tearDown();
    }

    private function purchasePayload(Supplier $supplier, array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $supplier->id,
            'date' => '2026-12-20',
            'reference' => 'PUR-LOCK',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 8,
            'paid_amount' => 8,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    private function purchaseReturnPayload(Supplier $supplier, array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $supplier->id,
            'date' => '2026-12-20',
            'reference' => 'PR-LOCK',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 12,
            'paid_amount' => 8,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    /**
     * @return array{0: Purchase, 1: Supplier, 2: Product}
     */
    private function createCompletedPurchase(): array
    {
        $supplier = $this->createSupplier('Lock Test Supplier');
        $product = $this->createProduct([
            'product_cost' => 4,
            'product_price' => 10,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $this->addCartItem('purchase', $product, 2, 4.0);
        $this->post(route('purchases.store'), $this->purchasePayload($supplier))
            ->assertRedirect(route('purchases.index'));
        Cart::instance('purchase')->destroy();

        return [Purchase::firstOrFail(), $supplier, $product];
    }

    /**
     * @return array{0: PurchaseReturn, 1: Supplier, 2: Product}
     */
    private function createCompletedPurchaseReturn(): array
    {
        $supplier = $this->createSupplier('Lock Test Supplier');
        $product = $this->createProduct([
            'product_cost' => 4,
            'product_price' => 10,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $this->addCartItem('purchase_return', $product, 3, 4.0);
        $this->post(route('purchase-returns.store'), $this->purchaseReturnPayload($supplier))
            ->assertRedirect(route('purchase-returns.index'));
        Cart::instance('purchase_return')->destroy();

        return [PurchaseReturn::firstOrFail(), $supplier, $product];
    }

    /**
     * @return array<int, array{query: string, bindings: array<int, mixed>}>
     */
    private function captureQueries(callable $callback): array
    {
        $connection = DB::connection(self::CONNECTION);
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        try {
            $callback();
        } finally {
            $queries = $connection->getQueryLog();
            $connection->disableQueryLog();
        }

        return $queries;
    }

    private function assertParentRowLockedBeforeWrite(array $queries, string $table, int $id): void
    {
        $lockIndex = null;
        $writeIndex = null;

        foreach ($queries as $index => $query) {
            $sql = strtolower(trim((string) ($query['query'] ?? '')));
            $bindings = array_map(
                static fn ($binding): string => is_scalar($binding) ? (string) $binding : '',
                $query['bindings'] ?? []
            );

            $isParentLock = str_contains($sql, 'from `' . $table . '`')
                && str_contains($sql, 'for update')
                && in_array((string) $id, $bindings, true);

            if ($lockIndex === null && $isParentLock) {
                $lockIndex = $index;
            }

            if ($writeIndex === null && preg_match('/^(update|delete)\s+`?' . preg_quote($table, '/') . '`?\b/', $sql) === 1) {
                $writeIndex = $index;
            }
        }

        $this->assertNotNull(
            $lockIndex,
            "Expected SELECT ... FOR UPDATE on {$table} id {$id}. Captured SQL: "
                . implode(' | ', array_column($queries, 'query'))
        );
        $this->assertNotNull($writeIndex, "Expected a parent row write on {$table} id {$id}.");
        $this->assertTrue(
            $lockIndex < $writeIndex,
            "Expected the parent row lock on {$table} id {$id} before the parent write."
        );
    }

    public function test_purchase_update_locks_parent_row_before_writing(): void
    {
        [$purchase, $supplier, $product] = $this->createCompletedPurchase();

        $this->addCartItem('purchase', $product->fresh(), 1, 4.0);
        $queries = $this->captureQueries(function () use ($purchase, $supplier) {
            $this->patch(route('purchases.update', $purchase), $this->purchasePayload($supplier, [
                'reference' => $purchase->reference,
                'total_amount' => 4,
                'paid_amount' => 4,
                'payment_method' => 'GCash',
            ]))->assertRedirect(route('purchases.index'));
        });

        $this->assertParentRowLockedBeforeWrite($queries, 'purchases', (int) $purchase->id);
    }

    public function test_purchase_delete_locks_parent_row_before_writing(): void
    {
        [$purchase] = $this->createCompletedPurchase();

        $queries = $this->captureQueries(function () use ($purchase) {
            $this->delete(route('purchases.destroy', $purchase))
                ->assertRedirect(route('purchases.index'));
        });

        $this->assertParentRowLockedBeforeWrite($queries, 'purchases', (int) $purchase->id);
    }

    public function test_purchase_return_update_locks_parent_row_before_writing(): void
    {
        [$purchaseReturn, $supplier, $product] = $this->createCompletedPurchaseReturn();

        $this->addCartItem('purchase_return', $product->fresh(), 1, 4.0);
        $queries = $this->captureQueries(function () use ($purchaseReturn, $supplier) {
            $this->patch(route('purchase-returns.update', $purchaseReturn), $this->purchaseReturnPayload($supplier, [
                'reference' => $purchaseReturn->reference,
                'total_amount' => 4,
                'paid_amount' => 4,
                'payment_method' => 'GCash',
            ]))->assertRedirect(route('purchase-returns.index'));
        });

        $this->assertParentRowLockedBeforeWrite($queries, 'purchase_returns', (int) $purchaseReturn->id);
    }

    public function test_purchase_return_delete_locks_parent_row_before_writing(): void
    {
        [$purchaseReturn] = $this->createCompletedPurchaseReturn();

        $queries = $this->captureQueries(function () use ($purchaseReturn) {
            $this->delete(route('purchase-returns.destroy', $purchaseReturn))
                ->assertRedirect(route('purchase-returns.index'));
        });

        $this->assertParentRowLockedBeforeWrite($queries, 'purchase_returns', (int) $purchaseReturn->id);
    }
}
