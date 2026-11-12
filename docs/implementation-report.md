# Informe de implementación — Security Assessment, Technical Assessment y Commercial Opportunity Analysis

Fecha: 2026-11-12 · Alcance: ampliación de la aplicación existente (no se reconstruyó nada).

## 1. Diagnóstico inicial

- Laravel 13 monolito modular (13 módulos en `app/Modules`, registrados en `config/modules.php`), Vue 3 + Inertia + Bootstrap 5.3,
  colas `database` (`emails, ai, analysis, discovery, reports`), caché `file`, MySQL 8, i18n es/it/en (`lang/*.json`).
- Línea base: **171 tests PHP y 46 tests Vitest pasando**.
- Funcionalidad ya existente y relevante:
  - **WebsiteAnalysis**: PageSpeed (mobile/desktop, métricas lab/field, audits), inspector de homepage, findings deterministas y
    **protección SSRF** (`UrlSafetyValidator`, `SafeHttpFetcher`: IPs privadas/reservadas, revalidación por redirección, DNS pinning).
  - **Scoring**: perfiles con pesos editables y versionados, `ScoreBreakdown` con cobertura (los datos ausentes no cuentan como cero).
  - **AIAnalysis**: definiciones versionadas con JSON Schema, evidencia con ids citables y post-validación.
  - **Reports** (snapshot + DomPDF it/es/en), **Compliance** (elegibilidad GDPR / art. 130), **Outreach** (revisión humana), **Dashboard**.
- Diferencias con la arquitectura propuesta en el requerimiento y cómo se resolvieron:
  - Security y Technical tienen el mismo ciclo de vida. Para no duplicar tablas/servicios se creó un **motor compartido `Assessments`**
    (tablas genéricas con columna `type`), y `SecurityAssessment` / `TechnicalAssessment` son módulos independientes que solo aportan
    analizadores, categorías y configuración.
  - El sistema de scoring se **extendió** (perfiles adicionales por configuración) en vez de crear uno nuevo.
  - El "Opportunity Score" existente se conserva; el **Business Opportunity Score** (5 dimensiones) es un indicador nuevo e independiente.

## 2. Funcionalidades existentes reutilizadas

| Existente | Uso en la ampliación |
|---|---|
| `UrlSafetyValidator` / `SafeHttpFetcher` / `DnsResolver` | Todas las peticiones de los analizadores (reforzados, ver §16) |
| Resultados de PageSpeed (`website_analyses`, `website_metrics`, `website_audits`, `AnalysisEvidenceBuilder`) | `PerformanceAnalyzer`, `MobileAnalyzer`, `AccessibilityAnalyzer` (contraste, tap targets). **No se hace ninguna llamada nueva a PageSpeed.** |
| `ScoreProfileRepository`, `ScoreBreakdown`, página Settings › Scoring | Perfiles `security`, `technical`, `business_opportunity` (pesos editables, versión) |
| `config/scoring.php → category_fit` | Dimensión Business Fit |
| AIAnalysis (cliente Claude, prompts versionados, validación) | Definición nueva `commercial_opportunity` + punto de extensión `EvidenceContributor` |
| Outreach (composer con IA + revisión humana) | Borrador de email en italiano: recibe ahora también la evidencia de oportunidades; sin cambios en el flujo de aprobación |
| Compliance (`CommunicationEligibilityInterface`) | Estado de elegibilidad mostrado junto a la oportunidad (solo lectura) |
| Reports (DomPDF, snapshot, versiones, traducciones) | Tipo nuevo `consolidated` |
| `ProcessTracker`, `ActivityLogger`, `AuditLogger`, `IntegrationHttpClient`, cola `analysis` | Jobs, trazabilidad, auditoría de cambios del catálogo, proveedores opcionales |

## 3. Nuevos módulos implementados

- **Assessments** (motor): ejecución, analizadores aislados, hallazgos normalizados, scoring determinista, historial, diff, lectura por contrato.
- **SecurityAssessment**: 7 analizadores pasivos (TLS/HTTPS, cabeceras, cookies, DNS y correo, exposición, contenido mixto, reputación).
- **TechnicalAssessment**: 7 analizadores (rendimiento, SEO técnico, móvil, accesibilidad, contenido, tecnologías, conversión y reservas).
- **CommercialOpportunity**: catálogo de servicios y señales editable, DSL de reglas, Business Opportunity Score, clasificación,
  recomendaciones, resumen IA, "ejecutar todos los análisis", listado priorizado.

