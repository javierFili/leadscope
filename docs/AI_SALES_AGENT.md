# Diseño del agente comercial con IA

> Fecha: 2026-11-30 · Estado: **[PROPUESTA]**. Lo que existe hoy está marcado como tal.
> Base existente: `AIAnalysis` (definiciones versionadas + JSON Schema + validación local + descarte de lo no evidenciado),
> `EvidencePackageBuilder` + `EvidenceContributor`, `ClaudeClient` (Structured Outputs, fallback de rechazo, registro de tokens/coste),
> `Outreach` (compositor, revisión humana, elegibilidad), `CommercialOpportunity` (señales y servicios deterministas).

## 1. Qué existe hoy

| Capacidad pedida | Hoy |
|---|---|
| Analizar la empresa | **Sí, solo su web** (`website_findings`, `business_opportunities`, `executive_summary`, `commercial_opportunity`) |
| Comprender el sector | Solo vía `business_category` de Google; el prompt incluye ejemplos de restaurante/hotel/clínica/inmobiliaria/retail |
| Identificar necesidades / relacionarlas con servicios | Sí, pero las necesidades salen de reglas sobre la **web**; servicios limitados al catálogo web |
| Identificar interlocutor | **No** (no hay personas) |
| Seleccionar canal | **No** (solo email) |
| Correo personalizado | **Sí** (2 pasadas, estructura fija, 7 acciones) |
| Mensaje LinkedIn / WhatsApp | **No** |
| Propuesta inicial, preguntas de reunión | Parcial: `commercial_opportunity` genera *talking points* y propuesta de mejora |
| Siguiente paso, analizar respuestas, clasificar interés, actualizar estado | **No** (no se capturan respuestas) |

## 2. Principio de diseño: flujo orquestado, no agente autónomo

El "agente" se implementa como un **workflow controlado por código** (cadena de jobs en la cola `ai`), donde cada paso es una llamada a Claude
con salida estructurada validada. **No** se le da a Claude un bucle libre con herramientas que envían mensajes. Motivos:

1. Coste y latencia previsibles (cada paso tiene presupuesto de tokens y modelo propio).
2. Auditoría: cada paso queda en `ai_analyses` con versión de prompt, hash de entrada y resultado validado (ya existe).
3. Seguridad comercial y legal: **ningún paso puede enviar** nada; los envíos siguen pasando por `Outreach` (aprobación humana + Compliance).
4. Encaja con la arquitectura (sin infraestructura nueva, colas en BD).

Solo el paso de **investigación de cuenta** (§4, A1) podría beneficiarse de herramientas (búsqueda web del lado de Anthropic) — opcional y con límite de usos.

## 3. Contrato de salida común: hechos, hipótesis, recomendaciones

Todas las definiciones nuevas comparten esta estructura obligatoria (JSON Schema):

```json
{
  "facts":        [{ "statement": "...", "evidence_ref": "web.contact.whatsapp", "source_url": "...", "observed_at": "2026-11-30" }],
  "hypotheses":   [{ "statement": "...", "based_on": ["evidence_ref", "..."], "confidence": 0.6, "how_to_validate": "pregunta en reunión / dato a obtener" }],
  "recommendations": [{ "action": "...", "rationale": "...", "depends_on_hypotheses": [0] }],
  "unknowns":     ["dato que falta y por qué importa"],
  "warnings":     ["..."]
}
```

Reglas validadas en Laravel (además del esquema):
- Un `fact` sin `evidence_ref` permitido → **se descarta** (como hoy).
- Los textos dirigidos al prospecto (email, LinkedIn, WhatsApp) **solo pueden afirmar `facts`**; las `hypotheses` solo pueden aparecer como **pregunta**
  ("¿Gestionan los pedidos de sucursales con hojas de cálculo?"), nunca como afirmación ("Sabemos que gestionan…"). Se comprueba pidiendo a Claude
  que etiquete cada frase del mensaje con su origen (`fact_ref` / `question` / `offer`) y rechazando frases afirmativas sin `fact_ref`.
