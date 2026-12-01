# Compliance, privacidad, comunicaciones comerciales y entregabilidad

> Fecha: 2026-11-30 · **No es asesoramiento legal.** Investigación normativa con fuentes; los puntos marcados **[RVJ]** requieren validación jurídica
> por un abogado de la jurisdicción antes de implementarse. Confianza (Alta/Media/Baja) indicada en cada ficha.
> Que un dato sea **público no autoriza** por sí mismo a enviar comunicaciones comerciales.

## A. Situación actual de la aplicación (verificado en código)

| Control | Estado | Referencia |
|---|---|---|
| Opt-out y supresión bloquean siempre, re-chequeo justo antes de enviar | Implementado | `Compliance/Application/CommunicationEligibilityService.php`, `Outreach/Jobs/SendEmailJob.php` |
| Enlace de baja firmado + cabeceras `List-Unsubscribe` | Implementado (verificar `List-Unsubscribe-Post` One-Click RFC 8058 en el próximo cambio) | `Compliance/Application/UnsubscribeLinks.php` |
| Base legal documentada | **Desactivada por defecto** (`email.require_legal_basis=false`, decisión del propietario 2026-11-18): hoy cualquier dirección válida no suprimida es elegible en **cualquier país** | `config/compliance.php` |
| Bases legales y textos | Referidos a GDPR / art. 130 Codice Privacy (Italia) | `config/compliance.php → legal_bases` |
| Procedencia de contactos | Por contacto: `source`, `source_reference`, `created_at`, `verified_at` (manual) | `company_contacts` |
| Canales | Solo email (`compliance.channels = ['email']`) | |
| Rebotes / quejas | Supresión con origen `bounce/complaint` posible, pero **solo manual** | |
| Datos de Google Places | Nombre, dirección, teléfono, web, lat/lng persisten indefinidamente; solo rating y payload se purgan → ver §3.3 y `CURRENT_STATE_AUDIT.md` N11 | `SourceRetentionService.php` |
| Aviso de origen (art. 14 RGPD y equivalentes) | **No implementado** en el pie del correo | |
| Límite diario de envíos | 50/día global | `config/outreach.php` |

**Riesgo principal**: con `require_legal_basis=false` la app permitiría enviar a destinatarios de España, Alemania, Italia, Perú o Colombia donde,
según la investigación, se requiere consentimiento o revisión. Propuesta (§4.6): una **matriz país × canal × tipo de contacto** que se evalúe
**antes** de ese ajuste y que el ajuste nunca pueda relajar las celdas `CONS`/`REV`. El ajuste por defecto sigue siendo decisión del propietario.

---

## 0. Resumen ejecutivo

1. **No existe un régimen único.** La regla más estricta del mercado al que se escribe es la que manda. Para email B2B en frío, los extremos son **Alemania, Austria, Italia y España** (consentimiento previo incluso B2B o hacia personas jurídicas) y los permisivos son **Francia (B2B con opt-out), Reino Unido (suscriptores corporativos), Bolivia, Venezuela y Paraguay** (este último hasta que rija la Ley 7593).
2. **Cambios recientes a tener en cuenta:**
   - **Chile:** la Ley 21.719 debía regir el 01-12-2026. El Congreso aprobó el 17-11-2026 postergarla al **15-10-2027**. Una fuente secundaria menciona su publicación como "Ley 21.855" el 23-11-2026, pero **no está verificada en LeyChile/Diario Oficial** [RVJ].
   - **Paraguay:** la Ley 7593/2025 se promulgó el 27/28-11-2025 y entra en plena vigencia a finales de **noviembre de 2027**.
   - **México:** nueva LFPDPPP (DOF 20-03-2025), con la **Secretaría Anticorrupción y Buen Gobierno** en lugar del INAI.
   - **Perú:** el nuevo Reglamento DS 016-2024-JUS rige desde el 30/31-03-2025. La **Ley 32323 (09-05-2025)** prohíbe la publicidad sin consentimiento previo y expreso, en el ámbito de consumo.
   - **Ecuador:** la SPDP ya sanciona. En 2025-2026 emitió normas sobre interés legítimo y transferencias.
   - **Argentina:** sigue vigente la Ley 25.326. Hay proyectos de reemplazo en 2026 sin aprobar.
   - **Bolivia:** sigue sin ley general de datos personales. Solo existe un anteproyecto de la AGETIC de 2024.
   - **UE:** el "Digital Omnibus" (reforma del RGPD/ePrivacy) sigue en trámite y **no altera hoy** las reglas de marketing.
3. **Riesgo de plataformas, independiente de la ley de cada país.** La extracción automatizada de LinkedIn y el envío de WhatsApp sin opt-in violan contratos. Pueden acabar en bloqueo de cuentas y litigio: en *hiQ v. LinkedIn* hubo sentencia por incumplimiento contractual y un acuerdo con indemnización de 500.000 USD. La CNIL multó a **Kaspr con 240.000 €** (diciembre de 2024) por extraer contactos de LinkedIn.
4. **Google Places:** solo el `place_id` puede guardarse indefinidamente. Lat/lng, como máximo 30 días. Está prohibido copiar y guardar nombres, direcciones o reseñas para construir una base propia (verificado en la página oficial de políticas de Places API). **Esto afecta directamente al módulo Discovery.**
5. **Recomendación de diseño:** una matriz de contactabilidad país × canal × tipo de contacto aplicada por `CommunicationEligibilityService`; campos de procedencia obligatorios; una lista de supresión global multicanal; aviso del art. 14 RGPD en el primer mensaje; LinkedIn solo manual; WhatsApp solo con opt-in. El modo actual `email.require_legal_basis = off` **no debería aplicarse a destinatarios de la UE/EEE, Reino Unido, Perú ni Colombia** [RVJ].

---

## 1. Cuestiones transversales

### 1.1 Aplicación extraterritorial (empresa boliviana escribiendo al exterior)
Casi todas las leyes modernas del listado se aplican a quien trata datos de personas que están en su territorio, aunque no tenga sede allí:
- **RGPD art. 3.2:** oferta de bienes o servicios a interesados en la UE, o seguimiento de su comportamiento. Escribir a profesionales identificados en la UE para venderles servicios entra muy probablemente en el art. 3.2.a (EDPB, Directrices 3/2018 sobre ámbito territorial). Consecuencias: **designar un representante en la UE (art. 27)** salvo la excepción por tratamiento ocasional y de bajo riesgo, que es dudosa en una prospección sistemática, y llevar un Registro de Actividades (art. 30) [RVJ].
- **LGPD Brasil art. 3, LFPDPPP México, Ley 21.719 Chile, LOPDP Ecuador, Ley 19.670 Uruguay (art. 37) y Reglamento peruano 2024:** todas prevén algún tipo de alcance extraterritorial. **Colombia:** la SIC ha afirmado su competencia sobre empresas extranjeras que recolectan datos en Colombia.
- **Bolivia** no tiene ley general. El riesgo regulatorio local es bajo, pero el riesgo en los mercados destino es plenamente aplicable.

### 1.2 Persona jurídica frente a persona física
- **Dirección genérica (info@empresa):** no suele ser dato personal salvo que identifique a alguien. Fuera de la UE casi nunca está protegida por la ley de datos, pero sí por las leyes **anti-spam y de consumo** que protegen al "destinatario" o "usuario" (por ejemplo, la LSSI española protege también a personas jurídicas).
- **Profesional identificado (nombre.apellido@empresa, nombre, cargo, teléfono móvil):** es **dato personal en todas las jurisdicciones con ley**. Hay que aplicar base legal, información de origen, derechos y retención.

### 1.3 Información cuando los datos no se obtienen del interesado (modelo del art. 14 RGPD)
Equivalentes: LGPD art. 9; LFPDPPP (aviso de privacidad en el primer contacto cuando los datos se obtienen indirectamente); Ley 29733 art. 18; Ley 1581 art. 12; LOPDP art. 12; Ley 21.719 (deber de información); Ley 18.331 art. 13. Momento: **como tarde en la primera comunicación** o en el plazo de un mes (RGPD art. 14.3). Contenido mínimo: responsable y contacto, finalidad, base legal, categorías de datos, **fuente de los datos** (y si es de acceso público), destinatarios y transferencias, plazo de conservación, derechos (incluida la oposición al marketing, art. 21.2-3 RGPD, que es absoluta) y derecho a reclamar ante la autoridad.

