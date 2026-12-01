# Development Guide

## 1. Requirements

PHP 8.3+ (8.5 tested) with `pdo_mysql`, `pdo_sqlite`, `mbstring`, `xml`, `zip`, `gd`, `fileinfo`, `intl`; Composer 2; Node.js 20+ (26 tested) and npm; MySQL 8+ (9.7 tested).

## 2. Setup

```bash
composer install
npm install
cp .env.example .env            # only if you do not already have one
php artisan key:generate        # only for a new .env
# configure DB_* in .env, then:
php artisan migrate
php artisan db:seed             # synthetic sample dataset
npm run build                   # or: npm run dev
```

Laravel Herd serves the site automatically (e.g. `https://student.test`). Without Herd use `composer run dev`.

## 3. Everyday commands

| Command | Purpose |
|---|---|
| `npm run dev` / `npm run build` | Vite dev server / production assets |
| `php artisan test --compact` | Pest suite (unit + feature, SQLite in-memory) |
| `npm run test` | Vitest + Testing Library |
| `vendor/bin/pint --format agent app config database routes tests` | Code style (the workspace may not be a git repository, so pass paths instead of `--dirty`) |
| `php artisan analyzer:recalculate` | Recompute every student analytics snapshot |
| `php artisan analyzer:generate-sample-dataset` | Regenerate `datasets/sample_students.csv` (deterministic) |
| `php artisan route:list --path=api` | List the 46 API routes |

## 4. Conventions

* **Thin controllers:** controllers validate through Form Requests and delegate to services in `app/Services`.
* **Pure calculation classes** (`StatisticsCalculator`, `GapSeverityClassifier`, `TrendClassifier`, `RiskScoreCalculator`, `CsvCellSanitizer`) take thresholds as constructor arguments and do not call the framework, so they are unit-tested directly.
* **Portable queries:** statistics run in PHP; queries use only joins and simple predicates that work on MySQL and SQLite.
* **Snapshots:** anything that changes data or settings must call `StudentSnapshotService::recalculateAll()`.
* **Settings:** read through `SettingsService::current()` (database overrides on top of `config/analyzer.php`).
* **Models:** Laravel 13 attribute style (`#[Fillable]`, `#[Table]`), `casts()` methods, typed relationships; lazy loading is prevented outside production, so eager-load relationships.
* **Enums:** TitleCase cases with `label()` methods.
* **Frontend:** small components; data through `services/*` and `useApi`; filters in the URL via `useUrlFilters`; every page handles loading, error and empty states; every chart offers a table view; colours from `utils/colors.js`.

## 5. Adding things

* **A new analytics endpoint:** add a service method that takes `AnalyticsFilters`, a controller method that uses `AnalyticsFilterRequest`, a route in `routes/api.php`, and a feature test in `tests/Feature/Http/Controllers/Api`.
* **A new report:** add a builder method in `ReportBuilder` returning the standard structure (`kpis`, `sections`, `findings`, `recommendations`, `csv`); add a controller action and route; the shared PDF template renders it.
* **A new AI provider:** implement `App\Services\AI\Contracts\AiProvider` and bind it in `AppServiceProvider` for a new `AI_PROVIDER` value.
* **A new import rule:** extend `DatasetRowValidator` (row-level) or `DatasetImporter` (cross-row) with a new `ImportIssueType`, and add a test in `ImportControllerTest`.

## 6. Testing notes

* Feature tests use `LazilyRefreshDatabase` and SQLite in-memory; `withoutVite()` is applied in `tests/TestCase.php`.
* `tests/Support/DatasetFactory.php` builds rows, CSV uploads, XLSX uploads (with Excel serial dates) and synthetic cohorts; `importDataset()` in `tests/Pest.php` imports through the real endpoint.
* AI tests call `Http::preventStrayRequests()`, fake the exact Gemini URL (a closure reads the DATA block to produce realistic answers) and `Sleep::fake()` for retries.
* Frontend tests mock the service modules and render pages inside the real providers on a memory router (`resources/js/tests/utils.jsx`); `ResizeObserver` is stubbed for Recharts.

## 7. Troubleshooting

See README §22. Common development issues: run `npm run build` after pulling frontend changes; run `php artisan config:clear` after editing `.env`; clear stale analytics with `php artisan analyzer:recalculate`.
