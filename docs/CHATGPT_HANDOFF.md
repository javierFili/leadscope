# CHATGPT HANDOFF — Business Leads Intelligence → sistema de adquisición B2B de Astra Nexus

> Fecha: 2026-11-30 · Commit `2502e21`. Resumen ejecutivo para discutir y cuestionar con otro modelo de IA. Detalle en los documentos de §K.
> Convenciones: **[V]** implementado y verificado (código + tests verdes) · **[P]** parcial · **[NV]** configurado, no verificado en real · **[NI]** no implementado.
> Ninguna cifra de conversión aquí es un dato: **la app nunca ha enviado un correo real** (BD de desarrollo: 14 empresas italianas, 0 envíos).

## A. Qué hace hoy la aplicación

Descubre negocios locales en Google Places, analiza su **sitio web** (PageSpeed, seguridad pasiva, SEO, móvil, accesibilidad, conversión, tecnologías),
convierte los hallazgos en señales → servicios → *Business Opportunity Score*, pide a Claude interpretaciones y un **correo comercial** basado solo en
evidencia, y lo envía por SMTP tras **aprobación humana** y comprobación de **opt-out/supresión**. Fue construida para Solutiontec (Italia,
restaurantes de Roma): marca, idioma, plantillas y reglas legales por defecto siguen siendo italianos.

## B. Tecnologías y arquitectura

Laravel 13 monolito modular (17 módulos en `app/Modules`, registrados en `config/modules.php`), PHP ≥ 8.3, MySQL 8, cola `database`
(`discovery, analysis, ai, reports, emails`), caché `file`, Vue 3 + Inertia + Bootstrap 5.3, Leaflet/OSM, Chart.js, DomPDF. Sin Docker/Redis (requisito).
Proveedores solo vía `IntegrationHttpClient` (rate limit, reintentos, logs saneados, uso). Integraciones: Google Places (New) [V], PageSpeed [V],
Claude Messages API con Structured Outputs [V], Google Web Risk [NV], DNS-over-HTTPS [NV], SMTP [NV en real]. Tests: **306/306 PHPUnit, 58/58 Vitest** (2026-11-30, HTTP simulado).

## C. Funcionalidades existentes (verificadas)

Búsqueda por ciudad/círculo/tipo; deduplicación con revisión humana; ficha de empresa con fuentes y caducidad; análisis web PageSpeed;
7 analizadores de seguridad pasiva; 8 analizadores técnicos; catálogo editable de 18 servicios y 18 señales (DSL JSON, lógica trivalente);
Website/Opportunity/Business Opportunity Score deterministas con cobertura; 6 definiciones IA versionadas con descarte de afirmaciones sin evidencia;
informes PDF; compositor de email con versiones, IA en 2 pasadas, revisión de 4 ojos, elegibilidad re-evaluada antes del envío, baja firmada;
dashboard con KPIs reales; roles, auditoría, consola de errores; protección SSRF exhaustiva.

## D. Flujo actual

Places (Text/Nearby Search) → `DuplicateDetector` → `companies` → [manual o "Run all"] PageSpeed móvil+escritorio + homepage → `WebsiteAnalysisCompleted`
→ Scoring + 3 análisis IA automáticos + evaluación técnica → evaluación de seguridad → señales/servicios/Business Opportunity Score →
"Preparar email" → borrador IA (estructura fija + 2 pasadas) → edición → revisión → elegibilidad (opt-out/supresión; base legal solo si
`email.require_legal_basis` está activo, por defecto **no**) → envío SMTP en cola con re-chequeo → estado comercial manual.

## E. Limitaciones detectadas

1. Objetivo comercial equivocado para Astra Nexus: micro-negocios B2C con web mala; los scores no miden **capacidad de pago** ni necesidades de proceso.
2. Marca y defaults de **Solutiontec/Italia** (remitente, BCC `info@solutiontec.it`, idioma `it`, país `IT`, Roma, EUR, plantillas, servicios en italiano).
3. Una sola fuente (Places) y una taxonomía B2C de 37 tipos; ciudades solo IT/ES/BO; ID fiscal solo italiano.
4. Sin personas/decisores, sin grupos/sucursales, sin tamaño de empresa.
5. Un solo canal (email); sin captura de respuestas, rebotes ni quejas; sin secuencias; sin pipeline, reuniones ni ingresos.
6. Cumplimiento modelado sobre Italia; `require_legal_basis=false` permitiría enviar a países que exigen consentimiento (ES, DE, IT, PE, CO).
7. **Posible conflicto con políticas de Google Places**: nombre, dirección, teléfono, web y coordenadas se guardan indefinidamente (solo se purgan rating y payload).
8. Coste: Places se cuenta en peticiones (no USD) y cada búsqueda se factura en SKU Enterprise (35 USD/1.000) por el field mask; 3 llamadas IA automáticas por empresa analizada.
9. Texto fijo del correo afirma "problemas que frenan su crecimiento" (no medido); el prompt prioriza chatbots por defecto.
10. Tres scores solapados; análisis web sin navegador headless.

