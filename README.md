# Student Performance & Learning Gap Analyzer

An AI-powered academic analytics web application that helps teachers and academic leaders understand student performance, find learning gaps, spot unusual results, see explainable risk scores and receive validated, Generative-AI suggestions.

Built as a practical project for the **IIM Lucknow Executive Programme in Data Science and AI for Managers**. The analytics are computed by the application with transparent statistics; Google Gemini is used only to turn those computed facts into readable suggestions, and every AI output is validated against the database before it is shown.

> Detailed documentation lives in [`documentation/`](documentation): proposal, requirements, architecture, database design, dataset documentation, data-science methodology, AI methodology and a development guide.

---

## 1. Project overview

| | |
|---|---|
| **What it does** | Imports student results (CSV/XLSX), validates every row, and turns them into dashboards, learning-gap analysis, anomaly detection, rule-based risk scores, AI recommendations and PDF/CSV reports. |
| **Who it is for** | Teachers, class coordinators and academic leaders. |
| **How it works** | Laravel 13 REST API + MySQL for data and analytics; a React single-page application for the interface; Google Gemini (backend only) for suggestions. |
| **Sample data** | A deterministic synthetic dataset of 36 fictional students (1,728 results) is bundled and can be imported with one click. |

## 2. Business problem

Schools collect marks every term, but the data usually sits in spreadsheets. Teachers rarely have the time to answer questions such as *which topics does this class struggle with?*, *which students are slipping?* or *is low attendance associated with weaker results?*. When analysis does happen it is manual, inconsistent and hard to explain. Generative AI can help write recommendations, but on its own it can invent numbers and cannot be trusted with raw student data.

## 3. Project objectives

1. Import and clean academic datasets reliably, rejecting (never silently fixing) invalid data.
2. Provide descriptive statistics and visual exploratory analysis by class, subject, topic and assessment.
3. Identify learning gaps against a configurable benchmark with severity and evidence.
4. Detect statistically unusual results and sudden changes, clearly separated from low performance and data-quality problems.
5. Compute an explainable 0–100 academic risk score whose every factor is shown.
6. Use Generative AI for personalised and class-level suggestions — grounded in the computed data, anonymised and validated.
7. Produce professional PDF and CSV reports.

## 4. Architecture

```
┌──────────────────────────┐   HTTPS/JSON    ┌───────────────────────────────────────────────┐
│ React SPA (Vite)          │ ─────────────▶ │ Laravel 13 API  (routes/api.php, throttled)    │
│ pages · components · hooks│ ◀───────────── │ Form Requests → Controllers → Services          │
└──────────────────────────┘                 │   Import · Analytics · RiskScoring · AI ·      │
                                              │   Reporting · Settings                         │
                                              │        │                     │                 │
                                              │   MySQL (Eloquent)    Gemini API (HTTP client) │
                                              └───────────────────────────────────────────────┘
```

* One Laravel repository; React lives in `resources/js` and is served by a Blade shell (`resources/views/app.blade.php`) through Laravel Vite.
* Business logic is in service classes (`app/Services/*`); controllers stay thin.
* Statistics are computed in PHP so the same code runs on MySQL (runtime) and SQLite (tests).
* Per-student features and risk scores are stored as snapshots (`student_risk_scores`) and recalculated after every import, deletion or settings change.

See [ARCHITECTURE.md](documentation/ARCHITECTURE.md).

## 5. Technology stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.5, Laravel 13, Eloquent, Form Requests, API Resources, HTTP client |
| Database | MySQL 9 (tested on 9.7.1) or an SQLite file; SQLite in-memory for automated tests |
| Frontend | React 19, React Router 8, Vite 8, Tailwind CSS 4, Recharts 3, Lucide React, Axios |
| AI | Google Gemini REST API (`generateContent`, structured JSON output), default model `gemini-3.8-flash` |
| Files | PhpSpreadsheet (XLSX), native CSV parsing |
| Reports | barryvdh/laravel-dompdf (PDF), streamed CSV |
| Testing | Pest 5 (PHP), Vitest 5 + Testing Library (React) |

