# LeadScope 2.0 — Plan de implementación

> Fecha: 2026-11-30 · Estado: **pendiente de aprobación de la Fase 0**. No se avanza de fase sin aprobación explícita.
> Cada fase sigue el ciclo: dependencias → plan técnico → migraciones → cambios pequeños → `php artisan test` + `npm test` + `vendor/bin/pint` →
> revisión de seguridad → revisión de rendimiento (consultas/índices) → documentación → lista de archivos → riesgos y pendientes (en `LEADSCOPE_2_PROGRESS.md`).

## H. Roadmap con dependencias

```mermaid
flowchart LR
  F0[Fase 0<br/>Astra Nexus · LATAM · compliance · Places · prompts · costes] --> F1[Fase 1<br/>CRM básico]
  F0 --> F2[Fase 2<br/>Discovery B2B · sectores · sucursales · hechos · Lead Score]
  F1 --> F2
  F2 --> F3[Fase 3<br/>Contact Intelligence]
  F2 --> F4[Fase 4<br/>AI Sales Assistant]
  F3 --> F4
  F1 --> F4
  F2 --> F5[Fase 5<br/>Nuevas fuentes]
  F4 --> F6[Fase 6<br/>Analítica · respuestas · optimización · expansión]
  F5 --> F6
```

| Fase | Depende de | Motivo |
|---|---|---|
| 0 | Decisiones D1–D8 (§M) | marca, países piloto, matriz, Places, presupuesto |
| 1 | 0 | el CRM registra contactos que deben pasar por la matriz de la Fase 0 |
| 2 | 0, 1 | el Lead Score usa sectores/geografía (0) y alimenta la etapa Qualified (1) |
| 3 | 2 | personas cuelgan de empresas agrupadas y con hechos |
| 4 | 1, 2, 3 | los agentes necesitan hechos, scores, personas y deals |
| 5 | 2 | cada fuente nueva escribe hechos/ubicaciones con dedupe por ID fiscal |
| 6 | 4, 5 | analítica y captura de respuestas sobre el flujo completo |

## I. Complejidad por fase

| Fase | Complejidad | Esfuerzo orientativo | Migraciones | Riesgo de regresión |
|---|---|---|---|---|
| 0 | Media | 2–3 semanas | 4 (precios, presupuestos, uso, matriz/supresión) | Medio (Compliance, Outreach) |
| 1 | Media | 2–3 semanas | 1 módulo (6 tablas) | Bajo (aditivo) |
| 2 | Alta | 4–5 semanas | 5 (sectores, ubicaciones, grupos, hechos, columnas de companies/scores) | Medio (scoring, filtros) |
| 3 | Media | 2–3 semanas | 2 (personas, columnas de contactos) + backfill | Medio (Outreach usa `company_contacts`) |
| 4 | Alta | 4–5 semanas | 2 (`ai_analyses` columnas, `outreach_messages`*) | Medio (sustitución de `email_generation`) |
| 5 | Media por fuente | 1–2 semanas por fuente | según fuente | Bajo |
| 6 | Media | 3–4 semanas | 0–1 | Bajo |

## J. Orden exacto de implementación

### Fase 0 — Configuración Astra Nexus, LATAM, compliance, Google Places, prompts y costes

