# Validation Adversarial Audit — `jade-pos`

**Status:** STEP 1 complete — awaiting approval before any code changes.
**Scope:** Form Requests, inline `$request->validate()`, controllers/models that write request data, frontend forms, drawers/bottom sheets, uploads, and POS/Dexie sync payloads.
**Method:** Read-only review of current working tree on `chore/system-upgrade`. No tests or builds were run for this audit.
**Severity:** Critical = data loss/security/financial integrity; High = accepts invalid or corrupting input; Medium = inconsistent validation/UX recovery; Low = hardening/consistency.

## 1. Summary

| Area | Confirmed findings | Important gaps that are **not in the schema yet** |
|---|---|---|
| Numeric & currency | Money fields accept negatives; server rejects comma pastes; hidden totals trusted; fractional rounding drift; adjustment quantity/type unchecked | No `min:1` price rule blocks freebies; free lines are already allowed |
| Barcodes & units | No barcode normalization/format check; duplicate check only on `products.product_code`; unit operator/value unvalidated; negative conversion possible | No unit alias barcode table/column exists |
| B2C/B2B & PH | Blank wholesale becomes ₱0 B2B; wholesale fields unvalidated; no PH phone normalization | No TIN column; no customer credit limit/utang schema |
| State & sync | Missing enum rules; completed purchases editable; DB type/length mismatches; upload validation gaps; sync payload gaps | No `shifts`/closed-shift module; no receipt upload endpoint |
| UX recovery | Route-open drawer errors hidden behind overlay; adjustment rows reset; async sync 422 only in Queue; POS double-submit paths | — |

**Already working and must be preserved**
- Decimal `kg` is allowed and fractional `pc/pack/case` is rejected in product validation and in `UnitConversionService::normalizeQuantity()` / POS sync (`SalesAndStockTest`, `SyncApiTest`).
- POS sync idempotency: existing `client_uuid` check before the transaction, plus the pre-existing uncommitted `QueryException` fallback, returns the existing sale. Keep this behavior unchanged.
- Admin currency inputs strip/format commas in the browser; POS checkout already strips commas for total/paid. The *server* still rejects comma-formatted raw requests everywhere else (see N2).
- Shared `<x-ui.input>`, `select`, `textarea`, and `combobox` use `old()` and render field errors; admin submit loading is guarded by `app.js` `initForms()`; steppers auto-select the step containing an error.

> **Pre-existing uncommitted POS work:** `resources/js/pos/*` is untracked, and `app/Http/Requests/SyncSaleRequest.php`, `app/Http/Controllers/Api/Sync/SyncSalesController.php`, and related sync/POS files already have uncommitted edits. STEP 1 made no changes. If STEP 2 includes these files, I will touch only validation-related lines and will not stage or commit the pre-existing work.

---

## 2. Findings

### A. Numeric & Currency

**N1 — Negative/zero money values accepted (High).**
`StoreSaleRequest`, `UpdateSaleRequest`, `StorePurchaseRequest`, `UpdatePurchaseRequest`, `StoreSaleReturnRequest`, `UpdateSaleReturnRequest`, `StorePurchaseReturnRequest`, `UpdatePurchaseReturnRequest`, `StoreQuotationRequest`, and `UpdateQuotationRequest` declare `shipping_amount`, `total_amount`, and `paid_amount` as only `required|numeric` (lines ~18–20). Negative or zero values pass where they should not, including negative shipping/paid totals. Other money fields have the same gap: product prices/cost, expense `amount`, product-cart overrides, and payment `amount` fields. The same pattern exists in inline payment validation.
*Fix:* Use `numeric|min:0` for totals/shipping/prices; require `gt:0` for payment amounts and unit conversion values; validate sale paid amount against policy separately (see C4). Normalize currency strings first (N2).

**N2 — Comma-formatted/currency-prefixed pastes rejected server-side (High).**
The browser currency helper produces clean numbers, but direct POSTs and API sync payloads with `"1,234.56"` or `"₱1,234.56"` fail `numeric`. `SyncSaleRequest` has no `prepareForValidation()` normalization at all. Only POS checkout has targeted comma stripping (`PosCheckoutTest`).
*Fix:* Add a shared `prepareForValidation()` trait that strips currency symbols, spaces, and thousands separators, converts a lone comma decimal only where unambiguous, and rejects malformed values with 422. Apply to Form Requests and `SyncSaleRequest` without changing field names.

