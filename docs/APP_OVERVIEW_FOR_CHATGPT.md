# APP OVERVIEW FOR CHATGPT — Business Leads Intelligence ("LeadScope")

> Documento autocontenido para que otro modelo de IA (ChatGPT u otro) entienda la aplicación **sin inspeccionar el repositorio**.
> Fecha de la auditoría: **2026-11-30** · Rama `master`, commit `2502e21` · Autor: auditoría asistida por Claude Code.
> Fuente: lectura directa del código (`app/Modules/*`, `config/*`, migraciones, `resources/js`), de la documentación existente (`docs/*`),
> ejecución de la suite de tests y consultas **solo lectura** a la base de datos de desarrollo. No se modificó código, configuración ni datos.

## Leyenda de estados

| Etiqueta | Significado |
|---|---|
| **[VERIFICADO]** | Implementado y verificado: código leído **y** cubierto por tests que pasan (y/o con uso real registrado en la BD de desarrollo). |
| **[PARCIAL]** | Implementado parcialmente: existe pero con limitaciones funcionales relevantes, o solo para un país/caso. |
| **[CONFIG-NO-VERIFICADO]** | Código y configuración presentes, pero sin evidencia de uso real contra el proveedor (solo tests con HTTP simulado). |
| **[NO IMPLEMENTADO]** | No existe en el código. |
| **[PROPUESTA]** | Propuesta futura (ver `NEW_FEATURES_PROPOSAL.md` / `IMPLEMENTATION_ROADMAP.md`). |

---

## 1. Nombre y propósito

- **Nombre técnico:** *Business Leads Intelligence* (nombre de UI/README: *LeadScope*). Repositorio `Agent-leads`.
- **Propósito actual:** descubrir negocios locales (Google Places), analizar su **sitio web** (rendimiento, seguridad pasiva, SEO, móvil,
  accesibilidad, conversión), convertir los hallazgos en **oportunidades comerciales** puntuadas de forma determinista, generar **informes PDF**
  y **borradores de correo** comercial con Claude, con revisión humana y controles de cumplimiento antes de enviar por SMTP.
- **Origen:** la aplicación fue construida para **Solutiontec (Italia)** con primer objetivo *"Ristoranti a Roma"*. La configuración por defecto
  sigue siendo italiana (idioma `it`, país `IT`, ciudad `Roma`, moneda `EUR`, plantillas de correo italianas, remitente y BCC `@solutiontec.it`,
  detección de *Partita IVA*, cumplimiento basado en el art. 130 del *Codice Privacy* italiano).
- **Nuevo propietario/objetivo:** **Astra Nexus** (desarrollo de software, Bolivia) quiere convertirla en su sistema principal de adquisición
  de clientes B2B en Bolivia, Sudamérica, México/Centroamérica, España y Europa. **Esto aún no está reflejado en el código** (ver §16–18).

## 2. Problema empresarial que resuelve (hoy)

Encontrar pequeños negocios locales con **sitios web deficientes o inexistentes**, demostrar el problema con **evidencia medida**
(PageSpeed, cabeceras, TLS, SEO…) y abordarlos con un correo personalizado que ofrezca servicios web/IA.
**No resuelve todavía**: identificar empresas medianas/grandes por capacidad de compra, encontrar personas decisoras, prospección multicanal,
seguimiento comercial (pipeline/CRM), ni medir conversión real (respuestas, reuniones, contratos).

## 3. Arquitectura general

**Monolito modular** Laravel 13 (17 módulos en `app/Modules/<Módulo>`, registrados en `config/modules.php`) + SPA ligera Vue 3/Inertia.

- Controladores finos → servicios de aplicación → modelos/DTOs/enums de dominio.
- **Todo proveedor externo pasa por** `Integrations\Application\IntegrationHttpClient` (timeouts, rate limit local por proveedor, reintentos con
  backoff y `Retry-After`, logs saneados en `integration_logs`, contabilidad en `provider_usage_logs`).
- **Trabajo largo en colas** (driver `database`; colas `emails, ai, analysis, discovery, reports`), con seguimiento en `tracked_processes` (`ProcessTracker`).
- **Comunicación entre módulos por eventos** (`DiscoveryCompleted`, `WebsiteAnalysisCompleted`, `AiAnalysisCompleted`, `AssessmentCompleted`,
  `OpportunityAnalysisCompleted`, `EmailDeliveryEvent`) y por contratos (`AssessmentReader`, `EvidenceContributor`, `CommunicationEligibilityInterface`).
- **Principio "núcleo determinista, IA en el borde"**: las puntuaciones las calcula código; Claude solo interpreta evidencia con salida JSON Schema validada dos veces.
- **Restricciones del proyecto (no negociables, `CLAUDE.md`)**: sin Docker, Redis ni Horizon; cola en BD; caché en ficheros; nunca secretos en código/ajustes/logs/props;
  nunca inventar datos; emails con aprobación humana + elegibilidad de Compliance re-evaluada justo antes de enviar.

