# LeadScope 2.0 — Compliance y gobernanza

> Fecha: 2026-11-30 · **No es asesoramiento legal.** Base normativa por país, fuentes y confianza en [`COMPLIANCE_AND_OUTREACH.md`](COMPLIANCE_AND_OUTREACH.md)
> (investigación del mismo día). Aquí: decisiones de diseño, riesgos legales y de proveedores, y cambios concretos en el código.
> **[RVJ]** = requiere validación jurídica antes de activar.

## 1. Estado actual (verificado)

| Control | Implementación | Se conserva |
|---|---|---|
| Revisión humana + 4 ojos | `Outreach/Application/ReviewService.php`, `email_approvals`, Settings › Email `require_review` | Sí, y se extiende a mensajes no-email |
| Elegibilidad re-evaluada al aprobar, al encolar e inmediatamente antes de enviar | `CommunicationEligibilityService` + `SendEmailJob` | Sí |
| Opt-out (enlace firmado, `List-Unsubscribe`) y supresión email/dominio | `Compliance` | Sí, ampliado a multicanal |
| Consentimientos y revisiones legales | `consent_records`, `legal_reviews` | Sí |
| Base legal documentada | Opcional: `email.require_legal_basis=false` por defecto (decisión del propietario 2026-11-18) | Sí, pero subordinada a la matriz (§4) |
| Bases legales | Texto GDPR / art. 130 Codice Privacy (Italia) | Se sustituye por catálogo por país |
| Auditoría | `AuditLogger` en consentimientos, revisiones, supresiones | Sí, + matriz, presupuestos, CRM |
| Canales | Solo `email` (`config/compliance.php → channels`) | Se amplía |

## 2. Riesgos legales y de proveedores

| # | Riesgo | Fuente | Severidad | Respuesta de diseño |
|---|---|---|---|---|
| L1 | Enviar a países que exigen consentimiento previo (España, Alemania, Austria, Italia; Perú y Colombia para profesionales identificados) con `require_legal_basis=false` | Investigación de cumplimiento §2 | Alta | Matriz por país evaluada **antes** del ajuste; país sin regla revisada → bloqueado |
| L2 | Persistencia de contenido de Google Places (§3) | Políticas de Places API | Alta | Decisión del propietario + opinión legal; plan por etapas en [`LEADSCOPE_2_MIGRATION_PLAN.md`](LEADSCOPE_2_MIGRATION_PLAN.md) §4 |
| L3 | Automatizar LinkedIn (scraping, invitaciones, mensajes) | User Agreement §8.2; *hiQ v. LinkedIn*; multa CNIL a Kaspr | Alta | Solo borradores; ejecución manual registrada; nunca extracción |
| L4 | WhatsApp en frío | WhatsApp Business Messaging Policy (opt-in previo, plantillas) | Alta | Canal bloqueado salvo consentimiento registrado para `whatsapp` |
| L5 | Falta de aviso de origen de los datos (art. 14 RGPD y equivalentes: LGPD art. 9, LFPDPPP, Ley 29733 art. 18, Ley 1581) | Investigación §1.3 | Media | Pie de primer contacto por país (`requirements.source_notice`) |
| L6 | Chile: fecha efectiva de la Ley 21.719 (01-12-2026 o aplazada a 15-10-2027, publicación no verificada) | Investigaciones del 2026-11-30 (discrepan) | Media | Chile `review_required` hasta confirmar **[RVJ, urgente]** |
| L7 | Perú: Ley 32323 (publicidad con consentimiento previo, ámbito consumo) y registro de banco de datos | Investigación §2.2 | Media | Perú `review_required` para profesionales identificados |
| L8 | Colombia: Ley 2300 (horarios y frecuencia) y Ley 1581 (autorización previa) | Investigación §2.8 | Media | Requisitos de horario y frecuencia en la regla; `consent_required` para profesionales |
| L9 | Bolivia sin ley general de datos; DS 1793/2013 sobre comunicaciones comerciales (artículo no verificado) | Investigación §2.1 | Baja-media | `allowed_optout` con identificación, origen y baja — **tras revisión del propietario** |
| L10 | Términos de Upwork/Fiverr (prohibido scraping y alertas automatizadas) | Investigación de mercados §6 | Media | No integrar; solo notificaciones nativas |
| L11 | Licencia GPL-3.0 de fingerprints de webappanalyzer | Investigación de herramientas | Baja | No integrar en Fase 0–2; revisar antes de Fase 5 **[RVJ]** |
| L12 | Envío de datos personales al proveedor de IA | RGPD/LGPD (encargado del tratamiento) | Media | Minimizar: a la IA solo nombre y cargo cuando el agente lo necesite (A5, A7); nunca emails/teléfonos personales; DPA con el proveedor **[RVJ]** |
| L13 | Reputación del dominio (Gmail/Yahoo/Microsoft: SPF+DKIM+DMARC alineados, baja de un clic RFC 8058, quejas < 0,3 %) | Guías oficiales | Media | Fase 0: verificación DNS del dominio propio; `List-Unsubscribe-Post` |

