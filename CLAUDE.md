# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

`99x/craft-commerce-reports` — a Craft CMS plugin (PSR-4 root `NinetyNineX\CraftCommerceReports\` → `src/`) that adds a sales-analytics/reporting section to Craft Commerce's control panel. It requires `craftcms/cms ^5.5` and `craftcms/commerce ^5.2`, PHP `>=8.2`. This is the plugin's own standalone repository (published to the Craft Plugin Store as `99x/craft-commerce-reports`), with a `.ddev/` config for local development (`ddev start`, then `ddev composer install`) and GitHub Actions CI (`.github/workflows/tests.yml` runs `composer test` on push/PR to `main`; `.github/workflows/create-release.yml` cuts a GitHub Release when the Plugin Store dispatches a `craftcms/new-release` event for a new tag).

## Commands

```bash
composer check-cs   # ECS (Easy Coding Standards) check, Craft CMS 4 ruleset — src/ + ecs.php
composer fix-cs      # ECS check --fix
composer phpstan     # PHPStan level 5 over src/, memory-limit=1G
composer test        # runs check-cs then phpstan — this is what CI runs on every push/PR
```

There is no test suite in this repo (no PHPUnit config/tests directory) — verification is via `phpstan`/`ecs` plus manual exercise of the CP UI in a Craft install with Commerce (use the ddev environment for this).

Console commands (controller ID `commerce-reports`, run via `./craft` inside the ddev container or any Craft install this plugin is installed into):

```bash
./craft commerce-reports/aggregate/last-days --days=7      # rebuild aggregates for the last N days
./craft commerce-reports/aggregate/cleanup --daysToDelete=30  # delete aggregated rows (prompts for confirmation)
./craft commerce-reports/seed/orders --orders=500 --months=6  # generate fake Commerce orders/products/gateways for testing reports
./craft commerce-reports/seed/clean                          # remove seeded data + truncate report tables
```

## Architecture

### Two-stage pipeline: raw Commerce data → aggregate tables → reports

Reports are never computed live from `commerce_orders`/`commerce_lineitems` at request time (too slow at scale). Instead there's a background aggregation pipeline:

1. **Aggregation** (`services/AggregationService`) reads raw Commerce tables (`commerce_orders`, `commerce_lineitems`, `commerce_orderadjustments`, `commerce_gateways`, `categories`/`relations` for product categories, `users`) for a given date range + site, and upserts daily-grouped rows into five dedicated tables created by `migrations/Install.php`:
   - `commerce_reports_daily_stats` — orders/sales/active-vs-inactive-user/abandoned-cart/cart totals, one row per (siteId, date)
   - `commerce_reports_payment_stats` — per (siteId, gatewayId, date)
   - `commerce_reports_category_stats` — per (siteId, categoryId, date); requires a Categories field to be configured (see Settings below)
   - `commerce_reports_customer_stats` — per (siteId, customerId, date)
   - `commerce_reports_coupon_stats` — per (siteId, couponCode, date); rebuilt via delete+insert rather than upsert
2. **Report querying** (`services/ReportAggregateService`) queries only the aggregate tables (never joins back to raw Commerce tables), grouping/summing by the requested period (daily/weekly/monthly/yearly) and applying filters from the condition object. This is what `ReportController::actionReport` actually calls.

`services/ReportService` is an older/parallel implementation with the same report-shape method names (`getSalesByVolume`, `getSalesByCategory`, etc.) that queries Commerce's live tables directly rather than the aggregate tables. It is still registered as the `reportService` component and is the sole backer of `get_currency_symbol()` (via `twig/FormatHelpersExtension`), but its report-data methods are not called from `ReportController` — `ReportAggregateService` is the live path for report rendering. Don't assume both are equally "current"; check which one a call site actually resolves to before changing report logic.

### Background processing & progress tracking (`services/ProcessingDataService`)

- On plugin install (`Plugins::EVENT_AFTER_INSTALL_PLUGIN` in `Plugin.php`), queues one `jobs/BuildMonthlyAggregatesJob` per calendar month between the earliest order and today (`queueInitialDataProcessing`).
- On every report page load (`ReportController::actionReport`), calls `checkAndProcessRecentData()`, which uses an atomic `Craft::$app->getCache()->add()` lock (60s TTL) to queue one job per missing day since the last aggregated date, without double-queuing across concurrent requests.
- Progress/status is tracked entirely in the Craft cache (key `commerce-reports-processing-status`, 30-day TTL) as a status array (`type`, `total`, `completed`, `status`, `periods`, `error`), polled by the CP UI via `actionProcessingStatus` (`_components/_processing_status.twig` + JS polling, not inspected in detail — check that template/JS together when touching progress UI).
- Changing the category field in plugin settings (`Plugin::attachSettingsChangeListener`) triggers `reprocessCategoryData()`: truncates `commerce_reports_category_stats` and re-queues one job per month with `processingType = 'category-reprocess'`, which makes `BuildMonthlyAggregatesJob` call `buildCategoryStatsForDateRange` instead of the full `buildAggregatesForDateRange`.
- All three processing types (`initial`, `recent`, `category-reprocess`) reuse the same `BuildMonthlyAggregatesJob`, distinguished only by `processingType` and by whether `startDate`/`endDate` span a month or a single day.

### Filters (`conditions/`)

`ReportFilterConditionSimple` extends Craft's `BaseCondition` and is rendered/submitted like a native Craft condition builder. Available condition rules depend on `reportType`:
- `OrderDateConditionRule` — always available; date range (falls back to a rolling window keyed off `period` if no explicit range is set)
- `LimitConditionRule` — only for `sales-by-coupon`, `sales-by-customer`, `sales-by-category`, `sales-by-payment`
- `CustomerConditionRule` — only for `sales-by-customer`

`ReportAggregateService::getFilterCondition` caches the last-submitted filter config per user+reportType in the Craft cache (24h TTL) so filters persist across page loads without a DB table. When adding a new report type that needs filtering, update `selectableConditionRules()` in `ReportFilterConditionSimple` and the `getReportData()` match in `ReportAggregateService`.

### Adding a new report type

Touch all of these together:
1. `services/ReportAggregateService::getReportOptions()` — add the entry (drives nav + routing)
2. `services/ReportAggregateService::getReportData()` match statement + a new private `get*()` method querying the aggregate tables
3. `src/templates/_reports/<report-type>.twig` — extends `_components/_base_report.twig`, filename must match the report's `name`/URL slug (`ReportController::actionReport` renders `commerce-reports/_reports/<reportType>` directly)
4. If the report needs non-default filters, update `ReportFilterConditionSimple::selectableConditionRules()`

### Routing & CP navigation (`Plugin.php`)

CP URL rules are registered manually (not via standard Craft plugin route conventions): `commerce-reports`, `commerce-reports/<reportType>`, plus JSON endpoints `processing-status`, `force-sync`, `cleanup-data`, all mapping to `ReportController`. The CP nav item is spliced in immediately after Commerce's own nav item (`Plugin::attachEventHandlers`), and `getCpNavItem()` intentionally returns `null` since navigation is added via the `EVENT_REGISTER_CP_NAV_ITEMS` event instead of the standard plugin nav mechanism.

### Settings (`models/Settings`)

Two fields: `salesByProductCategoryField` (handle of a Categories field on product types — enables the category report and drives `AggregationService::buildCategoryStatsForRange`'s join; typed `string|array|null` because Craft can hydrate an array value here before `beforeValidate()` normalizes it) and `logsEnabled` (gates `HelperFunctionService::log()`, which normally queues a `queue/jobs/StoreLogJob` that writes to `storage/logs/commerce-reports-<date>.log` rather than the standard Craft log).

### Multi-site

Every aggregate table is keyed by `siteId`; `AggregationService::buildAggregatesForDateRange` loops over all Craft sites. Reports resolve site from the `?site=` query param (via `ReportController::actionReport`) or fall back to the current/primary site — check `ReportFilterConditionSimple::getSiteId()`/`setSiteId()` when changing site-scoping behavior.
