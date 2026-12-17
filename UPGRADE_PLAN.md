# Jade POS — Phase 1 Audit & Upgrade Plan

Date: 2026-12-17
Branch: `chore/system-upgrade`
Baseline tag: `pre-upgrade-baseline` (points to `1fe5677`, original `main` HEAD)
Phase 1 repair commit: `070907f` (`chore: drop invalid Windows Zone.Identifier path from index`)

> Phase 1 is read-only for application code and dependency manifests. No application code, dependencies, database, or schema were changed.

---

## 1. Baseline Git State & Guardrail Notes

- Initial `git status` was **not clean**: the Git index had 0 tracked files while 1,038 committed paths showed as staged deletions and the files on disk were untracked.
- Disk contents were compared with `HEAD`: all 1,037 readable files matched `HEAD` exactly. The only mismatch was `public/images/favicon.png:Zone.Identifier`, a Windows NTFS metadata file committed to `HEAD` that cannot be created as a normal path on Windows.
- The index was rebuilt from `HEAD` without that invalid path. This was committed on `chore/system-upgrade` as `070907f`. `main` was not modified.
- Result: `chore/system-upgrade` working tree is clean at `070907f`; tag `pre-upgrade-baseline` preserves the original `main` commit.
- No database commands were run. No local database, `.env`, or SQLite file exists in the workspace. No destructive commands were used.

---

## 2. Environment Snapshot (observed)

| Tool / Service | Installed / Observed |
|---|---|
| PHP | `8.6.0` (ZTS VC 2026 x64), `C:\Users\kevin\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.6_...` |
| Composer | `2.11.4` |
| Node | `v26.15.0` |
| npm | `12.2.3` |
| Git | `2.56.0.windows.2` |
| SQLite CLI | `3.53.4` (CLI present, but PHP SQLite extensions are disabled) |
| MySQL / PostgreSQL | No `mysql` CLI; no listener on ports 3306 or 5432; no `.env`; no local DB file in workspace |
| Laravel app state | `vendor/` missing; `node_modules/` missing; `php artisan --version` fails (`vendor/autoload.php` missing) |
| Composer validation | `composer validate --no-check-publish` passed (`./composer.json is valid`) |
| PHP syntax lint | `php -l` across `app`, `Modules`, `routes`, `config`, `database`, `tests`: **0 syntax errors** |
| Automated tests | Only 2 scaffold tests exist (`tests/Unit/ExampleTest.php`, `tests/Feature/ExampleTest.php`). No module tests (`Modules/*/Tests` contain only `.gitkeep`). **No test suite was executed in Phase 1** because the app cannot boot yet. |
| Local data risks | No local `.env`, `.sqlite`, `.sql`, or DB server was found, so no existing local database can be accidentally reset. |

### PHP extension readiness (blocker for Phase 2)

The PHP installation has the extension DLLs present in its `ext` folder, but they are **not enabled** in `php.ini`:

| Extension | Loaded? | Needed for |
|---|---|---|
| `pdo_mysql` | **NO** | App runtime, MySQL migrations, feature tests |
| `pdo_sqlite` / `sqlite3` | **NO** | Isolated SQLite test database if chosen |
| `gd` | **NO** | Product image / barcode / media handling |
| `zip` | **NO** | Excel exports (`maatwebsite/excel`) |
| `fileinfo` | **NO** | Media library / uploads |
| `intl` | **NO** | Formatting/locale helpers used by Laravel/packages |
| `mbstring`, `bcmath`, `openssl`, `curl` | yes | Core runtime |

Phase 2 needs one of these before tests can run:
1. Enable the needed extensions in `php.ini` (system change; needs approval), and/or run PHP with `-d extension=...` for isolated commands.
2. Provide an isolated test database: either a dedicated MySQL test schema/server, or SQLite in-memory. Note: current dashboard/report queries use MySQL-only `DATE_FORMAT(...)`, so SQLite-based feature tests will fail on those screens unless queries are made portable or those tests use MySQL.

### Security / repo hygiene findings

- `.env.example` contains real-looking database credentials (`DB_USERNAME`, `DB_PASSWORD`) and an `APP_KEY`. Rotate credentials and remove secrets from the template.
- Laravel 10 is past its security support window (ended 2025-02-04 per Laravel release notes). This is the main security driver for upgrading.
- CDN scripts are loaded without SRI for most dependencies (Bootstrap Icons, DataTables, pdfmake, inputmask, Chart.js, perfect-scrollbar, etc.).
- `APP_DEBUG=true` is the example default; ensure production uses `false`.
- `storage/` and `public/build/` contain build/runtime artifacts; no local `.env` exists.

---

## 3. Current Stack vs. Target Latest Stable (as of 2026-12-17)

Version sources: installed `composer.lock` / `package-lock.json`, live Packagist `p2` metadata, live npm registry (`npm view <pkg> version`), Laravel release notes. Where a package has no newer release or is deprecated, this is called out.

### Runtime & backend

