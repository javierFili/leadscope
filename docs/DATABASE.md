# Database

MySQL 8 (utf8mb4). Every table is created by migrations inside the modules (plus Laravel's `cache`, `jobs`, `job_batches`, `failed_jobs`
in `database/migrations`). `php artisan migrate:fresh --seed` rebuilds everything from scratch.

Public identifiers are UUIDs (`uuid` columns, used in URLs/API); numeric ids stay internal.
Cross-module references that would create a dependency in the wrong direction are stored as *logical* references (indexed column, no FK) and documented in the migration.

| Module | Tables |
|---|---|
| Users | `users` (role, is_active, last_login_at), `password_reset_tokens`, `sessions` |
| Core | `activity_logs` (module, action, level, company_id, correlation_id), `audit_logs` (old/new values, ip), `tracked_processes` (progress_current / progress_total nullable) |
| Settings | `settings` (group, key, JSON value) |
| Integrations | `integration_logs` (one row per HTTP attempt, endpoint without query string), `provider_usage_logs` (requests, tokens, SKU, unit and estimated cost, company / AI analysis / tier), `provider_prices` (price per SKU, `effective_from`, free units, source URL), `provider_budgets` (monthly limit per provider or `global`, alert %) |
| Leads | `companies`, `company_sources` (provenance + expires_at/purged_at), `company_contacts` (source, source_reference, verified_at), `company_notes`, `company_status_history`, `company_favorites` |
| Discovery | `discovery_runs`, `discovery_queries` (request bodies without credentials), `discovery_results` (match classification, candidate kept only until provider expiry, name/address removed after the Places retention period → `data_purged_at`), `discovery_cities` |
| WebsiteAnalysis | `website_analyses`, `website_analysis_runs` (per strategy, the analysis history), `website_metrics` (key + source field/lab), `website_audits`, `website_findings` (source rules/ai) |
| AIAnalysis | `ai_prompt_versions` (prompt, schema, checksum), `ai_analyses` (provider, tier, model, prompt version, schema version, input reference + hash, tokens, estimated cost, duration, errors), `ai_analysis_results` (validated JSON, discarded items) |
| Scoring | `score_profiles`, `score_rules`, `score_results` (score, coverage, reasons, profile version), `score_factors` |
| Reports | `reports`, `report_versions` (data snapshot, file path, checksum) |
| Assessments (engine for Security + Technical) | `assessments` (type, status, score, coverage, confidence, score_profile_version, scoring_version, score_breakdown, summary, expires_at, trigger), `assessment_analyzer_runs` (analyzer, version, status, size-limited observations, duration), `assessment_findings` (code, category, status, severity, confidence, templates + params, evidence ≤ 4 KB, affected, reference, fingerprint for diffs) |
| CommercialOpportunity | `commercial_services` (editable catalog, commercial value, relevant categories), `opportunity_signal_definitions` (rule JSON DSL, need, priority, base confidence), `opportunity_signal_service` (pivot), `opportunity_analyses` (score, classification, breakdown, inputs, input_hash, profile/scoring version, is_latest), `opportunity_signals` (evidence refs), `opportunity_services` |

New tables cascade on company deletion (like the existing analysis tables); catalog references from historical signals/services use
`nullOnDelete` so history survives catalog edits. Unique keys prevent duplicates (`assessment_id + fingerprint`,
`opportunity_analysis_id + code`). See `docs/architecture-extensions.md`.
| Crm | `deals` (stage, owner, amounts per currency, lost reason, real amount won, suggested stage), `deal_stage_history`, `crm_activities`, `meetings`, `proposals` (versions), `communications` (one per sent email, logical refs) |
| CompanyIntelligence | `company_facts` (key, value, type, confidence, source, reference, evidence, observed/expires, current, subject) |
| Leads (2.0) | `company_locations` (branches, place id unique, expiry), `company_groups`, `company_people` (origin, source, obtained/expires, restriction); companies + sector_code, size_band, size_confidence, locations_count, tax_id(+type/source), group_id, lead_score, lead_category; company_contacts + person, origin, verification status/method, obtained/expires, country, subject type |
| Discovery (2.0) | `sectors` (code, parent, names, Google types, search terms, ICP fit) |
| Scoring (2.0) | score_results + model_version, input_hash, is_latest, missing, confidence; score_factors + evidence, confidence, missing_reason |
| Compliance | `contactability_rules` (country × channel × recipient type × source → rule, requirements, legal reference, status draft/reviewed/retired, version, reviewer), `consent_records`, `legal_reviews`, `suppression_entries` (+ channel, phone, address hash, profile URL hash), `opt_out_records` |
| Outreach | `email_templates`, `email_template_versions`, `email_drafts`, `email_draft_versions`, `email_attachments`, `email_approvals`, `email_deliveries` (unique idempotency_key), `email_delivery_events` |
| Laravel | `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks`, `migrations` |

Deviations from the suggested schema (and why):
- `website_analysis_history` → `website_analysis_runs`: each row *is* one historical execution per strategy.
- `discovery_provider_logs` and `ai_usage_logs` are not separate tables: provider requests/tokens are recorded once in `integration_logs` / `provider_usage_logs`
  (linked by correlation id), and AI token counts are also kept on `ai_analyses`. This avoids duplicated data.
- `company_social_links` / `roles` tables are not created: no provider supplies social links today, and roles are a fixed enum with a permission map in `config/permissions.php`.

Main indexes: company status/date, city/area, coordinates, normalized name, domain, normalized phone, place id (unique), scores; foreign keys everywhere except the documented logical references.

Testing uses the separate database **`leads_intelligence_testing`** (`phpunit.xml` forces it, and `tests/TestCase.php` refuses to run against any database whose name does not end in `_testing`).
