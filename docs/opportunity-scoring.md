# Opportunity scoring

All scores are deterministic, reproducible from stored data + configuration, versioned, and never produced or changed by AI.
They reuse the existing Scoring module: `ScoreProfileRepository` (weights editable in **Settings › Scoring**, must sum 100, each
change bumps the profile version and is audited) and `ScoreBreakdown` (missing data reduces coverage instead of counting as zero).

New profiles are declared in `config/scoring.php → profiles` (`security`, `technical`, `business_opportunity`); the Settings page lists them automatically.

## Business Opportunity Score

```
score = round( Σ weight_d × value_d  ÷  Σ weight_d )      over AVAILABLE dimensions d
coverage = Σ weight of available dimensions ÷ 100
```

| Dimension | Default weight | Value (0–100) | Unavailable when |
|---|---:|---|---|
| Business Fit | 20 % | `config('scoring.category_fit')[category]` (restaurant 90, cafe/bar/bakery 70, hotel 80, others 50); 0 if `CLOSED_PERMANENTLY` | category unknown |
| Technical Needs | 30 % | Σ priority points (high 35, medium 20, low 10) × signal confidence × relevance, capped at 100 | the company has a website but no assessment yet |
| Commercial Potential | 25 % | Σ commercial value of recommended services × relevance, capped at 100 (configurable catalog values — **no revenue/budget is estimated**) | same as above |
| Contactability | 15 % | e-mail found 25 + e-mail verified 15 + phone 25 + contact form 20 + social profile 15 | never (0 = no verifiable channel) |
| Data Confidence | 10 % | average of: coverage of each assessment, freshness of the newest assessment (≤ 30 d 100, ≤ 90 d 60, ≤ 365 d 30, older 10), company-file completeness | never |

Configuration: `config/commercial_opportunity.php` (`priority_points`, `contactability_points`, `relevance`, `freshness`,
`classification`, `scoring_version` = 1.0). Weights: profile `business_opportunity` (version stored in every analysis).
The UI and the PDF show the formula, the value, weight and contribution of each dimension and its detail.

**Contactability measures available business channels, not legal permission**: sending marketing still requires the Compliance rules.

## Classification

`high ≥ 80`, `medium ≥ 60`, `low ≥ 40`, otherwise `not_prioritized`; `insufficient_data` when no dimension is available.
Thresholds are configurable (`classification`) and part of the input hash, so changing them produces new analyses.

## Assessment scores

Security and Technical scores share `Assessments\Application\Services\AssessmentScoreCalculator`:

```
category value = max(0, 100 − Σ penalty(severity) × confidence)  for detected findings
penalties: critical 70, high 40, medium 20, low 8, info 0          (config/assessments.php, scoring_version 1.0)
score = weighted average over evaluated categories (profiles "security" / "technical")
confidence = coverage × average confidence of evaluated checks
```

A category is "evaluated" only if at least one of its analyzers completed; `not_configured`/`not_available`/`error` analyzers
reduce coverage, never the score.

## Existing scores (unchanged)

Website Score and the previous Opportunity Score (`companies.opportunity_score`) keep working as before
([`MODULES.md`](MODULES.md#scoring)). The Business Opportunity Score is a separate, richer indicator stored in `opportunity_analyses`.
