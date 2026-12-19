# Frontend Audit — Non-POS Backoffice

Date: 2026-12-18
Branch: `chore/system-upgrade`
Method: `php artisan route:list --except-vendor`, scan of `resources/views`, `Modules/*/Resources/views`, `resources/js`, `resources/css`, `resources/sass`, and browser inspection of representative pages at mobile and desktop widths.

## Scope

This audit covers every non-POS page, form, detail view, list view, print view, and partial. POS files are excluded from edits and are listed separately at the end. Guardrails: no POS checkout, Dexie/offline engine, Workbox, sync endpoint, route name, permission, field name, validation rule, or financial calculation is changed.

## Route inventory (`GET|HEAD`, excluding API/sync/manifest/service worker)

| Area | Routes |
| --- | --- |
| Entry & overview | `/`, `home`, `dashboard`, `current-month/chart-data`, `sales-purchases/chart-data`, `payment-flow/chart-data`, `current-top-products/chart-data` |
| Auth | `login` (GET/POST), `logout` (POST), `password/reset`, `password/reset/{token}`, `password/email`, `password/confirm` |
| Catalog | `products`, `products/create`, `products/{product}`, `products/{product}/edit`, `products/print-barcode`, `product-categories`, `product-categories/{product_category}/edit` |
| Inventory | `adjustments`, `adjustments/create`, `adjustments/{adjustment}`, `adjustments/{adjustment}/edit` |
| Sales | `sales`, `sales/create`, `sales/{sale}`, `sales/{sale}/edit`, `sales/pdf/{id}`, `sales/pos/pdf/{id}`, `sale-payments/{sale_id}`, `sale-payments/{sale_id}/create`, `sale-payments/{sale_id}/edit/{salePayment}`, `sale-returns`, `sale-returns/create`, `sale-returns/{sale_return}`, `sale-returns/{sale_return}/edit`, `sale-returns/pdf/{id}`, `sale-return-payments/{sale_return_id}`, `sale-return-payments/{sale_return_id}/create`, `sale-return-payments/{sale_return_id}/edit/{saleReturnPayment}`, `quotations`, `quotations/create`, `quotations/{quotation}`, `quotations/{quotation}/edit`, `quotations/pdf/{id}`, `quotation-sales/{quotation}`, `quotation/mail/{quotation}` |
| Purchases | `purchases`, `purchases/create`, `purchases/{purchase}`, `purchases/{purchase}/edit`, `purchases/pdf/{id}`, `purchase-payments/{purchase_id}`, `purchase-payments/{purchase_id}/create`, `purchase-payments/{purchase_id}/edit/{purchasePayment}`, `purchase-returns`, `purchase-returns/create`, `purchase-returns/{purchase_return}`, `purchase-returns/{purchase_return}/edit`, `purchase-returns/pdf/{id}`, `purchase-return-payments/{purchase_return_id}`, `purchase-return-payments/{purchase_return_id}/create`, `purchase-return-payments/{purchase_return_id}/edit/{purchaseReturnPayment}` |
| People | `customers`, `customers/create`, `customers/{customer}`, `customers/{customer}/edit`, `suppliers`, `suppliers/create`, `suppliers/{supplier}`, `suppliers/{supplier}/edit` |
| Expenses | `expenses`, `expenses/create`, `expenses/{expense}/edit`, `expense-categories`, `expense-categories/{expense_category}/edit` |
| Reports | `sales-report`, `purchases-report`, `sales-return-report`, `purchases-return-report`, `payments-report`, `profit-loss-report` |
| System | `settings`, `currencies`, `currencies/create`, `currencies/{currency}/edit`, `units`, `units/create`, `units/{unit}/edit`, `users`, `users/create`, `users/{user}/edit`, `roles`, `roles/create`, `roles/{role}/edit`, `user/profile` |
| Held POS (admin list) | `app/pos/held` (legacy non-PWA admin list; `app/pos` PWA itself is out of scope) |
| Uploads (AJAX helpers) | `dropzone/upload`, `dropzone/delete`, `filepond/upload`, `filepond/delete` |

## Findings — frontend inconsistencies before overhaul