Documentación: `security-assessment.md`, `security-methodology.md`, `technical-assessment.md`, `commercial-opportunity-analysis.md`,
`opportunity-scoring.md`, `architecture-extensions.md`, `testing-new-modules.md` (+ actualizaciones en README, MODULES, DATABASE,
QUEUES, INTEGRATIONS, TESTING).

## 4. Archivos creados (principales)

- `app/Modules/Assessments/**` (32 archivos): enums, DTOs, contratos, modelos, migración, factory, servicios (`AssessmentService`,
  `AssessmentRunner`, `AssessmentScoreCalculator`, `AssessmentComparator`, `EloquentAssessmentReader`, `AssessmentPresenter`,
  `AssessmentReportData`, `AssessmentEvidenceContributor`, `AnalysisContext`, `PoliteFetcher`, `WebResource`, `AssessmentTypeRegistry`),
  soporte (`HtmlDocument`, `TechnologyDetector`, `EvidenceLimiter`, `BaseAnalyzer`), job, evento, controlador, rutas, provider, tests y fixtures.
- `app/Modules/SecurityAssessment/**`: 7 analizadores, `CspPolicy`, 4 contratos, 4 DTOs, 4 adaptadores (`PhpDnsLookup`,
  `StreamTlsInspector`, `DohDnssecValidator`, `WebRiskReputationProvider`), provider, tests.
- `app/Modules/TechnicalAssessment/**`: 7 analizadores, `SiteSignals`, listener, provider, tests.
- `app/Modules/CommercialOpportunity/**`: 5 modelos, 2 DTOs, migración, 13 servicios de aplicación, job, evento, listener, comando,
  2 controladores, rutas api/web, provider, tests (unit, feature, end-to-end).
- `app/Modules/AIAnalysis/Application/Definitions/CommercialOpportunityDefinition.php`, `Domain/Contracts/EvidenceContributor.php`, `Domain/DTOs/EvidenceContribution.php`.
- `app/Modules/Integrations/Infrastructure/WebRisk/WebRiskClient.php`, `Infrastructure/Dns/DnsOverHttpsClient.php`.
- `app/Modules/Dashboard/Application/AssessmentMetrics.php`, `app/Modules/Reports/Presentation/Views/pdf/consolidated.blade.php`.
- Config: `assessments.php`, `security_assessment.php`, `technical_assessment.php`, `technologies.php`, `commercial_opportunity.php`, `webrisk.php`, `dns_over_https.php`.
- Frontend: `Pages/Leads/Partials/{AssessmentTab,CommercialTab,ReportsTab}.vue`, `Pages/Opportunities/{Index,Catalog}.vue`,
  `Components/assessments/{EvidenceList,AssessmentOverview}.vue`, `__tests__/assessments.spec.js`.
- Docs: los 7 documentos citados + este informe.

## 5. Archivos modificados (cambios compatibles)

| Archivo | Cambio |
|---|---|
| `config/modules.php`, `config/scoring.php`, `config/integrations.php`, `.env.example` | registro de módulos, perfiles de scoring, proveedores opcionales, variables nuevas |
| `WebsiteAnalysis/.../SafeHttpFetcher.php` | **corrección de un bug latente** (ver §16) + límites de tamaño/Accept opcionales, cabeceras múltiples |
| `WebsiteAnalysis/.../UrlSafetyValidator.php`, `UnsafeUrlException.php`, `FetchedPage.php` | refuerzo SSRF (IPs numéricas/hex/octales), distinción bloqueado/inaccesible, `Set-Cookie` múltiples |
| `Core/.../ProcessTracker.php` | `cancel()` |
| `Scoring/.../ScoreProfileRepository.php`, `ScoringController.php` | perfiles registrables por configuración |
| `AIAnalysis/...` (`EvidencePackageBuilder`, `DefinitionRegistry`, `AiAnalysisType`, `AiAnalysisController`) | contribuidores de evidencia, tipo `commercial_opportunity` |
| `Reports/...` (`Report`, `ReportService`, `ReportDataBuilder`, `ReportTranslations`, `report.blade.php`) | informe consolidado |
| `Dashboard/.../DashboardMetrics.php`, `Integrations/.../IntegrationStatusService.php` | indicadores nuevos, estado de proveedores |
| `resources/js/Pages/Leads/Show.vue`, `Dashboard/Index.vue`, `Settings/Index.vue`, `Layouts/navigation.js`, `utils/labels.js` | pestañas, "Ejecutar todos", indicadores, perfiles de scoring dinámicos, menú |
| `lang/es.json`, `lang/it.json` | +742 cadenas (UI, hallazgos, catálogo) |

