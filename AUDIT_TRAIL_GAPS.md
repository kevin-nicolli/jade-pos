# Audit Trail, Data Propagation, and Ledger Consistency Audit

**Project:** `jade-pos`  
**Phase:** 1 — read-only audit (no code, migration, or view changes made)  
**Date:** 2026-12-21  
**Scope:** mutations that can fail to propagate to Stock, Cash/Drawer, Utang/Credit, Dashboard, Reports, Charts, CSV/PDF, or AI summaries.

**Notes on scope and conventions**
- Line references below are from the current worktree.
- POS offline idempotency (`sales.client_uuid` unique index) and multi-unit math were treated as guardrails: this report does not recommend changing them.
- “Audit log” means a persisted record with actor, timestamp, reason, and before/after values. `created_by` / `updated_by` alone is not a full audit log.
- `sale_audits` exists, but it is only populated by `SaleCheckoutService::audit()` (`app/Services/Pos/SaleCheckoutService.php:76-92`). Only three call sites exist:
  - Hold: `Modules/Sale/Http/Controllers/PosController.php:244`
  - Resume: `Modules/Sale/Http/Controllers/PosController.php:393`
  - Void: `Modules/Sale/Http/Controllers/PosController.php:475`

**Continuation check (read-only, after the performance pass):**
- No code was changed for this audit. A separate performance pass changed some line numbers; references below are refreshed to the current worktree.
- The performance changes do not fix the gaps below. New database indexes, lighter DataTables loading, and cached POS settings do not change audit or reconciliation behavior.
- The `settings` cache is now cleared by a `Setting` model saved/deleted observer (`Modules/Setting/Entities/Setting.php:57-62`) in addition to the clears in `SettingController`. Analytics, AI, and POS sync caches are still not invalidated by business mutations.

---

## 1. Propagation Matrix

Legend: **OK** = handled atomically/consistently; **GAP** = bug or missing link documented below; **N/A** = not applicable.

