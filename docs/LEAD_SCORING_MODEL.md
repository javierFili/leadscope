# Modelo de calificación: Lead Score y Opportunity Score

> Fecha: 2026-11-30 · Estado: **[PROPUESTA]** — nada de este documento está implementado todavía.
> Base existente que se reutiliza: `Scoring` (perfiles versionados, pesos editables que suman 100, cobertura), `CommercialOpportunity`
> (señales con DSL, lógica trivalente, catálogo editable, hash de entradas, historial), `Compliance` (elegibilidad).

## 1. Principios

1. **Explicable**: cada punto tiene una regla, una evidencia y una fuente. La UI muestra fórmula, dimensiones, contribuciones y razones (como hoy).
2. **Determinista**: el score lo calcula código. Claude puede *proponer* señales (p. ej. clasificar el sector o leer una noticia), pero esa propuesta entra
   como señal de tipo `inferred` con su confianza, y nunca modifica el score directamente.
3. **Dato ausente ≠ cero**: se mantiene el mecanismo de **cobertura**. Un lead con poca información no se castiga ni se premia: se marca *Datos insuficientes*.
4. **Hechos ≠ hipótesis**: cada señal lleva `evidence_type` = `observed` (medido/publicado), `declared` (la empresa lo dice: web, nota de prensa, oferta de empleo),
   `provider` (dato de un proveedor externo) o `inferred` (deducido por regla o IA). Las `inferred` pesan menos y nunca se citan como hechos en un mensaje.
5. **No es una probabilidad**: Lead Score y Opportunity Score son **índices de priorización**. Solo se podrá hablar de probabilidad cuando haya resultados
   reales suficientes para calibrar (ver §8).
6. **Nunca se inventa presupuesto ni facturación**: la capacidad se expresa en **niveles** con evidencia, no en importes.

## 2. Tres ejes, dos scores

| Eje | Pregunta | Dónde va |
|---|---|---|
| **Capacidad estimada** | ¿Puede pagar un proyecto de software (5–6 cifras USD o un contrato recurrente)? | Lead Score |
| **Necesidad tecnológica** | ¿Qué problema concreto podemos resolver y con qué evidencia? | Opportunity Score |
| **Accesibilidad comercial** | ¿Podemos llegar a un decisor por un canal legítimo y permitido? | Lead Score + puerta de Compliance |

- **Lead Score (0–100)** = atractivo comercial de la **cuenta** (empresa): capacidad, encaje, momento, accesibilidad, recurrencia, calidad de datos.
- **Opportunity Score (0–100)** = valor y relevancia de las **oportunidades tecnológicas** detectadas en esa cuenta.

Una cadena hotelera con web correcta puede tener Lead Score alto y Opportunity Score medio (hay que descubrir la necesidad en la reunión);
un restaurante con web pésima puede tener Opportunity Score alto y Lead Score bajo (no puede pagar). El sistema actual solo ve el segundo caso.

## 3. Lead Score

```
LeadScore = round( Σ w_d · v_d / Σ w_d )   sobre dimensiones DISPONIBLES
coverage  = Σ w_d disponibles / 100
```

| Dimensión | Peso | Cómo se calcula (0–100) | No disponible cuando |
|---|---:|---|---|
| **C. Capacidad estimada** | 30 | Nivel de tamaño estimado (tabla §3.1) × confianza del nivel | Ninguna señal de tamaño |
| **F. Encaje ICP** | 20 | Sector (tabla editable por sector: p. ej. distribución 90, salud privada 85, logística 85, construcción 80, educación privada 80, manufactura 80, retail en cadena 75, hostelería en grupo 70, restaurante individual 30) × país prioritario (BO 1,0 · resto Sudamérica 0,9 · MX/CA 0,8 · ES 0,8 · UE 0,7) | Sector desconocido |
| **G. Momento / crecimiento** | 15 | Señales en los últimos 180 días: nuevas sucursales (+30), contratación de perfiles operativos o TI (+25), expansión a otro país (+25), noticia de inversión/financiación (+25), licitación publicada (+20), nueva línea de negocio (+15); tope 100 | Sin fuentes de noticias/empleo conectadas |
| **A. Accesibilidad comercial** | 15 | Decisor identificado con cargo (+35), email corporativo verificado (+25), teléfono corporativo (+15), formulario (+10), WhatsApp Business publicado (+10), LinkedIn corporativo (+5); tope 100 | Nunca (0 = sin canal) |
| **R. Potencial recurrente** | 10 | Complejidad operativa: múltiples sedes (+40), operaciones con inventario/logística/agenda (+30), sector regulado o con obligaciones de facturación electrónica/reportes (+30) | Sin datos de operación |
| **Q. Calidad y actualidad** | 10 | Media de: completitud de ficha, frescura (≤ 30 d 100, ≤ 90 d 60, ≤ 365 d 30, resto 10), nº de fuentes independientes que coinciden (1 → 40, 2 → 75, ≥ 3 → 100) | Nunca |

