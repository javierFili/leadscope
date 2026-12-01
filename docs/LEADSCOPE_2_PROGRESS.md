# LeadScope 2.0 — Progreso

> Se actualiza al cerrar cada paso. Ruta del proyecto: `/home/javier/Desktop/javier/leadscope` (antes `Agent-leads`, renombrado el 2026-11-30).

## Línea base (2026-11-30)

| Comprobación | Resultado |
|---|---|
| Commit | `2502e21` (master) |
| PHPUnit | 306/306, 10 682 aserciones |
| Vitest | 58/58 |
| Documentación de auditoría | 11 documentos (`APP_OVERVIEW_FOR_CHATGPT.md`, `CURRENT_STATE_AUDIT.md`, …) + 9 `LEADSCOPE_2_*` |

## Estado por fase

| Fase | Estado | Aprobada | Notas |
|---|---|---|---|
| 0 Configuración, LATAM, compliance, Places, prompts, costes | Hecha (código) | Sí (2026-11-30, mensaje del propietario: "arranquemos con la fase 0,1,2") | Ver tabla de pasos abajo |
| 1 CRM básico | Hecha (código) | Sí (misma aprobación) | Ver tabla de pasos abajo |
| 2 Discovery B2B, sectores, sucursales, hechos, Lead Score | Hecha (código) | Sí (misma aprobación) | Ver tabla de pasos abajo |
| 3 Contact Intelligence | Hecha (código), salvo 3.4 | Sí (2026-12-01, "vamos con la fase 1,2,3 de una") | 3.4 depende de D6 |
| 4 AI Sales Assistant | No iniciada | No | |
| 5 Nuevas fuentes | No iniciada | No | |
| 6 Analítica y expansión | No iniciada | No | |

## Decisiones registradas

| # | Decisión | Fecha | Fuente |
|---|---|---|---|
| — | `email.require_legal_basis` desactivado por defecto | 2026-11-18 | Propietario (CLAUDE.md) |
| — | Presupuesto APIs 50–100 USD/mes; aprobación humana de cada contacto; sin envíos autónomos | 2026-11-30 | Master prompt LeadScope 2.0 |
| D3 | Solo Bolivia `reviewed` en la matriz de contactabilidad; resto `draft` | 2026-11-30 | Propietario |
| D5 | Presupuestos: global 30, DeepSeek 20, Google Places 10 USD/mes | 2026-11-30 | Propietario |
| D7 | Opportunity Score legado: fuera de la UI y de los filtros en la Fase 2; se sigue calculando y guardando (API y columna intactas) | 2026-12-01 | Recomendación del plan aplicada con la aprobación de la Fase 2; revisable |
| — | Taxonomía inicial de 12 sectores B2B (+ subsectores) propuesta por el equipo técnico a partir de `LEAD_GENERATION_STRATEGY.md` y `LEAD_SCORING_MODEL.md`; editable en Leads › Sectores | 2026-12-01 | Pendiente de validación del propietario |
| D4 | Google Places: opción (b) — purgar coordenadas y nombre/dirección de resultados de descubrimiento tras 30 días; no migrar `companies` a `place_id` | 2026-12-01 | Propietario ("vamos con todo"), se aplicó la opción recomendada; revisable tras opinión legal |

## Fase 0 — estado por paso (2026-12-01)

