# Propuesta de funcionalidades nuevas y mejoras

> Fecha: 2026-11-30 · Estado: **[PROPUESTA]**. Prioridad: **P0** crítica · **P1** alta · **P2** media · **P3** futuro.
> Esfuerzo: S (días) · M (1–3 semanas) · L (> 3 semanas). Fase = fase del [`IMPLEMENTATION_ROADMAP.md`](IMPLEMENTATION_ROADMAP.md).
> Regla de diseño: **reutilizar** los puntos de extensión existentes (proveedores de Discovery, analizadores, señales DSL, perfiles de scoring,
> definiciones IA, contratos de Compliance) antes de crear módulos; sin Docker/Redis; todo trabajo largo en colas con `ProcessTracker`.

## 1. Catálogo de funcionalidades

### 1.1 Descubrimiento

| Funcionalidad | Problema que resuelve | Impacto comercial | Módulos | Prio | Esf. | Fase |
|---|---|---|---|---|---|---|
| **Motor de búsqueda multifuente** | Solo existe Google Places | Más empresas y de otro tipo (B2B, grandes) | `Discovery` (nuevos `DiscoveryProviderInterface`), `Leads` (dedupe) | P1 | M | B |
| **Búsqueda por sector B2B** (taxonomía propia → tipos de Google + texto + CIIU) | Taxonomía B2C de 37 tipos | Encontrar distribuidoras, clínicas, constructoras… | `Discovery`, `config/discovery.php`, `Leads` (`sector_code`) | P1 | S | A/B |
| **Búsqueda geográfica avanzada** (países LatAm, ciudades sembradas, cuadrícula de búsqueda por ciudad, idioma/región por búsqueda) | Solo IT/ES/BO; idioma global `it` | Cobertura regional correcta | `Discovery` (`DiscoveryCitySeeder` con GeoNames), `GooglePlacesClient` | P1 | S | A |
| **Optimización de coste de Places** (IDs Only gratis → dedupe → Details solo nuevos) | Cada búsqueda se factura en SKU Enterprise | Menor coste por empresa nueva | `GooglePlacesAdapter`, `UsageRecorder` | P1 | M | A |
| **Descubrimiento de empresas similares** ("más como esta") | Encontrar clientes parecidos a los que ya compran | Prospección dirigida por casos de éxito | `Discovery` (consulta por sector+tamaño+zona del cliente semilla) | P2 | S | D |
| **Cadenas, grupos, matrices y sucursales** | Cada local es una empresa distinta | Agrupar por dominio/marca → capacidad real y un único interlocutor | `Leads` (tabla `company_relationships`/`company_locations`, regla por dominio + nombre normalizado + ID fiscal) | P1 | M | C |
| **Importadores de registros abiertos** (padrón RUC Perú, nóminas SII Chile, CNPJ Brasil, BORME España) | Sin datos oficiales de empresas | Altas masivas con ID fiscal y actividad, base para dedupe | `Discovery` (proveedor "batch import" + comando artisan) | P2 | M | G |
| **Licitaciones** (TED, PNCP, DNCP, SECOP, Mercado Público, OCDS; SICOES asistido) | Canal institucional sin cubrir | Oportunidades con importes altos | Nuevo módulo `Tenders` → crea oportunidades | P2 | M | E |
| **Importación manual con procedencia** (expositores de ferias, socios de cámaras, CSV) | Fuentes valiosas sin API | Bolivia depende de fuentes manuales | `Leads` (import con `source_type`, `source_url`, fecha) | P1 | S | B |

### 1.2 Enriquecimiento

