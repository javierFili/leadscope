# Integrations

All outbound traffic goes through `App\Modules\Integrations\Application\IntegrationHttpClient`:

- timeouts per provider; local rate limit per provider (`*_RATE_LIMIT_PER_MINUTE`, cache-based, no Redis);
- retries for connection errors/timeouts, 408/409/429/5xx/529 with exponential backoff + jitter, honoring `Retry-After`; 4xx are not retried;
- every attempt logged in `integration_logs` (endpoint **without query string**, status, duration, error type, correlation id) and in `storage/logs/integrations-*.log`;
- `SensitiveDataMasker` redacts keys/tokens/passwords (including configured secret values) from any logged text;
- typed exceptions: `IntegrationNotConfiguredException`, `IntegrationDisabledException`, `UsageLimitExceededException`, `RateLimitedException`, `ProviderResponseException`,
  `BudgetExceededException` (non-retryable ones fail jobs immediately; retryable ones use the job retries).

| Provider | Env variables | Notes |
|---|---|---|
| Google Places API (New) | `GOOGLE_PLACES_API_KEY` (+ `GOOGLE_PLACES_ENABLED`, `_LANGUAGE`, `_REGION`, `_TIMEOUT`, `_RATE_LIMIT_PER_MINUTE`, `_MONTHLY_REQUEST_LIMIT`, `_RETENTION_DAYS`) | Text Search / Nearby Search / Place Details with **field masks** (`config/google_places.php`). Max 20 per page, 60 per query. |
| Google PageSpeed Insights v5 | `PAGESPEED_API_KEY` (+ `PAGESPEED_ENABLED`, `_TIMEOUT`, `_RATE_LIMIT_PER_MINUTE`, `_LOCALE`) | Repeated `category=` parameters; mobile and desktop are separate jobs. |
| DeepSeek (Chat Completions, JSON mode) | `DEEPSEEK_API_KEY` (+ `DEEPSEEK_ENABLED`, `_BASE_URL`, `_TIMEOUT`, `_RATE_LIMIT_PER_MINUTE`), `LLM_PROVIDER` (default `deepseek`) | Default LLM provider (Settings › AI › provider). No strict schema mode: the schema goes in the system prompt and the answer is validated locally; invalid, truncated or empty answers are rejected, never repaired. HTTP 402 = no balance. |
| Anthropic Claude (Messages API) | `ANTHROPIC_API_KEY`, `ANTHROPIC_MODEL` (default `claude-opus-5-5`), `ANTHROPIC_MAX_TOKENS`, `ANTHROPIC_EFFORT`, `ANTHROPIC_TIMEOUT`, `ANTHROPIC_RATE_LIMIT_PER_MINUTE`, `ANTHROPIC_REFUSAL_FALLBACK` | `anthropic-version: 2026-10-21`, Structured Outputs. See `AI_ANALYSIS.md`. |
| Google Web Risk (optional) | `GOOGLE_WEB_RISK_API_KEY`, `GOOGLE_WEB_RISK_ENABLED` | `uris:search` for the reputation analyzer. Commercial use allowed (unlike the Safe Browsing Lookup API). Without key → `not_configured`. Review pricing/limits before enabling. |
| DNS-over-HTTPS (optional) | `DNS_OVER_HTTPS_ENABLED` (default `false`), `DNS_OVER_HTTPS_ENDPOINT` | Only for DNSSEC (DS record + AD flag). Sends analyzed domains to the resolver operator: review its privacy policy. |
| SMTP (Laravel Mail) | `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` (`tls`/`ssl`), `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | "Test connection" opens an authenticated SMTP session without sending. With `MAIL_MAILER=log` emails are written to the log. |

After editing `.env`: `php artisan config:clear`. The `/integrations` page shows enabled/configured state, which variables are set (never values),
last success/error, 24 h counters, monthly usage and the **Costs and budgets** panel.

`php artisan integrations:smoke` makes one minimal real call per configured provider (costs money; manual only, never in CI or tests).
Tests against real providers belong to the PHPUnit group `live`, excluded by default.

## Costs and budgets (LeadScope 2.0)
- `provider_prices`: unit price per provider SKU, versioned by `effective_from`, with monthly free units, source URL and verification date
  (`CostControlSeeder`, prices checked 2026-11-30). A SKU without price records the cost as **unknown (null), never zero**.
- `provider_usage_logs` stores SKU, quantity, unit cost, estimated cost and the attribution (company, AI analysis, tier) set by `UsageContext`.
  SKUs: Places `<operation>_<essentials|pro|enterprise>` derived from the field mask (`config/google_places.php` › `sku_fields`);
  LLMs `<model>:input`, `<model>:input_cache_hit`, `<model>:output`.
- `provider_budgets`: monthly USD limit per provider and a `global` one, with an alert threshold (default 70 %). Seeded: global 30, DeepSeek 20,
  Google Places 10 USD (owner, 2026-11-30). Editable in `/integrations` with `costs.manage` (administrators); every change is audited.
- `BudgetGuard` is called **before** every paid call (LLM gateway with a worst-case estimate, Places per request, discovery start). When a limit
  would be exceeded the call is not made (`BudgetExceededException`, not retryable) and one activity alert per scope and month is written.
  CRM, notes, compliance and local analyzers never go through it and keep working.

## LLM providers and tiers
`LlmGateway` implements `StructuredGeneratorInterface`: it uses the provider chosen in Settings › AI and maps the analysis tier
(`basic`, `standard`, `deep`; `config/llm.php`) to model, reasoning and max tokens. Explicit values in a request win.

## Google Places data policy

`GooglePlacesAdapter::persistencePolicy()` — decision **D4 option (b)** (2026-12-01, adopted as recommended; revisable after a legal opinion):
- `place_id` may be stored indefinitely (`companies.google_place_id`, `discovery_results.external_id`);
- other Places content is cached for `GOOGLE_PLACES_RETENTION_DAYS` (default 30): `company_sources.expires_at`;
- only a minimal snapshot is kept (`displayName, formattedAddress, primaryType, businessStatus, googleMapsUri`);
- `leads:enforce-source-retention` (daily 03:15) removes expired snapshots and the provider-only cached fields of the company
  (rating, ratings count, **latitude, longitude**) unless a still-valid source of the same provider exists;
- `discovery:purge-expired-candidates` (daily 03:30, `--dry-run` available) removes unresolved duplicate candidates and, after the retention
  period, the **name and address** copied into `discovery_results` (`data_purged_at`);
- not done (option c, needs a legal opinion): moving `companies` to `place_id` + own sources only;
- every search sends the language and region of the chosen country (`config/discovery.php` › `country_languages`, default `es`);
- attribution "Google Maps" is shown in the UI, in sources and in reports.
Review the current Google Maps Platform terms for your use case; the retention days are configurable.

## Adding a discovery provider (e.g. OpenStreetMap, TomTom, PagineGialle)

1. Create `app/Modules/Discovery/Infrastructure/Providers/OpenStreetMapAdapter.php` implementing
   `DiscoveryProviderInterface` and `HasPersistencePolicy` (map results to `Leads\Domain\DTOs\CompanyData`).
2. If it needs HTTP, add a client in `Integrations/Infrastructure/<Provider>` that uses `IntegrationHttpClient` and add its config file + `.env` variables.
3. Register it in `config/discovery.php` → `providers`.
4. Add tests with `Http::fake()`.
The Discovery service, runner, duplicate detection, persistence and UI do not change. The provider appears in the search modal policy box and in *Provider Benchmark*.

## Adding an LLM provider

Implement `Integrations\Domain\Contracts\StructuredGeneratorInterface` in `Integrations/Infrastructure/<Provider>` (record usage with SKUs),
add it to `LlmGateway::client()`, to `config/llm.php` (`providers` and `tiers`) and its prices to `provider_prices`.
AI definitions, evidence, validation and persistence are provider-agnostic.
