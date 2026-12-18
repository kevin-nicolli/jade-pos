# Slice B + Database Engine Upgrade + Laravel 13 Modernization Summary

Branch: `chore/system-upgrade`
Pre-work tag: `pre-slice-b-modernization` at `81de5ae`
Commits:

1. `a1b3016` — `chore(db): upgrade compatibility for latest LTS engine`
2. `6def188` — `fix(pos): resolve locked checkout, discount, wholesale, and stock bugs`
3. `4ba7057` — `feat(pos): add multi-unit conversion, decimal kg, and hold/void flows`
4. `5461c18` — `refactor(l13): modernize backend and add idempotent uuid sync apis`
5. This summary commit — `docs: add slice b modernization summary`

## 1. Database engine audit and compatibility

### Target matrix

| Item | Before | After / target |
| --- | --- | --- |
| Configured app engine | MySQL (`jade_pos`), `config/database.php` default `mysql` | MySQL 9.7 LTS target; 8.4 LTS fallback |
| MySQL charset/collation | `utf8mb4`, `utf8mb4_unicode_ci`, `strict => true` | Kept unchanged; verified on MySQL 9.7.4 with strict mode |
| MySQL runtime verification | None in repo | Isolated test container `jade-pos-mysql-test` on `127.0.0.1:3307`, test DB `jade_pos_test` only |
| Test engine | SQLite in-memory | SQLite in-memory; PHP SQLite 3.54.1 |
| SQLite target | CLI 3.53.4 / PHP 3.54.1 | Target 3.55.0 not installed; manual upgrade required |
| Money columns | 32-bit `integer` cents | `bigInteger` cents; no float money storage |
| Reporting indexes | Missing on several date/status/FK columns | Added compatibility indexes |

### Compatibility work

- Replaced MySQL-only `DATE_FORMAT` dashboard grouping with portable date expressions.
- Fixed `DashboardController` `ONLY_FULL_GROUP_BY` mismatches, `currentTopProducts()` (`sale_details.sale_id`), removed `dd()`, and corrected profit aggregations.
- Added `database/migrations/2026_12_18_000001_add_lts_compatibility_indexes_and_widen_money_columns.php`:
  - Widened money columns to `bigInteger` on products, sales, sale details, sale payments, sale returns, purchase tables, quotation tables, and expenses. Values remain exact integer cents; `sales.change_amount` was added later as `bigInteger` cents in Step 2.
  - Added reporting and foreign-key indexes across products, sales, returns, purchases, quotations, expenses, adjustments, and units.
- Added `tests/Feature/DashboardReportingTest.php`.
- Kept `utf8mb4_unicode_ci` and strict SQL mode. No reserved-keyword rename was needed for the audited tables; the compatibility issue was strict grouping, date functions, money range, and indexes.
- Step 1 verification:
  - SQLite full suite: `OK (67 tests, 466 assertions)`, exit `0`.
  - MySQL 9.7.4 `php artisan migrate --force`: exit `0`.
  - MySQL `DashboardReportingTest`: `OK (3 tests, 27 assertions)`, exit `0`.
  - MySQL verified `bigint` money types and `sales_status_date_idx`.

## 2. Locked POS bug fixes

Shared services introduced:

- `app/Services/Pos/PosPricingCalculator.php`
- `app/Services/Pos/SalePaymentService.php`
- `app/Services/Pos/StockLockService.php`
- `app/Services/Pos/SaleCheckoutService.php`

Canonical line values: effective net `unit_price`, line `sub_total`, line-total `product_discount_amount` and product discount options, and line-total `product_tax_amount`. Cart totals and stored `sale_details` use the same calculator.

1. **Checkout/cart pricing and discount drift**
   - `Checkout` and `ProductCart` delegate to `PosPricingCalculator`.
   - Fixed/exclusive/inclusive tax and fixed/percentage discounts use canonical line totals.
   - Wholesale threshold/price checks require non-null values; null threshold never triggers wholesale and null wholesale price falls back to regular price.
   - `product_wholesale_price` remains its existing currency-unit field; product unit pivot `b2b_price` stores cents and is converted safely.

2. **POS index redirect 500**
   - `pos_index` setting now redirects to `app.pos.index` instead of the non-existent `pos_index` route.

