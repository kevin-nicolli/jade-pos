# Backoffice Frontend Overhaul — Summary

Date: 2026-12-19
Branch: `chore/system-upgrade`

## Outcome

All non-POS backoffice pages now share one Tailwind-based design system, one responsive navigation shell, one data-table pattern with search/sort/filter/pagination and mobile cards, polished CRUD forms with validation and sticky actions, a new dashboard, mobile-friendly reports with print/CSV export, and consistent auth/system/settings pages.

POS checkout (`/app/pos`), the Dexie/offline engine, Workbox/PWA config, POS-specific JS/CSS, and sync APIs were not edited.

## Slice commits (in order)

| Slice | Commit | Scope |
| --- | --- | --- |
| 0 | `0761513 docs(ui): add complete non-pos frontend audit` | Complete route + view audit in `FRONTEND_AUDIT.md` |
| 1 | `71cfd63 refactor(ui): standardize navigation shell and shared ui components` | Shell, sidebar/drawer, breadcrumbs/back links, tokens, `x-ui.*` components, toasts, confirm modal |
| 2 | `0c03042 refactor(ui): modernize data tables, search, sort, filters, and mobile cards` | Shared table toolbar, filter bottom sheet, active chips, sorting, per-page, mobile cards, empty/loading states |
| 3 | `f05a0f6 refactor(ui): polish crud forms, validation ux, and detail views` | All create/edit/show/payment forms, validation summary + inline errors + focus, sticky actions, unsaved guard, detail/print layout polish |
| 4 | `635014c refactor(ui): overhaul dashboard, reports, settings, and auth pages` | Dashboard KPIs/charts/low stock/recent/POS-backup widget, 6 reports, auth pages, profile/users/roles, settings, home launcher, held sales |
| 5 | `chore(ui): finalize consistency fixes and remove orphaned legacy assets` | Final fixes, cleanup, audit checklist, verification, summary |

## Key changes

- **Navigation shell:** mobile sticky top bar (menu, page title, quick POS button, safe-area padding), slide-over drawer with grouped sections, collapsible desktop sidebar with active-route highlighting, breadcrumbs and consistent "Back to list" on nested pages.
- **Design system:** `bg-stone-50` canvas, white bordered cards, stone text, emerald primary actions, amber pending/low-stock, muted red destructive actions, `tabular-nums` on numbers/dates. Reusable components: `card`, `button`, `badge`, `stat`, `input`, `select`, `textarea`, `empty-state`, `confirm-modal`, `toast`, `icon`, `datatable`, `static-table`.
- **Data tables:** shared toolbar (debounced search, filter bottom sheet on mobile, sort column/direction, per-page, add CTA), active filter chips with clear-all, desktop table with numeric alignment, automatic mobile card list with 48px actions, loading bar, empty state with reset, mobile pager. Applied to all DataTable listings and Units (static table).
- **Forms:** grouped sections, 48px controls, `inputmode` on numeric/email/tel fields, `old()` preserved, top error summary + inline field errors + focus first invalid field, submit loading/disabled state, sticky Cancel/Save bar on mobile, unsaved-changes guard. Role permissions grouped with search and select-all. Profile/users keep FilePond upload flow.
- **Dashboard:** KPI cards, 4 Chart.js charts loaded via Vite module with dashboard JSON data, top categories/products, low-stock alerts, recent transactions, held-sales count, and POS sync/backup status widget linking to the POS Backup & Data sheet.
- **Reports:** all 6 Livewire reports rewritten with date/filter cards, validation states, responsive tables + mobile cards, `tabular-nums` summary stats (profit/loss), print button, and client-side CSV export.
- **Auth & system:** login/reset/confirm/register/verify use Tailwind auth shell with show/hide password and loading state; settings grouped into General/POS/Company/Mail cards with a Backup & Data card linking to POS tools, held sales, and quick links; error pages (403/404/419/500) use Tailwind.
- **PDF/print documents:** Sale, Purchase, Sale Return, Purchase Return, Quotation, and Barcode print views now use self-contained print CSS (no Bootstrap 3 dependency or `public_path` CSS), keeping all fields, rows, and calculations unchanged.

## Removed legacy files (Slice 5)