| Component | Current (locked) | Latest stable observed | Risk | Notes |
|---|---|---|---|---|
| PHP | 8.6.0 installed; `composer.json` requires `^8.1` | 8.6.x (installed). Laravel 13 requires `^8.3` | Medium | Laravel 13 docs list PHP 8.3–8.5 support (some Laravel pages list up to 8.6); installed 8.6 is newer than the app's Laravel 10 support window. Prefer PHP 8.5.x for official support, or verify 8.6 with full suite. |
| `laravel/framework` | `v10.48.10` | `v13.48.0` | **High** | Major jump 10 → 13; Laravel 10 security EOL. Laravel 13 has mostly minimal breaking changes but requires code/config/test updates. |
| `livewire/livewire` | `v3.4.12` | `v4.4.13` | **High** | Livewire 4 supports Laravel 10–13 and PHP 8.1+. Major upgrade: asset/JS/config/API changes; all 13 components need regression testing. |
| `phpunit/phpunit` | `10.5.20` | `13.5.4` | **High** | PHPUnit 13 requires PHP >= 8.4.1. Test bootstrap/attributes/assertions may need updates. |
| `nwidart/laravel-modules` | `10.0.6` | `v13.6.1` | **High** | Major upgrade aligned with Laravel 13; module provider/route loading needs verification. |
| `spatie/laravel-permission` | `5.11.1` | `8.6.5` | **High** | Major jumps; supports Laravel 12/13, PHP ^8.3. Permission cache/tables/seeders need verification. |
| `spatie/laravel-medialibrary` | `10.15.0` | `11.25.0` | **High** | Major; v11 supports Laravel 12/13. Media table/properties/conversions need verification. |
| `yajra/laravel-datatables` | `v10.1.0` | `v13.0.0` | **High** | Major jump; all DataTable classes/views need regression checks. |
| `maatwebsite/excel` | `3.1.55` | `4.0.8` | **High** | Major; Laravel 12/13 only, PHP ^8.3; export classes need verification. |
| `anayarojo/shoppingcart` | `4.2.3` | `4.2.5` | Low | Compatible with Laravel 13 per Packagist metadata. Keep; note this fork is niche and core POS math currently depends on its calculator. |
| `barryvdh/laravel-snappy` | `v1.0.3` | `v1.0.5` | Low | Compatible with Laravel 13. |
| `h4cc/wkhtmltopdf-amd64` | `0.12.4` | `0.12.4` (no newer) | Medium/High | Linux amd64 binary only; repo also tracks `wkhtmltox_0.12.6.1-2.jammy_amd64.deb` (~17 MB). PDF receipts will not work on Windows without a separate wkhtmltopdf binary/config. |
| `realrashid/sweet-alert` | `v6.0.0` | `v8.0.0` | **High** | Major; Laravel 11–13 only. |
| `milon/barcode` | `v10.0.1` | `v13.6.1` | **High** | Major; supports Laravel 13. |
| `openai-php/laravel` | `v0.10.1` | `v0.22.0` | **High** | Pre-1.0 API changes; feature appears unused in app code (only config/env present). |
| `laravel/tinker` | `v2.9.0` | `v3.2.0` | Medium | Dev tool; low business risk. |
| `laravel/ui` | `v4.5.1` | `v4.6.4` | Low/Medium | Auth scaffolding controllers/routes; v4.6 supports Laravel 12/13. |
| `guzzlehttp/guzzle` | `7.8.1` | `8.8.1` | High if forced | Laravel 13 does not require Guzzle 8; avoid unconstrained major jump unless needed. |
| `laravel/sail` | `v1.29.1` | `v1.72.0` | Low | Dev-only. |
| `barryvdh/laravel-debugbar` | `v3.13.5` | `v4.4.5` | Medium | Dev-only; major release for Laravel 11–13. |
| `spatie/laravel-ignition` | `2.7.0` | `2.13.0` | Medium | Dev-only; latest requires PHP ^8.4 + Laravel 13. |
| `nunomaduro/collision` | `v7.10.0` | `v8.9.6` | Medium | Dev-only. |
| `fakerphp/faker` | `v1.23.1` | `v1.24.1` | Low | Dev-only. |
| `mockery/mockery` | `1.6.12` | `1.6.15` | Low | Dev-only. |

### Frontend / build

