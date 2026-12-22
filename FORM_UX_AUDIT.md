# Form UX Audit & Modernization Proposals

Date: 2026-12-19
Project: `jade-pos`
Phase: 1 (read-only audit)
Status: Waiting for approval. No form code was changed.

## Scope and method

- Scanned all non-POS Blade views with forms: **48 files, 52 forms**.
  - Includes all Create/Edit forms, modal forms, Settings forms, Profile forms, and auth forms.
  - Field counts are approximate. They count visible main controls and named file inputs. Dynamic cart/adjustment rows are called out separately.
- Excluded POS checkout views and Dexie/offline sync code, as required.
- Checked controllers, Form Requests, entities, Livewire cart/search components, and shared UI components to confirm field names, validation rules, defaults, and current behavior.
- Read-only scan only. No route, controller, validation rule, field name, POS math, or view was edited before this document.

## Current baseline (already good)

- Shared `<x-ui.input>`, `<x-ui.select>`, `<x-ui.textarea>`, `<x-ui.button>`, `<x-ui.card>`, `<x-ui.badge>`, `<x-ui.datatable>`, and `<x-ui.confirm-modal>` exist.
- Most Create/Edit forms use `data-guard-unsaved` and the sticky `.admin-sticky-actions` bar.
- The app layout shows a server error summary (`[data-error-summary]`), and `app.js` focuses the first invalid field after validation failure.
- `x-ui.input/select/textarea` preserve `old()` input and render field errors.
- Submit loading state is managed in `app.js` through `setButtonLoading()`.
- Decimal and email inputs often have `inputmode`, and contact fields have some `autocomplete` attributes.

## Current baseline gaps

- Native `<select>` is used for all long lists: Customers, Suppliers, Categories, Units, Expense Categories, Roles, and Currencies. There is no searchable combobox.
- No drawer/bottom-sheet component exists. Modals only use `[data-modal]` hidden/flex.
- No `<x-ui.currency-input>`, `<x-ui.toggle>`, `<x-ui.dropzone>`, or `<x-ui.step-bar>` exists.
- Currency formatting is repeated as inline jQuery `maskMoney` blocks in 20+ views.
- Only `search-product` has `autofocus`. No form uses `enterkeyhint`, and no form supports `Ctrl/Cmd+S`.
- Most dropdowns and text fields have no helper text about formats, limits, or effects.
- No form has live margin, profit, stock delta, remaining balance, or unit conversion preview.
- No create form has `Save & Add Another`.
- Product uses Dropzone.js, Users use FilePond loaded from CDN inline, and Profile uses a native file input with the shared FilePond include. Upload UX is inconsistent.

## Critical findings found during the read-only scan

These are behavior defects or contract mismatches. They are listed here so the fix scope is clear before implementation.

| # | Finding | Evidence / impact |
|---|---|---|
| 1 | **Create order forms have no product picker.** | Sale, Purchase, Quotation, SalesReturn, and PurchasesReturn `create` views render `<livewire:product-cart>` but do **not** render `<livewire:search-product/>`. Their `edit` views do. Users cannot add products while creating these orders. |
| 2 | **Category "Add" button on Product create/edit does not open the modal.** | The button adds class `is-open` to `#categoryCreateModal`, but the modal uses `hidden`/`flex` with `data-modal`. `app.js` does not handle `is-open`. |
| 3 | **"Fill cart total" button uses a stale server value.** | Sale, Purchase, Quotation-to-Sale, SalesReturn, and PurchasesReturn create views render a static Blade value (`Cart::instance(...)->total()`) once. After Livewire adds or edits cart items, the button still fills the old total. |
| 4 | **Cart fields are hidden when settings flags are off, but requests require them.** | Store/Update requests for Sale, Purchase, Quotation, and both Returns require `tax_percentage`, `discount_percentage`, and `shipping_amount`. `product-cart` renders tax/discount inputs only when `enable_order_tax` / `enable_order_discount` are on, and renders hidden `shipping_amount` only when `enable_shipping` is on. Turning a setting off can break validation. |
| 5 | **POS settings checkboxes fail validation when unchecked.** | `StorePOSSettingsRequest` requires `enable_pos`, `enable_order_tax`, `enable_order_discount`, and `enable_shipping` as `required|boolean`. Unchecked checkboxes send no field. The controller supports `?? 0`, but validation likely rejects the missing field. The current view has no hidden `0` input. |
| 6 | **Company Address is required by server but not marked required in the form.** | `StoreInfoSettingsRequest` has `company_address => required`. The Settings view does not show `required` or `*`. `footer_text` is validated but not shown and is not saved in `SettingController@updateInfo`. |
| 7 | **SMTP password value is written into the HTML.** | `Settings/index.blade.php` uses `value="{{ old('mail_password', env('MAIL_PASSWORD')) }}"`. The label also shows raw `MAIL_*` names. `SettingController@updateSmtp` rewrites `.env` by string replace. Any password-masking change needs care so saving without typing does not erase the secret. |
| 8 | **Customer/Supplier placeholder value `0` can reach `findOrFail`.** | Purchase, Quotation, SalesReturn, and PurchasesReturn controllers use `findOrFail($request->supplier_id/customer_id)`, but the first option is `value="0"`. A combobox must force a real selection. Sale handles `0` as null. Keep field names unchanged. |
| 9 | **Unit form does not expose fields the controller already accepts.** | `UnitsController` validates `conversion_factor`, `base_unit_id`, `allow_decimal`, and `is_active`. The form only shows `name`, `short_name`, `operator`, `operation_value`. `operator` and `operation_value` are read from the request but are not in the validation array. POS unit conversion depends on these. |
| 10 | **Product form required fields vs request rules are not aligned.** | View marks `product_wholesale_price` and `product_minimum_purchase_as_wholesale` required, but they are not in `StoreProductRequest`/`UpdateProductRequest` rules. `product_order_tax` uses decimal step in the UI but is `integer` in validation. `product_stock_alert` uses `step="any"` but is `integer` in validation. Do not change validation rules without approval. |
| 11 | **Adjustment edit loads Livewire styles twice.** | `Modules/Adjustment/Resources/views/edit.blade.php` contains `@push('page_css') @livewireStyles @endpush` inside content, while `includes/main-css.blade.php` already outputs Livewire styles. |
| 12 | **Role views duplicate 76 permission checkboxes in 16 groups, including pre-existing value quirks.** | Both create and edit views are about 450 lines. Values include two `show_month_overview` checkboxes, Suppliers "Delete" using `delete_customers`, and Sales "View" using `show_suppliers`. Guardrail: do not fix values without separate approval because they affect permission behavior. |
| 13 | **Product multi-unit data exists for POS, but the admin form only edits the default unit.** | `product_units` stores per-unit conversion, B2C price, B2B price, and B2B minimum quantity. `ProductUnitService::syncDefaultUnit()` syncs only the default unit from the Product form. Extra unit rows are not editable in the admin form. |