| Action | Stock | Cash / Drawer | Utang | Dashboard / Reports | Cache Clear | Audit Log | Status |
|---|---|---|---|---|---|---|---|
| **Sales — Create (web)** `SaleController::store` | OK — `DB::transaction`, `deductStockForDetails` (`SaleController.php:31-66`) | Partial — sale payments created directly (`SaleController.php:71`); no cash drawer/Z-reading table exists | Partial — only `sales.due_amount` / `sale_payments`; no customer credit ledger | OK after write, subject to analytics cache TTL | GAP — no analytics cache invalidation | GAP — no `sale_audits` or activity log on create | **GAP** |
| **Sales — Create (POS)** `PosController::store` | OK — transaction + stock ledger (`PosController.php:119-188`) | Partial — `SalePayment::create` inside transaction; no drawer ledger | Partial — same as web | OK, subject to cache | GAP | GAP — only hold/resume/void audit rows | **GAP** |
| **Sales — Edit** `SaleController::update` | GAP — restores then re-deducts stock, but no row lock and no guard for Void/Completed/returned sales (`SaleController.php:117-165`) | GAP — `paid_amount`/`due_amount` recomputed, but existing `sale_payments` are not updated/deleted (`SaleController.php:136-160`) | GAP — payment rows and due amount can diverge | GAP — historical COGS/returns can become inconsistent | GAP | GAP — no audit row, no before/after | **GAP (Critical)** |
| **Sales — Delete / Soft-delete** `SaleController::destroy` | GAP — restores stock even if sale has returns; no `lockForUpdate` (`SaleController.php:95-110`) | Partial — deletes `sale_payments` (`SaleController.php:108`) | Partial — soft-deletes sale and payments | GAP — returns stay linked to deleted sale; cashSummary join does not filter `sales.deleted_at` | GAP | GAP — no audit row | **GAP (Critical)** |
| **Hold / Void (POS)** `PosController::hold`, `resume`, `void` | OK — void restores stock inside transaction with row lock (`PosController.php:435-465`) | Partial — void deletes sale payments and zeroes paid/due/change (`PosController.php:454-474`); no drawer entry | Partial — reverses sale balances; no customer credit ledger | OK, subject to cache | GAP | Partial — `sale_audits` records hold/resume/void with reason and before/after JSON (`SaleCheckoutService.php:76-92`, `PosController.php:475`) | **GAP (Medium)** |
| **Sales Returns — Create** `SalesReturnController::store` | Partial — restocks only resellable + `restock=true`; transaction used, but no quantity cap (`SalesReturnController.php:31-92, 234-269`) | GAP — creates `SaleReturnPayment` directly on create (`SalesReturnController.php:83-91`), but updates/deletes do not sync payment rows | Not linked to customer credit ledger | GAP — can return more than sold; inflates stock and net COGS | GAP | GAP — only `created_by`; no `sale_audits` | **GAP (Critical)** |
| **Sales Returns — Edit / Delete** `SalesReturnController::update`, `destroy` | Partial — reverses old restock, then re-applies (`SalesReturnController.php:137-177`), no row lock | GAP — `sale_return_payments` are not updated/deleted when return totals change or return is deleted (`SalesReturnController.php:123-190, 104-121`) | GAP | GAP — soft-deleted `sale_return_payments` not filtered in cashSummary (`AnalyticsService.php:967-971`) | GAP | GAP — no audit row; only `updated_by` | **GAP (Critical)** |
| **Purchases — Create** `PurchaseController::store` | OK — transaction + stock ledger | Partial — `PurchasePayment` created directly in controller; no drawer ledger | N/A | OK after write, subject to cache | GAP | GAP — only `created_by`; no audit | **GAP (Medium)** |
| **Purchases — Edit / Delete** `PurchaseController::update`, `destroy` | OK — reverses/reapplies via stock service; delete blocks negative stock (`PurchaseController.php:161-260`) | GAP — payment rows not recalculated on update; purchase payments not filtered by `deleted_at` in cashSummary (`AnalyticsService.php:965-966`) | N/A | GAP — soft-deleted supplier payments still count as cash-out; Shipped purchases excluded from analytics | GAP | GAP — no audit row | **GAP (High)** |
| **Purchase Returns — Create / Edit / Delete** `PurchasesReturnController` | Partial — stock changes on `Shipped` or `Completed` (`PurchasesReturnController.php:91, 172, 218`), but analytics counts only `Completed` (`AnalyticsService.php:865-867, 1119`) | GAP — `purchase_return_payments` not filtered by `deleted_at` (`AnalyticsService.php:965`) | N/A | GAP — Shipped purchase returns reduce stock but not net purchases/COGS; soft-deleted payments count | GAP | GAP — no audit row; only `created_by`/`updated_by` | **GAP (High)** |
| **Expenses & Cash-Outs** `ExpenseController` | N/A | Partial — expenses feed `cashSummary` as cash-out (`AnalyticsService.php:973-975`), but no cash drawer ledger or drawer count | N/A | OK after write, subject to cache | GAP | GAP — only `created_by`/`updated_by`; no reason/before/after audit | **GAP (Medium)** |
| **Customer Utang Payments** `SalePaymentsController` + `PaymentLedgerService` | N/A | Partial — payment rows feed cashSummary; no cash drawer ledger | GAP — no `customers.credit_balance` or `customer_payments` ledger; open credit is only `SUM(sales.due_amount)` for the selected date range (`AnalyticsService.php:533-550`) | GAP — payment mix groups whole sale total by one `payment_method` (`AnalyticsService.php:484-515`), not split payments; open credit is range-bound | GAP | GAP — payment update/delete has no audit row; only parent `updated_by` | **GAP (High)** |
| **Stock Adjustments** `AdjustmentController` | OK — transaction + stock ledger on create/update/delete; blocks over-subtraction (`AdjustmentController.php:35-145, 213`) | N/A | N/A | Partial — adjustment counts used in exceptions; no value/cost impact shown | GAP | GAP — only `created_by`/`updated_by`; no reason/before/after audit | **GAP (Medium)** |
| **Product Cost / Unit Edits** `ProductController::update` (+ StockService observer) | GAP — `product_quantity` update is not transactional/locked; movement is recorded by model observer from `getOriginal()` (`ProductController.php:75-100`, `StockService.php:19-59`); concurrent sales can overwrite stock and desync ledger | N/A | N/A | GAP — `inventoryUnitCosts` mixes ledger value including sales outflows and only `Completed` purchases (`AnalyticsService.php:1206-1280`) | GAP | GAP — product cost/quantity change has no before/after audit | **GAP (Critical)** |
| **Quotations** `QuotationController` | N/A — does not affect stock | N/A | N/A | N/A — not in financial reports | N/A | GAP — no audit row for create/update/delete | **GAP (Medium)** |
| **Offline Sync** `SyncSalesController` | OK — transaction + stock ledger; `client_uuid` pre-check and unique DB index (`SyncSalesController.php:38-50`, migration `2026_12_18_000004...:16`) | Partial — same payment/drawer gaps as POS sales | Partial — same utang gaps | OK after write, subject to cache | GAP — `SyncCacheService` cache is never invalidated (`SyncCacheService.php:13-62`) | GAP — no audit row; duplicate pre-check includes soft-deleted sales (`withTrashed`) and returns 200 | **GAP (Medium)** |

---

## 2. Confirmed Bugs Ranked by Severity

### Critical — money or stock mismatch

#### C1. Editing a sale leaves `sale_payments` stale and can overwrite a completed/void/returned sale
- **Files:** `Modules/Sale/Http/Controllers/SaleController.php:117-165`
- **Tables:** `sales`, `sale_details`, `sale_payments`, `sale_returns`, `sale_return_details`, `stock_movements`
- **Evidence:**
  - `update()` recomputes `paid_amount`, `due_amount`, `total_amount`, `change_amount` (`SaleController.php:136-156`), then deletes/recreates sale details and restocks/re-deducts (`SaleController.php:127-160`).
  - It never loads, updates, or deletes `sale_payments`. Only `SalePaymentsController` calls `PaymentLedgerService` (`Modules/Sale/Http/Controllers/SalePaymentsController.php:38, 69, 91`).
  - There is no `lockForUpdate()` on the sale, no status check (Completed/Void), and no `saleHasReturns()` check (compare void guard at `PosController.php:443-447`).
  - No audit row is written (`sale_audits` is only written by `SaleCheckoutService::audit`, `app/Services/Pos/SaleCheckoutService.php:76-92`).
