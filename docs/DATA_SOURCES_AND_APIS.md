# Fuentes de datos, APIs y herramientas — comparativa y recomendación

> Fecha de corte: 2026-11-30 · Precios con URL, fecha y confianza; "no verificado" cuando no se pudo confirmar en fuente oficial.
> Criterio: integrar solo lo que aporte **empresas nuevas, contactos verificables o señales comerciales** que hoy no tenemos, respetando
> términos de uso (sin eludir CAPTCHA, logins, límites ni antibots).

## Cómo encaja cada recomendación en la arquitectura actual

| Herramienta recomendada | Módulo / punto de extensión | Notas |
|---|---|---|
| Google Places optimizado (IDs Only + Details para nuevos) | `Integrations/Infrastructure/GooglePlaces/GooglePlacesClient` + `Discovery/Infrastructure/Providers/GooglePlacesAdapter` (field masks en `config/google_places.php`) | **Hallazgo**: el field mask de búsqueda actual incluye `websiteUri`, teléfonos, `rating`, `userRatingCount` → cada Text/Nearby Search se factura como **Enterprise (35 USD/1.000, 1.000 gratis/mes)**. Cada petición devuelve hasta 20 lugares, así que el coste absoluto es bajo (≈ 0,035 USD/petición), pero el `monthly_request_limit` no refleja dinero. Añadir coste por SKU a `UsageRecorder` |
| Fingerprints webappanalyzer (GPL-3.0) + DNS MX/SPF/DMARC | `Assessments/Application/Support/TechnologyDetector` + `config/technologies.php`; DNS ya existe en `SecurityAssessment` (`PhpDnsLookup`) | Revisar compatibilidad de licencia GPL-3.0 con el uso (datos de huellas cargados como config) **[RVJ]** |
| Verificador de email (MillionVerifier / Bouncer) | Nuevo cliente en `Integrations/Infrastructure/<Proveedor>` vía `IntegrationHttpClient`; contrato `EmailVerifierInterface` en `Leads`; job en cola `analysis` | Resultado → `company_contacts.verification_status` (ver `COMPLIANCE_AND_OUTREACH.md` §8) |
| Amazon SES (o SMTP equivalente con webhooks) | `config/mail.php` (transporte SES de Laravel) + endpoint de webhooks SNS en `Outreach` | Revisar AUP de SES para prospección **[RVJ]** |
| Hunter.io / Dropcontact | `Integrations` + contrato `ContactEnrichmentProviderInterface` en `Leads`; solo bajo demanda para leads Alto/Estratégico | Piloto de cobertura en Bolivia antes de contratar |
| GDELT / GetOnBoard API | Nuevo módulo `Signals` (o dentro de `CommercialOpportunity`) con jobs programados; resultados como *facts* para el DSL de señales | |
| Datos abiertos de compras públicas (TED, PNCP, DNCP, SECOP, Mercado Público) | Nuevo `DiscoveryProviderInterface` "tenders" o módulo `Tenders` | Ver `BUSINESS_OPPORTUNITY_RESEARCH.md` |
| Registros mercantiles abiertos (Perú padrón RUC, Chile SII, Brasil CNPJ, España BORME) | Proveedores de descubrimiento/enriquecimiento por país (import por lotes, cola `discovery`) | Volúmenes grandes: importar por lotes con comando artisan, sin infraestructura extra |
| OSM Overpass / FSQ OS Places | `DiscoveryProviderInterface` (el adaptador ya está documentado en `INTEGRATIONS.md`) | Medir primero cobertura de web/teléfono en Bolivia |
| Claude Batch API + prompt caching | `ClaudeClient` / `ClaudeRequestBuilder`; jobs nocturnos en cola `ai` | Batch −50 %; caché ~0,1× en lecturas |

---


**Fecha de verificación:** 2026-11-30 (todas las URLs consultadas ese día salvo indicación).
**Contexto:** monolito Laravel en Ubuntu, sin Docker, Redis ni Horizon. Los proveedores se llaman por HTTP mediante `app/Modules/Integrations`. Se vende desarrollo de software a medida. Mercados por orden de prioridad: Bolivia y Sudamérica, después México y Centroamérica, España y el resto de Europa.

**Convenciones**
- **Precio verificado:** sale de la página oficial y se cita la URL.
- **Fuente secundaria:** el precio solo aparece en blogs o agregadores, que a menudo se contradicen. Se presenta como orientativo.
- **No verificado:** no se pudo confirmar en una fuente fiable.
- **Confianza:** alta (fuente oficial leída), media (oficial parcial o varias secundarias coincidentes), baja (una secundaria o datos contradictorios).
- No se recomienda en ningún caso eludir CAPTCHAs, logins, rate limits ni medidas anti-bot.

---

## 0. Resumen ejecutivo

| Prioridad | Qué | Por qué |
|---|---|---|
| 1 | **Optimizar Google Places (New) con field masks y SKU Essentials (IDs Only)** | Ya está integrado. El IDs Only es gratis e ilimitado y cada SKU tiene un cupo mensual gratis. El coste está en pedir campos Enterprise (web, teléfono, rating). |
| 2 | **Detección tecnológica propia:** fingerprints de webappanalyzer (GPL-3.0), cabeceras HTTP, DNS MX/SPF/DMARC por DoH | Coste 0, sin límites de terceros y encaja con el fetcher y los analizadores actuales. Es la señal comercial más útil para vender software a medida. |
| 3 | **Verificación de email: MillionVerifier o Bouncer** (uno de los dos) | Unos USD 1,8–6 por cada 1.000. Reduce rebotes, que es requisito de facto con Gmail y Outlook. |
| 4 | **Envío: Amazon SES** (USD 0,10/1.000) con dominio propio autenticado (SPF, DKIM, DMARC) y RFC 8058 | Es el más barato. Hay que revisar su AUP para correo no solicitado (ver F). |
| 5 | **Enriquecimiento de contacto bajo demanda:** Hunter.io (API en todos los planes) y, para España/UE, Dropcontact | Solo para leads ya calificados. Ninguno publica evidencia de cobertura en LatAm. |
| 6 | **Señales:** GDELT DOC API y GetOnBoard API (empleo tech en LatAm) | Gratis o con API oficial. Google News RSS solo vale para uso personal. |
| 7 | **Brasil:** datos abiertos de CNPJ de la Receita Federal | Gratis y oficial, pero el volcado es pesado (decenas de GB) y está sujeto a la LGPD. Solo tiene sentido al entrar en Brasil. |
| Evitar | Automatización de LinkedIn (Phantombuster, Expandi…), scraping de Google Maps (Outscraper, Apify, Bright Data, SerpAPI) como fuente principal, scraping de directorios tipo Páginas Amarillas, Apollo (la API solo está en el plan Custom), Clearbit (ya no existe como API) | Incumplen los ToS, conllevan riesgo legal o no aportan frente a lo que ya existe. |

