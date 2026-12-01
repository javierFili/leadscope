# Roadmap de implementación y arquitectura propuesta

> Fecha: 2026-11-30 · Estado: **[PROPUESTA]**, pendiente de las decisiones de [`CHATGPT_HANDOFF.md`](CHATGPT_HANDOFF.md) §J.
> Prioridades: **P0** crítica · **P1** alta · **P2** media · **P3** futuro. Costes externos aproximados con fuentes en
> [`DATA_SOURCES_AND_APIS.md`](DATA_SOURCES_AND_APIS.md) (consultadas 2026-11-30); **no incluyen horas de desarrollo**.

## 1. Arquitectura propuesta (evolución, no reconstrucción)

Se mantiene el monolito modular Laravel + Vue/Inertia, cola `database`, caché `file`, Ubuntu sin Docker/Redis. Ninguna capacidad propuesta exige
infraestructura nueva: los volúmenes previstos (miles de empresas/mes, decenas o cientos de envíos/día) caben en MySQL + workers de cola.

```mermaid
flowchart TB
  subgraph Fuentes
    GP[Google Places<br/>IDs Only + Details]
    REG[Registros abiertos<br/>RUC · SII · CNPJ · BORME]
    TEN[Licitaciones<br/>TED · PNCP · DNCP · SECOP · OCDS]
    MAN[Importación manual<br/>ferias · cámaras · CSV]
    SIG[Señales<br/>GDELT · GetOnBoard]
  end
  subgraph Existentes
    DIS[Discovery] --> LEA[Leads<br/>+ people, grupos, procedencia por campo]
    LEA --> WA[WebsiteAnalysis]
    WA --> ASS[Assessments<br/>Security · Technical · Tech stack ampliado]
    ASS --> CO[CommercialOpportunity<br/>señales de negocio · Opportunity v2]
    CO --> SCO[Scoring<br/>perfil lead]
    SCO --> AI[AIAnalysis<br/>agente comercial A1–A10]
    AI --> OUT[Outreach<br/>campañas · secuencias · IMAP · webhooks]
    OUT --> COMP[Compliance<br/>matriz país×canal · supresión multicanal]
    COMP --> OUT
  end
  subgraph Nuevos
    ENR[Enrichment<br/>verificador · Hunter/Dropcontact]
    TND[Tenders]
    SGN[Signals]
    PIP[Pipeline<br/>deals · actividades · reuniones · socios]
  end
  GP --> DIS
  REG --> DIS
  MAN --> LEA
  TEN --> TND --> PIP
  SIG --> SGN --> CO
  LEA --> ENR --> LEA
  OUT --> PIP
  PIP --> DASH[Dashboard comercial<br/>costes y conversión]
  INT[Integrations: IntegrationHttpClient<br/>+ coste USD por SKU] -.-> GP & ENR & TEN & SGN & AI & OUT
```

Principios que se conservan: controladores finos; proveedores solo vía `Integrations`; contratos de dominio por módulo consumidor; eventos para desacoplar;
trabajo largo en colas (`discovery, analysis, ai, reports, emails`; se recomienda añadir `enrichment` y `signals` solo si el volumen lo justifica —
basta con nombrar la cola en el comando del worker); determinismo en scores; IA con evidencia validada; humano en el bucle para contactar.

Módulos nuevos (cada uno = carpeta + provider + una línea en `config/modules.php`):
- **Enrichment**: verificación de emails, proveedores de contactos, extracción de personas publicadas. Escribe en `Leads` por servicio, nunca directo.
- **Signals**: recolectores programados (noticias, empleo, cambios en Places, re-análisis) → *facts* para el DSL de `CommercialOpportunity`.
- **Tenders**: importación de avisos de compras públicas y alertas.
- **Pipeline**: deals, etapas, actividades, reuniones, socios, motivos de pérdida. `Dashboard` lo lee.

Cambios en módulos existentes: `Leads` (people, grupos, sector, tamaño, procedencia por campo, IDs fiscales), `Discovery` (proveedores nuevos, sectores,
países), `Compliance` (matriz, canales, supresión multicanal, retención), `Outreach` (campañas, secuencias, IMAP, webhooks, frecuencia), `AIAnalysis`
(definiciones A1–A10), `Scoring` (perfil `lead`), `Integrations` (clientes nuevos, coste USD, presupuestos, smoke test), `Settings` (marca Astra Nexus).