- **Impact:** `sales.paid_amount` can differ from `SUM(sale_payments.amount)`. Cash summary, payment mix, and receipts disagree. Editing a sale with returns orphans `sale_return_details.sale_detail_id` and can double-count stock movement. Deleting a sale with returns restores full sale stock even though the return already restocked it (`SaleController.php:95-110`).
- **Suggested fix direction (after approval):** lock sale row, block edits on Void and sales with returns, block deletes with returns, reconcile payments inside the same transaction, and write an audit row with before/after snapshot.

#### C2. Cash summary counts soft-deleted supplier / return payments and does not guard parent sale deletion
- **File:** `app/Services/Analytics/AnalyticsService.php:953-1010`
- **Tables:** `sale_payments`, `sales`, `purchase_payments`, `purchase_return_payments`, `sale_return_payments`, `sale_returns`, `expenses`
- **Evidence (query snippets):**
  ```php
  // AnalyticsService.php:960-964
  $salePaymentQuery = DB::table('sale_payments')
      ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
      ->whereNull('sale_payments.deleted_at')
      ->whereBetween('sale_payments.date', $dateRange);

  // AnalyticsService.php:965-966
  $purchaseReturnPayments = ... DB::table('purchase_return_payments')
      ->whereBetween('date', $dateRange)->sum('amount');
  $purchasePayments = ... DB::table('purchase_payments')
      ->whereBetween('date', $dateRange)->sum('amount');

  // AnalyticsService.php:967-971
  $saleReturnPaymentQuery = DB::table('sale_return_payments')
      ->join('sale_returns', ...)
      ->whereNull('sale_returns.deleted_at')
      ->whereBetween('sale_return_payments.date', $dateRange);
  ```
- **Impact:** Soft-deleted `purchase_payments`, `purchase_return_payments`, and `sale_return_payments` still count in `cash_in` / `cash_out`. A soft-deleted sale whose payments were not separately deleted still counts. Dashboard cash chart (`DashboardController.php:160-179`) and reports/AI cash summaries are wrong.
- **Fix:** add `whereNull('<table>.deleted_at')` to all payment queries and `whereNull('sales.deleted_at')` to the sale-payment join. Add a shared payment-ledger query helper so every report uses the same filters.

#### C3. Sales returns have no quantity cap against the sold quantity
- **File:** `Modules/SalesReturn/Http/Controllers/SalesReturnController.php:31-92, 234-300`
- **Tables:** `sale_returns`, `sale_return_details`, `sale_details`, `sales`, `stock_movements`
- **Evidence:**
  - `createDetails()` reads all `sale_details` for the sale (`SalesReturnController.php:234-240`) and links a line using product/unit (`linkedSaleDetail`, lines 271-300), but never sums prior return quantities and never compares the requested quantity with the sold base quantity.
  - `linkedSaleDetail()` falls back to `$candidates->first()` (`SalesReturnController.php:298`), so two different lines of the same product/unit can point to the same original detail.
  - Net COGS SQL subtracts returned quantities without a cap (`AnalyticsService.php:1157-1160`); negative net quantities flow into COGS and inventory valuation.
- **Impact:** A return can exceed the sold quantity, creating free stock, overstating cash refunds, and producing negative COGS / wrong gross profit.
- **Fix:** validate at request and service layer per `sale_detail_id` in base units, subtract previous non-deleted return quantities, and reject returns without a valid `sale_id` when linked to a sale.

#### C4. Product quantity edits can race with sales and break `products.product_quantity = SUM(stock_movements.base_quantity_delta)`
- **Files:** `Modules/Product/Http/Controllers/ProductController.php:75-100`, `app/Services/Pos/StockService.php:19-59, 66-140`
- **Tables:** `products`, `stock_movements`
- **Evidence:**
  - `ProductController::update()` calls `$product->update([... 'product_quantity' => $request->product_quantity ...])` without `DB::transaction()` or `lockForUpdate()` (`ProductController.php:75-95`).
  - `StockService::recordProductSave()` computes the movement delta from the model’s `getOriginal('product_quantity')` and `product_quantity` (`StockService.php:43-52`). If a sale deducts stock between the model load/update, the final DB quantity and recorded delta can diverge.
  - `StockService::applyDeltas()` silently skips missing products:
    ```php
    $product = $products->get($productId);
    if (!$product) {
        continue; // StockService.php:99-101
    }
    ```
    A detail line can therefore commit without a movement or stock change if a product is deleted/unavailable during the transaction.
- **Impact:** Existing stock-ledger tests pass for serial flows, but concurrent edit/sale or a missing product during stock application causes stock drift and historical COGS drift.
- **Fix:** lock product rows inside the update transaction and compute the delta from the locked current value; throw when any non-zero delta references a missing product.