## 3. Google Places: restricciones verificadas

Fuente leída el 2026-11-30: <https://developers.google.com/maps/documentation/places/web-service/policies> (las *Service Specific Terms* y la sección 3.2.3 de los
*Terms of Service* no pudieron extraerse automáticamente: **laguna documentada**, revisar manualmente).

Citas literales (sección "Data storage, caching, and scraping"):
- "Cache or store Google Maps Content only as expressly permitted under the Google Maps Platform Service Specific Terms."
- "don't pre-fetch, index, store, or redistribute Google Maps Content outside the Services"
- Entre los ejemplos prohibidos: "copy and save business names, addresses, or user reviews."
- "Store exempt identifiers such as the place ID to fetch fresh details when a user interacts with a place."

Sección "Exceptions from caching restrictions":
- Place IDs: "exempt from the caching restrictions. You can therefore store place ID values indefinitely."
- Coordenadas: "You can temporarily cache latitude ... and longitude ... values for up to 30 consecutive calendar days, after which you must delete the cached coordinates" (lista de servicios que incluye Places API).

Atribución: "Google Maps" (logo o texto, sin traducir) visible al mostrar contenido fuera de un mapa de Google.

**Situación del código**: `GooglePlacesAdapter::map()` guarda en `companies` nombre, web, teléfono, dirección y coordenadas; `discovery_results` guarda nombre y dirección;
`SourceRetentionService` solo purga el payload y `rating`/`ratings_count`. → **Posible incumplimiento.** No se modifica nada sin decisión (ver plan de migración §4).
La atribución "Data © Google — Google Places API" ya se muestra en UI, fuentes e informes; revisar que use el texto exigido ("Google Maps").

## 4. Matriz de contactabilidad

### 4.1 Evaluación

```
evaluate(context: país, canal, tipo de destinatario, origen del dato, persona/empresa, campaña):
 1. Datos mínimos (dirección/número válido)                        → Blocked
 2. Opt-out o supresión (cualquier canal o el canal; email, dominio, teléfono, hash) → OptedOut / Suppressed   [siempre gana]
 3. Restricción de la persona (do_not_contact)                       → Blocked
 4. Regla de la matriz (país × canal × tipo × origen; la más específica; solo status=reviewed)
       sin regla revisada        → Blocked ("país/canal pendiente de revisión")
       blocked                   → Blocked
       consent_required          → Eligible solo con consentimiento activo para canal+finalidad
       review_required           → Eligible solo con legal_review aprobada y vigente
       legitimate_interest       → Eligible con evaluación de interés legítimo (LIA) registrada para país+campaña
       allowed_optout            → continúa
 5. Ajuste global require_legal_basis=true  → además exige base documentada (comportamiento actual)
 6. Requisitos (aviso de origen, prefijo de asunto, horario, frecuencia) → se devuelven al composer; los de horario/frecuencia bloquean el envío
```

El ajuste `require_legal_basis` **solo puede endurecer**, nunca relajar una celda `consent_required`/`review_required`/`blocked`.
Los pasos 1–3 son los actuales (sin cambios). `EligibilityResult` guarda la regla y versión aplicadas (auditoría).