No se modificaron las reglas de Compliance, el flujo de envío de emails, la configuración de producción ni `.env`.

## 6. Migraciones agregadas

- `2026_11_12_100000_create_assessment_tables` → `assessments`, `assessment_analyzer_runs`, `assessment_findings`.
- `2026_11_12_200000_create_commercial_opportunity_tables` → `commercial_services`, `opportunity_signal_definitions`,
  `opportunity_signal_service`, `opportunity_analyses`, `opportunity_signals`, `opportunity_services`.

Solo crean tablas nuevas (ninguna migración existente fue modificada). **Ejecutadas en desarrollo** (`php artisan migrate`) y
catálogo inicial cargado (`php artisan opportunities:sync-catalog`: 18 servicios, 18 señales).

## 7. Nuevos endpoints

`/api/v1`: `GET|POST companies/{c}/assessments`, `GET companies/{c}/assessments/{type}/latest`, `GET assessments/{uuid}`,
`POST assessments/{uuid}/cancel`, `POST assessments/{uuid}/retry`, `GET assessments/{from}/compare/{to}`, `GET assessment-findings/{id}`,
`GET opportunities`, `GET opportunity-analyses/{uuid}`, `GET|POST companies/{c}/opportunities`, `POST companies/{c}/opportunities/ai-summary`,
`POST companies/{c}/analyses/run-all`, `GET opportunity-catalog`, `POST opportunity-catalog/services`, `PATCH opportunity-catalog/services/{code}`,
`POST opportunity-catalog/signals`, `PATCH opportunity-catalog/signals/{code}`.
Web: `/opportunities`, `/opportunities/catalog`. Tipo de informe nuevo: `consolidated`. Tipo IA nuevo: `commercial_opportunity`.
Permisos reutilizados: `analysis.view`, `analysis.run`, `ai.run`, `reports.generate`; edición del catálogo: `settings.manage`.

## 8. Nuevos componentes frontend

Ficha del lead: pestañas **Security**, **Technical Analysis**, **Commercial Opportunities**, **Reports** (las existentes se mantienen;
"Sources & History" sigue siendo el historial), botón **Ejecutar todos los análisis** y opción **Informe consolidado**.
`AssessmentTab` (score, estado, cobertura, confianza, severidades, hallazgos con evidencias y recomendaciones, todas las comprobaciones,
analizadores, tecnologías, conversión, historial, diff entre ejecuciones, cancelar/reintentar), `CommercialTab` (score, clasificación,
fórmula y dimensiones, señales con evidencias, servicios, resumen IA, compliance separado, historial), `ReportsTab`,
`Opportunities/Index` (filtros y orden por score, nº de oportunidades, severidad, potencial, confianza, fecha), `Opportunities/Catalog`
(servicios y señales editables, regla JSON validada), `AssessmentOverview` en el Dashboard, perfiles de scoring nuevos en Settings.

## 9. Nuevos jobs y eventos

- Jobs (cola **`analysis`** existente, workers sin cambios): `RunAssessmentJob` (único por evaluación, reanudable), `RecalculateOpportunityJob`.
- Eventos: `AssessmentCompleted` (→ recálculo de oportunidades), `OpportunityAnalysisCompleted` (punto de extensión).
- Listener nuevo sobre el evento existente `WebsiteAnalysisCompleted` → evaluación técnica automática.

## 10. Integraciones incorporadas

- **Google Web Risk** (`WebRiskClient`, opcional; uso comercial permitido, a diferencia de Safe Browsing Lookup API).
- **DNS-over-HTTPS** para DNSSEC (`DnsOverHttpsClient`, opcional, **desactivado** por defecto por privacidad).
- Ambos vía `IntegrationHttpClient` (timeouts, reintentos, rate limit, logs saneados) y visibles en `/integrations`.
- **Qualys SSL Labs: no integrado** (sus condiciones de uso para análisis comercial de dominios de terceros deben revisarse antes).

