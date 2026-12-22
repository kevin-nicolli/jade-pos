# Reports & Charts Audit — `jade-pos`

**Date:** 2026-12-19
**Status:** PHASE 1 complete — implementation follows in Phases 2–5.
**Scope:** Dashboard controller/view, six Report pages and Livewire classes, `resources/js/chart-config.js`, admin layout/CSS, chart and AI dependencies.

## 1. Current State

| Area | What exists today | Condition |
|---|---|---|
| Dashboard | `DashboardController@index` + `resources/views/dashboard.blade.php`; 4 legacy AJAX chart endpoints | Only current-month/7-day views; no date range, compare, or AI insights |
| Profit / Loss | Livewire `ProfitLossReport` + summary stat cards | 9 stats, no chart, no CSV export, no detail table |
| Sales Report | Livewire `SalesReport` + paginated table/mobile cards | Filters only; no charts, no compare |
| Purchases Report | Livewire `PurchasesReport` + table/mobile cards | Filters only; no charts, no compare |
| Sales Return Report | Livewire `SalesReturnReport` + table/mobile cards | Filters only; no charts, no compare |
| Purchases Return Report | Livewire `PurchasesReturnReport` + table/mobile cards | Filters only; no charts, no compare |
| Payments Report | Livewire `PaymentsReport` + table/mobile cards | Only Cash/Other methods offered; no charts/compare |
| Charts | `resources/js/chart-config.js` using `chart.js/auto` | Dashboard only; `chart.js` was `^4.4.3`, now pinned to `4.6.3` |
| AI | None in app; `openai-php/laravel` in composer; `laravel/ai` v1.6 installed | No config flag, no prompt, no cache, no fallback |
| Tests | `DashboardReportingTest` (3 tests) | Covers old endpoints only; no analytics/AI tests |

Existing route names to preserve: `dashboard`, `current-top-products.chart`, `sales-purchases.chart`, `current-month.chart`, `payment-flow.chart`, `profit-loss-report.index`, `sales-report.index`, `purchases-report.index`, `sales-return-report.index`, `purchases-return-report.index`, `payments-report.index`. Existing CSV export buttons (`data-export-csv`) and `window.print()` buttons must stay.

## 2. Confirmed Findings

### 2.1 Missing Metrics

1. **KPI deltas are calendar-month based, not period-over-period.** Dashboard compares only current vs previous month with raw difference (no `%` up/down), and has no equal-length previous-period comparison for arbitrary ranges.
2. **Gross/Net Profit is wrong or incomplete.**
   - `DashboardController@index` loads every completed sale with `saleDetails` into PHP and computes cost as `product_cost × quantity`. It ignores `base_quantity`/`conversion_factor`, so multi-unit sales (pack/case/kg) get the wrong cost.
   - Dashboard profit subtracts product cost from sales minus sale returns, but never subtracts operating expenses, so it is **not net profit**.
   - `ProfitLossReport::calculateProfit()` loads all completed sales and adds `$saleDetail->product->product_cost` **without multiplying by quantity**; it also ignores `base_quantity` and can fail on null products.
3. **No expenses KPI, net profit, transaction count, average basket, or low-stock count on Dashboard.** Expenses exist only in `currentMonthChart`.
4. **No revenue vs expenses vs profit time series.** Dashboard has 7-day sales/purchases/expenses bars and a 12-month payment flow; no daily/weekly/monthly selectable series.
5. **No B2C vs B2B split and no unit-type breakdown** (`pc`, `pack`, `case`, `kg`). `sale_details.is_wholesale`, `unit_short_name`, `quantity`, and `base_quantity` exist but are unused by reports.
6. **No payment method split or open credit balance.** `sales.payment_method`, `sale_payments.payment_method`, and `sales.due_amount` exist. The app does not yet have Maya/GrabPay options in payment forms, but the analytics breakdown will expose those buckets (zero until used). Open utang/credit has no customer credit-limit table; open credit balance can be computed from completed sales' due amount.
7. **No peak hours or day-of-week distribution.** `sales.created_at` exists; nothing groups by hour/weekday.
8. **Top products only by profit for current month on Dashboard; no Revenue/Profit/Quantity switch;** `currentTopProducts` only by quantity. Profit formula ignores `base_quantity` and uses current product cost.
9. **No Slow/Dead Stock report.** Products with no completed sale in 30+ days are not identified.
10. **No Void / Return / Adjustment / Discount exception summary.** `sales.status = Void`, `voided_at`, `sale_returns`, `purchase_returns`, `adjustments/adjusted_products`, `sales.discount_amount`, `sale_details.product_discount_amount` exist but are not summarized.
11. **No Cash vs Purchases vs Expenses summary.** Dashboard doughnut lumps completed sales, purchases, and expenses into one composition chart; it does not show cash received/paid or net cash.
12. **No AI Summary & Recommendations card**, feature flag, cache, or fallback.

