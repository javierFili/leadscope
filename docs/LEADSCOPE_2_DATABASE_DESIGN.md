# LeadScope 2.0 — Diseño de base de datos

> Fecha: 2026-11-30 · Estado: **diseño, pendiente de aprobación** · MySQL 8, utf8mb4.
> Reglas: migraciones **solo aditivas** dentro del módulo dueño (`app/Modules/<M>/Database/Migrations`); columnas nuevas `nullable` o con default;
> ninguna columna/tabla existente se elimina ni se renombra; ningún dato histórico se borra; backfills idempotentes por comando artisan, no dentro
> de la migración. UUID públicos (`uuid`) + ids numéricos internos, como hoy. Referencias entre módulos en sentido "prohibido" como **referencia lógica**
> (columna indexada sin FK), documentada en la migración (convención existente, `docs/DATABASE.md`).

## 1. Estado actual relevante (verificado en migraciones)

| Tabla | Columnas relevantes para 2.0 |
|---|---|
| `companies` | name, normalized_name, business_category (60), description, website, website_domain, phone, phone_normalized, email, dirección (formatted_address, street, city, area, region, postal_code, country CHAR(2)), latitude/longitude, google_place_id (único), business_status, rating, ratings_count, commercial_status (20), website_score, opportunity_score, assigned_to, created_by, last_enriched_at, last_analyzed_at, vat_number (+ vat_source…), last_email_sent_at, soft deletes |
| `company_sources` | provider, source_type, external_id, fields_provided JSON, payload JSON, attribution, discovery_run_id (lógica), fetched_at, expires_at, purged_at |
| `company_contacts` | type (email/phone/website/contact_form), value, normalized_value, label, source, source_reference, is_primary, verified_at, verified_by; único (company_id, type, normalized_value) |
| `score_profiles` / `score_rules` | type (20) único, version; factor, weight |
| `score_results` / `score_factors` | company_id, score_profile_id, profile_version, type, score, coverage, website_analysis_id, reasons JSON, calculated_at / factor, label, value, weight, contribution, available, detail (500) |
| `opportunity_analyses` (+ signals, services) | score, classification, breakdown, inputs, input_hash, is_latest, profile/scoring version |
| `ai_prompt_versions`, `ai_analyses`, `ai_analysis_results` | type (40), version, schema; tokens, model, language (default `it`), input_hash, correlation_id |
| `provider_usage_logs` | provider, operation, unit, quantity, estimated_cost_usd, model, integration_log_id, correlation_id |
| `email_drafts`, `email_draft_versions`, `email_approvals`, `email_deliveries`, `email_delivery_events` | flujo de email completo; `email_drafts.language` default `it` |
| `consent_records`, `legal_reviews`, `suppression_entries`, `opt_out_records` | email/dominio, canal (solo `email` en config) |
| `discovery_runs`, `discovery_queries`, `discovery_results` | `discovery_results.name/address` persisten tras la caducidad del candidato |
| `discovery_cities` | country, geoname_id, name, region, lat/lng, population (IT 11 917, ES 7 425, BO 183 filas) |

## 2. Cambios por módulo

Leyenda: **[N]** tabla nueva · **[A]** columnas añadidas a tabla existente · Fase en la que se crea.

### 2.1 Integrations — costes (Fase 0)

**[N] `provider_prices`** — precio unitario versionado (no se sobrescribe; cada cambio = fila nueva).

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| provider | varchar(40) | `google_places`, `anthropic`, `pagespeed`… |
| sku | varchar(80) | `text_search_enterprise`, `place_details_essentials`, `claude-haiku-5-5:input_tokens`… |
| unit | varchar(30) | `request`, `input_tokens`, `output_tokens`, `cache_read_tokens` |
| unit_cost_usd | decimal(14,8) | precio por unidad (p. ej. 0,035 por petición; 0,0000001 por token) |
| free_units_per_month | int unsigned null | cupo gratuito del proveedor |
| effective_from | date | |
| source_url | varchar(500) | página oficial |
| verified_at | date | fecha de comprobación |
| notes | varchar(500) null | |
| created_by | FK users null | |
| índices | (provider, sku, effective_from) único | |

**[N] `provider_budgets`**

| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| scope | varchar(40) | `global` o nombre de proveedor |
| monthly_limit_usd | decimal(10,2) | |
| alert_threshold_pct | tinyint | p. ej. 70 |
| on_exceed | varchar(20) | `block` / `degrade` |
| active | bool | |
| updated_by | FK users null | auditado con `AuditLogger` |
| único | (scope) | |

**[A] `provider_usage_logs`**: `sku` varchar(80) null, `unit_cost_usd` decimal(14,8) null, `company_id` bigint null (lógica, índice), `ai_analysis_id`
bigint null (lógica), `tier` varchar(10) null. Índice (provider, created_at), (company_id, created_at).
Backfill: no necesario (filas antiguas quedan con `sku` null y se agrupan como "sin SKU").

### 2.2 Settings / Discovery — taxonomía y geografía (Fase 0–2)

**[N] `sectors`** (módulo `Discovery`, Fase 2; Fase 0 solo config)

| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| code | varchar(60) único | `distribution`, `distribution.wholesale`… |
| parent_id | FK sectors null | subsector |
| name_es, name_en | varchar(120) | (UI en es/en/it vía traducciones) |
| google_types | JSON | tipos de Places que mapean (p. ej. `["wholesaler","warehouse_store"]`) |
| search_terms | JSON | por país/idioma: `{"es":["distribuidora","importadora"]}` |
| ciiu_codes | JSON null | CIIU Rev.4 para registros oficiales |
| icp_fit | tinyint | valor de encaje 0–100 (entrada del Lead Score; editable) |
| active | bool | |
| sort | smallint | |

**[A] `discovery_cities`**: sin cambios de esquema; se añaden filas LatAm (GeoNames, CC BY 4.0). `region` = departamento/estado.

**[A] `discovery_results`**: sin cambio de esquema; la purga programada vacía `name`/`address` de resultados de Places con candidato caducado
(ver plan de migración — sujeto a decisión).

### 2.3 Leads — expediente, personas, ubicaciones (Fases 0–3)

**[A] `companies`** (Fase 2): columnas **denormalizadas** desde `company_facts` vigentes, solo para filtrar/ordenar:

| Columna | Tipo | Índice |
|---|---|---|
| sector_code | varchar(60) null | sí |
| size_band | varchar(20) null | `micro/small/small_signals/medium/large/corporate` | sí |
| size_confidence | decimal(3,2) null | |
| locations_count | smallint unsigned null | sí |
| tax_id | varchar(40) null | (country, tax_id) |
| tax_id_type | varchar(10) null | `NIT`, `RUC`, `RUT`, `CUIT`, `CNPJ`, `RFC`, `NIF`, `PIVA` |
| group_id | bigint null FK `company_groups` | sí |
| lead_score | tinyint unsigned null | sí |
| lead_category | varchar(20) null | sí |

`vat_number` existente se mantiene; backfill: `tax_id = vat_number`, `tax_id_type = 'PIVA'` donde exista.

**[N] `company_groups`** (Fase 2): id, uuid, name, normalized_name, website_domain null, tax_id null, country null, notes, created_by, timestamps.
Agrupa empresas del mismo grupo/marca (regla: mismo dominio corporativo o mismo ID fiscal, o confirmación humana).

**[N] `company_locations`** (Fase 2): id, company_id FK cascade, label, address fields, city, region, country, latitude/longitude null,
`google_place_id` null **único**, `source`, `source_reference`, `fetched_at`, `expires_at` null (coordenadas de Places ≤ 30 días), is_headquarters bool, timestamps.
Uso: sucursales de una misma empresa (varios `place_id` con mismo dominio) en vez de N empresas.

**[N] `company_people`** (Fase 3)

