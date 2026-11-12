# Integrations

All outbound traffic goes through `App\Modules\Integrations\Application\IntegrationHttpClient`:

- timeouts per provider; local rate limit per provider (`*_RATE_LIMIT_PER_MINUTE`, cache-based, no Redis);
- retries for connection errors/timeouts, 408/409/429/5xx/529 with exponential backoff + jitter, honoring `Retry-After`; 4xx are not retried;
- every attempt logged in `integration_logs` (endpoint **without query string**, status, duration, error type, correlation id) and in `storage/logs/integrations-*.log`;
- `SensitiveDataMasker` redacts keys/tokens/passwords (including configured secret values) from any logged text;
- typed exceptions: `IntegrationNotConfiguredException`, `IntegrationDisabledException`, `UsageLimitExceededException`, `RateLimitedException`, `ProviderResponseException`
  (non-retryable ones fail jobs immediately; retryable ones use the job retries).

| Provider | Env variables | Notes |
|---|---|---|
| Google Places API (New) | `GOOGLE_PLACES_API_KEY` (+ `GOOGLE_PLACES_ENABLED`, `_LANGUAGE`, `_REGION`, `_TIMEOUT`, `_RATE_LIMIT_PER_MINUTE`, `_MONTHLY_REQUEST_LIMIT`, `_RETENTION_DAYS`) | Text Search / Nearby Search / Place Details with **field masks** (`config/google_places.php`). Max 20 per page, 60 per query. |
| Google PageSpeed Insights v5 | `PAGESPEED_API_KEY` (+ `PAGESPEED_ENABLED`, `_TIMEOUT`, `_RATE_LIMIT_PER_MINUTE`, `_LOCALE`) | Repeated `category=` parameters; mobile and desktop are separate jobs. |
| Anthropic Claude (Messages API) | `ANTHROPIC_API_KEY`, `ANTHROPIC_MODEL` (default `claude-opus-5-5`), `ANTHROPIC_MAX_TOKENS`, `ANTHROPIC_EFFORT`, `ANTHROPIC_TIMEOUT`, `ANTHROPIC_RATE_LIMIT_PER_MINUTE`, `ANTHROPIC_REFUSAL_FALLBACK` | `anthropic-version: 2026-10-21`, Structured Outputs. See `AI_ANALYSIS.md`. |
| Google Web Risk (optional) | `GOOGLE_WEB_RISK_API_KEY`, `GOOGLE_WEB_RISK_ENABLED` | `uris:search` for the reputation analyzer. Commercial use allowed (unlike the Safe Browsing Lookup API). Without key → `not_configured`. Review pricing/limits before enabling. |
| DNS-over-HTTPS (optional) | `DNS_OVER_HTTPS_ENABLED` (default `false`), `DNS_OVER_HTTPS_ENDPOINT` | Only for DNSSEC (DS record + AD flag). Sends analyzed domains to the resolver operator: review its privacy policy. |
| SMTP (Laravel Mail) | `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` (`tls`/`ssl`), `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | "Test connection" opens an authenticated SMTP session without sending. With `MAIL_MAILER=log` emails are written to the log. |

After editing `.env`: `php artisan config:clear`. The `/integrations` page shows enabled/configured state, which variables are set (never values),
last success/error, 24 h counters, monthly usage and estimated AI cost.

## Google Places data policy

`GooglePlacesAdapter::persistencePolicy()`:
- `place_id` may be stored indefinitely (`companies.google_place_id`);
- other Places content is cached for `GOOGLE_PLACES_RETENTION_DAYS` (default 30): `company_sources.expires_at`;
- only a minimal snapshot is kept (`displayName, formattedAddress, primaryType, businessStatus, googleMapsUri`);
- `leads:enforce-source-retention` (daily 03:15) removes expired snapshots and provider-only cached fields (rating, ratings count);
  `discovery:purge-expired-candidates` (daily 03:30) removes unresolved duplicate candidates;
- attribution ("Data © Google — Google Places API") is shown in the UI, in sources and in reports.
Review the current Google Maps Platform terms for your use case; the retention days are configurable.

## Adding a discovery provider (e.g. OpenStreetMap, TomTom, PagineGialle)

1. Create `app/Modules/Discovery/Infrastructure/Providers/OpenStreetMapAdapter.php` implementing
   `DiscoveryProviderInterface` and `HasPersistencePolicy` (map results to `Leads\Domain\DTOs\CompanyData`).
2. If it needs HTTP, add a client in `Integrations/Infrastructure/<Provider>` that uses `IntegrationHttpClient` and add its config file + `.env` variables.
3. Register it in `config/discovery.php` → `providers`.
4. Add tests with `Http::fake()`.
The Discovery service, runner, duplicate detection, persistence and UI do not change. The provider appears in the search modal policy box and in *Provider Benchmark*.

## Adding an LLM provider

Implement `Integrations\Domain\Contracts\StructuredGeneratorInterface` and change the binding in `IntegrationsServiceProvider`.
AI definitions, evidence, validation and persistence are provider-agnostic.