## Recommended pattern summary

| Module / form | Current pattern | Fields (approx.) | Recommended form type |
|---|---|---:|---|
| Product Create / Edit | Full page, 3 cards + side note/images | 15 + up to 3 files | **Convert to Stepper / Progressive Disclosure** |
| Product Category Create | Modal | 2 | **Convert to Drawer / Bottom Sheet** |
| Product Category Edit | Full page | 2 | **Convert to Drawer / Bottom Sheet** (+ inline edit option) |
| Unit Create / Edit | Full page | 4 | **Convert to Drawer / Bottom Sheet** |
| Currency Create / Edit | Full page | 5 | **Convert to Drawer / Bottom Sheet** |
| Customer Create / Edit | Full page | 6 | **Keep Full Page** (compact); quick-create drawer from comboboxes |
| Supplier Create / Edit | Full page | 6 | **Keep Full Page** (compact); quick-create drawer from comboboxes |
| Expense Create / Edit | Full page | 5 | **Convert to Drawer / Bottom Sheet** |
| Expense Category Create | Modal | 2 | **Convert to Drawer / Bottom Sheet** |
| Expense Category Edit | Full page | 2 | **Convert to Drawer / Bottom Sheet** (+ inline edit option) |
| Sale Create / Edit | Full page + cart | 7 + cart controls + rows | **Keep Full Page** |
| Purchase Create / Edit | Full page + cart | 7 + cart controls + rows | **Keep Full Page** |
| Quotation Create / Edit | Full page + cart | 5 + cart controls + rows | **Keep Full Page** |
| Quotation → Sale Create | Full page + search + cart | 7 (+ hidden `quotation_id`) | **Keep Full Page** |
| SalesReturn Create / Edit | Full page + cart | 7 + cart controls + rows | **Keep Full Page** |
| PurchasesReturn Create / Edit | Full page + cart | 7 + cart controls + rows | **Keep Full Page** |
| Sale / Purchase / SalesReturn / PurchasesReturn Payment Create & Edit (8 forms) | Full page from detail/list | 6 (+ hidden parent id) | **Convert to Drawer / Bottom Sheet** |
| Stock Adjustment Create / Edit | Full page + Livewire product table | 3 fixed + 2 per row | **Convert to Drawer / Bottom Sheet** |
| User Create / Edit | Full page with image card | 7 / 5 | **Keep Full Page** |
| Role Create / Edit | Full page with 76 permission checkboxes | 1 + 76 | **Keep Full Page** |
| Profile Information / Password | Two full-page cards | 3 + 3 | **Keep Full Page** |
| Settings (4 forms on one page) | Full page sections | 2 + 5 + 5 + 8 | **Keep Full Page**, with section navigation and progressive disclosure |
| Auth Login / Register / Forgot / Reset / Confirm | Full-page card | 2 / 4 / 1 / 4 / 1 | **Keep Full Page** |

---

# Detailed audit by module

## 1. Product module

### Product Create and Product Edit

**Current pattern and fields**
- Full page with three main cards plus a right column: Basic Information, Pricing, Stock/Unit/Tax, Note, Product Images.
- 15 fixed controls: `product_name`, `product_code`, `category_id`, `product_barcode_symbology`, `product_cost`, `product_price`, `product_wholesale_price`, `product_minimum_purchase_as_wholesale`, `product_quantity`, `product_stock_alert`, `product_order_tax`, `product_tax_type`, `product_unit`, `product_note`, `document[]` (up to 3 images).
- Category create modal trigger is embedded beside the Category select.
- Uses jQuery `maskMoney` for Cost, Price, and Wholesale Price.
- Uses Dropzone.js for images and appends hidden `document[]` inputs.

**Top friction points**
- Every field is visible at once. On mobile the page is long, and optional Note/Images push the save bar far below pricing/stock fields.
- Category and Unit are native `<select>` elements. Both grow with data and are slow to scan on a phone.
- The Category "Add" button uses the old `is-open` class and does **not** open `#categoryCreateModal`.
- No live margin or profit feedback. A user can enter a sell price below cost without a warning.
- No live unit conversion preview or multi-unit price setup. The form edits only the default units, while POS uses `product_units`.
- Cost, Price, and Wholesale Price use global jQuery masking. Paste and mobile decimal entry can be awkward, and validation failures do not always restore the money mask cleanly.
- Wholesale fields are marked required in the view but are not validated by the Form Request. Tax Type/Tax rules are also inconsistent with the displayed inputs.
- Required `product_quantity` and `product_minimum_purchase_as_wholesale` start empty on create. Alert Quantity defaults to 0.
- No Warn before leaving if images are still uploading, and no "Save & Add Another".
- Category modal validation errors redirect to the product page with the modal closed and errors outside the modal.
- Image dropzone still uses `text-danger` in its remove label, and edit mode preloads existing images by appending hidden inputs.

**Recommended form type**
- **Convert to Stepper / Progressive Disclosure** for both Create and Edit. Use one `<form>` so all field names submit together:
  1. Basics: name, code, category, unit, symbology.
  2. Pricing: cost, price, wholesale price, wholesale minimum, live margin/profit, sell-below-cost warning, unit conversion preview.
  3. Stock & Tax: quantity, alert quantity, tax %, tax type.
  4. Optional: note and images.
- **Add Inline Edit** on the Products list/show for quick changes to `product_price` and `product_stock_alert`. This needs either a small approved quick-update endpoint or a lightweight edit drawer that uses the existing `products.update` contract. Existing `products.update` route and rules stay unchanged.
- For full multi-unit CRUD (multiple `product_units` rows), request separate approval because it needs backend persistence. For Phase 2, show the default-unit conversion preview and read-only synced unit price summary.

**Smart interaction upgrades**
- Auto-focus Product Name on desktop only. Do not auto-open the mobile keyboard.
- Searchable `<x-ui.combobox>` for Category (with "Add category" action that opens the fixed drawer/modal) and Unit (show `name | short_name`).
- Smart defaults on create: Unit = existing `pc` shortcut if available, Alert Quantity = 0, Tax = 0, Wholesale Price follows Price until the user edits it.
- Live gross margin % and peso profit from `product_cost` and `product_price`; warning when Price < Cost or Wholesale Price < Cost.
- Live barcode preview using the selected symbology and code (same generator as Product show).
- Live unit conversion example when the selected Unit has `conversion_factor` / `base_unit_id` (for example, "1 box = 12 pc").
- Client warning for duplicate Product Code when a lookup is approved; otherwise keep the server unique error and show it inline.
- Paste-friendly currency inputs with `inputmode="decimal"` and raw numeric submission via `<x-ui.currency-input>`.
- `Enter` moves to the next field on desktop, `Ctrl/Cmd+S` submits, and the step bar shows error markers.
- "Save & Add Another" on Create (resets form after success while keeping Unit/Category defaults).
- Category drawer/modal stays open after validation errors and shows `old()` values and field errors.