| Funcionalidad | Problema | Impacto | Módulos | Prio | Esf. | Fase |
|---|---|---|---|---|---|---|
| **Identificadores fiscales LatAm/ES** (NIT, RUC, RUT, CUIT, CNPJ, RFC, NIF) con validadores | Solo *Partita IVA* | Dedupe fiable, enlace con registros | `WebsiteAnalysis` (`ContactDetailsExtractor`), `Leads` | P1 | M | A |
| **Personas (decisores)**: nombre, cargo, área, perfil público, fuente, fecha | No hay entidad persona | Contacto con quien decide | `Leads` (tabla `people` + `person_contacts`), UI | P1 | M | C |
| **Extracción de equipo desde la web corporativa** ("quiénes somos", "equipo") con IA, solo datos publicados | Personas publicadas no se aprovechan | Decisores sin proveedor de pago | `WebsiteAnalysis` (páginas adicionales SSRF-seguras) + `AIAnalysis` (`account_research`) | P1 | M | C |
| **Enriquecimiento por proveedor** (Hunter; Dropcontact para UE) bajo demanda | Sin emails de personas | Emails corporativos de decisores | `Integrations` + contrato en `Leads` | P2 | M | C |
| **Verificación de emails** + clasificación procedencia/verificación | `verified_at` solo manual | Menos rebotes, cumplimiento de Gmail/Outlook | `Integrations`, `Leads`, `Compliance` | P0 (antes de enviar a escala) | S | A/C |
| **Detección de tecnologías ampliada** (fingerprints webappanalyzer + DNS MX→Google Workspace/M365 + SPF includes → herramientas SaaS) | ~35 huellas propias | Señales de madurez y de sistemas a integrar/reemplazar | `Assessments` (`TechnologyDetector`), `config/technologies.php` | P1 | M | C |
| **Redes sociales como entidad** (URL, fuente) | Solo se detecta presencia | Canal y señal de actividad | `Leads` | P2 | S | C |
| **Procedencia por campo** + fecha de verificación | Procedencia por fuente | Explicabilidad y cumplimiento | `Leads` (`field_provenance`) | P1 | M | C |
| **Remediación de datos de Places** (fuentes propias + `place_id`) | Posible conflicto con las políticas de Places (N11) | Riesgo contractual eliminado | `Leads`, `Discovery` | P0 (tras validación jurídica) | M | A |

### 1.3 Inteligencia comercial

| Funcionalidad | Problema | Impacto | Módulos | Prio | Esf. | Fase |
|---|---|---|---|---|---|---|
| **Lead Score** (capacidad, encaje, momento, accesibilidad, recurrencia, calidad) | Solo se mide la web | Priorizar quién puede pagar | `Scoring` (perfil `lead`), `CommercialOpportunity` | P0 | M | D |
| **Opportunity Score v2** (evidencia observed/declared/inferred, urgencia, top-3) | Score web-céntrico | Oportunidades de proceso, no de web | `CommercialOpportunity` | P0 | M | D |
| **Catálogo y señales de negocio** (ERP, CRM, integraciones, automatización, IA, BI, modernización) | Catálogo hostelero | Vender lo que Astra Nexus hace | `CommercialOpportunity` (catálogo editable ya existe) | P0 | S | A |
| **Señales de momento**: noticias (GDELT), contratación (GetOnBoard; manual para Computrabajo/LinkedIn), nuevas sucursales (Places), licitaciones | Sin señales temporales | Contactar en el momento adecuado | Módulo `Signals` (jobs programados) → *facts* del DSL | P2 | M | D |
| **Playbooks sectoriales** | El agente no conoce los procesos del sector | Mensajes de negocio, no de web | `CommercialOpportunity`/`AIAnalysis` (datos editables) | P1 | S | D |
| **Detección de oportunidades nuevas en empresas registradas** (re-análisis periódico y alertas de cambio) | Los leads se quedan congelados | Reactivar la base sin coste de descubrimiento | Scheduler + `AssessmentComparator`/historial ya existentes | P2 | S | D |
| **Filtros avanzados** (sector, tamaño, scores, servicio, necesidad, canal, email por tipo, estado) | Filtros limitados | Segmentación de campañas | `Leads` (`CompanyQuery`) | P1 | S | D |

