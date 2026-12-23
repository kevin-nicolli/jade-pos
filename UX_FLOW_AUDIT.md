# UX Flow, Form, CRUD & Layout Simplification Audit

Date: 2026-12-23 (reviewed against current code)  
Scope: All `jade-pos` modules and workflows (POS PWA, Products, Sales, Purchases, Returns, Customers/Utang, Suppliers, Expenses, Quotations, Adjustments, Reports, Settings, Users/Roles, Launcher/Dashboard, Auth)  
Phase: **1 — READ-ONLY AUDIT**  
Status: **Waiting for approval.** This review changed only this document. No application code, views, controllers, routes, or assets were changed.

---

## How to read this audit

- **Tap counts** are code-path estimates for a touch screen, not measured timings. Typing characters is not counted as a tap, but tapping a field is counted. Page reloads are called out separately.
- **Low** = view/copy/CSS/light JS change, with no change to pricing, stock, ledger, permission, audit, or offline-sync rules. Each Low batch below is 1–3 files and is **independent**: no batch edits a file used by another batch or needs code from another batch.
- **High** = needs a data-model, payment, validation, sync, or multi-file contract change. Do not start these before separate approval.
- This is a static code audit. No browser session or synthetic click test was run in Phase 1.

---

## Guardrails preserved by every recommendation

1. **B2C/B2B multi-unit pricing (`pc`, `pack`, `case`, `kg`)** — no change to price resolution, unit conversion, wholesale thresholds, or unit stock limits. The Product form keeps the existing unit list and validation.
2. **Atomic stock ledgers** — no Low batch changes when stock moves or changes a status default. Defaults that affect stock posting (Purchase, Quotation→Sale, Sale/Purchase Return) stay as they are.
3. **Immutable audit trails** — destructive and financial actions keep the existing confirm modal. The modal already supports typed reasons with `data-confirm-reason`; Held Sales void will use that existing support. No ledger or audit write is changed.
4. **Cash-drawer vs. outside-cash segregation** — the code has **no `cash_source` field** in the expense schema/form or purchase payment forms, and the shift/Z calculation has no expense/purchase cash-out input. This stays a High item (H3), not a UI-only toggle. The Z-Reading batch adds only a pre-close variance warning; close/reconciliation rules stay unchanged.
5. **`client_uuid` offline sync** — POS Utang/due customer linking is already implemented (`customer_id` in the payload, required when Store Credit or a due amount applies, customer list from the local cache). Low POS changes touch only search focus, direct add, and keyboard-wedge scanning. The payload shape stays the same. Paid-sale/B2B customer linking and non-cash single payment stay High because they change payment/customer/receipt behavior.
6. **Brand and touch targets** — recommendations keep `#1E5E3A` / emerald, white, high contrast, and 44–48px targets. Current exceptions: Livewire cart quantity/price controls are 40px, admin search “Other units” pills are 40px, desktop DataTable row actions are overridden to 40px, and Held Sales desktop buttons force 40px. Desktop DataTable tables have `min-width: 860px` and switch to cards only below 768px; manual tables (Utang, Held Sales, reports, detail pages) also switch at 768px.
7. **Defaults that are already correct** — `config/app.php` defaults to `Asia/Manila`; `AppServiceProvider` applies the saved Settings timezone. Forms already default dates to today, payment method to `Cash`, product unit to `pc`, return condition to `Resellable`, restock to `Yes`, and Customer Country to `Philippines`. Sale, Quotation→Sale, Purchase, and Return forms already have a fill-total/fill-due button. Do not rebuild these.

---

## Existing strengths (keep and reuse)

- `x-ui.drawer` already gives a mobile bottom sheet / desktop right panel with focus handling and `data-inline-edit` fill support.
- `x-ui.combobox` already supports search, keyboard arrows/Enter/Escape, required validation, and inline errors.
- `x-ui.confirm-modal` already supports `data-confirm-reason` and writes the typed reason into a hidden `reason` field.
- `.admin-sticky-actions` is already used on most full-page create/edit forms; `.btn-sm` is 48px; mobile DataTable cards have 48px actions.
- POS PWA already has Utang/due customer linking, quick bill chips, checkout keypad, split payments, Senior/PWD statutory flow, park/resume, offline queue, receipt sheet, shift cash denominations, and backup/import.
- Roles already has permission search, “Show selected only,” select-all/clear for visible permissions, per-group select/clear, and a selected count across the 77 permissions in 16 groups.
- Catalog Import Review is the existing reference for a sticky bottom action bar, 48px controls, persisted selection, and responsive cards.
- Product quick edit drawer, payment due-fill buttons, date Today button, password toggles, unsaved-form guard, inline validation, error summary, and toast/confirm modal are already in place.

---

## Top cross-cutting findings