| Paso | Cambio | Archivos principales |
|---|---|---|
| 0.1 | Defaults Astra Nexus en `SettingsDefinition` (remitente, firma, pie, `always_bcc` vacío, país `BO`, ciudad configurable, moneda `USD` + añadir `BOB` a la regla, idioma IA `es`, `agency_services` con los 9 servicios en español). Los valores ya guardados en BD **no se tocan**: el administrador los revisa en Settings (lista de comprobación en PROGRESS) | `Settings/Application/SettingsDefinition.php`, `config/outreach.php`, `config/app.php` (locale si procede), `lang/*.json` |
| 0.2 | Logo y marca configurables (sustituir `public/solutiontecicon.png` fijo por ajuste) | `Outreach/Application/EmailBranding.php`, `Outreach/Presentation/Views/mail/outreach.blade.php`, `Reports/Presentation/Views/pdf/*.blade.php` |
| 0.3 | Plantillas de email en español (seeder que **añade** plantillas `es`, no borra las `it`) | `Outreach/Database/Seeders/EmailTemplateSeeder.php` |
| 0.4 | Geografía LatAm: países en `config/discovery.php`; ciudades GeoNames de BO completo + PE, CL, AR, BR, PY, UY, CO, EC, VE, MX + Centroamérica en `cities.csv.gz` (misma licencia CC BY 4.0, atribución ya documentada) | `config/discovery.php`, `Discovery/Database/Data/cities.csv.gz`, `DiscoveryCitySeeder.php` |
| 0.5 | Teléfonos LatAm: prefijos y longitudes por país; sin `+` solo si el país es desconocido; `normalizeAddress` neutro (reglas por país) | `Leads/Application/Services/CompanyNormalizer.php`, `Leads/Tests/Unit/CompanyNormalizerTest.php` |
| 0.6 | Places: idioma/región por búsqueda (derivados del país); registro de SKU según field mask; atribución "Google Maps". **Persistencia: solo lo que apruebe D4** (p. ej. purga de coordenadas a 30 días y de `discovery_results.name/address` caducados) | `Discovery/Infrastructure/Providers/GooglePlacesAdapter.php`, `Integrations/Infrastructure/GooglePlaces/GooglePlacesClient.php`, `config/google_places.php`, `Leads/Application/Services/SourceRetentionService.php`, `Discovery/Console/PurgeExpiredCandidatesCommand.php` |
| 0.7 | Costes: `provider_prices`, `provider_budgets`, columnas en `provider_usage_logs`, `PriceBook`, `BudgetGuard`, alertas, pestaña de costes en `/integrations`, permiso `costs.manage` | `Integrations/Application/{UsageRecorder,IntegrationStatusService}.php` + nuevos, `Integrations/Database/Migrations/*`, `ClaudeClient.php`, `GooglePlacesClient.php`, `PageSpeedClient.php`, `WebRiskClient.php`, `resources/js/Pages/Integrations/Index.vue`, `config/permissions.php` |
| 0.8 | IA: niveles (modelo/esfuerzo por nivel en Settings › AI), `auto_run_after_website_analysis=false` por defecto, guarda de presupuesto en el runner, `ai_analyses.tier` | `SettingsDefinition.php`, `config/anthropic.php`, `AIAnalysis/Application/Services/{AiAnalysisRunner,AiAnalysisService}.php`, `AIAnalysis/Listeners/RunAiAfterWebsiteAnalysis.php`, `ClaudeRequestBuilder.php` |
| 0.9 | Prompt de email **4.0.0**: español por defecto, textos fijos sin afirmaciones no medidas, servicio según necesidad, sin chatbot por defecto, aviso de origen como bloque fijo (no IA) | `AIAnalysis/Application/Definitions/EmailGenerationDefinition.php`, `Outreach/Application/AiEmailAssistant.php`, tests de `EmailWorkflowTest`/`EmailComposerUnitTest` |
| 0.10 | Compliance: `contactability_rules` (filas `draft`), evaluación previa al ajuste global, `EligibilityResult` con regla aplicada, pestaña "Matriz" en `/compliance`, permiso `compliance.rules.manage`, columnas multicanal en supresión, `List-Unsubscribe-Post` | `Compliance/Application/{CommunicationEligibilityService,ComplianceService}.php`, `Compliance/Domain/*`, `config/compliance.php`, `Outreach/Mail/OutreachMail.php`, `resources/js/Pages/Compliance/Index.vue` |
| 0.11 | `php artisan integrations:smoke` (manual, 1 llamada mínima por proveedor, nunca en CI) | `Integrations/Console/*` |
| 0.12 | Documentación: `INTEGRATIONS.md`, `COMPLIANCE.md`, `EMAIL_WORKFLOW.md`, `AI_ANALYSIS.md`, `MODULES.md`, `DATABASE.md`, `PROGRESS` | `docs/*` |

### Fase 1 — CRM básico

| Paso | Cambio |
|---|---|
| 1.1 | Módulo `Crm` (provider + `config/modules.php`), enums `DealStage` (12 etapas), `ActivityType`, `LostReason` |
| 1.2 | Migración: `deals`, `deal_stage_history`, `crm_activities`, `meetings`, `proposals`, `communications` |
| 1.3 | Servicios: `DealService` (crear, mover etapa con historial, ganar/perder con motivo e ingreso), `ActivityService`, `MeetingService`, `ProposalService` (borrador manual + PDF vía `Reports`) |
| 1.4 | Sincronización de cuenta: al mover un deal se actualiza `companies.commercial_status` con el mapa de [`LEADSCOPE_2_MIGRATION_PLAN.md`](LEADSCOPE_2_MIGRATION_PLAN.md) §3 (un sentido) |
| 1.5 | Listeners de Outreach: `EmailDeliveryEvent(sent)` → `communications` + actividad + etapa `Contacted` (hecho comprobado); aprobación → etapa `Approved` **sugerida** (el usuario confirma) |
| 1.6 | Policies y permisos `crm.view`, `crm.manage` |
| 1.7 | UI: página Pipeline (lista + columnas por etapa), panel de deal y pestaña "Actividad" en la ficha de empresa, próxima actividad, motivo de pérdida |
| 1.8 | Dashboard: embudo CRM (manteniendo el embudo actual como "Embudo de datos") |
| 1.9 | Comando idempotente `crm:backfill-deals` (solo crea deals para empresas en Contacted/Follow Up/Converted; dry-run por defecto) |