## 4. Tecnologías

| Capa | Tecnología (versión declarada) |
|---|---|
| Backend | PHP ^8.3 (docs: 8.4), Laravel ^13.17, Inertia-Laravel ^3.7, DomPDF ^3.1 (`barryvdh/laravel-dompdf`), `symfony/html-sanitizer` ^8.1 |
| Base de datos | MySQL 8 (utf8mb4); tests en BD separada `leads_intelligence_testing` |
| Colas / caché | `database` / `file` (sin Redis) |
| Frontend | Vue ^3.5, `@inertiajs/vue3` ^3.11, Bootstrap ^5.3.8, Chart.js ^4.6, Leaflet ^1.9 (teselas OpenStreetMap), `lucide-vue-next`, axios; Vite |
| Tests | PHPUnit ^12.5, Vitest; Pint para formato. **Ejecutados el 2026-11-30: 306/306 tests PHP (10 682 aserciones) y 58/58 Vitest pasan** (HTTP simulado) |
| Idiomas UI | es / it / en (`lang/*.json`) |
| Despliegue documentado | Ubuntu + Nginx + PHP-FPM + MySQL + Supervisor/systemd + cron (`docs/DEPLOYMENT.md`) |
| Proveedores | Google Places API (New), Google PageSpeed Insights v5, Anthropic Claude Messages API, Google Web Risk (opcional), DNS-over-HTTPS (opcional), SMTP |

## 5. Estructura de módulos

```
app/Modules/
  Core  Users  Settings  Integrations          ← plataforma
  Leads  Discovery                               ← empresas y descubrimiento
  WebsiteAnalysis  Assessments                   ← análisis web (PageSpeed + motor de evaluaciones)
  SecurityAssessment  TechnicalAssessment        ← analizadores
  AIAnalysis  Scoring  CommercialOpportunity     ← interpretación y priorización
  Reports  Compliance  Outreach  Dashboard       ← salida comercial
```

Cada módulo: `Domain/ Application/ Infrastructure/ Jobs/ Events/ Listeners/ Console/ Database/ Presentation/ Providers/ Tests/`.

## 6. Descripción de cada módulo

| Módulo | Responsabilidad | Estado |
|---|---|---|
| **Core** | Registro de módulos, correlation id, `ActivityLogger`, `AuditLogger`, `ProcessTracker`, permisos, envoltorio JSON, consola de errores, comando `app:reset-lead-data` | [VERIFICADO] |
| **Users** | Login por sesión (rate-limited), roles Administrator / Analyst / Reviewer, gestión de usuarios, `users:create-admin`, idioma por usuario | [VERIFICADO] |
| **Settings** | Ajustes clave/valor por grupo (`general, discovery, ai, website_analysis, email`) validados y auditados; nunca secretos | [VERIFICADO] |
| **Integrations** | `IntegrationHttpClient`, `UsageRecorder` (límites mensuales), clientes Places / PageSpeed / Claude / Web Risk / DoH / test SMTP, página `/integrations` | [VERIFICADO] (Web Risk y DoH: [CONFIG-NO-VERIFICADO]) |
| **Leads** | Ficha de empresa: `companies`, contactos con procedencia, fuentes con caducidad, notas, historial de estado comercial, favoritos; normalizador y detector de duplicados; retención de datos del proveedor | [VERIFICADO] |
| **Discovery** | Búsquedas en Google Places (Text Search paginado hasta 60, Nearby Search con subdivisión de círculo saturado), ciudades sembradas (IT, ES, BO), mapa Leaflet, resolución de posibles duplicados, "Provider Benchmark", barra de búsquedas en curso | [VERIFICADO] (un solo proveedor) |
| **WebsiteAnalysis** | Cadena PageSpeed móvil + escritorio, inspección de homepage, extracción de emails y *Partita IVA*, hallazgos por reglas, protección SSRF, historial y comparación | [VERIFICADO] (extracción de ID fiscal: [PARCIAL], solo Italia) |
| **Assessments** | Motor genérico de evaluaciones (ejecuciones, analizadores aislados, hallazgos normalizados, score, historial, diff, cancelación/reintento) | [VERIFICADO] |
| **SecurityAssessment** | 7 analizadores pasivos: TLS, cabeceras HTTP, cookies, DNS/correo (SPF, DMARC, DKIM por selectores, CAA, MX), exposición de información, contenido mixto/SRI, reputación (Web Risk) | [VERIFICADO] (reputación y DNSSEC: [CONFIG-NO-VERIFICADO]) |
| **TechnicalAssessment** | 8 analizadores: rendimiento (reutiliza PageSpeed), SEO técnico, móvil, accesibilidad, contenido, tecnologías, conversión/reservas, GDPR (privacidad/cookies) | [VERIFICADO] (móvil sin navegador headless: [PARCIAL]) |
| **AIAnalysis** | Definiciones versionadas para Claude: `website_findings`, `business_opportunities`, `executive_summary`, `email_generation`, `commercial_report`, `commercial_opportunity`; paquete de evidencia con ids citables; validación de esquema y semántica | [VERIFICADO] (47 análisis reales en BD dev) |
| **Scoring** | Website Score y Opportunity Score (legado) + perfiles `security`, `technical`, `business_opportunity` con pesos editables y versionados; cobertura | [VERIFICADO] |
| **CommercialOpportunity** | Catálogo editable de 18 servicios y 18 señales (DSL JSON), detector de señales con lógica trivalente, recomendador de servicios, *Business Opportunity Score*, listado priorizado, resumen IA | [VERIFICADO] |
| **Reports** | PDF (DomPDF) con snapshot de datos: Website Analysis, Business Opportunity, Executive Summary, Consolidated; it/es/en | [VERIFICADO] por tests; 0 informes generados en BD dev |
| **Compliance** | Elegibilidad de comunicación (opt-out, supresión, base legal opcional), consentimientos, revisiones legales, enlace firmado de baja | [VERIFICADO] (solo canal email) |
| **Outreach** | Plantillas versionadas, compositor con autosave/versiones, asistente IA (2 pasadas), revisión humana con regla de 4 ojos, cola de envío SMTP idempotente, historial de entregas | [VERIFICADO] por tests; **0 envíos reales** en BD dev |
| **Dashboard** | KPIs reales, embudo, distribuciones, actividad, procesos, notificaciones | [VERIFICADO] |