1. **POS search still opens the item sheet for every product.** The search sheet focuses the panel, not the input. Selecting a product closes the sheet and opens the item sheet. Simple single-unit, whole-quantity items can be added in one tap at quantity 1 using the same path as scanner adds. The sheet should also keep input focus after an add. A USB/Bluetooth keyboard-wedge scanner still does nothing unless the Scanner panel manual field has focus. (Admin order-form product search is separate: 5 results, then “Load more”; arrow keys and Enter already work there.)
2. **POS single-payment mode is Cash-only.** Paying by GCash/Maya requires enabling Split and choosing the method row. Single-mode method pills need payment/credit/partial parity tests → High (H2).
3. **POS customer linking now covers Utang/due checkout only.** A customer picker appears when Store Credit or a due amount applies, is required before Complete Sale, searches the cached customer list, and sends `customer_id` in the offline payload. Fully paid cash sales cannot attach a customer or B2B payer/TIN for the receipt. This is smaller now, but changes receipt/sync behavior → H1.
4. **“Hold” means two different things.** POS “Hold” parks a cart only in local IndexedDB; the Held Sales page lists separate server-side `On Hold` sales. Its copy currently calls those “parked checkouts.”
5. **Payment flows lose context.** Sale and Purchase payment drawers open as full page loads and redirect to `sales.index` / `purchases.index` after save. A payment recorded from Utang or Sale Details returns to the list. The amount is blank even though a due-fill button exists, and the drawer footer is not sticky.
6. **Order forms still use a desktop cart table on phones.** The shared Livewire cart is a wide table; quantity/price edits need a 40px input plus a 40px check button. This repeats in Sales, Purchases, Quotations, and Returns. Changing the cart contract to mobile cards/steppers is High (H5). Admin product search also waits 500ms, has 40px “Other units” pills, and loses focus after a product is selected.
7. **Detail headers repeat actions.** Sale, Purchase, Quotation, Sale Return, and Purchase Return show both “Print” and “Save PDF” pointing to the same PDF route. Sale Details has 8 header actions, including a separate Print Receipt route that is not a duplicate. Quotation Details has **Edit** as the primary button; Make Sale and Send Email are secondary. Sales rows expose 7 actions (PDF, Print Receipt, Payments, Add Payment when due, Edit, View, Delete) that wrap in mobile cards.
8. **Reports need date presets, and paginated CSV export is incomplete.** Every report requires typing start/end dates and applying. `data-export-csv` scrapes the rendered DOM, so paginated Sales, Purchases, Payments, and Return reports export only the current page. Profit/Loss is a single summary table, so its CSV is complete. Server-side full export is High (H7).
9. **Expense/purchase cash source is missing.** Expense create/edit are already drawers, but have no cash-source choice. The Z-Reading page posts directly to close without a variance confirmation.
10. **Stock Adjustment rows reset on validation failure.** The view states that product rows must be added again; draft persistence is High (H8).
11. **Product setup gaps.** Product create/edit is a 4-step wizard whose step-bar active value is hard-coded to `1` (JS only jumps to an error step after server validation), and Save is only on step 4. Separately, the Product form edits only the default unit row; extra `product_units` B2C/B2B prices and thresholds are not editable in admin (H6).

---

## 1. Friction Matrix

> Effort column uses **Low** and **High** only. “Low (keep)” means no code change is recommended now.

