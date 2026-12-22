<?php

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$dbPath = getenv('DB_DATABASE') ?: ($root . '/e2e/e2e.sqlite');
config(['database.connections.sqlite.database' => $dbPath]);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

$sales = Illuminate\Support\Facades\DB::table('sales')
    ->orderBy('id')
    ->get(['id', 'client_uuid', 'reference', 'total_amount', 'paid_amount', 'change_amount', 'status', 'payment_status', 'voided_at', 'void_reason'])
    ->map(fn ($row) => (array) $row)
    ->all();

$products = Illuminate\Support\Facades\DB::table('products')
    ->orderBy('id')
    ->get(['id', 'product_code', 'product_quantity'])
    ->map(fn ($row) => (array) $row)
    ->all();

$audits = Illuminate\Support\Facades\DB::table('sale_audits')
    ->where('action', 'voided')
    ->orderBy('id')
    ->get(['sale_id', 'action', 'reason', 'from_status', 'to_status'])
    ->map(fn ($row) => (array) $row)
    ->all();

echo json_encode(['sales' => $sales, 'products' => $products, 'audits' => $audits]);
