# Architecture of the extension (Security · Technical · Commercial Opportunity)

## Modules and dependencies (no cycles)

```mermaid
flowchart TD
  Core --> Leads
  Leads --> WebsiteAnalysis
  WebsiteAnalysis --> AIAnalysis --> Scoring
  Scoring --> Assessments
  WebsiteAnalysis --> Assessments
  AIAnalysis -. EvidenceContributor contract .- Assessments
  Assessments --> SecurityAssessment
  Assessments --> TechnicalAssessment
  Integrations --> SecurityAssessment
  WebsiteAnalysis --> TechnicalAssessment
  Assessments -->|AssessmentReader| CommercialOpportunity
  Compliance -->|eligibility, read-only| CommercialOpportunity
  CommercialOpportunity --> Reports
  Assessments --> Reports
  CommercialOpportunity --> Dashboard
```

| Module | Responsibility |
|---|---|
| **Assessments** (engine, new) | Tables `assessments`, `assessment_analyzer_runs`, `assessment_findings`; `AnalyzerInterface`, DTOs (`FindingData`, `AnalyzerResult`, `AssessmentSnapshot`, `AssessmentTypeDefinition`), enums (`AssessmentStatus`, `CheckStatus`, `Severity`, `AnalyzerRunStatus`); `AssessmentService` (request with lock + dedupe, validity reuse, cancel, retry), `AssessmentRunner` (isolated analyzers, resumable), `RunAssessmentJob`, `AssessmentScoreCalculator`, `AssessmentComparator`, `EloquentAssessmentReader`, `AssessmentReportData`, `AssessmentEvidenceContributor`; shared support `PoliteFetcher`, `AnalysisContext`, `HtmlDocument`, `TechnologyDetector`, `EvidenceLimiter`; event `AssessmentCompleted`. |
| **SecurityAssessment** (new) | 7 passive analyzers + DNS/TLS/DNSSEC/reputation contracts and adapters; registers type `security`. |
| **TechnicalAssessment** (new) | 8 analyzers (incl. GDPR) reusing WebsiteAnalysis data; registers type `technical`; listener after `WebsiteAnalysisCompleted`. |
| **CommercialOpportunity** (new) | Catalog (services, signal definitions), rule evaluator, detector, recommender, Business Opportunity Score, analyses history, orchestrator "Run all", AI evidence contributor, compliance read-only view, list/catalog pages. |

Why a shared engine: security and technical assessments have the same lifecycle (execution → analyzer runs → findings → score →
history/diff). One engine avoids duplicating tables, jobs, controllers, scoring and UI ("No duplicar tablas, servicios…").
Each type stays an independent module that only contributes analyzers, categories and configuration.

## Flow

```mermaid
sequenceDiagram
  participant UI as Lead page
  participant API as /api/v1
  participant Q as database queue (analysis)
  participant WA as WebsiteAnalysis
  participant AS as Assessments engine
  participant CO as CommercialOpportunity
  UI->>API: POST /companies/{c}/analyses/run-all
  API->>WA: request (if PageSpeed configured and stale)
  API->>AS: request security (reuse if still valid)
  API->>CO: request recalculation
  WA-->>Q: Prepare → PageSpeed mobile/desktop → Finalize
  WA->>AS: WebsiteAnalysisCompleted → request technical
  AS-->>Q: RunAssessmentJob (analyzers, isolated)
  AS->>CO: AssessmentCompleted → RecalculateOpportunityJob
  CO->>CO: facts → signals → services → score (no-op if inputs unchanged)
  UI->>API: POST /companies/{c}/opportunities/ai-summary (optional, human-triggered)
```

## Extension points

### Add an analyzer
1. Create a class implementing `Assessments\Domain\Contracts\AnalyzerInterface` (or extend `Assessments\Application\Support\BaseAnalyzer`):
   `key()`, `category()`, `version()`, `analyze(AnalysisContext): AnalyzerResult`.
2. Use only `AnalysisContext` for network access (`fetch`, `homepage`, `homepageHtml`, `fetchText`): SSRF validation, budget,
   rate limit and memoization are applied for you. Never shell out; never throw for expected conditions — return
   `AnalyzerResult::notAvailable/notConfigured/error`.
3. Append it to `config/security_assessment.php` or `config/technical_assessment.php → analyzers`. New category? add it to `categories`
   and to the score profile weights in `config/scoring.php` (existing installations: edit weights in Settings).
4. Add translations of the finding templates to `lang/es.json` and `lang/it.json`, and tests with `AssessmentFixtures`.

### Add a provider
External APIs go through `Integrations` (`IntegrationHttpClient`: timeouts, retries, rate limit, sanitized logs) — e.g.
`Integrations\Infrastructure\WebRisk\WebRiskClient`. Wrap it behind a domain contract of the consuming module (e.g.
`SecurityAssessment\Domain\Contracts\ReputationProvider`) and bind it in the module provider. Add it to `config/integrations.php`
(status page) and document env vars. A missing key must yield `not_configured`, never an error for the whole assessment.

### Add an assessment type
Register an `AssessmentTypeDefinition` in a module provider (`AssessmentTypeRegistry::register`), with analyzers, categories,
score profile and validity. It automatically gets API, jobs, history, diff, score, AI evidence and report data.

### Add a signal or a service
From the application (Analysis › Services & Signals, admins) or by adding defaults to `config/commercial_opportunity.php` and running
`php artisan opportunities:sync-catalog` (only missing codes are inserted). Rules use the JSON DSL documented in
[`commercial-opportunity-analysis.md`](commercial-opportunity-analysis.md). New facts require adding them to
`SignalRuleEvaluator::FACTS` and `OpportunityFactsBuilder`.

### Feed the AI with new evidence
Implement `AIAnalysis\Domain\Contracts\EvidenceContributor` and tag it `ai.evidence_contributors` in your provider.

## Changes to existing code (all backward compatible)

| File | Change | Reason |
|---|---|---|
| `WebsiteAnalysis/Domain/DTOs/FetchedPage.php` | optional `headerLines`, `redirectStatuses`; `isHttps()`, `contentType()` | multiple `Set-Cookie` headers, redirect evidence |
| `WebsiteAnalysis/Application/Security/SafeHttpFetcher.php` | optional `$maxBytes`, `$accept`; streaming abort beyond the limit | size control for robots/sitemap/security.txt |
| `WebsiteAnalysis/Application/Security/UrlSafetyValidator.php` | rejects numeric/hex/octal IPv4 host spellings | SSRF hardening |
| `WebsiteAnalysis/Domain/Exceptions/UnsafeUrlException.php` | `reason`, `isBlockedDestination()` | distinguish forbidden vs unreachable |
| `Core/Application/Services/ProcessTracker.php` | `cancel()` | cancellable assessments |
| `Scoring/Application/ScoreProfileRepository.php`, `ScoringController.php`, `config/scoring.php` | profiles registered by config | security/technical/business opportunity weights |
| `AIAnalysis` (`EvidencePackageBuilder`, `DefinitionRegistry`, `AiAnalysisType`, controller) | evidence contributors, definition `commercial_opportunity` | AI summary from structured data |
| `Reports` (`Report`, `ReportService`, `ReportDataBuilder`, `ReportTranslations`, views) | type `consolidated`, Italian labels | consolidated report |
| `Dashboard/Application/DashboardMetrics.php` | `assessments` block (`AssessmentMetrics`) | new indicators |
| `Integrations` (`config/integrations.php`, `IntegrationStatusService`) | Web Risk, DNS-over-HTTPS status | optional providers |
