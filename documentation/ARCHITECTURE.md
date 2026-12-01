# Architecture

## 1. Overview

A single Laravel 13 application serves both the REST API and the React single-page application.

```mermaid
flowchart LR
    Browser["React SPA<br/>(resources/js)"] -- "JSON /api/*" --> Routes["routes/api.php<br/>throttle:api"]
    Routes --> Requests["Form Requests<br/>(validation)"]
    Requests --> Controllers["Api Controllers<br/>(thin)"]
    Controllers --> Services
    subgraph Services["app/Services"]
        Import["Import"]
        Analytics["Analytics"]
        Risk["RiskScoring"]
        AI["AI"]
        Reporting["Reporting"]
        Settings["Settings"]
    end
    Services --> DB[("MySQL")]
    AI -- "HTTPS (x-goog-api-key)" --> Gemini["Google Gemini API"]
    Reporting --> PDF["dompdf / CSV"]
```

`routes/web.php` serves `resources/views/app.blade.php` for every non-API path; the React router takes over in the browser.

## 2. Backend layout

| Path | Responsibility |
|---|---|
| `app/Http/Controllers/Api` | 10 controllers, 46 routes |
| `app/Http/Requests` | Validation (`StoreImportRequest`, `AnalyticsFilterRequest`, `UpdateSettingsRequest`, …) |
| `app/Http/Resources` | JSON shapes for imports, issues, students, AI recommendations |
| `app/Models` | 12 Eloquent models (`SchoolClass` maps to `classes`) |
| `app/Enums` | Risk category, gap severity, trend, academic status, import status/issue types, recommendation scope/source |
| `app/Services/Import` | `DatasetReader` (CSV/XLSX), `DatasetRowValidator`, `MetricConsolidator`, `DatasetImporter`, `ImportBatchDeleter`, `DatasetLibrary` |
| `app/Services/Analytics` | `StatisticsCalculator`, `PerformanceDataset(Loader)`, `MetricResolver`, `GapSeverityClassifier`, `TrendClassifier`, dashboard / performance / learning-gap / anomaly / correlation / student-profile services |
| `app/Services/RiskScoring` | `RiskScoreCalculator`, `StudentSnapshotService`, `RiskAnalysisService` |
| `app/Services/AI` | `GeminiService` (provider), payload builders, `PromptFactory`, `AiResponseSchemas`, `AiResponseValidator`, `GroundingContext`, `FallbackRecommendationGenerator`, `RecommendationService` |
| `app/Services/Reporting` | `ReportBuilder`, `PdfReportRenderer`, `CsvReportExporter` |
| `app/Services/Settings` | `SettingsService`, `AnalyzerSettings` |
| `app/Support` | `CsvCellSanitizer`, `UntrustedText`, `Pseudonymizer`, `SampleData/SampleDatasetGenerator` |
| `config/analyzer.php` | Defaults and advanced parameters |

Pure calculation classes (`StatisticsCalculator`, `GapSeverityClassifier`, `TrendClassifier`, `RiskScoreCalculator`, `CsvCellSanitizer`) have no framework dependencies and are unit-tested in isolation.

## 3. Key flows

### Import

1. `StoreImportRequest` validates the upload.
2. `DatasetImporter` refuses an identical file (SHA-256), stores the file privately and creates an `ImportBatch`.
3. Under `Cache::lock('analyzer:dataset-write')`: read → validate rows → check student identity → reject duplicates → consolidate metrics → persist in one transaction → store issues.
4. `StudentSnapshotService::recalculateAll()` refreshes features and risk scores.

### Analytics request

`AnalyticsFilterRequest` → `AnalyticsFilters` → `PerformanceDatasetLoader` (one portable SQL query) → in-memory `PerformanceDataset` → service computations → JSON. Statistics run in PHP, so results are identical on MySQL and SQLite.

### AI request

Payload builder creates an anonymised `GroundingContext` → `RecommendationService` checks readiness and starts the request's time budget (`Deadline`, `AI_REQUEST_TIME_BUDGET`) → `GeminiService::generateJson()` (primary model, then each fallback model in turn if a model is overloaded, rate-limited, slow or retired; models that just failed go last for a cooldown period; every call's timeout capped by the deadline) → `AiResponseValidator` (structure, grounding, safety) → one retry on invalid output when time allows → stored `AiRecommendation`. Errors map to 429/502/503 JSON with `fallback_available`.

## 4. API

| Area | Endpoints |
|---|---|
| Dashboard & lookups | `GET /api/dashboard`, `GET /api/lookups` |
| Imports | `GET/POST /api/imports`, `GET/DELETE /api/imports/{id}`, `GET /api/imports/{id}/errors`, `GET /api/imports/{id}/errors/export`, `GET /api/imports/template` |
| Datasets | `GET /api/datasets/{template|sample|invalid}`, `POST /api/datasets/sample/import` |
| Students | `GET /api/students`, `GET /api/students/{id}`, `GET /api/students/{id}/performance` |
| Analytics | `GET /api/analytics/{overview,subjects,classes,trends,learning-gaps,risk-distribution,anomalies,correlations}` |
| AI | `GET /api/ai/status`, `POST /api/ai/test-connection`, `GET /api/ai/recommendations[/{id}]`, `GET|POST /api/ai/students/{id}/recommendations[/latest|/fallback]`, same for `classes/{id}/insights` and `institution/insights` |
| Reports | `GET /api/reports/{overview,subjects,learning-gaps,attention,risk-analysis,management-summary}`, `/students/{id}`, `/classes/{id}` (`?format=pdf|csv`) |
| Settings | `GET/PUT /api/settings`, `POST /api/settings/reset` |

Errors are JSON: `422` validation (`errors` object), `404` unknown records, `409` duplicate file or busy import, `429` throttling or provider rate limit, `502` invalid AI output or rejected AI request, `503` AI not configured/disabled/unavailable.

## 5. Frontend layout

| Path | Contents |
|---|---|
| `resources/js/app.jsx` | Entry: providers + router |
| `resources/js/router.jsx` | 13 lazy-loaded routes |
| `resources/js/layouts` | Sidebar, top bar, global student search |
| `resources/js/pages` | One component per page |
| `resources/js/components/common` | Buttons, cards, badges, data table, pagination, filters, tabs, modal/confirm, toasts, tooltip, states, chart card |
| `resources/js/components/{dashboard,students,analytics,ai,imports,reports,charts}` | Feature components |
| `resources/js/services` | Axios client and one module per API area |
| `resources/js/hooks` | `useApi`, `useUrlFilters`, `useDebounce`, `useLookups` |
| `resources/js/utils` | Formatting, colours, downloads, navigation |
| `resources/js/tests` | Vitest + Testing Library tests |

Filters live in the URL query string, so views are shareable. Every chart card has a table view. Chart colours follow a validated colour-vision-safe categorical order; status colours (green/amber/red) are reserved for risk and severity and always paired with text labels.

## 6. Design decisions

| Decision | Reason |
|---|---|
| Manual `api:` routing instead of `install:api` | Avoids adding Sanctum; authentication is out of scope. |
| Statistics in PHP, not SQL | Median, quartiles and SD are not portable SQL; keeps MySQL and SQLite identical. |
| Stored analytics snapshots | Enables SQL sorting/filtering of students by risk and performance. |
| Metrics stored per import batch | Deleting an import removes exactly its data; cross-import conflicts are detected at analysis time. |
| `generateContent` endpoint | Documented as fully supported; model and base URL are configurable. |
| One generic PDF template | Consistent layout for all 8 reports; table-based CSS that dompdf renders reliably. |
