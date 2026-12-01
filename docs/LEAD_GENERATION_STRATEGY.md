# Estrategia de adquisición de clientes B2B — Bolivia y Sudamérica primero

> Fecha: 2026-11-30 · Estado: **[PROPUESTA]**. Basada en la auditoría del código y en la investigación externa
> ([`BUSINESS_OPPORTUNITY_RESEARCH.md`](BUSINESS_OPPORTUNITY_RESEARCH.md), [`DATA_SOURCES_AND_APIS.md`](DATA_SOURCES_AND_APIS.md),
> [`COMPLIANCE_AND_OUTREACH.md`](COMPLIANCE_AND_OUTREACH.md)).
> **Ninguna tasa de respuesta o conversión de este documento es un dato**: la aplicación aún no ha enviado ni un correo real. Los "potenciales" son juicios
> cualitativos (Alto/Medio/Bajo) que deben validarse midiendo (§12).

## 1. Respuesta a la pregunta central

**Cómo convertir la aplicación en el sistema principal de adquisición de Astra Nexus:**

1. **Cambiar el objetivo**: de "webs malas de restaurantes" a **cuentas con capacidad de pago y una necesidad de proceso demostrable**
   (Lead Score + Opportunity Score, ver [`LEAD_SCORING_MODEL.md`](LEAD_SCORING_MODEL.md)).
2. **Multiplicar las fuentes con disparadores reales**: obligaciones regulatorias (facturación electrónica), licitaciones, contratación y expansión,
   además de Google Places y la web corporativa.
3. **Llegar a personas, no a info@**: identificar al decisor por cargo, con procedencia y permiso por país.
4. **Orquestar varios canales permitidos** (email, LinkedIn manual, teléfono, alianzas, eventos, contenido, licitaciones) con un pipeline que mida
   reuniones, propuestas e ingresos, no correos enviados.
5. **Usar lo que ya es único de la app** (auditorías técnicas y de seguridad con evidencia) como **regalo de entrada** que abre reuniones.

## 2. Perfil de cliente ideal (ICP) inicial

| Segmento | Tamaño | Países | Por qué ahora | Oferta de entrada | Contrato objetivo |
|---|---|---|---|---|---|
| **S1. Distribuidoras, importadoras, mayoristas y retail con sucursales** | Mediana/grande | BO (Santa Cruz, La Paz, Cochabamba), PY, PE | Facturación SIN multi-sucursal, homologación de productos (plazo 31-12-2026), Ley 1733; SIFEN en Paraguay por grupos 2026–2027 | Diagnóstico de integración facturación↔ERP/POS | Integración + app de preventa/portal B2B + mantenimiento |
| **S2. Agroindustria y exportadores** | Mediana/grande | BO (Santa Cruz), PY, BR | Trazabilidad, facturación de traslado en frontera (desde 2026-05-04), integración con aduana/bancos | Taller de trazabilidad | Sistema de trazabilidad/logística + BI |
| **S3. Salud privada (clínicas y redes)** | Mediana | BO, PE, EC, CO | Agenda, facturación a seguros, facturación sectorial | Auditoría de experiencia del paciente digital (citas, web, seguridad) | Gestión de citas + portal + integraciones |
| **S4. Educación privada (universidades, institutos, colegios grandes)** | Mediana/grande | BO, PE, EC | Admisiones, cobranza, facturación de servicios educativos | Auditoría del embudo de admisión online | CRM de admisiones + pagos + integraciones |
| **S5. Financieras y cooperativas** | Mediana | BO, PE, EC, PY | Reporting regulatorio, autoservicio, atención | Auditoría de seguridad pasiva + UX | Portales, automatización, integraciones (ciclo de venta largo) |
| **S6. Construcción e inmobiliarias** | Mediana | BO, PE, PY | CRM de ventas de unidades, seguimiento de obra | Demo de CRM inmobiliario | CRM + portal de clientes |
| **S7. Logística y transporte** | Mediana | BO, PE, CL | Tracking, integración con clientes | Diagnóstico de visibilidad de envíos | TMS a medida / integraciones |
| **S8. SMB de alto potencial** (cadenas pequeñas, franquicias, e-commerce en crecimiento) | Pequeña con señales | BO, LatAm | Señales de crecimiento | Auditoría web/seguridad gratuita (ya existe) | Proyecto puntual + evolución |