**Alerta legal importante:** en **España** el art. 21 de la LSSI exige consentimiento previo para el email comercial, **también cuando el destinatario es una persona jurídica** (doctrina de la AEPD y despachos, confianza media). La opción `email.require_legal_basis` está desactivada por defecto. Para España, y para Alemania, donde el UWG §7 se aplica de forma similar, conviene activarla por país o tratar esos mercados con otra estrategia, como contactar por formulario o teléfono o pedir el opt-in primero. Bolivia **no tiene ley general de protección de datos** (solo hay un anteproyecto de 2024; confianza media). México (nueva LFPDPPP de 2025) y Brasil (LGPD) sí la tienen.

---

## A. Descubrimiento de empresas

### A.1 Google Places API (New) — ya integrada

**Precios por 1.000 llamadas en USD, tramo de 0 a 100k, con su cupo gratuito mensual.**
Fuente: https://developers.google.com/maps/billing-and-pricing/pricing (consultada el 2026-11-30). Confianza: **alta**.

| SKU | Gratis / mes | USD por 1.000 |
|---|---|---|
| Text Search Essentials (IDs Only) | Ilimitado (gratis) | 0 |
| Text Search Pro | 5.000 | 32,00 |
| Text Search Enterprise | 1.000 | 35,00 |
| Nearby Search Pro | 5.000 | 32,00 |
| Nearby Search Enterprise | 1.000 | 35,00 |
| Place Details Essentials | 10.000 | 5,00 |
| Place Details Pro | 5.000 | 17,00 |
| Place Details Enterprise | 1.000 | 20,00 |
| Place Details Enterprise + Atmosphere | 1.000 | 25,00 |

**Field masks y SKUs.** Fuente: https://developers.google.com/maps/documentation/places/web-service/data-fields (confianza alta).
- Text Search y Nearby Search **Pro**: `displayName`, `formattedAddress`, `types`, `businessStatus`.
- Text Search y Nearby Search **Enterprise**: `websiteUri`, `nationalPhoneNumber`, `internationalPhoneNumber`, `rating`, `userRatingCount`, `regularOpeningHours`.
- **Essentials IDs Only:** `id` (place_id), `name` (resource name), `attributions` y similares.
- Se cobra el SKU más alto de los campos pedidos. **Estrategia recomendada:**
  1. Descubrir con Text Search IDs Only (gratis).
  2. Deduplicar contra los `place_id` ya almacenados.
  3. Pedir Place Details Enterprise (USD 20/1.000) solo para los place_id nuevos.
  - Alternativa: Text Search Enterprise directo (USD 35/1.000) cuando se quieran todos los resultados de una página. Por cada 1.000 lugares nuevos suele salir más barato IDs Only + Details.

**ToS y caché.** Fuente: https://developers.google.com/maps/documentation/places/web-service/policies (confianza alta).
- **El `place_id` se puede almacenar indefinidamente.**
- Latitud y longitud: caché de **30 días como máximo**.
- El resto del contenido (nombre, dirección, teléfono, reseñas…) solo se puede cachear o guardar en los casos que las Service Specific Terms permiten expresamente. La práctica recomendada es guardar el place_id y volver a consultar.
- Mostrar el contenido exige atribución "Google Maps".
- **Implicación para la app:** guardar como dato propio el place_id y lo que la app genera por su cuenta (análisis del sitio web del negocio, DNS, tecnologías). Tratar los campos de Google como caché renovable y no construir una base de datos maestra permanente con ellos. Conviene que un abogado revise las Service Specific Terms para el uso de "lead list".

**Cobertura en LatAm:** es la mejor fuente disponible para pymes de Bolivia y la región por densidad de fichas y teléfonos (observación general del sector, sin estudio publicado; confianza media).
**Veredicto: Sí (mantener y optimizar).**

### A.2 OpenStreetMap: Overpass API y Nominatim

| Aspecto | Detalle |
|---|---|
| Datos | POIs con `name`, `shop`, `office`, `craft`, a veces `website`, `phone` y `email`. |
| API | Overpass QL (HTTP) y Nominatim (geocoding). Ambas gratuitas en sus instancias públicas. |
| Uso permitido, Nominatim | **Máximo 1 req/s**, User-Agent identificable, caché obligatoria. **Prohibidas** las consultas sistemáticas ("downloading all POIs in an area"), el autocompletado y la reventa. Fuente: https://operations.osmfoundation.org/policies/nominatim/ (alta). |
| Uso permitido, Overpass | Unas 10.000 consultas/día y menos de ~1 GB/día. Para uso desde una app la wiki recomienda dividir entre 100. Fuentes: https://dev.overpass-api.de/overpass-doc/en/preface/commons.html y https://wiki.openstreetmap.org/wiki/Overpass_API (media). |
| Licencia | **ODbL**: atribución y *share-alike* de la base de datos derivada. Mezclar datos OSM con datos propios en una BD que se distribuye puede obligar a publicarla. Para uso interno el riesgo es bajo. |
| Calidad en LatAm | Desigual. En Bolivia la cobertura comercial (teléfono/web) es claramente menor que en Google (sin cifra publicada; confianza baja). |
| Escalabilidad | Para volumen hay que montar instancia propia (Overpass o Nominatim en Ubuntu sin Docker es viable, pero pide mucha RAM y disco) o descargar extractos de Geofabrik por país. |

**Veredicto: Quizá.** Sirve como fuente complementaria gratuita a partir de un **extracto .pbf por país** procesado offline, no de la API pública. Aporta poco teléfono/web en Bolivia.

### A.3 Foursquare Places API y FSQ OS Places