## 11. Variables de entorno nuevas

`ASSESSMENT_HTTP_TIMEOUT`, `ASSESSMENT_DOMAIN_RATE_LIMIT`, `ASSESSMENT_REQUEST_BUDGET`, `SECURITY_ASSESSMENT_VALIDITY_DAYS`,
`SECURITY_TLS_PROBE_LEGACY`, `TECHNICAL_ASSESSMENT_VALIDITY_DAYS`, `TECHNICAL_ASSESSMENT_AUTO`, `OPPORTUNITY_AUTO_RECALCULATE`,
`GOOGLE_WEB_RISK_ENABLED`, `GOOGLE_WEB_RISK_API_KEY`, `DNS_OVER_HTTPS_ENABLED`, `DNS_OVER_HTTPS_ENDPOINT` (todas con valores por defecto
en `config/`; documentadas en `.env.example`; ninguna es obligatoria).

## 12. Tests implementados

| Suite | Tests |
|---|---:|
| `SecurityAssessment/Tests/Feature/SecurityAnalyzersTest` | 15 |
| `Assessments/Tests/Feature/SsrfProtectionTest` (37 destinos prohibidos + 6 escenarios) | 43 |
| `Assessments/Tests/Feature/AssessmentFlowTest` | 9 |
| `TechnicalAssessment/Tests/Feature/TechnicalAssessmentTest` | 6 |
| `CommercialOpportunity/Tests/Unit/SignalRuleEvaluatorTest` | 7 |
| `CommercialOpportunity/Tests/Feature/OpportunityAnalysisTest` | 8 |
| `CommercialOpportunity/Tests/Feature/EndToEndFlowTest` | 2 |
| `resources/js/__tests__/assessments.spec.js` (Vitest) | 5 |

Total: **90 tests PHP nuevos** + 5 Vitest. Detalle de escenarios cubiertos (§13.1–13.5): `docs/testing-new-modules.md`.

## 13. Resultado de los tests ejecutados

- `php artisan test`: **266 tests, 266 pasan** — los 171 tests previos siguen pasando (261 en la entrega + 5 de regresión de la prueba real)
- `npm test` (Vitest): **51 tests, 51 pasan** (46 previos + 5 nuevos)
- `vendor/bin/pint --test`: sin cambios pendientes · `npm run build`: compila sin errores
- Prueba de humo **real** (sin escribir en la BD) de los 14 analizadores contra `example.com` (dominio de documentación de IANA):
  todos completan y hacen 5 peticiones HTTP en total. Resultados coherentes y verificados a mano: TLS 1.3 válido, HTTP sin redirección a HTTPS,
  TLS 1.0/1.1 aceptados (comprobado el protocolo realmente negociado; el sitio está detrás de Cloudflare), SPF `-all`, DMARC `reject`,
  MX nulo, sin CAA, sin H1 (verificado en el HTML real), reputación `not_configured`, rendimiento `not_available` (sin PageSpeed).

### 13.1 Primera prueba real con claves (2026-11-12): restaurantes, centro de Madrid, radio 10 km

Ejecutada con Google Places, PageSpeed y Anthropic reales; todo registrado en la BD de desarrollo.

| Paso | Resultado |
|---|---|
| Discovery (Places Text Search, 3 peticiones) | 56 empresas creadas, 2 posibles duplicados pendientes de revisión, 51 con web |
| Seguridad pasiva | 51/51 completadas (media 88,4; mín. 67; máx. 100) |
| PageSpeed (≈100 peticiones) + análisis técnico | 49/51 webs; técnico 48 completados (media 66,8) |
| Fallos reales del sitio (no del sistema) | 1 web no accesible (error de conexión), 1 web sin contenido para Lighthouse (`NO_FCP`) |
| Oportunidad comercial | 56 calculadas: 20 alta, 28 media, 7 baja, 1 no priorizada |
| IA (Claude) | 18 análisis completados; el resto falló: primero por límites del esquema (corregido), después por **saldo agotado** en la cuenta de Anthropic |

Problemas que la prueba real destapó (los tests con HTTP simulado no podían verlos), todos corregidos con test de regresión:

1. **Descargas cortadas tras recibir cabeceras 4xx/5xx** (timeout o límite de tamaño): Laravel lanza `RequestException`, que `SafeHttpFetcher`
   no capturaba, y el analizador entero quedaba en error. Ahora se conservan estado y cabeceras reales, cuerpo vacío y `truncated`;
   `homepageHtml()` solo analiza respuestas 2xx con cuerpo (nunca una página de error).