| Page / Module | Current Steps/Clicks | Proposed Simplified Flow | Effort to Fix (Low/High) |
|---|---|---|---|
| **POS PWA — search & add item** | Search/Numpad sheet opens with focus on the panel; results show up to 30 matches. Tapping a product closes search and opens the item sheet; Update Item closes it. Simple cash sale needs Search → tap result → Update Item → Charge → Exact → Complete. | Auto-focus the search input when the sheet opens; Enter adds the first exact/top match; tapping a single-unit whole-qty product adds qty 1 directly (same as scanner) and keeps the search sheet open; open the item sheet only for multi-unit or decimal (`kg`) products. Keep existing checkout flow. | Low |
| **POS PWA — USB/Bluetooth scanner** | Camera scanner adds qty 1 directly through `handleScanCode`; a keyboard-wedge scanner only works when the Scanner panel manual field is focused. | Add a global keyboard-wedge buffer when no input/sheet is active: collect rapid keystrokes ending in Enter, ignore typing, respect `scan_cooldown_ms`, and call the existing `handleScanCode`. Scanner then adds directly to the cart. | Low |
| **POS PWA — item sheet qty/unit** | Tap cart row or product → unit pills / keypad / discount → Update Item. No +/- stepper or quick qty chips. | Keep unit pills, keypad, and discount; no quick qty chips or stepper now (not worth the added UI). | Low (keep) |
| **POS PWA — cash checkout** | Charge → Exact/bill chip → Complete Sale. Already has quick bills, keypad, split toggle, slide/review safety preference. | Keep. No extra modal. Ensure preference and issued-receipt state survive sheet close. | Low (keep) |
| **POS PWA — single non-cash payment** | GCash/Maya requires Charge → Split → open method select → choose GCash → Exact → Complete. Single mode hardcodes `Cash` in `checkoutPaymentState`. | Add single-mode method pills (`Cash` default, configured GCash/Maya/GrabPay/Store Credit); choosing a method fills exact. Keep Split for mixed tenders and preserve credit/partial rules and offline payload tests. | High (H2) |
| **POS PWA — split tender** | Charge → Split → method/amount rows → Add row → keypad/quick bill → Complete; summary shows Paid/Remaining/Due. | Keep. No change needed. | Low (keep) |
| **POS PWA — Senior/PWD** | Charge → Senior/PWD → tap template → name + OSCA/PWD ID → Exact → Complete. Template selection re-renders `checkoutSheetHtml()` without focusing Beneficiary Name. | Focus Beneficiary Name after selecting a template; keep both BIR fields required and keep template validation and discount rules unchanged. | Low |
| **POS PWA — customer / utang / B2B payer** | Utang/due: customer picker appears when Store Credit or a due amount applies; required before Complete Sale; searches cached customers; payload includes `customer_id`. Paid cash sales have no customer field. B2B is a manual mode toggle with no payer/TIN binding. | Keep the implemented Utang flow. Paid cash customer attachment and B2B TIN/receipt behavior are deferred to H1 (existing customer cache/picker and payload field can be reused). | High (remaining); Utang done |
| **POS PWA — Hold vs Held Sales** | POS “Hold” parks a cart in local IndexedDB; Held Sales lists server-side `On Hold` sales under copy that calls them “parked checkouts.” | Rename the POS local action to “Park cart (this device)” (short label “Park”) and the server page copy to “Held Sales (server)” with helper copy explaining parked device carts stay in the POS. Do not merge the two models. | Low |
| **POS PWA — Shift / X / Z** | Dock → Shift sheet; denomination count and X/Z actions in the sheet. Z-Reading page closes via direct POST with no variance review. | Keep shift sheet. Add a variance confirmation on the Z-Reading page when cash or e-wallet variance is not zero. | Low |
| **POS PWA — Sync & Backup** | Header sync badge and dock cloud icon both open the same Sync Queue; dock backup export/import works. | Keep both sync entries and backup controls; no cleanup batch now. | Low (keep) |
| **Held Sales page** | Server-held list with Resume/Void. Void button has confirm but sends fixed reason `Void from held list`; desktop buttons force 40px height. | Clarify server-held scope in title/copy; require a typed void reason using the existing confirm modal (`data-confirm-reason`); make desktop buttons 48px. | Low |
| **Products list** | DataTable search/filter/sort + mobile cards; Quick edit drawer opens prefilled and saves in place. Rows have Quick edit, Edit, View, Delete (4 buttons). | Keep Quick edit and current actions. No overflow menu or low-stock quick-filter batch now. | Low (keep) |
| **Product create / edit** | 4-step wizard with hard-coded step-bar active state (`1`); Name/Code/Category/Symbology on step 1, pricing on step 2, stock/unit/tax on step 3, Note/Images on step 4; Save only on step 4. | Single focused screen. Keep all required fields visible (Name, Code, Category, Barcode Symbology, Cost, Retail, Quantity, Alert Quantity, Unit) and the margin previews. Put optional fields (B2B wholesale price/min, Tax %, Tax Type, Note, Images) under a native “More options” disclosure. Keep sticky Save / Save & Add Another and edit Audit Reason. | Low |
| **Product category quick-add** | Category Add opens a drawer → Create Category → full page reload. Drawer closes; new category is not selected; unsaved product fields are lost. | No change now. This edge case only happens when creating a new category during product setup; AJAX option injection/errors/next-code handling is more complexity than it is worth for setup. | Low (keep) |
| **Product unit quick-add** | Unit combobox has no Add; user goes to Settings/Units → Add Unit → returns. | No change now. Unit creation is setup-only; keep the existing Settings/Units form with conversion preview. | Low (keep) |
| **Product Categories / Units CRUD** | Category create/edit drawers already work. Unit create/edit are drawer-styled pages with a reload and conversion preview. | Keep both. No inline Units list refactor now. | Low (keep) |
| **Product bulk multi-unit pricing** | Product form edits only the default unit (`product_units` sync). POS uses `pc`/`pack`/`case`/`kg` B2C/B2B prices and min qty from `product_units`. | Add a “Units & Prices” editor per product for unit, conversion, B2C price, B2B price, B2B min qty, default flag. Must reuse `ProductUnitService` / pricing calculator and not change POS math. | High (H6) |
| **Product details** | Header: Back, Audit History, Quick edit, Edit; barcode SVG, details, stock worth, images. | Keep. | Low (keep) |
| **Print Barcode** | Search product → add → set copies → Print; product search component works with Enter/arrows. | Keep. No sticky selection bar batch now. | Low (keep) |
| **Catalog Import Review** | Sticky Import/Ignore bar, 48px controls, mobile cards, persisted selection, Clear filters. | Keep as reference pattern; no flow change. | Low (keep) |
| **Stock Adjustments list / create / show** | Add opens a full-page drawer; validation failure resets the product rows (stated in the view); show page has mobile cards. | Persist adjustment draft rows/lines through validation and network failure (session/Livewire draft plus conflict checks). No Low batch. | High (H8) |
| **Sales list** | Row actions: PDF, Print Receipt, Payments, Add Payment (only when due), Edit, View, Delete (7 buttons). Mobile cards wrap them. | Keep all actions; no overflow menu batch. Add Payment keeps using the payment page, which will return to the previous internal page after the payment batch. | Low (keep) |
| **Sale create** | Customer combobox is required in the UI even though `StoreSaleRequest` allows `customer_id = null`. Shared cart table scrolls on phones; admin search waits 500ms and loses focus after add (arrow/Enter already work). Note is a full card. Amount Received is blank with a fill-total icon button. Status defaults Pending. | Make Customer optional with a selectable “Walk-in customer (optional)” choice (not just a placeholder, so it can be cleared again) and no required marker; label the existing fill-total button “Paid in full” (it already copies the live total in one tap); put Note under a native More options disclosure. Shared search batch fixes debounce/focus; mobile cart/steppers stay H5. Keep status/stock rules. | Low |
| **Sale edit** | Same shared cart/search issues. Payment method is readonly; sticky actions; Note card visible. | Inherit the shared search fix. Keep readonly payment method and audit behavior. No separate Note batch. | Low (keep) |
| **Sale details** | 8 header actions: Back, Audit History, Print Receipt, Print, Save PDF, Edit, Payments, Add Payment (when due). Print and Save PDF both point to `sales.pdf`; Print Receipt points to the receipt route. No Create Return shortcut. | Dedupe Print / Save PDF into one “Print / PDF” link; keep Print Receipt, Audit History, payment actions, and Edit. No inline payment drawer or Create Return shortcut now. | Low |
| **Sale payments list/create/edit** | Add Payment opens a drawer page (reload). Amount is blank with a due-fill button; date=today, method=Cash. Footer not sticky. Store/update redirect to Sales list, losing sale/Utang context. | Prefill Amount = full due on create (still editable); make the form footer sticky; remember the internal previous URL on create/edit (host-checked) and return there after store/update, with `sales.index` fallback. Keep ledger reconciliation, audit reason, and direct-POST behavior. | Low |
| **Quotations list/create/edit** | Shared cart/search friction; channel/customer/date/status; Note card; sticky save. | Inherit the shared search fix; keep B2C/B2B channel switch and pricing. No separate Note batch. | Low (keep) |
| **Quotation details** | Print and Save PDF duplicate the same `quotations.pdf` route; Edit is primary for unconverted; Send Email and Make Sale are secondary; converted shows View Sale. | Dedupe Print / Save PDF; keep current action priority and converted state. | Low |
| **Quotation → Sale** | Summary card shows reference/customer/date; form repeats editable Customer and Channel; Amount Received is blank with fill-total; status defaults Pending; Note card. | Keep defaults (Pending; blank paid with fill-total). Do not force Completed or prefilled full payment here because stock posts at Completed; no Low batch. | Low (keep) |
| **Purchases list / create / edit / show** | Row actions: Payments, Add Payment (when due), Edit, View, Delete. Create status defaults Pending while the hint says stock increases at Completed; supplier is required; Note card; cart table on mobile. Show duplicates Print/Save PDF. | Keep Pending default (safer for accidental saves; changing it changes stock posting). Dedupe Print / Save PDF on show; inherit shared search fix. Supplier quick-add stays H4. | Low |
| **Purchase payments list/create/edit** | Same as sale payments: page-load drawer, blank amount with due-fill, redirect to Purchases list after save, non-sticky footer. | Prefill full due on create; sticky footer; return to the previous internal page captured on create/edit, with `purchases.index` fallback. Keep ledger/audit behavior. | Low |
| **Sale Return create / edit** | Original Sale is an optional plain select capped at 100 recent non-Void sales; customer is a required combobox; server rejects a linked sale whose customer differs. Condition/restock defaults are Resellable/Yes. Status defaults Pending, but stock is restored only at Completed when resellable and restock=Yes. Note card; cart table on mobile. | No Low batch. Keep defaults and the server customer-match rule. Searchable Original Sale, default Completed, and line preload are not included; remaining-quantity line preload is High (H5). | Low (keep); High (preload) |
| **Purchase Return create / edit** | Supplier required; Status defaults Pending; stock is deducted when status is Shipped or Completed. There is no original-purchase field. Payment Method includes Cash/Credit Card/Bank Transfer/Cheque/Other; Note card; mobile table. | No Low batch. Keep defaults and current supplier/cart flow. Adding an original-purchase link and preloading lines is a separate High feature (H5). | Low (keep); High (preload) |
| **Returns details & actions** | 6–7 row buttons; Print and Save PDF duplicate the PDF route; payment links open a page-load drawer and return to the returns list after save. | Dedupe Print / Save PDF. Keep other actions and existing return-payment behavior (optional later, not in Low batches). | Low |
| **Returns payments** | Same page-load drawer, blank amount with due-fill, redirect to returns list, non-sticky footer. | No Low batch now. Reuse the Sale/Purchase payment pattern later only if wanted. | Low (keep for now) |
| **Customers list** | DataTable cards; actions Edit, View, Delete. No Utang shortcut in the row. | Keep. Customer details already links to Utang; no shortcut batch. | Low (keep) |
| **Customer create / edit** | Full page. B2C customers require Name, Phone, Email, City, Country (default Philippines), Address. B2B fields (Business Name, TIN, Credit Terms) are hidden for B2C and optional. Sticky save and Save & Add Another work. | Relax B2C requirements to Name + Phone, move Email/City/Address to More options, and add quick-add customer from Sale/Utang. Decide B2B required-field rules with the owner; do not add new B2B requirements silently. Needs validation/controller changes. | High (H4) |
| **Customer details** | Header: Back, Utang, Edit; contact fields and B2B details shown. | Keep. No New Sale shortcut batch. | Low (keep) |
| **Suppliers list / create / edit / show** | Actions Edit, View, Delete. Supplier requires Name, Email, Phone, City, Country, Address. Show has no New Purchase shortcut. | Relax supplier requirements to Name + Phone with optional contact fields, and add quick-add supplier inside Purchase. Skip the New Purchase shortcut batch. | High (H4) |
| **Utang index** | Search is a GET form with Search button and page reload; tabs reload; row action View utang; manual table/cards switch at 768px. | Keep GET search/tabs and the 768px layout. Live search without reload is not worth its complexity now. | Low (keep) |
| **Utang show** | Four stat cards stack one per row on phones; cards/tables switch at 768px. Add payment opens the payment page; payment history Edit opens the payment edit page. | Keep layout. Save from Add/Edit Payment returns to the Utang page through the Sale payment batch. No inline drawer. | Low (keep) |
| **Expenses list / create / edit** | Create/edit open as load-time drawers. Form is short: date today, auto reference, category, amount, details, Save & Add Another. Footer is not sticky; no cash source field; list actions Edit/Delete. | Make the drawer footer sticky; keep Today shortcut and amount warning. No quick-add category. Add explicit Cash Source (Drawer default / Outside cash) and persist it for shift/Z reconciliation as High (H3). | Low (footer); High (H3) |
| **Expense categories** | Inline create/edit drawers with name + optional description, already good. | Keep. No quick-add reuse batch. | Low (keep) |
| **Quotations / Sales / P&L / Payments / Purchases / Returns reports** | Start date, end date, filters, Apply Filters; Print and Export CSV beside Apply; no date presets. Sales, Purchases, Payments, and Return reports paginate; CSV scrapes the rendered table so paginated exports contain only the current page. Profit/Loss CSV is complete. Ask/Insights cards appear above reports. | Add server-computed preset chips (Today, 7D, 30D, This Month) to Sales and Profit/Loss reports; click sets dates and runs the report; custom dates and Apply remain. Keep Ask/Insights. Server-side full CSV for paginated reports is High (H7). | Low (two reports); High (H7) |
| **Audit History** | 7-filter GET form + Apply + Clear; DataTable below with mobile cards. | Keep read-only filters; no preset batch. | Low (keep) |
| **X-Reading / Z-Reading** | X: terminal + date + View, Z link. Z: terminal + date + Actual Cash + Actual E-Wallet (prefilled expected) + Close; history table has 9 columns (no mobile cards); empty row is plain text; no variance confirmation. | Keep X-Reading and prefilled expected values. On Z-Reading, show the existing confirm modal with cash/e-wallet variance when either variance is not zero; replace the plain empty row with `x-ui.empty-state`. Keep the history table scrollable and the close append-only. | Low |
| **Settings** | One long page: 6 anchor buttons (General, POS, AI, Company, Mail, System), separate forms/cards, System info, Backup card, Quick Links. General/POS/Company/Mail buttons all say “Save Changes.” | Rename those four generic Save buttons to “Save General,” “Save POS,” “Save Company,” and “Save Mail.” Keep the single page and anchor nav; do not hide sections or change validation/env handling. | Low |
| **Units list / create / edit** | Add Unit and Edit open drawer pages with a reload; conversion preview and fields work. | Keep. No inline drawer conversion now. | Low (keep) |
| **Users / Roles / Profile** | Users create/edit full page with avatar and sticky actions. Roles has 77 permission checkboxes in 16 groups with search, selected-only filter, select-all visible, per-group select/clear, and selected count; sticky save. Profile has two forms with sticky bars. | Keep all three. No Roles change needed. | Low (keep) |
| **Currencies** | DataTable list; full-page create/edit; low-frequency setup screen. | Keep. | Low (keep) |
| **Auth (login / password reset)** | Dedicated card; desktop autofocus; Enter submits; password toggle/show behavior. | Keep. | Low (keep) |
| **Launcher (Home)** | Hero with Open POS/Dashboard/Reports, snapshot stats, `/` module search, grouped module cards. Sidebar repeats navigation as a second access path. | Keep. | Low (keep) |
| **Dashboard** | Quick actions Product/Sale/Open POS; health card; analytics/workspace; low stock and recent transactions; POS/Sync card. | Keep. | Low (keep) |
| **Global shell / DataTable / forms** | Sticky header, mobile drawer nav, desktop page title; DataTable search/filter/sort/rows-per-page + mobile cards; forms have inline validation, error summary, sticky save on most pages. Gaps: desktop DataTable actions are 40px and tables are 860px min-width; DataTable cards appear only below 768px; cart/search controls are 40px; detail headers duplicate Print/PDF. | Raise cart quantity/price controls and DataTable desktop action controls to 44px; show DataTable shells as cards through 1023px (manual tables keep their 768px markup unless separately edited); search batch raises “Other units” pills to 44px; Held Sales batch raises its desktop buttons to 48px. | Low |