| Paso | Estado | Notas |
|---|---|---|
| 0.1 Defaults Astra Nexus | Hecho | País `BO`, moneda `USD`, 9 servicios; envío bloqueado sin empresa/email del remitente (`sender_details_missing`) |
| 0.2 Logo/marca configurables | Hecho | `public/brand-logo.png` opcional; sin textos de Solutiontec en UI/email/PDF con los defaults |
| 0.3 Plantillas `es` | Hecho | 3 plantillas `es` añadidas (las `it` se conservan); idioma por defecto `OUTREACH_DEFAULT_LANGUAGE=es` |
| 0.4 Geografía LatAm | Hecho | 18 países LatAm + IT, ES (~50 800 ciudades GeoNames cities500 del 2026-12-01) |
| 0.5 Teléfonos LatAm | Hecho | |
| 0.6 Places idioma/región/SKU/purga | Hecho | Idioma derivado del país; SKU por field mask; **D4 opción (b)** |
| 0.7 Costes y presupuestos | Hecho | Con tests (`CostControlTest`) |
| 0.8 Niveles IA | Hecho | Con tests; IA automática desactivada por defecto (test) |
| 0.9 Prompt de email 4.0.0 | Hecho | |
| 0.10 Matriz de contactabilidad | Hecho | |
| 0.11 `integrations:smoke` | Hecho (sin probar en real) | Ejecutar manualmente con las claves reales |
| 0.12 Documentación | Hecho | `INTEGRATIONS`, `COMPLIANCE`, `EMAIL_WORKFLOW`, `AI_ANALYSIS`, `MODULES`, `DATABASE` |

**Fase 0 terminada a nivel de código (2026-12-01).**

## Fase 1 — estado por paso (2026-12-01)

| Paso | Estado | Notas |
|---|---|---|
| 1.1 Módulo `Crm`, enums | Hecho | `DealStage` (12), `ActivityType`, `LostReason` |
| 1.2 Migración (6 tablas) | Hecho | + `suggested_stage` y `created_by_backfill` en `deals` |
| 1.3 Servicios | Hecho | `DealService`, `ActivityService`, `MeetingService`, `ProposalService` (PDF con dompdf, HTML saneado), `CommunicationRecorder` |
| 1.4 Sincronización de cuenta | Hecho | `AccountStatusSync`; Lost solo descarta si no hay otro deal abierto |
| 1.5 Listeners de Outreach | Hecho | Envío → comunicación + actividad + Contacted (abre deal si no hay); aprobación → *Approved* sugerida (evento nuevo `EmailApproved`) |
| 1.6 Permisos | Hecho | `crm.view` (todos), `crm.manage` (administrador, analista) |
| 1.7 UI | Hecho | `/crm` (columnas por etapa + lista + tareas pendientes), panel de deal, pestaña "Actividad y oportunidades" en la ficha |
| 1.8 Dashboard | Hecho | Embudo CRM + resultados por moneda; el embudo anterior pasa a "Embudo de datos" |
| 1.9 `crm:backfill-deals` | Hecho | Dry-run por defecto (`--apply`), idempotente; Converted → Won con importe nulo |

## Fase 2 — estado por paso (2026-12-01)

| Paso | Estado | Notas |
|---|---|---|
| 2.1 Sectores | Hecho | Tabla `sectors` + `SectorSeeder` (12 sectores + subsectores), página Leads › Sectores (edición: `settings.manage`) |
| 2.2 Búsqueda | Hecho | Sector/subsector → consulta de texto; región (departamento) filtra ciudades y entra en la consulta; filtro con/sin web |
| 2.3 Sucursales y grupos | Hecho | `company_locations` (mismo dominio/ID fiscal + otro place id = sucursal), `company_groups` (solo humanos; sin UI de agrupación todavía) |
| 2.4 IDs fiscales | Hecho | `TaxIdValidator` con dígitos de control; extracción desde la web; deduplicación por ID fiscal; `leads:backfill-tax-ids` |
| 2.5 `CompanyIntelligence` | Hecho | `company_facts`, `FactRecorder`, `CompanyFactReader`, contribuidores Places/evaluación técnica/búsqueda, `intelligence:rebuild-facts`, `intelligence:expire-facts` |
| 2.6 Catálogo y señales v2 | Hecho | 9 servicios Astra Nexus + 4 señales de negocio sobre hechos; `evidence_type` |
| 2.7 Lead Score | Hecho | Perfil `lead` versionado, `LeadScoreCalculator`/`LeadScoreService`, `input_hash`, faltantes y evidencia por dimensión, recálculo por eventos, `scoring:lead` |
| 2.8 Filtros | Hecho | Sector, tamaño, sedes, categoría/rango de Lead Score, tecnología, necesidad, servicio, tipo de email, personas |
| 2.9 Opportunity Score legado | Hecho | Fuera de la UI (lista, ficha, dashboard); se sigue calculando (D7) |
| 2.10 Ficha | Hecho | Pestañas "Inteligencia" (hechos con evidencia/fuente/fecha/confianza/tipo, sedes, ID fiscal) y "Lead Score" |