### 4.2 Filas iniciales (todas con `status=draft`; el propietario las revisa y pasa a `reviewed`)

| País | Canal | Destinatario | Regla propuesta | Requisitos |
|---|---|---|---|---|
| BO | email | generic_corporate / named_professional | allowed_optout | identificación, aviso de origen, baja |
| BO | phone | any | allowed_optout | registro de la llamada |
| BO | linkedin_manual | named_professional | allowed_optout | ejecución manual |
| * (todos) | whatsapp | any | consent_required | plantilla aprobada, consentimiento canal `whatsapp` |
| PE | email | generic_corporate | allowed_optout | asunto "PUBLICIDAD", aviso, baja |
| PE | email | named_professional | review_required | — |
| CO | email | generic_corporate | allowed_optout | horario L–V 7–19, S 8–15, máx. 1/semana |
| CO | email | named_professional | consent_required | — |
| CL | email | any | review_required | (hasta confirmar Ley 21.719) |
| AR, UY | email | any | allowed_optout | aviso de retiro/bloqueo |
| BR, EC | email | named_professional | legitimate_interest | LIA, aviso, baja |
| PY | email | any | allowed_optout | revisar en 11/2027 |
| MX | email | named_professional | allowed_optout | aviso de privacidad en primer contacto |
| ES, DE, AT, IT | email | any | consent_required | — |
| Resto | todos | any | sin fila → bloqueado | — |

Las celdas "OK con opt-out" provienen de la investigación (confianza media); **ninguna se activa sin revisión**.

## 5. Contactos y procedencia

- Origen obligatorio en personas y canales: `published_official`, `provider_authorized`, `manual`, `inbound`, `inferred`.
- **Un email inferido nunca se marca como verificado** sin método de verificación; la UI muestra origen y verificación por separado; la matriz puede bloquear `inferred`.
- Verificado ≠ autorizado (regla actual "Contact Found/Verified ≠ Eligible" se conserva).
- Retención por defecto (configurable, [RVJ]): persona sin interacción 12 meses; con interacción, relación + 3 años; supresión: hash permanente; coordenadas de Places ≤ 30 días.

## 6. Aprobación humana (invariantes)

1. Ningún mensaje (email o no) pasa a "ejecutable" sin aprobación de la versión actual por un usuario con `emails.review` (o `outreach.review` para no-email).
2. Regla de 4 ojos configurable (hoy en Settings › Email) aplicada a todos los canales.
3. No hay envíos ni seguimientos autónomos: ningún job programado crea entregas; las secuencias solo crean **borradores** y recordatorios.
4. LinkedIn/teléfono/WhatsApp: la app nunca ejecuta el contacto; el usuario lo hace fuera y registra la ejecución, que queda vinculada a la aprobación (`communications.approval_reference`).
5. Elegibilidad re-evaluada justo antes de enviar (email) o de marcar como ejecutado (no-email).

## 7. Permisos nuevos

`crm.view`, `crm.manage`, `outreach.review` (no-email), `compliance.rules.manage` (editar matriz; solo admin), `costs.manage` (precios/presupuestos; admin),
`contacts.view_personal` (ver nombres/cargos de personas; analyst/reviewer/admin). Se añaden a `config/permissions.php` sin cambiar los existentes.

## 8. Tests de compliance

Los 6 tests de elegibilidad actuales siguen pasando; nuevos: país sin regla → bloqueado; regla `draft` no habilita; `require_legal_basis=false` no relaja
`consent_required`; supresión por teléfono bloquea WhatsApp y llamadas; inferido no verificable; aviso de origen presente cuando la regla lo exige;
horario/frecuencia de Colombia; LinkedIn nunca genera entrega; auditoría de cada cambio de regla.

## 9. Pendientes de validación jurídica

Matriz completa; Places (L2); Chile (L6); Perú y Colombia (L7–L8); texto del aviso de origen por país; DPA con Anthropic y proveedores; retención;
representante art. 27 RGPD antes de Europa (fuera del alcance actual: mercado objetivo LatAm).
