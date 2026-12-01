# Auditoría técnica y funcional del estado actual

> Fecha: 2026-11-30 · Commit auditado: `2502e21` (rama `master`, árbol limpio) · Alcance: todo el repositorio.
> Método: lectura de código y configuración, revisión de los 21 documentos de `docs/`, ejecución de tests, consultas **solo lectura** a la BD de desarrollo.
> Complementa a [`APP_OVERVIEW_FOR_CHATGPT.md`](APP_OVERVIEW_FOR_CHATGPT.md) (descripción) con juicio: qué funciona, qué falla y qué hay que corregir.

## 1. Veredicto ejecutivo

La aplicación es **técnicamente sólida y bien gobernada** (arquitectura modular limpia, trazabilidad, seguridad SSRF, IA con evidencia validada,
cumplimiento con revisión humana, 364 tests verdes), pero **comercialmente está apuntada al objetivo equivocado** para Astra Nexus:

- Está diseñada para encontrar **micro-negocios B2C locales en Italia** (restaurantes de Roma) cuya **web** funciona mal, y venderles una web/SEO/chatbot.
- Astra Nexus necesita encontrar **empresas medianas y grandes en Bolivia/LatAm** con **necesidades de software de gestión, integración y automatización**
  y capacidad de pago. Para eso faltan tres piezas: **(1) fuentes de empresas B2B, (2) señales de capacidad y de necesidad no-web, (3) personas
  decisoras y seguimiento comercial (pipeline)**.
- **No hay datos de resultados**: la BD de desarrollo tiene 14 empresas (todas italianas, restaurantes), 6 borradores y **0 correos enviados**.
  La eficacia comercial del sistema está **sin probar**.

La buena noticia: casi todo lo necesario se puede **añadir sobre la arquitectura existente** (interfaces de proveedor, motor de evaluaciones,
DSL de señales, catálogo editable, perfiles de scoring, eventos) sin reconstruir.

## 2. Inventario verificado

| Dimensión | Hallazgo |
|---|---|
| Módulos | 17 (`config/modules.php`) — Core, Users, Settings, Integrations, Leads, Discovery, WebsiteAnalysis, AIAnalysis, Scoring, Assessments, SecurityAssessment, TechnicalAssessment, CommercialOpportunity, Reports, Compliance, Outreach, Dashboard |
| Páginas Vue | Activity, Auth, Compliance, Dashboard, Discovery (Index/Show/Benchmark), Integrations, Leads (Index/Show/Form + 8 pestañas), Opportunities (Index/Catalog), Outreach (Index/Composer/Templates), Reports, Settings, System/Errors, Users, WebsiteAnalysis (Index/Compare) |
| Dependencias PHP de producción | 6 (Laravel, Inertia, DomPDF, html-sanitizer, tinker) — superficie mínima |
| Dependencias JS | 8 (Vue, Inertia, Bootstrap, Chart.js, Leaflet, lucide, axios, popper) |
| Tests | **PHPUnit 306/306 (10 682 aserciones), Vitest 58/58 — ejecutados 2026-11-30** |
| Colas | `discovery, analysis, ai, reports, emails` (+`default`) en driver `database` |
| Tareas programadas | `leads:enforce-source-retention` 03:15, `discovery:purge-expired-candidates` 03:30, `RetryFailedEmailJob` cada hora |
| Integraciones con clave en `.env` de desarrollo | Google Places, PageSpeed, Anthropic (SMTP apunta a un sandbox de pruebas). Web Risk sin clave; DoH desactivado |
| Datos en BD de desarrollo | 14 empresas (IT), 8 contactos (todos email extraído de la web), 2 búsquedas, 14 análisis web, 18 evaluaciones, 47 análisis IA (2 fallidos), 18 análisis de oportunidad (7 alta, 3 media, 2 baja), 6 borradores, **0 entregas**, 0 informes, 0 supresiones/opt-outs/consentimientos, 1 job fallido |
| Consumo registrado | Anthropic ≈ 1,44 M tokens entrada + 0,56 M salida ≈ **5,55 USD estimados** (tabla local); PageSpeed 141 peticiones; Places 10 peticiones |

## 3. Fortalezas (conservar)

1. **Arquitectura modular con extensibilidad real**: proveedores de descubrimiento por interfaz; analizadores por `AnalyzerInterface`; tipos de evaluación
   registrables; señales/servicios editables sin código; perfiles de scoring por config; contribuidores de evidencia para la IA.