---

## 2. Shared Reusable UI Components

Keep the existing primitives (`x-ui.drawer`, `x-ui.combobox`, `x-ui.card`, `x-ui.datatable`, `x-ui.confirm-modal`, `x-ui.empty-state`, `x-ui.stat`) and `.admin-sticky-actions`. Do not build a second drawer, modal, table, or combobox implementation.

| Component | What it does | Where it is used first | Guardrails |
|---|---|---|---|
| **Existing primitives only** (no new wrapper) | Sticky drawer footers reuse the existing `.admin-sticky-actions` utility pattern directly in the expense drawer views; Held Sales typed reasons use the existing confirm modal `data-confirm-reason`; payment return context uses controller redirects, not a new UI component. | Expense drawers, Held Sales, Sale/Purchase payments. | No markup/JS framework added; existing focus, escape, validation, and confirm behavior stays. |
| **New: `<x-ui.date-presets>`** (`resources/views/components/ui/date-presets.blade.php`) | Renders server-computed Today / 7D / 30D / This Month chips for Livewire report filters; clicking sets `start_date`/`end_date` and calls `generateReport()`. Custom date inputs and Apply remain. | Sales report and Profit/Loss report (created in the same batch). | Compute dates in the app timezone (`settings()->timezone` / `config('app.timezone')`), not browser UTC. Do not change report queries or pagination. |
| **Not building now** | Row-action overflow wrapper, quick-add select/drawer helper, touch-stepper component, sticky-footer wrapper, filter-bar component, or a POS helper module. | — | Desktop DataTable `overflow-x-auto` would clip dropdown menus; mobile cards already wrap actions. Quick-add and steppers need bigger contract work (H4/H5). POS helpers stay in `resources/js/pos/main.js`. |

