# Modules

Dependency direction (no cycles):

```
Core ◄── Users, Settings
Core ◄── Integrations ◄── Settings
Leads ◄── Discovery ◄─(events)─ WebsiteAnalysis
Leads ◄── WebsiteAnalysis ◄── AIAnalysis ◄── Scoring
                         ◄── Reports ◄── Outreach ──► Compliance
Dashboard reads every module (read-only).
```

Events used for decoupling:

| Event | Emitted by | Listeners |
|---|---|---|
| `DiscoveryCompleted` | Discovery | WebsiteAnalysis (optional auto-analysis of new companies) |
| `WebsiteAnalysisCompleted` | WebsiteAnalysis | Scoring (website + opportunity score), AIAnalysis (auto AI pipeline) |
| `AiAnalysisCompleted` | AIAnalysis | Scoring (opportunity re-score after business opportunities) |
| `EmailDeliveryEvent` | Outreach | (extension point; every event is also persisted in `email_delivery_events`) |
| `WebsiteAnalysisCompleted` | WebsiteAnalysis | TechnicalAssessment (refresh technical assessment with the new PageSpeed data) |
| `AssessmentCompleted` | Assessments | CommercialOpportunity (recalculate opportunities; no-op if inputs unchanged) |
| `OpportunityAnalysisCompleted` | CommercialOpportunity | (extension point) |

## Core
Module registry, correlation id, `ActivityLogger` (business feed), `AuditLogger` (security/compliance trail), `ProcessTracker`
(background processes shown in the dashboard; `progress_total` is `null` when progress cannot be measured, so no percentage is invented),
permissions (`config/permissions.php`), `BusinessRuleException` (HTTP 422), consistent JSON envelope (`ApiResponse`), recent activity and the admin errors console.

## Users
Session authentication (login rate-limited), roles **Administrator / Analyst / Reviewer**, user management (admins only; an admin cannot demote or deactivate themselves),
`php artisan users:create-admin`.

| Permission | Admin | Analyst | Reviewer |
|---|:-:|:-:|:-:|
| leads.view / discovery.view / analysis.view / reports.view / emails.view / compliance.view / activity.view | ✓ | ✓ | ✓ |
| leads.create, leads.update, leads.favorite, leads.notes, discovery.run, analysis.run, ai.run, reports.generate | ✓ | ✓ | |
| emails.create, emails.update, emails.submit | ✓ | ✓ | |
| emails.review, compliance.manage | ✓ | | ✓ |
| leads.delete (archive), emails.send, templates.manage, settings.manage, integrations.manage, users.manage, system.errors | ✓ | | |

## Settings
Key/value settings per group (`general, discovery, ai, website_analysis, email`) with validation rules in `SettingsDefinition`, cached (file cache) and audited.
Secrets are never part of settings. Helper: `settings('ai.model')`.

## Integrations
`IntegrationHttpClient` (timeouts, local per-provider rate limit, retries on connection errors/429/5xx with exponential backoff and `Retry-After`, sanitized logs),
`UsageRecorder` (monthly limits), clients: `GooglePlacesClient`, `PageSpeedClient`, `ClaudeClient` (+ request builder, response parser, schema validator, exception handler),
`SmtpConnectionTester`. Status page at `/integrations` shows only whether variables are set.

## Leads
Company file (expediente): companies, contacts **with provenance**, sources (provider, fields supplied, fetched/expiry/purge dates), notes, commercial status history, per-user favorites.
- `CompanyNormalizer`: names, E.164 phones, websites/domains, addresses, distance, name similarity.
- `DuplicateDetector`: **ConfirmedMatch** (same place id; domain + phone/name/proximity; phone + similar name; same name ≤ 50 m), **PossibleMatch** (score ≥ 35), **DifferentCompany**. Social/shared domains (facebook.com…) are ignored as signals.
- `CompanyService::upsertFromProvider`: confirmed → merge (only empty fields + provider-refreshable rating/status), possible → **not persisted, left for human review**, different → create.
- `SourceRetentionService` + `leads:enforce-source-retention` (daily): purges expired provider payloads and provider-only cached fields.
- Commercial states: New, Interesting, In Review, Contacted, Follow Up, Converted, Discarded (independent from analysis status).

