# Requirements

Status key: ✅ implemented and covered by automated tests · ☑️ implemented and verified manually.

## 1. Functional requirements

### FR-1 Dataset import

| ID | Requirement | Status |
|---|---|---|
| FR-1.1 | Upload CSV and XLSX by drag-and-drop or file selection | ✅ |
| FR-1.2 | Validate file type (content sniffing + extension) and size (default 10 MB) | ✅ |
| FR-1.3 | Validate required columns; fail the whole file with a clear reason when missing | ✅ |
| FR-1.4 | Validate data types, dates (YYYY-MM-DD, not future), scores (≥ 0, ≤ max), max score > 0, percentages 0–100 | ✅ |
| FR-1.5 | Reject invalid rows without modifying values; import valid rows | ✅ |
| FR-1.6 | Detect duplicates within a file and against existing records | ✅ |
| FR-1.7 | Refuse re-import of an identical file (409) | ✅ |
| FR-1.8 | Consolidate attendance/assignment once per student and assessment; flag inconsistent repeats without choosing a value | ✅ |
| FR-1.9 | Treat missing optional metrics as warnings (never as zero) | ✅ |
| FR-1.10 | Show an import summary (total, imported, rejected, duplicates, missing-value warnings, invalid) | ✅ |
| FR-1.11 | Downloadable error report with row numbers and reasons | ✅ |
| FR-1.12 | Import history with batch deletion (cascade + orphan cleanup) | ✅ |
| FR-1.13 | Downloadable template and sample datasets (CSV/XLSX) | ✅ |

### FR-2 Dashboard

| ID | Requirement | Status |
|---|---|---|
| FR-2.1 | KPIs: students, classes, subjects, assessments, average performance, requiring attention, high risk, average attendance | ✅ |
| FR-2.2 | Charts: distribution, subject averages, class comparison, assessment trend, risk distribution, attendance vs performance, subject-wise gaps, top/struggling subjects | ☑️ |
| FR-2.3 | Filters: class, subject, assessment, date range, risk category | ✅ |
| FR-2.4 | Empty state with upload/sample actions when no data exists | ✅ |

### FR-3 Students

| ID | Requirement | Status |
|---|---|---|
| FR-3.1 | List with ID, name, class, overall average, attendance, assignments, risk score, risk category, academic status | ✅ |
| FR-3.2 | Search by name/ID; filter by class/risk/status/attention; sort; paginate | ✅ |
| FR-3.3 | Profile: info, performance, subject/topic performance, history, trends, class comparison, attendance, assignments, learning gaps, risk analysis, AI recommendations | ✅ |

### FR-4 Analytics

| ID | Requirement | Status |
|---|---|---|
| FR-4.1 | Mean, median, min, max, SD, quartiles by subject/class/student/assessment/topic | ✅ |
| FR-4.2 | Learning gaps with severity bands and evidence (configurable) | ✅ |
| FR-4.3 | Trend classification with insufficient-history handling | ✅ |
| FR-4.4 | IQR and z-score outliers with minimum peer sample sizes; sudden changes; separation of outliers, low performance, improvements and data-quality issues | ✅ |
| FR-4.5 | Pearson correlation with sample-size guard and causation caveat | ✅ |
| FR-4.6 | Explainable rule-based risk score with re-normalisation for missing metrics | ✅ |

### FR-5 AI

| ID | Requirement | Status |
|---|---|---|
| FR-5.1 | Backend-only Gemini service with configuration, timeouts, retries and typed errors | ✅ |
| FR-5.2 | Personalised student recommendations (summary, strengths, gaps, priorities, recommendations, practice, study plan, teacher summary, follow-ups, limitations) | ✅ |
| FR-5.3 | Class-level and institution-level insights | ✅ |
| FR-5.4 | Anonymised payloads; untrusted-data handling | ✅ |
| FR-5.5 | Structured JSON output, validated and grounded before saving | ✅ |
| FR-5.6 | Meaningful errors, retry, labelled fallback | ✅ |

### FR-6 Reports and settings

| ID | Requirement | Status |
|---|---|---|
| FR-6.1 | 8 reports in PDF and CSV with filters, methodology and limitations | ✅ |
| FR-6.2 | CSV formula-injection protection | ✅ |
| FR-6.3 | Settings: institution, benchmarks, thresholds, weights (sum = 100), categories, severity bands, AI toggle and status | ✅ |

## 2. Non-functional requirements

| Area | Requirement |
|---|---|
| Security | Server-side validation (Form Requests); parameterised queries; escaped output; private file storage; secrets only in `.env`; rate limiting on API (120/min), imports (20/min) and AI (10/min); AI input treated as untrusted. |
| Reliability | Import runs in a transaction under a cache lock; failures roll back completely. |
| Explainability | Every score shows its factors; every chart has a table view; methodology on pages and reports. |
| Usability | Responsive layout, loading/error/empty states, toasts, confirmations, keyboard-accessible tabs, dialogs and search. |
| Performance | Analytics computed in memory per request; suitable for tens of thousands of results; imports up to 20,000 rows. |
| Portability | Runs on MySQL; tests run on SQLite in-memory. |

## 3. Constraints and assumptions

* Single institution, no authentication (MVP).
* An assessment is identified by name **and** date.
* Dates must be ISO `YYYY-MM-DD`; percentages are not auto-scaled (0.85 is not 85%).
* Default benchmark 70%, attendance threshold 75%, assignment threshold 70%, weights 50/30/20.