## Fase 3 — estado por paso (2026-12-01)

| Paso | Estado | Notas |
|---|---|---|
| 3.1 Personas y procedencia | Hecho | `company_people` + columnas en `company_contacts`; `leads:backfill-contact-provenance` (dry-run por defecto) |
| 3.2 Servicio de personas y UI | Hecho | `PeopleService`, API `/companies/{uuid}/people`, pestaña "Personas y contactos" |
| 3.3 Personas publicadas | Hecho | Job en cola `analysis` con `ProcessTracker`; ≤ 2 páginas de equipo del propio sitio con el fetch seguro; solo nombre + cargo publicados |
| 3.4 Verificación de email por proveedor | **Pendiente (D6)** | No se ha contratado proveedor; ningún email aparece como verificado sin método (test) |
| 3.5 Supresión multicanal y retención | Hecho | Teléfono y perfil (hash); `leads:enforce-contact-retention` diario con `--dry-run` |
| 3.6 Matriz con persona/tipo/origen | Hecho | Elegibilidad usa `subject_type`, `origin` del contacto; canales no-email solo con regla "permitido con baja" |

## Registro de cambios

### 2026-12-01 — Paso 0.10 completado

- Matriz `contactability_rules` (país × canal × tipo de destinatario × origen → regla) evaluada antes del ajuste global: sin regla `reviewed` para el país del destinatario (o país desconocido) el contacto queda bloqueado aunque `require_legal_basis=false`; `consent_required`, `review_required`, `legitimate_interest` y `blocked` nunca se relajan con ese ajuste. `EligibilityResult` guarda la regla aplicada y sus requisitos.
- Versionado: editar un borrador lo cambia; editar una regla revisada crea un borrador v+1 y la revisada sigue aplicándose hasta revisar el nuevo, que retira las versiones anteriores. Todo auditado (`compliance.rule_*`).
- API `GET/POST /api/v1/compliance/rules`, `PUT …/{uuid}`, `POST …/{uuid}/review|retire`; permiso nuevo `compliance.rules.manage` (solo administrador). Pestaña "Matriz de contactabilidad" (por defecto) en `/compliance`; la comprobación de elegibilidad acepta país.
- Seeder: solo Bolivia `reviewed` (decisión del propietario 2026-11-30, D3); resto `draft`.
- Supresiones por canal y por hash del email.
- Tests: `ContactabilityRuleTest` (nuevo), `EligibilityTest` ampliado; los tests anteriores crean una regla revisada con `TestCase::allowContact()`. Traducciones es/it añadidas (incluidas las que faltaban de costes, ajustes y composer).
- Verificación: PHPUnit 331/331 (11 175 aserciones), Vitest 58/58, Pint limpio, `npm run build` OK, `down()` de las 3 migraciones nuevas probado.

**Efecto en datos existentes**: tras desplegar, ejecutar `ContactabilityRuleSeeder`. Las empresas sin país, o de países sin regla revisada (p. ej. IT), quedan **bloqueadas para contacto** hasta revisar su regla en Compliance › Matriz.

### 2026-12-01 — Fases 1, 2 y 3 (código)