## 7. Funcionalidades existentes (resumen)

1. Búsqueda de negocios por ciudad/área (círculo en mapa), tipo de negocio (tabla de 37 tipos de Google o texto libre), país (IT, ES, BO, FR, DE, PT). [VERIFICADO]
2. Deduplicación al importar (place_id, dominio + teléfono/nombre/proximidad, teléfono + nombre similar, mismo nombre ≤ 50 m) con revisión humana de casos dudosos. [VERIFICADO]
3. Ficha de empresa con pestañas: Overview, Business, Analysis, Findings, Security, Technical, Commercial Opportunities, Reports, Sources & History. [VERIFICADO]
4. Análisis web PageSpeed (lab + CrUX) y comprobaciones de homepage. [VERIFICADO]
5. Evaluaciones de seguridad pasiva y técnica, con score, confianza, cobertura e historial/diff. [VERIFICADO]
6. Señales de oportunidad → servicios recomendados → *Business Opportunity Score* (Alta/Media/Baja/No priorizada). [VERIFICADO]
7. Análisis IA con evidencia trazable y resumen comercial. [VERIFICADO]
8. Informes PDF. [VERIFICADO por tests]
9. Compositor de correo + generación IA + revisión humana + elegibilidad + envío SMTP con baja en un clic. [VERIFICADO por tests, sin envío real]
10. Página de integraciones con estado, uso mensual y coste IA estimado. [VERIFICADO]
11. Gestión de usuarios/roles, ajustes, auditoría, consola de errores y jobs fallidos. [VERIFICADO]

## 8. Flujo completo de funcionamiento

1. **Discovery**: el analista abre el modal de búsqueda (ciudad, círculo, tipo, máx. resultados ≤ 60) → `DiscoveryService` comprueba proveedor y
   **límite mensual de peticiones** → `RunDiscoveryJob` (cola `discovery`) → `GooglePlacesAdapter` → cada lugar pasa por `DuplicateDetector`
   → `CompanyService::upsertFromProvider` (crear / fusionar / dejar como posible duplicado) → `DiscoveryCompleted`.
2. **(Opcional, desactivado por defecto)** análisis automático de empresas nuevas (`discovery.auto_analyze_new_companies=false`).
3. **WebsiteAnalysis** (manual o "Ejecutar todos los análisis"): `Prepare` (fetch SSRF-seguro de la homepage, extracción de email/IVA, inspección)
   → PageSpeed móvil → PageSpeed escritorio → `Finalize` (normaliza métricas, hallazgos por reglas) → `WebsiteAnalysisCompleted`.
4. Listeners de `WebsiteAnalysisCompleted`: Scoring (Website/Opportunity Score), AIAnalysis (3 análisis IA si `ai.auto_run_after_website_analysis=true`,
   valor por defecto), TechnicalAssessment (evaluación técnica).
5. **SecurityAssessment** (con "Run all" o manual) → `AssessmentCompleted` → `RecalculateOpportunityJob`.
6. **CommercialOpportunity**: hechos de la empresa + evaluaciones → señales → servicios → *Business Opportunity Score* (sin duplicados por hash de entradas).
7. **(Opcional)** resumen comercial IA y/o informe PDF.
8. **Outreach**: "Preparar email" → borrador desde plantilla; el asistente IA redacta el correo (2 pasadas: redactor + "especialista en marketing")
   con estructura fija → el analista edita → solicita revisión → revisor aprueba (4 ojos) → Compliance evalúa → admin envía → `SendEmailJob`
   re-evalúa elegibilidad → SMTP con `List-Unsubscribe` → registro de entrega/eventos. Estado comercial de la empresa se actualiza manualmente.