### Product Category Create and Product Category Edit

**Current pattern and fields**
- Create: modal with 2 fields (`category_code` auto-suggested as `CA_##`, `category_name`).
- Edit: full page with the same 2 fields.
- Both have server unique validation on `category_code`.

**Top friction points**
- Create is a modal, edit is a full page for the same 2-field object. This is inconsistent.
- Modal validation errors close the modal and show errors on the index page behind it.
- Category code is auto-generated on page load. Two users can see the same suggested code.
- No inline rename on the list. Editing a category takes a full page load.

**Recommended form type**
- **Convert to Drawer / Bottom Sheet** for Create and Edit.
- **Add Inline Edit** for Category Name on the index as an approved option.

**Smart interaction upgrades**
- Auto-focus Category Name when the drawer opens.
- Keep the auto-generated code default, but allow typing and show server duplicate errors inline.
- Reopen the drawer automatically when validation fails and preserve `old()` values.
- `Ctrl/Cmd+Enter` saves from the drawer.

### Unit Create and Unit Edit

**Current pattern and fields**
- Full page with 4 visible fields: `name`, `short_name`, `operator`, `operation_value`.
- Index uses a static table with separate Edit/Delete actions.

**Top friction points**
- Four small fields take a full page.
- `operator` is free text with hint `"e.g. * / + -"`. Invalid operators are not prevented in the UI.
- `operation_value` has no explanation or live example. Users cannot see what "1 kg = ?" will mean.
- Controller already validates and saves `conversion_factor`, `base_unit_id`, `allow_decimal`, and `is_active`, but the form does not show them. POS unit conversion and integer/decimal rules depend on them.
- No live conversion preview and no link to the units used by products.

**Recommended form type**
- **Convert to Drawer / Bottom Sheet** for Create and Edit.

**Smart interaction upgrades**
- Operator as a select/toggle with `*`, `/`, `+`, `-`.
- Base Unit as a searchable `<x-ui.combobox>` (exclude the current unit in edit mode).
- `allow_decimal` as `<x-ui.toggle>`; `is_active` as `<x-ui.toggle>` (send hidden `0`, checkbox `1`).
- Live conversion preview: "1 box = 12 pc" based on operator, operation value, base unit, or `conversion_factor`.
- Keep validation contract unchanged. Expose existing validated fields only if approved; do not add new rules without approval.
- Auto-focus Unit Name on open; `Enter` advances; `Ctrl/Cmd+Enter` saves.

### Currency Create and Currency Edit

**Current pattern and fields**
- Full page with 5 required fields: `currency_name`, `code`, `symbol`, `thousand_separator`, `decimal_separator`.
- Controller also accepts nullable `exchange_rate` but the view does not show it.

**Top friction points**
- Separator fields are plain text. Users must type invisible or easily confused characters.
- No live preview of how `1,234.56` will look with the selected symbol, position, and separators.
- Code is uppercased only on the server after save.
- Five small fields use a full page.
- `exchange_rate` is accepted by the controller but not editable. Adding it is optional and must be approved.

**Recommended form type**
- **Convert to Drawer / Bottom Sheet** for Create and Edit.

**Smart interaction upgrades**
- Live formatting preview using a sample amount (for example, `₱1,234.56` and `1.234,56 ₱`).
- Auto-uppercase `code` while typing; keep server rule unchanged.
- Quick presets or clear helper text for thousand/decimal separators; paste-friendly.
- Show optional Exchange Rate only if you approve it. The existing controller already accepts it.
- Auto-focus Currency Name; `Ctrl/Cmd+Enter` saves.

## 2. People module

### Customer Create and Customer Edit

**Current pattern and fields**
- Full page, one card, 6 required fields: `customer_name`, `customer_email`, `customer_phone`, `city`, `country`, `address`.
- Sticky action bar, unsaved guard, responsive 2/3-column grids.

**Top friction points**
- All 6 fields are required, including City, Country, and Address. The form has no defaults or recent values.
- Native text inputs only. City and Country rely on browser autofill; there is no suggestion list.
- No duplicate email or phone warning. Server rules do not enforce uniqueness either.
- Phone input is `type="tel"`, good, but no pattern or helper text for the preferred format.
- No "Save & Add Another" for repetitive customer entry.
- No quick-create path from Sale, Purchase, or Quotation forms. Users must leave the order to add a new customer.
- Validation failure preserves `old()` through components, but there is no inline fuzzy feedback before submit.

**Recommended form type**
- **Keep Full Page** for Create and Edit. The form is short enough for a full page.
- Add an optional quick-create **Drawer / Bottom Sheet** reusable from customer comboboxes in transaction forms, if approved.

**Smart interaction upgrades**
- Default active Country from the browser or last saved customer on Create if available; never block submission if empty.
- Searchable city/country suggestions or datalist if a local list is approved; keep free text allowed.
- Auto-focus Customer Name on desktop; `Enter` advances; `Ctrl/Cmd+S` submits.
- Normalize email to lowercase/trim in the UI; keep server validation unchanged.
- Duplicate warning for matching email/phone only if a lookup is approved; otherwise show server-side messages clearly.
- "Save & Add Another" on Create.
- Quick-create drawer from transaction comboboxes with the same field contract.

### Supplier Create and Supplier Edit

**Current pattern and fields**
- Same as Customer: full page, 6 required fields (`supplier_name`, `supplier_email`, `supplier_phone`, `city`, `country`, `address`).

**Top friction points**
- Same as Customer: all fields required, native inputs, no defaults, no duplicate warning, no save-and-add-another, no quick-create from Purchase/Purchase Return forms.
- Supplier selection is a native dropdown on Purchase/Purchase Return forms.

**Recommended form type**
- **Keep Full Page** for Create and Edit.
- Optional quick-create **Drawer / Bottom Sheet** from supplier comboboxes, if approved.

**Smart interaction upgrades**
- Same as Customer: smart country/address defaults, duplicate warning if approved, Save & Add Another, Enter/Ctrl+S, quick-create from transaction forms.

## 3. Expense module

### Expense Create and Expense Edit

**Current pattern and fields**
- Full page, 5 fields: readonly `reference` (`EXP` default), `date`, `category_id`, `amount`, `details`.
- Category is a native `<select>` from `ExpenseCategory::all()`.
- Amount uses jQuery `maskMoney`; date defaults to today.
- Sticky action bar and unsaved guard.

**Top friction points**
- Native Category select gets long and slow on mobile.
- Readonly reference shows `"EXP"` on create, which can look broken or editable. The model generates the real reference on create.
- Amount input starts empty, has no quick receipt-total helper, and masking is jQuery-based.
- No sanity warning for zero or negative amounts; backend only requires `numeric|max`.
- No "Save & Add Another" for frequent small expenses.
- Date defaults to today, but there is no "Yesterday" or relative shortcut for common entry.