### CSS framework & visual system
- [x] Admin pages use CoreUI 3 (Compiled Bootstrap 4/Sass) plus Bootstrap 4, DataTables Bootstrap 4 CSS, SweetAlert CSS/JS, Bootstrap Icons, inline styles, and a legacy `table { width: 990px !important; }` override. POS already uses Tailwind; admin and POS look like two different products.
- [x] `layouts/app.blade.php` sets `initial-scale=0.7, maximum-scale=0.7, user-scalable=no`, preventing readable mobile zoom and breaking responsive layout assumptions.
- [x] Mixed gradients (`bg-gradient-*`), inline `style="height:100%"`, `mx-auto` grid offsets, and conflicting button sizes (`btn-md btn-sm btn-lg`).
- [x] `resources/js/app.js` depends on jQuery, Popper, Bootstrap 4 JS, and CoreUI JS only for dropdowns/tooltips/modals; no shared loading/disabled/unsaved form behavior.
- [x] Auth pages load `public/css/app.css` and `public/js/app.js` (legacy compiled assets) instead of Vite, and password reset pages mix CoreUI and Font Awesome icons.

### Navigation & layout
- [x] Sidebar/menu is a long accordion list; Stock Adjustments has its own top-level section, Quotations sits between adjustments and purchases, Parties covers customers/suppliers, and Settings mixes units/currencies/system settings.
- [x] No mobile navigation shell: mobile header only has a CoreUI sidebar toggle; no page title, quick POS button, slide-over drawer, or safe-area padding.
- [x] No collapsible desktop sidebar; active states are inconsistent (`users*` highlights on create and edit, `roles*` highlights on create) and Print Barcode category has no parent highlighting.
- [x] Crumb/back navigation is inline Bootstrap breadcrumb only; no consistent "Back to list" on Create/Edit/Show pages.
- [x] `home.blade.php` is an orphaned launcher page built from hard-coded `/sales`, `/products`, etc. links and legacy gradient buttons; `layouts/header.blade.php` duplicates dashboard/POS links.
- [x] No dedicated Backup/Data navigation entry; PWA backup/export/import stays inside POS Backup sheet and must remain intact.
- [x] Low-stock notifications are queried inline in the header partial and use Bootstrap dropdowns.

### Data tables
- [x] Every list view repeats the same DataTables boilerplate (`{!! $dataTable->table() !!}` / `scripts()`), with Bootstrap 4 DataTables CSS from CDN and inconsistent column widths.
- [x] Search/filter/sort/per-page controls are unstyled defaults; export buttons use mixed Bootstrap markup; no active filter chips or clear-all.
- [x] Tables overflow horizontally on mobile (`table` responsive wrapper scrolls sideways; no card view), headers use `text-center` even for money columns, and numeric columns are not consistently right-aligned or `tabular-nums`.
- [x] Empty state is a raw DataTables "No matching records found" row; no reset filters CTA.
- [x] Units index is a separate non-Yajra table with its own DataTables script and disabled ordering; no shared pattern.
- [x] Row actions use duplicate `id="delete"` buttons and native `confirm()` inline handlers; Purchase/Sales/Quotation/Return actions use Bootstrap dropdowns that do not work on touch/mobile cleanly.
- [x] Loading state is the default DataTables "Processing..." text, with no consistent indicator.

### Forms & CRUD UX
- [x] Most Create/Edit forms do not preserve `old()` values after validation errors (customers, suppliers, currencies, units, expenses, users, adjustments, etc.), and some forms lack explicit labels, placeholders, or required markers.
- [x] Labels often lack matching `for`/`id`; many inputs lack `inputmode` for money/decimal fields; no inline error messages for most fields.
- [x] Validation errors render as repeated Bootstrap alerts via `utils/alerts` only on some pages; top summary and focus-first-invalid behavior are absent.
- [x] Submit buttons have no loading/disabled state; double submits are possible (login uses a manual 3-second timeout hack).
- [x] Long mobile forms have submit buttons only at the top, forcing scroll to save; no sticky Cancel/Save bar and no unsaved-changes guard.
- [x] Product form has flat fields without grouping; no clear B2C/B2B & wholesale section or unit conversion section display in the admin product form.
- [x] Money inputs use jQuery maskMoney loaded from local legacy script; product images use Dropzone with legacy options; profile/users use FilePond loaded from unpkg CDN.
- [x] Role permission screens are 878-line Bootstrap checkbox grids with no grouping/search on mobile.
- [x] Delete actions across partials depend on inline JavaScript `confirm()` and duplicate DOM ids.
- [x] Settings page has no section navigation, uses `env()` directly for mail fields, repeats `MAIL_MAILER` field twice, and has no mobile card grouping.
- [x] Sales/Purchases/Quotations/Returns detail pages have inconsistent action bars, inline background colors, badge markup, and no print-specific layout classes.
- [x] Print views (`Sale`, `Purchase`, `Quotation`, `Sale Return`, `Purchase Return`) load `public_path('b3/bootstrap.min.css')` and inline styles, with `col-xs-*` classes that do not match Bootstrap 4/print.