| Columna | Tipo | Notas |
|---|---|---|
| id, uuid | | |
| company_id | FK cascade | |
| first_name, last_name | varchar(80) null | |
| full_name | varchar(160) | |
| job_title | varchar(160) null | tal como se publica |
| role_code | varchar(40) null | `ceo, general_manager, cto, operations_manager, sales_manager, it_manager, technology_lead, owner, founder, finance_manager, other` |
| department | varchar(60) null | |
| seniority | varchar(20) null | `owner/c_level/director/manager/staff` |
| profile_url | varchar(500) null | perfil profesional público introducido por humano o publicado por la empresa |
| origin | varchar(30) | `published_official`, `provider_authorized`, `manual`, `inbound`, `inferred` |
| source | varchar(40) | `website`, `registry`, `hunter`, `linkedin_manual`… |
| source_reference | varchar(500) null | URL exacta |
| obtained_at | timestamp | |
| expires_at | timestamp null | retención |
| verified_at | timestamp null | |
| contact_restriction | varchar(30) null | `none`, `do_not_contact`, `opted_out`, `pending_review` |
| created_by | FK users null | |
| timestamps, softDeletes | | |
| índices | (company_id, role_code), (full_name) | |

**[A] `company_contacts`** (Fase 3):

| Columna | Tipo | Notas |
|---|---|---|
| company_person_id | FK company_people null, nullOnDelete | canal de una persona |
| origin | varchar(30) null | igual que arriba |
| verification_status | varchar(20) null | `verified`, `accept_all`, `unknown`, `invalid`, `unverified` |
| verification_method | varchar(40) null | `provider:<name>`, `reply_received`, `manual` |
| obtained_at | timestamp null | |
| expires_at | timestamp null | |
| country_code | char(2) null | país del destinatario (matriz de compliance) |
| subject_type | varchar(30) null | `generic_corporate`, `role_based`, `named_professional`, `personal` |

Backfill idempotente: `origin='published_official'` si `source='website'`; `origin='manual'` si `source='manual'`; `verification_status='verified'` si
`verified_at` no es null, si no `unverified`; `obtained_at=created_at`; `subject_type='generic_corporate'` para direcciones `info@/contacto@/ventas@…`, `null` en el resto
(se revisa). Restricción de dominio de aplicación: **un contacto con `origin='inferred'` nunca puede tener `verification_status='verified'` sin `verification_method`**
(validado en servicio + test).

### 2.4 CompanyIntelligence — hechos con evidencia (Fase 2) — módulo nuevo

**[N] `company_facts`**

| Columna | Tipo | Notas |
|---|---|---|
| id | PK | |
| company_id | FK cascade | |
| key | varchar(60) | `sector`, `business_model`, `size_band`, `employees_range`, `locations_count`, `technology`, `uses_ecommerce`, `has_customer_portal`, `einvoicing_obligation`, `hiring_signal`, `expansion_signal`, `process_signal`… (catálogo en config) |
| value | JSON | valor tipado (`{"band":"medium"}`, `{"name":"WordPress","version":"6.1"}`) |
| fact_type | varchar(12) | `fact`, `inference`, `unknown` |
| confidence | decimal(3,2) | 0–1 |
| source_type | varchar(30) | `website`, `assessment`, `places`, `registry`, `provider`, `news`, `job_board`, `manual`, `ai` |
| source_reference | varchar(500) null | URL o id de evaluación/hallazgo |
| evidence | JSON | extracto acotado (≤ 4 KB, como `assessment_findings.evidence`) + `evidence_refs` |
| observed_at | timestamp | fecha del dato en la fuente |
| expires_at | timestamp null | |
| is_current | bool | un vigente por (company_id, key, source_type, subject) |
| subject | varchar(120) null | discrimina hechos múltiples (p. ej. tecnología "WordPress") |
| produced_by | varchar(60) | clase/analizador/agente + versión |
| ai_analysis_id | bigint null (lógica) | si lo propuso la IA (siempre `inference`) |
| created_by | FK users null | |
| timestamps | | |
| índices | (company_id, key, is_current), (key, is_current), (expires_at) | |

Reglas: la IA solo puede crear `fact_type='inference'`; `fact` requiere fuente verificable (web, evaluación, registro, proveedor, humano);
`unknown` registra explícitamente lo no encontrado (para que la UI y la IA no lo inventen).

### 2.5 Scoring / CommercialOpportunity — Lead Score (Fase 2)