| Component | Current (locked) | Latest stable observed | Risk | Notes |
|---|---|---|---|---|
| Node | `26.15.0` | current installed | Low | Newer than current Vite/Laravel Vite plugin expectations; Vite 8 supports modern Node. |
| `vite` | `4.5.5` | `8.4.4` | **High** | Major jump 4 → 8; config/plugin/Node API changes. |
| `laravel-vite-plugin` | `0.7.8` | `3.2.1` | **High** | Must match new Vite/Laravel; current plugin is old. |
| `bootstrap` | `4.6.2` | `5.3.9` | **High** | Bootstrap 4 → 5 changes data attributes (`data-bs-*`), utilities, markup, JS APIs; jQuery plugins (DataTables bs4, select2, CoreUI 3) depend on BS4/jQuery. |
| `@coreui/coreui` | `3.4.0` | `5.10.0` | **High** | CoreUI 3 is Bootstrap 4/jQuery-era; CoreUI 5 is Bootstrap 5 based. Large CSS/markup migration in 163 Blade views. |
| `@coreui/icons` | `1.0.1` | `3.1.0` | Medium | Icon set/API changes. |
| `jquery` | `3.7.1` | `4.1.0` | **High** | jQuery 4 removes/changes APIs used by DataTables, select2, maskMoney, Dropzone, inline scripts. Current pages also load jQuery 3.7.0 from CDN separately. |
| `axios` | `0.21.4` | `1.22.0` | **High** | Very old 0.x; security/API changes. |
| `sass` | `1.83.0` | `2.1.0` | **High** | Dart Sass 2 deprecations/removals; CoreUI 5 build compatibility should be verified (may prefer `sass-embedded`). |
| `chart.js` | `4.4.7` | `4.6.3` | Low | App currently loads Chart.js `3.9.1` from CDN on dashboard despite npm dependency. |
| `onscan.js` | `1.5.2` | `1.5.2` | Medium | No newer release; barcode scanner integration depends on stale library; replace/verify. |
| `popper.js` | `1.16.1` | deprecated (use `@popperjs/core` `2.11.8`) | High if BS5 | Bootstrap 4 needs popper.js 1.x; Bootstrap 5 needs `@popperjs/core` 2.x. |
| `laravel-mix` | `6.0.49` | `6.0.49` (no newer) | Medium | End-of-life; root app uses Vite, but Mix metadata/stubs remain in modules and `public/js/app.js`. Remove only after verifying assets. |
| `mini-css-extract-plugin` | `2.9.2` | `2.10.2` | Low | Webpack-only; likely removable with Mix cleanup. |
| `autoprefixer` | `10.4.20` | `10.7.1` | Low | Build-only. |
| `sass-loader` | `12.6.0` | `17.1.1` | Medium | Webpack-only; Vite uses its own Sass support via `sass`. |
| `resolve-url-loader` | `5.0.0` | `5.0.0` | Low | Webpack-only; likely removable. |

---

## 4. Critical POS File Map

### Routes

| Route / file | Purpose |
|---|---|
| `Modules/Sale/Routes/web.php` | Auth group. POS: `GET /app/pos` → `PosController@index` (`app.pos.index`), `POST /app/pos` → `PosController@store` (`app.pos.store`). Sales CRUD resource `sales`. PDF: `GET /sales/pdf/{id}` (`sales.pdf`, A4), `GET /sales/pos/pdf/{id}` (`sales.pos.pdf`, A7). Payment routes. |
| `routes/web.php` | `/` login view, `Auth::routes(['register' => false])`, `/home`, `/dashboard`, chart JSON endpoints (`current-top-products.chart`, `sales-purchases.chart`, `current-month.chart`, `payment-flow.chart`). |
| `routes/api.php` | Only `GET /api/user` behind `auth:api` token guard. No POS JSON API exists. |
| `Modules/Product/Routes/web.php` | Products resource, product categories, barcode print. |
| `Modules/Setting/Routes/web.php` | Settings (info/pos/smtp/general), units resource. |
| `Modules/*/Routes/web.php` | Adjustments, currencies, expenses, customers/suppliers, purchases, purchase returns, sale returns, quotations, reports, users/roles, uploads. |
| `app/Providers/RouteServiceProvider.php` | Loads `routes/api.php` and `routes/web.php`; module route files are loaded by each module's `RouteServiceProvider`. |

### Controllers & requests

| File | Role |
|---|---|
| `Modules/Sale/Http/Controllers/PosController.php` | POS entry. Clears `sale` cart on index, loads customers/categories. `store()` runs DB transaction: calculates due/payment status, creates `Sale`, loops cart into `SaleDetails`, **deducts `Product.product_quantity`**, destroys cart, creates `SalePayment` if paid > 0, redirects per `settings.pos_redirect_route`. |
| `Modules/Sale/Http/Controllers/SaleController.php` | Regular sale CRUD. `store()` deducts stock only for status `Shipped`/`Completed`; `update()` restores old quantities and re-deducts new ones conditionally; `edit()` rebuilds cart from sale details; `destroy()` soft-deletes sale/payments **without restoring stock**. |
| `Modules/Sale/Http/Requests/StorePosSaleRequest.php` | Validates `customer_id` nullable, `tax_percentage`/`discount_percentage` required int 0–100, `shipping_amount`/`total_amount`/`paid_amount` numeric (paid >= total check is commented out), strips commas from total/paid in `prepareForValidation()`; authorizes `create_pos_sales`. |
| `Modules/Sale/Http/Requests/StoreSaleRequest.php`, `UpdateSaleRequest.php` | Regular sale validation; update caps paid_amount at total_amount. |
| `Modules/Sale/Http/Controllers/SalePaymentsController.php` | Sale payment CRUD. |
| `Modules/Product/Http/Controllers/ProductController.php` + `StoreProductRequest.php` / `UpdateProductRequest.php` | Product CRUD. Quantity validated as integer >= 0; unit is a required string label; wholesale min/price are **not** in request validation rules. |
| `Modules/Setting/Http/Controllers/SettingController.php` | Settings updates; POS flags (`enable_pos`, `enable_order_tax`, `enable_order_discount`, `enable_shipping`, `pos_redirect_route`); clears `settings` cache; SMTP update writes `.env` directly. |
| `Modules/Setting/Http/Controllers/UnitsController.php` | Unit CRUD (name, short_name, operator, operation_value). **Does not set `created_by`**, while migration column is NOT NULL → likely SQL error on create in strict MySQL. |
| `Modules/SalesReturn/Http/Controllers/SalesReturnController.php` | Sale return CRUD; adds stock only when status `Completed`; restores/reverses on update. |
| `Modules/Purchase/Http/Controllers/PurchaseController.php` | Purchase CRUD; adds stock when `Completed`; reverses/restores on update. |
| `Modules/PurchasesReturn/Http/Controllers/PurchasesReturnController.php` | Purchase return; subtracts/restores stock. |
| `Modules/Adjustment/Http/Controllers/AdjustmentController.php` | Stock add/sub adjustments with transaction; update reverses old adjustment then applies new. |
| `Modules/Quotation/Http/Controllers/QuotationController.php`, `QuotationSalesController.php` | Quotations; convert to sale cart. |
| `app/Http/Controllers/DashboardController.php` | Dashboard totals/charts; uses MySQL `DATE_FORMAT`, loops over all completed sales/details for cost totals; `currentTopProducts()` has bugs (`sale_details.sales_id` wrong column, `dd()`). |
| `Modules/Reports/Http/Controllers/ReportsController.php` + `app/Livewire/Reports/*.php` | Report pages (Livewire tables). |