## 9. Integraciones y APIs externas

| Proveedor | Uso | Clase | Estado | Contabilidad de coste |
|---|---|---|---|---|
| Google Places API (New) | Text Search, Nearby Search, Place Details (field masks) | `Integrations/Infrastructure/GooglePlaces/GooglePlacesClient.php`, `Discovery/Infrastructure/Providers/GooglePlacesAdapter.php` | [VERIFICADO] (10 peticiones reales en BD dev; 3 peticiones/56 empresas en la prueba real de Madrid según `implementation-report.md`) | Solo **número de peticiones**; sin coste en USD ni distinción de SKU |
| Google PageSpeed Insights v5 | Lighthouse móvil/escritorio + CrUX | `.../PageSpeed/PageSpeedClient.php` | [VERIFICADO] (141 peticiones reales) | Peticiones (API gratuita con cuota) |
| Anthropic Claude (Messages API, `anthropic-version: 2026-10-21`, Structured Outputs) | Análisis IA, correos, resumen comercial | `.../Anthropic/ClaudeClient.php` + builder/parser/validator/exception handler | [VERIFICADO] (≈1,44 M tokens de entrada y ≈0,56 M de salida registrados; coste estimado ≈ 5,55 USD según la tabla de precios de `config/anthropic.php`) | Tokens + USD estimado con tabla de precios **local** (debe mantenerse a mano) |
| Google Web Risk | Reputación del dominio | `.../WebRisk/WebRiskClient.php` | [CONFIG-NO-VERIFICADO] (sin clave) | Peticiones |
| DNS-over-HTTPS | DNSSEC | `.../Dns/DnsOverHttpsClient.php` | [CONFIG-NO-VERIFICADO] (desactivado) | — |
| SMTP (Laravel Mail) | Envío de correos | `Outreach/Jobs/SendEmailJob.php` | [CONFIG-NO-VERIFICADO] en real: el `.env` de desarrollo apunta a un sandbox de pruebas (Mailtrap); 0 entregas registradas | — |
| OpenStreetMap (teselas) | Mapa en el navegador | Leaflet en frontend | [VERIFICADO] | Gratis; sujeto a la política de uso de teselas de OSM |
| GeoNames (datos estáticos) | Ciudades IT/ES/BO sembradas | `Discovery/Database/Data/cities.csv.gz` | [VERIFICADO] | CC BY 4.0 |

**No existen** integraciones con: OpenStreetMap Overpass/Nominatim, registros mercantiles, directorios, LinkedIn, WhatsApp, proveedores de
enriquecimiento (Hunter, Apollo…), verificadores de email, CRM externos, buzón IMAP (respuestas), webhooks de rebotes/ESP, portales de licitaciones,
noticias, ofertas de empleo, Wappalyzer/BuiltWith. [NO IMPLEMENTADO]

## 10. Modelos y relaciones principales (BD)

```mermaid
erDiagram
  companies ||--o{ company_sources : "procedencia (proveedor, campos, expires_at)"
  companies ||--o{ company_contacts : "email/phone/website/contact_form + source"
  companies ||--o{ company_notes : ""
  companies ||--o{ company_status_history : ""
  companies ||--o{ website_analyses : ""
  website_analyses ||--o{ website_analysis_runs : "mobile/desktop"
  website_analyses ||--o{ website_metrics : ""
  website_analyses ||--o{ website_findings : "rules/ai"
  companies ||--o{ assessments : "security/technical"
  assessments ||--o{ assessment_findings : ""
  assessments ||--o{ assessment_analyzer_runs : ""
  companies ||--o{ opportunity_analyses : "is_latest"
  opportunity_analyses ||--o{ opportunity_signals : ""
  opportunity_analyses ||--o{ opportunity_services : ""
  companies ||--o{ ai_analyses : ""
  ai_analyses ||--|| ai_analysis_results : ""
  companies ||--o{ score_results : ""
  companies ||--o{ reports : ""
  reports ||--o{ report_versions : "snapshot + PDF"
  companies ||--o{ email_drafts : ""
  email_drafts ||--o{ email_draft_versions : ""
  email_drafts ||--o{ email_approvals : ""
  email_drafts ||--o{ email_deliveries : "idempotency_key"
  email_deliveries ||--o{ email_delivery_events : ""
  discovery_runs ||--o{ discovery_queries : ""
  discovery_runs ||--o{ discovery_results : ""
```

**Tabla `companies` (campos clave):** `name, normalized_name, business_category, description, website, website_domain, phone, phone_normalized, email,
formatted_address, street, city, area, region, postal_code, country, latitude, longitude, google_place_id (único), business_status, rating, ratings_count,
commercial_status, website_score, opportunity_score, assigned_to, vat_number (+ vat_source…), last_email_sent_at, last_enriched_at, last_analyzed_at`.

