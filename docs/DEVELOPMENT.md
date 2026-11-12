# Development

## Run
```bash
php artisan serve                       # http://127.0.0.1:8000
npm run dev                             # Vite HMR (or npm run build)
php artisan queue:work database --queue=emails,ai,analysis,discovery,reports,default --tries=3 --timeout=180
php artisan schedule:work               # retention purges, hourly failed-email retries
php artisan pail                        # tail logs (optional)
```
Logs: `storage/logs/laravel*.log` and per-context channels `integrations, discovery, analysis, ai, outreach, reports, queue`.
Follow a process across modules with its `correlation_id` (HTTP header `X-Correlation-Id`, jobs, activity/integration logs, tracked processes).

## Conventions
- New feature → inside its module (`app/Modules/<Module>`); controllers stay thin; providers only through `Integrations`.
- Cross-module communication via services/contracts or events; never import a module that depends on yours (see `MODULES.md`).
- Validation with FormRequests or `$request->validate`; authorization with Gates (`config/permissions.php`) or Policies.
- Business rule violations: throw `BusinessRuleException` (rendered as 422 / flash error).
- Long tasks: queued job + `ProcessTracker` + correlation id; record outcomes in the module's tables and `ActivityLogger`.
- Secrets: only `.env` + config files; never in settings, logs, props or JSON.
- User-facing text: English source through `__()` / `$t()` + entries in `lang/es.json` and `lang/it.json`; store templates + params, never translated sentences (see `I18N.md`).
- Code style: `vendor/bin/pint`. Tests: `php artisan test` and `npm test` must pass before committing.

## Adding a module
1. `app/Modules/Foo/Providers/FooServiceProvider.php` extending `ModuleServiceProvider` (`moduleName()` = `Foo`).
2. Add it to `config/modules.php`.
3. Put migrations in `Database/Migrations`, routes in `Presentation/Routes/{web,api}.php`, tests in `Tests/{Unit,Feature}`.
4. Vue pages in `resources/js/Pages/Foo/*.vue`; sidebar entries in `resources/js/Layouts/navigation.js`.

## Useful commands
| Command | Purpose |
|---|---|
| `php artisan users:create-admin email [--name=] [--password=]` | create/promote an administrator |
| `php artisan ai:sync-prompts` | register prompt/schema versions |
| `php artisan leads:enforce-source-retention` | purge expired provider data |
| `php artisan discovery:purge-expired-candidates` | purge unresolved duplicate candidates past retention |
| `php artisan queue:failed` / `queue:retry <uuid>` | inspect / retry failed jobs (also in the UI) |

## Prototype
The original static UI prototype is kept in `prototype/` (open `prototype/index.html`). The Vue/Bootstrap UI reproduces its design tokens,
layout and views with real data.