#### C5. No cash drawer ledger or Z-reading exists; “Expected Z-Reading Cash” cannot reconcile
- **Evidence:** No `cash_movements`, `z_readings`, `cash_drawers`, or equivalent table/model/controller exists in `app/`, `Modules/`, or `database/migrations/` (search returned no matches).
- **Closest implementation:** `AnalyticsService::cashSummary()` (`AnalyticsService.php:953-1010`) treats every `sale_payments` amount (including GCash/Maya/card methods) as `cash_in`, and every supplier payment, sale return payment, and expense as `cash_out`. It doesn’t know the payment method of each row. `paymentMix()` groups by `sales.payment_method` (`AnalyticsService.php:479-555`), not by individual `sale_payments`.
- **Impact:** The requested formula `Opening + Cash Sales + Cash Utang Payments - Cash Refunds - Drawer Expenses - Drawer Purchases` has no data source. A cash-only Z-reading cannot be computed or audited. Split payments are misclassified in payment mix.
- **Fix:** add an append-only cash ledger and drawer sessions/Z-reading table; make cash summary filter by actual payment method and drawer session; link sale/purchase/return/expense payments to drawer movements.

#### C6. Payment child rows diverge from parent totals on edit for sales, returns, and purchases
- **Files:**
  - `Modules/Sale/Http/Controllers/SaleController.php:117-165`
  - `Modules/SalesReturn/Http/Controllers/SalesReturnController.php:123-190`
  - `Modules/Purchase/Http/Controllers/PurchaseController.php:161-232`
  - `Modules/PurchasesReturn/Http/Controllers/PurchasesReturnController.php:157-230`
- **Tables:** `sale_payments`, `sale_return_payments`, `purchase_payments`, `purchase_return_payments`
- **Evidence:** Each `update()` recalculates `paid_amount`, `due_amount`, and `payment_status` from request values, but none updates or deletes existing payment rows. Edits to `paid_amount` or `payment_method` leave the original payment ledger untouched. `PurchaseController::update` and `PurchasesReturnController::update` have the same pattern.
- **Impact:** `paid_amount != SUM(payments.amount)`, cash summary uses the old payment amounts, and void/delete reversal logic reverses stale payment rows.
- **Fix:** centralize parent-payment reconciliation in one service, run it inside the same transaction, and add a DB invariant check/test.

---

### High — wrong report / profit / cash

#### H1. Shipped purchase returns reduce stock but are excluded from analytics; Shipped purchases behave the same way
- **Files:** `Modules/PurchasesReturn/Http/Controllers/PurchasesReturnController.php:91, 172, 218`, `app/Services/Analytics/AnalyticsService.php:218-236, 864-867, 1118-1122, 1228-1236`
- **Tables:** `purchases`, `purchase_returns`, `purchase_details`, `purchase_return_details`, `stock_movements`
- **Evidence:**
  - Stock is applied for `Shipped` or `Completed` purchase returns (`PurchasesReturnController.php:91`), but analytics filters `purchase_returns` and `purchases` with `->where('status', 'Completed')` (`AnalyticsService.php:225-234, 1119-1121`).
  - `inventoryUnitCosts` also includes only `purchases.status = 'Completed'` (`AnalyticsService.php:1228-1231`).
- **Impact:** Stock decreases on a Shipped return while net purchases, COGS, and gross profit do not. Inventory value and profit can be overstated.
- **Fix:** define one status policy (for example: stock-moving statuses = Shipped/Completed everywhere) and apply it consistently in stock, cash, and analytics queries.

#### H2. Analytics cache has no invalidation after any mutation (5 min), and AI summaries cache for 30 min
- **Files:**
  - `app/Services/Analytics/AnalyticsService.php:28, 135, 1477`
  - `app/Services/Analytics/BusinessInsightsService.php:45-91, 148-166`
  - `app/Services/Analytics/AnalyticsAskService.php:39-75, 105-123`
  - `app/Services/Pos/SyncCacheService.php:13-62`
- **Cache keys:**
  - `analytics:<key>:<sha1>` from `AnalyticsService::remember()` (`AnalyticsService.php:1466-1478`, TTL 5 minutes from `CACHE_MINUTES = 5` at line 28). Keys observed: `kpis`, `timeseries`, `breakdown_<category|units|channel>`, `payments`, `peak`, `top_products`, `slow_products`, `exceptions`, `cash_summary`.
  - `analytics:insights:<sha1>` (`BusinessInsightsService.php:155-166`, TTL `config('ai.insights.cache_minutes', 30)`).
  - `analytics:ask:<sha1>` (`AnalyticsAskService.php:112-123`, TTL 30 minutes).
  - `pos.catalog.products`, `pos.catalog.units`, `pos.settings`, `pos.customers` (`SyncCacheService.php:13-62`, TTL 300 seconds).
- **Evidence:** There are no model observers/listeners that call `Cache::forget()` for any of these keys. `SyncCacheService::warm()` uses `Cache::remember()` but does not clear on product/customer/unit/setting changes.
- **Impact:** Dashboard, Reports, Charts, and AI Insights can show old totals for up to 5 minutes (analytics) or 30 minutes (AI) after a sale, void, return, payment, purchase, expense, or product edit. `SyncCacheService` entries are never refreshed or cleared.
- **Fix:** add invalidation on relevant model events (created/updated/deleted/restored) or use versioned cache keys per mutation timestamp; include `Sale`, `SaleReturn`, `Purchase`, `PurchaseReturn`, `Expense`, `Payment`, `StockMovement`, `Product`, `Setting`, `Unit`, `Customer`.