**N3 — Hidden/trusted totals and unchecked client pricing (High).**
`total_amount` is supplied by hidden input in `product-cart.blade.php` and is not recalculated server-side from cart items, tax, discount, and shipping. `StoreSaleRequest`/`UpdateSaleRequest` trust it. `ProductCart` (Livewire) allows direct item price overrides (`updatedPrice`/`updatePrice`) without server validation, and casts global tax/discount to integer silently. Controller math is therefore only as good as the client-posted total.
*Fix:* Recompute or assert totals from server-side cart/session where the flow already has the data; for endpoints without line data, validate consistent non-negative bounds. Add `min:0`/numeric validation to Livewire price and quantity updates. Do not change the POS math contract or offline payload shape.

**N4 — Discount > subtotal and ₱0 freebies (Medium; mostly already mitigated).**
- Per-line and percentage discounts are clamped in `PosPricingCalculator` and the JS pricing mirror, so totals should not go negative. However `SyncSaleRequest` allows unlimited `items.*.discount` (only `min:0`), and percentage values above 100 are silently clamped rather than validated; fractional percentages are rounded silently in sync.
- There is **no `min:1` rule on prices** to block freebies. Free lines at ₱0 are accepted by design. The only `min:1` rules are sync `items` count and the adjustment HTML `min="1"`. That adjustment HTML min also incorrectly blocks fractional `kg` adjustments below 1 (e.g. `0.5 kg`) while the server accepts zero/negative quantities.
*Fix:* Keep clamping to preserve offline pricing, but validate discount types/values and add tests proving totals never go negative. Remove the HTML `min="1"` restriction on adjustment quantity and enforce decimal rules server-side. If freebies must be blocked, add an explicit opt-in business rule after approval; do not infer it from unrelated `min:1` rules.

**N5 — Float rounding drift and decimal-to-integer mismatches (High).**
- `Product`, `Expense`, and payment mutators multiply money by `100` without explicit rounding; sync uses a `cents()` helper with `round()`. Values such as `0.29`/`19.99` can drift in regular web writes.
- `Currency.exchange_rate` accepts decimals but the DB column is `integer`; `units.operation_value` is accepted unvalidated while its DB column is `integer`; `units.conversion_factor` correctly requires `min:0.000001`.
- `SalePaymentsController` and the other payment controllers mix getters (pesos) and raw ledger updates; payment `destroy()` soft-deletes the payment without recalculating sale/purchase paid/due amounts.
*Fix:* Normalize money to integer cents with a single shared `toCents()` (round half up), use it in mutators/controllers, validate integer-only DB columns, and update/reverse ledger totals transactionally on payment update/delete.

**N6 — Decimal `kg` vs integer `pc/pack/case` (Medium; gap outside product/sync).**
Product validation and sync already enforce the unit's `allow_decimal` flag. Gaps:
- `AdjustmentController` does not validate unit decimal permission, fractional quantities, or numeric quantity at all.
- `StoreProductRequest` accepts any `product_unit` string (no `exists:units,short_name` / active check). `ProductUnitService::syncDefaultUnit()` auto-creates an unknown unit, so a typo silently creates a new unit.
- Adjustment/product-cart paths that bypass `UnitConversionService::normalizeQuantity()` can accept fractional discrete quantities.
*Fix:* Reuse `UnitConversionService::normalizeQuantity()` in adjustments and purchase/return cart paths; require `product_unit` to match an existing unit; reject fractional quantities for `allow_decimal = false`.

### B. Barcodes & Units

**B1 — No barcode trimming/normalization or format validation (High).**
`StoreProductRequest`/`UpdateProductRequest` require `product_code` as a string (unique/max) and `product_barcode_symbology` as any string. Leading zeros, whitespace, and symbology-specific length/character rules are not normalized or validated. `ProductBarcode` printing requires a numeric code but the request accepts non-numeric codes. The POS scanner (`resources/js/pos/main.js` `findProductByCode`) lowercases and matches `product_code` exactly; it does not try a leading-zero/EAN-13 alias.
*Fix:* Trim barcodes in `prepareForValidation()`, preserve leading zeros, validate symbology with `Rule::enum()`/in-list, validate digits/length for numeric symbologies, and normalize lookup candidates (without changing stored codes). Add tests for leading-zero preservation and duplicate rejection.

