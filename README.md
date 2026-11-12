# Business Leads Intelligence (LeadScope)

Platform to **discover** businesses (Google Places), **analyze** their websites (Google PageSpeed Insights + homepage checks),
**interpret** results with Anthropic Claude (structured, evidence-bound JSON), **score** opportunities deterministically,
**report** (PDF) and run **compliant outreach** (composer, AI assistant, human review, eligibility, queued SMTP sending).
First target: *Ristoranti* in Rome — sector, country, city, area, radius and limits are configurable.

**Stack:** PHP 8.4 · Laravel 13 · MySQL 8 · database queues · Vue 3 (Composition API) · Inertia · Bootstrap 5.3 · Vite · Chart.js · DomPDF · PHPUnit · Vitest.
No Docker, Redis or Horizon.

**Interface languages:** Español · Italiano · English (user menu → language; default in Settings › General). See [i18n](docs/I18N.md).

## Quick start
```bash
composer install && npm install
cp .env.example .env && php artisan key:generate      # set DB_* and provider keys
php artisan migrate --seed
php artisan users:create-admin you@company.it
npm run build
php artisan serve
php artisan queue:work database --queue=emails,ai,analysis,discovery,reports,default --tries=3 --timeout=180
php artisan schedule:work
```

## Tests
```bash
php artisan test     # MySQL database leads_intelligence_testing, all providers faked
npm test             # Vitest
```

## Documentation
| | |
|---|---|
| [Architecture](docs/ARCHITECTURE.md) | modular monolith, module registry, security |
| [Modules](docs/MODULES.md) | responsibilities, dependencies, events, scoring rules |
| [Database](docs/DATABASE.md) | tables per module |
| [Integrations](docs/INTEGRATIONS.md) | providers, env variables, data policies, adding providers |
| [Queues](docs/QUEUES.md) | queues, workers, retries, idempotency |
| [AI Analysis](docs/AI_ANALYSIS.md) | Claude client, schemas, validation, versioning |
| [Email workflow](docs/EMAIL_WORKFLOW.md) | composer, review, sending |
| [Compliance](docs/COMPLIANCE.md) | GDPR / art. 130 controls |
| [Testing](docs/TESTING.md) | suites and coverage |
| [Interface languages](docs/I18N.md) | es/it/en, shared dictionary, translating stored texts |
| [Security Assessment](docs/security-assessment.md) · [Methodology](docs/security-methodology.md) | passive external security checks (not a pentest), SSRF protection |
| [Technical Assessment](docs/technical-assessment.md) | performance (reuses PageSpeed), SEO, mobile, accessibility, content, technologies, conversion |
| [Commercial Opportunity Analysis](docs/commercial-opportunity-analysis.md) · [Opportunity scoring](docs/opportunity-scoring.md) | signals, service catalog, Business Opportunity Score |
| [Architecture extensions](docs/architecture-extensions.md) · [Testing new modules](docs/testing-new-modules.md) · [Implementation report](docs/implementation-report.md) | how to add analyzers/providers/signals; tests; delivery report |
| [Installation](docs/INSTALLATION.md) · [Development](docs/DEVELOPMENT.md) | setup and conventions |
| [Deployment (ES)](docs/DEPLOYMENT.md) | production server: Ubuntu, Nginx, PHP-FPM, MySQL, Supervisor workers, cron, backups, Claude model choice |

The original UI prototype is preserved in [`prototype/`](prototype/).