**[A] `score_results`**: `model_version` varchar(20) null, `input_hash` char(64) null, `is_latest` bool default false (backfill: true para el último por
company+type), `missing` JSON null, `confidence` decimal(3,2) null. Índice (company_id, type, is_latest).
**[A] `score_factors`**: `evidence` JSON null, `confidence` decimal(3,2) null, `missing_reason` varchar(255) null.
**[I] `score_profiles`**: fila nueva `type='lead'` creada por `ScoreProfileRepository::get('lead')` desde `config/scoring.php → profiles.lead`
(mecanismo existente). Pesos iniciales: capacidad 20, encaje 25, necesidad 20, momento 15, accesibilidad 10, calidad 10.
**[A] `commercial_services`** / **`opportunity_signal_definitions`**: sin cambio de esquema; catálogo nuevo vía `opportunities:sync-catalog` (solo inserta).
**[A] `opportunity_signals`**: `evidence_type` varchar(12) null (`observed/declared/provider/inferred`).

### 2.6 AIAnalysis — agentes y niveles (Fase 4; parte en Fase 0)

**[A] `ai_analyses`**: `tier` varchar(10) null (`basic/standard/deep`), `estimated_cost_usd` decimal(10,6) null (denormalizado al terminar desde
`provider_usage_logs`), `deal_id` bigint null (lógica), `company_person_id` bigint null (lógica). Default de `language` se cambia **en código** (no en la columna) a `es`.
**[A] `ai_prompt_versions`**: sin cambios (los agentes A1–A10 son tipos nuevos).

### 2.7 Crm — módulo nuevo (Fase 1)

```mermaid
erDiagram
  companies ||--o{ deals : ""
  deals ||--o{ deal_stage_history : ""
  deals ||--o{ crm_activities : ""
  deals ||--o{ meetings : ""
  deals ||--o{ proposals : ""
  deals ||--o{ communications : ""
  company_people ||--o{ deals : "contacto principal"
  email_deliveries ||--o| communications : "lógica"
  outreach_messages ||--o| communications : "lógica"
```

**[N] `deals`**: id, uuid, company_id FK, company_person_id null (lógica hasta Fase 3), owner_id FK users, title, stage varchar(30) index,
service_codes JSON null, estimated_amount decimal(14,2) null, currency char(3) default `USD`, probability tinyint null (solo si se configura),
expected_close_date date null, next_activity_at timestamp null index, source varchar(40) null (`discovery`, `referral`, `event`, `tender`, `inbound`…),
lost_reason varchar(40) null, lost_notes text null, won_amount decimal(14,2) null, won_at/lost_at timestamp null, closed_at, timestamps, softDeletes.
Índices (stage, owner_id), (company_id, stage).

**[N] `deal_stage_history`**: deal_id FK cascade, from_stage, to_stage, reason varchar(500) null, user_id null, automatic bool, triggered_by varchar(60) null
(evento), created_at.

**[N] `crm_activities`**: id, uuid, deal_id FK null, company_id FK, company_person_id null, user_id, type varchar(20) (`call, email, linkedin, whatsapp, meeting,
note, task, proposal`), direction (`outbound/inbound/internal`), subject, body text null, due_at null, done_at null, outcome varchar(40) null, related_type/related_id
(lógico: email_delivery, outreach_message, meeting, proposal), timestamps. Índices (company_id, created_at), (user_id, due_at, done_at).

**[N] `meetings`**: deal_id FK, company_id, scheduled_at, duration_min, channel (`in_person/video/phone`), location/url, attendees JSON, agenda text, notes text,
outcome, prep_ai_analysis_id null (lógica), created_by, timestamps.

**[N] `proposals`**: id, uuid, deal_id FK, version int, title, status (`draft/in_review/sent/accepted/rejected`), amount decimal(14,2) null, currency,
body_html (sanitizado), report_version_id null (PDF), ai_analysis_id null, approved_by/approved_at null, sent_at null, timestamps.

**[N] `communications`**: registro unificado de **contactos realizados** (para trazabilidad y métricas): deal_id null, company_id, company_person_id null,
channel (`email/linkedin/phone/whatsapp/in_person`), direction, occurred_at, summary, `email_delivery_id` null (lógica), `outreach_message_id` null (lógica),
`approval_reference` varchar(80) (aprobación que lo autorizó), recorded_by, created_at. Índice (company_id, occurred_at), (channel, occurred_at).