**B2 — Duplicate check covers only `products.product_code`; alias check cannot be implemented yet (High / blocked by schema).**
`StoreProductRequest` has `unique:products,product_code`; `UpdateProductRequest` adds `ignore($id)` correctly. No other table or migration stores barcodes: `product_units` contains only `product_id, unit_id, conversion_factor, b2c_price, b2b_price, b2b_min_qty, is_default` with a unique `(product_id, unit_id)` index. There is no unit alias/barcode table or column in the current schema, so a cross-table duplicate-alias check has nothing to query.
*Also:* uniqueness behavior for case/leading-zero variants depends on DB collation (SQLite is case-sensitive; typical MySQL collation is not), and soft-deleted products still occupy the unique key.
*Fix for existing schema:* normalize and case-fold duplicate checks on products, keep `ignore($id)` on update, and write a duplicate product-code test (create + update). **Decision needed:** if unit alias barcodes are required, approve adding a `product_barcodes` (or alias) table + migration and CRUD; then add the cross-table test. I will not add a schema change without your approval.

**B3 — Unit ratios: zero is guarded, negative/self/cycle/type cases are not (High).**
`UnitsController` validates `conversion_factor` (`min:0.000001`) but `operator` and `operation_value` are completely unvalidated and read raw. `Store` computes `/` only when `operation_value > 0`, otherwise falls back to the raw value, so a negative operation value can produce a negative conversion factor. `base_unit_id` only checks `exists:units,id`; it allows self-reference and cycles. `UnitConversionService` and service helpers do reject `conversion_factor <= 0` (`resolveProductUnit`, `cartUnitFields`, `detailUnitFields`, `stockLimit`), so downstream division-by-zero is mostly guarded, but invalid unit rows can still be saved. There are no unique rules on unit `name`/`short_name`; deleting a unit in use has no guard.
*Fix:* Validate `operator` as `in:*,/`, `operation_value` as positive numeric (required when `operator` is present), reject zero/negative ratios with 422, forbid self/circular `base_unit_id`, add unique checks, and block deleting units referenced by products/`product_units` (or return 422).

**B4 — Scanner Enter key (Low; current admin behavior is mostly safe).**
Admin global shortcut handler (`resources/js/app.js` `initFormShortcuts`) intercepts plain Enter in text-like inputs inside `main`, drawers, and modals, prevents default, and moves focus to the next control instead of submitting. It excludes `data-combobox`, `#product-search`, `[data-enter-submit]`, login, and Livewire forms. Remaining risks:
- Enter while focus is on a `<select>` (not intercepted) or in a form marked `data-enter-submit` can submit natively.
- Ctrl/Cmd+Enter or Ctrl/Cmd+S still submits an admin form (intentional shortcut).
- POS PWA scan input has its own `submit` preventDefault; legacy POS checkout has its own guard.
*Fix:* Confirm/guard scanner-focused `<select>` and checkout forms (disable submit while empty/in-flight); add an explicit scanner-input exclusion marker and test that a simulated Enter in barcode input never submits. Do not remove the intentional Ctrl/Cmd shortcut.

### C. B2C/B2B & PH Formats

**C1 — Blank `wholesale_price` becomes free B2B stock; wholesale fields unvalidated (High).**
`StoreProductRequest` has no rules for `product_wholesale_price` or `product_minimum_purchase_as_wholesale`; the controller reads them directly. A cleared currency input submits `""`; it is not `null`, so `ProductUnitService::syncDefaultUnit()` treats `$rawWholesale !== null` as present and writes `(int) round((float) "" * 100)` = ₱0 as the B2B unit price. Negative/string wholesale values and negative/string minimum quantities are also accepted. Legacy `products.product_wholesale_price` is stored without the cents mutator, while `product_units.b2b_price` is cents; the conversion must stay consistent.
*Fix:* In `prepareForValidation()`, convert empty/whitespace wholesale and minimum quantity to `null`; validate `nullable|numeric|min:0` and `nullable|integer|min:1`; ensure `syncDefaultUnit()` sees true `null`; test blank -> `null` and B2B remains regular/non-wholesale, plus negative/string rejection. Do not alter the existing cents/pesos contract without migration.

