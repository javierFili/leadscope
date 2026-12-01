# LeadScope 2.0 — Arquitectura

> Fecha: 2026-11-30 · Commit auditado: `2502e21` (sin cambios de código desde entonces; solo documentación nueva sin commit).
> Estado: **diseño, pendiente de aprobación**. No se ha modificado código.
> Complementa la auditoría previa: [`CURRENT_STATE_AUDIT.md`](CURRENT_STATE_AUDIT.md), [`APP_OVERVIEW_FOR_CHATGPT.md`](APP_OVERVIEW_FOR_CHATGPT.md).
> Documentos hermanos: [DB](LEADSCOPE_2_DATABASE_DESIGN.md) · [Plan](LEADSCOPE_2_IMPLEMENTATION_PLAN.md) · [Costes](LEADSCOPE_2_COST_CONTROL.md) ·
> [Compliance](LEADSCOPE_2_COMPLIANCE.md) · [Agentes IA](LEADSCOPE_2_AI_AGENTS.md) · [Tests](LEADSCOPE_2_TESTING_STRATEGY.md) ·
> [Migración](LEADSCOPE_2_MIGRATION_PLAN.md) · [Progreso](LEADSCOPE_2_PROGRESS.md)

## A. Diagnóstico técnico del repositorio

**Método** (comprobable): lectura de `CLAUDE.md`, `AGENTS.md`, `docs/*`, `app/Modules/*` (17 módulos), `config/*`, migraciones, `php artisan route:list`
(135 rutas), enums, definiciones IA, `resources/js` (Pages, Components, navegación), `git status`, ejecución de `php artisan test` y `npm test`,
consultas **solo lectura** a la BD de desarrollo.

| Área | Estado comprobado |
|---|---|
| Git | Rama `master`, último commit `2502e21`; árbol con 11 documentos nuevos sin commit (auditoría anterior). Ningún cambio de código |
| Tests | PHPUnit 306/306 y Vitest 58/58 pasan (ejecución del 2026-11-30; resultado de la re-ejecución de hoy en [`LEADSCOPE_2_PROGRESS.md`](LEADSCOPE_2_PROGRESS.md)) |
| Arquitectura | Monolito modular limpio; registro por `config/modules.php`; convenciones Domain/Application/Infrastructure/Presentation respetadas; dependencias sin ciclos documentadas en `docs/MODULES.md` |
| Integraciones | `IntegrationHttpClient` + `UsageRecorder` centralizan todo el HTTP saliente; Places, PageSpeed, Claude, Web Risk, DoH, SMTP |
| IA | 6 definiciones versionadas (`website_findings` 1.0.0, `business_opportunities` 1.0.0, `executive_summary` 1.0.0, `email_generation` 3.0.1, `commercial_report` 1.0.0, `commercial_opportunity` 1.0.0); JSON Schema + validación local + descarte por `evidence_ref` |
| Datos reales (dev) | 14 empresas (todas `IT`), 0 envíos, 47 análisis IA (≈ 5,55 USD estimados), 465 registros de uso |
| Roles | Administrator / Analyst / Reviewer, mapa en `config/permissions.php` |
| Frontend | 26 páginas Inertia, 21 componentes base + `assessments/` + `charts/`; navegación en `resources/js/Layouts/navigation.js` |

### Problemas encontrados (resumen; detalle y evidencia en `CURRENT_STATE_AUDIT.md`)