2. **Disciplina con los datos**: procedencia por fuente con caducidad; "dato ausente ≠ cero" (cobertura); lógica trivalente en señales; IA solo con
   evidencia citable y descarte automático de lo no sustentado; prompts versionados con checksum.
3. **Seguridad**: protección SSRF muy completa (IPs privadas, DNS rebinding, redirecciones revalidadas, formatos numéricos/hex/octales), saneado HTML,
   secretos nunca en logs/props, auditoría, CSRF, roles y políticas.
4. **Gobernanza del email**: versiones, revisión con 4 ojos, elegibilidad re-evaluada justo antes del envío, idempotencia, baja firmada con `List-Unsubscribe`.
5. **Operación sin infraestructura extra**: encaja con el requisito de Ubuntu sin Docker/Redis.
6. **Control de coste básico**: límites mensuales por proveedor, rate limit local, field masks en Places, reutilización de resultados vigentes.

## 4. Hallazgos — problemas y riesgos

Severidad: **Alta** (bloquea el objetivo de Astra Nexus o puede causar daño), **Media** (reduce valor/calidad), **Baja** (higiene).

### 4.1 Encaje de negocio

| # | Sev. | Hallazgo | Evidencia | Recomendación |
|---|---|---|---|---|
| N1 | Alta | Marca y valores por defecto de **Solutiontec/Italia** | `SettingsDefinition.php`: `sender_company=Solutiontec`, `footer_email/always_bcc=info@solutiontec.it`, `footer_phone=06…`, `default_country=IT`, `default_city=Roma`, `currency=EUR`, `ai.output_language=it`, `agency_services` en italiano; `config/google_places.php` `language=it, region=IT`; plantillas italianas; logo `public/solutiontecicon.png` | Reconfigurar para Astra Nexus (Fase A, P0). Si no se cambia, el primer envío real saldría con marca y BCC de otra empresa |
| N2 | Alta | El modelo de oportunidad solo mide **debilidad de la web** + canal de contacto | `config/scoring.php`, `config/commercial_opportunity.php` (18 señales: todas web/SEO/seguridad/reservas/menú) | Añadir dimensiones de **capacidad** y **necesidad de negocio** (ver `LEAD_SCORING_MODEL.md`) |
| N3 | Alta | Catálogo de servicios orientado a webs y hostelería | `booking_system`, `qr_menu`, `ordering_system`, `multilingual_website`; `crm_development`/`custom_platform` existen pero ninguna señal los dispara salvo "hosted builder" | Rediseñar catálogo hacia ERP/CRM/integraciones/automatización/IA/modernización y señales de negocio |
| N4 | Alta | **Business Fit** premia restaurantes (90) y hoteles (80); todo lo demás 50 | `config/scoring.php → category_fit` | Sustituir por encaje por sector/tamaño del ICP de Astra Nexus |
| N5 | Alta | Taxonomía de descubrimiento = 37 tipos B2C de Google | `config/discovery.php → categories` | Añadir sectores B2B (industria, logística, constructoras, distribuidoras, clínicas, universidades…) y consultas de texto por sector |
| N6 | Alta | Cumplimiento modelado sobre **Italia** (art. 130 Codice Privacy) y analizador "GDPR" aplicado a cualquier país | `config/compliance.php → legal_bases`, `TechnicalAssessment/.../GdprAnalyzer.php` | Reglas por jurisdicción (ver `COMPLIANCE_AND_OUTREACH.md`); no mencionar GDPR a una empresa boliviana como si le aplicara |
| N11 | Alta | **Posible conflicto con las políticas de Google Places**: se persisten indefinidamente en `companies` nombre, dirección, teléfono, web y lat/lng obtenidos de Places; la purga diaria solo borra el payload de `company_sources` y `rating`/`ratings_count` | `Leads/Application/Services/SourceRetentionService.php` (`PROVIDER_CACHED_FIELDS = ['rating','ratings_count']`); políticas de Places API (verificadas 2026-11-30): solo `place_id` indefinido, lat/lng ≤ 30 días, prohibido *"copy and save business names, addresses, or user reviews"*. `docs/INTEGRATIONS.md` da a entender que el resto se cachea 30 días | **Requiere validación jurídica/contractual** (ver `COMPLIANCE_AND_OUTREACH.md` §3.3). Opciones: re-obtener datos de fuentes propias (web oficial, registros) con su procedencia y conservar de Places solo `place_id`; purgar lat/lng a 30 días; refrescar por `place_id` al mostrar |
| N7 | Media | Texto fijo del correo afirma un impacto no medido | `EmailGenerationDefinition::FIXED_TEXTS['es']['reason']`: "hemos encontrado algunos problemas que están frenando su crecimiento" | Reformular a observación verificable ("hemos revisado su web y observamos X") — coherente con la regla "no afirmar problemas no comprobados" |
| N8 | Media | El prompt del correo prioriza **chatbots IA** en casi todos los correos | `EmailGenerationDefinition::systemPrompt()` ("should normally be included") | Elegir la propuesta según la necesidad detectada y el sector, no por defecto |
| N9 | Media | Extracción de ID fiscal solo italiana | `ContactDetailsExtractor::isValidPartitaIva` | Añadir NIT (BO), RUC (PE, EC, PY), RUT (CL, UY), CUIT (AR), CNPJ (BR), NIT (CO), RFC (MX), NIF/CIF (ES) con validadores |
| N10 | Media | Ciudades sembradas solo IT, ES, BO; lista de países IT, ES, BO, FR, DE, PT | `config/discovery.php → countries`, `cities.csv.gz` | Añadir PE, CL, AR, BR, PY, UY, CO, EC, VE, MX (GeoNames, misma licencia) |