### Fase 2 — Discovery B2B, sectores, sucursales, hechos, Lead Score y señales

| Paso | Cambio |
|---|---|
| 2.1 | Tabla `sectors` + seeder (12 sectores del encargo + subsectores), mapeo a tipos de Google y términos de búsqueda; UI de administración |
| 2.2 | Búsqueda: país → región (departamento) → ciudad; sector/subsector (genera consultas de texto); filtros de presencia web; fuente |
| 2.3 | `company_locations` y `company_groups`; dedupe que crea **ubicación** en vez de empresa cuando coincide dominio/ID fiscal; revisión humana de agrupaciones dudosas |
| 2.4 | IDs fiscales: validadores NIT (BO), RUC (PE/EC/PY), RUT (CL/UY), CUIT (AR), CNPJ (BR), NIT (CO), RFC (MX) con fuente; extracción desde web; `tax_id` en dedupe |
| 2.5 | Módulo `CompanyIntelligence`: `company_facts`, `FactRecorder`, `CompanyFactReader`, contribuidores desde WebsiteAnalysis/Assessments/Places/manual, purga de caducados |
| 2.6 | Catálogo de servicios Astra Nexus (9 servicios) y señales de negocio v2 vía `opportunities:sync-catalog`; `evidence_type` en señales |
| 2.7 | Lead Score: perfil `lead` en `config/scoring.php`, `LeadScoreCalculator` en `CommercialOpportunity`, columnas de evidencia en `score_results/score_factors`, denormalización en `companies`, recálculo por evento (hechos/evaluaciones/oportunidad) con `input_hash` |
| 2.8 | Filtros de leads (sector, tamaño, sedes, tecnologías, señales, scores, servicio, canal, fuente) e índices |
| 2.9 | Retirar Opportunity Score legado de UI y filtros (se sigue calculando y guardando; decisión D7 para dejar de calcularlo) |
| 2.10 | Ficha de empresa: pestaña "Inteligencia" (hechos con evidencia/fuente/fecha/confianza/tipo) y "Lead Score" (dimensiones, pesos, valores, evidencia, faltantes, versión) |

### Fase 3 — Contact Intelligence

| Paso | Cambio |
|---|---|
| 3.1 | `company_people` + columnas de origen/verificación/caducidad/país/tipo en `company_contacts`; backfill idempotente |
| 3.2 | Servicio de personas (alta manual con fuente, roles objetivo, restricciones), UI de contactos en la ficha |
| 3.3 | Extracción de personas **publicadas** en páginas de equipo (fetch SSRF-seguro existente, ≤ 2 páginas, sin login), como `published_official` con URL |
| 3.4 | Verificación de email por proveedor (si D6 lo aprueba) vía `Integrations` + `BudgetGuard` |
| 3.5 | Supresión multicanal y retención por tipo de dato (comando programado) |
| 3.6 | Composer y matriz usan persona/tipo de destinatario/origen |

### Fase 4 — AI Sales Assistant

| Paso | Cambio |
|---|---|
| 4.1 | Agentes A1–A3 (nivel 1) + caché por `input_hash` |
| 4.2 | A4–A6 (nivel 2) con evidencia de hechos, scores y matriz |
| 4.3 | A7 (sustituye a `email_generation` en el flujo nuevo) + `outreach_messages` para LinkedIn/llamada/WhatsApp con versiones, aprobación (4 ojos) y ejecución manual registrada |
| 4.4 | A8 propuestas (PDF), A9 respuestas pegadas por el usuario, A10 coaching |
| 4.5 | Panel "Asistente comercial" en la ficha; confirmación con coste estimado en nivel 3 |
| 4.6 | Batch API nocturna para nivel 1 y prompt caching |

### Fase 5 — Nuevas fuentes (una por vez, con ficha de evaluación: cobertura, coste, fiabilidad, términos, retención, calidad, mantenimiento)