## F. Las 15 mejoras más relevantes

1. Reconfigurar marca/defaults para Astra Nexus (Bolivia, español, USD).
2. Nueva versión de prompts: hechos vs hipótesis, propuesta según necesidad y sector, sin afirmaciones no medidas.
3. Matriz de contactabilidad país × canal × tipo de contacto evaluada antes de `require_legal_basis` + aviso de origen.
4. Resolver el uso de datos de Places (fuentes propias + `place_id`), tras validación jurídica.
5. Catálogo de servicios y señales de **negocio** (ERP, CRM, integraciones, automatización, IA, BI, modernización).
6. Lead Score (capacidad, encaje, momento, accesibilidad, recurrencia, calidad) separado del Opportunity Score v2.
7. Sectores B2B, países LatAm, idioma/región por búsqueda, IDs fiscales LatAm.
8. Entidad **persona** (decisor) con procedencia + extracción del equipo publicado en la web.
9. Agrupación de sucursales y grupos empresariales.
10. Verificación de emails y clasificación publicado/proveedor/inferido × verificado/no.
11. Captura de respuestas (IMAP + clasificación IA) y de rebotes/quejas (webhooks) → supresión automática.
12. Pipeline mínimo (deals, reuniones, propuestas, ganado/perdido) y dashboard de resultados y costes.
13. Campañas segmentadas y secuencias con parada automática, frecuencia y horarios por país.
14. Coste USD por proveedor/SKU, presupuestos mensuales e IA condicionada al Lead Score; optimización Places (IDs Only + Details).
15. Mini-informe de auditoría como lead magnet + agente comercial A1–A10 (investigación de cuenta, mapa de interlocutores, mensajes por canal, reuniones, propuestas, respuestas).

## G. Integraciones recomendadas

| Integrar primero | Después | Por mercado | Evitar |
|---|---|---|---|
| Places optimizado (IDs Only gratis + Details) · fingerprints webappanalyzer + DNS MX/SPF/DMARC (gratis) · verificador MillionVerifier (~1,78 USD/1.000) o Bouncer (UE) · Amazon SES (~0,10 USD/1.000) con dominio autenticado · Claude Batch (−50 %) + caché | GDELT y GetOnBoard (señales) · Hunter bajo demanda tras piloto de cobertura en BO · APIs de licitaciones (TED, PNCP, DNCP, SECOP, Mercado Público) · OSM/FSQ solo si el piloto de cobertura lo justifica | Brasil: CNPJ abierto · Perú: padrón RUC · Chile: SII · España/UE: Dropcontact, BORME/OpenCorporates | Automatización de LinkedIn (Phantombuster, Expandi, Kaspr) · scrapers de Google Maps (Outscraper, Apify, Bright Data, SerpAPI Maps) · scraping de directorios/portales de empleo · WhatsApp en frío · Apollo (API solo plan Custom) · Clearbit (sin API) · Wappalyzer API (250 USD/mes) · Postmark/Brevo para frío |

Precios consultados el 2026-11-30 con fuentes en `DATA_SOURCES_AND_APIS.md`; varios marcados "no verificado".

## H. Estrategia comercial propuesta (Bolivia y Sudamérica)

- **ICP**: distribuidoras/importadoras/retail con sucursales y agroindustria (Santa Cruz) primero; luego salud privada, educación privada, financieras/cooperativas,
  construcción, logística; SMB con señales de crecimiento como segmento secundario.
- **Argumento principal verificable**: obligaciones regulatorias (facturación electrónica SIN, Ley 1733, homologación de productos hasta 31-12-2026,
  SIFEN Paraguay 2026–2027, SRI Ecuador) → integración ERP/POS/facturación. Bolivia está en recesión (FMI −3 % 2026): vender ahorro y cumplimiento.
- **Canales**: email personalizado con evidencia (donde la matriz lo permita) + LinkedIn **manual** asistido + llamada; auditoría gratuita como apertura;
  alianzas con contadores/integradores de facturación y agencias; eventos (Expocruz/Rueda de Negocios CAINCO); licitaciones (SICOES asistido; APIs en
  BR/PY/CO/CL/UE); marketplaces solo con notificaciones nativas. WhatsApp solo con opt-in. España: alianzas + inbound (email en frío requiere consentimiento).
- **Validación**: piloto de 100 cuentas en Bolivia en 90 días, midiendo respuestas y reuniones por segmento antes de escalar.

## I. Roadmap recomendado

