# Technical Assessment

Extends the existing **WebsiteAnalysis** (Google PageSpeed Insights) into a complete technical evaluation of the website and
digital presence. Module: `app/Modules/TechnicalAssessment` (on the shared engine `app/Modules/Assessments`).

**It never calls PageSpeed itself.** The performance analyzer reads the latest completed/partial `website_analyses` run
(original provider values stay in `website_metrics` / `website_audits` and are referenced by the analysis uuid in each finding's evidence).
When a Website Analysis finishes, `RunTechnicalAssessmentAfterWebsiteAnalysis` queues a technical assessment automatically
(`TECHNICAL_ASSESSMENT_AUTO=true`), so new PageSpeed data always reaches the findings and the opportunity analysis.

## Analyzers (`config/technical_assessment.php`)

| Key | Class | Checks (examples of finding codes) |
|---|---|---|
| `performance` | `PerformanceAnalyzer` | Mobile/desktop Lighthouse score (`perf_mobile_slow`, `perf_desktop_slow`), LCP / INP / CLS / FCP / TTFB (field data preferred, lab otherwise, INP only from real users), render-blocking resources, unoptimized images, excessive JS, unused CSS, cache policy (classic audits **and** Lighthouse 12 "insights"). No PageSpeed → `not_available`, nothing estimated. Results older than 30 days lower confidence to 0.7. |
| `seo` | `SeoAnalyzer` | HTTP error/redirect chain, title (presence/length), meta description, H1 count, heading hierarchy, `noindex` (meta/X-Robots-Tag), canonical (missing/off-site), Open Graph, images without alt, Schema.org (JSON-LD + microdata), LocalBusiness for local categories, robots.txt (missing/blocks all), sitemap (robots reference or `/sitemap.xml`, XXE-safe parsing), ≤ 4 same-site links for broken-link detection. **Technical SEO only: no claim about Google indexing or ranking.** |
| `mobile` | `MobileAnalyzer` | Viewport (missing / not device-width), zoom disabled, fixed-width hints (confidence 0.5), Lighthouse tap-target audit when available. Layout overflow needs a headless browser → reported as not available. |
| `accessibility` | `AccessibilityAnalyzer` | Images without alt, unlabeled form fields, heading order, `lang`, links/buttons without accessible name, `<main>` landmark, positive tabindex, contrast (Lighthouse `color-contrast` only). **Automated checks cannot establish WCAG conformance.** |
| `content` | `ContentQualityAnalyzer` | Contact info, address (local categories), thin content (< 150 words), offer description, prices/menu (relevant categories), languages (hreflang/language links), phone consistency with the company file (confidence 0.6), images. |
| `technology` | `TechnologyStackAnalyzer` | CMS, frameworks, JS libraries, server, analytics, booking/ordering platforms, form tools — **confirmed** (named by header/generator) vs **probable** (asset hints). Outdated only for exposed versions with a sourced rule (`tech_outdated_version`), hosted site builder (info), no analytics (info). |
| `conversion` | `ConversionAnalyzer` | Click-to-call, WhatsApp, contact form/e-mail, online booking (link/form/platform), online ordering, digital menu (missing / PDF only), CTA, opening hours, map. Forms are never submitted; no booking is attempted. |
| `privacy` | `GdprAnalyzer` | Passive GDPR / cookie-law indicators of the HTML served before consent: privacy policy link, cookie policy link, consent tool (iubenda, Cookiebot, OneTrust, CookieYes, Complianz…) vs trackers (GA, GTM, Meta Pixel, Google Ads, Hotjar, Clarity, TikTok, LinkedIn, YouTube embeds), tracking cookies set by the homepage response, forms collecting personal data without privacy notice, GDPR references in the same-site privacy policy (1 extra request). Pages of third-party platforms (Facebook, Instagram…) are not audited. Not weighted in the Technical Score; used by the AI email (`gdpr_issues`). Not a legal audit: banners injected later by JavaScript/Tag Manager are not visible. |

Category relevance (`relevance` in the config, by business category of `config/discovery.php`): e.g. booking is checked for
restaurants/hotels/dentists…, a digital menu only for food businesses; non-relevant checks are `not_applicable` or skipped.
Companies without category get every check with lower confidence.

The multilingual (it/en/es) keyword patterns used for conversion/content detection are configurable (`patterns`).
Technology fingerprints live in `config/technologies.php` (shared with the security exposure analyzer, `Assessments\Application\Support\TechnologyDetector`).

## Results

Same normalized findings, statuses, severities, evidence limits, versions and history as the Security Assessment
([`security-assessment.md`](security-assessment.md#findings)). Observations per analyzer (`assessment_analyzer_runs.data`) keep
structured facts reused by the opportunity analysis (e.g. `conversion.contact_form`, `conversion.social`, `technology.confirmed`).

Technical Score: same deterministic formula, profile `technical` (performance 20, SEO 20, mobile 15, accessibility 10, content 10,
technology 5, conversion 20), editable in Settings › Scoring.

## API

Same endpoints as security with `type=technical` (`/api/v1/companies/{company}/assessments/technical/latest`, …).

## Limitations

- Homepage-centric (plus robots, sitemap and ≤ 4 links). Pages behind JavaScript rendering are seen as delivered HTML.
- A headless-browser provider (rendered layout, real tap-target sizes, computed contrast without PageSpeed) is **not implemented**;
  adding one = new analyzer or provider behind an interface (see [`architecture-extensions.md`](architecture-extensions.md)).
- PageSpeed data requires `PAGESPEED_API_KEY` (still not configured in this installation → performance `not_available`).