### Models / entities / schema

| File | Role |
|---|---|
| `Modules/Sale/Entities/Sale.php` | `protected $guarded = []`, SoftDeletes. `creating` hook overwrites `reference` to `SL-00001` via `Sale::max('id') + 1`. Amount accessors divide stored integer cents by 100 (`shipping_amount`, `paid_amount`, `total_amount`, `due_amount`, `tax_amount`, `discount_amount`). `scopeCompleted`. |
| `Modules/Sale/Entities/SaleDetails.php` | Money accessors divide by 100 (`price`, `unit_price`, `sub_total`, `product_discount_amount`, `product_tax_amount`); eager-loads `product`. Quantity is a plain column (integer schema). |
| `Modules/Sale/Entities/SalePayment.php` | `amount` mutator ×100 / accessor ÷100; date accessor formats `d M, Y`; SoftDeletes. |
| `Modules/Sale/Database/Migrations/*` | `sales`: integer money columns (cents), integer percentages (`tax_percentage`, `discount_percentage`), int `created_by`, status/payment_status/payment_method strings, soft deletes. `sale_details`: integer `quantity`, integer money columns, `is_wholesale` boolean, product FK nullOnDelete. `sale_payments`: integer `amount`. |
| `Modules/Product/Entities/Product.php` | Money mutators/accessors ×100 / ÷100 for `product_cost` and `product_price`; Spatie MediaLibrary images; `product_unit` is a string; no casts for quantity/wholesale/tax fields. |
| `Modules/Product/Database/Migrations/2021_07_14_145047_create_products_table.php` | `product_quantity` integer, `product_cost` integer, `product_price` integer, `product_unit` string nullable, `product_minimum_purchase_as_wholesale` integer nullable, `product_wholesale_price` integer nullable, `product_order_tax` integer nullable, `product_tax_type` tinyint nullable, `product_code` unique nullable. |
| `Modules/Setting/Entities/Setting.php` | `$with = ['currency']`; flags `enable_pos`, `enable_order_tax`, `enable_order_discount`, `enable_shipping`, `pos_redirect_route`. |
| `Modules/Setting/Entities/Unit.php` | `name`, `short_name`, `operator`, `operation_value`. Migration `2023_07_01_184221_create_units_table.php` has integer `operation_value` and NOT NULL `created_by`. |
| `Modules/Setting/Database/Seeders/SettingDatabaseSeeder.php` | Seeds store info, 5 units (`piece(s)`, `case`, `box`, `pack`, `dozen`), PHP currency. |
| `app/Models/User.php` | User model (Spatie permission/media). |
| `Modules/People/Entities/Customer.php`, `Supplier.php` | Customer/supplier models used by sales/purchases. |
| `Modules/Currency/Entities/Currency.php` | Currency symbol/separators. |
| `Modules/Purchase/...`, `Modules/SalesReturn/...`, `Modules/PurchasesReturn/...`, `Modules/Quotation/...`, `Modules/Adjustment/...` | Mirrored sale/purchase detail entities and migrations with integer cents and integer quantity. |

Total: 26 migrations across `database/migrations` and `Modules/*/Database/Migrations`.

### POS UI (Blade / Livewire / JS / CSS)