### 1.4 Prospección y CRM

| Funcionalidad | Problema | Impacto | Módulos | Prio | Esf. | Fase |
|---|---|---|---|---|---|---|
| **Pipeline comercial** (oportunidad/deal con etapa, valor estimado introducido por humanos, probabilidad manual, fecha de cierre, motivo de pérdida) | 7 estados manuales sin valor | Previsión de ventas y medición de conversión | Nuevo módulo `Pipeline` (o extensión de `Leads`) | P0 | M | F |
| **Actividades y tareas** (llamada, reunión, email, LinkedIn manual, nota) con recordatorios | Sin registro de actividades | Disciplina comercial y trazabilidad multicanal | `Pipeline` | P1 | M | F |
| **Historial de conversaciones** (emails entrantes vía IMAP, notas de LinkedIn/WhatsApp) | Las respuestas no llegan a la app | Contexto para el agente y métricas | `Outreach` (IMAP job), `AIAnalysis` (`reply_analysis`) | P0 | M | E |
| **Captura de rebotes/quejas** (webhooks del ESP) | Supresión manual | Protege el dominio | `Outreach`, `Compliance` | P0 | S | E |
| **Campañas segmentadas** | Solo envío uno a uno | Escala controlada | `Outreach` (campaña = segmento + plantilla aprobada + límites) | P1 | M | E |
| **Secuencias de seguimiento** | Seguimientos manuales | Más respuestas con el mismo esfuerzo | `Outreach` (secuencia, pasos, condiciones de parada) | P1 | M | E |
| **Mensajes multicanal** (LinkedIn manual, WhatsApp con opt-in, guion de llamada) | Solo email | Canales adecuados por país y cuenta | `AIAnalysis` (`message_pack`), `Outreach`, `Compliance` (canales) | P1 | M | E |
| **Gestión de reuniones** (agenda manual o enlace a calendario, preparación IA, notas) | Sin seguimiento de reuniones | Reuniones mejor preparadas | `Pipeline` + `AIAnalysis` (`meeting_prep`) | P2 | S | F |
| **Generador de propuestas** (borrador estructurado + PDF) | Propuestas manuales | Ciclo de venta más corto | `AIAnalysis` (`proposal_outline`) + `Reports` | P2 | M | F |
| **Informes PDF comerciales** (mini-informe 1 página, versión de marca Astra Nexus en español) | PDF técnico en italiano por defecto | Lead magnet | `Reports` | P1 | S | A/E |
| **Módulo de socios** (referidos, estado, comisiones) | Canal de alianzas sin soporte | Alianzas medibles | `Pipeline` | P2 | S | F |
| **Landing + formulario inbound con consentimiento** | Sin captación entrante | Base legal limpia, especialmente en España | `Compliance` + ruta pública | P2 | S | E/G |

### 1.5 Cumplimiento

| Funcionalidad | Problema | Impacto | Módulos | Prio | Esf. | Fase |
|---|---|---|---|---|---|---|
| **Matriz de contactabilidad país × canal × tipo de contacto** | Reglas italianas, `require_legal_basis` global | Envío legal por país | `Compliance` (`CommunicationEligibilityService`) | P0 | M | A |
| **Aviso de origen (art. 14 y equivalentes)** en el primer mensaje | No existe | Transparencia legal | `Outreach` (plantilla de pie por país) | P0 | S | A |
| **Supresión global multicanal** (email, dominio, teléfono, LinkedIn, hash tras supresión) | Solo email/dominio | No contactar por ningún canal | `Compliance` | P1 | S | C |
| **Retención por tipo de dato** | Solo retención de Places | Minimización | `Leads` (comando programado) | P1 | S | C |
| **Frecuencia y horarios** | Solo límite diario global | Evitar acoso/quejas | `Outreach` | P1 | S | E |

### 1.6 Métricas, costes y administración