**Approvals**: no se crea tabla genérica nueva para email (se reutiliza `email_approvals`). Para mensajes no-email ver 2.8.

### 2.8 Outreach — mensajes no-email (Fase 4)

**[N] `outreach_messages`**: id, uuid, company_id, company_person_id null, deal_id null (lógica), channel (`linkedin_connection`, `linkedin_message`, `phone_script`,
`whatsapp`), language, body text, status (mismos valores que `EmailStatus` hasta `approved`, + `executed`, `cancelled`), current_version, approved_by/at/version,
executed_by/at, last_eligibility JSON, created_by/updated_by, timestamps.
**[N] `outreach_message_versions`** y **[N] `outreach_message_approvals`**: mismas columnas que sus equivalentes de email.
`email_drafts.language` default de columna se mantiene; el default efectivo pasa a `es` por Settings.

### 2.9 Compliance — matriz y supresión multicanal (Fase 0)

**[N] `contactability_rules`**

| Columna | Tipo | Notas |
|---|---|---|
| id, uuid | | |
| country_code | char(2) | `*` no permitido: cada país explícito |
| channel | varchar(30) | `email`, `phone`, `whatsapp`, `linkedin_manual`, `sms` |
| recipient_type | varchar(30) | `generic_corporate`, `role_based`, `named_professional`, `personal`, `any` |
| source_type | varchar(30) | `published_official`, `provider_authorized`, `manual`, `inbound`, `inferred`, `any` |
| rule | varchar(20) | `allowed_optout`, `legitimate_interest`, `consent_required`, `review_required`, `blocked` |
| requirements | JSON | `{"source_notice":true,"subject_prefix":"PUBLICIDAD","unsubscribe":true,"business_hours":"Mo-Fr 07-19","max_per_week":1}` |
| platform_restrictions | text null | |
| retention_days | smallint null | |
| legal_reference | varchar(500) | norma citada |
| status | varchar(20) | `draft`, `reviewed`, `retired` — **solo `reviewed` habilita envíos** |
| reviewed_by / reviewed_at | FK users / timestamp null | |
| version | int | |
| único | (country_code, channel, recipient_type, source_type, version) | |

Historial: cada edición crea versión nueva (`status=retired` la anterior) + `AuditLogger`.

**[A] `suppression_entries`**: `channel` varchar(20) null (null = todos), `phone_normalized` varchar(32) null index, `profile_url_hash` char(64) null index,
`value_hash` char(64) null index (SHA-256 normalizado para supresión tras derecho de supresión).
**[A] `consent_records`**, **`opt_out_records`**: `phone_normalized` null, `company_person_id` null (lógica); `channel` ya existe.

### 2.10 Dashboard

Sin tablas propias: lee `deals`, `deal_stage_history`, `communications`, `provider_usage_logs` (+ precios), `score_results`, `company_facts`.
Índices necesarios ya incluidos arriba. Si las consultas agregadas superan ~300 ms con datos reales, se añadirá una tabla de agregados diarios
(`analytics_daily`) rellenada por un job programado — **no se crea por adelantado**.

## 3. Volumen esperado y rendimiento

Supuestos del presupuesto (50–100 USD/mes): ≤ 20 000 empresas nuevas/mes, ≤ 10 hechos vigentes por empresa, ≤ 5 personas por empresa analizada en profundidad,
≤ 1 000 actividades/mes. Todo cabe en MySQL con los índices indicados; no se requiere particionado ni Redis.

## 4. Compatibilidad

- Ninguna columna existente cambia de tipo ni se elimina. `companies.opportunity_score` y `commercial_status` se conservan.
- Todas las FKs nuevas hacia `companies` usan `cascadeOnDelete` como las tablas existentes; las referencias al histórico (`communications` → entregas) son lógicas para que el historial sobreviva.
- `app:reset-lead-data` (`Core/Console/ResetLeadDataCommand.php`) debe ampliarse con las tablas nuevas de datos de leads (no con precios, presupuestos, sectores ni matriz).
- Tests de migración: `migrate:fresh` + `migrate:rollback` en la BD de testing y backfills sobre datos de fábrica (ver `LEADSCOPE_2_TESTING_STRATEGY.md`).