3. **Payment validation and overpayment/change**
   - Reject `paid_amount < total_amount` unless:
     - `config('pos.payments.allow_partial')` is true, or
     - payment method is in `config('pos.payments.credit_methods')` (default `Store Credit`), or
     - regular-sale status is `Pending`.
   - Added `sales.change_amount` via `database/migrations/2026_12_18_000002_add_change_amount_to_sales.php`.
   - `paid_amount` remains tendered cash; `due_amount = max(total-paid, 0)`; `change_amount = max(paid-total, 0)`; `SalePayment.amount` records applied `min(paid, total)`.
   - POS receipt displays `change_amount` or `due_amount`.

4. **Wholesale null handling**
   - Null threshold never triggers wholesale.
   - Null wholesale price falls back to regular price.

5. **Sale delete stock restoration**
   - `SaleController@destroy` restores deducted stock for `Shipped`/`Completed` sales inside a transaction with sorted `lockForUpdate()` products, then soft-deletes sale/payments.
   - Delete does not double-restore non-stock-deducting statuses.

6. **Stock mutation locking**
   - Added sorted row locking to POS checkout, sale updates/deletes, sales returns, purchases, purchase returns, and adjustments.

### Changed baseline expectations in Step 2

Documented intentional updates (no assertions deleted or skipped):

- `PosCheckoutTest`:
  - Overpayment now stores tendered `paid_amount`, `due_amount = 0`, `change_amount = tendered - total`, payment applied amount `min(paid,total)`, and calculator canonical line `sub_total`.
  - Partial GCash payment is rejected unless `pos.payments.allow_partial` is explicitly enabled; explicit partial configuration test added.
  - Validation test expects rejection when `paid_amount < total_amount` without partial/credit.
  - Wholesale detail expects effective wholesale `unit_price` and line-total `sub_total`.
  - POS redirect `pos_index` expects `app.pos.index`.
  - Global discount/tax remain sale-level columns; line detail columns stay zero.
- `PricingAndCartTest`:
  - Fixed/percentage line discounts store line-total `product_discount` and `sub_total`; `unit_price` follows effective price while `base_price` remains regular.
  - Cost/wholesale/price-override tests expect effective `unit_price`.
  - Null wholesale threshold/price fallback tests added.
  - Stock-limit quantity remains integer for discrete units.
- `SalesAndStockTest`:
  - Sale delete/update stock restoration expectations match locked restore behavior.
  - Regular-sale overpayment stores tendered paid/change; partial stored as due.
- Step 2 full suite: `OK (69 tests, 482 assertions)`, exit `0`.

## 3. Multi-unit conversion, decimal kg and hold/void flows

Schema migration: `database/migrations/2026_12_18_000003_add_multi_unit_decimal_kg_and_hold_void.php`.

### Units and product units

- `units` additions: `conversion_factor DECIMAL(18,6)`, `base_unit_id`, `allow_decimal`, `is_active`.
- Seeded/updated units: `pc` factor 1 (discrete), `pack` factor 12 (discrete), `case` factor 24 (discrete), `kg` factor 1 (`allow_decimal=true`).
- New `product_units` pivot: `product_id`, `unit_id`, `conversion_factor`, `b2c_price` cents, `b2b_price` cents, `b2b_min_qty`, `is_default`, unique `(product_id, unit_id)`.
- Existing products are backfilled to a default `product_units` row using their `product_unit`, price, wholesale price, and threshold.
- `products.product_quantity` and threshold, and all detail `quantity` columns, widened to `DECIMAL(12,3)`.
- Detail tables (`sale_details`, `sale_return_details`, `purchase_details`, `purchase_return_details`, `quotation_details`, `adjusted_products`) add `unit_id`, `unit_short_name`, `conversion_factor`, `base_quantity`; existing rows backfilled.
- Stock is stored and deducted/restored in base units (`base_quantity`), rounded half-up to 3 decimals.
- `UnitConversionService`: resolves default/explicit product units, normalizes quantities, rejects fractional quantities for discrete units, allows decimal `kg`, calculates base quantities and per-unit stock limits.

### Pricing and cart behavior

- `PosPricingCalculator` accepts unit metadata with per-unit B2C/B2B prices, conversion factor, and decimal allowance.
- Fallbacks: missing unit pivot B2C price falls back to base price × factor; missing B2B price falls back to legacy wholesale or regular price; null thresholds never trigger wholesale.
- Cart line identity is `product+unit`; default/base unit keeps legacy product-id keys. Mixed-unit baskets and `changeUnit` mid-cart are supported with recalculation and stock revalidation.
- Purchase, purchase return, sales return, quotation, and adjustment detail writes/restores use unit metadata and base quantities.
- Product validation: decimal `product_quantity` accepted for `kg`; fractional quantities rejected for discrete units such as `pc`.