## Discovery
`DiscoveryProviderInterface` (`search`, `getProviderName`, `getCapabilities`) + `HasPersistencePolicy` (retention, snapshot fields, attribution, estimated requests).
`GooglePlacesAdapter`: Text Search (paginated, up to 60), Nearby Search, field masks, mapping of address components, filters (closed, min rating, only with website).
`DiscoveryService` validates provider availability and **monthly request limit** before queueing `RunDiscoveryJob` (`discovery` queue). `DiscoveryRunner`
logs queries (`discovery_queries`), stores outcomes (`discovery_results`), updates progress and emits `DiscoveryCompleted`.
Possible duplicates can be resolved as *Same company* (link), *Different company* (create) or *Ignore*.
Add a provider: implement both interfaces and add it to `config/discovery.php` → `providers` (see `INTEGRATIONS.md`).

## WebsiteAnalysis
Chain on the `analysis` queue: `PrepareWebsiteAnalysisJob` → `RunPageSpeedStrategyJob(mobile)` → `RunPageSpeedStrategyJob(desktop)` → `FinalizeWebsiteAnalysisJob`.
- **SSRF protection** (`UrlSafetyValidator`, `SafeHttpFetcher`): http/https only, ports 80/443, no credentials, internal hostnames rejected, every resolved IP must be public
  (private, reserved, loopback, link-local, CGNAT, multicast, IPv6 ULA/link-local, IPv4-mapped IPv6), manual redirects (max 4) re-validated at each hop,
  DNS pinning with `CURLOPT_RESOLVE` against DNS rebinding, 1.5 MB body limit, timeouts. The homepage is fetched; assets are never downloaded.
