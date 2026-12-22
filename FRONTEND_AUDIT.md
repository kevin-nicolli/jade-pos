# Frontend & Vendor Audit — jade-pos

Date: 2026-12-20
Phase: 1 (READ-ONLY)
Status: **Waiting for approval.** No source files, dependencies, or public assets were changed. No build or test was run during this audit.

---

## 1. Scope and Method

Inspected:

- `package.json` dependency inventory, `npm outdated`, `npm audit` (`npm outdated` exit code `1`; `npm audit` exit code `1`).
- All static vendor files under `public/` and references in Blade, JS, CSS, PHP, and config.
- External CDN `<script>` / `<link>` tags in Blade layouts and partials.
- Custom JS under `resources/js/**` (POS PWA, admin `app.js`, analytics, chart fallback).
- Custom CSS under `resources/css/**`, `resources/sass/**`, `tailwind.config.js`, `postcss.config.js`.
- Blade views, components, inline scripts, and Legacy/Livewire POS views.
- `vite.config.js` and the generated Workbox service worker (`public/build/sw.js`).

Guardrails for any later work:

- Do not change POS financial invariants, pricing math, or multi-unit conversions (`pc`, `pack`, `case`, `kg`).
- Do not change Dexie.js schema, offline sync payloads, or `client_uuid` idempotency.
- Do not commit or push without approval.

---

## 2. Executive Summary — Highest-Priority Findings

| Priority | Finding | Evidence |
|---|---|---|
| P1 | Customer create/edit B2B toggle script is pushed to the wrong Blade stack, so it never renders. B2B-only fields do not hide for B2C and the type toggle does nothing. | `Modules/People/Resources/views/customers/create.blade.php:50`, `edit.blade.php:50` use `@push('scripts')`; layouts only output `@stack('page_scripts')`. |
| P1 | External CDN assets remain on every admin page: jQuery, DataTables, DataTables Buttons, DataTables CSS, Bootstrap Icons. These break offline admin use and depend on network CDNs. | `resources/views/includes/main-css.blade.php`, `main-js.blade.php`. POS PWA itself has no CDN tags. |
| P1 | Critical/high npm audit exposure from unused legacy tooling and old Vite. `axios` 0.21 is unused; `vite <= 6.4.5` has a critical advisory; `laravel-mix` and related build packages are unused. | `npm audit`: 66 total vulnerabilities (7 critical, 25 high, 26 moderate, 8 low). |
| P1 | POS camera start/stop has a race and lifecycle gaps: rapid open/close while `getUserMedia` is pending can leave the stream active; opening a sheet while the scanner is open leaves the camera running behind the sheet; no `pagehide` cleanup. | `resources/js/pos/scanner.js`, `resources/js/pos/main.js` (`scanner-toggle`, sheet open actions). |
| P2 | PWA Workbox precaches admin-only bundles (Chart.js `auto-*` chunk, `analytics-*` and `analytics-workspace-*`), bloating the POS offline shell. | `vite.config.js` `globIgnores` omits these; generated `public/build/sw.js` precaches `/build/assets/auto-1dde8b7e.js`, `/build/assets/analytics-*.js`. |
| P2 | POS sync background timer and `online` listener are async without a catch; sync has no `stop()` teardown. | `resources/js/pos/sync.js` (`start`, `handleOnline`). |
| P2 | POS accessibility gaps: viewport blocks pinch-zoom; sheets use `aria-label` equal to raw sheet name, have no Escape/focus management, and re-render with `innerHTML` (losing focus on keypad use); toast has no live region. | `Modules/Sale/Resources/views/pos/pwa.blade.php:5`, `resources/js/pos/ui/sheets.js`, `resources/js/pos/main.js` `mountShell`. |
| P2 | Dead legacy POS/asset code remains and can confuse future upgrades: legacy Livewire POS views, jQuery mask money, onscan reference, SweetAlert JS, Dropzone files, FilePond includes, CoreUI fonts/flags (~7 MB), Mix manifest. | See Section 3.2 and 4.6. |

No runtime `console.error` or test failure is claimed here; this phase was static audit only.

---

## 3. Third-Party Vendor Audit

### 3.1 npm Outdated and Audit Results

#### `npm outdated` (exit code `1`)

| Package | Current | Wanted / latest reported |
|---|---:|---|
| `@coreui/coreui` | 3.4.0 | 5.10.0 |
| `@coreui/icons` | 1.0.1 | 3.1.0 |
| `autoprefixer` | 10.4.20 | 10.7.1 |
| `axios` | 0.21.4 | 1.22.0 |
| `bootstrap` | 4.6.2 | 5.3.9 |
| `jquery` | 3.7.1 | 3.8.0 (latest 4.1.0) |
| `laravel-vite-plugin` | 0.7.8 | 3.2.1 |
| `mini-css-extract-plugin` | 2.9.2 | 2.10.2 |
| `sass` | 1.83.0 | 1.109.0 (latest 2.2.0) |
| `sass-loader` | 12.6.0 | 17.2.0 |
| `tailwindcss` | 3.4.17 | 4.3.5 |
| `vite` | 4.5.5 | 4.5.14 (latest 8.4.4) |