**C2 — `price < cost` warning (Low / UX gap).**
`products/_form.blade.php` computes a margin and turns it red when price is below cost, but there is no validation/warning rule server-side; negative prices/costs are currently accepted (N1), while below-cost positive prices are allowed. That is reasonable for promos.
*Fix:* Keep below-cost as a non-blocking red warning; add a clear warning label so it is not color-only, and reject negative/non-numeric price/cost on the server. Add a test that positive below-cost price is accepted with warning markup and negatives are rejected.

**C3 — PH phone/TIN formats: no normalization and no TIN field (Medium).**
`customer_phone` and `supplier_phone` are only `required|max:255` (no `string` cast; no PH format handling). The forms use `type="tel" inputmode="tel"`, but server input is stored as typed. No TIN column exists for customers/suppliers anywhere in migrations/models, so there is no TIN regex to loosen. Overly rigid PH phone regexes are **not** currently present, and I will not add one.
*Fix:* Normalize phones rather than reject: trim, strip spaces/dashes/parentheses, accept `09…`, `+63…`, `63…`, and optional `+`; store a canonical format (e.g. `+639XXXXXXXXX`) and validate loose 7–15 digit input with 422 on garbage. Add a test for mixed separators and `+63`/`09` equivalence. TIN validation is out of scope unless a TIN column/feature is approved.

**C4 — Credit limit / overpayment on utang (High; partial schema gap).**
- There is no customer `credit_limit`/utang ledger schema and no credit-limit check. Partial payments are controlled by `config('pos.payments.allow_partial')`; Store Credit/other methods are not tied to a customer credit balance.
- **Payment endpoints accept invalid payments:** inline validation in `SalePaymentsController` (and Purchase/SalesReturn/PurchasesReturn equivalents) only requires `required|numeric` for `amount`; negative, zero, and amounts greater than the due balance are accepted. Store/update also trusts route/request IDs without ownership checks, and `destroy()` soft-deletes a payment without reversing the sale/purchase paid/due totals (even though it has a permission gate).
- Checkout overpayment is intentional for cash change: `test_regular_sale_update_accepts_overpayment_and_stores_change_amount` expects paid > total to record change. Preserve that for cash checkout.
*Fix (no schema change):* Validate payment `amount` as `gt:0`, require IDs to match the parent sale/purchase, enforce `amount <= remaining due + old payment amount` on update, wrap ledger updates in a transaction with row locking, and recalculate paid/due/payment_status on update/delete. For Store Credit/utang sales, require paid <= total unless the configured method permits cash change. **Decision needed:** credit-limit enforcement needs a customer credit-limit/utang schema; I can add the payment overpayment guards now and leave credit limits for a separate schema-approved change.

### D. State & Sync Integrity

**D1 — Missing `Rule::enum()`/in-list validation (High).**
Statuses and modes are mostly `required|string|max:255`: sale, purchase, sale return, purchase return, quotation `status`; `payment_method` on all order requests; product `product_tax_type` (nullable integer, no `in:0,1,2`); product `product_barcode_symbology`; unit `operator`; setting `pos_redirect_route`; SMTP mailer/encryption. Sync has `pricing_mode` as `in:b2c,b2b` (in the pre-existing uncommitted diff) rather than `Rule::enum()`; item `discount_type` is constrained but should use the same enum style.
Existing UI values to preserve: sale statuses `Pending`, `Shipped`, `Completed` (plus existing Hold/Void handling in POS code/tests — verify those values before narrowing); purchase `Pending`, `Ordered`, `Completed`; sale/purchase returns `Pending`, `Shipped`, `Completed`; quotation `Pending`, `Sent`; payment methods currently in forms (`Cash`, `GCash`, `Bank Transfer`, `Cheque`, `Store Credit`, `Other` — exact per module must be enumerated from the forms/controllers before adding rules); product tax type `0/1/2`; symbology list used by barcode UI (`C128`, `C39`, `EAN13`, `UPCA`, `UPCE`, etc. — verify existing data before restricting).
*Fix:* Add explicit in-list/enum rules limited to values the current app actually supports, and tests that invalid enum values return 422/redirect errors with no writes. Sync should return JSON:API 422.