Pesos editables en *Settings › Scoring* (perfil nuevo `lead`), versionados como los actuales.

### 3.1 Capacidad estimada (niveles, no importes)

| Nivel | Valor | Ejemplos de evidencia suficiente (cualquiera, con fuente) |
|---|---:|---|
| Corporativo | 100 | ≥ 500 empleados (rango de proveedor o página corporativa), presencia en ≥ 3 países, cotiza en bolsa, aparece en rankings sectoriales públicos |
| Grande | 85 | 200–499 empleados; ≥ 10 sucursales; exportador en directorio oficial con varios mercados; adjudicatario recurrente en compras públicas |
| Mediana | 70 | 50–199 empleados; 3–9 sucursales; miembro de cámara sectorial; web corporativa con varias líneas de negocio |
| Pequeña con señales | 45 | 10–49 empleados o 2 sedes + contratación activa |
| Pequeña | 25 | < 10 empleados o una sede sin señales |
| Micro | 10 | Negocio unipersonal / local único sin web |

Reglas:
- **Confianza del nivel**: 1,0 si viene de fuente oficial o del propio sitio corporativo; 0,8 de proveedor de datos; 0,6 si es inferido por varias señales débiles
  (p. ej. nº de reseñas, nº de ubicaciones en Places con el mismo dominio); 0,4 inferido por IA desde texto.
- Si hay contradicción entre fuentes, se toma el **nivel más bajo** y se baja la confianza (principio de prudencia).
- Señales débiles usables como proxy (solo como `inferred`): nº de fichas de Google con el mismo dominio o marca (sucursales), nº de reseñas,
  idiomas de la web, portal de clientes/intranet detectado, tienda online con catálogo grande, ofertas de empleo publicadas.

## 4. Opportunity Score

Evoluciona el *Business Opportunity Score* actual (se mantiene el motor de señales y el catálogo; cambian dimensiones y contenido).

Para cada oportunidad *o* (= señal disparada → servicio del catálogo):

```
valor_o = valor_servicio (catálogo, 0–100)
        × fuerza_evidencia (observed 1,0 · declared 0,9 · provider 0,8 · inferred 0,5)
        × confianza_señal (0–1, como hoy)
        × relevancia_sector (como hoy: 1,0 / 0,6 / 0,25)
        × urgencia (1,0 normal · 1,2 si hay plazo regulatorio o problema de seguridad grave verificado)
OpportunityScore = min(100, valor_o1 + 0,6·valor_o2 + 0,3·valor_o3)   (las tres mejores, para no premiar listas largas)
```

**Catálogo propuesto** (sustituye/añade a los 18 servicios actuales, que se conservan para el segmento "presencia web"):
ERP/gestión a medida · CRM y gestión comercial · integraciones API (facturación electrónica, pasarelas de pago, ERP↔e-commerce, bancos) ·
automatización de procesos (pedidos, aprobaciones, conciliaciones) · portal de clientes/proveedores · app móvil de campo (ventas, logística, mantenimiento) ·
gestión de citas/agenda (salud, servicios) · plataforma e-commerce B2B · BI y cuadros de mando · IA aplicada (clasificación de documentos, asistentes internos, atención) ·
modernización de sistemas legados · auditoría técnica/seguridad · mantenimiento evolutivo (recurrente) · desarrollo web corporativo (segmento existente).

