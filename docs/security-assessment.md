# Security Assessment

Passive, non-intrusive evaluation of the **external** security posture of a lead's public website.
It is **not a penetration test**, does not certify anything and the absence of a finding is not a guarantee.
Methodology, allowed/forbidden techniques and limits: [`security-methodology.md`](security-methodology.md).

Module: `app/Modules/SecurityAssessment` (runs on the shared engine `app/Modules/Assessments`, see
[`architecture-extensions.md`](architecture-extensions.md)).

## Analyzers

All analyzers implement `Assessments\Domain\Contracts\AnalyzerInterface` and are listed in `config/security_assessment.php`.
Each one is isolated: an exception or failure in one (e.g. DNS) never prevents the others (e.g. TLS).

| Key / category | Class | What it checks (passively) |
|---|---|---|
| `tls` | `TlsAnalyzer` | HTTPS availability, HTTP→HTTPS redirect, certificate expiry / hostname (SAN) / issuer / chain trust / self-signed, negotiated protocol and cipher, acceptance of TLS 1.0/1.1 (one normal handshake each, optional) |
| `http_headers` | `HttpHeadersAnalyzer` | Presence **and value** of HSTS (max-age), CSP (permissive sources: `'unsafe-inline'` without nonce/hash, `'unsafe-eval'`, wildcards), X-Content-Type-Options, X-Frame-Options / `frame-ancestors`, Referrer-Policy, Permissions-Policy |
| `cookies` | `CookieAnalyzer` | Secure / HttpOnly / SameSite / lifetime of cookies set by the homepage; session-like cookies judged strictly, analytics/functional cookies only informational. **Values are never stored.** |
| `dns_email` | `DnsSecurityAnalyzer` | A/AAAA, MX, SPF (missing / multiple / `+all` / neutral), DMARC (missing / `p=none`), DKIM (well-known selectors only → never reported as missing), CAA, DNSSEC (optional DoH provider) |
| `exposure` | `TechnologyExposureAnalyzer` | Versions in `Server`/`X-Powered-By`/… headers and generator meta, sourced end-of-life/vulnerability rules for **exposed** versions, PHP/SQL/stack-trace/debug output on the homepage, directory listing, `/.well-known/security.txt` |
| `mixed_content` | `MixedContentAnalyzer` | HTTP scripts/frames/styles/images on HTTPS pages, forms posting to HTTP, password fields on HTTP pages, third-party hosts, SRI on public-CDN assets |
| `reputation` | `ReputationAnalyzer` | Google Web Risk lookup when `GOOGLE_WEB_RISK_API_KEY` is set; otherwise `not_configured` (never a guess) |

Infrastructure behind interfaces (swappable, faked in tests): `DnsLookup` (`PhpDnsLookup`, `dns_get_record`, no shell),
`TlsInspector` (`StreamTlsInspector`, PHP streams pinned to the SSRF-validated IP with SNI), `DnssecValidator`
(`DohDnssecValidator` → `Integrations\…\DnsOverHttpsClient`), `ReputationProvider` (`WebRiskReputationProvider` → `Integrations\…\WebRiskClient`).

## Findings

Every check produces a normalized finding (`assessment_findings`):

| Field | Meaning |
|---|---|
| `code`, `category`, `analyzer`, `analyzer_version` | identity and provenance |
| `status` | `detected` (problem observed with evidence), `not_detected` (check ran, problem not observed — **not a guarantee**), `not_applicable`, `not_available` (inconclusive / data missing), `error`, `not_configured` |
| `severity` | `critical`, `high`, `medium`, `low`, `info` — depends on context (e.g. missing frame protection is `medium` only if the page has a password field) |
| `confidence` | 0–1 (e.g. 0.6 for "TLS 1.0 refused", because the local TLS library could also refuse it) |
| `title`, `description`, `recommendation` + `params` | English templates rendered in es/it/en |
| `evidence` | measured/observed values only (JSON, max 4 KB) |
| `affected`, `reference`, `detected_at`, `fingerprint` | resource, technical reference (RFC, NVD…), date, stable id used for diffs |

`not_available`, `error` and `not_configured` are **never** turned into problems, and `not_detected` is never presented as "secure".

## Security Score

Deterministic, configurable, versioned (see [`opportunity-scoring.md`](opportunity-scoring.md#assessment-scores) for the shared formula):

```
category value = max(0, 100 − Σ penalty(severity) × confidence)   over DETECTED findings of the category
score          = weighted average of EVALUATED categories (profile "security", editable in Settings › Scoring)
coverage       = % of weight whose analyzers produced evidence
confidence     = coverage × average confidence of evaluated checks
```

Penalties (`config/assessments.php`): critical 70, high 40, medium 20, low 8, info 0 — `scoring_version` 1.0.
Default category weights: TLS 25, headers 15, cookies 10, DNS/e-mail 20, exposure 10, mixed content 10, reputation 10.
Each assessment stores `score_profile_version`, `scoring_version`, `score_breakdown` and `summary` (counts by severity/status),
so historical results stay reproducible and comparable (`comparable` flag in diffs).

## Execution

- `POST /api/v1/companies/{uuid}/assessments {type: "security"}` (permission `analysis.run`) → `RunAssessmentJob` on the existing
  `analysis` queue, tracked in `tracked_processes` (dashboard). Duplicates for the same company+type are refused (lock + DB check).
- Statuses: `pending → running → completed | partially_completed (some analyzer errored) | failed | cancelled`.
- Cancel: `POST /assessments/{uuid}/cancel`; retry (new execution, history kept): `POST /assessments/{uuid}/retry`.
- Validity: `expires_at = finished_at + SECURITY_ASSESSMENT_VALIDITY_DAYS` (30). "Run all" reuses valid results.
- Politeness: ≤ `ASSESSMENT_REQUEST_BUDGET` (15) HTTP requests per execution (memoized per URL), ≤ `ASSESSMENT_DOMAIN_RATE_LIMIT` (20)/min per host,
  `ASSESSMENT_HTTP_TIMEOUT` (10 s) per request, 8–10 s per TLS handshake.

## API

| Method | Endpoint | Permission |
|---|---|---|
| GET | `/api/v1/companies/{company}/assessments?type=security` | analysis.view |
| GET | `/api/v1/companies/{company}/assessments/security/latest` | analysis.view |
| POST | `/api/v1/companies/{company}/assessments` | analysis.run |
| GET | `/api/v1/assessments/{uuid}` · `/api/v1/assessment-findings/{id}` | analysis.view |
| POST | `/api/v1/assessments/{uuid}/cancel` · `/retry` | analysis.run |
| GET | `/api/v1/assessments/{from}/compare/{to}` | analysis.view |

## Limitations

- Only the homepage, `http://host/`, `https://host/` and `/.well-known/security.txt` are requested; no crawling.
- TLS: only the default handshake + optional TLS 1.0/1.1 handshakes; cipher suites are not enumerated (Qualys SSL Labs was not integrated:
  its terms must be reviewed for commercial use on third-party domains).
- DKIM selectors are not discoverable; DNSSEC needs the optional DoH provider (disabled by default for privacy).
- Version rules (`config/technologies.php → version_rules`, reviewed 2026-11) must be kept up to date.