**D2 — Editing completed/received documents and closed shifts (High).**
`PurchaseController@update`, `SaleController@update`, returns, and quotations have no immutability guard. A purchase with status `Completed` (this app's received/terminal state; no `Received` status exists) can be edited, and stock deltas are recalculated (`SalesAndStockTest` even tests editing a completed purchase). Completed sales/returns can also be edited, and payment records can be changed after completion. There is no `shifts` table or closed-shift concept in the codebase.
*Fix:* Add an explicit guard for editing/deleting terminal-state documents (403/422 or controller rule) and adjust or replace the existing repository test that expects completed-purchase editing if that test contradicts the new policy. Ask before changing this invariant because it changes an existing tested workflow. Closed-shift checks cannot be added without a shifts module; state that limitation in the Step 2 report.

**D3 — Request rules weaker than DB columns (Medium–High; 422 vs 500 risk).**
- `StorePOSSettingsRequest`: `pos_redirect_route` is `required` with no `max:255` and no allowed route list; DB column is varchar(255).
- `StoreSettingsRequest`: `default_currency_id` only `required|numeric` (no `exists`); `StoreSmtpSettingsRequest`: `mail_port` only numeric (no integer/1–65535), `mail_from_address` nullable string without email, mailer/encryption free strings.
- `Unit` operator/operation_value (N5/B3); `Currency.exchange_rate` decimal in integer column (N5).
- `RolesController` validates `name` without unique rule while DB has a unique constraint; invalid role/permission sync can 500. `UsersController` has no validation for `role`/`is_active` in the update path and no password rule; `ProfileController@updatePassword` lacks `string`/max. `Register` password has min length but no max/confirmation consistency check versus column length.
- Dates: `Store/UpdateSaleRequest`, Purchase, SaleReturn, PurchaseReturn, Quotation lack a `date` rule even though controllers read `$request->date` and DB columns are `NOT NULL`; missing/invalid dates can hit DB errors or store invalid values. Payment requests do validate date.
- `StoreSaleRequest`/`UpdateSaleRequest` `customer_id` has no integer/exists rule; `StoreProductRequest` `category_id` only integer (no exists); `ExpenseController` category_id has no exists.
- `reference` is required in adjustment/expense validation, but create ignores it and the model boot generates its own reference.
*Fix:* Add `string|max:N` matching every varchar column, `integer`/range rules for numeric columns, `date` rules for dates, `exists` for foreign keys, unique rules for unique columns, and `sometimes`/`nullable` rules where updates are partial. Ensure invalid values produce 422/session errors, never 500. Keep files/fields from being persisted if unused.

**D4 — File upload MIME/size/type gaps (High; security-adjacent).**
- `UploadController@dropzoneUpload`: zero validation — any file type/size is stored under `temp/dropzone` (auth only), and filename uses timestamp to the second (collision risk). Client JS enforces accept/size/max-files, but direct requests bypass it.
- `UploadController@filepondUpload`: only `required|image|mimes:png,jpeg,jpg`; no `max` size. Product form UI states max 1 MB per image, but server does not enforce it.
- `UploadController@filepondDelete`: no validation/null check on the lookup; missing record can error. `dropzoneDelete`: accepts arbitrary `file_name` without validation; concatenating into `temp/dropzone/` risks path traversal/deleting outside uploads.
- `ProductController@store/update`: `document` array values are accepted unvalidated and passed to `Storage::path('temp/dropzone/' . $file)` — client-supplied `../` traversal can import arbitrary files. Dropzone component does not persist old gallery filenames if validation fails (only avatar restores old folder).
- No expense **receipt upload** endpoint/feature exists in the current schema/controllers; there is nothing to attach a MIME/size limit to yet.
*Fix:* Validate uploads server-side with `file`, MIME/extension allowlists, `max:1024` (or approved configurable size), safe generated names, and validated upload IDs/folders for deletes; validate `document` as array of existing sanitized filenames/Upload records and reject path separators; make delete endpoints return 404/422 on missing/invalid input. Add oversize + traversal tests. State receipt upload as not implemented unless you approve building it.

**D5 — Sync payload integrity (High; preserve idempotency).**
`SyncSaleRequest` / `SyncSalesController`:
- No comma/currency normalization (N2); `items.*.quantity` `gt:0` is good, and discrete fractional rejection works through `normalizeQuantity()`, but `items.*.unit_id` is only `integer|exists:units,id` and is not required to belong to the product; `unit_short_name` can disagree with `unit_id`. `resolveProductUnit` falls back to a standalone unit/factor, which can mis-price or bypass the product's unit setup.
- `customer_id` is integer but has no `exists:customers,id` (controller converts missing customer to a 422 JSON:API error — acceptable behavior, but validation should catch it early).
- `paid_amount` nullable, defaults to total; `payment_method` empty defaults to Cash; `date` nullable date but controller writes it raw; fractional tax/discount percentages are rounded silently; `items.*.discount` has no upper bound (N4).
- `client_uuid` uniqueness/idempotency is correctly enforced before and around the transaction; do not reorder or weaken it.
*Fix:* Add `prepareForValidation()` normalization for numeric/currency fields; validate unit belongs to product when `unit_id` is supplied; validate `customer_id` exists, payment method in-list, integer percentages where silent rounding is not intended, and discount bounds while keeping calculator clamping; keep the response shape and existing duplicate-UUID behavior.

### E. UX Failure Recovery

**E1 — 422 errors hidden in route-open drawers/bottom sheets and resets (High UX).**
Shared input components show `old()` and field errors, but:
- Route-open `<x-ui.drawer :open="true">` forms (payments, expenses, categories, currencies, units) stay open after redirect while the global error summary (`layouts/app.blade.php`) renders **behind** the drawer overlay. Field errors inside the drawer are visible only for fields that are on screen; a general error can be missed.
- Inline product category, expense category, and quick-product drawers use hidden form markers (`_category_form`, `_expense_category_form`, `_quick_product_form`) and reopen correctly on validation failure; product gallery dropzone loses old filenames on failure.
- Adjustment Livewire table resets product rows when validation fails (the page itself warns this), and array errors (`quantities.*`) only appear in the top summary outside the row UI; users must re-add products.
- POS PWA: server 422/stock rejection happens asynchronously after checkout closes; the error is stored as `needs_review`/`last_error` in the Queue sheet, not surfaced back in the checkout/receipt flow. The legacy POS checkout modal shows only client `validatePaidAmount` messages and resets invalid tendered input.
*Fix:* Render a drawer-local error summary when a route-open drawer has errors, keep session `old()` for array rows (or use Livewire validation without resetting rows), and add a visible "Sync issue — review Queue" action/badge when a sync fails. Do not alter POS offline queue semantics.

**E2 — Double-submit risks (High for POS, Low elsewhere).**
- Admin forms inside `main`/drawers/modals are covered by `app.js initForms()` (disables submitter, loading state for admin forms), but auth forms outside that scope rely only on browser behavior.
- POS PWA `completeSale` has no in-flight lock; its handler awaits IndexedDB writes and generates a new client UUID per call, so a fast double tap can queue duplicate sales with different UUIDs (server idempotency only helps when the same UUID is retried).
- Legacy POS `confirm-sale` calls native `$('#checkout-form').submit()` without disabling the button; `.submit()` bypasses `initForms` submit listeners, so double-click can submit twice. Livewire checkout modal Confirm Sale similarly submits without a lock.
*Fix:* Add in-flight/saving flags and disable the action button in `completeSale`, legacy `confirm-sale`, and Livewire checkout confirm; keep server idempotency intact. Add a browser check for rapid double click if Playwright is approved.

**E3 — Missing `old()` persistence (Medium).**
Most shared fields use `old()`; exceptions: Livewire adjustment rows (reset), POS PWA/legacy checkout modal state (client-only and resets invalid values), product gallery dropzone old filenames, and intentionally login password (security). Role-permission checkboxes are restored via Blade `@checked(old(...))`. Payment/sale forms use hidden/readonly values that are recalculated. 
*Fix:* Restore adjustment rows and gallery dropzone state from old input/uploaded files; keep password fields intentionally blank. Do not add `old()` to sensitive fields.

**E4 — Mobile `inputmode` hints (Low–Medium).**
Shared currency inputs use `inputmode="decimal"`; customer/supplier phones use `type="tel" inputmode="tel"`; SMTP port uses `inputmode="numeric"`; POS item discount uses `inputmode="decimal"`.
Missing/weak hints:
- Livewire `product-cart` quantity/discount/price fields use `type="number"`/text without explicit `inputmode` (some browsers show a full keyboard).
- Adjustment quantity/type inputs lack an explicit `inputmode="decimal"`/numeric hint and use a restrictive `min="1"` (also an N4 bug).
- Settings SMTP port and unit operation values rely on `type` only; unit operation value has no inputmode.
*Fix:* Add `inputmode="decimal"` for money and decimal quantities, `inputmode="numeric"` for integers/ports/percentages, and keep `enterkeyhint="next"`/scanner-friendly behavior. Add `autocomplete="off"` on barcode inputs.

---

## 3. Proposed STEP 2 changes (for approval)

1. **Shared helpers** (`app/Http/Requests/Concerns/NormalizesFormInput.php` or equivalent), applied via `prepareForValidation()`:
   - currency stripping (`₱`, `$`, spaces, thousands separators; strict reject malformed) and `toCents()` round-half-up;
   - barcode trim/normalization preserving leading zeros;
   - PH phone normalization (`09…`, `+63…`, `63…`, separators) to one canonical form;
   - empty-string-to-null for optional nullable fields (`wholesale_price`, minimum wholesale quantity, dates/ids where appropriate).
2. **Rules hardening** in existing Form Requests/controllers: `min:0`/`gt:0`, `date`, `integer`/ranges, `max` matching DB columns, `exists`, uniqueness, `Rule::enum()`/in-lists, `string`; payment overpayment/ownership/ledger fixes; adjustment array/numeric/unit validation; unit operator/ratio/base-cycle checks; product wholesale rules.
3. **State/upload/sync fixes**: terminal-document edit guard (pending your call on the existing completed-purchase test), upload MIME/size/path validation, sync normalization/unit-product validation with idempotency unchanged, frontend double-submit guards and missing inputmode/old state fixes.
4. **Tests** (PHPUnit feature, attacking each case; JSON:API shape for sync):
   - negative/zero quantity on adjustment and sync, and decimal quantity for `pc` vs accepted `kg`;
   - duplicate `product_code` on create and update with `ignore($id)`; **alias barcode cross-table test only if a unit-alias table is approved**;
   - discount > subtotal (fixed and percentage) keeps totals non-negative and rejects invalid discount types;
   - payment overpayment on sale/purchase/return payment endpoints (422, no ledger change), while preserving cash-change overpayment test;
   - oversized/invalid upload (dropzone and filepond) rejected with 422/redirect error and no file stored; traversal filename rejected;
   - invalid enum values (status, payment method, tax type, symbology, pricing mode, unit operator, redirect route) rejected with no writes;
   - max-length string (`pos_redirect_route` 256, etc.) returns 422 instead of DB error;
   - comma pastes normalized for money; float rounding `0.29`/`19.99` exact cents; blank wholesale -> null/no free B2B; PH phone normalization.
5. **Checks after each change batch:** `php artisan view:cache && php artisan view:clear && npm run build && php vendor/phpunit/phpunit/phpunit --colors=never` (all exit `0`). Final report will state actual results; no pre-existing POS/sync files will be staged or committed.

## 4. Decisions needed before STEP 2

1. **Unit alias barcodes:** current schema has no alias table. Approve adding a table/migration, or limit duplicate-barcode checks to `products.product_code`?
2. **Completed/received document edits:** keep allowing edits to `Completed` purchases (current test expects it) or enforce immutability? No `Received` status or shifts module exists.
3. **Credit limits/utang:** approve a customer credit-limit/utang schema, or only harden payment overpayment/ledger checks on existing endpoints?
4. **Freebies:** keep ₱0 lines allowed (current behavior), or add an explicit product/line price `min:1` rule?
5. **Pre-existing uncommitted POS/sync files:** confirm I may edit validation lines in `SyncSaleRequest.php`, `SyncSalesController.php`, and `resources/js/pos/*` for this mission while leaving unrelated uncommitted work unstaged.