### 1.4 Almacenamiento en servidor y transferencias internacionales
- **Bolivia carece de decisión de adecuación de la UE.** Si los datos de interesados de la UE se recogen directamente desde Bolivia (sin un exportador en la UE), según las Directrices EDPB 05/2021 eso no es "transferencia" del capítulo V, pero **todo el RGPD se aplica por el art. 3.2**. Si se usa un proveedor (hosting, SMTP, LLM) en EE. UU. u otro tercer país, hay que verificar su DPA, SCC y el Data Privacy Framework.
- **Argentina y Uruguay tienen adecuación UE.** Brasil exige cláusulas estándar ANPD (Res. CD/ANPD 19/2024) o una base del art. 33. Colombia tiene lista de países adecuados (Circular SIC 005/2017); si no lo es, se necesita consentimiento o una declaración de conformidad. México: el envío a un encargado (hosting) es **remisión** y no requiere consentimiento, pero sí contrato. Ecuador: norma SPDP de 2026 sobre transferencias (SPD-2026-0004-R) [RVJ]. Perú: flujo transfronterizo con obligaciones de comunicación a la ANPD según el nuevo reglamento [RVJ].
- **Uso de LLM (generación de borradores):** enviar al proveedor de IA datos personales del contacto (nombre, cargo) es tratamiento por encargado. Se necesita un DPA con el proveedor y conviene minimizar (enviar empresa y rol, no datos personales innecesarios).

---

## 2. Fichas por jurisdicción

Leyenda de contactabilidad: **(a)** email genérico corporativo (info@) · **(b)** email de un profesional identificado.