### Dashboard, Reports, Auth & System pages
- [x] Dashboard uses Bootstrap cards/gradients, inline styles, CDN Chart.js 3.9.1, raw HTML tables, no loading/empty states, no low-stock alerts, recent transactions, or sync/backup status widget.
- [x] Reports use Livewire views with Bootstrap grid/form markup, no mobile filter sheet, plain "Filter Report" buttons, raw pagination links, no print/CSV action bar, and summary numbers lack `tabular-nums`.
- [x] Login/password reset pages use legacy CoreUI CSS, tiny inputs, and no consistent Tailwind auth shell; login button spinner timeout can re-enable after 3 seconds even if still submitting.
- [x] Profile/Users upload pages load FilePond CSS/JS from unpkg; no preview/fallback when avatar is missing.
- [x] Currencies/Units/Expense categories are orphaned-feeling lookup pages with plain edit forms and no consistent section context.
- [x] Flash messages are rendered only by SweetAlert (`sweetalert::alert`) and `utils.alerts`; there is no unified toast component and no consistent success/error/warning feedback.
- [x] No shared Blade UI components (`card`, `button`, `badge`, `stat`, `input`, `select`, `empty-state`, `confirm-modal`, `toast`) exist.

## Page & partial checklist (every non-POS Blade file)

### Layouts, includes, shared partials
- [x] `resources/views/layouts/app.blade.php`
- [x] `resources/views/layouts/menu.blade.php`
- [x] `resources/views/layouts/sidebar.blade.php` (removed in Slice 5 (orphaned legacy layout partial))
- [x] `resources/views/layouts/header.blade.php` (removed in Slice 5 (orphaned legacy layout partial))
- [x] `resources/views/layouts/footer.blade.php` (removed in Slice 5 (orphaned legacy layout partial))
- [x] `resources/views/includes/main-css.blade.php`
- [x] `resources/views/includes/main-js.blade.php`
- [x] `resources/views/includes/filepond-css.blade.php`
- [x] `resources/views/includes/filepond-js.blade.php`
- [x] `resources/views/utils/alerts.blade.php`
- [x] `resources/views/vendor/datatables/editor.blade.php`
- [x] `resources/views/vendor/datatables/function.blade.php`
- [x] `resources/views/vendor/datatables/options.blade.php`
- [x] `resources/views/vendor/datatables/print.blade.php`
- [x] `resources/views/vendor/datatables/script.blade.php`
- [x] `resources/views/vendor/sweetalert/alert.blade.php`
- [x] `resources/views/errors/403.blade.php`
- [x] `resources/views/errors/404.blade.php`
- [x] `resources/views/errors/419.blade.php`
- [x] `resources/views/errors/500.blade.php`
- [x] `resources/views/errors/illustrated-layout.blade.php` (removed in Slice 5 (replaced by Tailwind error pages))

### Overview & auth
- [x] `resources/views/home.blade.php`
- [x] `resources/views/dashboard.blade.php`
- [x] `resources/views/auth/login.blade.php`
- [x] `resources/views/auth/passwords/email.blade.php`
- [x] `resources/views/auth/passwords/reset.blade.php`
- [x] `resources/views/auth/passwords/confirm.blade.php`
- [x] `resources/views/auth/register.blade.php`
- [x] `resources/views/auth/verify.blade.php`

