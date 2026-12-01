# LeadScope 2.0 — Agentes de IA (AI Sales Assistant)

> Fecha: 2026-11-30 · Estado: **diseño**. Sustituye y concreta [`AI_SALES_AGENT.md`](AI_SALES_AGENT.md) con la numeración A1–A10 del encargo.
> Política: la IA investiga, recomienda y redacta borradores; **un humano aprueba cada contacto**; no hay envíos ni seguimientos autónomos.

## 1. Infraestructura existente que se reutiliza (verificada)

| Pieza | Archivo | Qué aporta |
|---|---|---|
| Registro de definiciones versionadas | `AIAnalysis/Application/Services/DefinitionRegistry.php` | prompt + JSON Schema + checksum en `ai_prompt_versions`; **rechaza** un prompt cambiado sin subir versión |
| Contrato de definición | `AIAnalysis/Domain/Contracts/AnalysisDefinition.php` (+ `RefinableDefinition`) | `type()`, `version()`, `schemaVersion()`, `systemPrompt()`, esquema, validación semántica |
| Ejecución y registro | `AiAnalysisRunner`, `AiAnalysisService`, `RunAiAnalysisJob` (cola `ai`, 3 intentos) | `ai_analyses` (modelo, versión, hash de entrada, tokens, stop reason, duración, intentos, error), `ai_analysis_results` (resultado validado + descartados) |
| Evidencia | `EvidencePackageBuilder`, `EvidencePackage`, contrato `EvidenceContributor` (tag `ai.evidence_contributors`) | ids citables, datos no disponibles, contenido externo en bloques `<untrusted_…>` |
| Cliente Claude | `Integrations/Infrastructure/Anthropic/*` | Structured Outputs, validación local completa del esquema, manejo de rechazos/`max_tokens`, fallback de rechazo, registro de tokens y coste |
| Tests | `AIAnalysis/Tests/*`, `ClaudeFixtures`, `Integrations/Tests/*` | patrones con `Http::fake` |

Definiciones actuales: `website_findings` 1.0.0, `business_opportunities` 1.0.0, `executive_summary` 1.0.0, `email_generation` 3.0.1, `commercial_report` 1.0.0,
`commercial_opportunity` 1.0.0. **Se conservan** (informes y fichas existentes las usan); A3, A4 y A7 las sustituyen funcionalmente para el flujo nuevo y las
antiguas dejan de ejecutarse automáticamente.

## 2. Contrato común de salida

Toda definición nueva incluye en su esquema:

```json
{
  "facts":           [{"statement":"","evidence_ref":"","source":"","observed_at":"","confidence":0.0}],
  "inferences":      [{"statement":"","based_on":["evidence_ref"],"confidence":0.0,"how_to_validate":""}],
  "unknowns":        [{"item":"","why_it_matters":""}],
  "recommendations": [{"action":"","rationale":"","depends_on":["inference index"]}],
  "warnings":        [""]
}
```

Validación semántica en Laravel (además del esquema):
1. `facts[].evidence_ref` debe estar en la lista de ids permitidos del paquete de evidencia → si no, **se descarta** (mecanismo actual).
2. Prohibido introducir cifras de facturación, empleados, presupuestos, nombres de personas, emails o teléfonos que no estén en la evidencia → análisis fallido (ampliación de la regla actual de contacto inventado).
3. Las `inferences` propuestas pueden guardarse como `company_facts` **solo** con `fact_type='inference'` y la confianza dada, nunca como `fact`.
4. Los textos dirigidos al prospecto (A7) llevan cada frase etiquetada (`fact_ref` / `question` / `offer` / `fixed`); una frase afirmativa sin `fact_ref` → rechazo.
5. La IA nunca escribe scores: no hay campo de score en ningún esquema; las recomendaciones de prioridad son texto.

## 3. Niveles de análisis

