# AI Analysis (DeepSeek / Anthropic Claude)

Since LeadScope 2.0 the provider is chosen in Settings › AI (`deepseek` by default, or `anthropic`) through `LlmGateway`, and every analysis
runs at a **tier** stored in `ai_analyses.tier`: `basic` (cheap model), `standard` (default) or `deep` (only on explicit request); see
`config/llm.php` and `INTEGRATIONS.md` › *LLM providers and tiers*. Before each call `BudgetGuard` checks the monthly budget with a worst-case
estimate; when exhausted the analysis fails with a clear message and **no API call is made**. Token cost is recorded per SKU and summed in
`ai_analyses.estimated_cost_usd`. The sections below describe the Claude client; DeepSeek uses JSON mode with the schema in the system prompt
and the same local validation.

## Principles
Claude never controls application logic, never computes scores and never invents data. The application sends **verified evidence** and receives
**structured JSON** that is validated twice (by the API through Structured Outputs and by Laravel), then semantically checked against the evidence.

## Client (`app/Modules/Integrations/Infrastructure/Anthropic`)
| Class | Responsibility |
|---|---|
| `ClaudeClient` | implements `StructuredGeneratorInterface`; model/effort/max tokens from Settings; records token usage and estimated cost |
| `ClaudeRequestBuilder` | `POST /v1/messages`, headers `x-api-key`, `anthropic-version: 2026-10-21`; body with `output_config.format = {type: json_schema, schema}` and `output_config.effort`; no sampling parameters (rejected by this API version); optional server-side refusal fallback (`anthropic-beta: server-side-fallback-2026-07-01`, `fallbacks: "default"`, disable with `ANTHROPIC_REFUSAL_FALLBACK=false`) |
| `ClaudeSchemaValidator` | `forApi()` strips constraints unsupported by Structured Outputs (min/max, lengths, item counts) and closes objects (`additionalProperties: false`); `validate()` enforces the full schema locally |
| `ClaudeResponseParser` | handles `stop_reason` (`refusal`, `max_tokens` → errors), extracts text blocks, decodes JSON, usage and fallback information |
| `ClaudeExceptionHandler` | maps 400/401/403/404/413/429/5xx/529 to actionable messages without secrets; keeps rate-limit type for job release |

Default model: `claude-opus-5-5` (change with `ANTHROPIC_MODEL` or Settings › AI). Thinking is always on in current models and consumes output tokens,
hence `ANTHROPIC_MAX_TOKENS=16000` and `ANTHROPIC_EFFORT=medium` by default.

## Analysis types (`app/Modules/AIAnalysis/Application/Definitions`)
| Type | Output | Semantic validation |
|---|---|---|
| `website_findings` | findings with title, category, severity, description, evidence, recommendation, confidence, `source_metric` | items whose `source_metric` is not an allowed evidence id are **discarded** (stored in `discarded_items`), valid ones are saved to `website_findings` (source `ai`) |
| `business_opportunities` | opportunities (type, rationale, `supporting_evidence[]`, benefit, priority, confidence) + `not_recommended` | opportunities without valid evidence are discarded |
| `executive_summary` | summary, main problems, strengths, opportunities, recommendations, confidence, unavailable information | problems/strengths/opportunities need `evidence_ref` |
| `email_generation` | subject, site_overview, gdpr_issues, other_issues, findings (with `evidence_ref`), warnings (the rest of the email is fixed text) | invented email addresses → analysis **fails**; actions: generate, regenerate, improve_tone, shorter, personalize_findings, correct_language, change_approach (consultative / value / direct). **Two passes** for generate / regenerate / change_approach: (1) draft covering website, passive security signals, online presence and only the sender's services (`ai.agency_services`) that answer an observed need; (2) an AI *marketing specialist* rewrites it (same schema, same evidence, same validation; first draft kept in `result.first_draft`; if pass 2 fails or invents contact data, the first draft is used with a warning). Toggle: Settings › AI › `email_marketing_review` (default on, ~2× tokens). Tokens/duration stored are the sum of both passes. |
| `commercial_report` | narrative sections for the Business Opportunity Report | key findings need `evidence_ref` |

Prompt `email_generation` **4.0.0** (2026-12-01): Spanish by default, fixed texts without unmeasured claims, services chosen only for an observed need,
no AI chatbot by default, source notice as a fixed block (see `EMAIL_WORKFLOW.md`).

Output language: Spanish by default (`Settings › AI › output language`, per-email language for drafts).

## Evidence and prompt injection
`EvidencePackageBuilder` assembles company facts, Lighthouse scores, lab and field metrics, key audit results, failing audits, homepage signals
and rule-based findings, plus the list of **allowed reference ids** and of **unavailable data**. Website-provided text (title, meta description) and
user-written drafts are placed inside `<untrusted_website_content>` / `<current_draft>` blocks with `<`/`>` neutralized, and the system prompt instructs
to treat them as data only. Raw HTML is never sent.

## Versioning and persistence
Each definition has a prompt `version()` and `schemaVersion()`. `DefinitionRegistry::register()` stores prompt + schema + checksum in `ai_prompt_versions`
and **refuses** a changed prompt without a version bump. `ai_analyses` stores type, provider, model, prompt version, schema version, input reference (record ids),
input hash, tokens, stop reason, fallback flag, duration, attempts and errors; the validated result is in `ai_analysis_results`.
`php artisan ai:sync-prompts` registers current versions (also run by the seeder).

## Flow
`WebsiteAnalysisCompleted` → (only if `Settings › AI › auto run` is on — **off by default** since LeadScope 2.0 for cost control — and the provider is configured) three independent `RunAiAnalysisJob`s
(findings, opportunities, executive summary) on the `ai` queue → `AiAnalysisCompleted` → Scoring recomputes the Opportunity Score.
Manual triggers: lead profile (*AI Analysis*), composer assistant, `POST /api/v1/companies/{uuid}/ai-analyses`.