### Catalog — Products, Categories, Barcode
- [x] `Modules/Product/Resources/views/products/index.blade.php`
- [x] `Modules/Product/Resources/views/products/create.blade.php`
- [x] `Modules/Product/Resources/views/products/edit.blade.php`
- [x] `Modules/Product/Resources/views/products/show.blade.php`
- [x] `Modules/Product/Resources/views/products/partials/actions.blade.php`
- [x] `Modules/Product/Resources/views/categories/index.blade.php`
- [x] `Modules/Product/Resources/views/categories/edit.blade.php`
- [x] `Modules/Product/Resources/views/categories/partials/actions.blade.php`
- [x] `Modules/Product/Resources/views/includes/category-modal.blade.php`
- [x] `Modules/Product/Resources/views/barcode/index.blade.php`
- [x] `Modules/Product/Resources/views/barcode/print.blade.php`

### Inventory — Adjustments
- [x] `Modules/Adjustment/Resources/views/index.blade.php`
- [x] `Modules/Adjustment/Resources/views/create.blade.php`
- [x] `Modules/Adjustment/Resources/views/edit.blade.php`
- [x] `Modules/Adjustment/Resources/views/show.blade.php`
- [x] `Modules/Adjustment/Resources/views/partials/actions.blade.php`

### Sales, Quotations, Returns & Payments
- [x] `Modules/Sale/Resources/views/index.blade.php`
- [x] `Modules/Sale/Resources/views/create.blade.php`
- [x] `Modules/Sale/Resources/views/edit.blade.php`
- [x] `Modules/Sale/Resources/views/show.blade.php`
- [x] `Modules/Sale/Resources/views/print.blade.php`
- [x] `Modules/Sale/Resources/views/partials/actions.blade.php`
- [x] `Modules/Sale/Resources/views/partials/status.blade.php`
- [x] `Modules/Sale/Resources/views/partials/payment-status.blade.php`
- [x] `Modules/Sale/Resources/views/payments/index.blade.php`
- [x] `Modules/Sale/Resources/views/payments/create.blade.php`
- [x] `Modules/Sale/Resources/views/payments/edit.blade.php`
- [x] `Modules/Sale/Resources/views/payments/partials/actions.blade.php`
- [x] `Modules/Sale/Resources/views/pos/held.blade.php`
- [x] `Modules/SalesReturn/Resources/views/index.blade.php`
- [x] `Modules/SalesReturn/Resources/views/create.blade.php`
- [x] `Modules/SalesReturn/Resources/views/edit.blade.php`
- [x] `Modules/SalesReturn/Resources/views/show.blade.php`
- [x] `Modules/SalesReturn/Resources/views/print.blade.php`
- [x] `Modules/SalesReturn/Resources/views/partials/actions.blade.php`
- [x] `Modules/SalesReturn/Resources/views/partials/status.blade.php`
- [x] `Modules/SalesReturn/Resources/views/partials/payment-status.blade.php`
- [x] `Modules/SalesReturn/Resources/views/payments/index.blade.php`
- [x] `Modules/SalesReturn/Resources/views/payments/create.blade.php`
- [x] `Modules/SalesReturn/Resources/views/payments/edit.blade.php`
- [x] `Modules/SalesReturn/Resources/views/payments/partials/actions.blade.php`
- [x] `Modules/Quotation/Resources/views/index.blade.php`
- [x] `Modules/Quotation/Resources/views/create.blade.php`
- [x] `Modules/Quotation/Resources/views/edit.blade.php`
- [x] `Modules/Quotation/Resources/views/show.blade.php`
- [x] `Modules/Quotation/Resources/views/print.blade.php`
- [x] `Modules/Quotation/Resources/views/quotation-sales/create.blade.php`
- [x] `Modules/Quotation/Resources/views/emails/quotation.blade.php`
- [x] `Modules/Quotation/Resources/views/partials/actions.blade.php`
- [x] `Modules/Quotation/Resources/views/partials/status.blade.php`