| # | Problema | Evidencia | Fase que lo resuelve |
|---|---|---|---|
| P1 | Marca y valores por defecto de Solutiontec/Italia | `SettingsDefinition.php` (remitente, BCC `info@solutiontec.it`, IT, Roma, EUR, `agency_services` en italiano), `config/google_places.php` (`it`/`IT`), `config/outreach.php` (`default_language=it`) | 0 |
| P2 | Persistencia de contenido de Google Places posiblemente contraria a sus políticas | `GooglePlacesAdapter::map()` → `companies.name/phone/website/formatted_address/latitude/longitude`; `discovery_results.name/address`; `SourceRetentionService` solo purga payload + `rating/ratings_count`. Políticas de Places (citas literales en [`LEADSCOPE_2_COMPLIANCE.md`](LEADSCOPE_2_COMPLIANCE.md) §3) | 0 (decisión) |
| P3 | Normalización de teléfonos sin prefijos LatAm | `CompanyNormalizer::normalizePhone()` solo conoce IT/ES/FR/DE/PT; para BO devuelve dígitos **sin `+`** → no coincide con el número internacional de Places (`+591…`) en la deduplicación | 0 |
| P4 | Normalización de direcciones italiana | `CompanyNormalizer::normalizeAddress()` (via/viale/piazza/italia) | 2 |
| P5 | Ciudades: solo IT (11 917), ES (7 425), BO (183) | `Discovery/Database/Data/cities.csv.gz` | 0 |
| P6 | Taxonomía de descubrimiento = 37 tipos B2C de Google | `config/discovery.php → categories`; `config/scoring.php → category_fit` premia restaurantes | 2 |
| P7 | Compliance modelado sobre Italia; `require_legal_basis=false` global | `config/compliance.php` | 0 |
| P8 | Tres scores solapados | `companies.website_score`, `companies.opportunity_score` (legado), `opportunity_analyses.score` | 2 (responsabilidades definidas en §C.4) |
| P9 | Coste solo de Claude, con tabla local; Places en peticiones (SKU Enterprise por el field mask) | `UsageRecorder`, `ClaudeClient::recordUsage`, `config/google_places.php → field_masks.search` | 0 |
| P10 | IA automática por defecto con Opus 5.5 (3 análisis por empresa analizada) | `ai.auto_run_after_website_analysis=true`, `config/anthropic.php → model=claude-opus-5-5` | 0 |
| P11 | Texto fijo del correo con afirmación no medida; chatbots priorizados por defecto | `EmailGenerationDefinition::FIXED_TEXTS`, `systemPrompt()` | 0 |
| P12 | Sin personas, grupos, sucursales, tamaño | Esquema `companies`, `company_contacts` | 2–3 |
| P13 | Sin CRM (deals, actividades, reuniones, propuestas); embudo termina en "Converted" manual | `CommercialStatus`, `DashboardMetrics::funnel()` | 1 |
| P14 | Sin captura de respuestas/rebotes | Sin IMAP/webhooks | 4/6 |
| P15 | Extracción de ID fiscal solo italiana | `ContactDetailsExtractor::isValidPartitaIva` | 2 |
| P16 | `public/build` versionado en git | `git log --stat` | Fuera de alcance (decisión de despliegue) |

## B. Arquitectura actual

```mermaid
flowchart LR
  subgraph Plataforma
    Core --- Users --- Settings --- Integrations
  end
  Discovery -->|DiscoveryCompleted| WebsiteAnalysis
  Discovery --> Leads
  WebsiteAnalysis --> Leads
  WebsiteAnalysis -->|WebsiteAnalysisCompleted| Scoring
  WebsiteAnalysis -->|WebsiteAnalysisCompleted| AIAnalysis
  WebsiteAnalysis -->|WebsiteAnalysisCompleted| TechnicalAssessment
  AIAnalysis -->|AiAnalysisCompleted| Scoring
  AIAnalysis -->|AiAnalysisCompleted| Outreach
  SecurityAssessment --> Assessments
  TechnicalAssessment --> Assessments
  Assessments -->|AssessmentCompleted| CommercialOpportunity
  CommercialOpportunity --> Reports
  Outreach --> Compliance
  Dashboard -.lee.-> Leads & Outreach & Assessments & CommercialOpportunity
  Integrations -.HTTP.-> Places[(Google Places)] & PSI[(PageSpeed)] & Claude[(Claude)] & WR[(Web Risk)]
```

Colas: `discovery, analysis, ai, reports, emails` (driver `database`). Scheduler: retención 03:15, purga de candidatos 03:30, reintento de emails cada hora.

## C. Arquitectura objetivo

### C.1 Correspondencia de bloques funcionales con módulos