#### H3. Utang/open-credit reporting has no customer credit ledger and misclassifies split payments
- **Files:** `app/Services/Analytics/AnalyticsService.php:479-555`, `Modules/People/Http/Controllers/CustomersController.php`, `app/Http/Resources/CustomerResource.php:32`
- **Tables:** `sales`, `sale_payments`, `customers`
- **Evidence:**
  - No `customer_payments`, `credit_balance` column, or customer ledger table exists (search returned no matches; `Customers` only has `credit_terms_days`).
  - `paymentMix()` sums `sales.total_amount` grouped by `sales.payment_method` (`AnalyticsService.php:484-496`), not `sale_payments` rows. A split cash+GCash+Utang sale is counted entirely under one bucket.
  - `open_credit_balance` is `SUM(sales.due_amount)` where `sales.status = 'Completed'` and `sales.date` is inside the selected range (`AnalyticsService.php:533-550`).
  - `customers` has no stored credit balance to reconcile against `SUM(credit_sales) - SUM(credit_payments)`.
- **Impact:** Payment mix does not match actual collected cash/payments. Open credit is range-bound (older unpaid sales disappear from a 30-day report) and cannot be reconciled to a customer statement.
- **Fix:** derive payment mix from `sale_payments` with method filter; add a customer credit ledger (or explicit invariant query over all sales/payments) and show total outstanding balance independent of report range.

#### H4. `inventoryUnitCosts` mixes sales outflows and incomplete purchase history
- **File:** `app/Services/Analytics/AnalyticsService.php:1206-1280`
- **Tables:** `stock_movements`, `products`, `purchase_details`, `purchases`
- **Evidence:**
  ```php
  $ledger = DB::table('stock_movements')
      ->whereIn('product_id', $ids)
      ->groupBy('product_id')
      ->selectRaw('product_id, SUM(base_quantity_delta) as quantity, SUM(base_quantity_delta * COALESCE(unit_cost, 0)) as value');
  ```
  This includes negative sale/return/adjustment movements, so average cost changes after sales. The fallback purchase query only includes `purchases.status = 'Completed'` (`AnalyticsService.php:1228-1231`) and ignores purchase returns.
- **Impact:** Inventory valuation, slow-product cost, and low-stock value can differ from actual purchase cost basis and from net purchases.
- **Fix:** separate quantity ledger from valuation ledger; use remaining inventory layers or weighted-average purchase cost net of `Completed` purchase returns; exclude sale outflows from cost-basis value.

#### H5. Sale/purchase updates do not lock the parent row; status and returns are not guarded
- **Files:** `Modules/Sale/Http/Controllers/SaleController.php:95-165`, `Modules/SalesReturn/Http/Controllers/SalesReturnController.php:123-190`, `Modules/Purchase/Http/Controllers/PurchaseController.php:161-232`
- **Evidence:** `lockForUpdate()` appears only in `PaymentLedgerService.php`, `StockLockService.php`, `PosController.php:278,435`. Web update/delete controllers do not lock parent rows. `SaleController::update` allows editing `Void` sales and sales with returns; `SaleController::destroy` has no return guard.
- **Impact:** Concurrent edits or a double form submit can interleave stock restores/deductions and lose payment/stock deltas.
- **Fix:** lock the parent record in every update/delete transaction and enforce status transitions centrally.

#### H6. Profit fallback and migration-time backfill use non-historical cost
- **Files:** `database/migrations/2026_12_21_000040_add_cost_snapshots_and_return_links.php:105-125, 127-160`, `app/Services/Analytics/AnalyticsService.php:1123-1134, 1180-1182, 1238-1245`
- **Evidence:**
  - The migration backfill updates `sale_details.unit_cost` from the **current** `products.product_cost` at migration time (`migration ...:105-125`), not the cost at the original sale date.
  - Analytics uses `COALESCE(sale_details.unit_cost, products.product_cost, 0)` and `COALESCE(sale_return_details.unit_cost, linked_sale_details.unit_cost, return_products.product_cost, 0)` (`AnalyticsService.php:1130, 1180, 420, 441, 684`).
- **Impact:** Post-migration sales use snapshotted costs (good), but historical sale rows backfilled during migration, and any null snapshot row, will move with current product cost. Historical gross profit is not reproducible.
- **Fix:** document/backfill limitation, forbid null snapshots for new rows, and stop falling back to `products.product_cost` in profit queries once backfill is accepted (or store an explicit migration baseline).

---

### Medium — missing audit trail / UX / consistency

#### M1. Only hold/resume/void sales have audit records; all other mutations lack actor/reason/before-after history
- **File:** `app/Services/Pos/SaleCheckoutService.php:76-92` (`SaleAudit::create`), call sites `PosController.php:244, 393, 475`.
- **Evidence:** No `SaleAudit::create` or generic audit call exists for:
  - sale create/update/delete (`SaleController.php:31-165`),
  - sale return create/update/delete (`SalesReturnController.php:31-190`),
  - purchase create/update/delete (`PurchaseController.php:42-260`),
  - purchase return create/update/delete (`PurchasesReturnController.php:40-260`),
  - expense create/update/delete (`ExpenseController.php:34-110`),
  - adjustment create/update/delete (`AdjustmentController.php:35-145`),
  - product price/cost/quantity edits (`ProductController.php:75-150`),
  - payment create/update/delete (`SalePaymentsController.php:38-91`, `SaleReturnPaymentsController.php:38-91`, `PurchasePaymentsController.php:38-91`, `PurchaseReturnPaymentsController.php:38-91`),
  - quotation create/update/delete (`QuotationController.php:39-185`).