| File | Role |
|---|---|
| `Modules/Sale/Resources/views/pos/index.blade.php` | POS page: `utils.alerts`, `<livewire:search-product/>`, `<livewire:pos.product-list :categories="$product_categories"/>`, `<livewire:pos.checkout :cart-instance="'sale'" :customers="$customers"/>`. Inline JS attaches `onScan` barcode scanner, focuses `#product-search`, loads jQuery InputMask from CDN, listens for `showCheckoutModal` to open Bootstrap 4 modal. |
| `app/Livewire/SearchProduct.php` + `resources/views/livewire/search-product.blade.php` | Server search by `product_name LIKE %q%` or `product_code LIKE %q%`; default 5 results + load more; dispatches `productSelected`. |
| `app/Livewire/Pos/ProductList.php` + `resources/views/livewire/pos/product-list.blade.php` | Paginated product cards (`limit` default 9), category filter via child `pos.filter`; shows stock/unit badges; `selectProduct` dispatches `productSelected` with the full product model. |
| `app/Livewire/Pos/Filter.php` + `resources/views/livewire/pos/filter.blade.php` | Category and product-count selects; dispatches `selectedCategory` / `showCount`. Bug: `updatedShowCount()` dispatches `$this->category` instead of `$this->showCount`. |
| `app/Livewire/Pos/Checkout.php` + `resources/views/livewire/pos/checkout.blade.php` + `resources/views/livewire/pos/includes/checkout-modal.blade.php` | POS cart and checkout. Cart list, quantity/price/discount modals, totals, global tax/discount/shipping inputs, Proceed opens modal, modal posts to `app.pos.store` with `total_amount`, `paid_amount`, `payment_method`, customer/tax/discount/shipping hidden inputs. JS computes change (`paid - total`) and validates paid >= total (except Store Credit). |
| `app/Livewire/ProductCart.php` + `resources/views/livewire/product-cart.blade.php` + `resources/views/livewire/includes/product-cart-*.blade.php` | Shared cart component used by regular Sale, Purchase, PurchaseReturn, Quotation, SalesReturn. Separate math implementation from POS Checkout. |
| `resources/views/livewire/includes/product-cart-quantity.blade.php`, `product-cart-price.blade.php`, `product-cart-modal.blade.php` | Quantity input, editable unit price, line-item discount modal (fixed/percentage). |
| `Modules/Sale/Resources/views/create.blade.php`, `edit.blade.php`, `show.blade.php`, `index.blade.php` | Regular sale screens (Livewire ProductCart + jQuery maskMoney). |
| `Modules/Sale/Resources/views/print.blade.php`, `print-pos.blade.php` | A4 invoice and A7 receipt templates (Snappy PDF + Milon barcode SVG). Change is computed as `paid_amount - total_amount`. |
| `resources/views/livewire/reports/*` + `app/Livewire/Reports/*` | Report Livewire tables. |
| `resources/views/layouts/app.blade.php` | Main layout; viewport `initial-scale=0.7, maximum-scale=0.7, user-scalable=no`; includes CSS/JS partials. |
| `resources/views/includes/main-css.blade.php` | Dropzone CSS, `@vite('resources/sass/app.scss')`, DataTables BS4 CDN CSS, Bootstrap Icons CDN, `@livewireStyles`. |
| `resources/views/includes/main-js.blade.php` | jQuery 3.7.0 CDN, `@vite('resources/js/app.js')`, pdfmake CDN, DataTables BS4 CDN JS, perfect-scrollbar CDN, SweetAlert, `@livewireScripts`. |
| `resources/js/app.js` | Imports `bootstrap.js`, CoreUI 3 bundle JS; uses global `$` for tooltips. |
| `resources/js/bootstrap.js` | Imports `popper.js` v1 and Bootstrap 4 JS namespace; sets `window.Popper`. |
| `resources/js/chart-config.js` | jQuery + Chart.js dashboard charts; uses global `$` and `Chart` (Chart.js is loaded from CDN 3.9.1 in dashboard while npm has 4.4.7). |
| `resources/sass/app.scss` | Imports `@coreui/coreui/scss/coreui`; forces `table { width: 990px !important; }` on screens below 992px. |
| `vite.config.js` | Entries: `resources/sass/app.scss`, `resources/js/app.js`, `resources/js/chart-config.js`; uses `laravel-vite-plugin` 0.7.8. |
| `public/build/manifest.json`, `public/js/app.js`, `public/css/app.css`, `public/mix-manifest.json` | Built Vite artifacts + legacy Mix artifacts still present. |
| `Modules/Setting/Resources/views/index.blade.php`, `units/*` | POS settings toggles (tax/discount/shipping/redirect) and unit CRUD screens. |
| `Modules/Product/Resources/views/products/create.blade.php`, `edit.blade.php` | Product form (cost/price/wholesale/tax/unit; unit select stores `unit->short_name` string). |
| `Modules/Product/Resources/views/products/index.blade.php`, `show.blade.php` | DataTable / detail views showing quantity + unit label. |

### Current math, tax, discount, unit and stock rules (as implemented)

**Money storage:** Most business tables store money as integer cents (`*_amount`, `product_price`, `product_cost`); entities multiply by 100 on write and divide by 100 on read. Cart works in decimal currency units (floats) and multiplies by 100 when writing sale/payment details. SQL integer columns therefore round/truncate fractional cents on insert.