### Hold/resume/void

- `sales` additions: `held_at`, `resumed_at`, `voided_at`, `voided_by`, `void_reason`.
- New `sale_audits` table: `sale_id`, `action`, `from_status`, `to_status`, `user_id`, `reason`, `metadata` JSON.
- Added routes: `app.pos.hold`, `app.pos.held`, `app.pos.resume`, `app.pos.void`.
- Hold: creates `On Hold` sale, `held_at`, `Pending` payment, creates details, audit `held`, does **not** deduct stock, clears cart.
- Held list and resume: minimal held view; resume restores cart with product/unit metadata, sets `Resumed`, audit `resumed`, preserves cart through POS index redirect.
- Void: restores stock once only for stock-deducting `Shipped`/`Completed` sales, marks `Void`, records `voided_*`, audit `voided`. Double void is a no-op for stock and audit. Voiding an `On Hold` sale does not restore stock that was never deducted.
- Minimal POS modal “Hold Sale” button and held-sales page link added.

### Changed baseline expectations in Step 3

- `SalesAndStockTest::test_product_validation_allows_decimal_kg_and_rejects_decimal_discrete_units` replaces the old decimal-rejection test: `kg` decimal accepted; `pc` decimal rejected.
- `SalesAndStockTest::test_unit_metadata_applies_explicit_conversion_factor_to_pricing_and_stock` replaces the old “unit metadata not applied” test: explicit case factor 12 applies to price and deducts 12 base units.
- `SalesAndStockTest::test_hold_and_void_routes_exist_and_pos_store_still_creates_completed_sale` replaces the old routes-absent test; direct POS store still creates `Completed`.
- New `MultiUnitAndHoldVoidTest`: mixed-unit basket, fractional kg 3-decimal rounding, discrete fractional rejection, mid-cart unit switch, hold/resume cart preservation, void/double-void audit and stock, held-sale void no-restock.
- Step 3 verification:
  - SQLite full suite: `OK (76 tests, 575 assertions)`, exit `0`.
  - MySQL 9.7.4 `migrate:fresh --force`: exit `0`.
  - MySQL `MultiUnitAndHoldVoidTest`: `OK (7 tests, 86 assertions)`, exit `0`.

## 4. Laravel 13 modernization and sync APIs

### Migration

`database/migrations/2026_12_18_000004_add_api_token_and_client_uuid_to_sales.php`:

- `users.api_token` nullable unique string(80) for existing `auth:api` token guard.
- `sales.client_uuid` nullable unique UUID for sync idempotency.
- `products(updated_at, id)` and `units(updated_at, id)` delta indexes.

### Laravel 13 features applied

- JSON:API resources using `Illuminate\Http\Resources\JsonApi\JsonApiResource`:
  - `ProductResource`, `UnitResource`, `SaleResource`, `SaleDetailResource`, `SettingResource`.
  - Implement `toId`, `toType`, `toAttributes`, `toRelationships`; responses use `Content-Type: application/vnd.api+json`.
  - `JsonApiResource::configure('1.0')` in `AppServiceProvider::boot()`.
- Model attributes:
  - `#[Fillable]`, `#[Hidden]`, `#[Table]` on new/refactored models (`Product`, `ProductUnit`, `Unit`, `Sale`, `SaleDetails`, `SaleAudit`, `Setting`, `User`).
- Controller middleware attribute `#[Middleware('auth:api')]` on all new sync controllers.
- `SyncSaleRequest` uses Laravel 13 `$request->model()` / `modelOrFail()`-style model resolution (`model()` used for customer and item products) and returns JSON:API validation errors.
- CSRF middleware:
  - Renamed `VerifyCsrfToken` to `App\Http\Middleware\PreventRequestForgery`, extending `Illuminate\Foundation\Http\Middleware\PreventRequestForgery`.
  - Updated `app/Http/Kernel.php` web group.
- Cache:
  - Added `'serializable_classes' => false` to `config/cache.php`. POS cache stores arrays only; Spatie permission cache stores arrays, so this is compatible.
  - `SyncCacheService` warms catalog/settings with `Cache::remember` and extends TTL with `Cache::touch`; product refresh after sync sale uses `Cache::forget` + warm.
