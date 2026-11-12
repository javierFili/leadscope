# Testing the new modules

All tests run on MySQL `leads_intelligence_testing` with `Http::preventStrayRequests()`: **no real HTTP, DNS, TLS or provider call is made**.
DNS, TLS, DNSSEC and reputation are simulated through their contracts (`Assessments\Tests\AssessmentFixtures`), HTTP with `Http::fake()`.

```bash
php artisan test                                  # whole suite
php artisan test app/Modules/SecurityAssessment   # one module
npm test                                          # Vitest (frontend)
```

| File | Covers (spec §13) |
|---|---|
| `SecurityAssessment/Tests/Feature/SecurityAnalyzersTest.php` | valid cert, expired cert, hostname mismatch, expiring cert, legacy TLS, HTTP without HTTPS, HTTP→HTTPS redirect / no redirect, headers present/absent, permissive CSP, cookies without Secure/HttpOnly/SameSite (values never stored), SPF/DMARC present/absent/weak, DKIM inconclusive, DNS failure ≠ missing record, DNSSEC available/unavailable/not configured, mixed content, exposed versions & sourced outdated rules, error messages, reputation not configured/listed/failing, timeout & connection error (§13.1) |
| `Assessments/Tests/Feature/SsrfProtectionTest.php` | localhost, 127.0.0.1, numeric/hex/octal IPs, private v4/v6, link-local, metadata endpoints (AWS/GCP/Azure/Alibaba), redirects to private IP, domains resolving to private IPs, DNS change between hops, forbidden protocols, malformed URLs, blocked sub-resource redirect, size/content-type limits, per-domain rate limit (§13.2) |
| `Assessments/Tests/Feature/AssessmentFlowTest.php` | queue/tracker, no simultaneous duplicates, API payloads, isolated analyzer failure → partially completed, cancel, retry, compare/diff, permissions, validity reuse, deterministic & versioned scores |
| `TechnicalAssessment/Tests/Feature/TechnicalAssessmentTest.php` | sites with/without SEO metadata, H1 missing, images without alt, sitemap/robots (present, missing, invalid, blocking), structured data, slow site from PageSpeed (reused, not re-requested), incomplete PageSpeed (mobile failed), mobile/desktop, forms, WhatsApp, booking, menus (missing/PDF), technologies, category relevance, data not available (§13.3) |
| `CommercialOpportunity/Tests/Unit/SignalRuleEvaluatorTest.php` | rule logic (true/false/unknown), severity thresholds, fact conditions, stale confidence, rule validation, classification thresholds |
| `CommercialOpportunity/Tests/Feature/OpportunityAnalysisTest.php` | signal generation, signal→service mapping, the 5 dimensions, formula reproduction, classification, evidence traceability, missing information, no duplicates, recalculation when findings change, category relevance, API/list sorting, compliance kept separate, AI summary validation (invented problems/services discarded, score unchanged), editable catalog (§13.4) |
| `CommercialOpportunity/Tests/Feature/EndToEndFlowTest.php` | lead → run all (website analysis → technical, security) → signals → score → AI summary → lead page/dashboard → consolidated Italian PDF; no e-mail created or sent (§13.5) |
| `resources/js/__tests__/assessments.spec.js` | EvidenceList, AssessmentTab (disclaimer, issues vs not-configured checks), CommercialTab (formula, evidence refs, compliance), AssessmentOverview |

Translations are checked by the existing tests (`i18n.spec.js`, `TranslationDictionaryTest`): every new UI/finding key exists in
`lang/es.json` and `lang/it.json` with the same placeholders.

Writing new tests: use `AssessmentFixtures` (`fakeSecureNetwork()`, `fakeDnsRecords()`, `fakeTls()`, `fakeDnssec()`,
`fakeReputation()`, `goodHtml()`, `poorHtml()`) and `RunsAssessments` (`runAssessment()`, `assertDetected()`, `assertStatus()`).
Remember that the first matching `Http::fake` pattern wins: to change a site between two runs in one test, use a closure that
reads a mutable property.