### 2.2 Misleading or Broken Visuals

1. **Dashboard “Overview” doughnut is misleading.** It plots Sales, Purchases, and Expenses as parts of one whole. They are different money flows, not a composition of a total. Replace with Revenue vs Expenses vs Profit time series and separate Cash vs Purchases vs Expenses comparison.
2. **Dashboard “Top Product Categories” uses `polarArea`** with flat colors and no drill-down; not intuitive for ranking and hard to read on mobile. Replace with a ranked doughnut/bar with drill-down and a table.
3. **Expenses time series is off by one day.** `expensesChartData()` builds `dateBuckets(6, ...)` while sales/purchases use 7 days and `salesPurchasesChart()` merges three arrays of different lengths; the earliest day is misaligned.
4. **Silent chart failures.** `chart-config.js` swallows `fetch` errors with `.catch(() => {})`; failed/empty charts show blank canvases with no message or retry.
5. **Tooltips are not PHP-currency formatted** (`formatMoney` has no `₱`) and have no `tabular-nums` alignment.
6. **No charts on any Report page**; reports are static tables/stat cards only.
7. **`chart.js` loaded only from dashboard push** (`@vite('resources/js/chart-config.js')`); reports have no chart bundle.
8. **`PaymentsReport` method filter only offers Cash/Other** while stored methods include GCash, Bank Transfer, Cheque, Store Credit; other values cannot be filtered.
9. **Profit/Loss has no CSV export** and no summary table to export.
10. **Dashboard charts not actionable:** no click-to-drill-down from bars/slices/product rows to filtered tables or sales.

### 2.3 Slow or Unindexed Queries

1. **N+1 and full-table PHP loops.** `DashboardController@index` and `ProfitLossReport::calculateProfit()` load all completed sales and all `saleDetails` (which eager-load `product` per detail) into PHP. This gets slower as sales grow and breaks on large ranges.
2. **`whereMonth` / `whereYear` and `whereDate` block index use.** Dashboard uses calendar month/year functions; reports use `whereDate` on indexed `date` columns. Date-range queries should use `whereBetween('date', [$start, $end])` / `>=`/`<=` on date columns.
3. **Repeated queries per Livewire render.** Report components run aggregate/count queries in `render()` and again on `generateReport()`, even before the report is generated.
4. **Existing indexes are present** (`sales_status_date_idx`, `sales_date_idx`, detail `sale_id`/`product_id`, payments date, expenses date, etc. from `2026_12_18_000001`), but old query shapes do not use them well. Peak-hour grouping uses `created_at`, which has no dedicated index; range-filtering through `sales_status_date_idx` first is acceptable, and caching removes repeat cost.
5. **No analytics query cache.** Dashboard and each chart endpoint query the database on every page load / chart refresh.

### 2.4 Mobile Layout Overflows / Gaps

1. Dashboard tables (Top Products, Top Categories) use horizontally scrolling `.admin-table-wrap` instead of mobile cards, so key ranking data is hidden off-screen at `390px`.
2. Chart cards use fixed `h-64`/`h-72` wrappers without `min-w-0` on grid children; Chart.js canvases can push grid tracks wider than the viewport.
3. No horizontally swipeable preset pill row; no mobile-first date/custom controls or compare toggle.
4. Report mobile table cards already exist for four reports (good), but P&L has no detail/summary table; old filter forms take many vertical blocks before data, and charts (when added) need stacked single-column cards at `390px`.
5. Print CSS already hides sidebar/buttons and shows `.print-table`; new chart/AI cards must drop out cleanly on print and preserve report tables/CSV controls.

### 2.5 Validation / Logic Bugs Found in Report Code

1. Livewire report rules use `before:end_date` and `after:start_date`: **same-day ranges such as “Today” are rejected**. Presets such as Today require `start <= end` validation.
2. `ProfitLossReport` calculates payments received/sent from payment tables but expenses in “payments sent” are added again separately from expenses report; confirm formulas when moving to `AnalyticsService` to avoid double counting (Cash summary will keep purchases/expenses cash out separate from net profit).
3. `DashboardController@currentTopProducts` / old chart endpoints require `request()->ajax()` (404 otherwise); existing tests send `X-Requested-With`. Keep this behavior for old routes while adding clean analytics routes.
4. `Expense::getDateAttribute` formats dates as `d M, Y`; raw DB queries must use DB columns, not model accessors, to avoid Carbon parse errors.

## 3. Backend Metrics & Chart Upgrades Map

### Shared `AnalyticsService` (new `app/Services/Analytics/AnalyticsService.php`)