**Señales nuevas** (además de las 18 actuales de la web): ver lista completa con fuente y tipo de evidencia en
[`NEW_FEATURES_PROPOSAL.md` §3](NEW_FEATURES_PROPOSAL.md#3-señales-de-necesidad) — p. ej. *"publica ofertas para digitadores/auxiliares de inventario"* (declared → automatización),
*"pedidos por WhatsApp/Excel/formulario sin catálogo"* (observed → e-commerce B2B/pedidos), *"varias sedes sin portal ni app"* (observed → plataforma interna),
*"sujeto a facturación electrónica y sin integración visible"* (inferred → integración; nunca afirmarlo en un mensaje), *"tecnología fuera de soporte confirmada"* (observed → modernización).

## 5. Categorías de prioridad

Se calculan con **ambos** scores + puertas:

| Categoría | Regla (umbrales editables) |
|---|---|
| **No contactar** | Cualquier puerta cerrada: opt-out, supresión, competidor, cliente actual con otro canal, negocio cerrado, país/canal sin base legal configurada, solicitud de exclusión |
| **Datos insuficientes** (bandera, no categoría comercial) | coverage(Lead) < 0,5 **o** coverage(Opp) < 0,4 → tarea de enriquecimiento, no de contacto |
| **Prioridad estratégica** | Lead ≥ 75 **y** Opp ≥ 55 **y** Capacidad ≥ Mediana con confianza ≥ 0,8 **y** decisor o canal corporativo verificado |
| **Alto potencial** | Lead ≥ 60 **y** Opp ≥ 45 |
| **Potencial medio** | Lead ≥ 45 **o** (Opp ≥ 60 **y** Lead ≥ 35) |
| **Potencial bajo** | Resto |

Cada lead muestra: categoría, Lead Score (con cobertura), Opportunity Score (con cobertura), las **3 razones principales** y la **acción recomendada**
(enriquecer / investigar / contactar por canal X / descartar).

## 6. Filtros requeridos

Añadir a `CompanyIndexRequest`/`CompanyQuery` (hoy: país, ciudad, área, categoría, estado, oportunidad legado, email/teléfono, web, fuente):

| Filtro | Origen del dato |
|---|---|
| País, ciudad | ya existe |
| Sector (taxonomía propia, no tipo de Google) | nuevo campo `sector_code` + mapeo desde tipos de Google/CIIU |
| Tamaño empresarial | nivel de capacidad §3.1 |
| Lead Score / Opportunity Score (rangos) y categoría | nuevos resultados |
| Servicio que podemos ofrecer | `opportunity_services` |
| Necesidad detectada | `opportunity_signals` (necesidad del catálogo) |
| Disponibilidad de email (por tipo: oficial / proveedor / inferido; verificado o no) | contactos con clasificación |
| Disponibilidad de teléfono / WhatsApp | contactos |
| Canal de contacto permitido | matriz de Compliance por país × canal |
| Estado comercial / etapa del pipeline | Leads hoy; pipeline en Fase F |
| Fuente y fecha de verificación | `company_sources` / procedencia por campo |

## 7. Modelo de datos propuesto (encaja en módulos existentes)

- `Scoring`: perfil nuevo `lead` en `config/scoring.php → profiles` (reutiliza `ScoreProfileRepository` y `ScoreBreakdown`).
- `CommercialOpportunity`: nuevas dimensiones en `BusinessOpportunityScoreCalculator` (o calculadora `OpportunityScoreV2` con `scoring_version` 2.0),
  nuevos *facts* en `SignalRuleEvaluator::FACTS` + `OpportunityFactsBuilder` (sector, tamaño, sucursales, contratación, noticias, tecnologías, canales).
- Nueva tabla `lead_assessments` (o reutilizar `score_results` con `profile=lead`): score, coverage, categoría, dimensiones, razones, `input_hash`, `is_latest`.
- Señales con columna `evidence_type` y `source_reference`.
- Retirar el *Opportunity Score legado* de filtros y dashboard cuando el nuevo esté en uso (mantener columna para histórico).

## 8. Calibración (cuando haya resultados)

1. Registrar resultados por lead: respondió / respuesta positiva / reunión / propuesta / ganado / perdido (Fase F).
2. Tras ≥ 30 reuniones o ≥ 300 contactos, comparar tasas por categoría y por dimensión (tabla de contingencia simple, sin ML).
3. Ajustar pesos manualmente (versión nueva del perfil) y documentar el cambio y su motivo.
4. Solo con volumen suficiente (orden de cientos de resultados) se podría entrenar un modelo de probabilidad; hasta entonces **no** mostrar "probabilidad de cierre".

## 9. Ejemplo ilustrativo (datos ficticios, solo para mostrar el cálculo)

Distribuidora mayorista en Santa Cruz (ficticia): 6 sucursales en Places con el mismo dominio (inferred, Capacidad *Mediana* conf. 0,6 → 70×0,6=42);
sector distribución 90 × Bolivia 1,0 = 90; ofertas de empleo de "auxiliar de inventario" hace 30 días (+25 → G=25); gerente comercial identificado y email
corporativo verificado (A=60); varias sedes + inventario (R=70); Q=75.
Lead = (30·42 + 20·90 + 15·25 + 15·60 + 10·70 + 10·75)/100 = **57,9 → 58** (cobertura 100 %). Opportunity: integración inventario/sucursales
(70 × 0,9 × 0,8 × 1,0 = 50) + portal de pedidos B2B (60 × 0,5 × 0,7 = 21 → ×0,6 = 12,6) → **63**. Categoría: **Potencial medio** (Lead < 60), acción
recomendada: *confirmar tamaño (fuente oficial o LinkedIn de la empresa) antes de contactar* — si se confirma *Mediana* con conf. 1,0, C pasa de 42 a 70 y el Lead sube a **66** → **Alto potencial** (Lead ≥ 60 y Opp ≥ 45).