A (mejorar lo existente: marca, prompts, compliance mínimo, costes, sectores/países) → **pipeline mínimo + captura de respuestas** → piloto de 100 cuentas →
B (descubrimiento multifuente) → C (enriquecimiento: personas, grupos, verificación) → D (Lead/Opportunity Score, señales) → E (multicanal, agente, secuencias,
licitaciones) → F (CRM completo y dashboard de rentabilidad) → G (expansión internacional con revisión jurídica por país).

## J. Decisiones pendientes

1. **Marca y remitente**: dominio y buzón de envío de Astra Nexus; ¿subdominio dedicado a prospección?
2. **ICP y países piloto**: ¿confirmar S1 (distribución/retail con sucursales) y S2 (agroindustria) en Santa Cruz/La Paz como primer segmento?
3. **Política legal**: ¿mantener `require_legal_basis=false` como valor global (decisión del 2026-11-18) pero subordinado a una matriz por país que nunca relaje los países que exigen consentimiento? ¿Presupuesto para revisión jurídica (Bolivia, Perú, Colombia, España)?
4. **Datos de Google Places**: ¿aceptar el riesgo actual, o migrar a `place_id` + datos de fuentes propias? (requiere opinión legal; la investigación encontró la prohibición de "copy and save business names, addresses").
5. **Chile**: confirmar la fecha efectiva de la Ley 21.719 (01-12-2026 o aplazada a 15-10-2027): las dos investigaciones no coinciden.
6. **Presupuesto mensual de APIs** (Places, Claude, verificación, enriquecimiento) y límite de gasto por cuenta.
7. **Automatización de primer contacto**: ¿siempre humano (recomendado) o "políticas autorizadas" para segmentos concretos?
8. **Pipeline**: ¿CRM dentro de la app (propuesto) o integración con un CRM externo?
9. **Pricing y oferta de entrada**: ¿auditoría/diagnóstico gratuito, de pago, o taller? ¿rangos de precio que el agente pueda usar en propuestas?
10. **Equipo**: quién revisa y aprueba mensajes, quién llama, quién lleva alianzas y eventos.
11. **Licencia GPL-3.0** de fingerprints de webappanalyzer: ¿aceptable para el uso previsto?
12. **España/UE**: ¿abrir filial o socio local (Kit Digital, representante art. 27) o solo alianzas?

## K. Referencias

| Documento | Contenido |
|---|---|
| [`APP_OVERVIEW_FOR_CHATGPT.md`](APP_OVERVIEW_FOR_CHATGPT.md) | Descripción técnica y funcional completa, diagramas, glosario |
| [`CURRENT_STATE_AUDIT.md`](CURRENT_STATE_AUDIT.md) | Hallazgos con severidad y evidencia (N1–N11, T1–T13) |
| [`BUSINESS_OPPORTUNITY_RESEARCH.md`](BUSINESS_OPPORTUNITY_RESEARCH.md) | Mercados, sectores, registros, licitaciones, marketplaces, alianzas (con fuentes) |
| [`LEAD_GENERATION_STRATEGY.md`](LEAD_GENERATION_STRATEGY.md) | ICP, 12 técnicas evaluadas, diseño por canal, plan de 90 días |
| [`DATA_SOURCES_AND_APIS.md`](DATA_SOURCES_AND_APIS.md) | Herramientas y APIs con precios, términos y veredicto |
| [`LEAD_SCORING_MODEL.md`](LEAD_SCORING_MODEL.md) | Lead Score y Opportunity Score explicables |
| [`AI_SALES_AGENT.md`](AI_SALES_AGENT.md) | Agente comercial A1–A10, supervisión, playbooks, costes |
| [`NEW_FEATURES_PROPOSAL.md`](NEW_FEATURES_PROPOSAL.md) | Funcionalidades priorizadas, dashboard, señales de necesidad |
| [`COMPLIANCE_AND_OUTREACH.md`](COMPLIANCE_AND_OUTREACH.md) | Leyes por país, plataformas, matriz de contactabilidad, entregabilidad |
| [`IMPLEMENTATION_ROADMAP.md`](IMPLEMENTATION_ROADMAP.md) | Arquitectura propuesta y fases A–G |

Rutas de código clave: `config/modules.php` · `app/Modules/Discovery/Infrastructure/Providers/GooglePlacesAdapter.php` · `app/Modules/Leads/Application/Services/{DuplicateDetector,CompanyService,SourceRetentionService}.php` ·
`app/Modules/CommercialOpportunity/Application/*` + `config/commercial_opportunity.php` · `config/scoring.php` · `app/Modules/AIAnalysis/Application/Definitions/EmailGenerationDefinition.php` ·
`app/Modules/Outreach/Application/*` · `app/Modules/Compliance/Application/CommunicationEligibilityService.php` · `app/Modules/Settings/Application/SettingsDefinition.php` · `config/google_places.php` · `config/anthropic.php`.