Errores/reintentos: los de `IntegrationHttpClient` y jobs actuales. Auditoría: `AuditLogger` para cambios de matriz, campañas y automatizaciones.
Pruebas: cada proveedor con `Http::fake()` + `integrations:smoke` manual con coste mínimo.

## 2. Fases

### Fase A — Mejorar lo existente (P0, "quick wins") · 2–4 semanas

| Campo | Detalle |
|---|---|
| Objetivo | Poder prospectar en Bolivia **legalmente, con marca propia y midiendo costes**, sin nuevas fuentes |
| Funcionalidades | Marca Astra Nexus (remitente, BCC, firma, logo, colores, `agency_services`); defaults BO/es/USD; plantillas y prompts en español con nueva versión (texto fijo sin afirmaciones no medidas, sin prioridad automática de chatbots); catálogo de servicios y señales de negocio v1; sectores B2B en Discovery; países LatAm + ciudades GeoNames; idioma/región por búsqueda; IDs fiscales LatAm (empezar por NIT BO); IA automática solo por umbral; coste USD por proveedor/SKU y presupuesto mensual; matriz de compliance mínima (BO + países del primer piloto) evaluada antes de `require_legal_basis`; aviso de origen en pie; dominio de envío con SPF/DKIM/DMARC y `List-Unsubscribe-Post`; decisión y plan sobre datos de Places (N11); `integrations:smoke` |
| Módulos | Settings, Outreach, AIAnalysis, CommercialOpportunity, Discovery, WebsiteAnalysis, Integrations, Compliance, Leads |
| APIs | Las actuales; Places con field masks revisados |
| Coste externo | Places ~35 USD/1.000 búsquedas (1.000 gratis/mes) mientras no se optimice; Claude según uso; dominio/DNS |
| Complejidad | Baja-media |
| Dependencias | Decisiones J1–J5 del handoff; validación jurídica de N11 y de la matriz BO |
| Riesgos | Cambiar prompts sin conjunto de evaluación; borrar datos de Places sin plan |
| Beneficio | Primer envío real posible y seguro; costes visibles |
| Criterios de aceptación | Ningún texto/marca de Solutiontec en UI, correos ni PDF; correo de prueba con SPF/DKIM/DMARC `pass` y baja de un clic; matriz bloquea un destinatario `CONS` aunque `require_legal_basis=false`; `php artisan test` y `npm test` verdes |
| Métricas | Coste USD/mes por proveedor visible; % de borradores aprobados sin cambios |

### Fase B — Multiplicar el descubrimiento (P1) · 3–5 semanas

| Campo | Detalle |
|---|---|
| Objetivo | Más empresas B2B y de mayor tamaño a menor coste por empresa útil |
| Funcionalidades | Places IDs Only → dedupe → Details de nuevos; búsqueda por sector con consultas de texto por playbook; cuadrícula por ciudad; importación manual con procedencia (ferias, cámaras, CSV); proveedor OSM/FSQ **solo si** el piloto de cobertura en BO lo justifica; Provider Benchmark con métricas reales |
| Módulos | Discovery, Leads, Integrations |
| APIs | Places (Essentials IDs Only gratis; Details 5–20 USD/1.000); Overpass (gratis, política de uso); FSQ OS Places (Apache 2.0) |
| Coste | Bajo |
| Complejidad | Media |
| Dependencias | Fase A (sectores, países, coste USD) |
| Riesgos | Duplicados entre fuentes; políticas de uso de Overpass |
| Beneficio | Base de cuentas S1–S7 en Bolivia |
| Criterios de aceptación | Búsqueda "distribuidoras Santa Cruz" crea empresas sin duplicar las existentes; coste por empresa nueva registrado |
| Métricas | Empresas únicas nuevas/mes, % con web, % con teléfono, coste por empresa única |

### Fase C — Enriquecimiento (P1) · 4–6 semanas

