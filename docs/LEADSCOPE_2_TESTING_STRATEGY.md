# LeadScope 2.0 — Estrategia de pruebas

> Fecha: 2026-11-30 · Línea base: **PHPUnit 306/306 (10 682 aserciones), Vitest 58/58** en `/home/javier/Desktop/javier/leadscope`, commit `2502e21`.

## 1. Principios

1. Se conservan **todos** los tests existentes; si un comportamiento cambia por decisión aprobada (p. ej. IA automática desactivada), el test se actualiza en el mismo cambio y se documenta en PROGRESS.
2. BD de pruebas `leads_intelligence_testing` (MySQL, `tests/TestCase.php` rechaza BD sin sufijo `_testing`). **Nunca ejecutar dos suites a la vez** sobre esa BD (se observó corrupción de resultados al solaparse dos ejecuciones el 2026-11-30).
3. Todo HTTP externo simulado (`Http::fake()`, `Http::preventStrayRequests()` en tests nuevos de integraciones); ningún envío real (`Mail::fake()`).
4. Pruebas reales contra proveedores: **separadas** — grupo PHPUnit `live` excluido por defecto en `phpunit.xml` y comando manual `php artisan integrations:smoke`. Un test simulado verde **no** declara una integración como verificada.
5. Cada módulo guarda sus tests en `app/Modules/<M>/Tests/{Unit,Feature}` (convención actual).

## 2. Tipos de prueba por área

| Área | Unit | Feature / integración | Específicos |
|---|---|---|---|
| Costes | `PriceBook` (precio vigente por fecha), cálculo de coste, estimación | `BudgetGuard` en allow/alert/degrade/block; job bloqueado no envía HTTP; CRM operativo con presupuesto agotado; alertas idempotentes | permisos `costs.manage` |
| Places / Discovery | mapeo de idioma/región por país; SKU según field mask | búsqueda BO con `Http::fake` (cuerpo contiene `languageCode=es`, `regionCode=BO`); purga de coordenadas/nombres según política aprobada | contrato del proveedor (`DiscoveryProviderInterface`) |
| Normalización | teléfonos por país (BO `+591`, PE `+51`, …); dedupe Places vs manual | — | tabla de casos por país |
| Compliance | evaluación de la matriz (específica > genérica; `draft` no habilita) | 6 tests de elegibilidad actuales + país sin regla bloqueado; `require_legal_basis` no relaja; supresión multicanal; aviso de origen | auditoría de cambios de regla |
| Prompts IA | esquema compatible con API; validación semántica (descartes, cifras/personas inventadas, frases sin `fact_ref`) | flujo con `ClaudeFixtures`; versión nueva registrada; cambio sin versión rechazado (existe) | coste por ejecución registrado |
| CRM | máquina de etapas, mapa a `commercial_status` | crear deal → etapas → won/lost con historial; email enviado crea comunicación; backfill idempotente (dry-run y real) | permisos `crm.*`, policies |
| Lead Score | cálculo por dimensión, cobertura, faltantes, versión | recálculo por evento sin duplicados (`input_hash`); pesos editables solo admin y suman 100 | **la IA no puede escribir el score** |
| Hechos | tipos y reglas (IA solo `inference`) | contribuidores desde análisis y evaluaciones; purga de caducados | |
| Sectores | mapeo a tipos/términos | búsqueda por sector genera consultas esperadas | |
| Migraciones | — | `migrate:fresh`, `migrate:rollback` completo, backfills sobre datos de fábrica (idempotencia: dos ejecuciones = mismo resultado) | |
| Aprobación humana | — | ningún job crea entregas sin aprobación de la versión actual; secuencias/agentes no envían | invariantes de `LEADSCOPE_2_COMPLIANCE.md` §6 |
| Frontend (Vitest) | utilidades de etiquetas, fórmulas de score, filtros | componentes nuevos (pipeline, Lead Score, matriz, costes) | |

## 3. Rendimiento y seguridad

- Consultas: tests que cuentan consultas (`DB::enableQueryLog`) en listados nuevos (pipeline, leads con filtros) para detectar N+1.
- Seguridad: los tests SSRF existentes (43 en `SsrfProtectionTest`) cubren todo fetch nuevo que use `SafeHttpFetcher`/`AnalysisContext`; tests de autorización por endpoint nuevo; sanitización HTML de propuestas.

## 4. Comandos

```bash
php artisan test                    # suite completa (sin grupo live)
php artisan test --group=live       # SOLO manual, consume APIs reales
npm test                            # Vitest
vendor/bin/pint --test              # formato
php artisan integrations:smoke      # comprobación real mínima tras desplegar (manual)
```