Already current (not listed by `npm outdated`): `chart.js` 4.6.3, `dexie` 4.4.7, `vite-plugin-pwa` 2.0.0, `@playwright/test` 1.66.1.

#### `npm audit` (exit code `1`)

- Total: **66** vulnerabilities — 7 critical, 25 high, 26 moderate, 8 low.
- `npm audit --omit=dev` still reports 20 entries (2 critical, 9 high, 8 moderate, 1 low).
- Direct vulnerable dependencies reported:
  - `axios` 0.21.4 — **high**; unused in the application; fixing by removing it clears this direct entry.
  - `laravel-mix` — **moderate**; unused at root; pulls legacy Webpack/Webpack-Dev-Server/glob/imagemin tree.
  - `vite` — **critical** (range `<= 6.4.5`), including dev-server path traversal/fs-deny bypass and network-exposed development server RCE advisory. Upgrade to Vite 8.4.4.
  - `vite-plugin-pwa` 2.0.0 — **moderate** via `workbox-build` dependency. `npm audit` suggests `1.1.0` as a fix, which is a downgrade; do not downgrade without checking Workbox/Vite 8 compatibility. Monitor or pin a safe `workbox-build` version during upgrade.
- Most remaining transitive advisories come from the unused `laravel-mix` / legacy build chain.

#### Actual package usage found in source

| Used | Unused (safe removal candidates) |
|---|---|
| `chart.js`, `dexie`, `tailwindcss`, `vite`, `vite-plugin-pwa`, `laravel-vite-plugin`, `sass`, `autoprefixer`, `@playwright/test` (needed for Phase 3 verification) | `@coreui/coreui`, `@coreui/icons`, `bootstrap`, `popper.js`, `axios`, `dexie-export-import`, `jquery` (browser jQuery comes from CDN, not npm), `onscan.js`, `laravel-mix`, `mini-css-extract-plugin`, `resolve-url-loader`, `sass-loader` |

Note: the root `jquery` package is unused, but the browser still needs jQuery for DataTables (currently via CDN). Handle CDN/local JavaScript together before removing the npm package.

---

### 3.2 Static Vendor Files Under `public/`

| Path | Current references | Verdict |
|---|---|---|
| `public/vendor/datatables/buttons.server-side.js` | `resources/views/includes/main-js.blade.php:7` | Keep. Required by Yajra server-side DataTables buttons. |
| `public/vendor/sweetalert/sweetalert.all.js` | Only `resources/views/vendor/sweetalert/alert.blade.php` (unused override; layout has its own toast). | Remove JS asset and unused Blade override. **Keep** `realrashid/sweet-alert` Composer package/config because `toast()` helper is used (e.g. `Modules/Sale/Http/Controllers/PosController.php:249`) and the admin layout consumes `session('alert.config')` with its custom toast. |
| `public/js/jquery-mask-money.js` | Only `resources/views/livewire/pos/includes/checkout-modal.blade.php:173` (legacy POS view, not routed). | Remove after removing dead legacy POS views. |
| `public/js/dropzone.js`, `public/css/dropzone.css` | No references. Current uploader is custom `x-ui.dropzone` + `resources/js/app.js` `initDropzones()`. | Remove. |
| `public/js/onscan.js` | Referenced by `Modules/Sale/Resources/views/pos/index.blade.php:41`; file is already missing on disk. | Remove dead legacy POS view; do not restore the script. |
| `public/b3/bootstrap.min.css` | `Modules/Quotation/Resources/views/emails/quotation.blade.php:9` | Keep (or reuse locally in DataTables print override). |
| `public/mix-manifest.json` | No references (`mix()` only appears commented in dead legacy POS view). | Remove. |
| `public/fonts/vendor/@coreui/**` (3.3 MB) | No references; only a comment in `resources/js/app.js`. | Remove. |
| `public/images/vendor/@coreui/**` (3.7 MB; 205 CoreUI files total with fonts) | No references. | Remove. |
| `public/images/fallback_product_image.png` | `resources/js/pos/db.js:59`, `resources/js/pos/main.js:67`, `ProductResource.php`, `Product.php`, Workbox manifest. | Keep. |
| `public/images/fallback_profile_image.png`, `public/images/screenshot.jpg` | No references found. | Remove after confirmation. |
| `public/images/person.png`, `logo.png`, `favicon.png`, `public/favicon.ico` | Used in layouts/print/fallback URLs. | Keep. |
| `public/icons/icon-192.png`, `icon-512.png`, `maskable-512.png` | PWA manifest + Workbox `additionalManifestEntries`. | Keep. |
| `public/build/**` | Generated Vite/PWA output. | Keep; rebuild after changes. |