- `config/pos.php` expanded for tax rates, discount defaults, currency, payment partial/credit settings, and sync page size/max page size.
- **`Config::typed()` note:** installed Laravel 13.48.0 has no `Config::typed()` method. The code uses the first-party typed getters `Config::string()`, `Config::integer()`, `Config::float()`, `Config::boolean()`, and `Config::array()`. Values in `config/pos.php` are cast at config load time because these getters are strict about the stored PHP type.

### Sync API contract for Dexie.js

Base path: `/api/v1/sync`
Auth: `Authorization: Bearer <users.api_token>`
Media type: `Accept: application/vnd.api+json`; responses use `application/vnd.api+json`.
All documents include `jsonapi: { version: "1.0" }`.

#### `GET /api/v1/sync/products?updated_since=&cursor=&limit=`

- `updated_since`: optional ISO date/datetime; inclusive lower bound on `updated_at`.
- `cursor`: opaque `meta.next_cursor` from previous page; do not construct manually.
- `limit`: default `pos.sync.page_size` (100), clamped to `pos.sync.max_page_size` (500).
- Returns `data: ProductResource[]` ordered by `(updated_at, id)`.
- Product attributes include `product_name`, `product_code`, `product_quantity`, `product_cost`, `product_price`, `product_wholesale_price`, `product_minimum_purchase_as_wholesale`, `product_unit`, `base_unit_id`, stock alert/tax fields, `created_at`, `updated_at`, `deleted_at`.
- Soft-deleted products are included with non-null `deleted_at` as tombstones.
- `relationships.baseUnit` points to a `units` resource.
- `meta`: `{ server_time, next_cursor, updated_since, count }`. Keep requesting with `cursor` until `next_cursor` is `null`; store `server_time` as the next `updated_since`.

#### `GET /api/v1/sync/units?updated_since=&cursor=&limit=`

Same pagination/delta rules as products. Unit attributes include `name`, `short_name`, `conversion_factor`, `base_unit_id`, `allow_decimal`, `is_active`, `created_at`, `updated_at`, `deleted_at`. Soft-deleted units are tombstones.

#### `GET /api/v1/sync/settings?updated_since=`

- Returns all settings matching `updated_at >= updated_since` (no pagination; `meta.next_cursor = null`).
- Settings attributes include company/contact fields, tax/discount/shipping feature flags, POS redirect route, and embedded `currency` object (`id`, `currency_name`, `code`, `symbol`, separators).
- `meta`: `{ server_time, next_cursor, updated_since, count }`.

#### `POST /api/v1/sync/sales`

Request body:

```json
{
  "client_uuid": "22222222-2222-4222-8222-222222222222",
  "date": "2026-12-18",
  "customer_id": null,
  "tax_percentage": 0,
  "discount_percentage": 0,
  "shipping_amount": 0,
  "paid_amount": 20,
  "payment_method": "Cash",
  "note": null,
  "items": [
    {
      "product_id": 1,
      "unit_id": null,
      "unit_short_name": null,
      "quantity": 2,
      "discount": 0,
      "discount_type": "fixed"
    }
  ]
}
```

Server behavior:

- Requires valid UUID `client_uuid` and at least one item.
- Reuses `PosPricingCalculator`, `UnitConversionService`, `SaleCheckoutService`, `SalePaymentService`, and `StockLockService`; ignores any client prices.
- Resolves unit by `unit_id` or `unit_short_name`, otherwise product default; rejects unknown units and fractional discrete quantities.
- Locks sorted products, sums required base quantities, and rejects insufficient stock.
- Recalculates line prices, per-unit discounts, wholesale rules, base quantities, sale global discount/tax/shipping, total, paid/due/change, and payment applied amount.
- Deducts base stock once and creates sale, details, payment, and `client_uuid`.
- New sale: HTTP `201`, `meta.duplicate = false`, `data` is a `sales` JSON:API resource.
- Duplicate `client_uuid`: HTTP `200`, same existing sale, `meta.duplicate = true`, no stock deduction, no new details/payment.
- Insufficient stock / invalid quantity / unknown product/unit/customer / invalid payment: HTTP `422` JSON:API `errors[]` with `jsonapi.version = "1.0"`, no writes.
- Every response includes `meta.server_time`.

Dexie pull loop example:

```js
let updatedSince = localStorage.getItem('pos.updatedSince') || null;
let cursor = null;
do {
  const url = new URL('/api/v1/sync/products', location.origin);
  if (updatedSince) url.searchParams.set('updated_since', updatedSince);
  if (cursor) url.searchParams.set('cursor', cursor);
  url.searchParams.set('limit', '100');

  const res = await fetch(url, {
    headers: {
      Accept: 'application/vnd.api+json',
      Authorization: `Bearer ${token}`,
    },
  });
  const doc = await res.json();
  await db.transaction('rw', db.products, async () => {
    for (const row of doc.data) {
      if (row.attributes.deleted_at) await db.products.delete(row.id);
      else await db.products.put({ id: row.id, ...row.attributes });
    }
  });
  cursor = doc.meta.next_cursor;
  updatedSince = doc.meta.server_time;
  localStorage.setItem('pos.updatedSince', updatedSince);
} while (cursor);
```

For offline sale upload, keep the generated UUID stable across retries; send the same `client_uuid` and inspect `meta.duplicate` on HTTP 200.

### Step 4 tests and verification

New `tests/Feature/Api/SyncApiTest.php` covers:

- Token auth required for products/units/settings/sales endpoints.
- Products delta pagination, `updated_since`, `next_cursor`, `server_time`, JSON:API shape, tombstone `deleted_at`, cache warm.
- Units conversion fields and tombstones.
- Settings pull and cache warm.
- Resource shapes for products, units, sales, sale details, settings.
- Duplicate `client_uuid` returning HTTP 200 with `meta.duplicate=true` and no double stock deduction.
- Server recalculation of multi-unit pack price and base-unit stock deduction.
- Insufficient stock 422 with no writes.
- Fractional discrete quantity rejection with no writes.
- JSON:API validation error shape.
- CSRF middleware rename, `cache.serializable_classes=false`, typed Config getters, hidden `api_token`/password.

Verification:

- SQLite full suite: `OK (87 tests, 708 assertions)`, exit `0`.
- MySQL 9.7.4 `migrate:fresh --force`: exit `0` (all migrations through `2026_12_18_000004`).
- MySQL `SyncApiTest`: `OK (11 tests, 133 assertions)`, exit `0`.
- PHPUnit version: 12.5.50; PHP 8.6.0; no PHPUnit warnings reported.

## 5. Manual server-binary steps remaining

These steps require host/server changes and were not run against any business database:

1. **Back up the real database before any migration.**
   - If a local/business database exists, dump it to `backups/pre-db-upgrade.sql` first (`/backups` is gitignored). Never commit dumps.
   - Example (only against the real DB with credentials): `mysqldump --single-transaction --routines --triggers -u <user> -p <db> > backups/pre-db-upgrade.sql`.

2. **Upgrade/provision MySQL server binary.**
   - Target MySQL 9.7 LTS (or 8.4 LTS fallback).
   - Keep `utf8mb4` / `utf8mb4_unicode_ci` and strict mode (`sql_mode` includes `STRICT_ALL_TABLES`/`STRICT_TRANS_TABLES` and `ONLY_FULL_GROUP_BY`).
   - Tested on isolated container MySQL 9.7.4 only; no business DB was touched.
   - After backup and binary upgrade: configure `.env`, then run `php artisan migrate --force`.

3. **Upgrade SQLite binaries to 3.55.0 if SQLite is used outside tests.**
   - Current CLI: 3.53.4; PHP PDO SQLite library: 3.54.1.
   - Download/install SQLite 3.55.0 CLI tools (`sqlite3`) for the host and update PHP's SQLite extension/library through the PHP package/source for the deployed PHP runtime.
   - Verify with `sqlite3 --version` and `php -r "echo (new PDO('sqlite::memory:'))->getAttribute(PDO::ATTR_SERVER_VERSION);"`.
   - Re-run migrations/tests after upgrading.

4. **Provision API tokens.**
   - `users.api_token` is nullable and unique. Set tokens securely for POS devices; do not commit them or place them in frontend source.
   - Send tokens as `Authorization: Bearer <token>` to `/api/v1/sync/*`.

5. **Deploy cache/config changes.**
   - Keep `cache.serializable_classes=false`; if using file/database cache, clear stale cached objects and config caches during deploy (`php artisan optimize:clear`).
   - Run config/route cache rebuild if used by the deployment.

6. **Remove isolated verification resources when no longer needed.**
   - Container `jade-pos-mysql-test` and temp PHPUnit config `/tmp/phpunit-mysql.xml` are outside the repository. Stop/remove them after verification if not needed.