**Not recommended:** a new CSS framework, a second modal/drawer library, replacing Livewire/DataTables, or building shared wrappers for one-off views.

---

## 3. Recommended Execution Order (Low batches, 1–3 files each)

Run these one batch at a time. **No batch edits a file used by another batch or requires code from another batch.** Paths are relative to the repo root. Each Low batch keeps the existing invariants and requires no schema change.

### Priority A — POS and shared speed

**Batch 1 — POS search, direct add, and wedge scanner (Low, 1 file)**
- `resources/js/pos/main.js`
- Auto-focus `[data-input="search"]` when the Search/Numpad sheet opens; support Enter to add the first/exact match.
- For a product with only one unit option and no decimal quantity, tapping a search result adds qty 1 directly with the existing `addProductToCart` path and keeps the search sheet open for the next item. Open the item sheet only for multi-unit or decimal units. Keep the item sheet for cart-row edits.
- Add a global keyboard-wedge scanner buffer when no input/textarea/select/contenteditable is focused and no sheet blocks it: collect rapid keystrokes until Enter, respect `scan_cooldown_ms`, ignore slow typing, and call existing `handleScanCode`.
- Focus Beneficiary Name after choosing a Senior/PWD template.
- Rename the local cart action label from “Hold” to “Park” (aria-label “Park cart on this device”); keep the same local park/resume behavior.
- No quick qty chips, no dock icon cleanup, no payment payload/tender changes.
- Check: JS build/tests (`npm run test:js`, `e2e/pos.spec.js` POS flows) and verify existing sale payload still includes `client_uuid` and Utang `customer_id` behavior.