---

### 3.3 External CDN Tags in Blade

| File | CDN asset | Used? | Impact / Plan |
|---|---|---|---|
| `resources/views/includes/main-css.blade.php` | DataTables 1.13.8 CSS (`cdn.datatables.net`) | Yes, admin DataTable shells | Replace with local vendor asset or bundled CSS. |
| `resources/views/includes/main-css.blade.php` | Bootstrap Icons 1.11.3 CSS (`cdn.jsdelivr.net`) | Yes — 72 Blade files use `bi bi-*` classes | Install/bundle `bootstrap-icons` locally or vendor local CSS + fonts under `public/vendor/`; remove CDN. |
| `resources/views/includes/main-js.blade.php` | jQuery 3.7.1 (`code.jquery.com`) | Yes — global `$` used by Yajra scripts/DataTables in `app.js` | Replace with local vendor file or bundled global before page scripts. |
| `resources/views/includes/main-js.blade.php` | DataTables 1.13.8 + Buttons 2.4.2 JS (`cdn.datatables.net`) | Yes — `resources/views/components/ui/datatable.blade.php:103` outputs `$dataTable->scripts()` in `page_scripts`; Yajra scripts use `$(...).DataTable(...)` | Vendor local copies; preserve synchronous ordering before `@stack('page_scripts')`. A deferred Vite module would run after inline page scripts and break Yajra initialization unless page scripts are refactored. |
| `resources/views/vendor/datatables/print.blade.php:9` | Bootstrap 3.3.5 CSS (`maxcdn.bootstrapcdn.com`) | Yes for DataTables print popup | Switch to local `asset('b3/bootstrap.min.css')` (already present). Also fix raw `{!! $key !!}` / `{!! $value !!}` output. |
| `resources/views/includes/filepond-css.blade.php`, `filepond-js.blade.php` | FilePond via `unpkg.com` | No — includes are not referenced anywhere | Remove both dead include files. |
| `resources/views/vendor/sweetalert/alert.blade.php` | Configurable animate.css CDN + local Swal JS | No — view override not included by layout | Remove dead override; keep custom toast layout. |
| `Modules/Sale/Resources/views/pos/index.blade.php` | `cdnjs.cloudflare.com` jQuery Inputmask (legacy POS) | No — dead legacy POS view (controller returns `sale::pos.pwa`) | Remove with dead views. |
| `Modules/Sale/Resources/views/pos/pwa.blade.php` | None — only `@vite(['resources/css/pos.css', 'resources/js/pos/main.js'])` | Yes — current POS PWA shell | Keep local-only. POS already works without CDN; offline cutover depends on Workbox precache fixes below. |
| `Modules/Quotation/Resources/views/emails/quotation.blade.php` | None (uses local `b3/bootstrap.min.css`) | Yes | Keep local. |

---

### 3.4 Current Workbox / Service Worker Behavior

- `vite.config.js` `globIgnores` currently ignores `**/app-*.js`, `**/app-*.css`, `**/chart-config-*.js`.
- It does **not** ignore `analytics-*.js`, `analytics-workspace-*.js`, or Chart.js's shared `auto-*.js` chunk.
- Current `public/build/sw.js` precache includes:
  - `/build/assets/pos-56b3a9df.css`
  - `/build/assets/main-3bcd8441.js`
  - `/build/assets/auto-1dde8b7e.js` (Chart.js shared chunk)
  - `/build/assets/analytics-workspace-97c2452d.js`
  - `/build/assets/analytics-da1e5543.js`
  - `/app/pos`, fallback image, icons, manifest
- Good: `/app/pos/session` is `NetworkOnly`; offline navigation is allowed only for `/app/pos` paths; POS shell has no CDN requests.
- Fix: add `**/analytics-*.js`, `**/analytics-workspace-*.js`, `**/auto-*.js` (and future admin-only vendor chunks) to `globIgnores`; verify after build that precache contains only POS CSS/JS, `/app/pos`, icons, image, and manifest.

---

## 4. Custom Frontend Code Audit

### 4.1 POS PWA (`resources/js/pos/**`, `resources/css/pos.css`, `Modules/Sale/Resources/views/pos/pwa.blade.php`)

**Working / preserve:**