- **Evidence of permission checks:** Controllers call `abort_if(Gate::denies(...), 403)` in `show/edit/destroy` and some `store`, but not every route-level mutation (for example `SaleController::store` begins without a gate check; check `StoreSaleRequest::authorize`). Most only persist `created_by`/`updated_by`; reason and before/after are absent.
- **Impact:** A price override, manual adjustment, return condition change, or payment deletion cannot be traced to a user and reason. Discount/price overrides in POS are not written to `sale_audits` or `sale_details` audit fields.

#### M2. `deleted_at` filter gaps outside cash summary
- **Evidence:**
  - `AnalyticsService::cashSummary` missing filters documented in C2.
  - `SaleReturnController::destroy` soft-deletes return; `SaleReturnPayment` rows are only deleted? Verify: `SaleReturnController.php:104-121` deletes return and maybe payments; even if deleted, `sale_return_payments.deleted_at` has no filter in cash summary.
  - `PurchaseController`/`PurchasesReturnController` payment queries lack `whereNull('deleted_at')` (`AnalyticsService.php:965-966`).
  - Most analytics sale queries correctly filter `sales.deleted_at`, `sale_returns.deleted_at`, `purchases.deleted_at`, `expenses.deleted_at`; the payment tables are the gap.
- **Impact:** Cash summary mismatch after soft-deleting supplier/return payments. Low-stock and product reports use `products.deleted_at` correctly (`AnalyticsService.php:740-741, 809-810`).

#### M3. `client_uuid` unique constraint exists only on `sales`; legacy duplicate-submission paths and reference generation are unprotected
- **Files:**
  - `database/migrations/2026_12_18_000004_add_api_token_and_client_uuid_to_sales.php:16` — `$table->uuid('client_uuid')->nullable()->unique()`
  - Reference generation: `Modules/Sale/Entities/Sale.php:128`, `Modules/SalesReturn/Entities/SaleReturn.php:32`, `Modules/Purchase/Entities/Purchase.php:27`, `Modules/PurchasesReturn/Entities/PurchaseReturn.php:27` all use `Model::max('id') + 1` without a unique index.
  - `SyncSalesController.php:38-50` uses `Sale::withTrashed()->where('client_uuid', ...)` and returns existing deleted sales as 200.
- **Impact:**
  - Offline sync replay is protected by the `sales.client_uuid` unique index (good), but a double-click on web/POS forms can create duplicate sales/purchases/returns with the same reference (no unique constraint; `max(id)+1` race).
  - Replaying a `client_uuid` after its sale was soft-deleted returns the deleted sale as if successful instead of surfacing the deletion/conflict.
  - Payment and return sync endpoints have no client idempotency key.
- **Fix:** add unique indexes on references (or use sequence/UUID), add request-level idempotency keys to web/POS submit buttons, and decide explicit behavior for `client_uuid` replay after soft delete.

#### M4. Timezone / day-boundary risks
- **Files:** `app/Services/Analytics/AnalyticsService.php:562-610` (`peakHours` groups by `sales.created_at` hour/weekday), `app/Http/Controllers/Api/Sync/SyncSalesController.php:200` (`now()->format('Y-m-d')` fallback), `app/Providers/AppServiceProvider.php` timezone setting.
- **Evidence:**
  - Most date filters use `whereBetween('date', [$start, $end])` on date-only columns, so the common `<= endDate` missing `23:59:59` bug is **not** present in `AnalyticsService`.
  - `peakHours` groups by `sales.created_at` using SQLite/MySQL/PgSQL hour/weekday functions. Existing rows keep their original timestamp timezone if the saved `timezone` setting changes.
  - `resolveRange` uses `CarbonImmutable::today()` in app timezone; `Sales` date can be user-entered in another timezone (offline POS sends local date), while `created_at` is written in app timezone.
- **Impact:** Changing timezone or syncing offline sales across midnight can shift peak-hour/weekday charts and date-range inclusion. Date-only reports are safe; timestamp charts need a defined business timezone.

#### M5. Quotations have no audit trail; quotations have no downstream propagation by design
- **File:** `Modules/Quotation/Http/Controllers/QuotationController.php:39-185`
- **Impact:** No stock/cash impact (expected), but edit/delete is not audited. If quotation-to-sale conversion exists anywhere else, it is not documented here.

#### M6. Transactions use `DB::transaction()` but many web mutations lack explicit parent locks
- Covered in H5. Stock service locks product rows (`StockLockService.php:22`), but parent sale/purchase/return/adjustment/expense updates do not lock parent rows; double-submit can race.

---

## 3. Additional Audit Trail & Cache Register

### Cache keys and invalidation status