Resolved date range (`start`, `end`, `preset`, previous period of equal day count), cached per normalized range + filter key for 5 minutes. All SQL is `ONLY_FULL_GROUP_BY` safe (every non-aggregate selected column is in `GROUP BY`, or grouped in PHP from date-keyed rows). Money returned as floats rounded to 2 decimals (pesos); counts are integers; percentages rounded to 1 decimal.

- **KPI summary:** Revenue (completed sales minus completed sale returns), Gross Profit (Revenue minus COGS), Expenses, Net Profit (Gross Profit minus Expenses), Transactions (completed sales count), Average Basket (Revenue ÷ Transactions, 0 when none), Low-Stock Count (current products at/below alert). Each KPI includes value, previous value, delta percent (null when previous is 0 and current is non-zero; 0 when both zero; low-stock delta has no history and is marked unavailable), direction up/down/flat.
- **COGS formula:** `SUM(CASE WHEN sd.base_quantity > 0 THEN sd.base_quantity ELSE sd.quantity END * p.product_cost)` in cents; preserves legacy rows with zero `base_quantity` and supports decimal `kg`/multi-unit correctly.
- **Time series:** daily/weekly/monthly buckets for Revenue, Expenses, Profit (net), Gross Profit; also `purchases` series for the Purchases report. Daily rows are grouped by the `date` column in SQL, then rolled up in PHP into week/month buckets (portable SQLite/MySQL).
- **Breakdowns:** B2C vs B2B (by `sale_details.is_wholesale`) and unit types (`pc`, `pack`, `case`, `kg`, plus any other unit found) with revenue and quantity.
- **Payments:** fixed method buckets `Cash`, `GCash`, `Maya`, `GrabPay`, `Store Credit / Utang`, plus `Other`, with completed sales amounts; `open_credit_balance` = sum of `due_amount` on completed sales with due > 0. Also cash received/paid buckets for cash summary.
- **Peak:** 24 hour buckets (revenue, transactions) and 7 weekday buckets (Mon–Sun, revenue, transactions), with peak hour/day labels. Portable driver expression for hour/weekday (`HOUR`/`DAYOFWEEK` on MySQL, `strftime` on SQLite).
- **Top products:** top 10 with revenue, profit, quantity and base quantity, all sortable client-side and via `metric=revenue|profit|quantity`; profit uses `sale_details.sub_total - product_cost × base_quantity` in cents.
- **Slow/Dead Stock:** active products with no completed sale in the 30 days ending at range end, plus never-sold products older than 30 days; returns last sale date, days since last sale, stock on hand, stock value, limit 15.
- **Exceptions:** voids (count/amount in range), completed sale returns (count/amount), completed purchase returns (count/amount), adjustments (count and net/adjusted units), discounts (order-level + line-level total and discounted sale count).
- **Cash summary:** cash in (sale payments + purchase-return payments), cash out (purchase payments + sale-return payments + expenses), net cash, plus completed Sales, Purchases, and Expenses totals for comparison.

### Page Upgrade Map

| Page | KPIs / metrics | Charts | Detail additions |
|---|---|---|---|
| **Dashboard** | All 7 KPIs with compare deltas | Revenue/Expenses/Profit combo with Bar/Line toggle; B2C/B2B + unit bars; payment doughnut; peak-hour + weekday bars; top products switchable Revenue/Profit/Quantity; slow stock; exceptions; cash vs purchases vs expenses | Mobile cards for top products/low stock; drill-down links to reports/sales; AI card; recent transactions/POS card retained |
| **Profit / Loss** (`profit-loss-report.index`) | Revenue, Gross Profit, Expenses, Net Profit, Transactions, Average Basket, compare | Revenue vs Expenses vs Profit bar/line; cash vs purchases vs expenses | Add summary table (sales, returns, purchases, expenses, gross/net profit, cash) for print/CSV; AI card |
| **Sales Report** (`sales-report.index`) | Revenue, Gross Profit, Transactions, Average Basket, discounts, compare | Time series; top products (metric switch); B2C/B2B & units; payment split; peak hours; exception summary | Existing paginated table/mobile cards kept, synced to preset range; AI card; CSV/Print kept |
| **Purchases Report** (`purchases-report.index`) | Purchases, Expenses, Net Cash, compare plus revenue context | Purchases vs Expenses vs Revenue time series; cash summary; slow stock | Existing table kept; exception summary; CSV/Print kept; AI card |
| **Sales Return Report** (`sales-return-report.index`) | Revenue, Returns amount, Return count, Net Profit, compare | Revenue/Profit time series; returns/voids exception chart; top products; unit breakdown | Existing table kept; CSV/Print kept; AI card |
| **Purchases Return Report** (`purchases-return-report.index`) | Purchases, Purchase returns, Net Cash, compare | Purchases/Expenses time series; cash summary; slow stock; exceptions | Existing table kept; CSV/Print kept; AI card |
| **Payments Report** (`payments-report.index`) | Cash in, Cash out, Net cash, Open credit, compare | Payment method doughnut; cash flow bars; peak hours | Existing table kept; add all payment method filter values; CSV/Print kept; AI card |

