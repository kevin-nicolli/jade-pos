# Jade POS — Phase 2 Baseline Report

Date: 2026-12-17
Branch: `chore/system-upgrade`
Path approved: **Path B — Hybrid Tool Upgrade**
Phase 2 scope approved: lock current behavior only (unit labels, integer quantities, no hold/void). Unit conversion, decimal `kg`, and hold/void are separate future feature scope.

> No application code, dependency manifests, schema, or business database were changed in Phase 2.
> Changes are limited to test configuration, test support code, characterization tests, and this report.

---

## 1. Test Environment

| Item | Value |
|---|---|
| PHP | `8.6.0` (ZTS VC 2026 x64) |
| Laravel | `10.48.10` (locked) |
| PHPUnit | `10.5.20` (locked) |
| Composer | `2.11.4` |
| Test database | SQLite in-memory (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`) configured in `phpunit.xml` |
| Cache / session in tests | `array` cache; test-only in-memory session handler |
| Business/local database | None present in the workspace; none created or modified |

### PHP extensions enabled

Enabled in the active `php.ini` (backup saved beside it as `php.ini.bak-jade`):

`pdo_mysql`, `pdo_sqlite`, `sqlite3`, `gd`, `zip`, `fileinfo`, `intl`, `exif`.

`exif` was also needed by the locked `spatie/laravel-medialibrary` / `spatie/image` packages.

### Composer install note

`composer install` from the existing lock file needed `--ignore-platform-req=php` because four locked packages declare an upper PHP bound below 8.6:

- `ezyang/htmlpurifier v4.17.0` (supports up to 8.3)
- `nette/schema v1.3.0` (8.1–8.3)
- `nette/utils v4.0.4` (>=8.0 <8.4)
- `openspout/openspout v4.24.0` (8.1–8.3)

Command used: `composer install --no-interaction --prefer-dist --no-progress --ignore-platform-req=php`.
The lock file and dependency manifests were not changed. `vendor/` is git-ignored.

### PHP 8.6 test compatibility shim

Laravel 10's `ArraySessionHandler` / `FileSessionHandler` implement `SessionHandlerInterface` without `create_sid()` and `validateId()`. PHP 8.6 raises warnings for this, and Laravel's error handler turns the warning into an exception on every HTTP request.

To let the unmodified Laravel 10 app run under PHP 8.6 for tests, `tests/Support/InMemorySessionHandler.php` implements the same in-memory behavior plus `create_sid()` and `validateId()`. `tests/TestCase.php` registers it as the `array` session driver. This is test-only infrastructure; application code is unchanged. This also confirms the target-PHP question in `UPGRADE_PLAN.md` is a real upgrade constraint (Laravel 10 on PHP 8.6).

### Test command

`php artisan test` wrapped by Collision 7/10 crashes with `Cannot find TestCase object on call stack` when a feature test fails on PHP 8.6, hiding real errors. Tests were run directly with PHPUnit:

```
php vendor/phpunit/phpunit/phpunit --colors=never
```

### Result (executed)

```
OK, but there were issues!
Tests: 64, Assertions: 439, Deprecations: 31.
```

- Exit code: **0**
- Failures: **0**
- Errors: **0**
- 64 tests = 2 existing scaffold tests + 62 new characterization tests:
  - `tests/Feature/Pos/PosCheckoutTest.php` — 14 tests
  - `tests/Feature/Pos/PricingAndCartTest.php` — 28 tests
  - `tests/Feature/Pos/SalesAndStockTest.php` — 16 tests
  - `tests/Feature/Pos/PosCatalogTest.php` — 4 tests
- The reported deprecations are PHP 8.6/vendor notices (for example implicit-nullable parameters in Laravel/vendor, `PDO::MYSQL_ATTR_SSL_CA` in `config/database.php`, and PHPUnit's deprecated `phpunit.xml` schema warning). They do not fail the suite. No existing assertion was deleted, skipped, or weakened.

---

## 2. Behaviors Locked (Characterization Tests)

### 2.1 Products, units, and money storage

- Product unit is a required free-text label (`product_unit` string). The form stores the unit's `short_name`; no conversion factor is stored or applied.
- Product quantity is validated as an integer `>= 0`; decimal quantities such as `2.5` / `'2.5'` fail validation.
- `product_cost` and `product_price` pass through model mutators that multiply by 100 for storage, and accessors divide by 100 on read. They are stored as integer cents.
- `product_minimum_purchase_as_wholesale` and `product_wholesale_price` are **not** in `StoreProductRequest` / `UpdateProductRequest` rules. `product_wholesale_price` has **no** cents mutator/accessor; it is stored as the raw submitted integer.
- Seeded unit metadata (`units.operator`, `units.operation_value`) is stored only. A `case` unit with `operator='*'` and `operation_value=12` does not multiply price, quantity, or stock deduction (sale of 1 `case` deducts 1 stock unit and charges the unit price).
- Unit labels are copied to cart item `options.unit` and displayed with quantity; sale detail rows do not store a unit column.

### 2.2 Cart library math (`anayarojo/shoppingcart` DefaultCalculator)

Observed and locked via `Cart` facade and Livewire components:

- `decimals = 2`; facade getters (`subtotal()`, `discount()`, `tax()`, `total()`) return **formatted strings**.
- Per-line rounding:
  - `priceTotal = round(price * qty, 2)`
  - `discountTotal = round(price * (discountRate / 100) * qty, 2)`
  - `subtotal = max(round(priceTotal - discountTotal, 2), 0)`
  - `taxTotal = round(subtotal * (taxRate / 100), 2)`
  - `total = round(subtotal + taxTotal, 2)`
- Mixed-item example locked:
  - Items: `9.99 x 3` and `5.55 x 1`
  - Subtotal `35.52`, tax 0%
  - After global tax 12%: tax `4.27`, total `39.79`
  - After global discount 10% (with tax 12% still set): discount `3.56`, subtotal `31.96`, tax `3.84`, total `35.80`
- Global tax and global discount set each item's tax/discount rate. Both are cast to integer before applying (`12.9` → `12`, `10.5` → `10`).
- Global discount reduces subtotal before global tax is computed.
- Shipping is added after the cart total (`Cart::total() + shipping`).

### 2.3 Product tax and checkout tax behavior

- **Exclusive product tax (`product_tax_type = 1`)**: `product_tax = price * tax% / 100`; cart price becomes `price + tax`; `unit_price` stores pre-tax price; `base_price` also gets tax added.
  - Example: price 100, tax 12% → price 112, unit_price 100, product_tax 12, base_price 112.
- **Inclusive product tax (`product_tax_type = 2`)**: gross price stays in cart; `unit_price = price - product_tax`.
  - Example: price 112, tax 12% → unit_price 98.56, product_tax 13.44, price 112.
- **Missing/other tax type**: `product_tax = 0`; `unit_price` is set to `product_price` (not the discounted/wholesale value).
- Global tax is applied to the cart row subtotal on top of product-level prices, independently of per-product tax metadata. Exclusive product tax plus global tax stacks:
  - Example: price 100 exclusive 12% → row 112; global tax 12% → tax 13.44, total 125.44; sale stores `tax_amount = 1344` cents and detail `product_tax_amount = 1200` cents.
- Checkout `enable_order_tax`, `enable_order_discount`, and `enable_shipping` settings control only which inputs are displayed. They do not gate server-side application of global tax/discount when the component state is set.
- `tax_percentage` / `discount_percentage` posted to the server are stored on the sale, while `tax_amount` / `discount_amount` come from the cart's current tax/discount.

### 2.4 Discounts

- **Checkout line fixed discount**: subtracts fixed amount from unit price; `options.product_discount` stores the per-unit discount; `options.sub_total` follows the updated unit price × qty.
- **Checkout line percentage discount**: computes discount from the current unit price, then subtracts from unit price; same option behavior as fixed.
- Negative line discount in Checkout is rejected with flash `Discount value should not be negative!`.
- **ProductCart line fixed discount**: `options.product_discount` stores the discount **multiplied by qty** (unlike Checkout).
- **ProductCart line percentage discount after a fixed discount** adds the stored (already qty-multiplied) line discount to the unit price before taking the percentage. Locked example:
  - Price 50, qty 2; fixed discount 5 → price 45, option discount 10, subtotal 90.00.
  - Then percentage 10% → `(45 + 10) * 10% = 5.5` off → price 49.50, option discount 11, subtotal 99.00.
- **ProductCart price override** uses the entered unit price for cart price and `options.sub_total` (price × qty), while the no-tax branch keeps `options.unit_price` at `product_price`.

### 2.5 Wholesale pricing

- Checkout switches to `product_wholesale_price` when `qty >= product_minimum_purchase_as_wholesale`.
- Locked example (regular price 10, threshold 2, raw wholesale price 8):
  - Qty 1 → price 10, `base_price` 10.
  - Qty 2 → cart price 8, qty 2, total 16.00; `base_price` stays 10; no-tax `unit_price` stays 10; `wholesale_min_qty` 2; `wholesale_price` 8.
  - Saved sale detail: `price = 800`, `unit_price = 1000`, `wholesale_price = 800`, `sub_total = 800`, `is_wholesale = 1`.
- **Null threshold quirk**: if `product_minimum_purchase_as_wholesale` is `null`, `qty >= null` is true for any quantity, so the product is treated as wholesale. If `product_wholesale_price` is also `null`, the calculated price is `0`.
- ProductCart applies the same threshold check for `sale` / `sale_return` cart instances; purchase/purchase_return use `product_cost`.

### 2.6 POS checkout, payments, stock, receipt

- Authenticated user needs `create_pos_sales` (Super Admin passes via Gate::before).
- Cart state is read from the `sale` cart instance. Checkout `PosController@store` runs in a DB transaction:
  - Creates a `Sale` with `status = 'Completed'` always; a posted `status` field is ignored.
  - Reference is always overwritten by `Sale::creating` to `SL-00001`, `SL-00002`, … from `max(id) + 1`.
  - Money fields are stored as integer cents (`* 100`).
  - Loops cart items into `sale_details` (quantity, price, unit_price, wholesale_price, sub_total, product discount/tax, `is_wholesale`), deducts `products.product_quantity` by cart qty, destroys the cart.
  - Creates a `SalePayment` (`INV/SL-xxxxx`) only when `paid_amount > 0`.
- Payment status:
  - `due = total - paid`; `Unpaid` when `due == total` (paid 0); `Partial` when `due > 0`; else `Paid`.
  - Overpayment stores a negative `due_amount` (example: total 100, paid 150 → due `-50.00`); change is `paid - total` (receipt shows `Change 20.00` for paid 50 / total 30).
  - Server does **not** reject `paid_amount < total_amount`; the validation closure is commented out. UI JS blocks it (except Store Credit), but the server accepts partial payment.
  - A `payment_method` is stored as submitted; `StorePosSaleRequest` does not validate `payment_method`.
- Validation locked:
  - `tax_percentage`, `discount_percentage`: required integer 0–100.
  - `shipping_amount`, `total_amount`, `paid_amount`: required numeric.
  - Commas are stripped from `total_amount` and `paid_amount` before validation.
  - `customer_id` nullable; missing customer stores `customer_name = 'N/A'`.
- Redirect after checkout follows `settings.pos_redirect_route`:
  - default → `sales.show`
  - `sale_index` → `sales.index`
  - `sale_invoice` → `sales.pos.pdf`
  - `sale_invoice_full` → `sales.pdf`
  - `pos_index` currently fails (500) because `PosController` maps it to route `pos.index`, but the actual route name is `app.pos.index`.
- Receipt view `sale::print-pos` renders company info, reference, customer, line `(qty x price)`, product discount/VAT sums, checkout VAT/discount rows when sale percentages are truthy, shipping when nonzero, grand total, paid amount, and Change/Due Amount based on `paid - total`.

### 2.7 Stock flows (non-POS modules)

| Flow | Locked behavior |
|---|---|
| Regular sale store | `Pending` does not deduct stock; `Shipped` / `Completed` deduct stock by detail qty. Payment status follows same Unpaid/Partial/Paid rule; payment created if paid > 0. Request reference is overwritten (`SL-xxxxx`). |
| Regular sale update | If old status was `Shipped`/`Completed`, restores old detail quantities to stock; old details deleted; new details created; if new status is `Shipped`/`Completed`, deducts new quantities. Existing payments are not updated. `paid_amount` is validated as `<= total_amount`. |
| Regular sale destroy | Soft-deletes sale and its payments; sale details remain; stock is **not** restored. |
| Sale return | `Completed` adds stock by qty; `Pending` does not. Reference overwritten to `SLRN-xxxxx`. Update reverses old completed stock, then applies new status/qty. Payment created when paid > 0. |
| Purchase | `Completed` adds stock by qty; `Pending` does not. Reference overwritten to `PR-xxxxx`. Update subtracts old completed stock, then applies new status/qty. |
| Purchase return | `Shipped` or `Completed` subtracts stock by qty; `Pending` does not. Reference overwritten to `PRRN-xxxxx`. |
| Adjustment | `add` adds qty, `sub` subtracts qty; reference overwritten to `ADJ-xxxxx`. Update reverses previous adjustment lines, then applies new lines. |

### 2.8 Catalog / POS UI helpers

- `SearchProduct`: matches `product_name LIKE %query%` or `product_code LIKE %query%`; default `how_many = 5`; `loadMore` adds 5; `resetQuery` clears query and results.
- `ProductList`: lists products paginated (default limit 9), filters by category via `categoryChanged`, changes limit via `showCountChanged`.
- `Filter`: `updatedCategory` dispatches `selectedCategory`; `updatedShowCount` currently dispatches `$this->category` under the `showCount` event (bug locked only as "event is dispatched"; see known issues).
- `GET /app/pos` renders the POS page (200) for an authorized user.

### 2.9 Explicitly not present / not in scope

- **No multi-unit conversion** (`pc` / `pack` / `case` factors) and **no decimal `kg` quantity** path. Quantities are integer columns and integer validation.
- **No hold / void / cancel order flow** and no routes for them. POS sales are always created `Completed`. Sale `status` is a free-form string on regular sales; only `Shipped`/`Completed` trigger stock deduction there.
- Unit conversion, decimal quantities, and hold/void were confirmed as future feature scope, not Phase 2 work.

---

## 3. Observed Bugs / Quirks (Locked or Documented, Not Fixed)

These are deliberately unchanged in Phase 2 so Path B refactoring can preserve or consciously fix them:

1. **Null wholesale threshold**: `qty >= null` treats every sale as wholesale; null wholesale price produces price 0 (`test_checkout_null_wholesale_threshold_treats_quantity_as_wholesale`).
2. **Wholesale/no-tax option values**: `unit_price` and `base_price` stay at regular price; Checkout `options.sub_total` after quantity increment stores unit price, not qty × price, so `sale_details.sub_total` can be lower than the cart total (`test_pos_checkout_stores_wholesale_flags_and_amounts_on_sale_detail`).
3. **Checkout vs ProductCart discount option mismatch**: Checkout stores per-unit line discount; ProductCart stores qty-multiplied discount. Re-applying a percentage discount in ProductCart adds the stored total discount to the unit price (`test_product_cart_fixed_and_percentage_discounts_store_quantity_multiplied_option`).
4. **Wholesale price storage inconsistency**: `product_wholesale_price` is stored raw (no ×100 mutator) and is not validated, while `product_price` / `product_cost` are stored in cents.
5. **Broken POS redirect setting**: `pos_redirect_route = 'pos_index'` maps to nonexistent route `pos.index` → 500 (`test_pos_checkout_redirect_pos_index_setting_currently_fails_on_missing_route_name`).
6. **Negative stock at checkout**: `Checkout::productSelected()` blocks only `product_quantity === 0`; negative stock is accepted once, then increment is blocked by the stock limit message. POS store has no stock guard at all.
7. **Global tax/discount cast to integer** (`(integer)` cast) even if decimal values are supplied; settings toggles hide UI inputs but do not prevent server-side state application.
8. **Sale update/payment drift**: updating a regular sale does not update existing sale payments; destroying a regular sale does not restore stock; deleting a regular sale soft-deletes payments and leaves details.
9. **Reference generation** uses `max(id) + 1` and overwrites request references for POS sale, regular sale, sale return, purchase, purchase return, and adjustment.
10. **Filter bug**: `Filter::updatedShowCount()` dispatches `$this->category` instead of `$this->showCount`.
11. **Global discount UI binding bug (observed in Phase 1, not changed)**: `checkout.blade.php` binds the input to `wire:model.blur="global_percentage"` (undefined property) instead of `global_discount`.
12. **New Checkout component instance with an existing cart** (observed while developing tests): arrays such as `discount_type` are not seeded from existing cart items, and rendering `product-cart-modal` can raise `Undefined array key <id>`. Normal POS entry calls `PosController@index` and clears the cart, so this requires remounting the component without clearing the cart.
13. **PHP 8.6 compatibility blockers for the upgrade**: Laravel 10 session handlers lack `create_sid()` / `validateId()` (fixed only by a test shim here); locked Composer packages (htmlpurifier, nette/schema, nette/utils, openspout) declare PHP <= 8.3; Collision/PHPUnit error reporting on PHP 8.6 has issues. These are inputs for Phase 3, not Phase 2 fixes.

Known issues from Phase 1 not covered by tests here: `UnitsController` omits NOT NULL `created_by`; `DashboardController` uses MySQL-only `DATE_FORMAT` and has a broken `currentTopProducts` query (`sale_details.sales_id`, `dd()`); PDF receipt routes depend on Linux-only `wkhtmltopdf` binary; `settings()` caches for 24 minutes (`24*60` seconds); `.env.example` contains real-looking credentials and an `APP_KEY`.

---

## 4. Coverage Limits

- Tests run on SQLite in-memory (portable schema parts). MySQL-only dashboard/report queries were not exercised.
- No PDF generation tests (Snappy / `wkhtmltopdf` binary is Linux-only in this repo).
- No browser/JavaScript tests: onScan barcode handling, maskMoney formatting, modal behavior, and client-side change validation are not covered by these PHPUnit tests.
- Blade views covered directly: `sale::print-pos` receipt rendering and `GET /app/pos` page render. Other module views/DataTables/exports were not browser-tested.
- `UnitsController` HTTP CRUD and unit conversion/decimal quantity/hold-void flows are intentionally out of Phase 2 scope.

---

## 5. Files Added / Changed in Phase 2

- `phpunit.xml` — uses SQLite in-memory and adds test `APP_KEY`.
- `tests/TestCase.php` — registers the PHP 8.6-compatible in-memory session handler for the `array` driver.
- `tests/Support/InMemorySessionHandler.php` — test-only session handler.
- `tests/Support/InteractsWithPos.php` — seed/factory/cart helpers for POS tests.
- `tests/Feature/Pos/PosCheckoutTest.php` — POS checkout/payment/receipt tests.
- `tests/Feature/Pos/PricingAndCartTest.php` — cart math, tax, discount, wholesale, Checkout/ProductCart tests.
- `tests/Feature/Pos/SalesAndStockTest.php` — sale/return/purchase/purchase-return/adjustment stock tests, product/unit rules, no-conversion and no-hold/void checks.
- `tests/Feature/Pos/PosCatalogTest.php` — search/product list/filter/POS page tests.
- `BASELINE_REPORT.md` — this report.

No application source files, migrations, models, controllers, views, `composer.json`, or `composer.lock` were modified.

---

## 6. Next Step (Phase 3, Path B)

Baseline is green at 64 tests / 439 assertions. Next is Phase 3 execution on `chore/system-upgrade` in small, committed slices. Recommended first slice: extract the duplicated cart/pricing/tax/discount/checkout rules into a shared domain service while preserving the locked behavior and quirks above, with these characterization tests as the regression gate.