| Bloque | Módulos existentes reutilizados | Módulo nuevo | Justificación del módulo nuevo |
|---|---|---|---|
| **A. Discovery Engine** | `Discovery` (interfaz de proveedor, runner, ciudades, mapa), `Leads` (dedupe, procedencia) | — | La interfaz `DiscoveryProviderInterface` + `HasPersistencePolicy` ya cubre proveedores nuevos. Se añaden **taxonomía de sectores** y **ubicaciones/sucursales** |
| **B. Company Intelligence** | `WebsiteAnalysis`, `Assessments`, `SecurityAssessment`, `TechnicalAssessment`, `AIAnalysis`, `Reports` | **`CompanyIntelligence`** | Hoy los "hechos" de una empresa se calculan al vuelo (`OpportunityFactsBuilder`) y se pierden. Hace falta un **almacén de hechos con evidencia, fuente, fecha, confianza y tipo** (hecho/inferencia/desconocido) que consuman scoring, IA e informes. Ningún módulo actual tiene esa responsabilidad |
| **C. Contact Intelligence** | `Leads` (`company_contacts` con procedencia), `Compliance` | — (dentro de `Leads`) | Personas y canales son parte del expediente de empresa; crear otro módulo invertiría dependencias (`Leads` es la base) |
| **D. Opportunity Engine** | `Scoring` (perfiles versionados, `score_results`/`score_factors`), `CommercialOpportunity` (señales, catálogo, Business Opportunity Score) | — | El Lead Score es un **perfil nuevo** de `Scoring`, calculado en `CommercialOpportunity` |
| **E. AI Sales Assistant** | `AIAnalysis` (definiciones, registro, evidencia, validación), `Integrations/Anthropic` | — | Los agentes A1–A10 son **definiciones** nuevas del registro existente, más niveles de análisis |
| **F. CRM & Acquisition** | `Leads` (estado comercial, notas), `Outreach` (borradores, aprobaciones, entregas) | **`Crm`** | Deals, etapas, actividades, reuniones, propuestas e historial no tienen hogar; meterlos en `Leads` lo convertiría en un módulo gigante |
| **G. Compliance & Governance** | `Compliance` (elegibilidad, supresión, opt-out, consentimientos, revisiones), `Core` (auditoría) | — | Matriz de contactabilidad dentro de `Compliance` |
| **H. Analytics & Cost Control** | `Integrations` (`UsageRecorder`, `provider_usage_logs`), `Dashboard` | — | Precios por SKU, presupuestos y guardas en `Integrations`; métricas comerciales en `Dashboard` |

**Total: 2 módulos nuevos** (`CompanyIntelligence`, `Crm`). Se descartan los módulos `Signals`, `Tenders` y `Enrichment` propuestos en la auditoría anterior
como módulos separados: señales → hechos de `CompanyIntelligence`; licitaciones → un `DiscoveryProvider` (Fase 5); enriquecimiento → servicios de `Leads` y
`CompanyIntelligence` con clientes en `Integrations`. Menos módulos = menos duplicación.

### C.2 Dependencias objetivo (sin ciclos)

```mermaid
flowchart TD
  Core --> Integrations --> Settings
  Core --> Leads
  Leads --> Discovery
  Leads --> WebsiteAnalysis --> Assessments
  Assessments --> SecurityAssessment & TechnicalAssessment
  Leads --> CompanyIntelligence
  WebsiteAnalysis --> CompanyIntelligence
  Assessments -->|AssessmentReader| CompanyIntelligence
  CompanyIntelligence -->|CompanyFactReader| CommercialOpportunity
  Assessments -->|AssessmentReader| CommercialOpportunity
  Scoring --> CommercialOpportunity
  CompanyIntelligence -->|EvidenceContributor| AIAnalysis
  CommercialOpportunity -->|EvidenceContributor| AIAnalysis
  Leads --> Compliance
  Compliance --> Outreach
  AIAnalysis --> Outreach
  Leads --> Crm
  Outreach -->|eventos de entrega/aprobación| Crm
  Crm -.lee.-> Dashboard
  CommercialOpportunity -.lee.-> Dashboard
  Integrations -.costes.-> Dashboard
```

Reglas: `Crm` escucha eventos de `Outreach` (`EmailDeliveryEvent`, aprobación) y **nunca** al revés; `CompanyIntelligence` se expone por el contrato
`CompanyFactReader` (DTO), igual que `Assessments` con `AssessmentReader`; `AIAnalysis` recibe datos por `EvidenceContributor` (ya existe).

### C.3 Flujo objetivo