2. **PageSpeed mataba el worker**: 2 intentos × 90 s + espera superaban el `timeout` del job (175 s). Los intentos dentro de la petición
   se ajustan ahora al presupuesto del job; el job reintenta más tarde (60 s / 180 s).
3. **Claude no conocía los límites del esquema** (`maxItems`, `maxLength`): la API no los admite y se quitaban sin más; las respuestas
   se rechazaban localmente y se perdían tokens. Ahora los límites retirados se añaden a la `description` de cada campo.
4. **Mensaje engañoso sin saldo**: un 400 por crédito agotado decía "revisa ANTHROPIC_MODEL y el esquema". Ahora lo explica.
5. **Textos de hallazgos sin traducir** (elegidos con operador ternario): 56 textos añadidos en es/it y un test que escanea los analizadores.
6. **Tests dependientes de `npm run dev`**: con Vite activo, Inertia SSR intentaba conectarse; SSR desactivado en `phpunit.xml`.

Pendiente tras la prueba: recargar crédito en Anthropic y relanzar la IA; `PAGESPEED_LOCALE=it` hace que los mensajes de Lighthouse
salgan en italiano también para webs españolas (configuración global).

## 14. Estado por funcionalidad

| Funcionalidad | Estado | Nota |
|---|---|---|
| Motor de evaluaciones (jobs, estados, cancelar, reintentar, antiduplicados, vigencia, historial, diff) | Implemented | |
| Protección SSRF reforzada + tests §13.2 | Implemented | |
| TLS/HTTPS (certificado, expiración, SAN, cadena, protocolo, cifrado, TLS 1.0/1.1) | Implemented | sin enumeración de cipher suites |
| Cabeceras de seguridad (presencia y valor, CSP permisiva) | Implemented | |
| Cookies (Secure, HttpOnly, SameSite, duración, sensibles vs funcionales) | Implemented | solo cookies de la respuesta final |
| DNS y correo (A/AAAA, MX, SPF, DMARC, CAA, DKIM por selectores conocidos) | Implemented | |
| DNSSEC | Partially Implemented | requiere activar el proveedor DoH (desactivado por privacidad) |
| Exposición de información (versiones, generator, errores, directory listing, security.txt, reglas EOL con fuente) | Implemented | reglas EOL revisadas a 2026-11, mantenerlas |
| Contenido mixto, terceros y SRI | Implemented | |
| Reputación (Google Web Risk) | Partially Implemented | código y tests listos; **sin API key**, nunca probado contra la API real |
| Security Score (determinista, configurable, versionado, cobertura, confianza) | Implemented | |
| Rendimiento técnico (reutiliza PageSpeed, CWV, diagnósticos Lighthouse) | Partially Implemented | funcional con datos de PageSpeed; **sin PAGESPEED_API_KEY** no hay datos reales |
| SEO técnico (meta, headings, canonical, robots, sitemap, OG, alt, Schema.org, LocalBusiness, enlaces rotos limitados) | Implemented | |
| Móvil (viewport, zoom, ancho fijo, tap targets de Lighthouse) | Partially Implemented | desbordamiento real del layout requiere navegador headless (Pending) |
| Accesibilidad básica (alt, labels, headings, lang, nombres accesibles, landmarks, tabindex, contraste vía Lighthouse) | Implemented | contraste propio sin Lighthouse: Pending |
| Contenido y calidad, tecnologías (confirmada/probable), conversión y reservas | Implemented | |
| Proveedor de navegador headless opcional | Pending | no se añadió dependencia pesada |
| Qualys SSL Labs | Blocked | revisión de condiciones de uso pendiente |
| Señales configurables (DSL, editor en la app, relevancia por categoría) | Implemented | |
| Catálogo de servicios editable desde la app | Implemented | |
| Business Opportunity Score (5 dimensiones, pesos versionados, fórmula visible) y clasificación | Implemented | |
| Recálculo automático, sin duplicados, trazabilidad hasta los hallazgos | Implemented | |
| Resumen comercial con IA (Claude) | Partially Implemented | implementado y testeado con respuestas simuladas; **sin ANTHROPIC_API_KEY** no probado en real |
| Borrador de email en italiano | Implemented (reutilizado) | composer existente de Outreach; sigue requiriendo revisión humana + Compliance |
| Compliance separado de la oportunidad | Implemented | reglas existentes sin cambios |
| Dashboard (indicadores reales) | Implemented | |
| Ficha del lead (Security, Technical, Commercial, Reports) | Implemented | historial en cada pestaña + "Sources & History" existente |
| Listado priorizado de oportunidades | Implemented | |
| Informe consolidado en italiano (10 secciones) | Implemented | PDF generado en el test end-to-end |
| Documentación | Implemented | |