**Recommended form type**
- **Convert to Drawer / Bottom Sheet** for Create and Edit (quick expense entry).

**Smart interaction upgrades**
- Auto-focus Category or Amount when drawer opens; show recent/frequent categories first if approved.
- Searchable `<x-ui.combobox>` for Expense Category.
- `<x-ui.currency-input>` with live formatted amount; warn on zero or negative amount before submit.
- Date defaults to today; add quick "Today" button.
- "Save & Add Another" on Create.
- `Ctrl/Cmd+Enter` saves from drawer; reopen drawer with `old()` on validation errors.

### Expense Category Create and Expense Category Edit

**Current pattern and fields**
- Create: modal with 2 fields (`category_name`, `category_description` optional).
- Edit: full page with the same 2 fields.
- Server unique validation on `category_name`.

**Top friction points**
- Same modal/full-page inconsistency as Product Category.
- Modal closes on validation errors; user must reopen it.
- Description is optional but takes a 3–4 row textarea, making the small modal taller.
- No inline edit on the list.

**Recommended form type**
- **Convert to Drawer / Bottom Sheet** for Create and Edit.
- **Add Inline Edit** for category name as an approved option.

**Smart interaction upgrades**
- Auto-focus Category Name; keep description collapsed as optional helper text if approved (field stays present).
- Reopen drawer on validation error and preserve old input.
- Show live character count near the 1000 max.

## 4. Sales, Purchases, Quotations, and Returns

The following transactional forms share one architecture: Blade form fields + `<livewire:product-cart>` + (on edit) `<livewire:search-product>` above the form. Keep all field names and POS pricing code intact.

### Sale Create and Sale Edit

**Current pattern and fields**
- Full page. 7 fixed fields: readonly `reference`, `customer_id`, `date`, `status`, `payment_method`, `paid_amount`, `note`.
- Cart section with dynamic line rows, conditional `tax_percentage`, `discount_percentage`, `shipping_amount`, hidden `total_amount`, and per-item price/quantity/discount controls.
- Create has no `<livewire:search-product/>`. Edit has it above the form.
- Uses `jquery-mask-money.js` and a static Blade total on the fill-total button.

**Top friction points**
- **Create form cannot add products** because the product picker is missing.
- Customer is a native `<select>`. Placeholder is `value="0"`.
- Payment method is a native `<select>` with only 4 options; acceptable, but can use the same styled select/combobox.
- Fill-total button uses a static initial total and is icon-only. After Livewire changes the cart, it fills the old value.
- Tax/discount/shipping controls are hidden when settings disable them, but request validation requires those fields.
- Search result list shows only name and code. It does not show stock, default unit, price, category, or alternate units.
- `search-product` auto-focuses on load, which opens the mobile keyboard immediately.
- Search has no keyboard arrow navigation, no exact-code/barcode Enter shortcut, no clear button, and uses a 500ms debounce.
- Empty cart says "Please search & select products!" but on create there is no search field to use.
- No live "Paid vs Total" feedback or change calculation preview.
- Product unit selector is not available in admin search results, even though `ProductCart::productSelected($product, $unitId = null)` already accepts a unit id.

**Recommended form type**
- **Keep Full Page** for Create and Edit.
- Add the product search card inside the Products section on Create as well as Edit.

**Smart interaction upgrades**
- Searchable `<x-ui.combobox>` for Customer. Require a real customer choice; keep `0` handling only as the backend allows.
- Add keyboard support to product search: Arrow Up/Down, Enter to add the highlighted or exact-code match, Escape to clear, clear button, and no mobile autofocus.
- Show stock, unit, price, and category in each result. If the product has extra `product_units`, show a unit picker and pass `$unitId` to `productSelected`.
- Live paid vs total preview and "change" preview beside `paid_amount`; keep all totals math in Livewire/POS services.
- Replace the static fill-total button with one that reads the current rendered `total_amount` value (or a data attribute updated by Livewire).
- Warn when discount is above subtotal or paid amount is above total, without changing backend math.
- Keep hidden fields with default `0` for tax/discount/shipping when settings hide the inputs, so validation still receives all required keys.
- Single sticky mobile action bar is already present. Keep cart totals visible near the submit bar.

### Purchase Create and Purchase Edit

**Current pattern and fields**
- Full page. 7 fixed fields: readonly `reference`, `supplier_id`, `date`, `status`, `payment_method`, `paid_amount`, `note`.
- Create status includes Pending / Ordered / Completed. Edit payment method and paid amount are readonly.
- Cart section with purchase costs and conditional tax/discount/shipping.
- Create has no `<livewire:search-product/>`; Edit has it above the form.

**Top friction points**
- **Create form cannot add products** because the product picker is missing.
- Supplier is a native `<select>` with `value="0"` placeholder. Supplier `findOrFail` is used on save.
- Fill-total button uses a static initial total and becomes stale after Livewire changes.
- Paid amount has `max: total_amount` on update but not on create. The UI does not explain the cap.
- Purchase prices use product cost by default. The user cannot see product selling price or margin impact while buying.
- Status controls whether stock changes (Completed adds stock). The form gives no helper explaining that effect.
- Conditional cart fields have the same validation mismatch as Sale.

**Recommended form type**
- **Keep Full Page** for Create and Edit.
- Add product search card on Create.

**Smart interaction upgrades**
- Searchable `<x-ui.combobox>` for Supplier, with quick-create drawer if approved.
- Live purchase total, paid-vs-total preview, and cap warning when paid > total.
- Show current product stock, unit, cost, and selling price in search results. Show margin impact or "below current sell price" hint where helpful.
- Helper text: "Stock increases when status is Completed."
- Fill-total reads current cart total.
- Add hidden defaults for conditional tax/discount/shipping fields.
- Same keyboard/barcode search support as Sale.

### Quotation Create and Quotation Edit

**Current pattern and fields**
- Full page. 5 fixed fields: readonly `reference`, `customer_id`, `date`, `status` (Pending/Sent), `note`.
- Cart section with dynamic line items and conditional tax/discount/shipping.
- Create has no product search card. Edit has search above the form.
- Request rules require `tax_percentage`, `discount_percentage`, and `shipping_amount` even though they are not top-level inputs.

**Top friction points**
- **Create form cannot add products** because the product picker is missing.
- Native Customer select.
- Conditional cart fields can be hidden while request validation requires them.
- No expiry or validity field exists; do not add one without a contract decision.
- No live total preview beside the cart summary on mobile when the summary is below line items.
- No quick "convert to sale" link while editing; conversion is a separate action.

**Recommended form type**
- **Keep Full Page** for Create and Edit.
- Add product search card on Create.

**Smart interaction upgrades**
- Customer combobox; product search keyboard/barcode support; current cart total.
- Hidden default `0` fields for disabled tax/discount/shipping.
- Live line-item margin preview if selling price is edited.
- Desktop `Ctrl/Cmd+S` submit.