**No existen** columnas/tablas para: tamaño de empresa, nº de empleados, nº de sucursales, grupo/matriz, sector normalizado (más allá del tipo de Google),
identificador fiscal no italiano (NIT, RUC, RUT, CUIT, CNPJ, NIF…), redes sociales como entidad, **personas de contacto** (nombre, cargo, LinkedIn),
oportunidades/deals con importe, actividades/tareas/reuniones, conversaciones entrantes, campañas o secuencias. [NO IMPLEMENTADO]

Otras tablas: `users, settings, activity_logs, audit_logs, tracked_processes, integration_logs, provider_usage_logs, discovery_cities, score_profiles,
score_rules, score_factors, ai_prompt_versions, commercial_services, opportunity_signal_definitions, opportunity_signal_service, consent_records,
legal_reviews, suppression_entries, opt_out_records, email_templates, email_template_versions, email_attachments` + tablas Laravel (`jobs`, `failed_jobs`…).

## 11. Cómo se buscan empresas

- **Un único proveedor**: Google Places API (New) (`config/discovery.php → providers`). La interfaz `DiscoveryProviderInterface` + `HasPersistencePolicy`
  permite añadir otros sin tocar el resto (documentado en `docs/INTEGRATIONS.md`). [VERIFICADO]
- Modos: *Text Search* (`textQuery` = tipo o texto libre + ciudad; paginado 20×3 = máx. 60; con círculo se usa `locationRestriction`) y
  *Nearby Search* "todos los tipos" (máx. 20 por petición; si el círculo está saturado se divide en 6 subcírculos).
- Field mask de búsqueda: id, nombre, dirección y componentes, ubicación, tipos, estado, teléfonos, web, URL de Maps, rating y nº de reseñas.
- Filtros: excluir cerrados, rating mínimo (API), solo con web.
- Límite de coste: `GOOGLE_PLACES_MONTHLY_REQUEST_LIMIT` (por defecto 2000 **peticiones**/mes), comprobado antes de encolar.
- Retención: solo `place_id` indefinido; snapshot mínimo y campos cacheados se purgan a los 30 días (`leads:enforce-source-retention`).
- **Sesgo actual**: los 37 tipos predefinidos son de comercio local B2C (restaurante, bar, dentista, peluquería…). No hay tipos para industria,
  logística, constructoras, distribuidoras, universidades, etc. (aunque se puede escribir texto libre). La puntuación *Business Fit* favorece
  restaurantes (90) y hoteles (80); el resto vale 50.

## 12. Cómo se analizan los negocios

El análisis es **casi exclusivamente del sitio web**:

- **WebsiteAnalysis**: PageSpeed (performance, accessibility, best-practices, SEO; LCP, FCP, CLS, TBT, SI, TTFB, TTI; CrUX p75), inspección de homepage
  (HTTPS/HSTS, cabeceras, title/meta, viewport, enlaces tel:/mailto:/formularios/contacto/reservas/WhatsApp), hallazgos deterministas.
- **SecurityAssessment** (pasivo, no es un pentest): TLS/certificado/protocolos, cabeceras (CSP, HSTS, XFO…), cookies, SPF/DMARC/DKIM/MX/CAA,
  exposición de versiones y reglas EOL con fuente, contenido mixto/SRI, reputación (Web Risk si hay clave). Límite ≤ 15 peticiones/evaluación y ≤ 20/min por dominio.
- **TechnicalAssessment**: rendimiento, SEO técnico (canonical, robots, sitemap, OG, Schema.org/LocalBusiness), móvil, accesibilidad básica, calidad de
  contenido, **tecnologías** (~35 huellas propias en `config/technologies.php`: WordPress, Joomla, Drupal, Wix, Squarespace, Webflow, Shopify,
  WooCommerce, PrestaShop, Magento, React, Vue, Angular, Next, Nuxt, Laravel, PHP, ASP.NET, servidores, CDN, analítica…), conversión/reservas, GDPR.
- **AIAnalysis**: Claude interpreta la evidencia (hallazgos, oportunidades, resumen ejecutivo). Las respuestas sin `evidence_ref` válido se descartan.
- **No se analiza**: tamaño o capacidad económica, actividad económica real, noticias, contrataciones, expansión, sucursales, presencia en redes,
  reputación de reseñas más allá de rating/nº reseñas, procesos internos, software de gestión que usa la empresa. [NO IMPLEMENTADO]

## 13. Cómo se calcula el potencial comercial

Tres indicadores deterministas coexisten (ninguno lo calcula la IA):