```mermaid
sequenceDiagram
  participant U as Analista
  participant D as Discovery
  participant L as Leads
  participant CI as CompanyIntelligence
  participant CO as CommercialOpportunity/Scoring
  participant AI as AIAnalysis (agentes)
  participant CRM as Crm
  participant OUT as Outreach + Compliance
  U->>D: búsqueda (país, región, ciudad, sector, fuente)
  D->>L: empresas (dedupe, procedencia, política de retención)
  U->>CI: investigar (nivel 1 automático y barato)
  CI->>CI: hechos (web, evaluaciones, ubicaciones, tecnologías) con evidencia
  CI->>CO: hechos → señales, Opportunity Score, Lead Score
  U->>AI: nivel 2/3 solo en cuentas seleccionadas (presupuesto)
  AI->>CRM: recomendación de siguiente paso (no ejecuta nada)
  U->>CRM: crear deal (Investigated → Qualified)
  U->>OUT: preparar mensaje (A7) → revisión humana (4 ojos) → matriz de contactabilidad
  OUT->>CRM: Contacted (evento de entrega) / actividad manual registrada
  U->>CRM: respuesta, reunión, propuesta, negociación, ganado/perdido, ingreso real
```

### C.4 Responsabilidad de cada score (sin duplicados)

| Score | Pregunta que responde | Dónde vive | Decisión |
|---|---|---|---|
| **Website Score** | ¿Qué calidad técnica tiene la web? | `score_results` type `website`, `companies.website_score` | **Se conserva** como métrica técnica (entrada del Opportunity Score) |
| **Opportunity Score (legado)** | Mezcla de debilidad web + contactabilidad | `score_results` type `opportunity`, `companies.opportunity_score` | **Se congela**: se sigue calculando hasta Fase 2 para no romper filtros/tests; en Fase 2 se retira de la UI y filtros (columna e histórico se conservan). Su responsabilidad pasa a los dos de abajo |
| **Business Opportunity Score** → nombre visible **"Opportunity Score"** | ¿Qué valor tienen las oportunidades tecnológicas evidenciadas? | `opportunity_analyses` | **Se conserva y amplía** (catálogo y señales de negocio, tipo de evidencia) |
| **Lead Score** (nuevo) | ¿Cuán atractiva es la cuenta para Astra Nexus? (capacidad, encaje, necesidad, momento, decisor, calidad) | `score_results` type `lead` + `score_factors` (columnas añadidas) | **Nuevo**, perfil `lead` en `Scoring`, cálculo en `CommercialOpportunity` |

La dimensión "Necesidad tecnológica observable" del Lead Score **lee** el Opportunity Score (no lo recalcula) → no hay doble cálculo.

### C.5 Decisiones arquitectónicas (ADR resumidas)