- **API (nueva Places API, pricing desde 2026-06-01):** 500 llamadas Pro gratis. CPM de USD 15 (501–100k), 12 (100k–500k) y 9 (500k–1M). Las legacy v3 quedaron deprecadas el 2026-05-15. Fuente: https://docs.foursquare.com/developer/reference/upcoming-changes (alta). Hay agregadores que dan cifras distintas (10k gratis, USD 18,75 Premium); confianza **media** para Premium.
- **FSQ OS Places:** más de 100M POIs con **licencia Apache 2.0**, uso comercial con atribución, actualización periódica. Se accede por Hugging Face (gated, pide datos de contacto), Source Cooperative o Snowflake. Fuentes: https://foursquare.com/resources/blog/products/foursquare-open-source-places-a-new-foundational-dataset-for-the-geospatial-community/ y https://foursquare.com/resources/blog/data/evolving-fsq-open-source-places/ (media-alta).
- **Calidad en LatAm:** no hay evidencia publicada para Bolivia. Foursquare es fuerte en hostelería y retail urbano y débil en servicios B2B.
- **Veredicto: Quizá.** Descargar FSQ OS Places, filtrar Bolivia/LatAm en un job offline (Parquet → MySQL) y medir la cobertura real de `website` y `tel` antes de integrarlo. La API de pago no aporta frente a Google.

### A.4 Outscraper

- Google Maps Scraper: **500 negocios gratis**, USD 3/1.000 (501–100k) y USD 1/1.000 por encima de 100k. Emails & Contacts Scraper con el mismo esquema por dominio. Fuente: https://outscraper.com/pricing/ (alta, la página no indica fecha de vigencia).
- **Riesgo ToS:** extrae contenido de Google Maps fuera de la API oficial. Las condiciones de Google Maps Platform prohíben el scraping (cláusula "No Scraping"). Quien usa los datos asume el riesgo.
- **Veredicto: No.** Es barato, pero choca con la regla de no inventar ni obtener datos de forma dudosa y con los términos de Google. Si se usa, que sea puntual y con revisión legal.

### A.5 SerpAPI

- Planes oficiales: Free con 250 búsquedas/mes; Starter USD 25 por 1.000; Developer USD 75 por 5.000; Production USD 150 por 15.000; Big Data USD 275 por 30.000… hasta Cloud 1M por USD 3.750. Fuente: https://serpapi.com/pricing (alta).
- El motor Google Maps consume del mismo contador de búsquedas (fuente secundaria; media). Cada búsqueda devuelve unos 20 resultados.
- **Riesgo:** extrae resultados de Google, que los ToS de Google no autorizan. SerpAPI ofrece un "Legal US Shield", lo que no elimina el riesgo para el usuario.
- **Veredicto: No** para Maps. **Quizá** para búsquedas web puntuales del tipo "¿tiene esta empresa noticias o ofertas de empleo?", aunque Claude web search (USD 10/1.000) o GDELT pueden cubrirlo.

### A.6 Apify (actor compass/crawler-google-places)

- **Desde USD 1,50 por 1.000 lugares** (pay-per-event). Add-ons de detalles, contactos y reseñas aparte. Fuente: https://apify.com/compass/crawler-google-places (alta).
- El README advierte que el usuario es responsable de tener base legal para los datos personales y de los ToS de Google.
- **Veredicto: No** como fuente principal, por el mismo motivo que Outscraper.

### A.7 Bright Data

- Web Scraper API alrededor de USD 1,50/1.000 registros pay-as-you-go; datasets desde unos USD 2,50/1.000. **No verificado** en la web oficial: solo hay fuentes secundarias contradictorias (USD 0,75–1,50). Confianza **baja**.
- Producto orientado a proxies residenciales y desbloqueo de sitios, lo que entra en conflicto directo con la política de no eludir medidas anti-bot.
- **Veredicto: No.**

### A.8 Directorios tipo Páginas Amarillas