- No CDN dependencies in the POS shell; Vite-only entries.
- `api.js` wraps fetch/JSON with error handling; `sync.js` catches sync failures and preserves queue/idempotency behavior with `client_uuid`; do not change sync payload, backoff, or rejected-sale logic.
- `sheet`/action handlers mostly catch async errors (`main.js` `handleAction(target).catch(...)`, backup import `.catch(...)`, scan code `.catch(...)`).
- Dynamic product text is mostly escaped via `fmt.escapeHtml`; images use escaped `src`.
- `sheets.close()` removes overlay and panel DOM; `sheets.update()` replaces only body HTML.

**Findings:**

1. **Camera lifecycle race/cleanup (`scanner.js`, `main.js`) — P1**
   - `scanner.start()` assigns `stream` only after `await getUserMedia`. If the scanner is closed/toggled off while permission is pending, `stop()` sees no stream; then the pending `start()` resolves and starts the camera/loop anyway.
   - `start()` does not stop an existing stream before replacing it if invoked concurrently.
   - Opening Search/Checkout/Backup/Queue sheets while scanner is open does not stop the camera; it streams behind the sheet.
   - No `pagehide`/`beforeunload` cleanup to stop camera tracks when leaving the page.
   - `detector` is not cleared in `stop()`.
2. **Sync timer/event cleanup (`sync.js`) — P2**
   - `setInterval(async () => { ... await db... })` has no `try/catch`; IndexedDB failure becomes an unhandled rejection.
   - `window.addEventListener('online', handleOnline)` uses an async listener that can reject during `db.sync_queue...modify()`.
   - `start()` adds interval and listeners with no `stop()` API/teardown.
3. **Sheets accessibility/focus (`ui/sheets.js`, `main.js`) — P2**
   - `aria-label` is the raw sheet name (`item`, `checkout`, etc.) instead of a human-readable label.
   - No Escape-key close, no focus trap, no focus restore to the opener.
   - `sheets.update()` replaces `body.innerHTML`; using keypad buttons or updates loses focused control.
   - Opening a sheet does not stop the scanner.
4. **POS accessibility/mobile (`pwa.blade.php`, `main.js`) — P2**
   - Viewport sets `maximum-scale=1, user-scalable=no`, preventing pinch-zoom.
   - `#pos-toast` has no `role="status"` / `aria-live`; scanner hint has no live region.
   - Existing touch targets are 48px and `pb-safe` is present; keep those.
5. **Minor dynamic escaping consistency**
   - Receipt share text uses `sale.receipt_number` without DOM escaping; it is local/generated, but standardize where inserted into HTML. Do not disturb pricing/format helpers.
6. **POS CSS**
   - `resources/css/pos.css` `.pos-*` classes are used by JS-generated markup; `pos-btn`, `pos-pill`, `pos-card`, `pos-key`, `pos-input`, `pb-safe`, `no-scrollbar` are all referenced. No dead POS classes found.

### 4.2 Admin JS (`resources/js/app.js`, `analytics*.js`, `chart-config.js`)

**Findings:**

1. **DataTables/CDN dependency and ordering (`app.js`, `main-js.blade.php`, `components/ui/datatable.blade.php`)**
   - `initDataTableShell()` relies on global `window.jQuery` + DataTables from CDN.
   - Yajra `$dataTable->scripts()` is placed in `@stack('page_scripts')`, which currently runs after synchronous CDN/footer vendor scripts.
   - Replacing CDN with a normal Vite `@vite(...)` module will defer execution and can break Yajra inline scripts. Plan: local vendor files loaded synchronously (or a deliberately classic-script vendor bundle) before `@stack('page_scripts')`.
2. **Dropzones (`app.js` `initDropzones`) — P2**
   - Two separate upload implementations (`bindSingle` for avatar, `bindGallery` for product gallery) duplicate fetch/upload/delete logic.
   - Upload errors are caught, but delete calls use `.catch(() => {})` and remove the preview/item immediately even if the server delete fails (silent desync).
3. **Inline delegated listeners (`components/sale-channel-switch.blade.php`) — P2**
   - Adds document-level `change` and `click` listeners each time the component is rendered; multiple renders would duplicate listeners (idempotent handler, but unnecessary work).
   - Should move into a once-bound `app.js` initializer or guard with a DOM dataset flag.
4. **Legacy chart fallback (`chart-config.js`) — P2/low**
   - Still loaded only for users without `access_reports` (`dashboard.blade.php:211-213`), so keep fallback behavior.
   - Contains a dead `currentMonthCategoriesChart` / `dashboard-data` branch referencing removed markup.
   - Its `.catch(() => {})` hides fetch failures silently; chart option helpers duplicate those in `analytics.js` / `analytics-workspace.js`.
5. **`analytics.js` / `analytics-workspace.js`**
   - Chart instances are destroyed/replaced via Chart registry before creating new charts; fetch errors are handled with UI error messages in the workspace code. No duplicate chart leak found.
   - Keep existing Chart.js behavior; only share helpers if refactoring chart-config fallback.