**Batch 2 — Held Sales wording & guardrail (Low, 1 file)**
- `Modules/Sale/Resources/views/pos/held.blade.php`
- Clarify this page shows server-held sales, not carts parked on a device; change “Resume a parked checkout” and “Parked Checkouts” copy to match.
- Add `data-confirm-reason="Explain why this held sale is being voided"` to the Void buttons/forms so the existing confirm modal collects a typed reason and overwrites the hidden `reason` input. Keep the server `reason` validation and existing hidden fallback value.
- Change desktop Resume/Void buttons from `min-h-[40px]` to 48px so they match mobile.
- Check: desktop and mobile render; void with empty reason is blocked by the modal; valid reason submits.

**Batch 3 — Touch targets and DataTable tablet cards (Low, 3 files)**
- `resources/sass/app.scss`
- `resources/views/livewire/includes/product-cart-quantity.blade.php`
- `resources/views/livewire/includes/product-cart-price.blade.php`
- Raise cart quantity/price inputs and update buttons from 40px to 44px minimum.
- Raise the DataTable desktop action override (`.admin-datatable-shell table.admin-datatable td .admin-row-actions a/button` and `.btn`) from 40px to 44px minimum.
- Change the DataTable shell mobile-card media query from `max-width: 767px` to `max-width: 1023px` so DataTable shells use cards on tablets. This also moves the adjustment-table mobile styles in that media block to 1023px. Manual tables (Utang, Held Sales, reports, detail pages) still use their own Tailwind 768px classes.
- Check: `npm run build`; visual check at 390px, 820px, 1024px for DataTable cards and cart controls.

**Batch 4 — Admin product search debounce, pills, and focus (Low, 2 files)**
- `app/Livewire/SearchProduct.php`
- `resources/views/livewire/search-product.blade.php`
- Reduce debounce from 500ms to 200ms; raise “Other units” pills from 40px to 44px.
- After selecting a product, dispatch a light event (for example `focus-product-search`) from `selectProduct()` and listen with Alpine on the search wrapper; refocus `#product-search` only on desktop (`min-width: 768px`) so mobile keyboards do not pop up. Keep the existing `productSelected` event and ProductCart listeners unchanged.
- Do not rebuild arrow-key/Enter handling already in `app.js`.
- Check: product search on Sale create at desktop and phone widths; selection still adds the product to the cart.

### Priority B — Product and Sale create

**Batch 5 — Product single-screen form (Low, 1 file)**
- `Modules/Product/Resources/views/products/_form.blade.php`
- Remove the 4-step wizard wrapper, step bar, `data-step` sections, and step controls; do not need `app.js` changes (`initSteppers` returns when no steps exist).
- Lay out one focused screen: Basic (Name, Code, Category, Barcode Symbology), Pricing (Cost, Retail, margin previews), Stock & Unit (Quantity, Alert Quantity, Unit), and a native “More options” disclosure for optional B2B Wholesale Price/Minimum, Tax %, Tax Type, Note, and Images.
- Keep all required fields visible; keep sticky Cancel/Save actions, create-only Save & Add Another, edit-only Audit Reason, margin JS, and image dropzone.
- Check: create and edit validation, edit audit reason, image upload, margin/wholesale preview, and unit conversion hint.