- Fuera de la API oficial (si existe), el scraping suele violar los ToS del sitio.
- En la UE, además, la **base de datos tiene derecho sui generis** (Directiva 96/9/CE), y el TJUE (*Ryanair c. PR Aviation*, 2015) admite restricciones contractuales al uso aunque no haya protección.
- Los datos de autónomos y empresarios individuales son **datos personales** (RGPD), y la AEPD ha sancionado bases empresariales sin base legal (comentario de Fieldfisher: https://www.fieldfisher.com/es-es/locations/spain/insights/bases-datos-empresariales; media).
- **Veredicto: No.** Si un directorio ofrece licencia o API comercial, valorarlo caso por caso.

### A.9 OpenCorporates

- La página de planes de la API devuelve 401 sin login (https://api.opencorporates.com/en/plans). Hay planes self-serve y Enterprise, con cifras contradictorias en fuentes secundarias (desde £99/año hasta £2.250/año). Precio **no verificado**.
- Términos self-serve actualizados el 2026-09-09 (https://opencorporates.com/legal-information/self-service-api-terms-of-service/).
- **Cobertura en LatAm:** depende de los registros mercantiles abiertos de cada país. Bolivia (SEPREC, antes Fundempresa) no publica datos abiertos masivos (sin confirmar). Es útil sobre todo para España y la UE (razón social, estado, directivos).
- **Veredicto: Quizá (fase España/UE)**, para validar la existencia legal de la empresa. No aporta contacto.

### A.10 Brasil: datos abiertos de CNPJ (Receita Federal)

- Volcado mensual gratuito de todas las empresas: razón social, CNAE, dirección, **email y teléfono declarados**, socios (con CPF parcialmente enmascarado). Repositorio: https://www.gov.br/receitafederal/dados y dados.gov.br. A finales de enero de 2026 cambiaron la estructura y las rutas de descarga (según https://github.com/rictom/cnpj-sqlite; media). Desde julio de 2026 existe además el CNPJ alfanumérico (https://www.gov.br/receitafederal/pt-br/assuntos/noticias/2026/julho/receita-federal-gera-o-primeiro-cnpj-em-formato-alfanumerico), así que los campos deben ser `VARCHAR`.
- **Calidad:** cobertura total de empresas formales, pero los emails y teléfonos suelen ser del contador o estar desactualizados.
- **Legal:** son datos públicos, pero el email y teléfono de MEI o de socios son **datos personales bajo la LGPD**. Hace falta base legal (legítimo interés con LIA) y opt-out.
- **Escalabilidad:** decenas de GB en CSV. Se puede importar en MySQL con un job de cola `discovery` por lotes y sin infraestructura extra.
- **Veredicto: Sí, cuando se entre en Brasil.** Es la mejor fuente gratuita de la región.

### A.11 Common Crawl

- Corpus web abierto con índice CDX consultable vía HTTP. Uso comercial permitido bajo sus Terms of Use, que prohíben usos ilegales o abusivos (https://commoncrawl.org/faq; media).
- Útil para **descubrir dominios por TLD** (`*.bo`, `*.com.bo`) sin rastrear de forma activa y para ver HTML histórico.
- Pesado (WARC en S3) y con la frescura de cada crawl mensual.
- **Veredicto: Quizá.** Consultar el índice CDX (`index.commoncrawl.org`) para listar dominios `.bo` es barato y legal. Hay que validarlo después con el fetcher propio.

### Tabla comparativa de descubrimiento

| Fuente | Coste orientativo | API oficial | Cobertura en Bolivia/LatAm | Riesgo ToS/legal | Veredicto |
|---|---|---|---|---|---|
| Google Places (New) | IDs gratis; Details Ent. USD 20/1k | Sí (REST) | Alta (sin estudio publicado) | Bajo si se respeta la caché | **Sí** |
| OSM extractos | 0 | Sí / descarga | Baja-media | ODbL | Quizá |
| FSQ OS Places | 0 (Apache 2.0) | Descarga | Desconocida | Bajo | Quizá |
| Foursquare API | USD 15 CPM | Sí | Desconocida | Bajo | No |
| Outscraper / Apify / Bright Data | USD 1–3/1k | Sí (de terceros) | Alta (copia de Google) | **Alto** | No |
| SerpAPI | USD 5–25/1k búsquedas | Sí | Alta (copia de Google) | Medio-alto | No (Maps) |
| Directorios | — | Raramente | Media | **Alto** | No |
| OpenCorporates | No verificado | Sí | Baja en LatAm | Bajo | Quizá (UE) |
| CNPJ Brasil | 0 | Descarga | Brasil: total | LGPD | Sí (Brasil) |
| Common Crawl | 0 | Índice HTTP | Media (dominios) | Bajo | Quizá |

---

## B. Crawling y extracción

| Herramienta | Tipo | Coste | Encaje sin Docker | Notas | Veredicto |
|---|---|---|---|---|---|
| **Fetcher propio (actual)** | PHP HTTP | 0 | Sí | Suficiente para la mayoría de webs de pymes (HTML estático o WordPress). | **Mantener** |
| **Firecrawl (cloud)** | API REST → markdown | Free 1.000 créditos; Hobby USD 19 por 5k; Standard USD 99 por 100k; Growth USD 399 por 500k (1 crédito por página). Fuente: https://www.firecrawl.dev/pricing (alta) | Sí (HTTP) | Repo open source con licencia AGPL-3.0 (de memoria, confianza media; no verificado en esta sesión). | Quizá, como fallback para sitios JS |
| **Jina Reader (r.jina.ai)** | API REST → markdown | Por tokens; 10M tokens gratis por clave nueva; sin clave 20 RPM. Precio por millón **no verificado**. Fuente: https://jina.ai/reader/ (media) | Sí | Declara que respeta los controles de acceso y **no elude anti-bot**. | **Quizá**: el fallback más barato y simple para JS |
| **Crawl4AI** | Librería Python (Playwright) | 0, Apache 2.0 con cláusula de atribución (desde v0.5.0; media) | Sí (pip + Playwright) | Obliga a meter un runtime Python en el stack. | No por ahora |
| **Scrapy** | Framework Python | 0, BSD | Sí | Excesivo para el volumen actual. Duplica el fetcher. | No |
| **Playwright + Chromium headless** | Navegador | 0 | Sí: `npx playwright install --with-deps chromium` o `--only-shell` para solo headless (https://playwright.dev/docs/browsers). En Ubuntu 24.04 AppArmor puede bloquear el binario de `~/.cache/ms-playwright` y hace falta un perfil (fuente secundaria; media). | 150–300 MB de RAM por instancia. Lanzarlo desde un job de cola con concurrencia 1–2 y timeout. Node ya existe por Vite/npm. | **Quizá**: solo para webs que no renderizan sin JS |

**Recomendación:** mantener el fetcher PHP, detectar cuándo un sitio es una SPA (body vacío más bundles JS) y solo entonces delegar en Jina Reader (HTTP, mediante `IntegrationHttpClient`) o en un script Node con Playwright invocado desde un job. Respetar siempre robots.txt y los rate limits, y no usar proxies residenciales ni resolver CAPTCHAs.

---

## C. Detección tecnológica

| Opción | Datos | API | Coste | Notas | Veredicto |
|---|---|---|---|---|---|
| **Wappalyzer** | Tecnologías, versiones, metadatos | Sí (REST v2), **solo con plan de pago** | Free: 50 lookups/mes sin API. **Pro USD 250/mes** (5.000 créditos API), Business USD 450 (20k), Enterprise desde USD 850. Los créditos caducan a los 60 días. Fuente: https://www.wappalyzer.com/pricing/ (alta) | El repositorio open source **pasó a privado en 2023** (mayo o agosto según la fuente). | No (caro para el valor) |
| **webappanalyzer (enthec)** | Fork comunitario de los fingerprints de Wappalyzer (JSON) | — (datos) | 0, **GPL-3.0** según el badge del repo (https://github.com/enthec/webappanalyzer; media) | Se pueden cargar los JSON y aplicarlos en PHP sobre el HTML, las cabeceras y las cookies que ya obtiene el fetcher. La GPL afecta a la distribución; para uso interno en SaaS el riesgo es bajo (consultar). | **Sí** |
| **BuiltWith** | Tecnologías actuales e históricas, gasto estimado | Sí (Domain API, Free API limitada, MCP) | Planes web Basic USD 295, Pro USD 495, Team USD 995 al mes (https://builtwith.com/plans, alta). Precio de la Domain API **no verificado** (https://api.builtwith.com/). | Fuerte en histórico. Cobertura de pymes bolivianas probablemente baja. | No / Quizá a futuro |
| **WhatRuns** | Extensión de navegador | **Sin API oficial** encontrada; solo wrappers no oficiales en Apify (media) | — | — | No |
| **httpx / nuclei `tech-detect`** (ProjectDiscovery) | Binarios Go que usan fingerprints tipo Wappalyzer | CLI | 0 (MIT) | Fáciles de instalar en Ubuntu sin Docker. Están orientados a seguridad ofensiva, así que hay que limitarse a la detección pasiva y no lanzar plantillas de vulnerabilidades contra terceros. | Quizá (la opción PHP es más simple) |
| **crt.sh / Certificate Transparency** | Subdominios y fechas de certificados (antigüedad de la web, si hay `shop.`, `erp.`, `mail.`) | JSON **no documentado** (`?q=%.dominio&output=json`) | 0. Límite declarado por Sectigo: **5 req/min por IP** en el puerto 443 (2023); se sobrecarga a menudo. Fuente: https://groups.google.com/g/crtsh/c/QXQFoy331pE (media) | Usarlo solo en jobs con throttling (1 cada 12 s) y caché. | **Quizá** (señal secundaria) |
| **DNS MX / SPF / DMARC** (DoH, ya integrado) | MX `aspmx.l.google.com` → Google Workspace; `*.mail.protection.outlook.com` → Microsoft 365; `include:` en SPF → herramientas SaaS (Zoho, HubSpot, Mailchimp, SendGrid…); presencia y política DMARC | Ya existe | 0 | Señal fuerte de madurez digital y de ecosistema (Google o Microsoft), útil para la propuesta comercial. | **Sí** (ampliar reglas) |
| **Cabeceras HTTP** | `Server`, `X-Powered-By`, cookies (`laravel_session`, `PHPSESSID`, `wp-`), CDN (`cf-ray`), HSTS/CSP | Ya existe | 0 | Combinar con webappanalyzer. | **Sí** |

---

## D. Enriquecimiento de contactos

**Advertencia general:** ningún proveedor publica métricas verificables de cobertura en Bolivia. Son bases centradas en EE. UU. y Europa construidas sobre perfiles de LinkedIn. En LatAm hay que medir la cobertura con un piloto pequeño, por ejemplo 100 dominios bolivianos, antes de contratar. Cada contacto obtenido es un **dato personal** (RGPD, LGPD, LFPDPPP). Hay que registrar la fuente y la base legal y respetar el opt-out.

| Proveedor | Precio (fuente, confianza) | API | Coste aprox. por email | GDPR / postura | Restricciones ToS | Veredicto |
|---|---|---|---|---|---|---|
| **Hunter.io** | Free 50 créditos; Starter USD 49/mes (2.000); Growth USD 149 (10.000); Scale USD 299 (25.000). Buscar email = 1 crédito; verificar = 0,5. https://hunter.io/pricing (**alta**) | Sí (REST, Domain Search y Email Finder) | USD 0,012–0,025 | Empresa de la UE (Francia); trabaja con emails públicos de la web y tiene proceso de opt-out | No revender los datos | **Sí** (la primera para probar) |
| **Snov.io** | Starter USD 39 (1.000); Pro S USD 99 (5.000); Pro M USD 189 (20.000); Pro L USD 369 (50.000). 1 crédito = 1 email encontrado o verificado. https://snov.io/pricing (**alta**) | Sí (Starter y superiores) | USD 0,007–0,039 | Declara cumplir el RGPD | Estándar | Quizá (alternativa barata a Hunter) |
| **Dropcontact** | Starter €79/mes; Growth €120/mes; API y MCP incluidas. https://www.dropcontact.com/pricing (**alta**; precio por crédito no publicado) | Sí | No calculable | **Sin base de datos**: algoritmos en servidores de la UE. Es la postura RGPD más sólida. | — | **Sí para España/UE**; débil fuera de Europa |
| **Prospeo** | Free 75–100 créditos; Starter alrededor de USD 49; Growth USD 99; Pro USD 249. Email = 1 crédito, móvil = 10. **Fuente secundaria** (página oficial sin contenido legible) (**baja-media**) | Sí | Unos USD 0,02 | — | — | Quizá |
| **Apollo.io** | Basic unos USD 49, Professional unos USD 79, Organization unos USD 119 por usuario/mes (anual; secundaria, media). La página oficial indica que **la API solo está disponible en planes Custom**: https://www.apollo.io/pricing (alta para este punto) | Solo en Custom | — | Base masiva de LinkedIn; historial de críticas por privacidad | Prohíbe la reventa; los datos son para uso propio | **No** (API cara o cerrada) |
| **RocketReach** | Essentials unos USD 329/año; Pro unos USD 829/año; Ultimate unos USD 1.699–2.099/año con API (**secundaria, baja**) | Ultimate o planes de equipo | — | — | — | No |
| **People Data Labs** | Free 100 créditos/mes (contacto ofuscado); **Pro desde USD 98/mes por 350 créditos** (unos USD 0,28/registro, cálculo propio). https://www.peopledatalabs.com/pricing/person (**alta**) | Sí (Person/Company Enrichment) | ~USD 0,28 | Data broker; problemas de privacidad notorios (filtración de 2019) | Licencia de uso restringida | No (caro, riesgo reputacional) |
| **Lusha** | Free unos 40 créditos; Pro unos USD 29,90–69,90 por usuario/mes; email = 1 crédito, teléfono = 5 (**secundaria, baja**) | Pro o Premium (contradictorio) | — | Sanciones previas en la UE (no verificado aquí) | — | No |
| **Kaspr** | Free 15 emails y 5 teléfonos; Starter unos USD 49–65/mes (**secundaria, baja**) | Business (API avanzada) | — | Funciona como **extensión de LinkedIn**: riesgo ToS de LinkedIn | — | **No** |
| **Clearbit** | Las herramientas gratuitas cerraron el 2025-04-30 y la Logo API el 2025-12-01. Ahora es **Breeze Intelligence, solo dentro de HubSpot y sin API pública** (https://community.hubspot.com/t/reminder-clearbit-free-tools-sunset-on-april-30/130616, https://developers.hubspot.com/changelog/upcoming-sunset-of-clearbits-free-logo-api; media-alta) | No | — | — | — | **No** |
| **Econodata (Brasil)** | Plataforma B2B sobre CNPJ con API REST; precio "sob consulta" (https://www.econodata.com.br/api; media) | Sí | No verificado | LGPD | — | Quizá (fase Brasil; pedir cotización) |
| **Speedio (Brasil)** | Plataforma desde unos R$ 1.149/mes (secundaria, b2bstack; baja). API **no verificada** | ? | — | LGPD | — | Quizá (fase Brasil) |

**Recomendación:**
1. Extraer primero los **emails publicados en la propia web** del negocio (el fetcher ya lo hace: página de contacto, pie, `mailto:`). Es la fuente más fiable y la de menor riesgo en LatAm.
2. Usar Hunter (Domain Search) solo cuando la web no publique ningún email y el lead tenga una puntuación alta.
3. Usar Dropcontact para España y la UE.

---

## E. Verificación de email

**Límite técnico (catch-all):** la verificación SMTP (RCPT TO) no puede confirmar buzones en dominios **catch-all** (aceptan cualquier dirección) ni en servidores que hacen greylisting o tarpitting. Google Workspace y Microsoft 365 suelen dar resultados "accept-all" o "unknown". Esos resultados hay que tratarlos como **riesgo** y no como válidos, y nunca fabricar un estado. Hacer verificación SMTP propia desde la IP del servidor **no se recomienda**: daña la reputación de la IP y muchos proveedores la bloquean.

| Servicio | Precio | USD por 1.000 (aprox.) | Fuente / confianza | Notas |
|---|---|---|---|---|
| **MillionVerifier** | 50.000 por USD 89; 1M por USD 449; los créditos no caducan; reembolso de los resultados que no puede verificar con certeza | **1,78** (a 50k) | https://www.millionverifier.com/ (alta); 10k por USD 39 según fuente secundaria (media) | Catch-all incluido sin coste extra. **El más barato.** |
| **Bouncer** | 1.000 por USD 8; 10.000 por USD 60; 100.000 por USD 400; 100 gratis | 4–8 | https://www.usebouncer.com/pricing (alta) | **Alojado en la UE**, buena postura RGPD. |
| **ZeroBounce** | Free 100 al mes; PAYG desde USD 39 por 2.000; ONE USD 99/mes por 10.000 | 9,9–19,5 | https://www.zerobounce.net/email-validation-pricing (alta) | No cobra los "unknown". Scoring aparte. |
| **NeverBounce** | Unos USD 8 por 1.000 (secundaria) | ~8 | **No verificado** (la web devolvió 403) | — |
| **Kickbox** | Unos USD 70–80 por 10.000 (secundaria) | 7–8 | **No verificado** (fetch bloqueado) | — |
| **Hunter Verifier** | 0,5 créditos por verificación dentro del plan de Hunter | ~6–12 | https://hunter.io/pricing (alta) | Conveniente si ya se usa Hunter. |

**Veredicto:** **Sí**: MillionVerifier por precio, o Bouncer si se prioriza la UE y el RGPD. Uno solo. Hunter Verifier si ya se contrata Hunter.

---

## F. Canales de outreach

### F.1 LinkedIn

- **User Agreement (vigente desde el 2025-11-03), §8.2:** prohíbe "software, devices, scripts, robots… crawlers, browser plugins and add-ons… to scrape or copy the Services, including profiles" (ítem 2). También prohíbe "bots or other unauthorized automated methods to access the Services", incluido el envío automatizado de mensajes e invitaciones (ítem 13), y copiar o distribuir información sin consentimiento (ítem 4). Fuente: https://www.linkedin.com/legal/user-agreement (alta).
- **Consecuencia:** herramientas como **Phantombuster, Expandi, Waalaxy, Dux-Soup o Kaspr** (extensiones que automatizan o extraen) **violan los ToS** y exponen a que se restrinja la cuenta. No integrarlas.
- **APIs oficiales:**
  - Community Management API: publicar en *páginas de empresa propias*. Requiere revisión, un tier Development de 12 meses y un Standard no garantizado (https://learn.microsoft.com/en-us/linkedin/marketing/community-management-app-review; alta).
  - Marketing API: anuncios.
  - **SNAP (Sales Navigator Application Platform):** programa de partners que **no acepta nuevas solicitudes** (https://business.linkedin.com/sales-solutions/partners/become-a-partner; alta).
  - **No existe ninguna API oficial para buscar personas ni para enviar mensajes.**
- **Sales Navigator** (uso manual por el vendedor): Core unos USD 119,99/mes (unos 89,99 anual); Advanced unos USD 159,99/mes; Advanced Plus a medida. Fuente: https://business.linkedin.com/sell/sales-navigator/compare-plans, cifras tomadas de fuentes secundarias porque la página no se leyó entera (media).
- **Veredicto:** **No integrar ninguna automatización.** Sí se puede dar al vendedor un **enlace manual** ("Buscar en LinkedIn") y un borrador de mensaje generado por IA para que lo envíe él mismo desde Sales Navigator.

### F.2 WhatsApp Business Platform (Cloud API)

- **Modelo vigente:** desde el 2025-07-01 **se cobra por mensaje de plantilla entregado** (antes era por conversación). Categorías: marketing, utility, authentication. Los mensajes de servicio, dentro de la ventana de 24 h abierta por el usuario, eran gratis; ahora hay **1.000 mensajes de servicio gratis por número y mes, y desde el 2026-10-01 se cobra el exceso**. Utility y authentication tienen tramos por volumen. Fuente: https://developers.facebook.com/docs/whatsapp/pricing (alta).
- **Opt-in obligatorio:** "you can only send messages to WhatsApp users who have opted in to receiving messages from you" (https://developers.facebook.com/documentation/business-messaging/whatsapp/getting-opt-in; alta). Las plantillas de marketing nuevas pasan por *pacing*, y una mala calidad las pausa y baja el rating del número.
- **Tarifas en USD por mensaje.** Fuente **secundaria** (tabla de un BSP, Gallabox: https://docs.gallabox.com/pricing-and-billing/whatsapp-pricing/rate-card.md); la tarjeta oficial (CSV/PDF) no se pudo leer. Confianza **media**: Meta cita unos 0,68 ¢ para utility en Brasil y Gallabox 0,78 ¢, así que la tabla podría incluir margen del BSP.

| Mercado | Marketing | Utility | Authentication |
|---|---|---|---|
| Rest of Latin America (incluye **Bolivia**) | 0,0851 | 0,0130 | 0,0130 |
| Brasil | 0,0719 | 0,0078 | 0,0078 |
| México (desde el 2026-10-01) | 0,0457 | 0,0098 | 0,0098 |
| Colombia | 0,0144 | 0,0009 | 0,0009 |
| Argentina | 0,0711 | 0,0299 | 0,0299 |
| Chile | 0,1022 | 0,0230 | 0,0230 |
| Perú (utility/auth desde el 2026-10-01) | 0,0808 | 0,0345 | 0,0345 |
| España | 0,0813 | 0,0230 | 0,0230 |
| Rest of Western Europe | 0,0681 | 0,0197 | 0,0197 |

- **Veredicto: No para prospección en frío.** Escribir a un número sacado de Google Maps sin opt-in incumple la política de WhatsApp Business y pone el número en riesgo de bloqueo. **Quizá más adelante** para seguimiento de leads que ya respondieron o dieron su número, porque ahí la conversación la inicia el usuario y es gratis dentro de la ventana de 24 h.

### F.3 Envío de email

| Servicio | Precio | Política sobre cold email | Veredicto |
|---|---|---|---|
| **Amazon SES** | **USD 0,10 por 1.000** más USD 0,12/GB de adjuntos; IP dedicada USD 24,95/mes; VDM USD 0,07/1.000. Fuente: https://aws.amazon.com/ses/pricing/ (alta) | La AUP de AWS prohíbe el "unsolicited mass e-mail". SES vigila tasas de rebote y queja (cifras de umbral no verificadas aquí). Un outreach B2B personalizado, aprobado por humanos, de bajo volumen y con opt-out es defendible, pero no hay garantía. | **Sí** (con volumen bajo y listas verificadas) |
| **Postmark** | Free 100/mes; 10k por USD 15–18/mes; exceso de USD 1,20–1,80 por 1.000. Fuente: https://postmarkapp.com/pricing (alta) | **Prohíbe** los mensajes no solicitados: "You can only send to recipients who agreed to receiving email" (citado por terceros; media) | **No** para outreach |
| **Resend** | Free 3.000/mes (100/día); Pro USD 20 por 50k y USD 35 por 100k; Scale desde USD 90. Fuente: https://resend.com/pricing (alta) | La AUP exige consentimiento para newsletters. Para cold email no hay nada explícito (https://resend.com/legal/acceptable-use) | Quizá (solo transaccional) |
| **Brevo** | Free 300/día; Starter desde USD 9 por 5k y unos USD 32 por 20k (secundaria; media) | Prohíbe listas compradas o de terceros (conocido, no re-verificado) | No para outreach |
| **Mailgun** | Free 100/día; Basic USD 15 por 10k; Foundation USD 35 por 50k; Scale USD 90 por 100k. Fuente: https://www.mailgun.com/pricing/ (alta) | La AUP prohíbe las listas compradas o recolectadas (harvesting) | Quizá |

**Requisitos de los buzones (aplican siempre):**
- **Gmail** (desde el 2024-02-01; https://support.google.com/a/answer/81126, alta):
  - SPF, DKIM (1024 bits o más, mejor 2048) y DMARC (`p=none` como mínimo) con alineación del From.
  - PTR válido y TLS.
  - Tasa de spam por debajo del **0,3 %** (objetivo, por debajo del 0,1 %).
  - Para más de 5.000 al día, **one-click unsubscribe** con `List-Unsubscribe` (HTTPS) y `List-Unsubscribe-Post: List-Unsubscribe=One-Click` (**RFC 8058**), además de un enlace visible.
  - **Desde noviembre de 2025** la aplicación es progresiva, con rechazos 4xx/5xx y un calendario acelerado para dominios nuevos (https://support.google.com/a/answer/14229414; media-alta).
- **Outlook.com** (desde el **2025-05-05**, para más de 5.000 al día): SPF y DKIM deben pasar y DMARC estar publicado con alineación. Si no se cumple, el error es `550 5.7.515` (https://techcommunity.microsoft.com/blog/microsoftdefenderforoffice365blog/strengthening-email-ecosystem-outlook%E2%80%99s-new-requirements-for-high%E2%80%90volume-senders/4399730; alta).
- **Recomendación para la app:** aunque se envíe menos de 5.000 al día, implementar siempre RFC 8058 y DMARC. Usar un **subdominio de envío** separado (p. ej. `mail.empresa.com`) para proteger el dominio principal. Hacer warm-up y poner topes diarios en Settings.

---

## G. Noticias y señales

| Fuente | Datos | API | Coste / términos | Veredicto |
|---|---|---|---|---|
| **GDELT DOC 2.0 API** | Noticias globales multilingües (incluye medios bolivianos y latinoamericanos), búsqueda por palabra clave o dominio, ventana de 3 meses ampliable a 1 año | Sí (REST/JSON, sin clave) | Gratis; según terceros, uso abierto con atribución (no verificado en el texto oficial; media). Tiene rate limit. | **Sí** (señales de expansión, aperturas, licitaciones) |
| **Google News RSS** (`news.google.com/rss/search?q=`) | Titulares por búsqueda | No oficial | Los términos antiguos de Google News limitan el uso a fines **personales y no comerciales**. Un informe de 2026 menciona un aviso de "personal feed reader use" (secundaria; baja-media) | **No** (uso comercial no autorizado) |
| **GetOnBoard** | Empleos tech en LatAm (Chile, Perú, Colombia, México…). Una empresa que contrata desarrolladores es una señal de demanda de software | **Sí, API oficial** (pública + privada; https://www.getonbrd.com/user-manual/get-on-board-s-api; media-alta) | No verificado si los endpoints públicos piden clave | **Sí** |
| **Computrabajo / Bumeran** (incluye Laborum, Multitrabajos, ZonaJobs) | Empleos generales en LatAm (Computrabajo tiene presencia en Bolivia) | **Sin API ni RSS oficiales** encontrados; solo scrapers de terceros | Scraping contra sus ToS | **No** (salvo un acuerdo de partner) |
| **LinkedIn Jobs** | — | Sin API pública para búsqueda | ToS §8.2 | **No** |
| **Crunchbase API** | Rondas de financiación y empresas | Sí, Enterprise | **Precio no publicado**, solo con ventas. Contrato mediano unos USD 20.000/año (Vendr, secundaria; baja). Pro desde USD 49/mes no incluye API. | **No** (no compensa para pymes en LatAm) |

---

## H. Costes de LLM (Anthropic Claude API)

Fuente: https://platform.claude.com/docs/en/about-claude/pricing (consultada el 2026-11-30; confianza **alta**). USD por millón de tokens (MTok).

| Modelo | Input | Output | Cache hit | Batch (input / output) |
|---|---|---|---|---|
| Claude Opus 5.5 | 4 | 20 | 0,20 (0,05x) | 2 / 10 |
| Claude Opus 5 / 4.8 / 4.7 / 4.6 / 4.5 | 5 | 25 | 0,50 | 2,50 / 12,50 |
| Claude Sonnet 5.5 | 2 | 10 | 0,10 (0,05x) | 1 / 5 |
| Claude Sonnet 5 | 2 | 10 | 0,20 | 1 / 5 |
| Claude Sonnet 4.6 / 4.5 | 3 | 15 | 0,30 | 1,50 / 7,50 |
| **Claude Haiku 5.5** (prompt de hasta 100k tokens) | **0,10** | **0,50** | 0,01 | 0,05 / 0,25 |
| Claude Haiku 5.5 (prompt de más de 100k tokens) | 0,50 | 2,50 | 0,05 | 0,25 / 1,25 |
| Claude Haiku 4.5 | 1 | 5 | 0,10 | 0,50 / 2,50 |

- **Batch API:** **50 % de descuento** en input y output. Es asíncrona y encaja con las colas `ai` y `analysis`.
- **Prompt caching:** escritura de 5 min a 1,25x, escritura de 1 h a 2x y lectura a **0,1x** (0,05x en Opus 5.5 y Sonnet 5.5). **Se acumula con Batch.**
- **Otros:** web search USD 10 por 1.000 búsquedas; web fetch sin coste extra (solo tokens). Los modelos 4.7 y posteriores usan un tokenizer que genera unos **30 % más de tokens** con el mismo texto.
- **Estimación** (cálculo propio, no es una métrica real de la app): un análisis de lead con unos 8k tokens de entrada (HTML resumido más prompt de sistema cacheado) y 1k de salida costaría:
  - Haiku 5.5: 8.000 × 0,10/1M + 1.000 × 0,50/1M ≈ **USD 0,0013**.
  - Sonnet 5.5: unos **USD 0,026**.
  - Con Batch, la mitad.
- **Recomendación:** Haiku 5.5 para clasificación, extracción y scoring masivo vía Batch, con el prompt de sistema cacheado. Sonnet 5.5 para redactar emails, que pasan por aprobación humana. Opus solo para casos excepcionales.

---

## Recomendación final ordenada

### Integrar primero (impacto alto, coste bajo, sin riesgo de ToS)
1. **Optimización de Google Places:** descubrimiento con Text Search IDs Only (gratis), dedupe por place_id y Place Details solo para los nuevos. Respetar la caché (place_id permanente, coordenadas 30 días, resto renovable). Es el mayor ahorro inmediato.
2. **Tech stack propio:** fingerprints de webappanalyzer (GPL-3.0) más reglas DNS (MX→Google/Microsoft, SPF includes, DMARC) y cabeceras. Coste 0 y es la mejor señal para vender software a medida.
3. **Verificación de email con MillionVerifier** (o Bouncer para la UE) antes de aprobar un envío. Los catch-all y unknown se marcan como riesgo, nunca como válidos.
4. **Cumplimiento de envío:** RFC 8058, DMARC alineado, subdominio de envío y SES como transporte. Topes diarios y warm-up.
5. **Batch API y prompt caching de Claude** en las colas `ai` y `analysis`, y Haiku 5.5 para el scoring.

### Integrar después
6. **GDELT** (noticias) y la **API de GetOnBoard** (contratación tech) como señales de intención.
7. **Hunter.io** como enriquecimiento bajo demanda para leads con puntuación alta sin email público. Medir antes la cobertura en Bolivia con un piloto.
8. **Fallback para sitios JS:** Jina Reader por HTTP, o Playwright en un job con concurrencia 1–2.
9. **crt.sh** con throttling de 5/min como señal secundaria.

### Por mercado
10. **Brasil:** volcado de CNPJ de la Receita (gratis) y, como opción, Econodata (pedir cotización). Cumplir la LGPD.
11. **España/UE:** Dropcontact y OpenCorporates. **Activar `email.require_legal_basis` para España y Alemania** por el art. 21 de la LSSI y el UWG §7. Valorar canales alternativos (formulario de contacto, teléfono).

### Evitar
- **Automatización de LinkedIn** (Phantombuster, Expandi, Kaspr, extensiones): viola el §8.2 del User Agreement.
- **Scrapers de Google Maps** (Outscraper, Apify, Bright Data, SerpAPI Maps): violan los ToS de Google Maps Platform. Bright Data, además, se basa en eludir bloqueos.
- **Scraping de directorios y portales de empleo** (Páginas Amarillas, Computrabajo, Bumeran): ToS, derecho sui generis de bases de datos en la UE y RGPD.
- **WhatsApp en frío:** exige opt-in; el riesgo de bloqueo del número es alto.
- **Apollo** (API solo en el plan Custom), **Clearbit** (ya sin API), **PDL, Lusha y RocketReach** (caros, LatAm sin evidencia, riesgo reputacional), **Crunchbase** (precio solo con ventas, irrelevante para pymes de LatAm), **Wappalyzer API** (USD 250/mes cuando los fingerprints libres cubren lo mismo).
- **Google News RSS** para uso comercial.
- **Postmark y Brevo** para outreach en frío (sus políticas lo prohíben).

### Pendiente de verificar (marcado como "no verificado")
- Tarjeta oficial de tarifas de WhatsApp en CSV/PDF (las cifras de arriba son de un BSP).
- Precios de la Domain API de BuiltWith, de la API de OpenCorporates, de NeverBounce y Kickbox, de Prospeo (página oficial ilegible) y de Bright Data.
- Precio por millón de tokens de Jina Reader.
- Texto oficial de la licencia de GDELT y de la LICENSE de webappanalyzer.
- Estado del anteproyecto de ley de datos personales de Bolivia (AGETIC 2024).
- Cobertura real de cualquier proveedor de contactos en Bolivia: **no hay evidencia publicada**; medir con un piloto.