| ADR | Decisión | Alternativa descartada | Motivo |
|---|---|---|---|
| 1 | Evolución incremental del monolito; 2 módulos nuevos | Reescritura / microservicios | Restricción del encargo; la arquitectura actual ya es extensible |
| 2 | Lead Score en `score_results` con columnas aditivas | Tabla nueva `lead_scores` | Reutiliza perfiles versionados, UI de pesos y lectura `latest by type` (`ScoringController`, `ReportDataBuilder`) |
| 3 | Hechos de empresa en tabla `company_facts` (clave/valor tipado con evidencia) | Columnas nuevas en `companies` para todo | Toda afirmación necesita evidencia, fuente, fecha, confianza y tipo; un `companies` con 30 columnas nuevas no puede expresarlo. Los pocos campos de filtrado frecuente (sector, tamaño, nº de sedes) se **denormalizan** en `companies` desde el hecho vigente |
| 4 | Personas en `company_people`; canales en `company_contacts` ampliado con `company_person_id` | Tabla de contactos nueva | No duplicar `company_contacts` (ya tiene procedencia, unicidad y uso en Outreach) |
| 5 | CRM: `deals` con etapas; `companies.commercial_status` se conserva y se sincroniza en un sentido (deal → estado de cuenta) | Sustituir `commercial_status` | Compatibilidad con filtros, presets, dashboard, tests |
| 6 | Mensajes no-email (LinkedIn manual, guion de llamada, WhatsApp) en `outreach_messages` con versiones y aprobaciones propias en `Outreach`; el email sigue en `email_drafts` | Unificar todo en una tabla nueva y migrar `email_drafts` | Migrar el flujo de email (versiones, aprobaciones, entregas idempotentes) es el mayor riesgo de regresión; la regla de 4 ojos se extrae a un servicio común |
| 7 | Matriz de contactabilidad en BD (`contactability_rules`), evaluada **antes** del ajuste `require_legal_basis`; país/canal sin regla revisada → bloqueado | Regla global | Requisito del encargo (no habilitar sin revisión) |
| 8 | Precios y presupuestos en BD (`provider_prices`, `provider_budgets`) con guarda `BudgetGuard` antes de encolar; degradación por proveedor | Límites solo en `.env` | Presupuesto 50–100 USD con alertas y degradación sin parar el CRM |
| 9 | Niveles de análisis IA (básico/normal/profundo) = modelo + esfuerzo + definición; nivel 3 solo manual | Un único modelo (Opus 5.5) para todo | Coste: Haiku 5.5 cuesta 40× menos que Opus 5.5 por token |
| 10 | Licitaciones, registros y otras fuentes como `DiscoveryProvider` tras evaluación individual (Fase 5) | Integrar Apify/scrapers de Google Maps | Términos de uso (Google Maps prohíbe extraer contenido; ver `DATA_SOURCES_AND_APIS.md`) |
| 11 | Sin dependencias nuevas de Composer/npm en Fases 0–2 | Librerías de libphonenumber, CRM, etc. | Restricción; los validadores fiscales y prefijos telefónicos se implementan como tablas/config (verificar en Fase 0 si `libphonenumber` justifica una excepción — decisión del propietario) |

## D. Matriz de funcionalidades

| Funcionalidad | Estado actual | Estado objetivo | Reutilización | Trabajo requerido |
|---|---|---|---|---|
| Búsqueda Google Places | Implementado y verificado (IT/ES/BO) | LatAm, idioma/región por búsqueda, coste por SKU, retención conforme | `GooglePlacesAdapter`, `GooglePlacesClient`, runner | Config + parámetros por búsqueda + registro de SKU + purga de coordenadas |
| Búsqueda por país/región/ciudad | País + ciudad (3 países sembrados) | 11 países LatAm + departamento/estado | `discovery_cities`, `CityDirectory`, `LocationPicker.vue` | Datos GeoNames LatAm (misma licencia CC BY 4.0) |
| Sector / subsector configurable | No (tipos de Google) | Taxonomía propia editable, mapeada a tipos de Google y texto | `config/discovery.php`, `SearchSelect.vue` | Tabla `sectors` + mapeo + UI |
| Tamaño / nº sucursales / presencia web / tecnologías / señales como filtros | Solo "con web" | Filtros sobre hechos denormalizados | `CompanyQuery` | Columnas denormalizadas + filtros |
| Proveedores adicionales | Interfaz lista, 1 proveedor | Evaluación caso a caso (Fase 5) | `DiscoveryProviderInterface`, Benchmark | Por proveedor |
| Deduplicación | Implementada (place_id, dominio, teléfono, nombre/proximidad) | + ID fiscal, + teléfonos LatAm, + grupos | `DuplicateDetector`, `CompanyNormalizer` | Prefijos LatAm, validadores fiscales |
| Análisis web/seguridad/técnico | Implementado y verificado | Se conserva; alimenta hechos | Todo | Contribuidor de hechos |
| Hechos con evidencia (modelo de negocio, sedes, tecnologías, procesos) | No (cálculo al vuelo) | `company_facts` | `OpportunityFactsBuilder`, `TechnologyDetector`, `SiteSignals` | Módulo `CompanyIntelligence` |
| Sucursales / grupos | No | `company_locations`, `company_groups` | Places (`place_id` por sede) | Tablas + reglas de agrupación |
| Personas (decisores) | No | `company_people` con procedencia y caducidad | `company_contacts` | Tabla + UI + extracción de páginas de equipo |
| Clasificación de emails (publicado/proveedor/inferido; verificado) | `verified_at` manual | Columnas `origin`, `verification_status` | `company_contacts` | Migración aditiva + backfill (`website` → `published_official`) |
| Lead Score | No | Perfil `lead` versionado, explicable | `ScoreProfileRepository`, `ScoreBreakdown`, `score_results` | Calculadora + columnas de evidencia |
| Opportunity Score | Business Opportunity Score (web) | Catálogo/señales de negocio + tipo de evidencia | `CommercialOpportunity` | Catálogo vía `opportunities:sync-catalog` + nuevos facts |
| Agentes IA A1–A10 | 6 definiciones web/email | 10 definiciones versionadas + niveles | `DefinitionRegistry`, `AiAnalysisRunner`, `EvidencePackageBuilder`, `ClaudeClient` | Definiciones, esquemas, niveles, coste por ejecución |
| Email con revisión humana | Implementado y verificado (sin envío real) | Se conserva; marca Astra Nexus; aviso de origen; matriz | `Outreach`, `Compliance` | Ajustes + plantillas + prompt v4 |
| Mensajes LinkedIn/llamada/WhatsApp | No | Borradores aprobables, ejecución manual registrada | Patrón de `email_drafts`/`ReviewService` | `outreach_messages` |
| CRM (deals, etapas, actividades, reuniones, propuestas) | No (7 estados de cuenta) | Pipeline de 12 etapas con historial | `CommercialStatus`, notas, `ActivityLogger` | Módulo `Crm` |
| Respuestas (IMAP/webhooks) | No | Captura + clasificación asistida (A9) | `email_delivery_events`, `Compliance` | Fase 6 (o 4) |
| Matriz de contactabilidad | No (reglas globales) | Por país × canal × destinatario × fuente | `CommunicationEligibilityService` | Tabla + evaluación previa + UI |
| Supresión multicanal | Email/dominio | + teléfono, URL de perfil, hash | `suppression_entries` | Columnas aditivas |
| Coste por proveedor/SKU/presupuesto | Solo Claude (tokens + USD estimado) | Precios versionados, presupuesto, alertas, límites duros, degradación | `UsageRecorder`, `provider_usage_logs`, `/integrations` | Tablas + `BudgetGuard` |
| Analítica comercial | Embudo hasta "Converted" | Embudo CRM por país/sector/fuente/servicio + costes | `DashboardMetrics`, `KpiCard`, charts | Consultas + página |
| Informes PDF | Implementado (it/es/en) | Marca Astra Nexus, español por defecto | `Reports` | Ajustes/traducciones |
| Auditoría | Implementada | Se amplía a CRM, matriz, presupuestos | `AuditLogger` | Llamadas en servicios nuevos |