| Campo | Detalle |
|---|---|
| Objetivo | Cada cuenta prioritaria con tamaño estimado, grupo/sucursales, decisor y canal verificado |
| Funcionalidades | Entidad `people`; extracción de equipo publicado en la web (IA, con fuente); agrupación por grupo/sucursales; tecnologías ampliadas (webappanalyzer + DNS); verificación de emails; Hunter (BO/LatAm, piloto) y Dropcontact (UE) bajo demanda; procedencia por campo; supresión multicanal; retención por tipo de dato |
| Módulos | Leads, Enrichment (nuevo), Assessments, WebsiteAnalysis, AIAnalysis, Compliance |
| APIs | MillionVerifier (~1,78 USD/1.000) o Bouncer (~4–8 USD/1.000); Hunter (desde 49 USD/2.000 créditos); Dropcontact (no verificado) |
| Coste | Bajo-medio, solo para leads calificados |
| Complejidad | Media-alta |
| Dependencias | Fase A (compliance), B (base de cuentas) |
| Riesgos | Cobertura de proveedores en Bolivia sin evidencia → piloto de 100 cuentas antes de contratar; datos personales |
| Beneficio | Contacto con decisores en vez de info@ |
| Criterios de aceptación | Ningún email inferido marcado como verificado; cada persona con fuente y fecha; persona suprimida no reaparece al reimportar |
| Métricas | % de cuentas prioritarias con decisor; % emails verificados; tasa de rebote < 2 % |

### Fase D — Inteligencia comercial (P0 en diseño, P1 en ejecución) · 3–5 semanas

| Campo | Detalle |
|---|---|
| Objetivo | Priorizar por capacidad + necesidad + accesibilidad, de forma explicable |
| Funcionalidades | Lead Score y Opportunity Score v2 ([`LEAD_SCORING_MODEL.md`](LEAD_SCORING_MODEL.md)); categorías; filtros avanzados; playbooks; señales de momento (GDELT, GetOnBoard); detección de oportunidades nuevas en empresas registradas; empresas similares; retiro del Opportunity Score legado de la UI |
| Módulos | Scoring, CommercialOpportunity, Signals (nuevo), Leads, Dashboard |
| APIs | GDELT (gratis), GetOnBoard API |
| Coste | Muy bajo |
| Complejidad | Media |
| Dependencias | C (tamaño, decisores) para que la cobertura sea útil |
| Riesgos | Pesos arbitrarios hasta calibrar → mostrar razones y cobertura, recalibrar con resultados |
| Beneficio | Las horas comerciales se dedican a las cuentas correctas |
| Criterios de aceptación | Cada score reproducible desde datos + versión; sin datos → "Datos insuficientes"; revisión del equipo sobre 30 cuentas: ≥ 80 % de acuerdo con la categoría |
| Métricas | Distribución por categoría; tasa de reunión por categoría (cuando exista) |

### Fase E — Prospección multicanal (P1) · 4–6 semanas

| Campo | Detalle |
|---|---|
| Objetivo | Contactar por el canal permitido adecuado y capturar todas las respuestas |
| Funcionalidades | Agente A1–A9 (`AI_SALES_AGENT.md`); campañas y secuencias con parada automática; IMAP de respuestas + `reply_analysis`; webhooks de rebotes/quejas; frecuencia y horarios por país; LinkedIn manual asistido; guion de llamada; WhatsApp solo con opt-in (Cloud API opcional); mini-informe de auditoría + landing con consentimiento; módulo Tenders con alertas |
| Módulos | Outreach, AIAnalysis, Compliance, Reports, Tenders (nuevo) |
| APIs | Amazon SES (~0,10 USD/1.000) o equivalente; IMAP; WhatsApp Cloud API (≈ 0,085 USD/mensaje marketing, dato no oficial); APIs de licitaciones (gratis) |
| Coste | Bajo |
| Complejidad | Alta |
| Dependencias | A (dominio, matriz), C (verificación), D (priorización) |
| Riesgos | Reputación del dominio; incumplir condiciones de LinkedIn/WhatsApp → nada automatizado en LinkedIn; WhatsApp solo opt-in |
| Beneficio | Primer canal medible de reuniones |
| Criterios de aceptación | Respuesta "baja" → opt-out automático y secuencia detenida; rebote duro → supresión; ningún envío sin aprobación salvo política autorizada y auditada |
| Métricas | Entregabilidad, respuestas, respuestas positivas, reuniones por canal/segmento/versión de prompt |

### Fase F — CRM y automatización (P0 para medir, P1 resto) · 4–6 semanas