Orden propuesto: (1) importación CSV con procedencia (ferias, cámaras); (2) licitaciones con API/datos abiertos (TED, PNCP, DNCP, SECOP, Mercado Público) y SICOES asistido;
(3) registros oficiales descargables (padrón RUC Perú, nóminas SII Chile); (4) OSM/FSQ OS Places tras medir cobertura en Bolivia; (5) optimización Places IDs Only + Details;
(6) noticias (GDELT) y empleo (GetOnBoard API) como hechos de momento. **Apify** solo para actores que extraigan fuentes cuyos términos lo permitan
(no Google Maps ni LinkedIn); se evalúa caso a caso.

### Fase 6 — Analítica, optimización y expansión

Dashboard ejecutivo por país/sector/fuente/servicio con costes; captura de respuestas (IMAP) y rebotes/quejas (webhooks del proveedor de envío) → A9 asistido;
optimización de consultas; reglas de la matriz para los siguientes países tras revisión jurídica; portugués para Brasil.

## K. Archivos que probablemente cambiarán

**Existentes** (modificaciones compatibles):
`config/{modules,discovery,google_places,anthropic,compliance,outreach,scoring,commercial_opportunity,permissions,integrations}.php`;
`app/Modules/Settings/Application/SettingsDefinition.php`;
`app/Modules/Integrations/Application/{UsageRecorder,IntegrationStatusService}.php`, `Infrastructure/{Anthropic/ClaudeClient,Anthropic/ClaudeRequestBuilder,GooglePlaces/GooglePlacesClient,PageSpeed/PageSpeedClient,WebRisk/WebRiskClient}.php`;
`app/Modules/Discovery/{Infrastructure/Providers/GooglePlacesAdapter,Application/Services/DiscoveryService,Application/Services/DiscoveryRunner,Application/Services/CityDirectory,Presentation/Http/Controllers/DiscoveryController,Presentation/Http/Requests/StartDiscoveryRequest,Database/Data/cities.csv.gz,Database/Seeders/DiscoveryCitySeeder,Console/PurgeExpiredCandidatesCommand}.php`;
`app/Modules/Leads/{Application/Services/CompanyNormalizer,Application/Services/DuplicateDetector,Application/Services/CompanyService,Application/Services/CompanyQuery,Application/Services/SourceRetentionService,Domain/Models/Company,Domain/Models/CompanyContact,Presentation/Http/Requests/CompanyIndexRequest,Presentation/Http/Resources/*}.php`;
`app/Modules/WebsiteAnalysis/Application/Services/ContactDetailsExtractor.php`;
`app/Modules/AIAnalysis/{Application/Definitions/*,Application/Services/AiAnalysisRunner,Application/Services/AiAnalysisService,Application/Services/EvidencePackageBuilder,Domain/Enums/AiAnalysisType,Listeners/RunAiAfterWebsiteAnalysis}.php`;
`app/Modules/Scoring/{Application/ScoreProfileRepository,Domain/Models/ScoreResult,Domain/Models/ScoreFactor}.php`;
`app/Modules/CommercialOpportunity/Application/{OpportunityFactsBuilder,SignalRuleEvaluator,BusinessOpportunityScoreCalculator,OpportunityQuery,OpportunityPresenter}.php`;
`app/Modules/Compliance/{Application/CommunicationEligibilityService,Application/ComplianceService,Domain/DTOs/CommunicationContext,Domain/DTOs/EligibilityResult,Domain/Models/SuppressionEntry}.php`;
`app/Modules/Outreach/{Application/AiEmailAssistant,Application/EmailBranding,Application/ReviewService,Application/EmailEligibilityService,Mail/OutreachMail,Database/Seeders/EmailTemplateSeeder,Presentation/Views/mail/*}`;
`app/Modules/Reports/{Application/ReportTranslations,Presentation/Views/pdf/*}`; `app/Modules/Dashboard/Application/DashboardMetrics.php`;
`app/Modules/Core/Console/ResetLeadDataCommand.php`;
`resources/js/Layouts/navigation.js`, `resources/js/Pages/{Leads/Show,Leads/Index,Leads/Partials/*,Discovery/Index,Integrations/Index,Compliance/Index,Settings/Index,Dashboard/Index,Outreach/Composer}.vue`,
`resources/js/Components/{DiscoverySearchModal,LocationPicker}.vue`, `resources/js/utils/labels.js`; `lang/{es,en,it}.json`; `phpunit.xml` (grupo `live` excluido).

