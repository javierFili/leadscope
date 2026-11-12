# Testing

## Backend (PHPUnit 12)
- Suites: `Unit` and `Feature` = `tests/` + `app/Modules/*/Tests/{Unit,Feature}`.
- Database: **MySQL** `leads_intelligence_testing` (never the development DB; `tests/TestCase.php` aborts otherwise). `RefreshDatabase` + factories.
- Locale: `.env.testing` sets `APP_LOCALE=en`, so assertions use the English source text; `LocalizationTest` and `TranslationDictionaryTest` cover es/it.
- `Http::preventStrayRequests()` is enabled globally: no real provider is ever called and no credits are consumed. Providers are simulated with `Http::fake()`.
- `Queue::fake()` / `Bus::fake()` assert dispatching; jobs are also executed for real (sync queue, or `handle()` / `failed()` with `withFakeQueueInteractions()`)
  to test success, exceptions, releases on rate limit, retries, definitive failures, idempotency and final states.
- `Mail::fake()` checks recipient, subject, content, signature, unsubscribe link, attachments and absence of duplicates.
- `Sleep::fake()` removes backoff waits; DNS resolution is faked for SSRF tests.

```bash
php artisan test                    # whole suite
php artisan test --filter=Discovery # one module
php artisan test --testsuite=Unit
```

Coverage: PHPUnit coverage needs a driver (PCOV or Xdebug). Neither is installed on this machine; install one (e.g. `sudo apt install php8.4-pcov`) and run
`php artisan test --coverage --min=80` or `vendor/bin/phpunit --coverage-html storage/coverage/backend`.

## Frontend (Vitest 4 + Vue Test Utils + jsdom)
Specs in `resources/js/__tests__`: utils (sanitizer, variables, formatting), components (badges, score visuals, pagination, process list without invented
progress, confirm dialog, toasts), Email Editor (commands, undo/redo, external updates, read-only), live preview synchronization, discovery form
(client validation, submission, server errors), leads page (filters, chips, debounced search, sorting, multi-select, empty/error states), composables.

```bash
npm test                # vitest run
npm run test:coverage   # v8 coverage → storage/coverage/frontend (text + html)
```

## What is covered (by module)
| Module | Highlights |
|---|---|
| Core/Users | permission registry, login/logout, inactive users, login throttling, admin-only user management, self-demotion guard |
| Leads | normalizer (names, phones, domains, distance, similarity), duplicate detector (confirmed / possible / different, shared domains), CRUD + validation, duplicates blocked, permissions per role, search/filter/sort/pagination, presets, per-user favorites, bulk actions, notes/contacts/history, provider upsert rules, retention purge, pages + CSV export |
| Integrations | retries with backoff, no retry on 4xx, 429 + Retry-After, timeouts, local rate limiter, secret-free logs, field masks, PSI parameters, Claude Structured Outputs payload, local schema enforcement, refusal / max_tokens / invalid JSON / 401, integrations page without secrets, SMTP test |
| Discovery | adapter pagination/mapping/filters, incomplete records, queueing on `discovery`, validation & permissions, missing key, monthly limit, full run (create/update/possible duplicate), link/create/ignore resolution, auth failure without retry, partial runs, idempotency, candidate purge |
| WebsiteAnalysis | SSRF validator (19 unsafe cases), normalizer (lab vs field, CLS rescale, no invented INP), rules engine, chained jobs, mobile+desktop flow, partial on desktop failure, redirect to private IP blocked, redirect re-validation & loop cut, guards & permissions, comparison |
| AIAnalysis | prompt-injection containment, schema API-compatibility, end-to-end pipeline with scoring, discarded unsupported findings, versioning/tokens, permissions/config, schema violation, rate-limit release & retries, final failure, prompt change without version bump |
| Scoring | renormalization (missing ≠ zero), website & opportunity calculators, reasons, no-website case, configurable weights (sum 100, audited) |
| Reports | PDF generation with snapshot and versions, downloads, AI content inclusion, guards, job failure |
| Compliance | found/verified never eligible, consent & revocation, review requirements, company-level & expired reviews, suppression/opt-out precedence, signed unsubscribe, API permissions/validation |
| Outreach | sanitizer XSS, status machine, AI formatting, template-based drafts, versioning & approval invalidation, review rules (variables, comments, four-eyes), compliance block, full send with attachment/signature/unsubscribe, no duplicates, queue, re-check before send, transport failure → retry → failed → re-queue, AI assistant apply, invented contact data rejected, templates versioning, boxes |
| Dashboard/Settings | real metrics, city filter, unmeasurable progress, errors console, settings validation, secrets never returned |

## Security, Technical and Commercial Opportunity modules

See [`testing-new-modules.md`](testing-new-modules.md): passive-check scenarios, SSRF (§13.2), technical scenarios, opportunity
rules/scoring and the end-to-end flow. DNS, TLS, DNSSEC and reputation are faked through their contracts; no real network access.