1. **Website Score** (0–100): Performance 25, SEO 20, Mobile 20, Security 15, Contactability 10, Best Practices/UX 10. Datos ausentes reducen la *cobertura*, no puntúan 0.
2. **Opportunity Score (legado, `companies.opportunity_score`)**: debilidad web 30, problemas técnicos 20, oportunidades IA evidenciadas 15,
   presencia web 10, contactabilidad 10, confianza de datos 10, encaje de categoría 5.
3. **Business Opportunity Score** (`opportunity_analyses`): Business Fit 20 (por categoría de Google), Technical Needs 30 (señales × confianza × relevancia),
   Commercial Potential 25 (suma del "valor comercial" configurable de los servicios recomendados, **no** estima presupuesto),
   Contactability 15 (email 25 + email verificado 15 + teléfono 25 + formulario 20 + red social 15), Data Confidence 10.
   Clasificación: ≥ 80 Alta, ≥ 60 Media, ≥ 40 Baja, resto No priorizada; sin dimensiones → Datos insuficientes.

**Limitación clave**: los tres miden "cuánto falla la web" + "si hay canal de contacto". **Ninguno mide capacidad de pago, tamaño ni probabilidad de compra.**
Un restaurante con web mala puntúa más que una constructora grande con web correcta.

## 14. Cómo se generan los correos

- Definición `email_generation` (prompt v3.0.1, esquema 2.0) en `AIAnalysis/Application/Definitions/EmailGenerationDefinition.php`.
- Prompt de sistema: "estratega senior de desarrollo de negocio B2B" de una agencia de software; **prioriza chatbots/agentes IA**, presencia digital,
  calidad/seguridad web y software a medida; elige 2–3 oportunidades; prohíbe inventar datos, afirmar hackeos o revelar detalles explotables.
- **Estructura fija** (decisión del propietario 2026-11-24): apertura, motivo, [sitio · GDPR · otros problemas = IA], pitch, pregunta, cierre;
  textos fijos en it/es/en. El texto fijo en español dice: *"Le escribimos para informarle de que hemos encontrado algunos problemas que están frenando su crecimiento."*
- **Dos pasadas** (generar/regenerar/cambiar enfoque): borrador + reescritura por "especialista en marketing" (≈ 2× tokens; desactivable).
- Acciones: generate, regenerate, improve_tone, shorter, personalize_findings, correct_language, change_approach (consultivo / valor / directo).
- Validación: emails/contacto inventados → análisis fallido; ids de evidencia nunca aparecen en el texto.
- Servicios ofrecidos por defecto en `Settings › AI › agency_services` (texto **en italiano**, orientado a webs, SEO local, seguridad y chatbots).
- Envío: solo por **email/SMTP**; límite diario por defecto 50; BCC interno; enlace de baja firmado; reintentos; sin seguimiento de aperturas/clics/respuestas.

## 15. Qué información se almacena

Empresas y su procedencia (fuente, campos, fechas, caducidad), contactos genéricos (email/teléfono/web/formulario) con fuente y URL de origen,
notas e historial de estado, resultados de análisis (métricas, auditorías, hallazgos, evaluaciones), análisis IA (prompt/versión, hash de entrada,
tokens, resultado validado y elementos descartados), puntuaciones con factores y razones, informes (snapshot + PDF en disco privado),
borradores/versiones/aprobaciones/entregas/eventos de email, registros de cumplimiento (consentimientos, revisiones legales, supresiones, bajas),
logs de integración (sin query string ni secretos), uso de proveedores, auditoría y actividad.
**No** se almacenan datos personales de personas físicas identificadas (nombres/cargos), salvo lo que contengan emails genéricos o notas.

## 16. Funcionalidades incompletas

| Elemento | Estado | Detalle |
|---|---|---|
| Adaptación a Astra Nexus / Bolivia / LatAm | [NO IMPLEMENTADO] | Defaults italianos (idioma, país, ciudad, EUR, marca Solutiontec, plantillas italianas, `agency_services` en italiano) |
| Identificadores fiscales LatAm/ES | [PARCIAL] | Solo *Partita IVA* italiana con dígito de control |
| Cumplimiento por jurisdicción | [PARCIAL] | Bases legales y textos referidos a GDPR/art. 130 italiano; analizador "GDPR" se aplica a cualquier web (también bolivianas) |
| Proveedores de descubrimiento adicionales | [NO IMPLEMENTADO] | Solo Google Places; la interfaz está lista |
| Personas de contacto / decisores | [NO IMPLEMENTADO] | |
| Verificación de email | [NO IMPLEMENTADO] | `verified_at` existe, pero solo se marca manualmente |
| Respuestas, rebotes, quejas | [NO IMPLEMENTADO] | Supresión con origen `bounce/complaint` existe pero solo manual; sin IMAP/webhooks |
| Secuencias de seguimiento | [NO IMPLEMENTADO] | Plantilla "follow-up" manual |
| Pipeline/CRM (deals, importes, actividades, reuniones) | [NO IMPLEMENTADO] | Solo 7 estados comerciales manuales |
| Canales LinkedIn / WhatsApp | [NO IMPLEMENTADO] | Solo se detecta si la web enlaza a WhatsApp/redes |
| Coste en USD de Places/PageSpeed | [NO IMPLEMENTADO] | Solo recuento de peticiones |
| Navegador headless (móvil real, webs JS) | [NO IMPLEMENTADO] | Pendiente según `implementation-report.md` |
| Reputación Web Risk / DNSSEC | [CONFIG-NO-VERIFICADO] | Sin clave / desactivado |
| Refresco de datos de Places por `place_id` | [NO IMPLEMENTADO] | `refresh_on_expiry=false` |