Prioridad inicial: **S1 > S2 > S3 > S4** en Bolivia (disparador regulatorio + caja), luego los mismos segmentos en Paraguay y Perú (facturación electrónica
y cercanía), después Chile, Colombia, Ecuador, Brasil (idioma y registros abiertos), México/Centroamérica y España/Europa (vía alianzas, ver §10).

## 3. Técnicas de adquisición — evaluación

Escala cualitativa (no medida). Coste = coste externo aproximado (herramientas/APIs), sin contar horas internas.

| # | Técnica | A quién | Datos necesarios | Automatización posible (permitida) | APIs/herramientas | Coste aprox. | Dificultad | Potencial | Riesgos |
|---|---|---|---|---|---|---|---|---|---|
| 1 | **Email personalizado con evidencia** | Decisores S1–S8 donde la matriz lo permita | Empresa, decisor, email verificado, hallazgos, necesidad | Investigación, redacción, verificación, secuencias, captura de respuestas | Claude, verificador (≈ 1,8–8 USD/1.000), SES (≈ 0,10 USD/1.000) | Bajo | Media | **Alto** en BO/LatAm; **muy limitado** en ES/DE/IT | Reputación del dominio; leyes por país |
| 2 | **LinkedIn manual asistido** | Gerentes generales, operaciones, TI, comerciales | Empresa, nombre y cargo, URL de perfil introducida a mano | Solo redacción, recordatorios y registro de actividad; **el envío es manual** | Ninguna API (Sales Navigator opcional, sin integración) | Sales Navigator opcional | Baja | **Alto** para cuentas grandes | Condiciones de LinkedIn: nada de scraping ni bots |
| 3 | **WhatsApp Business** | Contactos que lo **solicitaron** o publicaron el número para consultas y dieron permiso | Opt-in registrado | Plantillas aprobadas, seguimiento de conversaciones | WhatsApp Business Platform (≈ 0,085 USD/mensaje marketing en "Rest of LatAm", dato de un BSP, confianza media) | Bajo | Media | Medio (canal de **seguimiento**, no de primer contacto) | Bloqueo del número, leyes de CO/PE |
| 4 | **Auditoría gratuita como lead magnet** | S3, S4, S5, S8 y cualquier cuenta con web | Web + análisis existentes | Generación del informe PDF ya existe; añadir versión "cliente" y landing | PageSpeed, analizadores propios, Claude | Muy bajo | Baja | **Alto** como apertura de reunión | No alarmar; no afirmar vulnerabilidades; análisis pasivo |
| 5 | **Alianzas** (agencias de marketing, consultoras, contadores/estudios tributarios, integradores de facturación, proveedores de hosting, cámaras) | Socios que ya tienen la relación con el cliente | Lista de socios, acuerdos de referidos | CRM de socios, informes co-marcados, reparto de comisiones | — | Bajo | Media | **Alto** (sobre todo contadores en BO por la normativa SIN, y agencias en ES) | Dependencia del socio |
| 6 | **Marketplaces** (Upwork, Workana, Freelancer, Malt) | Proyectos publicados | Perfil de agencia, portafolio | **Solo notificaciones nativas** de cada plataforma; prohibido scraping (Upwork/Fiverr) | — | Comisiones 0–20 % | Baja | Medio (proyectos pequeños, mucha competencia) | Términos de las plataformas |
| 7 | **Licitaciones y compras públicas** | Entidades públicas, multilaterales (BID, Banco Mundial, CAF) | Palabras clave, registros de proveedor | Alertas automáticas donde hay API/datos abiertos (TED, PNCP, DNCP, SECOP, Mercado Público, OCDS); SICOES: revisión asistida | APIs públicas gratuitas | Muy bajo | Media | Medio-alto (importes altos, ciclos largos) | Requisitos de registro, garantías, plazo de pago |
| 8 | **Contenido y posicionamiento** | Todo el ICP | Datos agregados de los análisis | Informes sectoriales generados desde la BD (agregados, anónimos), landing por sector | Claude, app | Bajo | Media | Medio (efecto acumulativo) | No publicar datos de empresas identificables sin permiso |
| 9 | **Eventos y ruedas de negocio** (Expocruz/Rueda de Negocios CAINCO, ferias sectoriales) | S1, S2 y grandes cuentas | Lista de expositores (pública), agenda | Preparación de fichas de cuenta y mensajes antes del evento | — | Inscripción/stand | Media | **Alto** en Bolivia (relación personal) | Coste de tiempo |
| 10 | **Referidos de clientes actuales** | Red de clientes existentes | Clientes satisfechos | Recordatorios, programa de referidos | — | Bajo | Baja | Alto | — |
| 11 | **Re-activación de la base** (detección de nuevas oportunidades en empresas ya registradas) | Leads descartados/antiguos | Historial + nuevas señales | Re-análisis periódico, alerta si cambia una señal (p. ej. nueva sucursal, nueva obligación) | Analizadores existentes | Muy bajo | Baja | Medio | Frecuencia de contacto |
| 12 | **Llamada en frío con guion** | S1–S7 en BO/PE/PY | Teléfono corporativo (ya existe) | Lista priorizada, guion generado, registro de resultado | — | Bajo | Baja | Medio-alto en BO (cultura de relación) | Registros de no llamar (AR No Llame, MX REPEP, CO Ley 2300) |