| Nivel | Uso | Modelo / esfuerzo (configurable en Settings › AI) | Disparo | Límite |
|---|---|---|---|---|
| **1 Básico** | Clasificar sector, perfil breve, tecnologías visibles | `claude-haiku-5-5` / `low` | Automático **solo** si la empresa pasa el filtro de calidad mínima (tiene web o ≥ 2 fuentes) y hay presupuesto; o en lote nocturno (Batch API, Fase 4) | presupuesto de partida |
| **2 Normal** | Análisis comercial de una cuenta calificada | `claude-sonnet-5-5` / `medium` | Manual (botón) en leads con Lead Score ≥ umbral (por defecto 50) | idem |
| **3 Profundo** | Investigación completa, estrategia, propuesta | `claude-opus-5-5` / `high` | **Solo manual**, con confirmación que muestra el coste estimado; nunca en lote | máx. N/mes configurable (por defecto 40) |

`ai_analyses.tier` registra el nivel; `BudgetGuard` decide antes de encolar (ver [`LEADSCOPE_2_COST_CONTROL.md`](LEADSCOPE_2_COST_CONTROL.md)).
Refusal fallback y `anthropic-version` se mantienen como hoy.

## 4. Agentes

| Agente | Tipo (`type`) | Nivel | Entrada (evidencia) | Salida principal | Reemplaza / reutiliza | Coste est. |
|---|---|---|---|---|---|---:|
| **A1 Account Research** | `account_research` | 1 | Ficha, fuentes, ubicaciones, texto saneado de la home y páginas "nosotros/servicios" (fetch SSRF-seguro existente), hechos vigentes | Resumen factual de la cuenta: actividad, líneas, público (B2B/B2C), presencia geográfica observada; `unknowns` | Nuevo | ≈ 0,002 USD |
| **A2 Business Profile** | `business_profile` | 1 | A1 + taxonomía de sectores | Sector/subsector propuesto (código de `sectors`), modelo de negocio, procesos típicos observables; todo como `inference` con confianza | Nuevo | ≈ 0,002 USD |
| **A3 Technology Research** | `technology_research` | 1 | Hallazgos de `TechnologyDetector`/`SiteSignals`, DNS/correo, evaluaciones técnicas y de seguridad | Tecnologías visibles (hechos), madurez digital, posibles problemas de integración (inferencias) | Reutiliza `website_findings` (que deja de ser automática) | ≈ 0,002 USD |
| **A4 Opportunity Analyst** | `opportunity_analysis` | 2 | Señales y servicios deterministas, hechos, playbook del sector | Oportunidades priorizadas con evidencia; servicios del catálogo **ya recomendados por reglas** (no añade servicios fuera de reglas) | Evoluciona `commercial_opportunity` 1.0.0 | ≈ 0,05 USD |
| **A5 Decision Maker Research** | `decision_maker_research` | 2 | Personas registradas (con origen), páginas de equipo publicadas, roles objetivo por sector | Rol recomendado y alternativo, persona registrada que encaja, **qué falta** para identificarla; nunca inventa personas | Nuevo | ≈ 0,03 USD |
| **A6 Sales Strategist** | `sales_strategy` | 2 | A1–A5, Lead/Opportunity Score con razones, canales permitidos por la matriz | Ángulo comercial, canal recomendado **entre los permitidos**, secuencia sugerida (solo como plan para humanos), objeciones probables | Nuevo | ≈ 0,05 USD |
| **A7 Message Writer** | `message_writing` | 2 (3 en cuentas estratégicas) | A6 + requisitos de la regla de contactabilidad (aviso de origen, prefijo, longitud por canal) | Borradores: email (asunto + cuerpo), nota LinkedIn ≤ 300 caracteres, mensaje LinkedIn, guion de llamada, WhatsApp solo si el canal está permitido | Evoluciona `email_generation` 3.0.1 → nueva estructura sin la frase fija "problemas que están frenando su crecimiento"; elección de servicio según necesidad (no chatbots por defecto) | ≈ 0,05 USD |
| **A8 Proposal Assistant** | `proposal_draft` | 3 | Deal, notas de reunión, oportunidades validadas, servicios | Estructura de propuesta: contexto, objetivos, alcance por fases, entregables, supuestos, riesgos, preguntas abiertas; **sin precios** salvo rangos introducidos por el usuario | Reutiliza `Reports` para PDF | ≈ 0,3 USD |
| **A9 Reply Analyst** | `reply_analysis` | 1 | Respuesta recibida (pegada por el usuario o capturada por IMAP en Fase 6) en `<untrusted_reply>` + historial | Clasificación (interesado, pide información, no ahora + fecha, derivado, no interesado, baja, fuera de oficina, rebote), datos extraídos, borrador de respuesta opcional. **Si detecta baja, se propone el opt-out y un humano lo confirma** (el sistema bloquea el contacto mientras tanto) | Nuevo | ≈ 0,002 USD |
| **A10 Sales Coach** | `sales_coaching` | 2 | Estado del deal, actividades, tiempos, resultados por segmento | Siguiente paso recomendado y fecha, riesgos del deal, preguntas para la reunión; **no cambia etapas** | Nuevo | ≈ 0,03 USD |