## 17. Limitaciones actuales

1. Diseñada para **micro-negocios B2C locales con web** (restaurantes en Roma); no para empresas medianas/grandes B2B.
2. **Un solo canal** (email) y **una sola fuente** (Google Places): cobertura limitada y coste por búsqueda.
3. **Sin medición de resultados comerciales**: el embudo termina en "Contactado/Convertido" manual; sin respuestas, reuniones, propuestas ni ingresos.
4. **Datos de uso real muy escasos**: la BD de desarrollo contiene 14 empresas (todas `IT`, restaurantes), 6 borradores y **0 envíos**. No hay evidencia de
   tasas de respuesta o conversión: cualquier afirmación sobre eficacia sería una hipótesis.
5. El mensaje comercial está centrado en "problemas de la web" y chatbots, no en problemas de negocio (inventario, pedidos, ERP, integraciones).
6. El tono del texto fijo ("hemos encontrado algunos problemas que están frenando su crecimiento") afirma un impacto que no se ha medido.
7. Límite de Places por peticiones, no por coste real por SKU; la tabla de precios de Claude es estática.

## 18. Problemas técnicos detectados

Ver `docs/CURRENT_STATE_AUDIT.md` para el detalle. Resumen: (a) defaults y marca italianos incrustados en ajustes y config;
(b) `GOOGLE_PLACES_LANGUAGE/REGION` y `PAGESPEED_LOCALE` globales (`it`), no por búsqueda; (c) analizador GDPR aplicado sin considerar jurisdicción;
(d) tres scores solapados (Website, Opportunity legado, Business Opportunity) que confunden; (e) `public/build` versionado en git (ruido en commits);
(f) sin captura de respuestas/rebotes, por lo que la lista de supresión depende de trabajo manual; (g) la contabilidad de costes no cubre Places en USD;
(h) `ai.auto_run_after_website_analysis=true` por defecto lanza 3 análisis IA por empresa analizada (coste automático);
(i) **posible conflicto con las políticas de Google Places**: nombre, dirección, teléfono, web y coordenadas obtenidos de Places se guardan
indefinidamente en `companies` (la purga solo borra payload, rating y nº de reseñas), mientras que las políticas solo permiten guardar `place_id`
indefinidamente y coordenadas ≤ 30 días — requiere validación jurídica/contractual.

## 19. Costes potenciales de las integraciones

Precios actuales y fuentes en `docs/DATA_SOURCES_AND_APIS.md`. Referencias (tarifas oficiales consultadas 2026-11-30):
Google Places Text/Nearby Search **Enterprise** 35 USD/1.000 peticiones (1.000 gratis/mes) — es el SKU que se factura hoy porque el field mask pide web/teléfono/rating;
Place Details 5–20 USD/1.000 según campos; PageSpeed Insights sin coste directo (cuota); Claude Opus 5.5 4/20 USD por MTok entrada/salida,
Sonnet 5.5 2/10, Haiku 5.5 0,10/0,50; Batch API −50 %. Observado en desarrollo (no extrapolable a producción):
≈ 47 análisis IA ≈ 5,55 USD estimados (≈ 0,12 USD/análisis de media con la tabla local); 141 peticiones PageSpeed (sin coste directo);
10 peticiones Places. **Orden de magnitud por empresa analizada completa** (estimación, no medición): 1–3 peticiones Places (compartidas entre
hasta 20 empresas), 2 PageSpeed, 3–5 llamadas Claude si la IA automática está activa (+2 por correo generado con doble pasada).

## 20. Diagrama de arquitectura

```mermaid
flowchart TB
  subgraph Browser
    UI[Vue 3 + Inertia + Bootstrap]
  end
  subgraph Laravel["Laravel 13 — monolito modular"]
    R[Rutas web + /api/v1] --> C[Controladores finos]
    C --> S[Servicios de aplicación por módulo]
    S --> DB[(MySQL 8)]
    S --> Q[(Cola database:<br/>discovery · analysis · ai · reports · emails)]
    Q --> W[Workers queue:work]
    W --> S
    S --> INT[Integrations: IntegrationHttpClient<br/>rate limit · retries · logs · usage]
    S -.eventos.-> S
  end
  UI --> R
  INT --> GP[Google Places API]
  INT --> PS[PageSpeed Insights]
  INT --> CL[Anthropic Claude]
  INT --> WR[Google Web Risk opc.]
  INT --> DOH[DNS-over-HTTPS opc.]
  W --> SMTP[SMTP]
  W --> WEB[Sitios web de terceros<br/>fetch SSRF-seguro]
  CRON[cron: schedule:run] --> W
```