- Datos de contacto, nombres de personas, cifras o clientes de referencia que no estén en la evidencia → análisis fallido (ampliación de la regla actual).

## 4. Pasos del agente (definiciones nuevas en `AIAnalysis/Application/Definitions`)

| Paso | Definición | Entrada (evidencia) | Salida | Modelo sugerido | Disparo |
|---|---|---|---|---|---|
| A1 | `account_research` | ficha, fuentes, web (texto saneado de home + "quiénes somos" + "servicios"), señales, tecnologías, noticias/empleo si existen | perfil de negocio factual: actividad, líneas de negocio, clientes objetivo (B2B/B2C), sedes, indicios de tamaño, **sector propuesto** (código de la taxonomía) | Haiku 5.5 (clasificación/extracción) | Tras enriquecimiento, solo si Lead coverage ≥ 0,5 |
| A2 | `needs_mapping` | A1 + playbook del sector (§6) + catálogo de servicios | necesidades hipotéticas por proceso (ventas, operaciones, inventario, atención, finanzas, RR. HH.), cada una con evidencia, confianza y **cómo validarla**; servicios del catálogo relacionados | Sonnet 5.5 | Leads Alto/Estratégico |
| A3 | `stakeholder_map` | personas de la empresa (Fase C) con cargo y fuente | interlocutor recomendado (rol, no solo nombre), alternativo, por qué; nunca inventa personas | Haiku 5.5 | Si hay ≥ 1 persona |
| A4 | `channel_plan` | canales disponibles + matriz de Compliance (país × canal × tipo de contacto) | canal recomendado y secuencia (p. ej. email → LinkedIn manual → llamada), **solo entre canales permitidos** que le pasa el código | Determinista + Haiku para la justificación | Siempre antes de redactar |
| A5 | `message_pack` | A1–A4 + hallazgos + tono por país | email (asunto + cuerpo), nota de conexión LinkedIn (≤ 300 caracteres), mensaje LinkedIn tras aceptar, mensaje WhatsApp (solo si hay base: el contacto lo pidió/publicó para consultas comerciales y la política lo permite), guion de llamada de 30 s | Sonnet 5.5 (Opus 5.5 para cuentas estratégicas) | Manual ("Preparar contacto") |
| A6 | `proposal_outline` | A1–A2 + notas de reunión | propuesta inicial: problema, objetivos, alcance por fases, entregables, supuestos, riesgos, preguntas abiertas, **sin precio** salvo que el usuario introduzca rangos | Opus 5.5 | Manual, tras reunión |
| A7 | `meeting_prep` | A1–A2 + historial | 8–12 preguntas de descubrimiento por proceso, hipótesis a validar, objeciones probables y respuestas, casos de uso relevantes | Sonnet 5.5 | Al agendar reunión |
| A8 | `reply_analysis` | respuesta recibida (texto saneado, como `<untrusted_reply>`) + historial | clasificación: interesado / pide info / no ahora (fecha) / derivado a otra persona / no interesado / baja / fuera de oficina / rebote; sentimiento; datos extraídos (persona derivada, fecha sugerida); **si es baja → el código registra opt-out sin esperar a nadie** | Haiku 5.5 | Al llegar una respuesta (Fase E) |
| A9 | `reply_draft` | A8 + contexto | borrador de respuesta/seguimiento para revisión humana | Sonnet 5.5 | Manual / sugerido |
| A10 | `next_best_action` | estado del pipeline + A8 + fechas | siguiente paso recomendado y fecha (llamar, enviar caso de uso, proponer reunión, pausar 90 días, cerrar) — el **cambio de estado** lo confirma el usuario | Determinista + Haiku | Diario (job programado) |

`email_generation` actual se mantiene y evoluciona a la parte "email" de A5 (nueva versión del prompt, ver §7).

## 5. Supervisión humana (política)