## 6. Application features

| Module | Highlights |
|---|---|
| **Dashboard** | 8 KPIs; 8 charts (distribution, subject averages, class comparison, assessment trend, risk distribution, attendance vs performance, subject-wise gaps, top/struggling subjects); filters for class, subject, assessment, date range and risk; every chart has a table view. |
| **Upload Dataset** | Drag-and-drop or browse; CSV/XLSX; type, size, column, type, range, duplicate and identity validation; import summary; downloadable error report; template, sample and invalid-test downloads; one-click sample import. |
| **Import History** | Every upload is an import batch with summary and issue log; delete a batch with confirmation (removes exactly what it created). |
| **Students** | Search by name or ID, filter by class/risk/status/attention, sortable columns, pagination; profile with KPIs, attention reasons, subject and topic performance vs class, trends, history, attendance/assignment per assessment, learning gaps, anomalies, risk breakdown and AI recommendations. |
| **Performance Analytics** | Descriptive statistics (mean, median, SD, quartiles), subjects & topics, classes, trends, anomalies, correlations. |
| **Learning Gaps** | Topic and subject gaps vs benchmark, severity bands, student gaps with evidence, improvement opportunities, below-class-average subjects, declines. |
| **Risk Analysis** | Category distribution, score histogram, factor contributions, formulas and weights, expandable per-student explanations. |
| **AI Recommendations** | Provider status and connection test, class-level insights, institution management summary, history; student recommendations on each profile; clearly labelled rule-based fallback. |
| **Reports** | 8 reports in PDF and CSV: overall, individual student, class, subject, learning gaps, students requiring attention, academic risk, AI management summary. |
| **Settings** | Institution name, benchmarks/thresholds, risk weights (must total 100%), risk categories, gap severity bands, AI toggle, read-only advanced parameters, reset to defaults. |

## 7. Database schema