## 21. Diagrama del flujo comercial actual

```mermaid
flowchart LR
  A[Búsqueda Places<br/>ciudad + tipo] --> B[Empresas<br/>dedupe]
  B --> C{¿Tiene web?}
  C -- sí --> D[PageSpeed + homepage<br/>+ seguridad + técnico]
  C -- no --> E[Señal: sin web]
  D --> F[Señales → servicios<br/>Business Opportunity Score]
  E --> F
  F --> G[IA: hallazgos, oportunidades,<br/>resumen]
  G --> H[Borrador email IA<br/>2 pasadas]
  F --> P[Informe PDF opcional]
  H --> I[Revisión humana<br/>4 ojos]
  I --> J{Compliance:<br/>opt-out · supresión · base legal opc.}
  J -- elegible --> K[Envío SMTP<br/>re-chequeo]
  K --> L[Estado comercial manual:<br/>Contactado / Seguimiento / Convertido]
  J -- bloqueado --> X[No se envía]
```

## 22. Glosario

| Término | Significado en el proyecto |
|---|---|
| **Company / expediente** | Registro de empresa (`companies`) con fuentes, contactos, notas, historial |
| **Source / procedencia** | Fila de `company_sources`: qué proveedor aportó qué campos, cuándo y hasta cuándo pueden guardarse |
| **Discovery run** | Ejecución de búsqueda en un proveedor, con consultas y resultados |
| **ConfirmedMatch / PossibleMatch / DifferentCompany** | Clasificación del detector de duplicados |
| **Website analysis** | Ejecución PageSpeed + homepage para una empresa |
| **Assessment** | Evaluación genérica (tipo `security` o `technical`) con analizadores, hallazgos, score, cobertura y confianza |
| **Analyzer** | Unidad de comprobación de un assessment; puede terminar `completed / not_available / not_configured / error` |
| **Finding** | Hallazgo con código, severidad, confianza, evidencia y recomendación |
| **Coverage** | % del peso de un score que pudo evaluarse con datos reales |
| **Signal** | Necesidad observable definida por una regla JSON (DSL) sobre hallazgos y hechos |
| **Service catalog** | Servicios que la empresa vende, con "valor comercial" relativo 0–100 configurable |
| **Business Opportunity Score** | Score 0–100 de 5 dimensiones; prioriza, no predice contratación |
| **Evidence package / evidence_ref** | Datos verificados enviados a Claude con ids citables; lo no citado se descarta |
| **Definition** | Tipo de análisis IA versionado (prompt + JSON Schema) |
| **Eligibility** | Resultado de Compliance: Blocked, Opted Out, Suppressed, Contact Found/Verified, Legal Review, Eligible |
| **Suppression / Opt-out** | Lista de no contactar por email/dominio / baja registrada (siempre bloquea) |
| **Four-eyes rule** | El autor de la última versión de un correo no puede aprobarla |
| **Tracked process** | Trabajo en segundo plano visible en el dashboard con progreso real o indeterminado |
| **Commercial status** | New, Interesting, In Review, Contacted, Follow Up, Converted, Discarded (manual) |

## 23. Rutas de código de referencia

- Registro de módulos: `config/modules.php`; convenciones: `app/Modules/Core/Providers/ModuleServiceProvider.php`
- Descubrimiento: `app/Modules/Discovery/Infrastructure/Providers/GooglePlacesAdapter.php`, `config/discovery.php`, `config/google_places.php`
- Duplicados: `app/Modules/Leads/Application/Services/DuplicateDetector.php`, `CompanyService.php`
- Análisis web: `app/Modules/WebsiteAnalysis/Application/Services/*`, seguridad SSRF en `.../Application/Security/*`
- Evaluaciones: `app/Modules/Assessments/*`, `app/Modules/SecurityAssessment/Application/Analyzers/*`, `app/Modules/TechnicalAssessment/Application/Analyzers/*`
- Oportunidades: `app/Modules/CommercialOpportunity/Application/*`, `config/commercial_opportunity.php`, `config/scoring.php`
- IA: `app/Modules/AIAnalysis/Application/Definitions/*`, `.../Services/EvidencePackageBuilder.php`, `app/Modules/Integrations/Infrastructure/Anthropic/*`, `config/anthropic.php`
- Correo: `app/Modules/Outreach/Application/*`, `app/Modules/Outreach/Jobs/SendEmailJob.php`
- Cumplimiento: `app/Modules/Compliance/Application/CommunicationEligibilityService.php`, `config/compliance.php`
- Ajustes por defecto: `app/Modules/Settings/Application/SettingsDefinition.php`
- Frontend: `resources/js/Pages/**`