### New JSON Endpoints (auth session, read-only, aggregated only)

- `GET /analytics/overview` — full payload resource (KPIs + all chart blocks; used for initial render and full updates).
- `GET /analytics/kpis`, `/analytics/timeseries`, `/analytics/breakdown`, `/analytics/payments`, `/analytics/peak`, `/analytics/products`, `/analytics/exceptions` — focused resources for dynamic chart updates without full-page reload.
- `GET /analytics/ai-summary` and `POST /analytics/ai-summary` — cached insight card / regenerate.
- Query parameters (validated by `AnalyticsRequest` Form Request): `preset=today|7d|30d|this_month|custom`, `start_date`, `end_date` (`Y-m-d`, `start_date <= end_date`), `compare=0|1`, `metric=revenue|profit|quantity`, `group_by=daily|weekly|monthly`. Default: `30d`. No filters that expose PII.

### AI Card Plan

- Feature flag `AI_INSIGHTS_ENABLED=false` by default in `config/ai.php` (env `AI_INSIGHTS_ENABLED`), plus `AI_INSIGHTS_PROVIDER`, `AI_INSIGHTS_MODEL`, `AI_INSIGHTS_CACHE_MINUTES=30`.
- `BusinessInsightsService` builds an aggregate-only prompt payload (no customer names/phones/emails, no notes, no raw rows), caches output for 30 minutes keyed by `report_type + normalized range + filters`, returns `summary` (2–3 sentences), `recommendations` (3–5 bullets), `source` (`ai`|`rule_based`), `generated_at`, `cached`, `enabled`.
- `BusinessAdvisorAgent` uses Laravel AI SDK (`Laravel\Ai\Promptable`) and only runs when enabled and a provider key is configured. Provider/model failures are caught, logged without metrics payload, and fall back.
- Deterministic PHP `RuleBasedInsightGenerator` always computes useful executive summary and 3–5 concrete bullets: low stock restock, low/negative margin warnings, peak-hour staffing, slow-stock promos, open credit/utang reminders, discount/return/void exceptions.
- `Regenerate` POST forces cache refresh; skeleton UI while loading; displays `Last updated` and source label.

### Frontend Design Plan

- Pin/install `chart.js@4.6.3` (done) and bundle via Vite with a new reusable `resources/js/analytics.js`; remove old dashboard-only chart markup/script dependency from the new dashboard (legacy endpoints remain for tests).
- Reusable Blade components: `<x-analytics.toolbar>`, `<x-analytics.kpi-grid>`, `<x-analytics.chart-card>`, `<x-analytics.workspace>`, `<x-analytics.insights-card>`.
- Global preset pills (`Today`, `7D`, `30D`, `This Month`, `Custom`) horizontally scrollable on mobile, compare toggle, custom start/end controls, Print and CSV buttons.
- Chart.js interactive: bar/line switch, metric switch, click/tap drill-down (bar/slice updates top-products table or navigates to sales report with date/method/product filter), PHP `₱` tooltips with `tabular-nums`, empty/error states, fixed min-heights, `min-w-0` responsive containers.
- Design tokens: white cards, `border-stone-200` (1px), `rounded-2xl`, `bg-stone-50` page, emerald/amber/slate/red/sky/violet semantic palette, daylight readable.
- Report views get workspace above existing Livewire tables; toolbar dispatches `analytics:range` so Livewire date fields + tables follow the chosen preset. Existing route names, filter forms, exports, and mobile cards remain intact.

## 4. Privacy & Resilience Notes

- Only aggregated metrics go to the AI prompt; tests will assert no customer PII/raw table fields are included in the prompt payload.
- Cache prevents repeated provider calls; forced regenerate bypasses cache.
- No key, feature disabled, or provider exception returns HTTP 200 with rule-based insights and `source=rule_based`; never a 500.

## 5. Verification Plan

- PHPUnit: `AnalyticsService` math (gross/net profit, period delta, zero-sales edge, decimal kg COGS), JSON endpoint schema/200 for all analytics routes, AI fallback when disabled and when narration fails, AI cache/regenerate behavior.
- `php vendor/phpunit/phpunit/phpunit --colors=never` and `npm run build` must exit `0`.
- Playwright at `390x844` and `1440x900` on Dashboard and Report pages: zero console errors, zero horizontal overflow, charts render with data, preset switching updates dynamically, print and CSV buttons work.