### 4.2 Técnicos

| # | Sev. | Hallazgo | Evidencia | Recomendación |
|---|---|---|---|---|
| T1 | Media | **Tres scores solapados** (Website Score, Opportunity Score legado, Business Opportunity Score) | `companies.website_score`, `companies.opportunity_score`, `opportunity_analyses.score`; el filtro `opportunity` del listado usa el legado | Consolidar en Lead Score + Opportunity Score (ver modelo) y dejar Website Score como métrica técnica |
| T2 | Media | Idioma/región de Places y locale de PageSpeed **globales** | `GOOGLE_PLACES_LANGUAGE/REGION`, `PAGESPEED_LOCALE` (el propio informe de implementación lo señala) | Derivarlos del país/idioma de cada búsqueda |
| T3 | Media | Coste de Places/PageSpeed no se contabiliza en USD; límite por **peticiones** no por SKU. El field mask de búsqueda pide `websiteUri`, teléfonos y `rating` → cada búsqueda se factura en el **SKU Enterprise** (35 USD/1.000, 1.000 gratis/mes, tarifa oficial consultada 2026-11-30) | `UsageRecorder` solo recibe coste desde `ClaudeClient`; `config/google_places.php → field_masks.search` | Tabla de precios por SKU y presupuesto en USD; evaluar descubrimiento con *IDs Only* (gratis) + Place Details solo para `place_id` nuevos (ver `DATA_SOURCES_AND_APIS.md` A.1) |
| T4 | Media | Precios de Claude en tabla estática local | `config/anthropic.php → pricing` | Revisar periódicamente; registrar fecha de la tabla; contemplar descuentos de caché/batch |
| T5 | Media | **IA automática por defecto** tras cada análisis web (3 llamadas) | `ai.auto_run_after_website_analysis=true` | Ejecutarla solo para leads que superen un umbral de Lead Score (control de coste) |
| T6 | Media | Sin captura de **rebotes, quejas ni respuestas** | No hay IMAP, webhooks ni parsing de DSN; supresión `bounce/complaint` solo manual | Buzón IMAP de respuestas + webhooks del ESP (Fase A/E) |
| T7 | Media | Verificación de email inexistente | `company_contacts.verified_at` solo manual | Verificación por proveedor + clasificación de procedencia (ver `COMPLIANCE_AND_OUTREACH.md`) |
| T8 | Media | Sin entidad **persona** ni **sucursal/grupo** | Esquema de `companies`/`company_contacts` | Tablas `people`, `company_relationships`/`company_locations` (Fase C) |
| T9 | Baja | Webs renderizadas con JavaScript y layout móvil real no evaluables | `implementation-report.md` §14 (headless *Pending*) | Evaluar Playwright en el servidor solo si los falsos negativos lo justifican |
| T10 | Baja | `public/build` versionado en git | `git log --stat` (cada cambio de frontend regenera ~37 ficheros con hash) | Construir en el despliegue y excluirlo de git (decisión de despliegue) |
| T11 | Baja | Reputación (Web Risk) y DNSSEC nunca probados en real | sin clave / desactivado | Probar o retirar de la UI para no mostrar "no configurado" permanente |
| T12 | Baja | Detección de tecnologías con ~35 huellas propias | `config/technologies.php` | Suficiente para CMS/web; para ERP/CRM/herramientas SaaS hace falta otra fuente (ver `DATA_SOURCES_AND_APIS.md`) |
| T13 | Baja | Filtros del listado limitados | `CompanyIndexRequest`: país, ciudad, área, categoría, estado, oportunidad (legado), email/teléfono, web, fuente | Añadir sector, tamaño, puntuaciones nuevas, servicio, necesidad, canal |