| Acción | Política por defecto | Configurable |
|---|---|---|
| Primer contacto (cualquier canal) | **Aprobación humana obligatoria** (regla actual de 4 ojos para email) | Solo un administrador puede crear una "política de automatización autorizada" (segmento, canal, plantilla aprobada, límites); se audita |
| Seguimientos dentro de una secuencia aprobada | Se envían automáticamente **solo** si el contacto no respondió, sigue elegible (re-chequeo) y la plantilla/versión fue aprobada | Sí, por secuencia |
| Respuestas a mensajes recibidos | Borrador; nunca envío automático | No |
| LinkedIn | **Nunca automatizado**: el sistema prepara el texto y el usuario lo copia/pega en LinkedIn y registra la acción | No (condiciones de LinkedIn) |
| WhatsApp | Solo mediante WhatsApp Business Platform con plantillas aprobadas y base de contacto documentada; envío manual confirmado | Ver `COMPLIANCE_AND_OUTREACH.md` |
| Opt-out detectado por A8 | Se registra automáticamente (protege al prospecto) | No |

## 6. Playbooks sectoriales (datos, no prompts)

Para que el agente "entienda que no vendemos páginas web", cada sector tiene un **playbook** editable (tabla `sales_playbooks` o config), que se inyecta como evidencia:

| Sector | Procesos típicos | Necesidades frecuentes (hipótesis a validar) | Servicios del catálogo | Interlocutores |
|---|---|---|---|---|
| Distribución / mayoristas / importadoras | pedidos, inventario multi-almacén, rutas, cobranza, preventa | pedidos por WhatsApp/Excel, falta de visibilidad de stock, conciliación manual, integración con facturación electrónica | ERP/gestión, app de preventa/campo, portal B2B de pedidos, integraciones, BI | Gerente general, gerente comercial, jefe de operaciones/logística, finanzas |
| Clínicas / redes de salud privadas | citas, historia clínica, facturación a seguros, laboratorio | agenda telefónica, recordatorios manuales, informes dispersos | gestión de citas, portal de pacientes, integraciones, automatización, BI | Director médico/administrativo, gerente de operaciones, TI |
| Constructoras / inmobiliarias | presupuestos, avance de obra, compras, ventas de unidades, postventa | seguimiento de obra en planillas, CRM de ventas inexistente | gestión de proyectos, CRM inmobiliario, portal de clientes, app de campo | Gerente general, gerente de proyectos, comercial |
| Logística / transporte | flota, despachos, seguimiento, tarifas | tracking manual, integración con clientes | TMS a medida, integraciones API, app de conductor, portal de seguimiento | Operaciones, comercial, TI |
| Educación privada | admisiones, matrícula, pagos, campus virtual | admisión por formularios sueltos, cobranza manual | CRM de admisiones, portal académico/pagos, integraciones | Rector/director administrativo, marketing, TI |
| Retail / cadenas | inventario, POS, e-commerce, fidelización | stock desincronizado entre tiendas y web | integraciones POS↔e-commerce, BI, app de fidelización | Gerente comercial, operaciones, e-commerce |
| Agroindustria / industria | producción, trazabilidad, mantenimiento, calidad | registros en papel, trazabilidad para exportación | sistemas de trazabilidad, mantenimiento, BI, IoT ligero | Gerente de planta/operaciones, calidad, gerencia |
| Hostelería en grupo | reservas, multi-local, compras centralizadas | reservas por teléfono, compras por local | reservas/pedidos, gestión multi-local, BI | Gerente de operaciones, dirección |
| Servicios profesionales | captación, propuestas, gestión de casos | CRM inexistente, documentos manuales | CRM, automatización documental con IA, portal de clientes | Socio director, gerente |
| Financieras / cooperativas | originación, atención, cumplimiento | onboarding manual, atención saturada | portales de autoservicio, automatización, integraciones, IA de atención | Gerencia, operaciones, TI, cumplimiento |

Los playbooks son **hipótesis de trabajo** del equipo comercial, no hechos; el agente las usa para formular preguntas, no afirmaciones.

## 7. Cambios necesarios en el prompt de correo actual