| Campo | Detalle |
|---|---|
| Objetivo | Seguir oportunidades hasta el contrato y medir rentabilidad |
| Funcionalidades | Pipeline (deals, etapas, valor introducido por humanos, motivo de pérdida); actividades y tareas; reuniones con preparación IA; generador de propuestas; socios; next-best-action diario; dashboard comercial con costes y conversión |
| Módulos | Pipeline (nuevo), Dashboard, AIAnalysis, Reports |
| APIs | Ninguna obligatoria (calendario opcional) |
| Coste | Muy bajo |
| Complejidad | Media |
| Dependencias | E (actividades y respuestas) |
| Riesgos | Que el equipo no registre actividades → automatizar registro de lo que pasa por la app |
| Beneficio | Coste por reunión/cliente y conversión por canal **reales** |
| Criterios de aceptación | Del lead al cliente ganado sin salir de la app; cada métrica del dashboard con definición y "—" si no hay datos |
| Métricas | Reuniones, propuestas, clientes, ingresos, coste por cliente, ciclo de venta |

> **Nota de orden**: un pipeline mínimo (etapas + reuniones + ganado/perdido) debería entrar **junto con la Fase E**, porque sin él no se pueden medir los primeros envíos. El resto de la Fase F puede ir después.

### Fase G — Expansión internacional (P2–P3) · continua

| Campo | Detalle |
|---|---|
| Objetivo | Repetir el modelo en Paraguay, Perú, Ecuador, Colombia, Chile, Brasil, México, España y UE |
| Funcionalidades | Matriz de compliance completa; importadores de registros (padrón RUC, SII, CNPJ, BORME); portugués e inglés en agente y plantillas; validadores fiscales por país; alertas de licitaciones por país; estrategia España por alianzas + inbound |
| Módulos | Compliance, Discovery, AIAnalysis, Outreach, Tenders |
| APIs | Datos abiertos (gratis); Dropcontact/OpenCorporates (UE, precio no verificado) |
| Coste | Bajo-medio + asesoría legal |
| Complejidad | Media |
| Dependencias | Resultados de Fases E/F en Bolivia (no expandir sin modelo validado) |
| Riesgos | Regulatorios (RGPD art. 3.2/27, LSSI, Ley 1581, Ley 32323); idioma |
| Beneficio | Mercados con mayor presupuesto |
| Criterios de aceptación | Revisión jurídica por país aprobada antes de activar su celda de la matriz |
| Métricas | Reuniones y clientes por país; coste por cliente por país |

## 3. Resumen de prioridades

| Prio | Elementos |
|---|---|
| **P0** | Marca/defaults Astra Nexus · prompts y textos fijos corregidos · matriz de compliance mínima + aviso de origen · dominio autenticado · decisión sobre datos de Places (N11) · catálogo/señales de negocio · diseño de Lead/Opportunity Score · verificación de emails antes de escalar · captura de rebotes y respuestas · pipeline mínimo |
| **P1** | Sectores/países/idioma por búsqueda · IDs fiscales · coste USD y presupuestos · optimización Places · importación manual · personas y grupos · tecnologías ampliadas · scores implementados y filtros · agente A1–A9 · campañas/secuencias · mini-informe · dashboard comercial |
| **P2** | OSM/FSQ (según piloto) · Hunter/Dropcontact · Signals · Tenders · reuniones/propuestas/socios · benchmark sectorial · re-análisis periódico · smoke test |
| **P3** | Headless/Playwright · registros masivos por país · Europa · calibración estadística de scores |

**Mejoras rápidas (días)**: ajustes de marca y defaults, nueva versión de prompts, catálogo/señales vía UI existente, IA automática por umbral, países y ciudades,
sectores B2B, `List-Unsubscribe-Post`, presupuesto USD. **Proyectos de mayor inversión (semanas)**: personas y grupos, matriz de compliance completa,
secuencias + IMAP + webhooks, pipeline y dashboard comercial, módulos Signals/Tenders.

## 4. Primer incremento recomendado (orden exacto)

1. Decisiones J1–J5 del handoff (marca, ICP, países piloto, política de `require_legal_basis`, datos de Places).
2. Fase A completa.
3. Pipeline mínimo + captura de rebotes/respuestas (adelantado de E/F).
4. Piloto manual-asistido de 100 cuentas en Bolivia (ver `LEAD_GENERATION_STRATEGY.md` §12).
5. Con los resultados del piloto: Fases B–D y después E/F completas.