6. **Form shortcuts (`app.js`)**
   - Enter-key handler intentionally skips `search`, `combobox`, `#product-search`, `[data-enter-submit]`, login form, Livewire forms, and submits via `requestSubmit()` only for explicit `Ctrl/Cmd+Enter`/save shortcuts. No misfire found for POS scanner manual form (POS has its own submit handler and prevents default; clears input; calls `handleScanCode(...).catch`).

### 4.3 Blade / Inline Scripts Inventory

| File | Stack / behavior | Finding / Plan |
|---|---|---|
| `Modules/People/Resources/views/customers/create.blade.php:50` | `@push('scripts')` | **Broken**: no `@stack('scripts')` exists in layouts; B2B toggle never runs. Change to `page_scripts` or move to `app.js`. |
| `Modules/People/Resources/views/customers/edit.blade.php:50` | `@push('scripts')` | Same bug. |
| `resources/views/components/sale-channel-switch.blade.php:22` | `@push('page_scripts')` inline delegated listeners | Deduplicate/move to `app.js` once-bound handler. |
| `Modules/Product/Resources/views/products/_form.blade.php:154` | `page_scripts` margin/unit hint + desktop focus | Works; candidate for Vite/app.js if extracting inline scripts. Uses `@json($unitMap)`. |
| `Modules/Expense/Resources/views/expenses/edit.blade.php:41` | `page_scripts` amount warning | Works; small, low priority to bundle. |
| `Modules/User/Resources/views/roles/partials/permissions.blade.php:207` | Large `page_scripts` permissions filter/select-all | Works; candidate for Vite module extraction; low risk if moved carefully. |
| `resources/views/auth/login.blade.php:41` | Inline submit spinner/password toggle | Works; auth layout outputs `page_scripts`; keep or move to app.js. |
| `resources/views/components/analytics/ask-bar.blade.php:4`, `insights-card.blade.php:5`, `workspace.blade.php:4`, `dashboard.blade.php:210` | Push `@vite(...)` only | Fine; no inline logic to move. |
| `resources/views/components/analytics/chart-card.blade.php` | Inline `application/json` chart spec | Safe JSON encoding with `JSON_HEX_*`; keep. |
| `Modules/Sale/Resources/views/print-pos.blade.php:192` | `page_scripts` print/receipt behavior | Keep; print-only page. |
| `resources/views/components/ui/datatable.blade.php:102` | Yajra `$dataTable->scripts()` in `page_scripts` | Preserve ordering if CDN is replaced. |
| `resources/views/livewire/pos/includes/checkout-modal.blade.php` | Legacy jQuery maskMoney/modal | Dead legacy POS view; remove. |
| `Modules/Sale/Resources/views/pos/index.blade.php:39` | Legacy inline jQuery/Inputmask/onscan | Dead legacy POS view; remove. |
| `resources/views/includes/filepond-js.blade.php` | Unused CDN/script block | Dead include; remove. |
| `resources/views/vendor/sweetalert/alert.blade.php` | Unused override | Dead; remove. |
| `resources/views/vendor/datatables/print.blade.php` | Inline `window.print()` | Keep behavior; replace CDN CSS with local asset; escape raw output. |
| Error pages `resources/views/errors/{403,404,419,500}.blade.php` | `onclick="window.history.back()"` | Low-priority refactor to app.js handler or link. |
| Report show actions (`Modules/Adjustment/.../show.blade.php`, Livewire reports) | `onclick="window.print()"` | Low-priority refactor; prints still work. |

### 4.4 CSS Audit

- `resources/sass/app.scss` is Tailwind 3.4 (`@tailwind base/components/utilities`) plus custom admin components. It includes legacy Bootstrap-ish compatibility helpers (`.btn`, `.breadcrumb`, `.container-fluid`, `.row`, `.col-lg-5/.col-lg-7`) and DataTables wrapper overrides.
- `.container-fluid`, `.row`, `.col-lg-5`, `.col-lg-7` are commented as legacy POS checkout grid; actual legacy POS view is dead. Verify no admin/print/PDF view depends on them before removing.
- `resources/sass/app.scss` is loaded by admin/auth/error pages; `resources/css/pos.css` is POS-only and uses Tailwind 3 with custom `.pos-*` components. Both have real usage; do not remove whole files.
- `public/b3/bootstrap.min.css` is separate print/email CSS; keep.
- Tailwind 4 migration is a breaking change (`@tailwind` directives, `@tailwindcss/postcss`, config/theme changes, `@apply` behavior). Defer out of this upgrade pass.

### 4.5 Dead Legacy POS Code