## 15. API keys que todavía se necesitan

Ninguna es obligatoria para las comprobaciones de seguridad y técnicas (HTTPS, cabeceras, cookies, DNS, HTML funcionan sin claves).
Para la funcionalidad completa: `PAGESPEED_API_KEY` (rendimiento), `ANTHROPIC_API_KEY` (resumen comercial IA y borradores),
`GOOGLE_WEB_RISK_API_KEY` (reputación, opcional, revisar precios). Opcional sin clave: activar `DNS_OVER_HTTPS_ENABLED` para DNSSEC
(tras revisar la política de privacidad del resolvedor).

## 16. Riesgos identificados

- **Bug latente corregido en el código existente**: `SafeHttpFetcher` pasaba `CURLOPT_MAXFILESIZE` y `CURLOPT_PROTOCOLS` en la opción
  `curl`, que **Guzzle 8.3 (instalado) rechaza**. Toda descarga real de una web (incluido el análisis web existente) habría fallado. No se
  había detectado porque aún no se ha hecho ninguna llamada real y los tests usan `Http::fake`. Se sustituyó por las opciones equivalentes
  de Guzzle (`protocols`, `on_headers`, `progress`); el pinning DNS (`CURLOPT_RESOLVE`, permitido) se mantiene. Verificado con red real.
- Los analizadores hacen peticiones reales a webs de terceros (pasivas, limitadas: ≤ 15 peticiones/evaluación, ≤ 20/min por dominio).
  Con "Run all" o con el análisis automático tras el descubrimiento, revisar el volumen.
- Falsos positivos/negativos posibles en detección por palabras clave (menú, reservas, horarios) y en páginas renderizadas por JavaScript:
  mitigado con niveles de confianza y relevancia por categoría, pero conviene revisión humana antes de usar un hallazgo en una propuesta.
- Las reglas de versiones obsoletas (`config/technologies.php`) y los umbrales caducan: hay que mantenerlos.
- El worker de colas que está corriendo en desarrollo (`queue:work`) tiene el código antiguo en memoria: hay que reiniciarlo (ver §17).
- El Business Opportunity Score es un indicador de priorización: valores comerciales del catálogo y pesos son supuestos configurables, no datos de mercado.

## 17. Cómo ejecutar los nuevos análisis

```bash
php artisan migrate                      # ya ejecutado en desarrollo
php artisan opportunities:sync-catalog   # ya ejecutado (solo inserta lo que falte)
php artisan queue:restart                # para que el worker cargue las clases nuevas
php artisan queue:work database --queue=emails,ai,analysis,discovery,reports,default --tries=3 --timeout=180
```

En la ficha de un lead: **Ejecutar todos los análisis** (reutiliza resultados vigentes) o, en cada pestaña, *Run assessment*.
Resultados en las pestañas Security / Technical Analysis / Commercial Opportunities; listado priorizado en *Commercial Opportunities*;
catálogo en *Services & Signals*; informe en *Generate Report › Consolidated Assessment Report* (italiano por defecto).

## 18. Recomendaciones para la siguiente fase

1. Configurar las claves (PageSpeed y Anthropic primero) y hacer una prueba real de cada integración con 2–3 leads.
2. Revisar con el equipo comercial los valores del catálogo (`commercial_value`), prioridades de señales y pesos del Business Opportunity Score.
3. Calibrar los patrones de detección (`config/technical_assessment.php → patterns`) con una muestra real de restaurantes de Roma.
4. Evaluar un proveedor headless opcional (p. ej. un servicio externo vía `Integrations`) para layout móvil y contraste.
5. Programar revisiones periódicas de `config/technologies.php → version_rules`.
6. Valorar la vista de diff también para el análisis de oportunidades (hoy: historial de puntuaciones y señales por ejecución).