### Quotation → Sale Create (`quotation-sales.create`)

**Current pattern and fields**
- Full page with separate Add Products search card above the form.
- 7 visible fields + hidden `quotation_id`: readonly `reference` (`SL`), `customer_id`, `date`, `status`, `payment_method`, `paid_amount`, `note`.
- Cart is preloaded from the quotation.
- Uses maskMoney and static fill-total total.

**Top friction points**
- Customer select defaults to `0` instead of copying the quotation's customer, even though the quotation is known.
- Fill-total uses a static initial total and gets stale after product changes.
- Search card is outside the form and far from the cart summary.
- Payment method has fixed options; status includes Shipped regardless of `enable_shipping` setting (unlike Sale Create).
- No clear indication of which quotation is being converted beyond breadcrumb.

**Recommended form type**
- **Keep Full Page**.

**Smart interaction upgrades**
- Prefill `customer_id` from the quotation (and use old input on validation failure).
- Show quotation reference/customer summary at the top.
- Fill-total reads current cart total.
- Reuse sale form smart upgrades: combobox, product search keyboard support, live totals.
- Respect shipping setting for status option only if approved; keep submitted values/contract intact.

### SalesReturn Create and SalesReturn Edit

**Current pattern and fields**
- Full page. 7 fixed fields: readonly `reference`, `customer_id`, `date`, `status` (Pending/Shipped/Completed), `payment_method`, `paid_amount`, `note`.
- Create has no product search. Edit has product search above the form.
- Cart instance `sale_return`; stock increases when status is Completed.
- Request rules require numeric `customer_id`, plus `tax_percentage`, `discount_percentage`, `shipping_amount`.

**Top friction points**
- **Create cannot add products** because search is missing.
- Customer select is native with `value="0"`. Store uses `Customer::findOrFail($request->customer_id)` when the ID is truthy; `0` becomes `N/A`; real selection is needed.
- Return statuses include Shipped; no helper explaining stock is restored only when Completed.
- Fill-total uses static initial total.
- Conditional cart fields mismatch validation.
- No link from a Sale to "Return items" prefill; user searches every product again.

**Recommended form type**
- **Keep Full Page** for Create and Edit.
- Add product search card on Create.

**Smart interaction upgrades**
- Customer combobox; product search keyboard/barcode support; show stock/unit/price.
- Helper: "Stock is added back when status is Completed."
- Fill-total reads current cart total.
- Hidden default `0` for disabled cart fields.
- Optional future shortcut: prefill from original sale if you approve a new flow; existing routes stay unchanged.

### PurchasesReturn Create and PurchasesReturn Edit

**Current pattern and fields**
- Full page. 7 fixed fields: readonly `reference`, `supplier_id`, `date`, `status`, `payment_method`, `paid_amount`, `note`.
- Create has no product search. Edit has search above form.
- Cart instance `purchase_return`; stock decreases when Completed.
- Request rules require numeric `supplier_id` plus cart fields.

**Top friction points**
- **Create cannot add products** because search is missing.
- Supplier is a native select with `value="0"`. Controller calls `Supplier::findOrFail` on save, so placeholder must never submit.
- No stock-reduction preview or helper.
- Fill-total uses static initial total.
- Conditional cart field mismatch with validation.

**Recommended form type**
- **Keep Full Page** for Create and Edit.
- Add product search card on Create.

**Smart interaction upgrades**
- Supplier combobox; product search keyboard/barcode support; stock/unit/price in results.
- Helper: "Stock is reduced when status is Completed."
- Fill-total reads current cart total.
- Hidden default `0` fields for disabled cart settings.

### Payment Create and Payment Edit forms (8 views)

Forms:
- Sale Payment Create / Edit
- Purchase Payment Create / Edit
- SalesReturn Payment Create / Edit
- PurchasesReturn Payment Create / Edit

**Current pattern and fields**
- Full page from a parent order detail/list link. 6 fields: readonly `reference`, `date`, readonly `due_amount`, `amount`, `payment_method`, `note`, plus hidden parent ID (`sale_id` / `purchase_id` / `sale_return_id` / `purchase_return_id`).
- Amount uses maskMoney; icon-only "fill full due amount" button sets amount to the static due amount.
- Payment method differs by module (Sale/SaleReturn: Cash, GCash, Store Credit, Other; Purchase/PurchaseReturn: Cash, Credit Card, Bank Transfer, Cheque, Other).

**Top friction points**
- Payment entry opens a full page even though it is a small 6-field task tied to one invoice; users lose the invoice context.
- The amount button fills the full due amount with no live "remaining balance after this payment" preview.
- No client warning when amount is zero/negative or greater than due.
- Date defaults to today on create, good.
- Reference is readonly and generated as `INV/...`; edit shows the existing reference.
- Duplicate payment template markup across 8 views; no shared partial/component.
- Native payment method select is acceptable for short lists.

**Recommended form type**
- **Convert to Drawer / Bottom Sheet** for all 8 Create/Edit payment forms, opened from the parent order detail or list.
- Reopen the drawer with `old()` input and errors after validation failure.

**Smart interaction upgrades**
- Show parent invoice reference, customer/supplier name, total, paid, and due in drawer header/summary.
- `<x-ui.currency-input>` for amount; quick "Pay full due" button; live "Remaining after payment" preview and warning if amount > due.
- Auto-focus Amount on open; `Enter` on desktop submits or moves to method; `Ctrl/Cmd+Enter` saves.
- Keep parent hidden IDs and field names unchanged.
- Optional "Save & Record Another" after saving from list; not needed from detail.

## 5. Stock Adjustment module

### Stock Adjustment Create and Stock Adjustment Edit

**Current pattern and fields**
- Full page. 3 fixed fields: readonly `reference` (`ADJ`, model regenerates on create), `date`, `note`.
- Above the form: `<livewire:search-product/>` card.
- Inside the form: Livewire product table with dynamic `product_ids[]` hidden inputs, `quantities[]`, `types[]` (`add` / `sub`), and a remove button per row.
- Approx. 3 fixed fields + 2 visible inputs per product row.

**Top friction points**
- A quick stock change needs a full page. There is no "Adjust stock" action from a Product list/show.
- Product search is in a separate card outside the form, so validation errors and form context feel split.
- Table shows current stock, but not the resulting stock after the entered delta. A subtraction can make stock negative with no warning.
- Mixed form/Livewire lifecycle: validation failure redirects and the product table state may be rebuilt; old values/rows not guaranteed.
- Edit view pushes `@livewireStyles` again.
- Reference field is readonly `ADJ` on create but server replaces it; same visual noise as other create forms.
- Remove button is red icon-only; quantity input has `min=1`, type select is clear.

**Recommended form type**
- **Convert to Drawer / Bottom Sheet** (suitable for quick single-product or few-product adjustments), with product search inside the drawer above the rows.
- Also **Add Inline Edit** from Product list/show for a single-product price/stock-alert/stock change if approved; keep existing `adjustments.store` contract.