- `PosController@index` returns `view('sale::pos.pwa')` (`Modules/Sale/Http/Controllers/PosController.php:71`); routes point to that controller (`Modules/Sale/Routes/web.php:17`). `Modules/Sale/Resources/views/pos/index.blade.php` is not returned by any route.
- Legacy views/components with no live route reference:
  - `Modules/Sale/Resources/views/pos/index.blade.php`
  - `resources/views/livewire/pos/checkout.blade.php`
  - `resources/views/livewire/pos/filter.blade.php`
  - `resources/views/livewire/pos/product-list.blade.php`
  - `resources/views/livewire/pos/includes/checkout-modal.blade.php`
  - PHP classes `app/Livewire/Pos/{Checkout,Filter,ProductList}.php` are referenced only by the dead POS views; confirm and remove only if approved (backend cleanup).
- Keep `Modules/Sale/Resources/views/pos/held.blade.php` and `held()` route; they are live.
- 14 modules still contain legacy `Modules/*/package.json` + `Modules/*/webpack.mix.js` scaffolding (28 files total: Adjustment, Currency, Expense, People, Product, Purchase, PurchasesReturn, Quotation, Reports, Sale, SalesReturn, Setting, Upload, User). Root build only uses Vite; no module build is wired. Safe cleanup candidate after approval.

### 4.6 Alpine / Livewire

- `livewire/livewire` 3.8.15 is installed. Livewire 3 ships Alpine; no standalone `alpinejs` npm package is used.
- `resources/views/livewire/product-cart.blade.php` uses `x-data` / `x-show`; keep Livewire's bundled Alpine. Do not add a second Alpine copy.
- `sale-channel-switch` calls `window.Livewire.dispatch('saleChannelChanged', ...)` when available; keep this event contract.

---

## 5. Proposed Changes by Group

### Safe to Remove

**npm packages (root) — remove in one dependency cleanup change:**

- `@coreui/coreui`, `@coreui/icons` (dead CSS/JS/icons)
- `bootstrap`, `popper.js` (no Bootstrap runtime import; admin uses custom CSS/Tailwind; Bootstrap Icons are bundled separately)
- `axios` (unused; fixes high direct audit advisory)
- `dexie-export-import` (unused; backup uses custom implementation)
- `jquery` (npm package unused; coordinate with local browser vendor replacement)
- `onscan.js` (dead legacy POS; script already missing)
- `laravel-mix`, `mini-css-extract-plugin`, `resolve-url-loader`, `sass-loader` (unused root legacy build tooling; removes majority of audit noise)

**Dead public assets and views:**

- `public/vendor/sweetalert/sweetalert.all.js`
- `resources/views/vendor/sweetalert/alert.blade.php` (unused override; **keep** Composer `realrashid/sweet-alert` and config because `toast()` helper/session alert config is used)
- `public/js/jquery-mask-money.js` (after removing legacy POS views)
- `public/js/dropzone.js`, `public/css/dropzone.css`
- `public/mix-manifest.json`
- `public/fonts/vendor/@coreui/**`, `public/images/vendor/@coreui/**` (~7 MB, 205 files)
- `public/images/fallback_profile_image.png`, `public/images/screenshot.jpg` (no references found; verify again before deletion)
- `resources/views/includes/filepond-css.blade.php`, `resources/views/includes/filepond-js.blade.php`
- Legacy POS views:
  - `Modules/Sale/Resources/views/pos/index.blade.php`
  - `resources/views/livewire/pos/checkout.blade.php`
  - `resources/views/livewire/pos/filter.blade.php`
  - `resources/views/livewire/pos/product-list.blade.php`
  - `resources/views/livewire/pos/includes/checkout-modal.blade.php`
- Legacy module build scaffolding: `Modules/*/package.json`, `Modules/*/webpack.mix.js` (14 modules, 28 files) — verify no external tooling depends on them.
- Optional backend cleanup after approval: `app/Livewire/Pos/{Checkout,Filter,ProductList}.php` once dead views are removed.

**Do not remove:** `public/vendor/datatables/buttons.server-side.js`, `public/b3/bootstrap.min.css`, `public/icons/*`, `public/images/{fallback_product_image.png,person.png,logo.png,favicon.png}`, `public/favicon.ico`, admin/analytics Vite entries, `@playwright/test`.

### Upgrade

1. **Vite and Laravel Vite plugin (recommended in this pass)**
   - `vite` 4.5.5 -> **8.4.4**
   - `laravel-vite-plugin` 0.7.8 -> **3.2.1** (peer requires Vite `^8.0.0`; Node 26.15.0 satisfies engines `^20.19.0 || >=22.12.0`)
   - `vite-plugin-pwa` 2.0.0 already supports Vite `^3.1–^8`; keep at 2.0.0 and verify Workbox build.
   - Addresses critical Vite audit entry; rerun `npm run build` and browser checks after upgrade.