## 4. Prospección por email — diseño

- **Segmentación**: país × sector × tamaño × necesidad detectada. Cada segmento tiene su plantilla base aprobada y su argumento (playbook, ver `AI_SALES_AGENT.md` §6).
- **Personalización**: un hecho observado (no un "problema"), una hipótesis en forma de pregunta, una oferta de valor concreta y una sola llamada a la acción.
- **Propuestas por tamaño**: grandes → reunión de diagnóstico de 30 min con responsable de operaciones/TI; medianas → auditoría/diagnóstico gratuito;
  pequeñas con señales → informe automático + llamada.
- **Secuencia tipo** (respetando §4.7 de compliance): día 0 email; día 4–5 LinkedIn manual (si hay perfil); día 7 seguimiento con un dato nuevo
  (p. ej. resumen de la auditoría); día 14 último email con salida ("¿lo retomamos en 3 meses?"). Se detiene ante cualquier respuesta, rebote o baja.
- **Medición**: entregados, rebotes, respuestas, respuestas positivas, reuniones, por variante de mensaje, segmento y versión de prompt.
- **Volumen inicial**: 20 correos/día por dominio y subir según rebotes/quejas (calentamiento), no según objetivos de volumen.

## 5. LinkedIn — diseño permitido

1. La app identifica la empresa y propone **roles** a buscar (gerente general, operaciones, TI, comercial, finanzas según playbook).
2. El usuario busca en LinkedIn **manualmente** y pega la URL del perfil y el cargo; la app registra fuente `linkedin_manual` y fecha.
3. La app genera nota de conexión (≤ 300 caracteres) y mensaje posterior; el usuario los envía a mano y marca "enviado".
4. Recordatorios de seguimiento y registro de la conversación (pegado manual o resumen).
5. La página de empresa en LinkedIn (seguidores, nº de empleados declarado) puede anotarse manualmente como señal de tamaño con su fuente.

Prohibido: extensiones de automatización, scraping, envío masivo de invitaciones (User Agreement §8.2).

## 6. WhatsApp Business — diseño permitido

- **No como primer contacto en frío.** Se usa cuando el prospecto lo pide ("escríbanme por WhatsApp") o facilita el número con ese fin; se registra
  `consent_records.channel = whatsapp` con la evidencia.
- Integración futura vía WhatsApp Business Platform (Cloud API) con plantillas aprobadas, solo para seguimiento, recordatorios de reunión y envío de informes.
- La detección de "WhatsApp publicado en la web" (ya existe en `HomepageInspector`/`SiteSignals`) se usa como **señal de proceso manual**
  (posible necesidad de automatización de atención/pedidos), no como permiso para escribir.

## 7. Auditoría gratuita como estrategia comercial

La app ya produce evidencia que la competencia no suele tener. Convertirla en un activo de ventas:

| Pieza | Contenido | Estado |
|---|---|---|
| **Mini-informe (1 página)** para adjuntar o enlazar | 3 hallazgos medidos con su valor, impacto en lenguaje de negocio, comparación con la mediana del sector/ciudad (cuando haya muestra) | Nuevo (reutiliza `Reports`) |
| **Informe completo** tras aceptar reunión | Consolidado existente (rendimiento, seguridad pasiva, SEO, móvil, accesibilidad, conversión) + oportunidades de proceso del sector | Existe (`consolidated`), adaptar a español/marca |
| **Landing "Solicite su diagnóstico"** | Formulario con consentimiento → crea lead `inbound` (base legal clara) | Nuevo |
| **Diagnóstico de procesos** (no web) | Cuestionario de 10 preguntas por sector → informe de oportunidades de automatización | Nuevo |

Reglas: siempre "análisis externo y pasivo, no es una prueba de penetración"; nunca detalles explotables; no amenazar con consecuencias; ofrecer el
informe, no imponerlo. Métrica: % de mini-informes que generan reunión.