## F. Riesgos técnicos

| Riesgo | Prob. | Impacto | Mitigación |
|---|---|---|---|
| Regresión en el flujo de email al tocar Outreach/Compliance | Media | Alto | No migrar `email_drafts`; matriz como paso previo con tests de no-regresión de los 6 tests de elegibilidad actuales |
| Remediación de datos de Places borra información útil | Media | Alto | Decisión explícita del propietario + plan por etapas + copia de seguridad; nada destructivo sin aprobación ([`LEADSCOPE_2_MIGRATION_PLAN.md`](LEADSCOPE_2_MIGRATION_PLAN.md)) |
| `company_facts` crece sin control | Media | Medio | Un hecho vigente por clave/fuente (`is_current`), índices, caducidad, purga programada |
| Ciclo de dependencias al añadir `CompanyIntelligence`/`Crm` | Baja | Medio | Contratos + eventos; test de arquitectura que comprueba imports prohibidos |
| Coste de IA mayor de lo estimado (pensamiento adaptativo) | Media | Medio | `BudgetGuard`, niveles, medición en piloto de 20 cuentas antes de fijar presupuestos |
| Consultas N+1 en ficha empresarial y pipeline | Media | Medio | Eager loading, recursos API paginados, índices compuestos definidos en el diseño de BD |
| Cola única de workers saturada por nuevos jobs | Baja | Medio | Mismas colas; prioridad `emails,ai,analysis,discovery,reports,default`; nuevos jobs cortos e idempotentes |
| Normalización de teléfonos sin librería (`libphonenumber`) | Media | Medio | Tabla de prefijos y longitudes por país LatAm + tests; reconsiderar dependencia si falla |
| Documentación desactualizada | Media | Bajo | `LEADSCOPE_2_PROGRESS.md` y docs actualizados en cada fase (criterio de aceptación) |
