<?php

namespace App\Console\Commands;

use App\Services\Cache\CacheInvalidator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PosClearTransactions extends Command
{
    protected $signature = 'pos:clear-transactions
        {--reset-stock : Also reset products.stock to 0}
        {--include-master : Optional flag to confirm clearing products/customers/suppliers too}
        {--force : Skip confirmation and allow non-local runs}
        {--dry-run : Show tables and row counts without deleting}';

    protected $description = 'Clear POS transaction, ledger, audit, and report cache data while preserving master data by default.';

    /**
     * Child-before-parent order for SQLite and MySQL foreign keys.
     */
    private const TRANSACTION_TABLES = [
        'sync_logs',
        'pinned_charts',
        'customer_payments',
        'utang_payments',
        'utang_ledger_entries',
        'utang_ledger',
        'customer_ledger_entries',
        'cash_movements',
        'cash_drawer_logs',
        'expense_receipt_drafts',
        'sale_audits',
        'sale_return_payments',
        'sale_return_details',
        'sale_returns',
        'sale_payments',
        'sale_details',
        'sales',
        'e_journal_logs',
        'purchase_return_payments',
        'purchase_return_details',
        'purchase_returns',
        'purchase_payments',
        'purchase_details',
        'purchases',
        'expenses',
        'adjusted_products',
        'adjustments',
        'stock_movements',
        'x_readings',
        'z_readings',
        'shifts',
        'cash_drawers',
        'quotation_details',
        'quotations',
        'audit_logs',
    ];

    private const MASTER_TABLES = [
        'product_units',
        'products',
        'customers',
        'suppliers',
    ];

    public function handle(): int
    {
        $includeMaster = (bool) $this->option('include-master');
        $resetStock = (bool) $this->option('reset-stock');
        $dryRun = (bool) $this->option('dry-run');
        $tables = $this->tablesToClear($includeMaster);

        if ($dryRun) {
            return $this->runDryRun($tables, $resetStock);
        }

        $isProduction = $this->laravel->environment('production');

        if ($isProduction && !$this->option('force')) {
            $this->error('Refusing to clear transactions in production without --force.');

            return self::FAILURE;
        }

        if ($isProduction) {
            if (!$this->confirm('This will permanently clear all POS transaction data in production. Continue?', false)) {
                $this->error('Production confirmation was not provided.');

                return self::FAILURE;
            }
        } elseif (!$this->option('force')) {
            if (!$this->confirm('Clear all POS transaction records? This cannot be undone.', false)) {
                $this->error('Operation cancelled.');

                return self::FAILURE;
            }
        }

        $counts = [];

        DB::transaction(function () use ($tables, $resetStock, &$counts) {
            foreach ($tables as $table) {
                $counts[$table] = DB::table($table)->count();
                DB::table($table)->delete();
            }

            if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'credit_balance')) {
                DB::table('customers')->update(['credit_balance' => 0]);
            }

            if ($resetStock && Schema::hasTable('products')) {
                $columns = array_values(array_filter(
                    ['stock', 'product_quantity', 'stock_quantity'],
                    fn (string $column) => Schema::hasColumn('products', $column)
                ));

                if ($columns !== []) {
                    DB::table('products')->update(array_fill_keys($columns, 0));
                }
            }
        });

        app(CacheInvalidator::class)->invalidateBusinessCaches();
        Cache::flush();

        $rows = [];
        foreach ($counts as $table => $count) {
            $rows[] = [$table, $count];
        }

        $this->table(['Table', 'Rows cleared'], $rows);
        $this->info('Cleared ' . count($tables) . ' transaction tables.');
        $this->line('Reset customers.credit_balance to 0.');

        if ($resetStock) {
            $this->line('Reset product stock columns to 0.');
        }

        $this->line('Dashboard, analytics, AI summary, and POS sync caches flushed.');

        return self::SUCCESS;
    }

    private function runDryRun(array $tables, bool $resetStock): int
    {
        $rows = [];
        foreach ($tables as $table) {
            $rows[] = [$table, DB::table($table)->count()];
        }

        $this->info('Dry run: no rows were deleted.');
        $this->table(['Table', 'Rows to clear'], $rows);
        $this->line('Would reset customers.credit_balance to 0.');

        if ($resetStock) {
            $this->line('Would reset product stock columns to 0.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function tablesToClear(bool $includeMaster): array
    {
        $candidates = self::TRANSACTION_TABLES;

        if ($includeMaster) {
            foreach (self::MASTER_TABLES as $table) {
                $candidates[] = $table;
            }
        }

        $tables = [];
        foreach (array_unique($candidates) as $table) {
            if (Schema::hasTable($table)) {
                $tables[] = $table;
            }
        }

        return $tables;
    }
}