2. **Compiler/PostCSS patch/minor**
   - `autoprefixer` 10.4.20 -> 10.7.1
   - `sass` 1.83.0 -> 1.109.0 (stay in 1.x; Sass 2.x deferred)
3. **Replace CDN with local/bundled assets**
   - Add `bootstrap-icons` locally and bundle its CSS/fonts (or vendor CSS + font files) so the 72 Blade `bi bi-*` usages work without jsDelivr.
   - Vendor local jQuery 3.7.1, DataTables 1.13.8, DataTables Buttons 2.4.2 (and required CSS) under `public/vendor/` or equivalent, loaded synchronously before `@stack('page_scripts')`. Keep existing Yajra `buttons.server-side.js`.
   - Do not use a deferred Vite module for jQuery/DataTables unless Yajra page scripts are refactored to wait for it; current inline Yajra scripts require globals at execution time.
   - Keep `vite-plugin-pwa` 2.0.0; note moderate audit advisory via `workbox-build` and verify after Vite upgrade.
4. **Deferred / not in this pass**
   - Tailwind CSS 4.3.5 migration: breaking config/PostCSS/`@apply` changes; keep Tailwind 3.4.17 now and plan separately.
   - Sass 2.x major: not needed now.

### Refactor/Fix

**P1 — Functional/security fixes**

1. **Customer B2B toggle**
   - Change customer create/edit `@push('scripts')` to `@push('page_scripts')`, or better move the toggle to `app.js` (generic `[data-customer-type]` handler).
   - Initial state must hide `[data-b2b-fields]` for B2C and show them for B2B/old input; verify create/edit and 422 validation states.
2. **POS camera lifecycle**
   - In `scanner.js`: stop any existing stream before starting; use a start/stop generation token so a pending `getUserMedia` result is discarded if `stop()` or close occurred; clear detector on stop; guard concurrent `start()`.
   - In `main.js`: stop scanner when opening Search/Checkout/Backup/Queue sheets (or have `sheets.open()` trigger a callback) and on `pagehide`; keep current `scanner-toggle`/`scanner-close` behavior.
   - Do not touch POS pricing/unit/sync invariants.
3. **PWA/Workbox precache hygiene**
   - Add `**/analytics-*.js`, `**/analytics-workspace-*.js`, `**/auto-*.js` to `vite.config.js` `globIgnores`.
   - Rebuild and confirm `public/build/sw.js` precaches only POS CSS/JS + `/app/pos` + icons/fallback/manifest.
4. **DataTables print override**
   - Replace `https://maxcdn.bootstrapcdn.com/bootstrap/3.3.5/css/bootstrap.min.css` with `asset('b3/bootstrap.min.css')`.
   - Escape `{{ $key }}` / `{{ $value }}` instead of raw `{!! !!}` (verify print/export output remains correct).
5. **Remove CDN includes**
   - `main-css.blade.php`: remove DataTables CSS CDN after local CSS is in place; replace Bootstrap Icons CDN with local/bundled CSS.
   - `main-js.blade.php`: replace jQuery/DataTables/Buttons CDNs with local synchronous vendor assets in the correct order.

**P2 — Hardening/refactors**

6. **POS sync robustness**
   - Wrap interval callback and `handleOnline` in `try/catch`; add `stop()` method to remove interval/listeners.
   - Preserve `client_uuid`, queue ordering, retry/backoff, `needs_review`, and `pullAll` behavior.
7. **POS sheets/accessibility**
   - Add human-readable `aria-label` per sheet, Escape close, focus trap + focus restore, and preserve/restore focused keypad control on `sheets.update()` where practical.
   - Add `role="status" aria-live="polite"` to toast; `aria-live="polite"` to scanner hint.
   - Remove `maximum-scale=1, user-scalable=no` from POS viewport meta.
8. **Dropzone error handling/dedup**
   - Extract shared upload/delete helper; surface delete failures and only remove UI after confirmed success or restore on failure.
   - Keep endpoint names, `data-*` hooks, CSRF headers, max files/size validation, and avatar/gallery modes.
9. **Sale channel switch listener dedupe**
   - Move document-level change/click handlers to a once-bound `app.js` initializer; keep `window.jadeSetSaleChannel` and Livewire event dispatch behavior.
10. **Chart fallback cleanup**
    - Remove dead `currentMonthCategoriesChart` / `dashboard-data` branch from `chart-config.js`; add a small visible/logged fallback instead of empty `.catch(() => {})`; optionally share chart base options with analytics helpers.