| Cache key pattern | Location | TTL | Invalidated by model events? |
|---|---|---|---|
| `settings` | `app/Helpers/helpers.php:4-24` | 24 hours | Yes — `Setting` saved/deleted observer (`Modules/Setting/Entities/Setting.php:57-62`) and `SettingController` (`SettingController.php:89,103,127,140`). Raw SQL updates bypass it. |
| `analytics:kpis:<sha1>` | `AnalyticsService.php:133-165, 1477` | 5 min | No |
| `analytics:timeseries:<sha1>` | `AnalyticsService.php:168-340, 1477` | 5 min | No |
| `analytics:breakdown_category:<sha1>` / `breakdown_units` | `AnalyticsService.php:374-428` | 5 min | No |
| `analytics:breakdown_channel:<sha1>` | `AnalyticsService.php:429-476` | 5 min | No |
| `analytics:payments:<sha1>` | `AnalyticsService.php:479-555` | 5 min | No |
| `analytics:peak:<sha1>` | `AnalyticsService.php:562-665` | 5 min | No |
| `analytics:top_products:<sha1>` | `AnalyticsService.php:667-720` | 5 min | No |
| `analytics:slow_products:<sha1>` | `AnalyticsService.php:723-804` | 5 min | No |
| `analytics:exceptions:<sha1>` | `AnalyticsService.php:845-950` | 5 min | No |
| `analytics:cash_summary:<sha1>` | `AnalyticsService.php:953-1010` | 5 min | No |
| `analytics:insights:<sha1>` | `BusinessInsightsService.php:45-91, 155-166` | 30 min default | No |
| `analytics:ask:<sha1>` | `AnalyticsAskService.php:39-75, 112-123` | 30 min default | No |
| `pos.catalog.products` | `SyncCacheService.php:31-38` | 300 s | No |
| `pos.catalog.units` | `SyncCacheService.php:40-46` | 300 s | No |
| `pos.settings` | `SyncCacheService.php:48-54` | 300 s | No |
| `pos.customers` | `SyncCacheService.php:56-62` | 300 s | No |

**Observers/listeners found:** `StockService::recordProductSave()` is called from the `Product` model observer path to write `stock_movements` (`StockService.php:19-59`). No model events invalidate the analytics, AI, or POS catalog cache keys. `Setting` model saves/deletes and `SettingController` clear only the `settings` cache; they do not clear analytics/AI keys. The POS sync cache also keeps its own `pos.settings` copy.

### Reconciliation formula checks

| Required formula | Current SQL / behavior | Verdict |
|---|---|---|
| `products.product_quantity == SUM(stock_movements.base_quantity_delta)` | Normally maintained by `StockService::applyDeltas`, but product edits are unlocked/non-transactional and `applyDeltas` silently skips missing products (`StockService.php:99-101`, `ProductController.php:75-95`). | **GAP** — can drift under concurrency or missing product. |
| `Expected Z-Reading Cash = Opening + Cash Sales + Cash Utang Payments - Cash Refunds - Drawer Expenses - Drawer Purchases` | No drawer/Z-reading tables or cash ledger. `cashSummary` sums `sale_payments` (all methods), `purchase_payments`, `purchase_return_payments`, `sale_return_payments`, `expenses` (`AnalyticsService.php:953-1010`), with missing `deleted_at` filters on supplier/return payments. | **GAP (Critical)** |
| `customers.credit_balance == SUM(credit_sales) - SUM(credit_payments)` | No `customers.credit_balance`, `customer_payments`, or customer ledger. Open credit is range-bound `SUM(sales.due_amount)` (`AnalyticsService.php:533-550`). | **GAP (High)** |
| Gross profit uses snapshotted `unit_cost`; Net profit = Gross - Operating Expenses (no purchase double-count) | `AnalyticsService::periodTotals()` computes `revenue - cogs`; `net_profit = gross_profit - expenses`; purchases excluded from net profit (`AnalyticsService.php:1111-1155`). Snapshot columns exist and are populated for new rows (`SaleCheckoutService`, `SyncSalesController`). Migration backfill used migration-time `products.product_cost` (`migration 000040:105-125`); COALESCE fallback can still use current cost. | **Partial** — formula right; historical snapshot caveat. |
| `All == B2C + B2B` across Dashboard, Reports, Charts, AI, CSV/PDF | `applySaleChannel` filters sale queries; shared purchase/expense allocation uses `channelShareState` / `allocateSharedCents` (`AnalyticsService.php:1111-1155`); existing `tests/Feature/Invariants/ChannelPartitionInvariantTest.php:269-380` covers dashboard/reports/charts/AI ask. Report views do not have CSV/PDF exports; DataTables CSV buttons export unfiltered list rows (e.g. `Modules/Sale/DataTables/SalesDataTable.php:72`). | **Partial** — analytics invariant looks intact; no report CSV/PDF parity exists. |

---

## 4. Reconciliation Test Plan (to add after approval)

All tests should live under `tests/Feature/Invariants/` and use the existing RefreshDatabase style. Each test must assert both the business invariant and the exact ledger/report equality.

### A. Sales and payment ledger invariants
1. `test_sale_update_reconciles_sale_payments_and_cash_summary`
   - Create a completed sale with 2 payments (Cash + GCash).
   - Update the sale total and paid amount through `SaleController::update`.
   - Assert `sales.paid_amount == SUM(sale_payments.amount)`, `due_amount == total_amount - paid_amount`, and `cashSummary.components.sale_payments == SUM(filtered payments)`.
   - Assert a `sale_audits` row with `user_id`, before/after totals.
2. `test_completed_sale_with_returns_cannot_be_updated_or_deleted_without_reversal`
   - Create sale, create partial return.
   - Assert update/delete throws validation error; stock/movement totals unchanged.