### Purchases, Purchase Returns & Payments
- [x] `Modules/Purchase/Resources/views/index.blade.php`
- [x] `Modules/Purchase/Resources/views/create.blade.php`
- [x] `Modules/Purchase/Resources/views/edit.blade.php`
- [x] `Modules/Purchase/Resources/views/show.blade.php`
- [x] `Modules/Purchase/Resources/views/print.blade.php`
- [x] `Modules/Purchase/Resources/views/partials/actions.blade.php`
- [x] `Modules/Purchase/Resources/views/partials/status.blade.php`
- [x] `Modules/Purchase/Resources/views/partials/payment-status.blade.php`
- [x] `Modules/Purchase/Resources/views/payments/index.blade.php`
- [x] `Modules/Purchase/Resources/views/payments/create.blade.php`
- [x] `Modules/Purchase/Resources/views/payments/edit.blade.php`
- [x] `Modules/Purchase/Resources/views/payments/partials/actions.blade.php`
- [x] `Modules/PurchasesReturn/Resources/views/index.blade.php`
- [x] `Modules/PurchasesReturn/Resources/views/create.blade.php`
- [x] `Modules/PurchasesReturn/Resources/views/edit.blade.php`
- [x] `Modules/PurchasesReturn/Resources/views/show.blade.php`
- [x] `Modules/PurchasesReturn/Resources/views/print.blade.php`
- [x] `Modules/PurchasesReturn/Resources/views/partials/actions.blade.php`
- [x] `Modules/PurchasesReturn/Resources/views/partials/status.blade.php`
- [x] `Modules/PurchasesReturn/Resources/views/partials/payment-status.blade.php`
- [x] `Modules/PurchasesReturn/Resources/views/payments/index.blade.php`
- [x] `Modules/PurchasesReturn/Resources/views/payments/create.blade.php`
- [x] `Modules/PurchasesReturn/Resources/views/payments/edit.blade.php`
- [x] `Modules/PurchasesReturn/Resources/views/payments/partials/actions.blade.php`

### People — Customers & Suppliers
- [x] `Modules/People/Resources/views/customers/index.blade.php`
- [x] `Modules/People/Resources/views/customers/create.blade.php`
- [x] `Modules/People/Resources/views/customers/edit.blade.php`
- [x] `Modules/People/Resources/views/customers/show.blade.php`
- [x] `Modules/People/Resources/views/customers/partials/actions.blade.php`
- [x] `Modules/People/Resources/views/suppliers/index.blade.php`
- [x] `Modules/People/Resources/views/suppliers/create.blade.php`
- [x] `Modules/People/Resources/views/suppliers/edit.blade.php`
- [x] `Modules/People/Resources/views/suppliers/show.blade.php`
- [x] `Modules/People/Resources/views/suppliers/partials/actions.blade.php`

### Expenses & Categories
- [x] `Modules/Expense/Resources/views/expenses/index.blade.php`
- [x] `Modules/Expense/Resources/views/expenses/create.blade.php`
- [x] `Modules/Expense/Resources/views/expenses/edit.blade.php`
- [x] `Modules/Expense/Resources/views/expenses/partials/actions.blade.php`
- [x] `Modules/Expense/Resources/views/categories/index.blade.php`
- [x] `Modules/Expense/Resources/views/categories/edit.blade.php`
- [x] `Modules/Expense/Resources/views/categories/partials/actions.blade.php`

### Reports (Livewire page wrappers + report components)
- [x] `Modules/Reports/Resources/views/sales/index.blade.php`
- [x] `Modules/Reports/Resources/views/purchases/index.blade.php`
- [x] `Modules/Reports/Resources/views/sales-return/index.blade.php`
- [x] `Modules/Reports/Resources/views/purchases-return/index.blade.php`
- [x] `Modules/Reports/Resources/views/payments/index.blade.php`
- [x] `Modules/Reports/Resources/views/profit-loss/index.blade.php`
- [x] `resources/views/livewire/reports/sales-report.blade.php`
- [x] `resources/views/livewire/reports/purchases-report.blade.php`
- [x] `resources/views/livewire/reports/sales-return-report.blade.php`
- [x] `resources/views/livewire/reports/purchases-return-report.blade.php`
- [x] `resources/views/livewire/reports/payments-report.blade.php`
- [x] `resources/views/livewire/reports/profit-loss-report.blade.php`