1. Sustituir el texto fijo "hemos encontrado algunos problemas que están frenando su crecimiento" por una apertura basada en **un hecho observado** o en el sector.
2. Quitar la prioridad por defecto de chatbots; elegir la propuesta desde `needs_mapping` y el playbook.
3. Posicionamiento: "soluciones de software para procesos de negocio" (gestión, integración, automatización, datos, IA aplicada); la web es un servicio más.
4. Idioma y registro por país (tuteo/usted, español de Bolivia/LatAm vs España, portugués para Brasil, inglés para resto de Europa).
5. Firma y marca de Astra Nexus desde Settings (hoy Solutiontec).
6. Mencionar GDPR solo si la empresa está en el EEE; en LatAm, mencionar la normativa local solo con evidencia y sin tono alarmista.
7. Longitud por canal y una sola llamada a la acción (reunión de 20 min / informe gratuito).

## 8. Coste por cuenta (estimación de diseño, no medición)

Precios Anthropic vigentes (referencia de la skill oficial `claude-api`, caché 2026-11-03; coinciden con `config/anthropic.php`):
Opus 5.5 4 $/20 $ por MTok entrada/salida · Sonnet 5.5 2 $/10 $ · Haiku 5.5 0,10 $/0,50 $ (prompts ≤ 100K) · **Batch API −50 %** · lectura de caché ≈ 0,1× del precio de entrada.

| Paso | Tokens aprox. (entrada/salida) | Modelo | Coste aprox. por cuenta |
|---|---|---|---|
| A1 account_research | 8K / 1,5K | Haiku 5.5 | ≈ 0,002 $ |
| A2 needs_mapping | 10K / 3K | Sonnet 5.5 | ≈ 0,05 $ |
| A4 + A5 message_pack (una pasada) | 12K / 3K | Sonnet 5.5 | ≈ 0,05 $ |
| A7 meeting_prep (solo reuniones) | 12K / 4K | Sonnet 5.5 | ≈ 0,06 $ |
| A6 proposal_outline (solo reuniones) | 15K / 6K | Opus 5.5 | ≈ 0,18 $ |

Supuestos: el pensamiento adaptativo consume tokens de salida y puede elevar estas cifras; medir con `provider_usage_logs` en una prueba de 20 cuentas antes de fijar presupuestos.
Ahorros: ejecutar A1 en **Batch** por la noche (−50 %), cachear system prompt + playbook (prefijo estable), no ejecutar IA en leads *Bajo/No contactar*.
Comparación: hoy se registraron ≈ 0,12 $/análisis IA de media en desarrollo, con 3 análisis automáticos por empresa analizada.

## 9. Evaluación de calidad

- **Conjunto dorado**: 30 empresas reales de Bolivia/LatAm revisadas por el equipo, con el perfil, necesidades y mensaje "correctos" esperados.
- Métricas automáticas: % de afirmaciones sin evidencia (objetivo 0), % de mensajes que pasan la validación a la primera, longitud, idioma correcto.
- Métricas humanas: % de mensajes aprobados sin cambios, nota 1–5 del revisor.
- Métricas de negocio (las que importan): tasa de respuesta positiva y de reunión por versión de prompt (requiere Fase E/F).
- Cada cambio de prompt = nueva versión (ya obligatorio por `DefinitionRegistry`) → comparar métricas por versión.

## 10. Riesgos

| Riesgo | Mitigación |
|---|---|
| Alucinación de hechos sobre la empresa | Contrato hechos/hipótesis, descarte por `evidence_ref`, revisión humana |
| Inyección de instrucciones desde webs o respuestas | Contenido externo dentro de bloques `<untrusted_…>` con `<`/`>` neutralizados (ya existe); nunca herramientas de envío en el modelo |
| Tono invasivo o falsas urgencias | Reglas de estilo + revisión humana + métricas de quejas/bajas |
| Coste descontrolado | Ejecución condicionada por Lead Score, presupuesto mensual USD por proveedor, Batch nocturno |
| Incumplir condiciones de LinkedIn/WhatsApp | Sin automatización en LinkedIn; WhatsApp solo vía API oficial con plantillas y base de contacto |
| Datos personales | Minimización: solo nombre, cargo, perfil profesional público y fuente; retención y derechos según `COMPLIANCE_AND_OUTREACH.md` |