3. `test_sale_destroy_soft_deletes_or_reverses_all_child_payments_and_excludes_from_cash_summary`
   - Delete a sale with payments; assert payments soft-deleted, cash summary excludes it, stock restored once.
4. `test_soft_deleted_supplier_and_return_payments_are_excluded_from_cash_summary`
   - Create purchase payment, purchase return payment, sale return payment; soft-delete them; assert `cash_in`, `cash_out`, `net_cash` exclude them (`whereNull(deleted_at)`).
5. `test_split_payments_are_bucketed_from_sale_payments_not_parent_method`
   - Create one sale with Cash + Utang split; assert `paymentMix` buckets actual payment rows and `open_credit_balance` equals remaining due.

### B. Returns and COGS invariants
6. `test_sale_return_quantity_cannot_exceed_sold_base_quantity_across_partial_returns`
   - Sale 2 base units; first return 1.5, second attempt 1.0 fails; assert stock movements total equals 1.5 returned, COGS nets exactly returned qty.
7. `test_return_update_changes_condition_and_restock_and_reconciles_payment_rows`
   - Create resellable return, edit to damaged/non-restock; assert stock reversal/reapply and `sale_return_payments` match new paid amount.
8. `test_shipped_and_completed_purchase_returns_are_treated_identically_in_stock_and_reports`
   - Create Shipped purchase return; assert stock delta equals Completed case and `net_purchases` / COGS / inventory value include it.
9. `test_inventory_unit_cost_uses_purchase_basis_not_sale_outflows`
   - Create opening stock + purchase + sale; assert average cost unchanged by sale outflow and excludes Shipped purchases consistently.

### C. Stock and product edit invariants
10. `test_concurrent_product_quantity_edit_with_sale_keeps_ledger_sum_equal_to_product_quantity`
    - Lock/simulate stale product model update during sale; assert `products.product_quantity == SUM(stock_movements.base_quantity_delta)` and no lost stock delta.
11. `test_stock_apply_rejects_missing_product_instead_of_silently_skipping`
    - Delete product between validation and stock apply (or call `applyDeltas` with a missing ID); assert exception/rollback and no partial movement.
12. `test_stock_ledger_reconciles_for_every_product_after_sale_purchase_return_adjustment_lifecycle`
    - Run create/update/delete sequences for all stock-moving modules; assert ledger sum equals `product_quantity` and no orphan `source_type/source_id` movements.

### D. Utang / credit and cash drawer invariants
13. `test_customer_outstanding_equals_sum_completed_due_minus_collections`
    - Create credit sale and later payment entries; assert customer balance equals `SUM(credit_sales) - SUM(credit_payments)` across all dates, and open credit is not lost when report range excludes the sale date.
14. `test_expected_z_reading_cash_formula_after_mixed_mutations`
    - Seed opening drawer cash, cash sale, credit sale + cash utang payment, cash refund, drawer expense, drawer purchase; assert `Opening + Cash Sales + Cash Utang Payments - Cash Refunds - Drawer Expenses - Drawer Purchases == expected_cash` and non-cash methods excluded.
15. `test_cash_summary_all_equals_b2c_plus_b2b_after_each_payment_type`
    - Parameterize all channel filters; assert exact cent equality for `all = b2c + b2b` on cashIn, cashOut, netCash, and payment mix.

### E. Audit trail, cache, and idempotency invariants
16. `test_every_mutation_writes_audit_row_with_actor_reason_timestamp_before_after`
    - Cover sale create/update/delete, return create/update/delete, purchase create/update/delete, expense create/update/delete, adjustment create/update/delete, product cost/quantity update, payment create/update/delete, quotation create/update/delete.
    - Assert `user_id`, `reason` (where applicable), timestamp, and before/after JSON fields exist.
17. `test_price_and_discount_override_records_actor_and_before_after`
    - POS/line discount or price override; assert audit row captures original and overridden price/discount.
18. `test_analytics_and_ai_cache_invalidated_on_sale_return_payment_purchase_expense_mutations`
    - Prime `AnalyticsService` methods and AI insights cache; mutate each module; assert cache keys are forgotten or values change immediately (no 5/30 min stale read).
19. `test_offline_sync_replay_after_soft_delete_has_explicit_conflict_behavior`
    - Sync sale with `client_uuid`, soft-delete it, replay same UUID; assert documented behavior (not a silent 200 success of deleted sale) and no duplicate payment/stock movement.
20. `test_reference_numbers_are_unique_under_parallel_creation`
    - Create two sales/purchases/returns concurrently; assert unique `reference` constraint prevents duplicates and non-sync forms cannot double-submit.

### F. Channel/export parity
21. `test_all_reports_charts_and_exports_obey_channel_partition`
    - Extend `ChannelPartitionInvariantTest` to cover payment mix, cash summary, exceptions, and any CSV/PDF report export; assert cent-level `All == B2C + B2B`.
22. `test_timezone_boundary_sale_and_peak_hour_reporting`
    - Freeze app timezone at `Asia/Manila` and UTC; create sale near midnight; assert date filtering, `peakHours`, and offline sync date assignment follow one documented business timezone.

---

**Stop condition:** This report is read-only. No code, migration, or view was modified as part of this audit. The separate performance pass does not address these findings. Wait for approval before making fixes.
