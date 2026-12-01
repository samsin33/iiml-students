# Data Science Methodology

Every number in the application is produced by deterministic code in `app/Services/Analytics` and `app/Services/RiskScoring`. Generative AI never computes figures. This document states each method precisely; the worked examples are covered by automated tests.

| Kind of logic | Examples | Classes |
|---|---|---|
| Data processing | validation, consolidation, normalisation | `DatasetRowValidator`, `MetricConsolidator`, `MetricResolver` |
| Statistics | mean, median, SD, quartiles, IQR, z, Pearson r, slope | `StatisticsCalculator` |
| Rule-based scoring | gap severity, academic status, trend classes, risk score, attention flags | `GapSeverityClassifier`, `TrendClassifier`, `RiskScoreCalculator`, `StudentSnapshotService` |
| Generative AI | wording of suggestions only | `app/Services/AI` (see AI_METHODOLOGY.md) |

## 1. Data cleaning and preprocessing

* **Validation (reject, never fix):** required values, lengths, identifier pattern, ISO dates, no future dates, numeric types with ≤ 2 decimals, `score ≥ 0`, `max_score > 0`, `score ≤ max_score`, percentages in 0–100. Each problem becomes an issue with the spreadsheet row number, column, raw value and reason.
* **Missing values:** a missing required value rejects the row; a missing optional metric is a warning, and the metric is excluded from risk scoring (never treated as 0).
* **Duplicates:** identity = student + assessment (name and date) + subject + topic; duplicates in the file or of existing records are rejected.
* **Normalisation:** text is trimmed and invisible control characters are removed; names are matched case-insensitively; `85%` is read as 85. Values are never rescaled (0.85 stays 0.85 and is valid as 0.85%).
* **Derived vs original data:** `score` and `max_score` are stored exactly as uploaded; `score_percentage = score ÷ max_score × 100` is stored separately as a derived value.
* **Metric consolidation:** attendance and assignment completion are stored once per student and assessment. Conflicting repeated values are flagged and treated as unavailable.

## 2. Exploratory data analysis

For any sample x₁…xₙ:

| Statistic | Definition |
|---|---|
| Mean | x̄ = Σxᵢ / n |
| Median | middle value of the sorted sample; mean of the two middle values when n is even |
| Standard deviation | **sample** SD, s = √(Σ(xᵢ − x̄)² / (n − 1)); undefined for n < 2 |
| Quantile p | linear interpolation between closest ranks (Hyndman & Fan type 7, as Excel `QUARTILE.INC` and NumPy's default): h = (n − 1)p, value = x₍⌊h⌋₎ + (h − ⌊h⌋)(x₍⌈h⌉₎ − x₍⌊h⌋₎) |
| IQR | Q3 − Q1 |
| Distribution | 10-point bins 0–9, 10–19, …, 90–100 (last bin inclusive) |

**Averaging conventions**

* Row-level percentage = score ÷ max × 100.
* Subject, topic and assessment averages = mean of row percentages in the group.
* A student's overall average = mean of that student's row percentages.
* Class averages and *Average Student Performance* = mean of **student** averages, so each student counts once regardless of how many rows they have.
* Student attendance = mean of the resolved per-assessment values (each assessment counted once).

Empty samples return no value rather than failing (e.g. a filter that matches nothing shows an empty state).

*Example (tested):* student averages 90, 60, 30, 50 → mean 57.5, median 55, min 30, max 90.

## 3. Feature engineering

Per student (stored in `student_risk_scores` and computed on profiles):

| Feature | Definition |
|---|---|
| Score percentage | score ÷ max × 100 per row |
| Overall average | mean of row percentages |
| Subject / topic performance | mean per subject / topic, with the class average for comparison |
| Assessment series | mean per assessment, ordered by date (then id) |
| Change between assessments | Δᵢ = aᵢ₊₁ − aᵢ (percentage points) |
| Consistency | SD of assessment averages; largest |Δ| |
| Attendance / assignment indicators | resolved averages and whether they fall below the thresholds |
| Student–class difference | student average − class average (overall and per subject) |
| Learning gap | max(0, benchmark − observed) in percentage points |

## 4. Learning gap identification

Benchmark B = 70% and bands are configurable on the Settings page.

| Observed performance | Severity |
|---|---|
| ≥ B | no gap |
| [low_min, B) — default 60–70% | Low |
| [moderate_min, low_min) — default 40–60% | Moderate |
| < moderate_min — default below 40% | High |

The app reports:

* **Student × topic gaps:** subject, topic, student %, benchmark, class average, gap in pp, severity and evidence (each assessment's result). *Example (tested):* Algebra 48% vs class 64% → gap 22 pp, Moderate.
* **Cohort topic and subject gaps:** average, gap, severity, number and % of students below the benchmark.
* **Improvement opportunities:** Low-severity gaps closest to the benchmark.
* **Below class average:** student subject averages ≥ 10 pp below the class.
* **Declines:** latest assessment ≥ 10 pp below the first in a subject.

**Caveat (displayed in the app and reports):** low marks show *where* support may help; they do not identify *why*.

## 5. Academic status

Excelling ≥ 85% · On Track ≥ B · Approaching Benchmark ≥ low_min · Below Benchmark ≥ moderate_min · Well Below Benchmark otherwise.

## 6. Trend analysis

Computed on chronological assessment averages a₁…aₙ (at least 3 assessments, configurable). With Δ the consecutive changes, total = aₙ − a₁, tolerance t = 2 pp and threshold c = 5 pp:

1. n < 3 → **Insufficient historical data**
2. every Δ ≥ −t and total ≥ +c → **Improving**
3. every Δ ≤ +t and total ≤ −c → **Declining**
4. max |Δ| < c → **Consistent**
5. otherwise → **Fluctuating**

The least-squares slope (pp per assessment) is reported as supporting evidence. *Examples (tested):* 50→60→70→80 Improving; 82→73→64→54 Declining; 70→72→69→71 Consistent; 84→52→82→49 Fluctuating; two assessments → Insufficient. **No future performance is predicted.**

The same classifier is applied per subject and per class × subject ("improving and declining areas").

## 7. Anomaly detection

Four categories are kept separate:

1. **Statistical outliers.** Unit: a student's subject average within one assessment. Peer group: all students in scope who took the same assessment in the same subject.
   * IQR method: outside [Q1 − 1.5·IQR, Q3 + 1.5·IQR]; requires n ≥ 8.
   * z-score: z = (x − x̄)/s with |z| ≥ 2.5; requires n ≥ 10 and s > 0. With the sample SD the largest attainable |z| is (n − 1)/√n (2.85 for n = 10, 2.47 for n = 8), so z-scores are meaningless for small groups.
   * Groups below the minimum are skipped and listed with their n.
   * Direction is reported. An unusually **high** result is a *positive* outlier, not a problem.
2. **Low academic performance.** Benchmark-based: subject average in an assessment below the High-severity band. Explicitly *not* a statistical outlier.
3. **Sudden changes.** |Δ| ≥ 20 pp between consecutive assessments in a subject, labelled improvement or decline.
4. **Data quality.** Inconsistent repeated metrics, students with no usable attendance/assignment data, and topics missing for a student that classmates have.

*Examples (tested):* 5 peers → skipped, no outliers; 10 peers with one result at 10% → low outlier by IQR and z; a 99% result among ~45% peers → positive outlier.

## 8. Correlation analysis

Student-level Pearson correlation between (a) mean attendance and overall average and (b) mean assignment completion and overall average, using one observation per student:

r = Σ(xᵢ − x̄)(yᵢ − ȳ) / √(Σ(xᵢ − x̄)² · Σ(yᵢ − ȳ)²)

* Computed only when n ≥ 10 and both variables vary; otherwise the reason is shown.
* Reported with r², n, direction and strength (|r| < 0.1 negligible, < 0.3 weak, < 0.5 moderate, otherwise strong).
* Displayed with the caveat that correlation does not establish causation, is linear only and is sensitive to outliers.

## 9. Risk scoring

See README §10 for the formula. Summary: each component is a normalised shortfall below its threshold, clamped to 0–100; the score is the weighted mean over components that are enabled **and have data**; missing data re-normalises the weights and marks the score incomplete; categories Low < 30 ≤ Moderate < 60 ≤ High.

*Worked example (tested):* overall 35%, attendance 60%, assignments 40% →
academic (70−35)/70×100 = 50.00; attendance (75−60)/75×100 = 20.00; assignment (70−40)/70×100 = 42.86 →
score = 0.5×50 + 0.3×20 + 0.2×42.86 = **39.57 → Moderate**.

*Missing data example (tested):* overall 52%, attendance missing, assignments 70% → weights 50/70 and 20/70 → score 18.37, marked incomplete.

**Calibration note.** With this formula and the default cut-offs, a High score requires severe shortfalls on all components at once (for example around 20% average, 40% attendance and 20% assignments). Moderate risk typically needs an average in the 30s together with weak engagement. Weights, thresholds and cut-offs can be adjusted on the Settings page; every score is recomputed immediately.

## 10. Students requiring attention

A student is flagged when **any** of the following holds, and the reasons are stored and displayed:

* risk category is Moderate or High;
* trend is Declining;
* at least one topic average is in the High-severity gap band.

## 11. Limitations

* Results describe assessments only; context (illness, language, special needs, teaching changes) is not in the data.
* Small classes give unstable statistics; the app withholds outlier tests and correlations below minimum samples.
* The risk score is a transparent heuristic, not a validated predictive model.
* Topic averages give equal weight to each assessment regardless of its maximum marks.