11. **Inline script extraction (optional follow-up)**
    - Move customer toggle, expense threshold warning, product margin/unit hints, permissions grid tool, and login spinner into Vite modules or `app.js`; keep page-specific print scripts inline or convert to data actions.
    - Replace error/print inline `onclick` attributes with delegated `app.js` handlers in a low-risk pass.
12. **Legacy CSS cleanup**
    - Remove legacy POS grid rules (`.container-fluid`, `.row`, `.col-lg-5`, `.col-lg-7`) from `resources/sass/app.scss` after dead POS views are removed and admin/print dependency check passes.

### Leave Alone

- POS financial invariants, pricing math, tax/discount calculations, rounding, and multi-unit conversions (`pc`, `pack`, `case`, `kg`) in `resources/js/pos/pricing.js`, `format.js`, and `main.js`.
- Dexie schema, offline queue, sync payloads, retry/backoff, and `client_uuid` idempotency in `resources/js/pos/db.js` and `sync.js` (only add guarded error handling/teardown).
- Existing POS local-only Vite shell in `Modules/Sale/Resources/views/pos/pwa.blade.php` (no CDN).
- `chart.js` 4.6.3, `dexie` 4.4.7, `vite-plugin-pwa` 2.0.0 (already current; monitor PWA/workbox advisory).
- Tailwind CSS 3.4.17 / current `app.scss` build setup for this pass (Tailwind 4 deferred).
- Livewire 3.8.15 and its bundled Alpine; `x-data` / `x-show` in `livewire/product-cart.blade.php`.
- Bootstrap Icons visual classes (`bi bi-*`) until local replacement is in place; keep their appearance.
- `realrashid/sweet-alert` Composer package/config and `session('alert.config')` consumption in `layouts/app.blade.php` (the custom toast uses it; only remove unused JS/view override).
- Yajra DataTables, `resources/views/vendor/datatables/*`, and `public/vendor/datatables/buttons.server-side.js`.
- `public/b3/bootstrap.min.css` for quotation email/print.
- `public/icons/*`, `fallback_product_image.png`, `person.png`, `logo.png`, favicon assets.
- `@playwright/test` 1.66.1 for Phase 3.
- Analytics chart code in `analytics.js` / `analytics-workspace.js` (current Chart destroy/fetch error handling looks sound; only share helpers if needed).

---

## 6. Proposed Phase 2 Order (After Approval)

1. **Dependency/asset cleanup:** remove unused npm packages and dead public assets/views/includes; verify no references remain.
2. **Fix P1 bugs:** customer B2B toggle; POS scanner lifecycle; DataTables print escaping/local CSS; Workbox `globIgnores`.
3. **Local vendor assets / CDN removal:** add local Bootstrap Icons + jQuery/DataTables/Buttons; update `main-css`/`main-js` synchronously; verify Yajra DataTable scripts and admin tables still initialize.
4. **Upgrade Vite stack:** Vite 8.4.4 + `laravel-vite-plugin` 3.2.1 + autoprefixer 10.7.1 + sass 1.109.0; resolve any build/PWA incompatibility.
5. **P2 refactors:** sync guards; sheets accessibility; dropzone error handling/unification; sale-channel listener dedupe; chart fallback cleanup.
6. **Optional cleanup:** module webpack files, legacy POS PHP components, legacy CSS rules, remaining inline script extraction (only after approval and focused checks).

Each step should be a small logical commit (no push unless requested). Before/after each risky step, run the smallest relevant check; final Phase 2 gate is `npm run build` exit `0`.

---

## 7. Proposed Phase 3 Verification

After Phase 2 edits:

1. `npm run build` — must exit `0`.
2. `php vendor/phpunit/phpunit/phpunit --colors=never` — must exit `0`.
3. Playwright functional checks at mobile `390x844` and desktop `1440x900`, failing on any `console.error`, uncaught page error, or unexpected HTTP `>= 400`:
   - **POS:** load; quick-pick tap; search/barcode add including `pc`, `case`, and decimal `kg`; B2C/B2B toggle; checkout change math; Hold/Void; `offline` reload; queued sync replay with `client_uuid` idempotency.
   - **Admin forms/drawers:** create/edit modals and drawers; inline edits; `422` validation errors; customer B2C/B2B field toggle; product dropzone upload/remove; DataTables load/search/export/print; permissions grid.
   - **Analytics/reports:** dashboard workspace, Reports business brief/chart cards, Ask Your Data/pin/chart rendering, date/channel filters.
   - **PWA/offline:** POS reload offline uses precached local assets only; no admin analytics chunks fetched by POS; no CDN requests required.

---

## 8. Approval Gate

No code, dependencies, or assets have been changed. Please approve Phase 2 scope (or specify exclusions, e.g. whether to include Vite 8 / local vendor replacement / inline script extraction / legacy PHP cleanup) before edits begin.
