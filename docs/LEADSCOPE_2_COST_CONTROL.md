# LeadScope 2.0 — Control de costes

> Fecha: 2026-11-30 · Presupuesto del propietario: **50–100 USD/mes** en APIs y servicios externos.
> Precios: tarifas oficiales consultadas el 2026-11-30 (fuentes y confianza en [`DATA_SOURCES_AND_APIS.md`](DATA_SOURCES_AND_APIS.md));
> Claude según la referencia oficial de la API (coincide con `config/anthropic.php → pricing`). Las cifras de tokens por agente son **estimaciones de diseño**:
> deben medirse en el piloto antes de fijar límites definitivos.

## 1. Estado actual (verificado en código y BD de desarrollo)

| Elemento | Situación |
|---|---|
| Registro de uso | `UsageRecorder::record(provider, operation, unit, quantity, costUsd, model, integrationLogId)` en `provider_usage_logs` |
| Coste en USD | Solo Claude (`ClaudeClient::recordUsage` × tabla local `config/anthropic.php → pricing`). Places, PageSpeed y Web Risk: solo nº de peticiones |
| Límites | `assertWithinMonthlyLimit(provider, limit)` en **peticiones**: Places `GOOGLE_PLACES_MONTHLY_REQUEST_LIMIT=2000` (también en Settings › Discovery). Claude sin límite mensual, solo rate limit por minuto |
| SKU de Places | El field mask de búsqueda incluye `websiteUri`, teléfonos, `rating`, `userRatingCount` → **Text/Nearby Search Enterprise** (35 USD/1.000; 1.000 gratis/mes) |
| IA automática | `ai.auto_run_after_website_analysis=true` → 3 análisis con `claude-opus-5-5` (4/20 USD por MTok) por cada empresa analizada; la generación de email hace 2 pasadas |
| Consumo observado | 47 análisis IA ≈ 5,55 USD (≈ 0,12 USD/análisis); 141 peticiones PageSpeed; 10 peticiones Places |
| UI | `/integrations`: uso del mes y coste IA estimado |

## 2. Precios de referencia

| Proveedor / SKU | Precio | Cupo gratuito | Confianza |
|---|---|---|---|
| Places Text/Nearby Search **Essentials (IDs Only)** | 0 | ilimitado | alta |
| Places Text/Nearby Search Pro (nombre, dirección, tipos, estado) | 32 USD/1.000 | 5.000/mes | alta |
| Places Text/Nearby Search **Enterprise** (web, teléfono, rating) | 35 USD/1.000 | 1.000/mes | alta |
| Place Details Essentials / Pro / Enterprise | 5 / 17 / 20 USD/1.000 | 10.000 / 5.000 / 1.000 | alta |
| PageSpeed Insights | sin coste directo (cuota diaria; cifra no verificada) | — | media |
| Claude Haiku 5.5 | 0,10 / 0,50 USD por MTok (entrada/salida, prompts ≤ 100K) | — | alta |
| Claude Sonnet 5.5 | 2 / 10 USD por MTok | — | alta |
| Claude Opus 5.5 | 4 / 20 USD por MTok | — | alta |
| Claude Batch API | −50 % | — | alta |
| Claude lectura de caché | ≈ 0,1× del precio de entrada | — | alta |
| Verificación de email (MillionVerifier) | ≈ 1,78 USD/1.000 (pack de 50.000 por 89 USD) | — | media |
| Amazon SES | 0,10 USD/1.000 emails | — | alta |
| Hunter.io | desde 49 USD/mes (2.000 créditos) | plan gratuito limitado | media |

## 3. Presupuesto propuesto (objetivo 75 USD, límite duro 100 USD)

| Partida | Límite mensual | Alerta | Al superar | Justificación |
|---|---:|---:|---|---|
| **Global** | 100 USD | 70 USD | bloquear todo lo de pago; CRM y operaciones locales siguen | techo del propietario |
| Anthropic (Claude) | 50 USD | 35 USD | **degradar**: deep → off; standard → off; basic sigue hasta el límite global | principal consumo variable |
| Google Places | 20 USD | 10 USD | bloquear nuevas búsquedas (las existentes en curso terminan) | con el cupo gratuito suele ser 0 |
| Verificación de email | 10 USD (cuando se integre, Fase 3) | 7 USD | bloquear verificación; el envío exige verificación → se pausa la preparación | |
| Reserva / otros (SES, Web Risk, pruebas reales) | 20 USD | — | bloquear | |

Hunter u otros proveedores de contactos **no caben** de forma permanente en el presupuesto (49 USD/mes ≈ media partida): solo un mes de piloto de cobertura
en Bolivia con aprobación explícita (Fase 3).

### 3.1 Capacidad estimada con 50 USD de Claude

| Nivel | Modelo / esfuerzo | Tokens estimados por ejecución (entrada / salida) | Coste estimado | Volumen mensual de ejemplo | Coste |
|---|---|---|---:|---:|---:|
| 1 Básico | Haiku 5.5 / `low` | 8K / 1,5K | ≈ 0,0016 USD | 3.000 | ≈ 5 USD |
| 2 Normal | Sonnet 5.5 / `medium` | 12K / 3K | ≈ 0,054 USD | 400 | ≈ 22 USD |
| 3 Profundo | Opus 5.5 / `high` | 30K / 8K | ≈ 0,28 USD (puede duplicarse por pensamiento adaptativo) | 40 | ≈ 11–22 USD |
| **Total** | | | | | **≈ 38–49 USD** |