**Smart interaction upgrades**
- Row-level live preview: current stock -> `+/- quantity` = resulting stock; warn when result is negative.
- Product search inside the drawer with barcode/Enter support and stock/unit display.
- Default quantity 1; type toggle `Add` / `Subtract` with clear signs.
- Auto-focus search when drawer opens on desktop only.
- Reopen drawer after validation errors; preserve rows if possible or clearly explain when rows reset.
- Remove duplicate `@livewireStyles` push in edit view.
- `Ctrl/Cmd+Enter` saves in drawer.

## 6. User and Roles module

### User Create and User Edit

**Current pattern and fields**
- Full page, two columns on desktop. Create: 7 controls (`name`, `email`, `password`, `password_confirmation`, `role`, `is_active`, `image`). Edit: 5 controls (`name`, `email`, `role`, `is_active`, `image`).
- Role is native select from Spatie roles excluding Super Admin. Status select uses values `1` Active and `2` Deactive.
- Image is a native file input upgraded by inline FilePond scripts loaded from unpkg CDN. Edit shows current avatar.
- Unsaved guard and sticky actions.

**Top friction points**
- Password fields have no show/hide toggle and no live match check. Minimum 8 characters is not shown in helper text.
- Status label has typo "Deactive"; values `1`/`2` are required by existing store/update code. Keep values; display label can be "Inactive" if approved.
- Role is native select; acceptable while roles are few, but a combobox is better if roles grow.
- FilePond CDN CSS/JS is duplicated inline on both pages. No shared uploader component.
- Create has no avatar preview before upload.
- No password reset option in admin Edit (may be intentional; do not add without approval).
- Native `is_active` select is better as a toggle, but must submit value `1` or `2` to keep current controller behavior. Do not switch to boolean without approval.
- No "Save & Add Another" for creating staff accounts.

**Recommended form type**
- **Keep Full Page** for Create and Edit.

**Smart interaction upgrades**
- Password visibility toggle and live "Passwords match / do not match" helper; show min length 8.
- Live email lowercase/trim; keep unique server error.
- Replace duplicated FilePond setup with `<x-ui.dropzone>`; keep `image` field name and FilePond upload contract.
- Role combobox only if role count grows; keep current option values.
- Status as an accessible two-state toggle sending `1` or `2` only if approved; otherwise keep styled select and fix label text.
- Auto-focus Name on create; `Enter` next; `Ctrl/Cmd+S` submit.

### Role Create and Role Edit

**Current pattern and fields**
- Full page. Logical fields: `name` + `permissions[]` (76 checkboxes in 16 groups).
- Includes "Give All Permissions" checkbox and permission search input.
- Both views are duplicated and about 450 lines each.

**Top friction points**
- 76 checkboxes make a very long page on mobile, especially when many are checked.
- Group cards have no per-group "select all" control. To grant one module, user must tap many boxes.
- "Give All Permissions" affects all checkboxes including ones hidden by search. This can surprise users.
- Search hides labels/groups but there is no selected-count summary or "show only selected" mode.
- Duplicate/misnamed permission values exist in the view (see Critical finding 12). Do not change values without separate approval.
- Create and edit views duplicate the whole permission list; maintaining both is slow and error-prone.
- No sticky save bar visible while deep in permissions? Sticky bar exists, but selected count is not shown near it.

**Recommended form type**
- **Keep Full Page** (complex permission matrix; not suitable for a small drawer).
- Extract the duplicated permission list into a shared Blade component/partial without changing any field names or values.

**Smart interaction upgrades**
- Add per-group select-all and clear; show selected count per group and total selected count near sticky save bar.
- Scope global "Give All" to visible/filtered permissions or clearly label "Select all 76"; do not silently affect hidden rows.
- Add "Show selected only" filter.
- Search keeps group context and shows match count.
- Preserve existing permission values and backend validation; flag duplicate value bugs for separate decision.
- `Ctrl/Cmd+S` submit from sticky bar.

### Profile Information and Change Password

**Current pattern and fields**
- Full page with two separate forms inside `<x-ui.card>` cards.
- Profile form: 3 controls (`image`, `name`, `email`). Password form: 3 controls (`current_password`, `password`, `password_confirmation`).
- Both use unsaved guard and sticky actions. Profile image uses native file input plus shared FilePond script include.

**Top friction points**
- Avatar input looks different from Users uploader and Product dropzone. No consistent preview/remove control.
- Password fields have no show/hide toggles, no live match feedback, and no helper text for min 8.
- Two separate Cancel links both go to Home, which can discard entered changes in both forms without clear explanation.
- Separate unsaved guard on each form is good, but saving one form leaves dirty state on the other.
- No success/error placement near each card beyond global flash/error summary.

**Recommended form type**
- **Keep Full Page** for both forms.

**Smart interaction upgrades**
- Use `<x-ui.dropzone>` for avatar with preview and remove; keep `image` field name and upload contract.
- Password show/hide, live match check, helper "At least 8 characters".
- Keep two separate forms/routes unchanged. Make Cancel context clear ("Back to dashboard") or remove one Cancel if approved.
- `Ctrl/Cmd+S` submits the focused form.

## 7. Settings and Currency

Currency forms are covered in the Catalog section. Settings has 4 separate forms on one page.

### General Settings form

**Current pattern and fields**
- Full-page card with 2 required selects: `default_currency_id`, `default_currency_position`.
- Save button inside card.

**Top friction points**
- Currency list is native `<select>`.
- No preview of how currency position affects amounts.
- Separate Save button per card; edits in other cards are not saved.

**Recommended form type**
- **Keep Full Page** (section of Settings).

**Smart interaction upgrades**
- Currency as `<x-ui.combobox>` if list grows.
- Live sample preview using the selected currency and position.
- Keep separate form route (`settings.update`) and field names unchanged.

### POS Settings form

**Current pattern and fields**
- Full-page card with 4 checkbox rows (`enable_pos`, `enable_order_tax`, `enable_order_discount`, `enable_shipping`) and 1 select (`pos_redirect_route`).
- Save button inside card.

**Top friction points**
- Unchecked checkboxes send no value; request rules require all four fields as `required|boolean`. This can fail validation when a toggle is off.
- Checkboxes look like large rows but are not proper switch controls; no immediate dependency hints.
- When `enable_shipping` or order tax/discount is off, sale/purchase forms hide fields that their validation still requires (related Critical findings 4 and 5).
- `pos_redirect_route` uses developer-friendly option labels ("Sale Invoice Full") without explaining what user sees.

**Recommended form type**
- **Keep Full Page** (section of Settings).

**Smart interaction upgrades**
- `<x-ui.toggle>` with hidden `value="0"` input before checkbox `value="1"` so every key submits `0` or `1`; satisfies existing `boolean` validation.
- Helper text under each toggle explaining which forms are affected.
- Redirect option helper text; searchable combobox is optional since list is short.
- Keep field names and route unchanged.

