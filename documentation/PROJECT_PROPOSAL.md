# Project Proposal — Student Performance & Learning Gap Analyzer

**Programme:** IIM Lucknow Executive Programme in Data Science and AI for Managers
**Type:** Applied project — working web application

## 1. Problem statement

Schools record marks for every assessment, topic and class, yet most of that data stays in spreadsheets. Teachers and academic leaders lack a quick, trustworthy way to answer:

* Which topics and subjects does a class or a student find difficult?
* Which students need attention, and **why**?
* Is performance improving or declining over the term?
* Are any results statistically unusual, or is the data itself inconsistent?
* What specific support could a teacher offer?

Manual analysis is slow and inconsistent. Generative AI can write helpful suggestions, but used naively it may invent figures and it should not receive identifiable student data.

## 2. Objectives

1. Import student results from CSV/XLSX with rigorous validation and an auditable error report.
2. Provide descriptive analytics and visual EDA by class, subject, topic and assessment.
3. Identify learning gaps against a configurable benchmark, with severity and evidence.
4. Detect statistical anomalies and sudden changes with explainable, sample-size-aware methods.
5. Compute an explainable, rule-based academic risk score.
6. Use Generative AI (Google Gemini) to turn computed facts into personalised and class-level suggestions — anonymised, grounded and validated.
7. Deliver professional PDF/CSV reports.

## 3. Scope

**In scope:** dataset import and validation; dashboards; student profiles; learning gaps; anomalies; trends; correlations; risk scoring; AI recommendations with fallback; reports; configurable settings; synthetic sample data; automated tests; documentation.

**Out of scope (MVP):** authentication and roles; integration with school information systems; predictive machine-learning models; multi-tenant hosting.

## 4. Stakeholders

| Stakeholder | Need |
|---|---|
| Teachers | Topic-level gaps and practical suggestions for individual students. |
| Class coordinators | Class comparisons, students requiring attention, intervention ideas. |
| Academic leaders | Institution-wide summary, risk distribution, reports. |
| Students and parents (indirect) | Fair, explainable assessment of where support is needed. |

## 5. Approach

The design deliberately separates four kinds of logic:

| Kind | Used for | Where |
|---|---|---|
| Data processing | Cleaning, validation, consolidation | `app/Services/Import` |
| Statistics | Descriptive statistics, quartiles, IQR, z-scores, Pearson r, trends | `app/Services/Analytics` |
| Rule-based scoring | Gap severity, academic status, risk score, attention flags | `GapSeverityClassifier`, `RiskScoreCalculator` |
| Generative AI | Natural-language summaries, recommendations, study plans | `app/Services/AI` |

Numbers always come from the statistics layer. The AI receives an anonymised summary of those numbers and its output is checked against them before display.

## 6. Data

A deterministic synthetic dataset (36 fictional students, 3 classes, 5 subjects, 12 topics, 4 assessments, 1,728 results) demonstrates high and low performers, improving/declining/fluctuating trends, subject-specific weaknesses, low attendance, missing metrics and unusual results. An invalid test file demonstrates every validation rule.

## 7. Deliverables

* Working Laravel + React application with MySQL.
* Synthetic datasets, template and invalid-test file.
* 189 automated PHP tests and 26 frontend tests.
* README and eight documentation files.
* Packaged source archive `student-performance-learning-gap-analyzer.zip`.

## 8. Success criteria

* A user can import a dataset, explore dashboards, find learning gaps and anomalies, understand risk scores, generate (or fall back from) AI recommendations and download reports.
* Every displayed figure is reproducible from the data and documented formulas.
* AI output never introduces figures that contradict the database and never receives names or IDs.

## 9. Ethical considerations

* **Privacy:** anonymised AI payloads; API keys server-side only; uploads stored privately.
* **Fairness and humility:** low marks are not presented as causes; risk scores are labelled as rule-based heuristics; correlation is never presented as causation; no forecasting.
* **No diagnosis:** the AI is instructed not to make medical or psychological statements and such language is rejected by validation.
* **Human in the loop:** every suggestion is labelled as requiring teacher review.