| Funcionalidad | Problema | Impacto | Módulos | Prio | Esf. | Fase |
|---|---|---|---|---|---|---|
| **Dashboard comercial** (§2) | Embudo termina en "Contactado" | Medir clientes y dinero, no registros | `Dashboard` | P1 | M | F |
| **Coste por proveedor en USD** (Places por SKU, PageSpeed, Claude, verificador, enriquecimiento, envío) | Solo Claude con tabla local | Control de gasto | `Integrations` (`UsageRecorder` + tabla de precios con fecha) | P1 | S | A |
| **Coste por lead / oportunidad / reunión / cliente / canal** | No calculable | Rentabilidad por canal | `Dashboard` (une costes + pipeline) | P2 | M | F |
| **Comparación de proveedores de datos** (cobertura, % con web/teléfono/email, duplicados, coste por empresa útil) | `Provider Benchmark` sin datos | Elegir fuentes por evidencia | `Discovery` (página Benchmark existente) | P2 | S | B |
| **Presupuestos y créditos por proveedor** (USD/mes con alerta y bloqueo) | Límite en peticiones | Previsibilidad | `Integrations` | P1 | S | A |
| **Smoke test de integraciones** (`integrations:smoke`) | Tests solo con HTTP simulado | Detectar roturas reales tras desplegar | `Integrations` | P2 | S | A |

## 2. Dashboard comercial (Fase 13 del encargo)

Separar tres paneles para no confundir volumen con éxito: **Datos** (cuánto conocemos), **Actividad** (cuánto hacemos), **Resultados** (qué ganamos).

| Panel | Indicador | Definición | Fuente |
|---|---|---|---|
| Datos | Empresas descubiertas | Altas de `companies` en el periodo por fuente | `discovery_results`, `company_sources` |
| Datos | Empresas únicas | Tras dedupe/agrupación por grupo | `companies` + relaciones |
| Datos | Empresas analizadas | Con análisis web o evaluación en el periodo | `website_analyses`, `assessments` |
| Datos | Empresas calificadas | Con Lead y Opportunity Score con cobertura suficiente | nuevos resultados |
| Datos | Leads de alta prioridad | Estratégico + Alto | nuevos resultados |
| Datos | Contactos encontrados | Personas + canales corporativos | `people`, `company_contacts` |
| Datos | Correos verificados | `verification_status=verified` | contactos |
| Datos | Contactos aptos para contactar | Elegibles según matriz para ≥ 1 canal | `Compliance` |
| Actividad | Correos enviados / entregados / rebotados | Por campaña, país, segmento | `email_deliveries`, eventos ESP |
| Actividad | Toques LinkedIn/teléfono/WhatsApp | Actividades registradas | `Pipeline` |
| Resultados | Respuestas / respuestas positivas | Clasificadas por `reply_analysis` y confirmadas | conversaciones |
| Resultados | Reuniones conseguidas | Actividades tipo reunión realizadas | `Pipeline` |
| Resultados | Propuestas enviadas | Deals en etapa "propuesta" | `Pipeline` |
| Resultados | Clientes contratados / ingresos | Deals ganados / importe firmado (introducido por humanos) | `Pipeline` |
| Resultados | Conversión por canal, país, sector | Reuniones ÷ contactos aptos contactados; ganados ÷ reuniones | combinadas |
| Costes | Coste de APIs por empresa descubierta | Σ coste proveedores de descubrimiento ÷ empresas únicas nuevas | `provider_usage_logs` |
| Costes | Coste por lead calificado / por reunión / por cliente | Σ coste externo (APIs + herramientas declaradas) ÷ resultado | combinadas |

Reglas: sin datos → "—", nunca 0 inventado (principio actual de la app); cada métrica con su definición visible; cohortes por mes de primer contacto.

## 3. Señales de necesidad

Señales nuevas propuestas para el DSL (`opportunity_signal_definitions`). Tipo de evidencia: **O** observed · **D** declared · **P** provider · **I** inferred.

