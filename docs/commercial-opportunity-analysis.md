# Commercial Opportunity Analysis

Turns security and technical findings into **evidenced, prioritized commercial opportunities** and services to offer.
Module: `app/Modules/CommercialOpportunity`.

```mermaid
flowchart LR
  A[Company file<br/>Leads] --> F[OpportunityFactsBuilder]
  S[Security assessment] -->|AssessmentReader contract| F
  T[Technical assessment] -->|AssessmentReader contract| F
  F --> D[SignalDetector<br/>rule DSL]
  C[(Catalog: signal definitions<br/>+ services, editable)] --> D
  D --> R[ServiceRecommender]
  D --> B[BusinessOpportunityScoreCalculator]
  R --> B
  B --> P[(opportunity_analyses<br/>signals · services)]
  P --> AI[AI commercial summary<br/>Claude, evidence only]
  P --> REP[Consolidated report]
  P --> UI[Lead tab · Opportunities list · Dashboard]
```

The module never reads assessment tables directly: it consumes `Assessments\Domain\Contracts\AssessmentReader`
(`AssessmentSnapshot` DTO) and the company file.

## Opportunity signals

A signal = observable need → one or more services. Stored in `opportunity_signal_definitions` (seeded from
`config/commercial_opportunity.php → signals`, then editable in **Analysis › Services & Signals**):

| Field | Example |
|---|---|
| `code`, `name`, `description`, `category` | `no_online_booking`, "No online booking" |
| `rule` (JSON DSL) | `{"match":"any","conditions":[{"type":"finding","source":"technical","codes":["conv_no_online_booking"],"min_severity":"low"}]}` |
| `need` | "Automation" |
| services (pivot) | `booking_system` |
| `priority`, `base_confidence` | high, 0.8 |
| `relevant_categories` | restaurant, pizza_restaurant, hotel, dentist, beauty_salon, gym |
| source of data | the evidence stored with each detected signal (`opportunity_signals.evidence`: `technical.conv_no_online_booking`, assessment uuid, severity, confidence) |

Rule conditions: `finding` (source `security|technical`, codes, `min_severity`) or `fact` (`company.has_website`, `company.category`,
`company.has_phone`, `company.has_email`, `company.email_verified`, `company.has_contact_form`, `company.has_social`,
`company.business_status`, `company.rating`, `company.ratings_count`; operators `eq|neq|gte|lte|in`). Combined with `any`/`all`.

**Three-valued logic**: a condition is *true* (evidence found), *false* (evaluated, no problem) or *unknown* (data missing).
Only *true* fires a signal; unknown signals are listed as "not evaluated for lack of data". Rules are validated when edited
(`SignalRuleEvaluator::validate`): no code execution, only whitelisted facts/operators.

Default signals (18): no website, slow website, poor mobile experience, no online booking, no digital menu, no online ordering,
weak local SEO, technical SEO issues, HTTPS/TLS problems, security hardening, e-mail domain not protected (SPF/DMARC),
outdated technology (confirmed version), accessibility problems, single-language website, disorganized/thin content,
weak contact paths, hosted site builder, site flagged as dangerous.

Signal confidence = `base_confidence × max(confidence of the supporting findings)` (× 0.8 if the assessment is expired).
Relevance by business category: listed 1.0, unknown category 0.6, other category 0.25 → discarded below 0.3 (`relevance` config).

## Service catalog

`commercial_services` (seeded with the 18 services of the specification, editable from the application without code changes):
code, name, description, category, **commercial value 0–100** (relative, configurable; no revenue estimate), relevant business
categories, active flag. Inactive services are never recommended. Adding a service: *New service* in the catalog page (admins) and map
it to signals.

## Business Opportunity Score

See [`opportunity-scoring.md`](opportunity-scoring.md). Classification (configurable): **80–100 High**, **60–79 Medium**,
**40–59 Low**, **0–39 Not Prioritized**; no available dimension → *Insufficient data*.

## Recalculation, history and duplicates

- Recalculated automatically after every completed security/technical assessment (`AssessmentCompleted` →
  `RecalculateOpportunityJob`, queue `analysis`), on demand (`POST /companies/{c}/opportunities`) and by "Run all".
- Input hash = facts + assessment ids/dates + catalog content + profile version + scoring version + thresholds.
  Same hash → the existing analysis is returned (**no duplicates**). Otherwise a new row is stored and the previous one loses `is_latest`.
- Each analysis keeps `breakdown`, `inputs` (assessment uuids, facts, insufficient data, weights), `profile_version`, `scoring_version`.

## AI commercial summary

`POST /companies/{c}/opportunities/ai-summary` (`ai.run`) → existing AIAnalysis pipeline with the new versioned definition
`commercial_opportunity` (Claude). The evidence package receives the deterministic analysis through the new extension point
`AIAnalysis\Domain\Contracts\EvidenceContributor` (contributors: assessments + opportunity). Post-validation discards every
problem/service whose `evidence_refs` are not in the evidence and every service not recommended by the rules. Claude
writes: summary, factual business profile, problems, rationale, proposed services with arguments, improvement proposal, talking
points, limitations. It never changes scores. The Italian commercial e-mail draft is prepared with the **existing** Outreach composer
(*Prepare Email*), which now also receives this evidence and keeps human review + Compliance eligibility.

## Compliance

Contactability ≠ authorization. The lead's *Commercial Opportunities* tab shows the **existing** Compliance eligibility of the
company e-mail (Contact Found / Verified / Consent Documented / Legal Review / Eligible / Suppressed / Opted Out) next to the score,
read-only. No eligibility rule was changed; no e-mail is created or sent by any analysis (asserted in `EndToEndFlowTest`).

## API

| Method | Endpoint | Permission |
|---|---|---|
| GET | `/api/v1/opportunities?classification=&service=&search=&sort=score\|signals\|severity\|potential\|confidence\|computed_at&direction=` | analysis.view |
| GET | `/api/v1/companies/{c}/opportunities` (latest + history + compliance) | analysis.view |
| POST | `/api/v1/companies/{c}/opportunities` · `/opportunities/ai-summary` · `/analyses/run-all` | analysis.run · ai.run · analysis.run |
| GET | `/api/v1/opportunity-analyses/{uuid}` | analysis.view |
| GET / POST / PATCH | `/api/v1/opportunity-catalog`, `/services`, `/services/{code}`, `/signals`, `/signals/{code}` | view: analysis.view · edit: settings.manage |

Pages: `/opportunities` (prioritized list), `/opportunities/catalog`. CLI: `php artisan opportunities:sync-catalog`
(inserts missing defaults, never overwrites edits).