Costes: estimaciones de diseño con los precios de Haiku 5.5 / Sonnet 5.5 / Opus 5.5; se medirán en el piloto.

### 4.1 Orden y dependencias

```mermaid
flowchart LR
  A1 --> A2 --> A4
  A1 --> A3 --> A4
  A4 --> A6
  A5 --> A6 --> A7
  A6 --> A10
  A9 --> A10
  A4 --> A8
```

Cada agente lee resultados previos **vigentes** (por `input_hash`); si no existen, trabaja con lo disponible y lo declara en `unknowns`. No hay cadena automática
de nivel 2/3: el usuario decide.

## 5. Control por ejecución

| Control | Implementación |
|---|---|
| Entrada validada | DTO de entrada por agente + comprobación de datos mínimos antes de encolar (p. ej. A7 requiere canal permitido y destinatario) |
| Tokens | `max_tokens` por nivel; truncado de evidencia con límites como `EvidenceLimiter` |
| Coste | Estimación previa (`BudgetGuard`) + coste real en `provider_usage_logs` con `ai_analysis_id` y en `ai_analyses.estimated_cost_usd` |
| Idempotencia | Mismo `type` + `input_hash` + versión de prompt en las últimas N horas → se reutiliza el resultado (no se paga dos veces) |
| Errores | Los del cliente actual (`ClaudeExceptionHandler`): 429 con `Retry-After`, 5xx reintentables, 400/401 no; presupuesto agotado → estado `skipped_budget` |
| Registro | `ai_analyses` + `tracked_processes` + `activity_logs` (como hoy) |
| Prompt injection | Contenido de webs, respuestas y borradores en bloques `<untrusted_…>` con `<`/`>` neutralizados (mecanismo actual); ningún agente tiene herramientas que actúen |
| Idioma | `es` por defecto; `pt` para Brasil; configurable por mensaje |

## 6. Tests

- **Unitarios**: esquema compatible con la API (`test_every_schema_is_api_compatible` ya existe, se amplía), validación semántica (descartes, cifras inventadas, frases sin `fact_ref`), selección de modelo por nivel, cálculo de `input_hash`.
- **Integración (HTTP simulado)**: cada agente con `ClaudeFixtures` → resultado persistido, coste registrado, descarte de lo no evidenciado, presupuesto agotado no llama a la API.
- **Regresión**: los tests actuales de `email_generation` siguen pasando con 3.0.1 hasta que A7 la sustituya; la versión 4.x tiene sus propios tests.
- **Evaluación de calidad (manual, fuera de CI)**: conjunto dorado de 30 empresas bolivianas revisadas por el equipo; métricas: afirmaciones sin evidencia (objetivo 0), mensajes aprobados sin cambios, nota del revisor.
- **Real (explícito, separado)**: `php artisan integrations:smoke --provider=anthropic` con un prompt mínimo; nunca en `php artisan test`.

## 7. Riesgos

Alucinaciones (mitigado por contrato y validación), coste (niveles y presupuesto), sesgo de la playbook (los playbooks son hipótesis editables, no hechos),
datos personales en prompts (minimización, ver compliance L12), deriva de modelos (versionado de prompt + conjunto dorado antes de cambiar de modelo).