## 8. Alianzas

| Socio | Qué aporta | Cómo lo soporta la app |
|---|---|---|
| Contadores y estudios tributarios (BO, PY, EC) | Detectan primero la obligación de adaptar sistemas al SIN/SIFEN/SRI | Módulo de partners: referidos, estado, comisión; informe co-marcado |
| Integradores/proveedores de facturación electrónica | Clientes que necesitan integraciones a medida que ellos no hacen | Lista de socios + oportunidades compartidas |
| Agencias de marketing y diseño (BO, LatAm, **España**) | Clientes con necesidades de desarrollo; en España, vía legal para llegar a empresas sin email en frío | White-label de auditorías; subcontratación |
| Consultoras de negocio/ERP | Proyectos de implantación que requieren desarrollo a medida | Pipeline compartido |
| Cámaras (CAINCO, CNC, CNI, Cámara de Comercio de Lima…) | Eventos, ruedas de negocio, directorio de socios | Preparación de eventos, importación manual de expositores con fuente |
| Hosting/infraestructura | Clientes con sistemas legados | Referidos |

## 9. Licitaciones

- **Bolivia (SICOES)**: sin API ni datos abiertos actuales → revisión diaria asistida (palabras clave: software, sistema, desarrollo, plataforma, implementación,
  licencia), seguimiento de PAC de entidades y de sitios propios (p. ej. BCB). Verificar términos de SICOES antes de automatizar consultas.
- **Con datos abiertos/API**: TED (UE), PNCP (Brasil), DNCP-OCDS (Paraguay), SECOP (Colombia), Mercado Público (Chile, ticket), OCDS Uruguay/Perú.
  → Módulo `Tenders` que importa avisos, filtra por CPV/UNSPSC/palabras clave de software y crea oportunidades.
- **Multilaterales** (BID, Banco Mundial, CAF, UNGM): avisos de consultoría TI; Bolivia es país miembro del BID.
- Requisitos: registro de proveedor extranjero (confirmado en PE, UY, EC, CL, CO, BR según investigación), garantías, experiencia demostrable.

## 10. Expansión: España y Europa

- Email en frío prácticamente bloqueado (España, Alemania, Austria, Italia: consentimiento previo incluso B2B). Francia y Reino Unido más flexibles.
- Estrategia: alianzas con agencias españolas (subcontratación/white-label), contenido e inbound (landing + diagnóstico con consentimiento),
  marketplaces europeos (Malt), eventos. Kit Digital no es accesible directamente sin domicilio fiscal en la UE.
- Requisitos previos: revisión jurídica (representante art. 27 RGPD, RAT, LIA), versión inglesa/portuguesa del agente.

## 11. Embudo objetivo y responsabilidades

```mermaid
flowchart LR
  D[Descubrimiento multifuente] --> E[Enriquecimiento:<br/>tamaño, decisor, canal]
  E --> Q[Calificación:<br/>Lead + Opportunity Score]
  Q -->|Estratégico/Alto| R[Investigación de cuenta IA<br/>+ revisión humana]
  Q -->|Medio| N[Nutrición: contenido,<br/>re-análisis periódico]
  Q -->|Bajo/No contactar| X[Archivo / supresión]
  R --> C[Contacto multicanal permitido<br/>email · LinkedIn manual · teléfono · socio · evento]
  C --> A[Respuesta clasificada]
  A -->|Interés| M[Reunión de diagnóstico]
  M --> P[Propuesta]
  P --> W[Cliente ganado → mantenimiento recurrente]
  A -->|No ahora| N
  A -->|Baja| X
```

## 12. Plan de validación (primeros 90 días)

| Semana | Acción | Resultado esperado (medible) |
|---|---|---|
| 1–2 | Fase A (marca, dominio, matriz BO, prompts en español, scoring v1 manual) | Sistema listo para enviar legalmente en Bolivia |
| 3–4 | 100 cuentas S1/S3 en Santa Cruz y La Paz: descubrimiento + enriquecimiento manual asistido + calificación | Lista priorizada con cobertura de datos medida |
| 5–8 | Contacto a las 40 mejores (email + LinkedIn manual + llamada) con secuencia de 3 toques | Tasa de respuesta y reuniones **medidas por primera vez** |
| 9–12 | Ajustar segmentos, mensajes y pesos; abrir canal de contadores/integradores | Coste por reunión y primeras propuestas |

Decisiones go/no-go por segmento según reuniones conseguidas, no según correos enviados.