### System — Settings, Currencies, Units, Users, Roles, Profile
- [x] `Modules/Setting/Resources/views/index.blade.php`
- [x] `Modules/Setting/Resources/views/units/index.blade.php`
- [x] `Modules/Setting/Resources/views/units/create.blade.php`
- [x] `Modules/Setting/Resources/views/units/edit.blade.php`
- [x] `Modules/Currency/Resources/views/index.blade.php`
- [x] `Modules/Currency/Resources/views/create.blade.php`
- [x] `Modules/Currency/Resources/views/edit.blade.php`
- [x] `Modules/Currency/Resources/views/partials/actions.blade.php`
- [x] `Modules/User/Resources/views/profile.blade.php`
- [x] `Modules/User/Resources/views/users/index.blade.php`
- [x] `Modules/User/Resources/views/users/create.blade.php`
- [x] `Modules/User/Resources/views/users/edit.blade.php`
- [x] `Modules/User/Resources/views/users/partials/actions.blade.php`
- [x] `Modules/User/Resources/views/users/partials/roles.blade.php`
- [x] `Modules/User/Resources/views/roles/index.blade.php`
- [x] `Modules/User/Resources/views/roles/create.blade.php`
- [x] `Modules/User/Resources/views/roles/edit.blade.php`
- [x] `Modules/User/Resources/views/roles/partials/actions.blade.php`
- [x] `Modules/User/Resources/views/roles/partials/permissions.blade.php`

### Shared Livewire CRUD partials used by non-POS forms
- [x] `resources/views/livewire/search-product.blade.php`
- [x] `resources/views/livewire/product-cart.blade.php`
- [x] `resources/views/livewire/includes/product-cart-modal.blade.php`
- [x] `resources/views/livewire/includes/product-cart-price.blade.php`
- [x] `resources/views/livewire/includes/product-cart-quantity.blade.php`
- [x] `resources/views/livewire/adjustment/product-table.blade.php`
- [x] `resources/views/livewire/barcode/product-table.blade.php`

## Slice 5 cleanup notes

Removed strictly orphaned legacy assets and partials after confirming no active admin or POS route uses them:
- `resources/views/layouts/sidebar.blade.php`, `resources/views/layouts/header.blade.php`, `resources/views/layouts/footer.blade.php` (old CoreUI shell partials)
- `resources/views/errors/illustrated-layout.blade.php` (old error layout; error pages now use Tailwind)
- `resources/js/bootstrap.js`, `resources/sass/app.css` (old unused JS/CSS source)
- `public/css/app.css`, `public/css/select2.min.css`, `public/css/select2-coreui.min.css` (old compiled/CSS assets)
- `public/js/app.js`, `public/js/app.js.LICENSE.txt`, `public/js/chart-config.js`, `public/js/select2.min.js`, `public/js/onscan.js` (old compiled/JS assets)

Kept intentionally:
- `public/js/jquery-mask-money.js`, `public/js/dropzone.js`, `public/css/dropzone.css` — still used by existing admin forms.
- `resources/views/utils/alerts.blade.php`, `resources/views/vendor/*` — kept for compatibility with package views and the excluded legacy POS Blade file.
- All POS PWA files, Dexie/sync code, Workbox/Vite config, and `resources/css/pos.css` / `resources/js/pos/**` — untouched.

## Explicitly excluded POS-only files (must remain untouched)

- `Modules/Sale/Resources/views/pos/pwa.blade.php` (served at `/app/pos`)
- `Modules/Sale/Resources/views/pos/index.blade.php` (orphaned legacy POS Blade; not routed)
- `Modules/Sale/Resources/views/print-pos.blade.php` (POS receipt print)
- `resources/views/livewire/pos/*` (legacy POS Livewire UI; not used by the PWA)
- `resources/css/pos.css`, `resources/js/pos/**`, POS Workbox/PWA config, sync routes/controllers/requests/services.

## Slice completion

- Slice 0: audit complete.
- Slice 1: navigation, shell, design system, Blade UI components — complete.
- Slice 2: data tables (search, sort, filter, pagination, mobile cards) — complete.
- Slice 3: CRUD forms, validation UX, detail views — complete.
- Slice 4: dashboard, reports, system/auth pages — complete.
- Slice 5: final consistency, cleanup, full verification — complete.
