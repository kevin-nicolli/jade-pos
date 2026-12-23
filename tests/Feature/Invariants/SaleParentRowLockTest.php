<?php

namespace Tests\Feature\Invariants;

use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Support\Facades\DB;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\SalesReturn\Entities\SaleReturn;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;
use Throwable;

class SaleParentRowLockTest extends TestCase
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

    private function salePayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => null,
            'date' => '2026-12-20',
            'reference' => 'SALE-LOCK',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 20,
            'paid_amount' => 20,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'sale_channel' => 'b2c',
            'note' => null,
        ], $overrides);
    }

    private function saleReturnPayload(Customer $customer, array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $customer->id,
            'date' => '2026-12-20',
            'reference' => 'SR-LOCK',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 30,
            'paid_amount' => 0,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    /**
     * @return array{0: Sale, 1: Product}
     */
    private function createCompletedSale(): array
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 4,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $this->addCartItem('sale', $product, 2);
        $this->post(route('sales.store'), $this->salePayload())
            ->assertRedirect(route('sales.index'));
        Cart::instance('sale')->destroy();

        return [Sale::firstOrFail(), $product];
    }

    /**
     * @return array{0: SaleReturn, 1: Customer, 2: Product}
     */
    private function createCompletedSaleReturn(): array
    {
        $customer = $this->createCustomer('Lock Test Customer');
        $product = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 4,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $this->addCartItem('sale_return', $product, 3);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload($customer))
            ->assertRedirect(route('sale-returns.index'));
        Cart::instance('sale_return')->destroy();

        return [SaleReturn::firstOrFail(), $customer, $product];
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

            if ($writeIndex === null && preg_match('/^(update|delete)\\s+`?' . preg_quote($table, '/') . '`?\\b/', $sql) === 1) {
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

    public function test_sale_update_locks_parent_row_before_writing(): void
    {
        [$sale, $product] = $this->createCompletedSale();

        $this->addCartItem('sale', $product->fresh(), 1);
        $queries = $this->captureQueries(function () use ($sale) {
            $this->patch(route('sales.update', $sale), $this->salePayload([
                'reference' => $sale->reference,
                'total_amount' => 10,
                'paid_amount' => 10,
                'payment_method' => 'GCash',
            ]))->assertRedirect(route('sales.index'));
        });

        $this->assertParentRowLockedBeforeWrite($queries, 'sales', (int) $sale->id);
    }

    public function test_sale_delete_locks_parent_row_before_writing(): void
    {
        [$sale] = $this->createCompletedSale();

        $queries = $this->captureQueries(function () use ($sale) {
            $this->delete(route('sales.destroy', $sale))
                ->assertRedirect(route('sales.index'));
        });

        $this->assertParentRowLockedBeforeWrite($queries, 'sales', (int) $sale->id);
    }

    public function test_sale_return_update_locks_parent_row_before_writing(): void
    {
        [$saleReturn, $customer, $product] = $this->createCompletedSaleReturn();

        $this->addCartItem('sale_return', $product->fresh(), 1);
        $queries = $this->captureQueries(function () use ($saleReturn, $customer) {
            $this->patch(route('sale-returns.update', $saleReturn), $this->saleReturnPayload($customer, [
                'reference' => $saleReturn->reference,
                'total_amount' => 10,
                'paid_amount' => 0,
                'payment_method' => 'GCash',
            ]))->assertRedirect(route('sale-returns.index'));
        });

        $this->assertParentRowLockedBeforeWrite($queries, 'sale_returns', (int) $saleReturn->id);
    }

    public function test_sale_return_delete_locks_parent_row_before_writing(): void
    {
        [$saleReturn] = $this->createCompletedSaleReturn();

        $queries = $this->captureQueries(function () use ($saleReturn) {
            $this->delete(route('sale-returns.destroy', $saleReturn))
                ->assertRedirect(route('sale-returns.index'));
        });

        $this->assertParentRowLockedBeforeWrite($queries, 'sale_returns', (int) $saleReturn->id);
    }
}