**Batch 6 — Sale create walk-in customer, fill label, Note disclosure (Low, 1 file)**
- `Modules/Sale/Resources/views/create.blade.php`
- Remove the required marker from Customer and add a selectable “Walk-in customer (optional)” option (or a visible clear control) so a Walk-in sale can be saved and a previously selected customer can be cleared. `StoreSaleRequest` already allows `customer_id = null`.
- Relabel the existing fill-total icon button as “Paid in full” (keep its `data-fill-cart-total` behavior and aria-label) instead of adding a second control.
- Move the Note card into a native “More options” disclosure; keep status/payment defaults, sale-channel switch, shared search, and sticky Save unchanged.
- Check: walk-in sale saves with null customer; existing customer sale still saves; fill-total fills Amount Received; Note still submits.

### Priority C — Detail headers, payment context, expense footer

**Batch 7 — Detail header cleanup, part 1 (Low, 3 files)**
- `Modules/Sale/Resources/views/show.blade.php`
- `Modules/Purchase/Resources/views/show.blade.php`
- `Modules/Quotation/Resources/views/show.blade.php`
- Replace duplicate Print and Save PDF links (same PDF route) with one “Print / PDF” link. Keep Sale’s separate Print Receipt link. Keep Back, Audit History, Edit, payment actions, and Quotation’s existing Send Email / Make Sale / View Sale actions and priority.
- Check: each detail header at phone and desktop widths; links point to the same existing PDF route.

**Batch 8 — Detail header cleanup, part 2 (Low, 2 files)**
- `Modules/SalesReturn/Resources/views/show.blade.php`
- `Modules/PurchasesReturn/Resources/views/show.blade.php`
- Same Print / PDF dedupe; keep other actions unchanged.
- Check: both return detail headers at phone and desktop widths.

**Batch 9 — Sale payment prefill, sticky footer, and return context (Low, 2 files)**
- `Modules/Sale/Http/Controllers/SalePaymentsController.php`
- `Modules/Sale/Resources/views/payments/_form.blade.php`
- On create, prefill Amount with the sale’s full due (still editable); keep the existing due-fill button and edit audit reason.
- Make the form footer sticky inside the drawer scroll area (same pattern as `.admin-sticky-actions`).
- In `create()` and `edit()`, remember the previous internal URL in session (verify same host; ignore external URLs). After `store()`/`update()`, redirect to that URL when present, else `sales.index`. Leave `destroy()` unchanged. Direct POST tests that do not call `create()` still get `sales.index`.
- Keep `PaymentLedgerService` and validation rules unchanged.
- Check: focused ledger/audit tests (existing `sale-payments` redirect assertions should remain green), plus manual Add Payment and Edit Payment from Sale Details and Utang show returning to the same page.

**Batch 10 — Purchase payment prefill, sticky footer, and return context (Low, 2 files)**
- `Modules/Purchase/Http/Controllers/PurchasePaymentsController.php`
- `Modules/Purchase/Resources/views/payments/_form.blade.php`
- Same as Batch 9 for purchases: prefill full due on create, sticky footer, host-checked previous-URL redirect with `purchases.index` fallback. Keep ledger/audit rules and direct-POST behavior.
- Check: focused purchase payment and audit tests; manual flow from Purchase Details returns there.

**Batch 11 — Expense drawer sticky footer (Low, 2 files)**
- `Modules/Expense/Resources/views/expenses/create.blade.php`
- `Modules/Expense/Resources/views/expenses/edit.blade.php`
- Make the existing action row sticky at the bottom of the drawer scroll area using existing sticky-action utility classes. Keep date Today, amount warning, Save & Add Another labels, and edit Audit Reason.
- Do not add quick-add category or cash source (H3).
- Check: create/edit drawer at 390px with a short viewport; buttons stay reachable; Save & Add Another behavior unchanged.

### Priority D — Reports, Z-Reading, Settings

**Batch 12 — Report date presets for Sales and Profit/Loss (Low, 3 files)**
- New `resources/views/components/ui/date-presets.blade.php`
- `resources/views/livewire/reports/sales-report.blade.php`
- `resources/views/livewire/reports/profit-loss-report.blade.php`
- Add server-computed Today / 7D / 30D / This Month chips above the date fields; clicks use Livewire `$wire.set('start_date', ...)` / `$wire.set('end_date', ...)` then call `generateReport()`. Keep custom date inputs, Apply Filters, filters, pagination, Print, and Export CSV behavior unchanged; do not move Print/Export or change Ask/Insights cards.
- Other reports remain unchanged in this pass.
- Check: Sales and Profit/Loss preset chips set the correct dates in the app timezone and run the report; custom dates still validate.