**Cart library calculation (`config/cart.php` → `Gloudemans\Shoppingcart\Calculation\DefaultCalculator`):**
- `decimals = 2`, decimal point `.`, thousands separator `''`.
- `priceTotal = round(price * qty, 2)`
- `discountTotal = round(price * (discountRate / 100) * qty, 2)` (global discount is set as each item's `discountRate`)
- `subtotal = max(round(priceTotal - discountTotal, 2), 0)`
- `priceTarget = round((priceTotal - discountTotal) / qty, 2)`
- `taxTotal = round(subtotal * (taxRate / 100), 2)`
- `total = round(subtotal + taxTotal, 2)`
- `Cart::subtotal()/tax()/discount()/total()` return **formatted strings** (`number_format`), and the app casts them to float and adds shipping for grand total.

**Product-level price/tax (`ProductCart::calculate()` and `Checkout::calculate()`):**
- Base price = `product_price` (or `product_cost` for purchase/purchase_return; for sale/sale_return, `product_wholesale_price` when `qty >= product_minimum_purchase_as_wholesale`; null wholesale min/price behavior needs characterization).
- Line-item discount is subtracted from unit price before tax: fixed amount subtracts directly; percentage computes `price * pct / 100` and subtracts (Checkout computes percentage on `cart_item->price + options->product_discount`; ProductCart has its own variant).
- Product tax type: `1` = exclusive: `product_tax = price * tax% / 100`, then `price += product_tax` and `unit_price = pre-tax price`; `2` = inclusive: `unit_price = price - product_tax`, cart price remains gross; any other/missing: `product_tax = 0`, `unit_price = product_price` (note ProductCart's else branch uses `product_price`, not the wholesale price).
- `product_tax` stored in cart options is `product_tax * qty`; in the cart views it is added/subtracted for display only. **Cart totals use the library's global `taxRate` set by `Cart::setGlobalTax((integer) $global_tax)`, which overwrites each item's tax rate.** Cart-level tax is therefore applied on top of the whole row subtotal when `global_tax > 0`, independent of per-product inclusive/exclusive metadata. This existing behavior (including its inconsistency) must be locked by characterization tests before any change.
- Global discount is set by `Cart::setGlobalDiscount((integer) $global_discount)` (percent, integer 0–100 after cast) and applies per row as above.
- Global tax/discount inputs are shown only when `settings.enable_order_tax` / `enable_order_discount` is true. `StorePosSaleRequest` still accepts submitted tax/discount percentages regardless of flags.
- Known UI bug: checkout view's global discount input binds `wire:model.blur="global_percentage"` (undefined property) instead of `global_discount`; global tax/discount are cast `(integer)` when applied.
- Shipping is added after cart total: `(float) Cart::total() + (float) $shipping`.
- Checkout cash/change: modal JS computes `change = paid_amount - total_amount`; `StorePosSaleRequest` does not enforce `paid >= total`, and `PosController` derives payment status: due == total → `Unpaid`, due > 0 → `Partial`, else `Paid`. `Store Credit` sets paid to 0 read-only in JS.
- `PosController@store` passes `'reference' => 'PSL'`, but `Sale::creating` overwrites reference with `SL-00001` from `max(id)+1`.

**Units — IMPORTANT GAP:** There is **no multi-unit conversion and no decimal `kg` quantity support in the current code**:
- `units` table has `operator` and `operation_value` columns, but no application code reads or applies them.
- `products.product_unit` is a free string label (`short_name`) only; `product_quantity`, `sale_details.quantity`, `product_minimum_purchase_as_wholesale`, and form validation are integer-only.
- `StoreProductRequest` / `UpdateProductRequest` require `product_quantity` integer and `product_unit` string; unit CRUD only stores name/short code/operator/value.
- There is no `pc`/`pack`/`case` conversion factor, no unit price conversion, and no fractional weight quantity path. The only quantity-based pricing rule is the wholesale threshold (`product_minimum_purchase_as_wholesale` / `product_wholesale_price`).

**Hold / void / cancel flows — IMPORTANT GAP:** No hold, void, cancel, or restore-order flow exists. Sale statuses are `Pending`, `Shipped`, `Completed`; regular sale delete soft-deletes without stock restore; POS always creates `Completed` sales. Sales returns exist as a separate module.

**Inventory stock updates:**
- POS checkout (`PosController@store`): decrements `Product.product_quantity` by cart qty inside DB transaction (no row lock, no negative-stock guard at checkout; Checkout only rejects `product_quantity === 0` on product selection and clamps increments against snapshot `check_quantity`).
- Regular sale: decrements only when status `Shipped`/`Completed`; update restores old stock only if old status was `Shipped`/`Completed`, then deducts new stock if new status is; destroy does not restore stock.
- Sale return: adds stock when status `Completed`; update reverses then re-applies.
- Purchase: adds stock when `Completed`; update reverses then re-applies.
- Purchase return: subtracts stock; update reverses then re-applies.
- Adjustment: add/sub with transaction; update reverses previous lines then applies new.
- Product edit/creation can set quantity directly.

**Bug/inconsistency list to characterize or fix deliberately (not silently):**
1. `Checkout::updateQuantity()` compares `check_quantity <= quantity` before increment and does not clamp properly on first add; `ProductCart::updateQuantity()` uses different stock logic.
2. `Checkout::productSelected()` blocks only `product_quantity === 0`, not negative stock; `ProductCart` never blocks selection based on stock.
3. `Filter::updatedShowCount()` dispatches `$this->category` (wrong field).
4. `checkout.blade.php` binds `global_percentage` (typo).
5. `product-cart.blade.php` line-item discount display omits `* qty` in some places while checkout totals include `* qty`.
6. Checkout `updateCartOptions()` omits `wholesale_price`/`wholesale_min_qty` options when setting line discount; later price updates may read missing options.
7. `ProductCart::calculate()` else branch (tax type none/blank) sets `unit_price` to `product_price` instead of the possibly-wholesale `product_price`.
8. UnitsController create/update omit `created_by` while column is NOT NULL.
9. `DashboardController::currentTopProducts()` uses `sale_details.sales_id` (column is `sale_id`) and `dd()`; `salesChartData`/`purchasesChartData`/`expensesChartData`/`paymentChart` use MySQL-only `DATE_FORMAT`.
10. `Sale::creating` reference generation via `max(id)+1` has a race condition; POS hardcodes `'PSL'` then gets overwritten.
11. `settings()` helper caches with `24*60` seconds (24 minutes), not 24 hours.
12. `phpunit.xml` has SQLite test server vars commented out; tests would hit the default MySQL connection.
13. `tests/Feature/ExampleTest.php` imports `RefreshDatabase` but does not use it; `/` returns login view which requires view compilation and app key/session.

---

## 5. Performance & UX Bottleneck Audit

| Area | Bottleneck | Impact on mobile POS |
|---|---|---|
| Cart & product interaction | Livewire 3 server round trips for every add/select/quantity/discount/search/page change; nested Livewire components (`product-list` includes `filter`; `checkout` includes modals); full component HTML diff each request; no optimistic UI | High latency per tap on mobile/weak network; UI freezes/overlay spinner during each request |
| Product search & list | `LIKE '%query%'` on `product_name`/`product_code` (leading wildcard, no fulltext/index on name), `orWhere` precedence risk, loads full models with eager `media` relation, dispatches entire product model payload; list also eager-loads media and renders all categories | Slow search/list on large catalogs; heavy payloads; wasted bandwidth |
| Barcode scanning | `onScan` + `waitForElement('.product-link')` polling every animation frame (up to 10s), programmatic click; search debounce 500 ms before results | Scanner feels laggy/unreliable with rapid scans or no match |
| Cart storage/state | Server-side session cart (`SESSION_DRIVER=file`); entire cart serialized per request; file session lock contention across tabs/devices; cart is per-session, not shared or offline | No multi-terminal cart sharing; risk of session lock delays; lost cart on logout (`destroy_on_logout=true`) |
| Checkout flow | Standard full-page POST to `app.pos.store`, then redirect/reload; receipt PDF generated server-side by Snappy/wkhtmltopdf (blocking process, Linux binary bundled) | Full page reload after every sale; receipt latency and Windows portability risk; no queued/background receipt |
| Styling & mobile layout | `table { width: 990px !important; }` below 992px forces horizontal scroll; viewport `initial-scale=0.7, maximum-scale=0.7, user-scalable=no` shrinks UI and blocks zoom; `col-lg-7/col-lg-5` stacks awkwardly on phones; modal-heavy Bootstrap 4 UI | Poor thumb reach, tiny tap targets, horizontal scrolling, accessibility problems |
| Legacy frontend stack | CoreUI 3 / Bootstrap 4 / jQuery 3.7 with inline scripts across 163 Blade views; jQuery loaded from CDN separate from npm; chart config uses jQuery + `Chart` global mismatched with npm Chart.js 4; Mix artifacts/Mix dependency still present; many CDN assets | Hard to optimize, offline-fragile, brittle under dependency upgrades |
| Offline / PWA | No web app manifest, service worker, IndexedDB, or background sync; no POS JSON API/token auth; only `/api/user` token-guarded endpoint with no token issuance package | POS unusable without connectivity; no offline catalog/cart/sale queue |
| Dashboard / reports | Loads all completed sales + details into PHP to sum costs; MySQL-specific `DATE_FORMAT` raw SQL; dashboard charts use extra AJAX endpoints; reported bug in `currentTopProducts` | Slow dashboard on large history; blocks portability to SQLite tests |
| Asset/build pipeline | Vite 4 + old `laravel-vite-plugin` 0.7; mixed Vite and legacy Mix artifacts; no bundling of jQuery/DataTables/maskMoney; dashboard CDN Chart.js 3.9.1 vs npm 4.4.7 | Slower builds/first load; cache-busting and dependency security harder |
| Settings/cache | `settings()` cached for 24 minutes; product/category queries uncached; `Settings` eager-loads currency | Repeated DB/cache work on POS requests |

---

## 6. Architecture Decision Matrix

| Criterion | Path A — In-Place Upgrade | Path B — Hybrid Tool Upgrade | Path C — Reverse-Engineer & Clean Rewrite |
|---|---|---|---|
| What changes | Keep Laravel + Blade/Livewire architecture. Upgrade PHP, Laravel 13, Composer packages, Vite, JS/CSS (and therefore Bootstrap/CoreUI markup) in place. | Keep working backend, DB schema, modules, and admin screens; upgrade backend in slices; extract shared POS domain logic + thin JSON API; replace POS cart/checkout with reactive frontend (Inertia v3 + Vue/React or Livewire 4 islands; optionally offline-first PWA with IndexedDB/Service Worker). | New sibling branch/folder with a modern stack (e.g., Laravel 13 API + Vue/React PWA). Document every business rule/table/edge case in `BUSINESS_RULES_SPEC.md`; port schema/core math; parity tests against legacy app. Do not delete legacy app. |
| Estimated effort | Medium–High: 5–10 dev days (package majors + CSS/markup fallout + environment setup + baseline tests) | High: 10–20 dev days (backend upgrades + domain extraction + API + POS UI + PWA optionally; secondary screens can stay Blade) | Very High: 4–8 weeks (full spec, schema/data migration, parity suite, all screens, deploy cutover) |
| Risk | **High** — Laravel 10→13, Livewire 3→4, Bootstrap 4→5/CoreUI 3→5, jQuery 4, DataTables/select2/maskMoney/Dropzone breakage all land together; behavior must be locked first. | **Medium–High** — backend majors still need testing, but UI migration is incremental and only one screen at a time; offline sync adds complexity if included. Domain math is duplicated today, so extraction needs strong characterization tests. | **High** — subtle existing math/bugs and module behaviors are easy to miss; dual maintenance and data migration risk; longest time to value. |
| Performance gain | Low–Medium: newer runtime/build, but Livewire round trips, server session cart, full-page POST/reload, and mobile layout bottlenecks remain unless separately fixed. | **High**: client-side cart math, reactive UI, fewer round trips, API caching/indexes, offline/PWA capability, self-hosted assets. | **High**: clean architecture and UI, but gains arrive late and only after full parity. |
| UX gain (mobile POS) | Low–Medium | **High** (especially with thumb-zone layout + PWA) | High eventually |
| Backend preservation | High (in place) | High (Laravel/DB/entities remain; math is centralized carefully) | Low (new code must re-prove parity) |
| Maintenance / modern stack | Medium (removes EOL packages but keeps Livewire/jQuery UI) | **High** (modern frontend for POS, legacy admin can be modernized later) | High after completion |
| Recommendation | Fallback only: valid if the goal is strictly dependency hygiene and Livewire UI is acceptable. | **Recommended** — backend is small and structurally workable (13 Livewire components, 26 migrations, maintained packages), while the real constraints are UI latency, mobile layout, and offline gaps. | Only if the team wants to retire Livewire/modules and accept a long parity project. Not justified yet. |

### Why Path B is the recommended option

1. The backend is compact and mostly conventional Laravel: models/entities, migrations, controllers, and module routes are straightforward and all direct packages have Laravel 13-compatible releases (except the old wkhtmltopdf binary, which needs a Windows-compatible runtime decision).
2. The main user-facing problems are in the POS presentation layer: server round trips per action, legacy jQuery/Bootstrap 4/CoreUI 3, forced 990px tables, disabled zoom, no offline support, and duplicated cart math between `ProductCart` and `Checkout`.
3. A full rewrite would put current financial behavior at risk without first extracting rules; Path B keeps the database, entities, and admin modules while allowing the POS screen to move to a fast reactive/PWA client backed by explicit JSON endpoints.
4. Before any UI migration, Phase 2 characterization tests should lock current math/stock/receipt behavior. If Path B is chosen, Slice B should first extract the pricing/tax/discount/checkout rules from the two Livewire components and `PosController` into one domain service used by both the existing screens and the new API, preserving the exact current behavior (including quirks listed above).

---

## 7. Open Decisions / Phase 2 Blockers Before Coding

1. **Missing invariants in current code:** True multi-unit conversion (`pc`, `pack`, `case`, decimal `kg`) and hold/void/cancel order flows do **not** exist in this checkout. The requested invariant says these must stay identical; Phase 2 can only lock what exists. Please decide whether:
   - (a) lock current behavior only (unit labels + integer quantities; no hold/void), or
   - (b) treat unit conversion/decimal kg and hold/void as new feature scope to be added after the upgrade with explicit spec.
2. **Environment prerequisites for Phase 2 (not yet changed):**
   - Enable `pdo_mysql` (and/or `pdo_sqlite` + `sqlite3`) in `php.ini`; enable `gd`, `zip`, `fileinfo`, `intl` for full app/media/export tests. (DLLs are already present in the PHP `ext` folder.)
   - Decide test DB: isolated MySQL schema/server (needed for MySQL-specific dashboard queries) or SQLite in-memory with portable-query work.
   - Provide/approve `.env.testing` (or test env vars) with `APP_KEY`, `APP_ENV=testing`, array cache/session, and test DB settings. Never point tests at a production/local business DB.
   - Windows PDF receipt support: choose a Windows `wkhtmltopdf` binary path or defer PDF tests; current bundled binary is Linux `.deb`.
3. **Target PHP:** Laravel 13 requires PHP ^8.3; installed PHP is 8.6.0. Official docs currently list 8.3–8.5. Decide whether to verify 8.6 or install PHP 8.5.x side-by-side for the upgrade.
4. **Phase 2 baseline tests to write:** PHPUnit characterization tests for:
   - Product creation/lookup with unit label, wholesale threshold/price, integer quantity, costs/prices in cents.
   - Cart subtotal with mixed items, line discounts (fixed/percentage), global percentage discount, fractional/rounding cases (money 2 decimals).
   - Product tax type exclusive/inclusive/none and global tax ON vs OFF, with the observed rounding behavior.
   - Full POS checkout: cash/GCash/Store Credit, paid >= total validation behavior, exact change calculation, payment status (`Unpaid`/`Partial`/`Paid`), stock deduction, sale/reference creation, receipt view rendering.
   - Regular sale status transitions/stock changes, sale return, purchase, purchase return, adjustment, and (documented as not implemented) hold/void/cancel.
   - Livewire/Playwright smoke tests once the app boots locally with isolated test DB.

---

## 8. Decision Gate

**STOP — Phase 1 complete.** No application code or dependency manifests were changed. Please approve one path:

- **Path A** — In-Place Upgrade
- **Path B** — Hybrid Tool Upgrade (recommended)
- **Path C** — Reverse-Engineer & Clean Rewrite

Also answer the two scope questions above (unit conversion/decimal kg and hold/void) so Phase 2 baseline tests match your intended rules.