| Código | Señal | Evidencia | Tipo | Servicio |
|---|---|---|---|---|
| `orders_via_whatsapp_or_form` | Pedidos/reservas por WhatsApp o formulario sin catálogo ni carrito | Enlaces `wa.me`/formulario + ausencia de e-commerce | O | Portal de pedidos B2B / e-commerce / automatización |
| `multi_location_no_portal` | Varias sedes sin portal/app de clientes o empleados | ≥ 3 ubicaciones con mismo dominio + sin login/portal detectado | O/I | Plataforma interna, integraciones |
| `hiring_manual_roles` | Ofertas de empleo para digitadores, auxiliares de inventario, facturación | Oferta publicada con fecha | D | Automatización de procesos |
| `hiring_it_roles` | Contrata desarrolladores o jefe de sistemas | Oferta publicada | D | Desarrollo a medida / staff augmentation / modernización |
| `einvoicing_obligation` | Pertenece a un grupo obligado a facturación electrónica con plazo | Sector/tamaño + calendario oficial | I | Integración de facturación |
| `no_integration_visible` | E-commerce/web sin pasarela de pago local ni integración evidente | Tecnologías detectadas | O | Integraciones API |
| `outdated_platform_confirmed` | Versión de CMS/framework fuera de soporte confirmada | Ya existe | O | Modernización |
| `legacy_tech_signals` | ASP.NET WebForms, Flash, PHP antiguo, IIS antiguo | Cabeceras/huellas | O | Modernización |
| `no_crm_signals` | Sin formularios conectados a CRM/automatización, sin chat | Tecnologías detectadas | O/I | CRM |
| `expansion_news` | Noticia de nueva sucursal, inversión, nuevo mercado | Noticia con URL y fecha | D | Escalabilidad, integraciones |
| `tender_published` | Publica licitación de software/sistemas | Aviso oficial | O | Según objeto |
| `customer_portal_missing` | Servicios recurrentes (educación, salud, financieras) sin área de clientes | Ausencia de login/área privada | O/I | Portal de clientes |
| `support_overload_signals` | Muchas reseñas mencionando "no contestan" (solo agregado, sin datos personales) | Reseñas (respetando condiciones del proveedor) | I | Atención automatizada / IA |
| `email_on_free_provider` | Dominio corporativo pero email de contacto en gmail/hotmail | Contactos | O | Dominio + correo corporativo (menor) |

## 4. Funcionalidades innovadoras (no solicitadas explícitamente)

1. **"Disparadores regulatorios" como producto**: calendario de obligaciones por país (facturación electrónica, homologación, nuevos campos fiscales) cruzado con
   sector/tamaño de las empresas → campaña "¿está preparado para X antes del dd/mm?". Es el argumento más verificable que existe hoy en Bolivia/Paraguay/Ecuador.
2. **Benchmark sectorial anónimo**: "su web carga en 9,2 s; la mediana de 48 clínicas de Santa Cruz analizadas es 4,1 s". Convierte la base en contenido y en
   argumento comparativo (solo agregados con muestra suficiente; nunca nombrar a otras empresas).
3. **Mapa de cuentas por grupo empresarial**: un grupo con 12 locales es una cuenta, con un decisor; evita 12 correos al mismo grupo.
4. **Win/loss learning**: al cerrar un deal, el motivo (precio, tiempo, sin necesidad, competidor) se vuelve dato para recalibrar pesos y playbooks.
5. **Modo "evento"**: antes de una feria, generar fichas de una página de los expositores priorizados y un plan de visita.
6. **Programa de socios con informes co-marcados**: contadores/agencias generan auditorías con su marca y derivan oportunidades.
7. **Bandeja "listo para contactar hoy"**: cola diaria priorizada por categoría, momento y canal permitido, con el mensaje ya preparado para revisión.
8. **Monitor de cambios en clientes ganados**: detectar nuevas necesidades en clientes actuales (upsell/mantenimiento), usando los mismos analizadores.