**Batch 13 — Z-Reading variance confirmation and empty state (Low, 1 file)**
- `resources/views/reports/z-reading.blade.php`
- Add `data-confirm` to the close form and update its message when the inputs change: compute cash variance and e-wallet variance from the prefilled expected values; only set a non-empty confirm message when either variance is not zero. Let the existing confirm modal handle the confirmation; remove the attribute when variances are zero.
- Replace the plain “No Z-readings for this terminal yet.” row text with `x-ui.empty-state`.
- Keep prefilled expected values, existing terminal/date fields, history table scroll, and append-only server close unchanged.
- Check: zero variance closes without extra prompt (or uses the existing normal submit); non-zero cash or e-wallet variance shows the confirmation summary; empty state renders.

**Batch 14 — Settings save button labels (Low, 1 file)**
- `Modules/Setting/Resources/views/index.blade.php`
- Rename the four generic “Save Changes” buttons to “Save General,” “Save POS,” “Save Company,” and “Save Mail.” Keep separate forms, endpoints, anchor nav, and page layout; do not hide sections or change validation/env handling.
- Check: all five settings forms still submit to their existing endpoints.

### Check after any Low batch

- Run the smallest relevant check: asset build for CSS/JS changes; focused feature tests for controllers/validation; `npm run test:js` and `e2e/pos.spec.js` for POS changes.
- Visually check the changed screen at 390px, 820px, and 1280px (phone, tablet, desktop) without changing app data.

---

## Deliberately not recommended now

- **AJAX quick-add for product category, product unit, or expense category.** The category drawer reload edge case is real but rare, and safe inline option injection needs controller JSON, combobox internals, error display, and next-code handling. Not worth the complexity for setup screens.
- **Row-action overflow menus.** Desktop DataTable wrappers clip absolute dropdowns with their horizontal scroll; mobile cards already wrap actions. Payment return-context fixes the main payment-navigation pain.
- **Inline payment drawers on list/Utang rows, and merging local parked carts with server Held Sales.** Clear copy plus context-return fixes most confusion; a shared inline drawer or model merge is high risk for low gain.
- **Hiding Settings sections behind tabs.** Risks hiding validation errors and back-button state on a rarely changed page; clearer Save labels are enough.
- **Defaults that post stock automatically** (Purchase default Completed, Quotation→Sale default Completed and full paid amount, Return default Completed). Stock and ledger rules should not change through a default; keep explicit selection.
- **Report presets on all six reports, Utang live search, and Roles search/filter.** Sales and Profit/Loss validate the preset pattern first. Roles already has search and select-all controls. Utang GET search is acceptable.
- **New Sale / New Purchase shortcuts on customer, supplier, and detail pages.** Extra controller/query handling for one saved tap.
- **POS quick qty chips, dock icon cleanup, and unit quick-add.** Low daily value or extra UI; keep the POS surface focused.

---

## High-effort backlog (do not start without separate approval)

| ID | Item | Why High / what must be designed first |
|---|---|---|
| **H1** | POS customer on fully paid cash sales and B2B payer/TIN on receipts | The cached customer list, searchable picker, required-customer guard for Utang/due, and `customer_id` payload already exist. Extending linking to paid sales and B2B receipt/TIN output changes sync payload usage and receipt output; needs POS/sync/receipt tests and an owner decision on B2B rules. |
| **H2** | POS single-mode non-cash method pills | Changes payment method/credit/partial behavior in the offline payload; Store Credit must not be treated as cash; needs `SalePaymentService`/sync parity tests and refund/void checks. Keep Split for mixed tenders. |
| **H3** | Cash source segregation on expenses/purchases | Add explicit `cash_drawer` (default) vs `outside_cash`; requires migration, model/casts, controllers/requests, views, Audit/History, Analytics, Shift X/Z expected-cash reconciliation, and tests. Do not fake this with a front-end-only toggle. |
| **H4** | Minimal B2C customer / supplier quick-add from Sale, Purchase, Utang | Relax required fields (B2C Name + Phone; supplier Name + Phone), update Store/Update requests, add quick-add drawer with auto-select, handle old/validation errors, and preserve optional B2B fields. Decide any B2B required-field rules separately. |
| **H5** | Shared cart mobile cards/quantity steppers + return line preload | Add controlled increment/decrement Livewire actions reusing `ProductCart` normalization, stock limits, discount/wholesale/unit pricing, plus mobile card layout. Sale Return preload must enforce remaining quantities; Purchase Return has no original-purchase link, so adding one and preloading lines is a separate feature. Needs cart/pricing/return tests. |
| **H6** | Product multi-unit admin editor (`pc`/`pack`/`case`/`kg`) | UI + persistence for `product_units` with unit, conversion, B2C/B2B price, B2B min qty, and default row; must preserve `ProductUnitService`, POS pricing calculator, and audits. |
| **H7** | Complete CSV exports from paginated reports | Current `data-export-csv` scrapes the rendered DOM (one Livewire page). Add server-side export of all filtered rows with the same filters/permissions/timezone, and safe filenames. Profit/Loss is already complete as a single summary table. |
| **H8** | Stock Adjustment draft persistence | Keep selected products/qty/type through validation errors and network failure; requires Livewire/session draft and conflict checks. |

---

## Suggested approval decision

Approve **Batch 1–6 first** (POS search/direct-add/scanner, Held Sales wording/reason, touch targets/DataTable cards, admin search focus, single-screen Product form, Sale create walk-in/label/Note). These are Low-effort and give the largest daily reduction in taps without touching money math, stock posting, sync payloads, or permissions. Then approve Batches 7–14 in reviewable groups. Keep all High items for a separate phase with explicit tests.