- **Fase 1 (CRM)**: módulo `Crm` completo (ver tabla). Tests `CrmPipelineTest` (7): ciclo Discovered→Won con historial y sincronización de cuenta, Lost con motivo, email enviado → comunicación + actividad + Contacted (idempotente), aprobación → etapa sugerida, actividades/reuniones/propuestas (versiones, PDF, HTML saneado), permisos, backfill.
- **Fase 2**: sectores, búsqueda por sector/región, sucursales, IDs fiscales LatAm, módulo `CompanyIntelligence`, catálogo v2, Lead Score explicable, filtros, Opportunity Score legado fuera de la UI. Tests `CompanyIntelligenceTest` (5), `TaxIdValidatorTest` (14).
- **Fase 3**: personas con procedencia y caducidad, procedencia de contactos, extracción de personas publicadas, supresión por teléfono/perfil, retención, matriz con tipo/origen del contacto. Tests `ContactIntelligenceTest` (6).
- **Verificación**: PHPUnit 380/380 (13 039 aserciones), Vitest 58/58, Pint limpio, `npm run build` OK, `down()` de las 8 migraciones nuevas probado.
- Traducciones es/it (~350 claves). Documentación: `MODULES.md`, `DATABASE.md`, `COMPLIANCE.md`.
- Cambio de comportamiento: la lista de leads ordena/filtra por Lead Score y categoría; el dashboard muestra la distribución del Lead Score (la API conserva las claves antiguas).

**Tras desplegar las Fases 1–3** (después de los pasos de la Fase 0): `php artisan migrate`; `db:seed --class="App\Modules\Discovery\Database\Seeders\SectorSeeder"`;
`php artisan opportunities:sync-catalog`; backfills con revisión previa (sin `--apply` primero): `crm:backfill-deals`, `leads:backfill-tax-ids`,
`leads:backfill-contact-provenance`; después `intelligence:rebuild-facts` y `scoring:lead`; `php artisan queue:restart`.

**Riesgos y pendientes**: D6 (verificación de email); la taxonomía de sectores y los umbrales del Lead Score son una propuesta a validar; la UI para agrupar empresas en `company_groups` queda para una iteración posterior; el extractor de personas es conservador (solo nombre junto a un cargo reconocible) y debe probarse con sitios reales.

## Lista de comprobación de Settings tras desplegar la Fase 0

Los valores ya guardados en la tabla `settings` no cambian con los nuevos defaults. Revisar en Settings: General (país, moneda, zona horaria, idioma),
Email (remitente, empresa, pie, BCC interno, teléfono, web, colores), AI (idioma, servicios, niveles), Discovery (país/ciudad por defecto).

### 2026-12-01 — Pasos 0.3, 0.4, 0.6, 0.7/0.8 (tests), 0.9, 0.12

- **0.7/0.8**: `CostControlTest` (12 tests): precios con unidades gratuitas y precio desconocido = null; atribución por empresa/nivel; presupuestos por proveedor y global con una alerta por mes; **con presupuesto agotado no se hace ninguna petición HTTP** y el análisis IA falla con mensaje claro mientras el CRM sigue funcionando; niveles por proveedor; DeepSeek (modo JSON, uso con caché, respuestas inválidas/truncadas/vacías rechazadas, saldo agotado); SKU de Places; API de presupuestos con permisos y auditoría. Test de que la IA no se ejecuta sola tras el análisis web.
- **0.9**: prompt `email_generation` 4.0.0: textos fijos sin afirmaciones no medidas (es/it/en), servicios solo según necesidad observada, chatbot no por defecto, aviso fijo de origen del contacto + baja antes de la despedida, español por defecto; aviso al revisor si la IA afirma pérdida de clientes/ventas/crecimiento.
- **0.3**: 3 plantillas en español; idioma por defecto `es`.
- **0.4**: ciudades de AR, BR, CL, CO, EC, MX, PY, PE, UY, VE, BZ, CR, SV, GT, HN, NI, PA; idioma de resultados según el país (`country_languages`); vista del mapa por país.
- **0.6 / D4 (b)**: la retención borra también latitud/longitud de la empresa; `discovery:purge-expired-candidates` (con `--dry-run`) borra nombre/dirección de `discovery_results` tras 30 días (`data_purged_at`, migración nueva).
- **Verificación**: PHPUnit 348/348, Vitest 58/58, Pint limpio, `npm run build` OK, `down()` de las 4 migraciones nuevas probado.

**Tras desplegar**: `php artisan migrate`, `db:seed --class=…EmailTemplateSeeder`, `…DiscoveryCitySeeder`, `…CostControlSeeder`, `…ContactabilityRuleSeeder` (todos idempotentes), y revisar Settings (lista de abajo). Probar `php artisan integrations:smoke` con las claves reales (gasta céntimos).
