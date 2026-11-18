# Architecture

Business Leads Intelligence is a **modular monolith**: one Laravel 13 application whose
business code lives in independent modules under `app/Modules/<Module>`.

```
Browser (Vue 3 + Inertia + Bootstrap 5.3)
   │  Inertia page visits (server-rendered props)      │  JSON calls (axios, session auth + CSRF)
   ▼                                                    ▼
Laravel routes (each module registers web.php / api.php under /api/v1)
   │
Controllers (thin) → Application services / actions → Domain models, DTOs, enums
   │                                     │
   │                                     ├─ Integrations module → external APIs (HTTP client with retries, logs)
   │                                     └─ Events → listeners in other modules
   ▼
Jobs on the database queue (discovery · analysis · ai · reports · emails) → MySQL
```

## Principles applied

- **Controllers contain no business logic and never call providers.** They validate (FormRequests), authorize (Gates/Policies) and delegate to services.
- **External providers are only reached through the Integrations module** (`IntegrationHttpClient`), which adds timeouts, local rate limiting, retries with backoff, sanitized logs (`integration_logs`) and usage accounting (`provider_usage_logs`).
- **Long work never runs inside HTTP requests**: discovery, PageSpeed, Claude, PDF generation and email delivery are queued jobs. Jobs are pushed only after the surrounding transaction commits (`after_commit = true`).
- **Deterministic core, AI at the edge**: scores are computed by code (`Scoring`). Claude only interprets evidence, through JSON Schema-constrained outputs that are validated again in Laravel.
- **Human-in-the-loop and compliance by design**: emails require human approval; opt-outs and the suppression list always block, and a documented legal basis is required only when *Settings › Email › Require a documented legal basis* is enabled (off by default). Eligibility is re-checked right before sending.
- **Observability**: every request gets a correlation id (`X-Correlation-Id`). It is propagated to jobs, `activity_logs`, `integration_logs`, `tracked_processes` and log context.

## Module registration

`bootstrap/providers.php` registers a single `ModuleRegistryServiceProvider`, which registers every provider listed in
`config/modules.php`. Each module provider extends `App\Modules\Core\Providers\ModuleServiceProvider`, which discovers by convention:

| Convention | Effect |
|---|---|
| `Database/Migrations` | loaded with `loadMigrationsFrom()` |
| `Presentation/Routes/web.php` | loaded in the `web` middleware group |
| `Presentation/Routes/api.php` | loaded under `/api/v1`, middleware `web, auth, throttle:api-v1`, route names prefixed `api.` |
| `Presentation/Views` | Blade namespace `<module-slug>::` (e.g. `reports::pdf.report`) |
| `$policies` property | `Gate::policy()` registrations |

Adding a module = create the folder + provider and add one line to `config/modules.php`.

Factories follow `App\Modules\X\Domain\Models\Y` → `App\Modules\X\Database\Factories\YFactory` (resolver in `CoreServiceProvider`).

## Folder layout of a module

```
app/Modules/Discovery/
├── Domain/          Contracts, DTOs, Enums, Models, Exceptions
├── Application/     Services (use cases)
├── Infrastructure/  Provider adapters
├── Jobs/  Events/  Listeners/  Console/  Policies/
├── Database/        Migrations, Factories, Seeders
├── Presentation/    Http (Controllers, Requests, Resources), Routes, Views
├── Providers/       DiscoveryServiceProvider
└── Tests/           Unit, Feature
```

Folders are only created when a module needs them.

## Frontend

- `resources/js/app.js`: Inertia app, pages lazy-loaded from `resources/js/Pages/**`, default layout `Layouts/AppLayout.vue`.
- `resources/scss`: Bootstrap 5.3 themed with the design tokens of the original prototype (`prototype/`), plus ported layout/components/view styles.
- Pages call `/api/v1` through `utils/http.js` (axios, XSRF cookie) for lists, actions and polling of background work.
- Icons: `lucide-vue-next`. Charts: `chart.js`. No other CSS framework.

## Security summary

CSRF (web + XSRF header for axios), server-side validation, Gates/Policies on every endpoint, login rate limiting, security headers,
SSRF protection for user/provider URLs (see `WEBSITE_ANALYSIS` in `MODULES.md`), HTML sanitization (`symfony/html-sanitizer`)
for emails/templates/signature, secrets only in `.env` (never stored, logged or sent to the browser), encrypted sessions,
protected PDF downloads (private disk + authorization), audit log for sensitive changes.