### Company Information form

**Current pattern and fields**
- Full-page card with 5 visible controls: `company_name`, `company_email`, `company_phone`, `notification_email` (all required), `company_address` (shown as optional, server required), plus Save button.
- Request also validates optional `footer_text`, but view has no field and controller updateInfo does not save it.

**Top friction points**
- Company Address is required by server but has no required indicator or `required` attribute. Users discover the error only after submit.
- `footer_text` is in validation but missing from the form and ignored by controller. Do not add unless backend change is approved.
- Company phone is `type="tel"` with good inputmode; address is a small 2-row textarea.
- No preview of company details as they appear on receipts/invoices.
- Multiple independent Save buttons make it unclear which card changed.

**Recommended form type**
- **Keep Full Page** (section of Settings).

**Smart interaction upgrades**
- Mark Address required in the UI and preserve `old()`; keep server rule unchanged.
- Live invoice/receipt header preview using name, phone, email, address.
- Consider footer_text only if you approve a backend save change (currently unused by controller).
- Save button state feedback per card.

### Mail Settings form

**Current pattern and fields**
- Full-page card with 8 controls: `mail_mailer`, `mail_host`, `mail_port`, `mail_username`, `mail_password`, `mail_encryption`, `mail_from_address`, `mail_from_name`.
- Labels are raw env names (`MAIL_MAILER`, `MAIL_HOST`, etc.).
- Values prefilled with `env('MAIL_*')`; password is a password input but its real value is in HTML.
- Save button updates `.env` through string replacement in `SettingController@updateSmtp`.

**Top friction points**
- Raw env names are not user-friendly labels.
- Real SMTP password is placed in the page value. Security and logic risk.
- No test-email action or connection hint; no grouping between server and sender settings.
- `mail_encryption` is free text instead of a clear select (`tls`, `ssl`, blank).
- `mail_mailer` free text; common values are `smtp`, `sendmail`, `log`.
- `mail_port` is number input but no common defaults/hints (587 TLS, 465 SSL).
- Saving an empty password could overwrite `.env` because controller writes request value directly. Password masking needs backend approval.

**Recommended form type**
- **Keep Full Page**, with server settings and sender settings as two subsections (progressive disclosure).

**Smart interaction upgrades**
- Friendly labels with env name as helper text (for example, "SMTP Host" + `MAIL_HOST`).
- Encryption as select with `tls`, `ssl`, and blank; keep field name and nullable rule.
- Mailer suggestions via combobox/datalist (`smtp`, `sendmail`, `log`); keep free text allowed.
- Port helper text and inputmode numeric.
- Password show/hide button. Do **not** change password value/masking behavior without an approved backend change, because `updateSmtp` writes the submitted value and uses string replacement.
- Consider a "Send test email" button only if a backend endpoint is approved.
- Ctrl/Cmd+S submit; clear per-card save message.

## 8. Auth forms (included for completeness)

### Login
- Pattern: full-page card, 2 fields (`email`, `password`). Has show/hide password and inline spinner; native `HTMLFormElement.submit.call()` disables fields.
- Friction: no `enterkeyhint="done"` on password; no `autofocus` on email; 3-second forced re-enable timer may re-enable button if navigation is slow.
- Recommended: **Keep Full Page**.
- Smart: add `enterkeyhint="next"` on email and `"done"` on password; desktop autofocus email; keep existing `#login` and field names for E2E.

### Register
- Pattern: full-page card, 4 fields (`name`, `email`, `password`, `password_confirmation`).
- Friction: no password visibility toggle or live match helper; no helper for password minimum; classic auth form fields handled inline rather than shared components.
- Recommended: **Keep Full Page**.
- Smart: show/hide password, live match feedback, enterkeyhint flow, autocomplete attributes already correct.

### Forgot Password (`passwords/email`)
- Pattern: full-page card, 1 field (`email`).
- Friction: no autofocus/enterkeyhint; minimal helper text.
- Recommended: **Keep Full Page**.
- Smart: autofocus desktop, `enterkeyhint="send"`, helper text.

### Reset Password (`passwords/reset`)
- Pattern: full-page card, 4 named controls: hidden `token`, visible `email`, `password`, `password_confirmation`.
- Friction: no show/hide, no live match helper, token hidden but handled as form field; inline Blade conditional bug `{{ false ? ... }}` in confirmation input class is harmless but dead code.
- Recommended: **Keep Full Page**.
- Smart: show/hide, live match, enterkeyhint.

### Confirm Password (`passwords/confirm`)
- Pattern: full-page card, 1 field (`password`).
- Friction: no show/hide toggle; no autofocus/enterkeyhint.
- Recommended: **Keep Full Page**.
- Smart: show/hide, autofocus desktop, `enterkeyhint="done"`.

## 9. Shared component proposals for Phase 2

These are the shared building blocks needed for the approved changes. Existing component APIs stay compatible.

### `<x-ui.input>`
- Add props for `inputmode`, `enterkeyhint`, `autocomplete`, `prefix`, `suffix`, `helper`, `feedback`, and password visibility toggle.
- Default `aria-required="true"` when `required`.
- Link helper text with `aria-describedby`; link errors when both exist.
- Keep existing `old()` and error behavior.
- Auto-focus only on desktop via JS media check where requested.

### `<x-ui.combobox>`
- Searchable dropdown for long lists; renders a hidden input with the original field name for normal form submission.
- Keyboard support: type to filter, Up/Down, Enter, Escape; clear button.
- Mobile: bottom-sheet list with 48px options.
- Supports server validation errors and `old()` values.
- First use: Category, Unit, Customer, Supplier, Expense Category, Currency; optional Role and Base Unit.
- Option lists are server-rendered or loaded from existing data; no heavy package.

### `<x-ui.currency-input>`
- Visible formatted money input plus hidden raw numeric input with the original field name, so Laravel validation and POS requests still receive plain decimal values.
- Uses currency symbol, position, thousand separator, and decimal separator from `settings()`.
- `inputmode="decimal"`, select-all on focus, paste-friendly.
- Replaces inline jQuery `maskMoney` on Product, Expense, Sale/Purchase/Quotation/Return, and Payment forms. Do not change Livewire pricing math or `total_amount` hidden values.

### `<x-ui.drawer>`
- Accessible bottom sheet on mobile / side drawer on desktop.
- Focus trap, Escape and backdrop close, restore focus, body scroll lock.
- Sticky header and footer; footer holds Cancel/Save.
- Reopens on server validation errors with `old()` input.
- Used for Category, Unit, Currency, Expense, Payment, and Adjustment forms if approved.

### `<x-ui.toggle>`
- Visual switch with hidden `0` input plus checkbox `1`, or explicit on/off values where a controller expects `1`/`2`.
- 48px target, label + helper text, keyboard focus ring.
- Used for Settings POS flags, Unit `allow_decimal` / `is_active`, and User status only if controller contract is preserved.