- `ContactDetailsExtractor`: business details published on the site — **Partita IVA** (label `P.IVA`/`Partita IVA`/`VAT`, `IT` + 11 digits or JSON-LD `vatID`/`taxID`,
  kept only with a valid check digit; on several numbers the most repeated wins, so an agency's number in the credits is ignored) and **e-mails**
  (`mailto:`, JSON-LD, Cloudflare-protected, `[at]`/`[dot]` obfuscation; addresses seen only in text must be on the site's domain or a free-mail provider;
  placeholders, `noreply` and PEC addresses are discarded; max 3, own domain first). If the homepage lacks what the company is missing, at most **two
  same-site pages** (contacts first, then legal/privacy) are fetched with the same SSRF-safe fetcher. Stored by `CompanyService::recordWebsiteDetails`
  only where nothing is recorded: VAT in `companies.vat_number` (+ `vat_source`, `vat_source_reference`, `vat_found_at`), e-mails as contacts with
  source `website` and the page URL — only if the company has **no** e-mail. A found address is *Contact Found* for Compliance, never eligibility.
- `HomepageInspector`: HTTPS/HSTS/security headers, title & meta description (untrusted text), viewport, tel:/mailto:/forms/contact/booking links.
- `PageSpeedNormalizer`: Lighthouse category scores, **lab** metrics (LCP, FCP, CLS, TBT, Speed Index, TTFB, TTI) and **field** CrUX metrics (LCP, INP, CLS, FCP, TTFB, p75) stored separately; missing metrics are never invented.
- `FindingRulesEngine`: deterministic findings with severity, evidence (measured value) and `source_metric`.
- History: one `website_analyses` row per execution + `website_analysis_runs` per strategy (status, duration, attempts, Lighthouse version, errors). Comparison: `AnalysisComparator`.

## AIAnalysis
See `AI_ANALYSIS.md`.

## Scoring
Deterministic, configurable weights (`score_profiles` / `score_rules`, editable in Settings › Scoring, must sum 100, versioned).
**Missing data is not scored as zero**: the score is the weighted average over available factors and **coverage** (% of weight evaluated) is stored and displayed.

Website Score (default weights): Performance 25 (mobile ×0.6 + desktop ×0.4), SEO 20 (avg Lighthouse SEO), Mobile 20 (avg of mobile perf, viewport check, real-user CWV assessment),
Security 15 (HTTPS 40 + HSTS 20 + HTTPS-only 20 + nosniff 10 + frame protection 10), Contactability 10 (tel 35 + mailto/form 35 + contact page 15 + booking 15),
Best Practices/UX 10 (avg best-practices and accessibility).

Opportunity Score: website weakness 30 (100 − website score), technical issues 20 (critical 30, high 20, medium 10, low 4 points each, max 100),
evidenced opportunities 15 (AI opportunities with confidence ≥ 0.6 × 25), website presence 10 (no website 100; no HTTPS/viewport 60; otherwise 20),
contactability 10 (phone + email 100, one 60, none 10), data confidence 10 (website score coverage), category fit 5 (`config/scoring.php`).
Each result stores its factors and human-readable **reasons**. A high score is a prioritization signal, not a conversion guarantee.

## Reports
Types: Website Analysis Report, Business Opportunity Report, Executive Summary (it/en). `GenerateReportJob` (`reports` queue) builds a **self-contained data snapshot**
(`report_versions.data_snapshot`) and renders a PDF with DomPDF (cover, summary, indicators with bar charts, Lighthouse categories, lab/field metrics, findings,
recommendations, opportunities, sources, limitations, generation date and version). Files are stored on the private `local` disk; downloads are authorized and logged.

## Compliance
See `COMPLIANCE.md`.

## Outreach
See `EMAIL_WORKFLOW.md`.

## Dashboard
Real aggregates: KPIs with deltas vs previous period, discovery series, opportunity distribution, website-score distribution, funnel
(Discovered → Analyzed → Report → Email drafted → Approved → Contacted → Converted), analysis activity, recent activity, background processes, notifications.

## Assessments · SecurityAssessment · TechnicalAssessment · CommercialOpportunity
Added in the 2026-11 extension. See [`architecture-extensions.md`](architecture-extensions.md),
[`security-assessment.md`](security-assessment.md), [`technical-assessment.md`](technical-assessment.md),
[`commercial-opportunity-analysis.md`](commercial-opportunity-analysis.md) and [`opportunity-scoring.md`](opportunity-scoring.md).
Permissions reuse `analysis.view` / `analysis.run` / `ai.run`; catalog edits require `settings.manage`.

## Discovery: search modal (cities, business type, map)
- **Cities**: `discovery_cities` (reference data, not wiped by `app:reset-lead-data`) is seeded by `DiscoveryCitySeeder` from
  `app/Modules/Discovery/Database/Data/cities.csv.gz`: Italy, Spain and Bolivia, local names + region + coordinates
  (GeoNames cities500 + Bolivian administrative seats, © GeoNames, CC BY 4.0). `GET /api/v1/discovery/cities?country=IT&q=rom`.
  Seed/refresh: `php artisan db:seed --class='App\Modules\Discovery\Database\Seeders\DiscoveryCitySeeder' --force` (idempotent).
  Countries without seeded cities keep a free-text city.
- **Type of business**: one searchable field; a value from `config('discovery.categories')` (Google "Table A" types) is sent
  as `category` (`includedType`), anything typed by the user is sent as free-text `query`. Default: Settings › Discovery.
- **Map**: Leaflet + OpenStreetMap tiles (no browser API key). Choosing a city centres the circle (radius by population,
  `discovery.default_radius_meters`), clicking/dragging moves it, the slider changes the radius. With a centre, Text Search uses
  `locationRestriction` (circle's bounding box) and `GooglePlacesAdapter::map()` drops places outside the circle
  ("Outside the search radius"). "Search type" and "Min. rating" were removed from the UI (the API still accepts them).