Hoy, con Opus 5.5 automático, 400 empresas analizadas costarían ≈ 400 × 3 × 0,12 ≈ 144 USD: **por encima del presupuesto** → la Fase 0 cambia el comportamiento por defecto.

### 3.2 Capacidad estimada de Places

Con field mask Enterprise: 1.000 peticiones gratis/mes × hasta 20 lugares = hasta 20.000 lugares/mes sin coste; a partir de ahí 0,035 USD/petición.
Alternativa (Fase 5, tras medir): IDs Only (gratis) → descartar `place_id` ya conocidos → Place Details solo para nuevos.

## 4. Diseño

### 4.1 Componentes (todos en `Integrations`, reutilizando `UsageRecorder`)

| Componente | Responsabilidad |
|---|---|
| `provider_prices` + `PriceBook` | Precio vigente por (proveedor, SKU, unidad); seed con fuente y fecha; editable por admin; histórico |
| `UsageRecorder` (ampliado) | Registrar `sku`, `unit_cost_usd`, coste calculado (`quantity × unit_cost`, descontando cupo gratuito a nivel de informe, no de registro), `company_id`, `ai_analysis_id`, `tier`. Firma retrocompatible (parámetros opcionales con nombre) |
| `BudgetGuard` | `canSpend(provider, estimatedUsd): BudgetDecision` (`allow`, `allow_with_alert`, `degrade`, `block`) con el gasto del mes + estimación; se llama **antes de encolar** y **dentro del job antes de la llamada HTTP** (cubre colas acumuladas) |
| `provider_budgets` | Límites por ámbito, umbral de alerta, acción |
| `BudgetExceeded` (excepción) | Igual que `UsageLimitExceededException`: no reintentable, falla el job con mensaje claro y deja el registro de negocio en estado `skipped_budget` |
| Alertas | `ActivityLogger` nivel `warning` + notificación existente del dashboard; una por umbral y mes (idempotente) |
| Informe de costes | `/integrations` → pestaña Costes: por proveedor, SKU, día, empresa, nivel IA, acumulado vs presupuesto, proyección lineal a fin de mes |

### 4.2 Estimación previa por operación

| Operación | Estimación |
|---|---|
| Búsqueda Places | `estimatedRequests()` (ya existe en el adaptador) × precio del SKU que implica el field mask |
| Análisis IA | `max_tokens` del nivel × precio de salida + tamaño del paquete de evidencia (`count_tokens` local aproximado: caracteres/4) × precio de entrada |
| Verificación | nº de direcciones × precio |

### 4.3 Degradación (sin detener el CRM)

| Situación | Comportamiento |
|---|---|
| Claude ≥ alerta | aviso en UI y registro |
| Claude ≥ límite de partida | nivel 3 y 2 desactivados (botones con motivo); nivel 1 permitido mientras el global lo permita; generación de mensajes usa plantillas sin IA |
| Global ≥ límite | todo lo de pago bloqueado; descubrimiento, análisis IA y verificación muestran "Presupuesto mensual alcanzado"; CRM, notas, actividades, compliance, informes con datos existentes y análisis locales (seguridad/técnico sin proveedores) siguen funcionando |
| Cambio de mes | automático (consulta por mes natural en la zona horaria de Settings) |

### 4.4 Reglas de consumo por defecto (Fase 0)

1. `ai.auto_run_after_website_analysis` → **false**; en su lugar, nivel 1 automático solo si el Lead Score preliminar supera un umbral (Fase 2) o a petición.
2. Modelo por nivel en Settings › AI (no un único `ai.model`); el actual `ai.model` pasa a ser el del nivel 2 para compatibilidad.
3. Doble pasada del correo (`email_marketing_review`) → solo en nivel 2/3.
4. Análisis no urgentes (nivel 1 masivo) → Batch API (−50 %) en un job nocturno (Fase 4).
5. Prompt caching en system prompt + playbooks (prefijo estable) (Fase 4).

## 5. Métricas de coste

Coste de APIs por empresa descubierta · por empresa analizada · por lead calificado · por reunión · por cliente; consumo por proveedor/SKU/nivel;
% del presupuesto consumido y proyección. Sin datos → "—" (regla existente de no inventar métricas).

## 6. Tests

`UsageRecorder` registra SKU y coste; `PriceBook` elige precio vigente por fecha; `BudgetGuard` en cada umbral (allow/alert/degrade/block) y cambio de mes;
un job bloqueado no llama al proveedor (`Http::assertNothingSent`); el CRM responde con el presupuesto agotado; idempotencia de alertas; permisos (solo admin edita precios y presupuestos).

## 7. Riesgos

| Riesgo | Mitigación |
|---|---|
| Precios desactualizados | `verified_at` visible; aviso si > 90 días; los precios son configuración, no código |
| Pensamiento adaptativo dispara tokens de salida | `max_tokens` por nivel; medición real en el piloto; límite por ejecución |
| Cupos gratuitos de Google mal contabilizados | El cupo se aplica en el informe (consumo del mes − cupo), no en el registro; tolerancia del 10 % documentada |
| Facturación real distinta de la estimada | Conciliar mensualmente con la consola de Google Cloud y Anthropic (tarea manual en el checklist mensual) |