**Nuevos**: `app/Modules/Crm/**`, `app/Modules/CompanyIntelligence/**`; migraciones en Integrations, Compliance, Leads, Discovery, Scoring, AIAnalysis, CommercialOpportunity, Outreach;
`Integrations/Application/{PriceBook,BudgetGuard}.php`; definiciones IA A1–A10; `resources/js/Pages/Crm/*`, `Pages/Leads/Partials/{IntelligenceTab,LeadScoreTab,ContactsTab,ActivityTab,AssistantTab}.vue`.

## L. Criterios de aceptación por fase

| Fase | Criterios |
|---|---|
| **Todas** | `php artisan test` y `npm test` verdes (306 + 58 previos y nuevos); `vendor/bin/pint --test` limpio; `npm run build` sin errores; sin Docker/Redis/Horizon ni dependencias nuevas no aprobadas; migraciones aditivas con `down()` probado; documentación y `LEADSCOPE_2_PROGRESS.md` actualizados; ninguna llamada externa en requests síncronas |
| **0** | Ningún texto/marca de Solutiontec en UI, email ni PDF con los defaults; búsqueda en Bolivia/Perú/etc. con idioma `es` y región del país; teléfonos bolivianos normalizados a `+591…` y deduplicados con los de Places; coste USD registrado por SKU para Places y Claude; con presupuesto de Claude agotado, el análisis no llama a la API y el CRM/fichas siguen funcionando; un destinatario de un país sin regla `reviewed` queda bloqueado aunque `require_legal_basis=false`; `require_legal_basis` nunca relaja `consent_required`; prompt de email 4.0.0 sin la frase "problemas que están frenando su crecimiento" y con versión registrada; IA no se ejecuta automáticamente para todos los leads |
| **1** | Del descubrimiento al Won/Lost con historial de etapas, responsable, contacto, importe, moneda, próxima actividad, motivo de pérdida e ingreso real; un email enviado crea comunicación y actividad automáticamente; el estado de cuenta se sincroniza según el mapa; `crm:backfill-deals` idempotente; permisos probados |
| **2** | Búsqueda por país/región/ciudad/sector/subsector; sucursales agrupadas; cada hecho con evidencia, fuente, fecha, confianza y tipo; Lead Score reproducible con dimensiones, pesos, valores, evidencia, confianza, versión y faltantes; pesos editables y versionados; la IA no puede modificarlo (test); Opportunity Score legado fuera de la UI sin romper histórico |
| **3** | Personas con origen, fuente, fecha de obtención y caducidad; ningún email inferido aparece como verificado (test); supresión por teléfono/perfil; retención ejecutada por comando con dry-run |
| **4** | 10 agentes con prompt versionado, esquema, validación, coste y registro; ningún agente envía ni ejecuta contactos; nivel 3 solo manual con coste mostrado; mensajes no-email requieren aprobación de 4 ojos; respuestas inventadas (cifras, personas, contactos) rechazadas en tests |
| **5** | Cada fuente con ficha de evaluación aprobada, proveedor tras `DiscoveryProviderInterface`, política de persistencia, tests con HTTP simulado y coste registrado |
| **6** | Métricas del encargo por país/sector/fuente/servicio con definiciones visibles; respuestas capturadas y clasificadas con confirmación humana; bajas detectadas bloquean contacto inmediatamente |

## M. Decisiones necesarias antes de la Fase 0

| # | Decisión | Opciones / recomendación |
|---|---|---|
| D1 | Datos de marca | Nombre legal, dominio de envío, buzón de respuestas, firma, logo, colores |
| D2 | Ciudad/departamento piloto en Bolivia | Recomendado: Santa Cruz (distribución, agroindustria) y La Paz |
| D3 | Matriz de compliance inicial | Aprobar como `reviewed` solo Bolivia (email genérico/profesional, teléfono, LinkedIn manual) para el piloto; resto `draft` |
| D4 | Google Places | (a) mantener persistencia actual asumiendo riesgo hasta opinión legal; (b) purgar coordenadas > 30 días y nombres/direcciones de `discovery_results` caducados ya en Fase 0 (recomendado, bajo impacto); (c) además migrar `companies` a `place_id` + datos de fuentes propias (alto impacto, requiere opinión legal) |
| D5 | Presupuesto por partida | Propuesto: global 100, Claude 50, Places 20, verificación 10, reserva 20 USD |
| D6 | Verificador de email | Posponer a Fase 3 o contratar un pack pequeño |
| D7 | Opportunity Score legado | Ocultar en Fase 2 y dejar de calcularlo en Fase 6 (recomendado) |
| D8 | Dependencia `libphonenumber` | No (tabla propia, recomendado) o sí (más preciso, excepción a "sin dependencias") |