### `<x-ui.dropzone>`
- Shared uploader with preview, remove, max count/size, error state.
- Wrap existing upload endpoints; keep current field names (`document[]` for Products, `image` for Users/Profile).
- Product: max 3 JPG/JPEG/PNG, 1MB each, existing `dropzone.upload` / `dropzone.delete` behavior.
- Users/Profile: single PNG/JPG up to 500KB using existing FilePond route contract.
- Remove inline CDN duplication and inconsistent upload widgets.

### `<x-ui.step-bar>`
- Accessible step navigation for Product create/edit stepper.
- Shows completed steps, current step, and error markers.
- All steps stay inside one `<form>` so all fields still submit on final action.

## 10. Cross-cutting smart interaction plan

1. **Inline feedback and error recovery**
   - Keep layout error summary and first-invalid focus.
   - Add blur/input messages for required, numeric, email, min/max, and max length hints where they match existing rules.
   - Drawer forms reopen with errors and old values.
   - Preserve all `old()` input.

2. **Calculated helpers**
   - Product: gross margin % and profit; warnings for price below cost and wholesale below cost.
   - Purchase/Sale/Quotation/Return cart: live totals, paid vs total, warning for discount above subtotal or paid above total.
   - Adjustment: current stock -> new stock delta preview; warning for negative result.
   - Unit/Product: live conversion example using existing conversion factor/operator.
   - Payment: remaining balance after payment.

3. **Duplicate and sanity warnings**
   - Product Code duplicate (server unique rule stays authoritative).
   - Category code/name and Expense Category name duplicate messages from server; optional client lookup only if approved endpoint exists.
   - Customer/Supplier duplicate email/phone warning only if a lookup endpoint is approved; do not change validation rules.
   - Payment amount <= 0 or > due warning; Product price < cost warning; Adjustment negative stock warning.

4. **Keyboard and mobile behavior**
   - 48px minimum touch targets for all controls and actions.
   - `inputmode="decimal"` on money/numeric decimals, `inputmode="numeric"` on whole numbers, `type="tel"` on phones, `inputmode="email"`/`type="email"` on email, `enterkeyhint="next"` on normal fields and `"done"` on final fields.
   - Desktop `Enter` advances safely; `Enter` on final action submits or moves to save; `Ctrl/Cmd+S` submits the focused/active form.
   - Avoid mobile autofocus on search fields so the keyboard does not cover the form immediately.
   - Keep existing sticky bottom actions; ensure they do not cover the last field or drawer footer.

5. **Submission and recovery**
   - Keep loading spinner and disable submit to prevent double submissions.
   - Add `Save & Add Another` on Products, Expenses, Customers, and Suppliers create forms if approved.
   - Keep unsaved-change guard on edit/complex forms. Draft autosave is proposed only as an optional follow-up if you approve a storage approach; not required for Phase 2 baseline.

## 11. Functional fixes that need approval before form work

These fix existing broken behavior and contract mismatches. They must be included in Phase 2 approval because they change current forms/scripts, though they do not change route names, field names, or validation rules:

1. Fix Category Add button on Product create/edit to use the modal/drawer open contract.
2. Add `<livewire:search-product/>` to Sale, Purchase, Quotation, SalesReturn, and PurchasesReturn create views.
3. Replace static "Fill cart total" with a live current total value.
4. Add hidden `0` inputs for cart fields hidden by settings flags (`tax_percentage`, `discount_percentage`, `shipping_amount`) so requests keep required keys.
5. Add hidden `0` inputs to POS setting toggles so unchecked state submits `boolean` `0`.
6. Mark Company Address required in the Settings UI (server rule already requires it).
7. Remove duplicate `@livewireStyles` push in Adjustment edit.
8. Keep placeholder `0` from submitting as Customer/Supplier selection by forcing a real choice in comboboxes (without changing field names or validation rules).
9. Keep legacy permission values unchanged unless separately approved.

## 12. Proposed Phase 2 commit batches (after approval)

One module per commit, as requested. Each batch ends with `php vendor/phpunit/phpunit/phpunit --colors=never` and `npm run build` passing with exit `0`.

1. Shared form components and JS helpers (`x-ui.input` enhancements, combobox, currency input, drawer, toggle, dropzone, step bar, keyboard/enterkeyhint/loading validation helpers) — no behavior change to existing forms except compatible enhancements.
2. Product module: Product stepper + inline edit hook, Product Category drawer/edit, Unit drawer/edit, Currency drawer, Product search/picker fixes + cart fill-total fix (shared transaction fix can be included here or in a transaction batch).
3. People module: Customer/Supplier forms with comboboxes, Save & Add Another, optional quick-create drawers.
4. Expense module: Expense drawer/edit, Expense Category drawer/edit.
5. Sales module: Sale Create/Edit, Sale Payment drawer/edit, quotation-to-sale, customer combobox, product search keyboard/unit support, stale total fix, hidden cart fields.
6. Purchase module: Purchase Create/Edit, Purchase Payment drawer/edit, supplier combobox, product search, stale total fix, margin/stock hints.
7. Returns module: SalesReturn and PurchasesReturn Create/Edit + payments drawers, missing product search added, return stock hints.
8. Stock Adjustment and Quotation module: Adjustment drawer + stock preview; Quotation Create/Edit + Quotation→Sale + product search fixes.
9. User/Roles/Profile module: User/Profile dropzone/password helpers, Role shared partial and selector UX without changing permission values, status/labels.
10. Settings/Auth polish: Settings section navigation, POS toggles with hidden 0, Company Address required marker, SMTP helper labels/encryption select, auth enterkeyhint/password helpers.
11. Final verification sweep at `390x844` and `1440x900`: no horizontal overflow, validation recovery, drawer open/close, form submission persistence; plus full PHPUnit and build outputs.

## Approval needed

Please approve or choose options for:

1. **Form-type changes**: Product stepper; drawers for Product Category, Unit, Currency, Expense, Expense Category, Payments, and Adjustments; inline edit for Product price/stock alert and optional category/expense category/name inline edit.
2. **Missing product picker on Create forms** for Sale, Purchase, Quotation, SalesReturn, PurchasesReturn.
3. **Smart upgrades**: comboboxes, currency input replacing maskMoney, live margin/stock/payment previews, duplicate/sanity warnings, Save & Add Another, desktop shortcuts, mobile input hints, shared dropzone.
4. **Functional fixes** listed in section 11 (category button, stale fill-total, hidden fields, settings toggle hidden 0, company address required mark, duplicate Livewire styles, customer/supplier placeholder protection).
5. **Backend-adjacent items that need explicit approval**: Product multi-unit CRUD UI, footer_text save field, SMTP password masking/test-email, duplicate lookup endpoints, Role permission value fixes.
6. **Draft autosave**: approve or defer.

I will wait for your approval before changing any form type or rewriting any view.
