# LeadScope 2.0 — Plan de migración de datos

> Fecha: 2026-11-30 · Principios: migraciones aditivas; backfills por comando idempotente con `--dry-run` por defecto; nada destructivo sin decisión registrada;
> copia de seguridad (`mysqldump`, ver `docs/DEPLOYMENT.md`) antes de cada despliegue con migraciones; los datos de producción no se tocan durante el desarrollo.

## 1. Orden de despliegue por fase

1. Backup → 2. `php artisan migrate --force` → 3. comandos de sincronización (`ai:sync-prompts`, `opportunities:sync-catalog`, seeders idempotentes de precios/sectores/matriz/ciudades) →
4. backfills con `--dry-run`, revisión, ejecución real → 5. `php artisan queue:restart` → 6. `integrations:smoke` (manual) → 7. lista de comprobación de Settings.

## 2. Backfills previstos

| Fase | Comando | Qué hace | Idempotencia |
|---|---|---|---|
| 0 | `db:seed --class=ProviderPriceSeeder` | Inserta precios vigentes (con fuente y fecha) si no existen | clave (provider, sku, effective_from) |
| 0 | `db:seed --class=ContactabilityRuleSeeder` | Inserta filas `draft` | clave única de la regla |
| 0 | `db:seed --class=DiscoveryCitySeeder` | Ciudades LatAm (ya idempotente) | `geoname_id` |
| 0 | `leads:renormalize-phones` | Recalcula `phone_normalized` con prefijos LatAm (no cambia `phone`) | recalcula determinista |
| 1 | `crm:backfill-deals` | Crea deal para empresas `contacted/follow_up/converted` (dev actual: 0 casos) | un deal abierto por empresa creado por backfill |
| 2 | `leads:backfill-tax-ids` | `tax_id=vat_number`, `tax_id_type=PIVA` | solo donde `tax_id` es null |
| 2 | `scoring:backfill-latest` | `is_latest` en `score_results` | recalcula |
| 2 | `intelligence:rebuild-facts` | Hechos desde análisis y evaluaciones existentes | `is_current` por clave/fuente |
| 3 | `leads:backfill-contact-provenance` | `origin`, `verification_status`, `obtained_at` en contactos | solo nulls |

## 3. Estados comerciales → pipeline

`companies.commercial_status` se conserva (filtros, presets, dashboard). Mapa de **deal → estado de cuenta** (un sentido):

| Etapa del deal | `commercial_status` resultante |
|---|---|
| Discovered | new |
| Investigated | in_review |
| Qualified, ContactPrepared, Approved | interesting |
| Contacted | contacted |
| Replied, MeetingScheduled, ProposalSent, Negotiation | follow_up |
| Won | converted |
| Lost | discarded (solo si no hay otro deal abierto) |

Backfill inverso (estado → deal) solo para `contacted` → Contacted, `follow_up` → Replied, `converted` → Won (con importe nulo y nota "migrado").
Los cambios manuales de `commercial_status` siguen permitidos para empresas sin deal.

## 4. Google Places — opciones de remediación (decisión D4)

| Etapa | Acción | Impacto en datos | Requiere |
|---|---|---|---|
| A | Atribución "Google Maps" correcta; dejar de guardar `discovery_results.name/address` cuando caduca el candidato (vaciar campos) | Pierde el nombre en el historial de resultados de búsqueda caducados (la empresa creada no cambia) | Aprobación D4 |
| B | Coordenadas: `expires_at` de Places a 30 días; purga de `companies.latitude/longitude` de origen Places tras 30 días salvo que provengan de otra fuente | El mapa de empresas pierde la posición; se puede volver a pedir (Place Details Essentials, cupo gratuito 10.000/mes) | Aprobación D4 |
| C | Nombre/dirección/teléfono/web: marcar procedencia por campo; sustituir por datos de fuentes propias (web oficial, registro) cuando existan; los que solo vienen de Places, refrescar por `place_id` al mostrar o purgar | Alto: un lead sin otra fuente quedaría sin nombre → requiere refresco con coste | Opinión legal + aprobación |

Recomendación: A y B en Fase 0 (bajo impacto y alineados con texto literal de la política); C tras opinión legal. Antes de A/B: backup y comando con `--dry-run` que muestra cuántas filas cambian.

## 5. Reversión

Cada migración con `down()` probado. Backfills: los de columnas nuevas se revierten con la migración; los de recálculo (`phone_normalized`) guardan valor previo en el log de auditoría.
Purgas (Places A/B) **no son reversibles**: por eso requieren decisión explícita y backup.