Twelve application tables (plus Laravel's default users, cache, session and job tables):

`classes`, `students`, `subjects`, `topics`, `assessments`, `student_assessment_results` (fact table), `student_assessment_metrics` (attendance/assignment once per student and assessment per import), `import_batches`, `import_errors`, `student_risk_scores` (analytics snapshot), `ai_recommendations`, `application_settings`.

**Record identity:** `student_id + assessment (name + date) + subject + topic`, compared case- and whitespace-insensitively and enforced by a unique index. Duplicates are rejected and reported, never overwritten. See [DATABASE_DESIGN.md](documentation/DATABASE_DESIGN.md) for the ER diagram and every column.

## 8. Dataset format

One row = one student's result for one topic in one assessment.

| Column | Required | Rules |
|---|---|---|
| `student_id` | Yes | Letters, digits, `. _ - /`; max 50 characters |
| `student_name` | Yes | Max 150 characters |
| `class_name` | Yes | e.g. `Grade 10-A` |
| `subject` | Yes | |
| `topic` | Yes | Topic or chapter |
| `assessment_name` | Yes | e.g. `Unit Test 1` |
| `assessment_date` | Yes | `YYYY-MM-DD` (XLSX dates also accepted); not in the future |
| `score` | Yes | Number ≥ 0, at most 2 decimals, not above `max_score` |
| `max_score` | Yes | Number > 0 |
| `attendance_percentage` | No | 0–100; repeated per row, stored once per student & assessment |
| `assignment_completion_percentage` | No | 0–100; same consolidation |

Headers are matched case-insensitively (`Student ID` works). Datasets are in [`datasets/`](datasets): `dataset_template.csv`, `sample_students.csv`, `invalid_test_data.csv`. Full rules: [DATASET_DOCUMENTATION.md](documentation/DATASET_DOCUMENTATION.md).

## 9. Data Science methodology

* **Cleaning:** strict validation; invalid rows rejected with row numbers and reasons; blank optional metrics become warnings; repeated metrics consolidated; conflicting repeats flagged and treated as unavailable.
* **EDA:** count, mean, median, min, max, sample standard deviation (n − 1), quartiles (linear interpolation, as Excel `QUARTILE.INC`), IQR, histograms — by subject, class, topic, assessment and student.
* **Feature engineering:** score %, overall/subject/topic averages, chronological assessment series, changes between assessments, consistency, attendance/assignment indicators, student–class difference, gap to benchmark.
* **Learning gaps:** benchmark 70% (configurable); Low 60–70%, Moderate 40–60%, High < 40% (configurable).
* **Trends:** Improving, Declining, Consistent, Fluctuating or Insufficient data (needs ≥ 3 assessments). Descriptive only — no forecasting.
* **Correlation:** Pearson r between attendance/assignment completion and academic average (one observation per student, n ≥ 10), always shown with "correlation is not causation".

Formulas and worked examples: [DATA_SCIENCE_METHODOLOGY.md](documentation/DATA_SCIENCE_METHODOLOGY.md).

## 10. Risk scoring methodology

A **rule-based, explainable index — not a trained predictive model**.

```
component risk = max(0, (threshold − observed) / threshold × 100), clamped to 0–100
academic   : threshold = academic benchmark (70)       weight 50%
attendance : threshold = attendance threshold (75)     weight 30%
assignment : threshold = assignment threshold (70)     weight 20%
risk score = Σ (weight × component risk) / Σ weights of the components that have data
```

Missing attendance or assignment data is **excluded, never treated as zero**; weights are re-normalised and the score is marked *incomplete*. Categories: Low < 30 ≤ Moderate < 60 ≤ High (configurable). Every score stores its factors, effective weights, contributions and a plain-language explanation. A student **requires attention** when the category is Moderate/High, the trend is Declining, or any topic is in the High-severity gap band.

## 11. Anomaly detection methodology

Four categories are kept separate:

1. **Statistical outliers** — a student's subject average in an assessment vs peers who took the same assessment in the same subject. IQR fences (1.5 × IQR) need ≥ 8 peers; z-scores (|z| ≥ 2.5) need ≥ 10 because the largest attainable |z| in a sample of n is (n − 1)/√n. High outliers are labelled positive.
2. **Low performance** — benchmark-based (High-severity band), explicitly *not* statistical.
3. **Sudden changes** — |change| ≥ 20 pp between consecutive assessments (improvements and declines).
4. **Data quality** — inconsistent repeated metrics, missing metrics, incomplete coverage.

Peer groups below the minimum sample are skipped and listed.

## 12. Gemini AI integration

* `app/Services/AI/GeminiService.php` calls `models/{model}:generateContent` with the key in the `x-goog-api-key` header (never in a URL, never sent to React), structured JSON output (`responseMimeType` + `responseJsonSchema`), low reasoning effort for speed, and typed errors.
* **Time budget and fallback models:** each AI request must finish within `AI_REQUEST_TIME_BUDGET` (50 s), which caps every call's timeout. An overloaded, rate-limited, slow or retired model hands over at once to the next model in `GEMINI_FALLBACK_MODELS` (default `gemini-3.6-flash`, then `gemini-3.5-flash-lite`); every model but the last gets half of the remaining time. A model that just failed is tried last for `GEMINI_MODEL_COOLDOWN` seconds, so later requests go straight to a model that answers. Transient errors are retried only while time remains, and PHP's execution limit is raised for AI requests, so a slow provider ends in a clear JSON error that names every model tried instead of a terminated request.
* **Anonymised input:** students appear as keyed pseudonyms (`STU-…`, `L01…`); names and IDs are never sent. Spreadsheet text is cleaned and marked as untrusted data.
* **Validation before display:** schema checks; unknown subjects/topics/learners removed; numeric facts corrected to database values; every cited percentage must match a supplied figure; clinical/diagnostic language rejected; one automatic retry when time allows (unverifiable summary figures are then replaced with "[figure removed]" and noted), otherwise a clear error.
* **Failure handling:** analytics keep working; the UI shows the error with Retry and an optional **rule-based fallback**, always labelled "not generated by Gemini".

Details: [AI_METHODOLOGY.md](documentation/AI_METHODOLOGY.md).

## 13. Installation instructions

Prerequisites: PHP 8.3+ (8.5 tested) with `pdo_mysql`, `mbstring`, `xml`, `zip`, `gd`, `fileinfo`; Composer 2; Node.js 20+ and npm; MySQL 8+.

```bash
cd student-performance-learning-gap-analyzer
composer install
npm install
cp .env.example .env          # skip if you already have a .env
php artisan key:generate      # only for a new .env
```

## 14. MySQL configuration

```sql
CREATE DATABASE student_performance_analyzer CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Then set `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE=student_performance_analyzer`, `DB_USERNAME`, `DB_PASSWORD` in `.env`. Any existing database works — the development copy of this project used an existing `student_db` database.

SQLite also works for a single-machine demo: set `DB_CONNECTION=sqlite` and `DB_DATABASE` to the database file (an absolute path is safest), then run `php artisan migrate`. Transactions use SQLite's `IMMEDIATE` mode, so parallel requests wait for each other instead of failing with "database is locked".

## 15. Environment configuration

| Variable | Purpose | Default |
|---|---|---|
| `AI_PROVIDER` | AI provider (only `gemini` is implemented) | `gemini` |
| `AI_ENABLED` | Master switch for AI generation | `true` |
| `GEMINI_API_KEY` | Google AI Studio API key (backend only) | *(empty → AI not configured, fallback available)* |
| `GEMINI_MODEL` | Gemini model code | `gemini-3.8-flash` |
| `GEMINI_FALLBACK_MODELS` | Comma-separated models tried in order when the primary is overloaded, rate-limited, slow or retired (empty disables) | `gemini-3.6-flash,gemini-3.5-flash-lite` |
| `GEMINI_MODEL_COOLDOWN` | Seconds a model that just failed is tried last (0 disables) | `300` |
| `GEMINI_THINKING_LEVEL` | Reasoning effort (`minimal`, `low`, `medium`, `high`); lower is faster | `low` |
| `AI_REQUEST_TIME_BUDGET` | Seconds one AI request may take in total; keep below the web server's read timeout (60 s in nginx/Herd) | `50` |
| `GEMINI_TIMEOUT`, `GEMINI_MAX_RETRIES`, … | Request tuning | see `.env.example` |
| `IMPORT_MAX_FILE_SIZE_KB`, `IMPORT_MAX_ROWS` | Import limits | `10240`, `20000` |
| `ANALYZER_INSTITUTION_NAME` | Default institution name | `Demo Institution` |

After editing `.env`, run `php artisan config:clear`. Benchmarks, weights and bands are edited on the **Settings** page (stored in `application_settings`).

## 16. Database migrations

```bash
php artisan migrate            # creates all tables
php artisan migrate:status     # verify
```

## 17. Sample data seeding

```bash
php artisan db:seed            # imports datasets/sample_students.csv through the real import pipeline
```

The seeder is idempotent (an already-imported file is skipped). You can also click **Import sample dataset** in the app. To regenerate the deterministic CSV (fixed seed 20261120): `php artisan analyzer:generate-sample-dataset`.

## 18. Frontend development commands

```bash
npm run dev        # Vite dev server with hot reload
npm run build      # production build into public/build
npm run test       # Vitest + Testing Library
```

## 19. Application startup

* **Laravel Herd / Valet:** the site is served automatically (e.g. `https://student.test`); run `npm run build` (or `npm run dev`).
* **Without Herd:** `composer run dev` (runs the server and Vite together) or `php artisan serve` plus `npm run dev`, then open `http://localhost:8000`.

Useful command: `php artisan analyzer:recalculate` recomputes every analytics snapshot.

## 20. Test execution

```bash
php artisan test --compact     # 189 Pest tests (unit + feature), SQLite in-memory
npm run test                   # 26 React tests (Vitest + jsdom)
vendor/bin/pint --format agent # code style
```

Coverage includes migrations, seeding, CSV/XLSX import, invalid files, missing columns, invalid scores, duplicates, metric consolidation, learning gaps, mean/median, risk scoring, missing metrics, trends, small-sample anomaly handling, correlations, AI JSON validation (with a faked Gemini API), API error responses, reports and settings; plus dashboard, upload, student search/filters/profile, learning gaps, AI display and report download in the UI.

## 21. Report generation

From the **Reports** page (or the download buttons on Dashboard, Students, Learning Gaps, Risk and each profile). API: `GET /api/reports/{overview|subjects|learning-gaps|attention|risk-analysis|management-summary}`, `/api/reports/students/{id}`, `/api/reports/classes/{id}` with `?format=pdf|csv` and the usual filters. PDFs include institution, title, generation time, filters, KPIs, tables, bar charts, findings, labelled recommendations, methodology and limitations. CSV cells are protected against spreadsheet formula injection.

## 22. Troubleshooting

| Symptom | Fix |
|---|---|
| `Unable to locate file in Vite manifest` | Run `npm run build` (or `npm run dev`). |
| Blank page after pulling changes | `npm run build` and hard-refresh. |
| "Gemini is not configured" | Add `GEMINI_API_KEY` to `.env`, run `php artisan config:clear`; use **Test connection** on Settings/AI page. |
| Gemini returns 404 / model not available to this API key | Google retires older models (e.g. `gemini-2.5-flash`). The app moves on to the fallback models; set `GEMINI_MODEL` to a current model code. |
| Gemini 429 | Quota or rate limit: wait and retry, or use the fallback. |
| "Gemini (…) is temporarily unavailable or overloaded (HTTP 503)" or "None of the configured Gemini models could answer right now (…)" | The models are overloaded at Google ("high demand"); the message lists each model tried and why it failed. The app already works through `GEMINI_FALLBACK_MODELS` and skips models that just failed. If it persists, add another current model (Flash-Lite models are usually the least busy) to `GEMINI_FALLBACK_MODELS`, run `php artisan config:clear`, and retry or use the rule-based fallback. |
| Random HTTP 500 "database is locked" with SQLite | Concurrent requests wrote to the database cache at the same time. `config/database.php` now starts SQLite transactions in `IMMEDIATE` mode, so they wait instead of failing; run `php artisan config:clear` after updating. |
| AI request ends in HTTP 502 with an HTML "Herd – Restarting PHP" page | PHP-FPM ended the request: `max_execution_time` (30 s by default) counts waiting time on Apple-silicon Macs. AI requests now raise that limit and stay within `AI_REQUEST_TIME_BUDGET`. After updating `.env` or the code, run `php artisan config:clear` (or `php artisan optimize` if you cache config). |
| Upload rejected "Only CSV and XLSX files are supported" | Save the sheet as `.csv` (UTF-8) or `.xlsx`. |
| "This file has already been imported" (409) | Delete the earlier import first, or upload a corrected file. |
| Import "busy" (409) | Another import/deletion is running; retry. |
| SQLSTATE connection errors | Check `DB_*` values and that MySQL is running; run `php artisan migrate`. |
| Risk scores look outdated | `php artisan analyzer:recalculate`. |

## 23. Project limitations

* No authentication or roles (academic MVP); deploy behind an authenticated network or add Laravel authentication before real use.
* Imports run synchronously (≤ 20,000 rows by default); very large files would need a queue.
* Risk scores are rule-based heuristics, not predictive models; correlations are descriptive only.
* Analytics describe assessment results; they cannot explain the causes of performance.
* AI output is limited by the provider and validated conservatively; it remains a suggestion for teacher review.
* Times on reports are shown in UTC.

## 24. Future enhancements

Authentication and role-based access; queued imports with progress; longitudinal multi-year tracking; per-class benchmarks; calibrated predictive models evaluated on historical outcomes; Gemini Interactions API support; multilingual reports; dark mode; scheduled report emails.

---

*All sample data is synthetic. Names in `datasets/` are fictional.*