### 2.1 Bolivia — Confianza: Media-Baja
- **Normas:**
  - Constitución Política del Estado (2009): art. 21.2 (privacidad, intimidad, honra), **arts. 130-131 Acción de Protección de Privacidad** (habeas data).
  - **Ley 164** de 08-08-2011, General de Telecomunicaciones y TIC ([texto BCB](https://www.bcb.gob.bo/webdocs/normativa/2011%20-%20LEY%200164%20-%20Telecomunicaciones%20y%20Tecnolog%C3%ADas%20de%20la%20Informaci%C3%B3n.pdf)).
  - Reglamento DS 1391/2012 ([texto](https://www.bcb.gob.bo/webdocs/normativa/2012%20-%20DS%201391%20-%20Reglamento%20Ley%20N%C2%B0%20164.pdf)).
  - **DS 1793/2013**, Reglamento para el Desarrollo de TIC, que incluye comercio electrónico y comunicaciones comerciales electrónicas. Recuerdo que exige identificar la comunicación comercial y al remitente y ofrecer exclusión, pero **no he verificado el número de artículo** [RVJ].
  - Ley 453 de Derechos de Usuarios y Consumidores.
  - Régimen de infracciones TIC: DS 4326 ([ATT](https://att.gob.bo/uploaded/documentos/Decreto%20Supremo%204326%20Reglamento%20de%20Infracciones%20y%20Sanciones%20para%20el%20Sector%20de%20Telecomunicaciones,%20Tecnologias%20de%20Informacion%20y%20Comunicacion.pdf)).
- **Proyectos:** anteproyecto de Ley de Protección de Datos Personales de la **AGETIC (agosto de 2024)** ([PDF AGETIC](https://agetic.gob.bo/wp-content/uploads/2024/08/DATOS-PERSONALES-PRESENTACION-ANTEPROYECTO-DE-LEY-2024-firmado.pdf)). No encontré constancia de aprobación en 2025-2026. Hay proyectos anteriores archivados. Conviene vigilarlo.
- **Autoridad:** ATT (telecomunicaciones/TIC); AGETIC (gobierno digital, sin potestad sancionadora sobre privados en datos); jueces (acción de privacidad).
- **(a) y (b):** sin prohibición general de email B2B en frío. Base práctica: opt-out. Debe identificarse al remitente y respetarse la baja (DS 1793 [RVJ]).
- **Requisitos recomendados:** identificación, motivo del contacto, fuente del dato y enlace de baja.
- **Retención y derechos:** sin regla legal. Habeas data constitucional (acceso, rectificación, eliminación).
- **Sanciones:** las de la ATT para operadores y proveedores TIC; responsabilidad civil y constitucional.
- **Transferencias:** sin restricción legal.

### 2.2 Perú — Confianza: Media
- **Normas:**
  - **Ley 29733** de Protección de Datos Personales.
  - **Nuevo Reglamento DS 016-2024-JUS**, publicado el 30-11-2024 y vigente desde el 30/31-03-2025; deroga el DS 003-2013-JUS ([texto Congreso](https://www.congreso.gob.pe/Docs/DGP/DIDP/files/ds_016-2024-jus.pdf), [gob.pe](https://www.gob.pe/institucion/anpd/normas-legales/6554453-16-2024-jus)).
  - **Ley 28493** (2005), que regula el correo electrónico comercial no solicitado, y su reglamento DS 031-2005-MTC. Exige la palabra "PUBLICIDAD" en el asunto, un email de respuesta válido y un mecanismo de exclusión (de memoria) [RVJ].
  - **Código de Protección y Defensa del Consumidor (Ley 29571) art. 58, reformado por la Ley 32323** (El Peruano, 09-05-2025): prohíbe llamadas, SMS, **correos** y "cualquier otro tipo de comunicación promocional" salvo consentimiento **previo, libre, expreso e inequívoco**, revocable; su incumplimiento es **falta grave** ([El Peruano](https://elperuano.pe/noticia/273332-protege-tus-datos-ley-no-32323-prohibe-publicidad-sin-tu-consentimiento-expreso)).
  - Hay controversia sobre si la Ley 32323 deja sin efecto el "primer contacto" para recabar consentimiento del art. 26 del Reglamento ([vLex](https://vlex.com/vid/nueva-prohibicion-spam-peru-1105679972)).
- **Autoridad:** Autoridad Nacional de Protección de Datos Personales (ANPD, MINJUSDH); INDECOPI (consumo).
- **(a) Genérico:** la Ley 32323 protege a "consumidores". Una empresa destinataria normalmente no es consumidora, aunque las microempresas pueden serlo en ciertos supuestos. Aplica la Ley 28493 (opt-out con formalidades). Riesgo medio.
- **(b) Profesional identificado:** la Ley 29733 exige como regla general **consentimiento** (no hay interés legítimo general como en el RGPD). Los datos de fuentes de acceso público tienen excepción para su tratamiento, pero el uso con fines publicitarios es discutido. **Riesgo alto. Tratar como "consentimiento requerido"** salvo opinión legal [RVJ].
- **Requisitos:** información del art. 18, asunto "PUBLICIDAD" (Ley 28493) y opt-out. **Inscripción del banco de datos en el Registro Nacional de Protección de Datos Personales.**
- **Derechos:** ARCO más oposición; plazos del reglamento.
- **Sanciones:** hasta 100 UIT (Ley 29733); multas INDECOPI por consumo.
- **Transferencias:** flujo transfronterizo con nivel adecuado o garantías; obligaciones formales de comunicación a la ANPD [RVJ].

### 2.3 Chile — Confianza: Media (por la incertidumbre de la fecha)
- **Normas vigentes:**
  - **Ley 19.628** (1999), vigente mientras no rija la 21.719.
  - **Ley 19.496 del Consumidor, art. 28 B:** toda comunicación promocional por correo electrónico debe indicar la materia, la identidad del remitente y una dirección válida para solicitar la suspensión; una vez pedida la suspensión, los envíos quedan prohibidos.
  - Ley 21.398 "Pro Consumidor" y registro "No Molestar" del SERNAC, para consumidores.
- **Ley 21.719** (publicada el 13-12-2024; [BCN](https://www.bcn.cl/balance-legislativo/detalle/ficha_LEY_21719_2024-12-13)):
  - Crea la **Agencia de Protección de Datos Personales**.
  - Bases de licitud de tipo RGPD, **incluido el interés legítimo**.
  - Multas de hasta 20.000 UTM o el 4 % de los ingresos anuales para grandes empresas en reincidencia o infracciones gravísimas.
  - Registro Nacional de Sanciones.
  - Alcance extraterritorial.
- **Estado al 30-11-2026:** la Cámara aprobó el 17-11-2026 el proyecto (Boletín 18.623-07) que posterga la vigencia al **15-10-2027** ([Cámara 05-11-2026](https://www.camara.cl/cms/2026/11/05/proteccion-de-datos-comision-aprobo-postergar-entrada-en-vigencia-de-la-ley/), [Emol 28-10-2026](https://www.emol.com/noticias/Economia/2026/10/28/1215480/ley-datos-personales-senado-postergacion.html)). Una fuente secundaria informa que se publicó como **Ley 21.855** el 23-11-2026 ([Impulsify](https://impulsify.cl/impulsos/ley-21719-datos-personales-entrada-en-vigencia)), **sin confirmar en LeyChile**. Si no se hubiera publicado antes del 01-12-2026, la Ley 21.719 entraría en vigor esa fecha [RVJ, urgente].
- **(a) y (b):** permitido como opt-out bajo la Ley 19.496 art. 28 B y la Ley 19.628 (fuentes de acceso público). Con la Ley 21.719, para (b) habrá que usar **interés legítimo** con ponderación documentada, información y oposición.
- **Requisitos:** asunto/materia, identidad del remitente, mecanismo de suspensión y fuente del dato (deber de información de la Ley 21.719).
- **Retención:** limitación por finalidad (Ley 21.719).
- **Transferencias:** con la Ley 21.719, países adecuados según la Agencia, cláusulas o garantías.

### 2.4 Argentina — Confianza: Media-Alta
- **Normas:**
  - **Ley 25.326** ([InfoLEG](https://servicios.infoleg.gob.ar/infolegInternet/anexos/60000-64999/64790/texact.htm)) y Decreto 1558/2001. **Art. 27:** tratamiento con fines de publicidad permitido con datos de fuentes de acceso público, facilitados por el titular u obtenidos con su consentimiento; el titular puede pedir en cualquier momento el retiro o bloqueo.
  - Disposición DNPDP 4/2009: la publicidad debe incluir un aviso de derecho de retiro/bloqueo [RVJ: verificar vigencia].
  - **Ley 26.951 "No Llame"**, que cubre telefonía (llamadas y mensajes por servicios telefónicos); consultar el registro antes de llamar o enviar SMS. Si aplica a WhatsApp, [RVJ].
  - Ley 27.699: ratificación del Convenio 108+.
- **Proyectos 2026:** exp. 3397-D-2026 (Rossi, texto de la AAIP) y otros. **Ninguno aprobado; la 25.326 sigue vigente** ([AAIP](https://www.argentina.gob.ar/aaip/datospersonales/proyecto-ley-datos-personales), [Marval](https://www.marval.com/publicacion/nuevo-proyecto-de-ley-de-proteccion-de-datos-17691)).
- **Autoridad:** Agencia de Acceso a la Información Pública (AAIP).
- **(a) y (b):** permitido como opt-out para datos de fuente pública (web corporativa) por el art. 27. Hay que ofrecer la baja e informarla.
- **Obligaciones adicionales:** **inscripción de las bases de datos en el Registro Nacional de Bases de Datos** si se trata datos de residentes argentinos con fines comerciales [RVJ, porque el responsable es extranjero].
- **Sanciones:** apercibimiento, multas y clausura del registro; escala actualizada por la AAIP [RVJ: montos].
- **Transferencias:** art. 12; tiene adecuación de la UE; la AAIP considera adecuados a la UE y a otros países; en otro caso, cláusulas modelo.

### 2.5 Brasil — Confianza: Alta (marco), Media (aplicación al cold email)
- **Normas:**
  - **LGPD, Lei 13.709/2018** ([Planalto](https://www.planalto.gov.br/ccivil_03/_ato2015-2018/2018/lei/l13709.htm)). **Interés legítimo** en el art. 7 IX y art. 10.
  - **Guia Orientativo Legítimo Interesse de la ANPD (02-02-2024)**, que incluye un modelo de test de ponderación en el Anexo II ([resumen Mattos Filho](https://www.mattosfilho.com.br/unico/anpd-legitimo-interesse-lgpd/)).
  - Res. CD/ANPD 4/2023 (dosimetría de sanciones); **Res. CD/ANPD 19/2024** (transferencias internacionales y cláusulas estándar).
  - No hay ley federal anti-spam específica; existe autorregulación (CAPEM) y el "Não Me Perturbe" (telecomunicaciones).
- **Autoridad:** ANPD.
- **(a):** permitido.
- **(b):** permitido con **interés legítimo**, con un test de ponderación documentado (LIA), expectativa razonable (relación del mensaje con el rol), transparencia y oposición sencilla. No se puede usar el interés legítimo para datos sensibles.
- **Requisitos:** información (art. 9), fuente del dato, opt-out y canal para el encargado (DPO); se requiere designar encargado, aunque la Res. 2/2022 exime a los agentes de pequeño porte [RVJ].
- **Derechos:** art. 18 (confirmación, acceso, corrección, eliminación, oposición).
- **Sanciones:** hasta el 2 % de la facturación en Brasil, con tope de **R$ 50 millones por infracción**; publicización; bloqueo o eliminación de datos.
- **Transferencias:** art. 33; cláusulas estándar ANPD obligatorias desde 08/2025 cuando sean la base aplicable.

### 2.6 Paraguay — Confianza: Media
- **Vigente:**
  - Ley 6534/2020 (datos personales crediticios) y Ley 1682/2001 (modificada).
  - **Ley 4868/2013 de Comercio Electrónico** y su Decreto 1165/2014: las comunicaciones comerciales electrónicas deben ser identificables y ofrecer exclusión [RVJ: artículos].
- **Nueva:** **Ley 7593/2025 de Protección de Datos Personales**, promulgada el 27/28-11-2025, con plena vigencia a **finales de noviembre de 2027** tras dos años de transición, pendiente de reglamentación ([BACN](https://www.bacn.gov.py/leyes-paraguayas/12924/ley-n-7593-proteccion-de-datos-personales), [Ferrere](https://ferrere.com/es/novedades/paraguay-adopta-su-ley-de-proteccion-de-datos-personales/), [ABC 20-03-2026](https://www.abc.com.py/nacionales/2026/03/20/ley-de-datos-personales-en-paraguay-desde-cuando-entra-en-vigencia-y-que-cambia-para-los-ciudadanos/)).
  - Crea la **Agencia Nacional de Protección de Datos Personales** (unidad desconcentrada del MITIC).
  - Multas de hasta 10.000 jornales mínimos según la prensa ([DPL News](https://dplnews.com/?p=324455)) [RVJ].
- **(a) y (b):** hoy, opt-out con identificación. Desde 2027, régimen de tipo RGPD (verificar si incluye interés legítimo) [RVJ].

### 2.7 Uruguay — Confianza: Media-Alta
- **Normas:**
  - **Ley 18.331** ([IMPO](https://www.impo.com.uy/bases/leyes/18331-2008)) y Decreto 414/009.
  - Ley 19.670 (2018), arts. 37-40: extraterritorialidad, notificación de brechas y delegado.
  - **Art. 21:** tratamiento para publicidad permitido con datos de documentos de acceso público, facilitados por el titular o con consentimiento; derecho a pedir el retiro o bloqueo.
- **Autoridad:** URCDP (Unidad Reguladora y de Control de Datos Personales, en la AGESIC).
- **(a) y (b):** opt-out con fuente pública e información; **inscripción de las bases de datos ante la URCDP**.
- **Sanciones:** observación, apercibimiento, multa de hasta 500.000 UI y suspensión de la base.
- **Transferencias:** adecuación de la UE; para terceros países, adecuación o cláusulas.

### 2.8 Colombia — Confianza: Media-Alta
- **Normas:**
  - **Ley 1581/2012** y Decreto 1377/2013 (compilado en el DUR 1074/2015).
  - **Ley 2300/2023 "Dejen de fregar"**, vigente desde el 10-10-2023 ([Función Pública](https://www.funcionpublica.gov.co/eva/gestornormativo/norma.php?i=213990)). Cubre llamadas, SMS, **mensajería por aplicaciones (WhatsApp)** y **correos electrónicos** comerciales o publicitarios dirigidos a **consumidores**:
    - Horario: lunes a viernes de 7:00 a 19:00 y sábados de 8:00 a 15:00 (verificar en el texto del art. 3); **nunca domingos ni festivos**.
    - Frecuencia: **una vez por semana por el mismo canal y como máximo una vez al día** (lectura de análisis; verificar).
    - Canal y horario elegidos por el consumidor.
- **Autoridad:** Superintendencia de Industria y Comercio (SIC), Delegatura de Protección de Datos; para la Ley 2300, SIC y Superfinanciera. **Registro Nacional de Bases de Datos (RNBD)** obligatorio para sociedades con activos superiores a 100.000 UVT [RVJ para extranjeras].
- **(a):** permitido. Si la empresa destinataria no es "consumidora", la Ley 2300 en principio no aplica, pero **se recomienda aplicar sus horarios y su frecuencia igualmente**.
- **(b):** la Ley 1581 exige **autorización previa, expresa e informada** salvo excepciones (por ejemplo, **datos públicos**: los del RUES o el registro mercantil son datos públicos; el email personal de un empleado publicado en la web es discutible). **No hay interés legítimo general. Riesgo alto: tratar como "consentimiento requerido"**, salvo datos que sean claramente públicos y con opinión legal [RVJ].
- **Requisitos:** aviso de privacidad, política de tratamiento publicada, finalidad, opt-out y canal de consultas y reclamos (10 y 15 días hábiles).
- **Sanciones:** hasta **2.000 SMMLV**, cierre temporal y definitivo.
- **Transferencias:** países adecuados según la Circular SIC 005/2017; en otro caso, consentimiento o declaración de conformidad. La transmisión a un encargado requiere contrato de transmisión.

### 2.9 Ecuador — Confianza: Media
- **Normas:**
  - **LOPDP** (Registro Oficial 2.º Suplemento 459, 26-05-2021); régimen sancionador desde el 26-05-2023.
  - Reglamento General (Decreto Ejecutivo 904, 2023).
  - Normas de la SPDP en 2025-2026: cálculo de multas, DPO (SPDP-SPD-2025-0028-R), **interés legítimo** y transferencias (SPD-2026-0004-R) ([boletín UTPL 11-2026](https://procuraduria.utpl.edu.ec/Boletines/BOLETÍN_11-2026.pdf)).
  - Ley de Comercio Electrónico (2002), art. 50: mensajes no solicitados con opción de exclusión [RVJ].
- **Autoridad:** Superintendencia de Protección de Datos Personales (SPDP). Primeras sanciones graves a LIGAPRO y la FEF en diciembre de 2025 ([EY](https://www.ey.com/content/dam/ey-unified-site/ey-com/es-ec/technical/tax/documents/ey-legal-alert-9dic-spdp-sanciones-fy26.pdf)).
- **(a):** permitido.
- **(b):** **interés legítimo** (art. 7 LOPDP) con ponderación, transparencia y oposición; revisar la norma SPDP sobre interés legítimo [RVJ].
- **Sanciones:** privados, del 0,1 % al 0,7 % (leves) y del 0,7 % al 1 % (graves) del volumen de negocio [RVJ: verificar porcentajes].
- **Transferencias:** norma SPDP de 2026; adecuación o garantías.

### 2.10 Venezuela — Confianza: Baja
- **Normas:** sin ley general de datos ni anti-spam.
  - Constitución arts. 28 (habeas data) y 60 (privacidad).
  - Sentencia TSJ-SC 1318/2011 (principios de tratamiento de datos).
  - Ley Especial contra Delitos Informáticos (2001).
  - Ley de Infogobierno.
- **(a) y (b):** opt-out con buenas prácticas.
- **Riesgo distinto:** sanciones internacionales (OFAC/UE) si hay relación comercial con entidades sancionadas. Filtrar destinatarios gubernamentales o sancionados [RVJ].

### 2.11 México — Confianza: Media-Alta
- **Normas:**
  - **Nueva LFPDPPP**, DOF 20-03-2025, vigente desde el 21-03-2025; última reforma DOF 14-11-2025 ([Diputados PDF](https://www.diputados.gob.mx/LeyesBiblio/pdf/LFPDPPP.pdf)). Su reglamento nuevo está pendiente; aplica el de 2011 en lo no contrario [RVJ].
  - Ley Federal de Protección al Consumidor, arts. 16-18 y **REPEP** (Registro Público para Evitar Publicidad, PROFECO), para consumidores (teléfono y correo).
- **Autoridad:** **Secretaría Anticorrupción y Buen Gobierno** (sustituye al INAI, extinto); PROFECO.
- **(a):** permitido.
- **(b):** la ley es de **consentimiento**, pero el consentimiento **tácito** basta para datos no sensibles si se pone a disposición el **aviso de privacidad** y el titular no se opone. Cuando los datos se obtienen indirectamente, hay que dar el aviso **en el primer contacto**. Además, excepción para datos de fuentes de acceso público [RVJ: alcance en la nueva ley].
- **Requisitos:** aviso de privacidad (integral o simplificado con enlace), mecanismo de oposición y revocación, y consultar el REPEP si el destinatario es consumidor.
- **Sanciones:** multas de 100 a 320.000 UMA, que se duplican con datos sensibles.
- **Transferencias:** la **remisión** a un encargado (hosting) no requiere consentimiento; la transferencia a terceros sí, salvo excepciones.

### 2.12 Centroamérica (breve) — Confianza: Baja-Media
- **Costa Rica:** Ley 8968 (PRODHAB); consentimiento; inscripción de bases comerciales.
- **Panamá:** Ley 81/2019 y DE 285/2021 (ANTAI); consentimiento como regla.
- **Nicaragua:** Ley 787 (2012).
- **El Salvador:** ley de protección de datos personales aprobada en 2024 [RVJ: verificar número y vigencia].
- **Guatemala y Honduras:** sin ley general (solo hay normas de acceso a la información y constitucionales).
- **República Dominicana:** Ley 172-13.
- **Recomendación:** tratar Costa Rica y Panamá como "consentimiento preferente o validación jurídica" y el resto como opt-out con información.

### 2.13 España — Confianza: Alta
- **Normas:**
  - RGPD.
  - **LOPDGDD (LO 3/2018)**: el art. 19 (datos de contacto de profesionales) solo ampara mantener relaciones con la persona jurídica, **no el marketing**. El art. 23 obliga a **consultar los sistemas de exclusión publicitaria (Lista Robinson de Adigital)** antes de hacer mercadotecnia directa a quienes no hayan consentido.
  - **LSSI (Ley 34/2002)**: **art. 21** prohíbe las comunicaciones comerciales por correo electrónico o medio equivalente **no solicitadas o no autorizadas expresamente**, salvo relación contractual previa y productos similares. El art. 20 exige identificar la comunicación como "publicidad" y al anunciante. El art. 22 exige un procedimiento sencillo y gratuito de baja.
  - Textos: [BOE LSSI](https://www.boe.es/buscar/act.php?id=BOE-A-2002-13758), [BOE LOPDGDD](https://www.boe.es/buscar/act.php?id=BOE-A-2018-16673).
- **Autoridad:** AEPD, que también aplica la LSSI en materia de spam.
- **(a) Genérico:** la LSSI protege al "destinatario", **incluidas las personas jurídicas**. La AEPD sanciona sistemáticamente los envíos a direcciones corporativas sin consentimiento y ha rechazado que el art. 19 LOPDGDD ampare campañas B2B ([resoluciones AEPD, por ejemplo E/01415/2017](https://www.aepd.es/documento/e-01415-2017.pdf); [Fieldfisher, análisis](https://www.fieldfisher.com/es-es/locations/spain/insights/bases-datos-empresariales)). **No permitido sin consentimiento previo.**
- **(b) Profesional identificado:** igual, **consentimiento previo expreso (opt-in)**.
- **Alternativa admisible:** un primer contacto por canales no electrónicos, o una solicitud de consentimiento que no tenga contenido comercial. Es zona gris: la AEPD suele considerar comercial el propio email de "¿le interesa recibir información?" [RVJ].
- **Sanciones:**
  - LSSI: leves hasta 30.000 €; graves de 30.001 a 150.000 € (envíos masivos o reiterados).
  - RGPD: hasta 20 M€ o el 4 % de la facturación.
- **Retención:** limitación (art. 5.1.e RGPD); bloqueo (art. 32 LOPDGDD).

### 2.14 Resto de la UE / EEE (más Reino Unido y Suiza) — Confianza: Media
**Directiva ePrivacy 2002/58/CE, art. 13:** opt-in para personas físicas (salvo soft opt-in con clientes); para personas jurídicas, cada Estado elige ([EUR-Lex](https://eur-lex.europa.eu/legal-content/ES/ALL/?uri=CELEX:32002L0058)). Bajo el RGPD, el profesional identificado requiere base legal (interés legítimo, art. 6.1.f y considerando 47) **más** cumplir la regla ePrivacy nacional. El aviso del art. 14 y la oposición del art. 21 se aplican siempre.

| País | Email B2B en frío | Notas |
|---|---|---|
| **Alemania** | **Prohibido sin consentimiento previo expreso, también B2B** (UWG §7(2) Nr. 2) | Jurisprudencia del BGH; riesgo de *Abmahnung* (requerimientos de cese de competidores). Confianza Alta. |
| **Austria** | Consentimiento previo, también a empresas (TKG 2021 §174) | Confianza Media. |
| **Italia** | Consentimiento (Codice Privacy art. 130), también B2B según el Garante | La app ya lo cita. Confianza Media-Alta. |
| **Francia** | **B2B permitido con opt-out** si el mensaje está relacionado con la función profesional del destinatario, con información y baja (CNIL, CPCE L.34-5) | Confianza Alta. |
| **Bélgica** | Las direcciones impersonales de empresas (info@) están exentas; las personales necesitan consentimiento (RD 04-04-2003) | Confianza Media. |
| **Países Bajos** | Consentimiento para personas físicas; para personas jurídicas, opt-out con base en la Telecommunicatiewet 11.7 [RVJ] | Confianza Baja-Media. |
| **Irlanda** | Personas jurídicas, opt-out; personas físicas, consentimiento | Confianza Media. |
| **Suecia, Dinamarca, Finlandia, Polonia, Portugal** | Varía. Polonia, Dinamarca y Portugal son restrictivos, también hacia empresas en varios casos [RVJ] | Confianza Baja. |
| **Reino Unido** (no UE) | **Suscriptores corporativos: permitido sin consentimiento** (PECR reg. 22 solo protege a suscriptores individuales; los empresarios individuales y algunas *partnerships* cuentan como individuales). Interés legítimo bajo el UK GDPR | La Data (Use and Access) Act 2025 eleva las multas PECR al nivel del UK GDPR. Confianza Alta. |
| **Suiza** | LCD art. 3.1.o: consentimiento previo para comunicaciones masivas; nLPD vigente desde 2023 | Confianza Media. |

- **Digital Omnibus (UE):** propuesta de reforma de noviembre de 2025, todavía en trámite en noviembre de 2026, con posiciones divergentes entre Consejo y Parlamento. No cambia hoy el art. 13 de ePrivacy ([Parlamento Europeo](https://www.europarl.europa.eu/legislative-train/theme-a-new-plan-for-europe-s-sustainable-prosperity-and-competitiveness/file-digital-package)). Confianza Media.
- **Precedente relevante:** la **CNIL multó a KASPR con 240.000 €** (diciembre de 2024) por recoger contactos de usuarios de LinkedIn, incluso de quienes habían limitado su visibilidad, por la conservación excesiva y por no informar (art. 14).

---

## 3. Plataformas y canales

### 3.1 LinkedIn — Confianza: Alta
- **User Agreement §8.2 "Don'ts"** ([LinkedIn](https://www.linkedin.com/legal/user-agreement)): prohíbe desarrollar, usar o lanzar software, bots o crawlers para hacer **scraping** o copiar perfiles y datos; usar bots u otros métodos automatizados para acceder a los servicios, añadir contactos o enviar o redirigir mensajes; y eludir los límites de acceso. Existe una página específica sobre software de terceros prohibido (extensiones de automatización).
- **hiQ Labs v. LinkedIn:**
  - El 9.º Circuito (abril de 2022, tras la remisión de la Corte Suprema por *Van Buren*) mantuvo que extraer datos **públicos** probablemente no es acceso "sin autorización" bajo la CFAA.
  - En noviembre de 2022 el tribunal de distrito resolvió que **hiQ incumplió el User Agreement** (scraping y cuentas falsas).
  - En diciembre de 2022 hubo **sentencia por acuerdo**: hiQ paga **500.000 USD**, queda sujeta a un **mandato permanente** y debe destruir los datos y el código.
  - Conclusión: la vía penal (CFAA) es débil, pero **la vía contractual es sólida**.
  - LinkedIn sigue litigando contra proveedores de datos extraídos (2025, por ejemplo ProAPIs/Proxycurl, que cerró según informes) [Confianza Media].
- **Implicación para la app:**
  - **Nada de scraping ni de envío automatizado** de invitaciones o mensajes.
  - Permitido: un enlace al perfil público introducido manualmente por el usuario como "fuente", y una asistencia de IA que **redacte** un mensaje que la persona **copia y envía manualmente** desde su cuenta.
  - Opción oficial: Sales Navigator (con su SNAP) o las API de Marketing, con sus contratos.
  - **La protección de datos se aplica igual:** un contacto obtenido de LinkedIn sigue sujeto a los arts. 14 y 21 del RGPD (caso KASPR).

### 3.2 WhatsApp Business — Confianza: Alta
- **WhatsApp Business Messaging Policy** ([política](https://whatsappbusiness.com/policy/)) y documentación de opt-in ([Meta Developers](https://developers.facebook.com/docs/whatsapp/overview/getting-opt-in)):
  - **Opt-in previo obligatorio** antes de enviar mensajes iniciados por la empresa. Debe indicar claramente que la persona acepta recibir mensajes **de esa empresa** (identificada por nombre) por WhatsApp. La empresa es la única responsable de cumplir la ley aplicable.
  - Fuera de la ventana de 24 h solo se pueden usar **plantillas aprobadas** (marketing, utility, authentication).
  - El "quality rating" y los bloqueos o denuncias de usuarios limitan o suspenden el número.
  - Desde noviembre de 2024 el opt-in no tiene que obtenerse en WhatsApp ni mencionar el logo.
- **Clientes no oficiales** (automatización de WhatsApp Web, whatsapp-web.js, Baileys): violan las Condiciones y conllevan **baneo**. No usarlos.
- **Leyes locales:** Colombia (Ley 2300, que incluye mensajería por aplicaciones), Perú (Ley 32323, "cualquier otra comunicación promocional") y Argentina (No Llame, si se considera telefonía) refuerzan la exigencia de consentimiento.
- **Conclusión:** **WhatsApp no sirve como canal de primer contacto en frío.** Solo con un opt-in registrado (por ejemplo, el prospecto pide "escríbanme por WhatsApp" o responde al email dando su número con ese fin), con `consent_records.channel = whatsapp`.

### 3.3 Google Maps Platform / Places API — Confianza: Alta
- **Políticas de Places API** ([Google Developers](https://developers.google.com/maps/documentation/places/web-service/policies)), verificadas el 30-11-2026:
  - **"You can store place ID values indefinitely."**
  - Lat/lng: caché de **hasta 30 días naturales consecutivos**, después hay que borrarla.
  - Prohibido: *"pre-fetch, index, store, or redistribute Google Maps Content outside the Services"*.
  - Prohibido: *"copy and save business names, addresses, or user reviews"*.
  - Recomendado: *"Store exempt identifiers such as the place ID to fetch fresh details when a user interacts with a place."*
- **Service Specific Terms** ([Google Cloud](https://cloud.google.com/maps-platform/terms/maps-service-terms)) y **Terms of Service §3.2.3:** prohíben crear contenido o bases a partir del Google Maps Content, el scraping, y mostrar ese contenido en un mapa que no sea de Google. Hay que mostrar atribución.
- **Implicación crítica para Discovery** [RVJ y revisión técnica]:
  - Guardar solo el `place_id` y los datos obtenidos **de fuentes propias** (web oficial de la empresa, registro mercantil) con su procedencia.
  - Dejar de persistir nombre, dirección, teléfono, rating o reseñas venidos de Places, o tratarlos como caché efímera; volver a pedirlos (con coste) al mostrarlos.
  - Borrar lat/lng a los 30 días.
  - El dominio o web de la empresa obtenido de Places y luego **verificado visitando la web propia** puede registrarse con fuente "website", no "google_places" [RVJ: zona gris].

### 3.4 Reglas de remitentes masivos (Gmail, Yahoo, Microsoft) — Confianza: Alta
- **Google** (desde febrero de 2024; [guía](https://support.google.com/a/answer/81126)) y **Yahoo** (desde febrero de 2024):
  - Todos los remitentes: SPF **o** DKIM, PTR/rDNS válido, TLS y tasa de spam **< 0,3 %** (objetivo < 0,1 % en Postmaster Tools).
  - Remitentes masivos (más de 5.000 mensajes al día a Gmail): **SPF + DKIM + DMARC** (al menos `p=none`) **alineado** con el dominio From, **unsubscribe de un clic (RFC 8058, `List-Unsubscribe` + `List-Unsubscribe-Post`)** en los mensajes de marketing, y bajas atendidas en **2 días**.
- **Microsoft Outlook/Hotmail** (desde el 05-05-2025, para más de 5.000 al día): SPF, DKIM y DMARC (`p=none` mínimo, alineado). Lo que no cumple va a Junk y después puede rechazarse ([Microsoft Tech Community](https://techcommunity.microsoft.com/blog/outlook/strengthening-email-security-outlook-new-requirements-for-high-volume-senders/4399730)).
- **Recomendación** aunque el volumen sea bajo:
  - Usar un dominio o subdominio dedicado a prospección.
  - Configurar SPF, DKIM y DMARC alineados.
  - Añadir las cabeceras `List-Unsubscribe` con mailto y https más `List-Unsubscribe-Post: List-Unsubscribe=One-Click`.
  - Calentar el dominio progresivamente.
  - Verificar las direcciones para mantener el rebote por debajo del 2 %.

### 3.5 CAN-SPAM (EE. UU., si se apunta allí) — Confianza: Alta
15 U.S.C. 7701 y siguientes; 16 CFR 316 ([guía FTC](https://www.ftc.gov/business-guidance/resources/can-spam-act-compliance-guide-business)). Se aplica también al B2B y es un régimen **opt-out**:
- cabeceras y asunto no engañosos;
- identificar el mensaje como anuncio;
- **dirección postal física válida**;
- mecanismo de baja que funcione al menos 30 días, atendido en **10 días hábiles**, sin coste ni login;
- prohibido vender o transferir los emails dados de baja.

Multas superiores a 50.000 USD **por email** (ajustadas anualmente por inflación). Además, leyes estatales de privacidad (CCPA/CPRA para datos B2B desde 2023).

---

## 4. Diseño de cumplimiento propuesto para la app

Encaja con el módulo existente `app/Modules/Compliance` (`ConsentRecord`, `LegalReview`, `OptOutRecord`, `SuppressionEntry`, `CommunicationEligibilityService`). Las propuestas son incrementales.

### 4.1 Campos de procedencia (en contactos/empresas y en cada dato de contacto)
| Campo | Tipo | Ejemplo / regla |
|---|---|---|
| `source_type` | enum | `company_website`, `public_registry`, `google_places_id`, `manual_entry`, `inbound_form`, `referral`, `linkedin_manual`, `provider_api` |
| `source_url` | string nullable | URL exacta de la página donde apareció el email o el nombre |
| `obtained_at` | datetime | fecha de captura (obligatoria) |
| `obtained_by` | user_id / job | trazabilidad |
| `subject_type` | enum | `generic_corporate` (info@), `role_based` (ventas@), `named_professional`, `personal` (gmail, etc.; **bloquear**) |
| `country_code` | ISO-3166 | país **del destinatario** (no de la empresa matriz); determina la matriz de reglas |
| `purpose` | enum | `b2b_prospecting`, `existing_customer`, `partnership` |
| `legal_basis` | enum | `consent`, `legitimate_interest`, `public_source_optout`, `contract`, `none_required` |
| `lia_id` | FK nullable | evaluación de interés legítimo (test de ponderación) aplicable, por país o campaña |
| `art14_notice_sent_at` | datetime nullable | primera comunicación con el aviso de origen |
| `retention_until` | date | calculado según la tabla de 4.5 |
| `verified_at` / `verification_method` | | la verificación técnica **no** autoriza marketing (ya está en el código) |

### 4.2 Lista de supresión global
- **Una sola tabla multicanal** (email, dominio, teléfono E.164, URL de LinkedIn). La que existe (`suppression_entries`) abarca email y dominio; habría que añadir `phone` y `channel = any`.
- **Motivos:** `opt_out`, `objection_art21`, `erasure_request` (se guarda solo un **hash** SHA-256 normalizado para no volver a contactar sin conservar el dato), `hard_bounce`, `complaint`, `robinson_list` (ES), `no_llame` (AR), `repep` (MX), `legal_hold`, `sanctioned_entity`.
- **Comprobación** en el momento de aprobar y **de nuevo justo antes del envío** (ya implementado). Una baja en cualquier canal bloquea **todos** los canales comerciales.
- La supresión es **permanente**: nunca caduca y no se borra al ejercer el derecho de supresión, porque se conserva el hash.

### 4.3 Gestión de bajas (opt-out)
- **Enlace de un clic** (RFC 8058) sin login, más `mailto:`; también se aceptan respuestas con palabras clave ("baja", "no me escriban", "unsubscribe", "remove", "descadastrar"), detectadas por IA y **confirmadas por una persona**.
- **Plazos de efecto:** inmediato. Máximo 48 h (Gmail/Yahoo), 10 días hábiles (CAN-SPAM) y "sin dilación" (RGPD).
- **Registro:** `requested_at`, canal, prueba (mensaje o IP), alcance. Confirmación al usuario sin marketing.
- **Propagación:** a todos los usuarios y workspaces de la app; bloquear la reimportación del mismo contacto.

### 4.4 Texto de aviso de origen (art. 14 RGPD / LGPD art. 9 / LFPDPPP) para el pie del primer email
> **Por qué recibe este mensaje.** Le escribe [Razón social], [domicilio, Bolivia], [email de privacidad]. Obtuvimos su dirección de correo profesional el [fecha] de [fuente: p. ej. "la sección de contacto de www.empresa.com" / "el registro mercantil"], y la usamos para proponerle servicios relacionados con su función en [Empresa], con base en [nuestro interés legítimo en la prospección comercial B2B / su consentimiento]. Tratamos solo su nombre, cargo, email profesional y los datos públicos de su empresa. Los conservaremos un máximo de [12] meses sin respuesta y después los eliminaremos, salvo su dirección en la lista de exclusión si nos pide no volver a escribirle. Los datos se alojan en [proveedor/país] con garantías contractuales. Puede oponerse en cualquier momento (**[darse de baja con un clic]** o responda "BAJA"), y también solicitar acceso, rectificación, supresión o limitación en [email]. Tiene derecho a reclamar ante su autoridad de protección de datos [AEPD / ANPD / SIC…]. [UE: Nuestro representante en la UE es …]. Política completa: [URL].

Variantes por país:
- **Perú:** el asunto empieza por "PUBLICIDAD" (Ley 28493).
- **España:** solo se envía con consentimiento; la etiqueta "Publicidad" es obligatoria (art. 20 LSSI).
- **México:** enlace al aviso de privacidad integral.
- **Brasil:** versión en portugués con el contacto del Encarregado.
- **CAN-SPAM:** dirección postal física.

### 4.5 Calendario de conservación por tipo de dato
| Dato | Plazo propuesto | Fundamento |
|---|---|---|
| `place_id` de Google | indefinido | términos de Google |
| Lat/lng de Places | **30 días** y borrado automático (job `reports` o `discovery`) | términos de Google |
| Nombre, dirección, teléfono, rating o reseñas venidos de Places | **no persistir**, o solo caché efímera [RVJ técnico-contractual] | términos de Google |
| Datos de la empresa obtenidos de su web propia o de un registro | mientras el lead esté activo; revisión a 24 meses | minimización |
| Profesional identificado sin interacción | **12 meses desde la captura o el último contacto**, luego supresión | proporcionalidad (orientación CNIL: 3 años desde el último contacto para prospectos; 12 meses es conservador) |
| Profesional que responde con interés | duración de la relación más 3 años | CNIL / práctica UE |
| Contenido de emails enviados y logs de envío | 24 meses (prueba de cumplimiento) | responsabilidad proactiva |
| Registros de consentimiento | vida del consentimiento más 5 años (plazos de prescripción) [RVJ] | prueba |
| Lista de supresión (hash) | **permanente** | finalidad de no contactar |
| Análisis de IA (scoring, informes) sobre personas | igual que el contacto; no conservar perfiles personales | minimización |
| Logs de auditoría de acceso | 12 meses | seguridad |

### 4.6 Matriz de contactabilidad (canal × tipo de contacto × país)
Valores:
- **OK-OO:** permitido con opt-out (identificación, origen y baja).
- **LI:** interés legítimo con LIA documentada y aviso del art. 14.
- **CONS:** consentimiento previo obligatorio.
- **REV:** bloqueado hasta revisión jurídica.
- **NO:** no permitido.

| País | Email genérico (info@) | Email profesional identificado | Teléfono/SMS | WhatsApp | LinkedIn (mensaje manual) | Extras |
|---|---|---|---|---|---|---|
| Bolivia | OK-OO | OK-OO | OK-OO | CONS (política Meta) | Manual OK | — |
| Perú | OK-OO (+ "PUBLICIDAD") | **CONS** / REV | CONS (Ley 32323) | CONS | Manual, REV | registro ANPD |
| Chile | OK-OO (art. 28 B) | OK-OO → **LI** con la 21.719 | REV (No Molestar) | CONS | Manual OK | fecha 21.719 [RVJ] |
| Argentina | OK-OO (art. 27) | OK-OO (fuente pública) | **No Llame** + CONS | CONS | Manual OK | registro de bases |
| Brasil | OK-OO | **LI** | REV | CONS | Manual OK | LIA ANPD |
| Paraguay | OK-OO | OK-OO (LI desde 2027) | OK-OO | CONS | Manual OK | revisar 11/2027 |
| Uruguay | OK-OO | OK-OO (fuente pública) | REV | CONS | Manual OK | registro URCDP |
| Colombia | OK-OO + horarios Ley 2300 | **CONS** salvo dato público / REV | CONS + Ley 2300 | CONS + Ley 2300 | Manual, REV | horario y frecuencia |
| Ecuador | OK-OO | **LI** | REV | CONS | Manual OK | — |
| Venezuela | OK-OO | OK-OO | OK-OO | CONS | Manual OK | filtro de sanciones |
| México | OK-OO | OK-OO con aviso de privacidad (consentimiento tácito) | REPEP + REV | CONS | Manual OK | REPEP |
| Costa Rica / Panamá | OK-OO | REV | REV | CONS | Manual | — |
| Resto de Centroamérica | OK-OO | OK-OO | OK-OO | CONS | Manual | — |
| **España** | **CONS** | **CONS** | CONS / Robinson | CONS | Manual, LI con art. 14 | Lista Robinson |
| **Alemania / Austria** | **CONS** | **CONS** | CONS | CONS | Manual, REV | — |
| **Italia** | CONS | CONS | CONS (RPO) | CONS | Manual, REV | — |
| **Francia** | OK-OO + LI | **LI** (relacionado con el cargo) | REV (Bloctel) | CONS | Manual OK | — |
| **Bélgica** | OK-OO (impersonal) | CONS | REV | CONS | Manual | — |
| **Reino Unido** | OK-OO (corporativo) | **LI** (corporativo; excepto empresarios individuales) | TPS/CTPS | CONS | Manual OK | — |
| Resto de la UE | REV | REV (LI + ePrivacy nacional) | REV | CONS | Manual, REV | representante art. 27 |
| EE. UU. | OK-OO (CAN-SPAM) | OK-OO (CAN-SPAM) | REV (TCPA) | CONS | Manual OK | dirección postal |

**Reglas globales:**
- Los emails personales (gmail, hotmail…) de profesionales y las direcciones de "empresarios individuales" se tratan como persona física, con el nivel más estricto del país.
- **Nunca** envío automatizado por LinkedIn ni WhatsApp sin opt-in.
- Si el país es desconocido, **REV**.

**Implementación sugerida:**
- `config/compliance_matrix.php` (o una tabla editable en Settings › Compliance con historial de cambios), con clave `[country][channel][subject_type] => rule`.
- `CommunicationEligibilityService` consulta la matriz **antes** que el flag global `email.require_legal_basis`. Ese flag solo podría relajar los países con regla OK-OO, **nunca** CONS ni REV.
- Mostrar en la UI el motivo y la cita normativa de cada bloqueo.

### 4.7 Límites de frecuencia
- Por persona: **máximo 1 email inicial más 2 seguimientos** en 30 días; separación mínima de 5 días hábiles; se detiene ante cualquier respuesta (positiva o negativa) o rebote.
- Por empresa (dominio): **máximo 2 personas contactadas al mismo tiempo**; no reiniciar la secuencia antes de 90 días.
- **Colombia:** como máximo 1 contacto por semana y canal, y 1 al día; horario de lunes a viernes de 7 a 19 y sábados de 8 a 15 (hora local del destinatario); domingos y festivos, nada.
- Global (entregabilidad): tope diario por dominio remitente con calentamiento (por ejemplo, 20/día → 200/día en 4-6 semanas); pausa automática si las quejas superan el 0,1 % o los rebotes el 2 %.
- Envíos solo en horario laboral de la zona horaria del destinatario, en todos los países.

### 4.8 Otros controles recomendados
- **Registro de Actividades de Tratamiento (RAT)** y **LIA** por mercado (Brasil, UE, Reino Unido, Ecuador, Francia).
- **Representante en la UE (art. 27)** si se prospecta en la UE; evaluar una EIPD (DPIA) porque hay perfilado o scoring con IA de personas.
- **DPA** con proveedores (hosting, SMTP, LLM, verificación de emails); minimizar los datos personales que se envían al LLM.
- **Política de privacidad pública** multilenguaje con la sección "datos de prospección".
- **Procedimiento de derechos:** formulario y buzón; plazos de 1 mes (RGPD), 15 días (LGPD), 20 días (México) y 10-15 días hábiles (Colombia).
- **Integración con listas de exclusión:** Robinson (ES), No Llame (AR), REPEP (MX), TPS/CTPS (UK), Bloctel (FR) para canales telefónicos.
- **Auditoría:** quién aprobó cada envío, la versión de la matriz y la regla aplicada (snapshot en `EligibilityResult`).

---

## 5. Puntos que requieren revisión jurídica antes del lanzamiento
1. **Chile:** confirmar en LeyChile o el Diario Oficial la publicación de la ley de postergación (¿Ley 21.855?) y la fecha efectiva (15-10-2027 o 01-12-2026).
2. **Aplicabilidad del RGPD** (art. 3.2) a la empresa boliviana y necesidad de **representante en la UE**; base legal y LIA para el mercado UE, y alternativas de primer contacto en España, Alemania e Italia.
3. **España:** si existe algún primer contacto electrónico admisible sin consentimiento previo (LSSI art. 21) y la consulta obligatoria a la Lista Robinson (art. 23 LOPDGDD) desde el extranjero.
4. **Perú:** alcance de la Ley 32323 frente al B2B (¿se considera consumidor a la microempresa?); vigencia del "primer contacto" del Reglamento 2024; inscripción del banco de datos; formalidades de la Ley 28493.
5. **Colombia:** si el email de un empleado publicado en la web corporativa es "dato público"; aplicabilidad de la Ley 2300 a destinatarios empresariales; RNBD para extranjeros.
6. **Argentina / Uruguay:** obligación de registrar bases de datos un responsable extranjero; vigencia de la Disposición 4/2009.
7. **Brasil:** test de ponderación (LIA) formal para la prospección; designación de Encarregado; cláusulas estándar ANPD para el hosting fuera de Brasil.
8. **México:** alcance del consentimiento tácito y de la excepción de fuentes de acceso público en la LFPDPPP de 2025; aviso de privacidad en el primer contacto.
9. **Ecuador:** contenido de la norma SPDP sobre interés legítimo (2026) y de la de transferencias SPD-2026-0004-R.
10. **Paraguay:** plan de adaptación a la Ley 7593 (noviembre de 2027) y su reglamentación.
11. **Bolivia:** artículo exacto del DS 1793/2013 sobre comunicaciones comerciales electrónicas; vigilar el anteproyecto de la AGETIC.
12. **Google Maps Platform:** auditoría contractual de lo que Discovery persiste hoy (nombre, dirección, teléfono, rating) frente a §3.2.3 de los ToS y las políticas de Places; plan de purga o migración a `place_id` más datos de fuentes propias.
13. **LinkedIn:** confirmar que no hay ninguna función de extracción ni envío automatizado; si se integra Sales Navigator, revisar el contrato SNAP.
14. **WhatsApp:** flujo y texto del opt-in; cuenta oficial WABA mediante un BSP; plantillas de marketing; restricciones locales (Colombia, Perú).
15. **Transferencias internacionales:** inventario de proveedores (hosting, SMTP, LLM) y mecanismos (SCC UE, SCC ANPD, declaración de conformidad SIC, etc.).
16. **Uso de IA** para redactar y puntuar: transparencia, ausencia de decisiones automatizadas con efectos significativos (art. 22 RGPD) y no introducir datos personales innecesarios en los prompts.
17. **El flag `email.require_legal_basis = off` por defecto** (decisión del propietario del 18-11-2026): documentar el riesgo aceptado y **limitarlo** con la matriz por país, de modo que nunca relaje los destinos CONS o REV.
18. **Plazos de conservación** concretos y prescripción de acciones por país.

---

## 6. Fuentes principales (consultadas el 2026-11-30)
- Chile:
  - [BCN – Ley 21.719](https://www.bcn.cl/balance-legislativo/detalle/ficha_LEY_21719_2024-12-13)
  - [Cámara de Diputados, 05-11-2026](https://www.camara.cl/cms/2026/11/05/proteccion-de-datos-comision-aprobo-postergar-entrada-en-vigencia-de-la-ley/)
  - [Emol, 28-10-2026](https://www.emol.com/noticias/Economia/2026/10/28/1215480/ley-datos-personales-senado-postergacion.html)
  - [AZ](https://www.az.cl/?p=264501)
  - [Impulsify (Ley 21.855, no verificada)](https://impulsify.cl/impulsos/ley-21719-datos-personales-entrada-en-vigencia)
  - [Garrigues](https://www.garrigues.com/es_ES/noticia/chile-ejecutivo-refuerza-futura-agencia-proteccion-datos-concede-ano-adicional-adaptacion)
- Paraguay:
  - [BACN – Ley 7593](https://www.bacn.gov.py/leyes-paraguayas/12924/ley-n-7593-proteccion-de-datos-personales)
  - [Ferrere](https://ferrere.com/es/novedades/paraguay-adopta-su-ley-de-proteccion-de-datos-personales/)
  - [Última Hora](https://www.ultimahora.com/mitic-divulga-ley-de-datos-personales-que-entrara-en-vigencia-a-finales-del-2027)
- México:
  - [Cámara de Diputados – LFPDPPP](https://www.diputados.gob.mx/LeyesBiblio/pdf/LFPDPPP.pdf)
  - [EY](https://www.ey.com/es_mx/technical/tax/boletines-fiscales/nueva-ley-federal-proteccion-datos-personal-posesion-particulares)
  - [Hogan Lovells](https://www.hoganlovells.com/es/publications/mexicos-new-federal-data-protection-law-what-it-means-for-companies)
- Perú:
  - [DS 016-2024-JUS (Congreso)](https://www.congreso.gob.pe/Docs/DGP/DIDP/files/ds_016-2024-jus.pdf)
  - [El Peruano – vigencia](https://www.elperuano.pe/noticia/266995-minjusdh-el-lunes-31-regira-nuevo-reglamento-de-ley)
  - [El Peruano – Ley 32323](https://elperuano.pe/noticia/273332-protege-tus-datos-ley-no-32323-prohibe-publicidad-sin-tu-consentimiento-expreso)
  - [vLex](https://vlex.com/vid/nueva-prohibicion-spam-peru-1105679972)
- Bolivia:
  - [Anteproyecto AGETIC 2024](https://agetic.gob.bo/wp-content/uploads/2024/08/DATOS-PERSONALES-PRESENTACION-ANTEPROYECTO-DE-LEY-2024-firmado.pdf)
  - [Ley 164 (BCB)](https://www.bcb.gob.bo/webdocs/normativa/2011%20-%20LEY%200164%20-%20Telecomunicaciones%20y%20Tecnolog%C3%ADas%20de%20la%20Informaci%C3%B3n.pdf)
  - [DS 1391](https://www.bcb.gob.bo/webdocs/normativa/2012%20-%20DS%201391%20-%20Reglamento%20Ley%20N%C2%B0%20164.pdf)
  - [DS 4326 (ATT)](https://att.gob.bo/uploaded/documentos/Decreto%20Supremo%204326%20Reglamento%20de%20Infracciones%20y%20Sanciones%20para%20el%20Sector%20de%20Telecomunicaciones,%20Tecnologias%20de%20Informacion%20y%20Comunicacion.pdf)
- Colombia: [Ley 2300/2023 (Función Pública)](https://www.funcionpublica.gov.co/eva/gestornormativo/norma.php?i=213990); Ley 1581/2012 (SIC)
- Argentina:
  - [AAIP – proyecto de ley](https://www.argentina.gob.ar/aaip/datospersonales/proyecto-ley-datos-personales)
  - [Marval](https://www.marval.com/publicacion/nuevo-proyecto-de-ley-de-proteccion-de-datos-17691)
  - [Ley 25.326 (InfoLEG)](https://servicios.infoleg.gob.ar/infolegInternet/anexos/60000-64999/64790/texact.htm)
- Brasil:
  - [ANPD – Guia de legítimo interesse (copia)](https://tce.pb.gov.br/wp-content/uploads/2025/03/guia_legitimo_interesse.pdf)
  - [Mattos Filho](https://www.mattosfilho.com.br/unico/anpd-legitimo-interesse-lgpd/)
  - [LGPD (Planalto)](https://www.planalto.gov.br/ccivil_03/_ato2015-2018/2018/lei/l13709.htm)
- Ecuador:
  - [EY – sanciones SPDP](https://www.ey.com/content/dam/ey-unified-site/ey-com/es-ec/technical/tax/documents/ey-legal-alert-9dic-spdp-sanciones-fy26.pdf)
  - [Boletín UTPL 11-2026](https://procuraduria.utpl.edu.ec/Boletines/BOLETÍN_11-2026.pdf)
  - [Lexis](https://www.lexis.com.ec/noticias/superintendencia-de-proteccion-de-datos-personales-expide-reglamento-para-calculo-de-multas-por-infracciones-a-la-ley-de-proteccion-de-datos)
- España / UE:
  - [BOE – LSSI](https://www.boe.es/buscar/act.php?id=BOE-A-2002-13758)
  - [BOE – LOPDGDD](https://www.boe.es/buscar/act.php?id=BOE-A-2018-16673)
  - [AEPD E/01415/2017](https://www.aepd.es/documento/e-01415-2017.pdf)
  - [Fieldfisher](https://www.fieldfisher.com/es-es/locations/spain/insights/bases-datos-empresariales)
  - [Directiva ePrivacy](https://eur-lex.europa.eu/legal-content/ES/ALL/?uri=CELEX:32002L0058)
  - [Digital Omnibus (Parlamento Europeo)](https://www.europarl.europa.eu/legislative-train/theme-a-new-plan-for-europe-s-sustainable-prosperity-and-competitiveness/file-digital-package)
  - [Addleshaw Goddard](https://www.addleshawgoddard.com/en/insights/insights-briefings/2026/data-protection/eu-digital-omnibus-european-council-adopts-its-position/)
- Plataformas:
  - [Políticas de Places API](https://developers.google.com/maps/documentation/places/web-service/policies)
  - [Maps Service Specific Terms](https://cloud.google.com/maps-platform/terms/maps-service-terms)
  - [WhatsApp Business Policy](https://whatsappbusiness.com/policy/)
  - [Meta – opt-in](https://developers.facebook.com/docs/whatsapp/overview/getting-opt-in)
  - [LinkedIn User Agreement](https://www.linkedin.com/legal/user-agreement)
  - [Microsoft – remitentes de alto volumen](https://techcommunity.microsoft.com/blog/outlook/strengthening-email-security-outlook-new-requirements-for-high-volume-senders/4399730)
  - [Google – directrices para remitentes](https://support.google.com/a/answer/81126)
  - [FTC – CAN-SPAM](https://www.ftc.gov/business-guidance/resources/can-spam-act-compliance-guide-business)
- **De conocimiento previo, no verificado en esta sesión (confianza Media):**
  - normas de ePrivacy de cada Estado miembro (UWG §7, CNIL, PECR, TKG, Bélgica, Países Bajos);
  - hiQ v. LinkedIn (sentencia de noviembre de 2022 y acuerdo de diciembre de 2022);
  - multa de la CNIL a KASPR (diciembre de 2024);
  - art. 27 de la Ley 25.326, art. 21 de la Ley 18.331 y art. 28 B de la Ley 19.496;
  - topes de sanciones de LGPD, LFPDPPP y Ley 1581;
  - Ley 28493 (Perú);
  - DS 1793 (Bolivia).

---

## 7. Sistema de entregabilidad y reputación del dominio (diseño para la app)

| Componente | Diseño | Módulo |
|---|---|---|
| Dominio de prospección | Subdominio o dominio dedicado (p. ej. `mail.astranexus…`) separado del dominio corporativo; SPF + DKIM + DMARC alineados (empezar `p=none` con informes `rua`, pasar a `quarantine`) | Operación + `Integrations` (comprobación DNS reutilizando el analizador `dns_email` de SecurityAssessment contra el propio dominio) |
| Proveedor de envío | SMTP transaccional con webhooks (rebotes, quejas, entregas) en lugar de un buzón genérico; precios en `DATA_SOURCES_AND_APIS.md` | `Integrations` (cliente webhook) → `Outreach` (`email_delivery_events`) |
| Calentamiento | Tope diario por dominio remitente que crece por semana (p. ej. 20 → 200/día en 4–6 semanas); configurable | `Outreach` (`daily_send_limit` por remitente) |
| Verificación previa | Verificar cada email antes de la primera campaña; no enviar a `invalid`; `catch-all`/`unknown` solo con revisión; nunca convertir un email **inferido** en verificado | `Leads` (clasificación de contacto) + proveedor de verificación |
| Rebotes | Hard bounce → supresión automática (`source=bounce`); soft bounce ×3 → supresión temporal | `Compliance` |
| Quejas (FBL) | Queja → supresión permanente + revisión de campaña | `Compliance` |
| Respuestas | Buzón IMAP leído por job (cola `emails`), clasificado por IA (`reply_analysis`), baja detectada → opt-out automático, confirmación humana del resto | `Outreach` + `AIAnalysis` |
| Umbrales de pausa | Pausa automática del remitente si rebotes > 2 % o quejas > 0,1 % en 7 días | `Outreach` |
| Frecuencia | §4.7: 1 inicial + 2 seguimientos en 30 días por persona; ≤ 2 personas por empresa en paralelo; 90 días antes de reiniciar | `Outreach` (secuencias) |
| Horario | Envío en horario laboral de la zona del destinatario; reglas de Colombia (Ley 2300) | `Outreach` (programador) |
| Contactos repetidos | Bloqueo por dominio y por persona entre usuarios; `last_email_sent_at` ya existe en `companies` | `Leads`/`Outreach` |
| Separación de contactos | Estados: *pendiente de revisión* → *autorizado para canal X* → *suprimido*; solo los autorizados entran en campañas | `Compliance` |

## 8. Clasificación obligatoria de emails (procedencia y verificación)

Dos ejes independientes que se guardan por contacto y se muestran en la UI:

| Procedencia (`origin`) | Significado |
|---|---|
| `published_official` | Publicado por la propia empresa (web, registro oficial, documento corporativo), con URL y fecha |
| `provider_authorized` | Devuelto por un proveedor autorizado (Hunter, Apollo…), con nombre del proveedor y fecha |
| `inferred` | Deducido por patrón (nombre.apellido@dominio) — **nunca** se presenta como verificado ni como publicado |
| `manual` / `inbound` | Introducido por un usuario / facilitado por el propio contacto |

| Verificación (`verification_status`) | Significado |
|---|---|
| `verified` | Verificador o respuesta del destinatario confirman que el buzón existe |
| `accept_all` / `unknown` | Dominio catch-all o sin respuesta concluyente |
| `invalid` | No existe → no se usa |
| `unverified` | Sin comprobar |

Regla: **verificado ≠ autorizado**. La elegibilidad la decide siempre la matriz de Compliance.

## 9. Ámbito por fases

- **Fase A (antes de cualquier envío real):** marca y remitente propios, dominio con SPF/DKIM/DMARC, aviso de origen en el pie, matriz por país al menos para BO/PE/CL/AR/BR/PY/UY/CO/EC/VE/MX/ES, decisión documentada sobre `require_legal_basis`, revisión de N11 (Places).
- **Fase C/E:** clasificación de emails, verificación, rebotes/quejas/respuestas automáticos, supresión multicanal, frecuencia y horarios.
- **Antes de Europa (Fase G):** representante art. 27, RAT, LIA, DPIA, revisión de proveedores y transferencias.