### 4.3 Funcionalidades duplicadas, experimentales o sin uso

| Elemento | Situación |
|---|---|
| Opportunity Score legado vs Business Opportunity Score | Duplicado conceptual (T1) |
| `website_findings` por IA vs hallazgos deterministas + assessments | Solapamiento: tres capas de hallazgos sobre la misma web |
| Informes PDF | Implementados y probados por tests, **0 generados** en uso real |
| Envío de email | Implementado y probado por tests, **0 enviados** |
| Web Risk, DNSSEC (DoH) | Código listo, sin uso |
| Consentimientos / revisiones legales | Implementados; en modo por defecto (`require_legal_basis=false`) no intervienen |
| Filtros "Search type" y "Min. rating" | Retirados de la UI, la API los mantiene |
| Provider Benchmark | Página preparada para comparar proveedores, con un solo proveedor no aporta |
| `prototype/` | Prototipo de UI original conservado (no se ejecuta) |

## 5. Calidad de datos

- **Bien**: normalización de nombres/teléfonos E.164/dominios; dedupe con niveles; dominios sociales ignorados como señal; emails filtrados
  (placeholders, noreply, PEC, dominios ajenos); retención de datos de Google.
- **Falta**: país/idioma por búsqueda (T2), ID fiscal no italiano (N9), tamaño/sector normalizado, frescura por campo, procedencia por **campo**
  (hoy por fuente), registro de "fecha de verificación" automática, entidad persona.

## 6. Seguridad y privacidad

- Correcto: SSRF, secretos, logs saneados, autorización por permisos, PDFs privados, auditoría.
- A vigilar: el BCC interno por defecto es un buzón de otra empresa (N1); el texto legal y las bases legales son italianas (N6);
  el `.env` de desarrollo contiene claves reales (normal en local, **no** debe subirse — no está en git).

## 7. Costes y control

- Existen: límite mensual de peticiones por proveedor, rate limit, reutilización de análisis vigentes, field masks.
- Faltan: presupuesto en USD, coste por lead/oportunidad/cliente, alertas, ejecución de IA condicionada al valor del lead (T3–T5).

## 8. Pruebas

- Cobertura amplia de flujos (descubrimiento, duplicados, SSRF, analizadores, IA con fixtures, compliance, email, informes, dashboard).
- Todo con HTTP simulado: **no hay pruebas de contrato contra proveedores reales** (el informe de implementación documenta bugs que solo aparecieron en la prueba real).
  Recomendación: un comando `integrations:smoke` manual, con 1 llamada por proveedor y coste mínimo, a ejecutar tras cada despliegue.

## 9. Correcciones recomendadas (Fase A — "mejorar lo existente")

| Prioridad | Acción | Esfuerzo |
|---|---|---|
| P0 | Reconfigurar marca, remitente, BCC, teléfono, país, ciudad, idioma, moneda y `agency_services` para Astra Nexus; plantillas en español | Bajo (ajustes + seeders) |
| P0 | Reescribir textos fijos del correo (N7) y la priorización de chatbots (N8) con versión nueva del prompt | Bajo |
| P0 | Configurar dominio de envío propio con SPF/DKIM/DMARC y un buzón de respuestas antes de enviar nada real | Bajo (operación) |
| P0 | Desactivar IA automática general; activarla por umbral | Bajo |
| P1 | Idioma/región por búsqueda (T2); países y ciudades LatAm (N10) | Bajo-medio |
| P1 | Validadores de ID fiscal LatAm/ES (N9) | Medio |
| P1 | Sectores B2B en Discovery (N5) y catálogo de servicios/señales de negocio (N3) | Medio |
| P1 | Unificar scoring (T1) según `LEAD_SCORING_MODEL.md` | Medio |
| P1 | Captura de rebotes/respuestas (T6) | Medio |
| P2 | Coste USD por proveedor (T3/T4) | Bajo-medio |
| P2 | Reglas de cumplimiento por jurisdicción (N6) | Medio (requiere validación jurídica) |
| P3 | Headless (T9), `public/build` fuera de git (T10) | Medio / Bajo |

Detalle y orden de ejecución en [`IMPLEMENTATION_ROADMAP.md`](IMPLEMENTATION_ROADMAP.md).