- `resources/views/layouts/sidebar.blade.php`, `resources/views/layouts/header.blade.php`, `resources/views/layouts/footer.blade.php`
- `resources/views/errors/illustrated-layout.blade.php` (replaced by Tailwind error pages)
- `resources/js/bootstrap.js`, `resources/sass/app.css`
- `public/css/app.css`, `public/css/select2.min.css`, `public/css/select2-coreui.min.css`
- `public/js/app.js`, `public/js/app.js.LICENSE.txt`, `public/js/chart-config.js`, `public/js/select2.min.js`, `public/js/onscan.js`

Kept intentionally: `public/css/dropzone.css`, `public/js/dropzone.js`, `public/js/jquery-mask-money.js` (still used by admin forms); `resources/views/utils/alerts.blade.php` and `resources/views/vendor/*` (package/excluded legacy POS compatibility); all POS PWA/Dexie/sync/Workbox files untouched.

## Verification

### `npm run build` — exit 0

```text
npm notice run build
npm notice run vite build
vite v4.5.5 building for production...
transforming...
DEPRECATION WARNING: The legacy JS API is deprecated and will be removed in Dart Sass 2.0.0.

More info: https://sass-lang.com/d/legacy-js-api

Browserslist: browsers data (caniuse-lite) is 24 months old. Please run:
  npx update-browserslist-db@latest
  Why you should do it regularly: https://github.com/browserslist/update-db#readme
✓ 21 modules transformed.
rendering chunks...
computing gzip size...
public/build/manifest.webmanifest               0.59 kB
public/build/manifest.json                      0.67 kB
public/build/assets/pos-92aa4c90.css           42.27 kB │ gzip:  7.46 kB
public/build/assets/app-38b6a87f.css           71.78 kB │ gzip: 11.12 kB
public/build/assets/app-ba29a3f3.js            21.50 kB │ gzip:  6.38 kB
public/build/assets/main-07317368.js            171.87 kB │ gzip: 53.49 kB
public/build/assets/chart-config-041f8c0a.js  208.14 kB │ gzip: 71.52 kB

PWA v2.0.0
mode      generateSW
precache  8 entries (209.18 KiB)
files generated
  public/build/sw.js
✓ built in 10.81s
```

### `php vendor/phpunit/phpunit/phpunit --colors=never` — exit 0

```text
PHPUnit 12.5.50 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.6.0
Configuration: C:\jade-pos\phpunit.xml

................................................................. 65 / 89 ( 73%)
........................                                          89 / 89 (100%)

Time: 01:29.851, Memory: 80.00 MB

OK (89 tests, 724 assertions)
```

### Admin Playwright sweep — 127 checks, 0 failures

- Every primary non-POS page tested at `1440x900` and `390x844`: HTTP 200, zero console/page errors, zero 404 assets, zero horizontal overflow.
- Covered routes include home, dashboard, catalog/products/categories/barcode, adjustments, sales/payments/returns/quotations, purchases/returns, customers/suppliers, expenses/categories, all 6 reports, settings, currencies, units, users, roles, profile, held sales, and auth pages (login, reset request, reset form, password confirm).
- Interactions on `/products`: search shows the "No matching records" empty state and reset action, column sort toggles descending, filter sheet opens and applies a chip (`Image: Walk-in` + `Clear all`).
- Validation on `/customers/create`: server error shows top summary + inline message, marks `aria-invalid`, focuses the invalid field, and keeps entered values.

### POS smoke (existing `e2e/pos.spec.js`, untouched) — 20 passed

```text
20 passed (1.5m)
```

Covers POS shell/precache safety, offline reload, backup export/restore, overselling guard, B2B wholesale pricing, Needs Review queue, phone sheet fit/48px targets, and 360px header layout across 360x740 and 412x915 projects.

### Notes / follow-ups

- PDF download endpoints use `wkhtmltopdf` (`vendor/h4cc/wkhtmltopdf-amd64`), which is not executable in this Windows environment, so PDF binary output could not be verified here. The print Blade views compile and render before the binary step; verify PDFs on a host with a working binary.
- `Modules/Quotation/Resources/views/emails/quotation.blade.php` keeps inline email styling because email clients require it.
- `public/build` contains mixed pre-existing POS build changes and was not staged in admin slices per guardrails; run `npm run build` on deploy.
