# Project guidelines — Business Leads Intelligence

Laravel 13 modular monolith (`app/Modules/*`, registered in `config/modules.php`) + Vue 3/Inertia/Bootstrap 5.3 frontend.
Read `docs/ARCHITECTURE.md` and `docs/MODULES.md` before changing code.

Non-negotiable constraints:
- No Docker, Redis, Horizon or extra infrastructure. Queue = database driver; cache = file.
- No business logic in controllers; external providers only through `app/Modules/Integrations` (`IntegrationHttpClient`).
- Never put secrets in code, settings, logs or frontend props. Never invent data/metrics; missing data stays missing.
- Long work goes to queued jobs (`emails, ai, analysis, discovery, reports`) tracked with `ProcessTracker`.
- Emails: human approval AND Compliance eligibility; eligibility re-checked right before sending. Opt-outs/suppressions always block; the documented legal basis (consent/legal review) is only required when `email.require_legal_basis` is on (Settings › Email, default off — owner decision 2026-11-18).
- Tests run on MySQL `leads_intelligence_testing` with all HTTP faked: `php artisan test` and `npm test` must pass; format PHP with `vendor/bin/pint`.
