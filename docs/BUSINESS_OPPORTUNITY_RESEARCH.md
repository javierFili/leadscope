# Investigación de mercados, sectores y oportunidades comerciales

> Fecha de corte: 2026-11-30 · Preparado para Astra Nexus · Investigación con búsqueda web; **cada fila lleva fuente, fecha y confianza**.
> Varias páginas oficiales bloquearon la lectura automática (Upwork, Workana, Malt, CEPAL): esos datos vienen de buscadores o terceros y están marcados.
> **No se han inventado cifras**: lo que no se pudo confirmar figura como "no verificado" y está listado en §8.
> Cómo usar esto en la aplicación: ver [`LEAD_GENERATION_STRATEGY.md`](LEAD_GENERATION_STRATEGY.md) y [`DATA_SOURCES_AND_APIS.md`](DATA_SOURCES_AND_APIS.md).

**Nota de coherencia (Chile, Ley 21.719):** esta investigación indica entrada en vigor el 01-12-2026 salvo aplazamiento; la investigación de
cumplimiento ([`COMPLIANCE_AND_OUTREACH.md`](COMPLIANCE_AND_OUTREACH.md) §2.3) encontró que el Congreso aprobó el 17-11-2026 aplazarla al 15-10-2027,
con publicación como ley **no verificada** en LeyChile. **Tratar como pendiente de verificación urgente.**

## Conclusiones para Astra Nexus (síntesis propia sobre esta investigación)

1. **El mejor disparador de demanda verificable en Bolivia y en la región es regulatorio**: facturación electrónica y cambios tributarios
   (SIN Bolivia, SIFEN Paraguay, SRI Ecuador, NF-e/IBS-CBS Brasil, ARCA Argentina, SUNAT Perú). Obligan a adaptar ERP/POS/facturación:
   proyectos concretos, con plazo, que se pueden argumentar sin inventar problemas.
2. **Bolivia está en recesión** (FMI −3 % 2026): priorizar sectores con caja (agroexportación, distribución consolidada, salud privada, educación
   privada, financieras/cooperativas) y propuestas de **ahorro/cumplimiento** antes que de "crecimiento digital".
3. **No hay una base abierta de empresas bolivianas con contacto** (SEPREC sin descarga/API): el descubrimiento en Bolivia seguirá apoyándose en
   Google Places + webs corporativas + gremios/ferias + licitaciones, con trabajo manual asistido.
4. **Compras públicas**: SICOES sin API ni datos abiertos actuales; en cambio TED, PNCP (Brasil), DNCP (Paraguay), SECOP (Colombia) y Mercado
   Público (Chile) sí permiten automatizar alertas legalmente. Perú, Uruguay, Ecuador, Chile, Colombia y Brasil permiten registrar proveedores extranjeros.
5. **Marketplaces**: útiles como canal complementario, **no automatizables** por scraping (Upwork/Fiverr lo prohíben expresamente).
6. **España**: Kit Digital cerrado para nuevas solicitudes y requiere domicilio fiscal en la UE; el email en frío está muy restringido (LSSI art. 21).
   La vía realista es alianzas/subcontratación con agencias españolas y contenido/inbound.

---


**Fecha de corte:** 2026-11-30 · **Autor:** agente de investigación (WebSearch + WebFetch)

## Cómo leer este documento

- **Confianza**
  - **alta:** la fuente es oficial (gobierno, organismo multilateral o la propia plataforma) y la leí o la vi citada textualmente.
  - **media:** la fuente es una consultora, un bufete, un medio reconocido o un resumen de terceros que coincide con otras fuentes.
  - **baja:** la fuente es un blog, un comparador o una fuente única, o hay contradicciones entre fuentes.
- **"No verificado"** significa que no encontré una fuente que lo confirme. Esos datos **no deben usarse como hechos**.
- **Formato de las fechas:** es la fecha de publicación o actualización de la fuente cuando se conoce. Si no se conoce, aparece "s/f" (sin fecha) junto con la fecha de consulta, 2026-11-30.
- **Fuentes que no pude leer directamente:** varias páginas oficiales devolvieron HTTP 403 a la descarga automática (Upwork, Workana, Malt, CEPAL). En esos casos la cifra viene de buscadores o de terceros que citan la fuente, y la confianza se rebajó en consecuencia.
- **Uso en el producto:** ninguna cifra de este documento debe cargarse como "dato" en el sistema sin re-verificarla en la fuente oficial.

---

## 0. Resumen ejecutivo

1. **Bolivia está en recesión.** El FMI proyecta −3 % de PIB en 2026 y −1,5 % en 2027. El Banco Mundial proyecta −2,8 % en 2026, y el BCB −3,39 %. Sí hay un disparador regulatorio fuerte: la facturación en línea del SIN, la Ley 1733 (IVA "por fuera"), la homologación de productos con plazo al 31-12-2026 y la facturación de traslado en zonas fronterizas. Todo esto obliga a adaptar sistemas de facturación, ERP y POS.
2. **La facturación electrónica genera demanda de integración en toda la región.** Paraguay (SIFEN) tiene un calendario por grupos entre 2026 y 2027 y lo exige a los proveedores del Estado desde el 2-1-2026. Ecuador exige transmisión inmediata desde el 1-1-2026 y ha creado un registro obligatorio de proveedores de software de facturación. Brasil exige los campos IBS/CBS en la NF-e por la reforma tributaria. Argentina amplía el universo de obligados con la RG 5866/2026. Perú obliga a todos los contribuyentes desde que se inscriben en el RUC. En España, Verifactu está aplazado (fecha final por confirmar) y la factura B2B de la Ley Crea y Crece sigue su curso.
3. **Compras públicas con datos abiertos o API, de mejor a peor:**
   - TED (UE): API anónima.
   - PNCP (Brasil): API pública sin login.
   - DNCP (Paraguay): API OCDS.
   - SECOP II (Colombia): Socrata en datos.gov.co.
   - Mercado Público (Chile): API con ticket.
   - ARCE (Uruguay): OCDS descargable.
   - OECE (Perú): descargas OCDS.
   - PLACSP (España): ATOM, con incidencias reportadas en 2026.
   - En Bolivia, SICOES no tiene un API documentado que haya podido encontrar. El último dataset OCDS en datos.gob.bo es de 2019.
4. **Las empresas extranjeras pueden registrarse como proveedoras** en Perú (RNP no domiciliado), Uruguay (RUPE), Ecuador (RUP), Chile (ChileProveedores), Colombia (guía CCE) y Brasil (SICAF). En Bolivia depende de cada pliego (DBC) y del RUPE.
5. **Marketplaces de freelance:**
   - **Comisiones:** Upwork aplica una comisión variable del 0–15 % desde mayo de 2025. Fiverr cobra el 20 %. Workana cobra 20/10/5 % según lo facturado con cada cliente. Malt cobra 10/5/2 %.
   - **Automatización:** Upwork prohíbe expresamente el scraping y los bots de alertas de empleo, también con API key. Fiverr prohíbe el crawling y el contacto fuera de la plataforma. Automatizar estas plataformas por scraping **no es viable** sin incumplir sus términos.
6. **Kit Digital (España):** la fase de solicitudes está cerrada y la justificación se extendió al 30-06-2026. La Orden TDF/39/2026 permite reinvertir remanentes, pero no abre convocatoria. Para ser agente digitalizador se requiere domicilio fiscal en la UE, así que una empresa boliviana sin filial en la UE **no puede** participar directamente.

---

## 1. BOLIVIA (análisis profundo)

### 1.1 Contexto macro (relevante para la venta)

| Dato | Valor | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| Proyección PIB 2026 / 2027 (FMI) | −3 % / −1,5 % | [Correo del Sur](https://correodelsur.com/economia/20261014/fmi-bolivia-decrecera-un-3-en-2026-y-otro-1-5-en-2027.html) | 2026-10-14 | media (prensa que cita WEO) |
| Proyección PIB 2026 / 2027 (Banco Mundial) | −2,8 % / −1,4 % | [eju.tv](https://eju.tv/?p=5007535) | 2026-10 | media |
| Proyección PIB 2026 (BCB) | −3,39 % | [eju.tv](https://eju.tv/?p=5113536) | 2026 | media |
| Inflación 2026 (FMI, abril) | 20,7 % | [Correo del Sur](https://correodelsur.com/economia/20260415/fmi-tiene-el-peor-pronostico-para-la-economia-de-bolivia.html) | 2026-04-15 | media |
| Diagnóstico cualitativo | "bajo crecimiento, alta inflación, escasez de dólares y de bienes básicos" | [Bloomberg Línea](https://www.bloomberglinea.com/latinoamerica/bolivia/por-que-bolivia-se-mantendra-en-recesion-en-2026-pese-a-las-reformas-del-gobierno/) | 2026 | media |

**Implicación:** en Bolivia conviene vender proyectos ligados a **cumplimiento obligatorio**: facturación SIN, Ley 1733, adecuación de ERP y POS, control de costos e inventario, y automatización que ahorre personal. Los proyectos discrecionales de "innovación" tendrán ciclos de venta largos. La escasez de divisas también favorece cotizar en bolivianos (Bs) a clientes locales. Esto último es una inferencia, no un dato.

### 1.2 Base empresarial (SEPREC)

| Dato | Valor | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| Unidades económicas registradas | 398.131 (nov-2025) | [SEPREC – Información estadística nov](https://www.seprec.gob.bo/wp-content/uploads/2025/12/Informacion-ESTADISTICA-WEB-NOV_v1.pdf) | 2025-12 | alta (PDF oficial, cifra vista vía buscador) |
| De ellas, unipersonales | 308.651 (~78 %) | mismo boletín | 2025-12 | alta |
| Altas ene–nov 2025 | 14.752 | mismo boletín / [eju.tv](https://eju.tv/?p=4761083) | 2025 | media |
| Concentración en La Paz | 30,9 % de las empresas | [eju.tv](https://eju.tv/?p=5003171) | 2026 | media |

- **Lectura útil:** las sociedades (S.R.L., S.A., etc.) son una minoría, unas 90 mil. Ese es el universo realista de cuentas medianas y grandes.
- **Datos que faltan:** no encontré cifras oficiales de cuántas son medianas o grandes por facturación.

### 1.3 Disparadores regulatorios (necesidad de integración)

| Disparador | Detalle | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| Sistema de Facturación SIN (en línea) | Basado en la RND 102100000011 (vigente desde el 1-12-2021). Tiene tres modalidades: Electrónica en Línea, Computarizada en Línea y Portal Web en Línea. Los grupos 1 a 8 ya están obligados (2021–2024). | [Lookuptax (actualizado 18-11-2026)](https://lookuptax.com/docs/einvoicing/sistema-de-facturacion-einvoicing-bolivia) | 2026-11-18 | media (tercero detallado y coherente con RND oficiales) |
| Grupos 9 a 12 | Tuvieron prórrogas (RND 102500000036 y RND 102600000007). La **RND 102600000038 (30-09-2026) derogó las designaciones**, y el SIN asignará modalidades de forma periódica, sin calendario publicado. | mismo + [Portal ERP](https://portalerp.com/latam/noticia/bolivia-amplia-plazo-para-implementar-la-facturacion-electronica) | 2026-09/11 | media |
| Ley 1733 "Alivio Tributario" | El IVA pasa de "por dentro" a "por fuera" y se cobrará desde el mes siguiente al Decreto Supremo reglamentario, aún pendiente. Existe un Anexo Técnico (RND 102600000034) y el piloto se extendió hasta que salga el DS (RND 102600000045, 13-11-2026). | [SIN – texto ley](https://www.impuestos.gob.bo/wp-content/uploads/2026/07/TEXTO-ALIVIO-TRIBUTARIO.pdf), [Lookuptax](https://lookuptax.com/docs/einvoicing/sistema-de-facturacion-einvoicing-bolivia), [boliviaimpuestos.com](https://boliviaimpuestos.com/rnd-102600000034-ajustes-facturacion-iva-transparente/) | 2026-05-27 (ley) / 2026-11-13 | media-alta |
| Homologación de productos (actividades RNC) | El plazo actual vence el **31-12-2026** (RND 102600000042). | [Lookuptax](https://lookuptax.com/docs/einvoicing/sistema-de-facturacion-einvoicing-bolivia) | 2026-10-28 | media |
| Facturación de traslado en zona fronteriza | Obligatoria en línea desde el 4-5-2026 (RND 102600000006). | mismo + [Edicom](https://edicomgroup.com/es/blog/como-es-la-factura-electronica-en-bolivia) | 2026 | media |
| Multa por modalidad incorrecta | 500 UFV para personas naturales y 1.000 UFV para personas jurídicas, por periodo | [Lookuptax](https://lookuptax.com/docs/einvoicing/sistema-de-facturacion-einvoicing-bolivia) | 2026-11-18 | media |

**Oportunidades:**
- Integración de ERP propios o heredados con los servicios web SIIAT/SFE del SIN.
- Adaptación al IVA "por fuera" en cuanto salga el DS.
- Servicio de "re-certificación" de sistemas propios.

**Antes de cotizar:** verificar cada RND en [impuestos.gob.bo](https://www.impuestos.gob.bo).

### 1.4 Brecha digital y estrategia país

| Dato | Valor | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| ILIA 2025 (CEPAL/CENIA), Bolivia | 26,06 puntos, grupo "exploradores". El puesto 18 de 19 es una inferencia de un columnista. | [CEPAL ILIA 2025](https://www.cepal.org/es/publicaciones/82514-indice-latinoamericano-inteligencia-artificial-ilia-2025), [El Comercio (EC)](https://www.elcomercio.com/opinion/ilia-2025-como-esta-america-latina-marco-benalcazar-columnista/), [eju.tv](https://eju.tv/?p=4846685) | 2025 | media (puntaje) / baja (puesto) |
| Agenda Digital 2030 (AGETIC) | Incluye un eje de economía digital: transformación digital de sectores, emprendimiento y comercio electrónico. | [AGETIC AD2030](https://agetic.gob.bo/wp-content/uploads/2024/10/Presentacion-AD2030-firmado.pdf) | 2024-10 | alta |
| Digital Readiness Assessment (PNUD + AGETIC) | Taller del 16-04-2025 como insumo para una Estrategia Nacional de Transformación Digital | [PNUD](https://www.undp.org/es/node/519956) | 2025-04 | alta |
| Estrategia digital del sector privado | Documento de la CEPB | [CEPB](https://www.cepb.org.bo/wp-content/uploads/2024/04/CEPB-ESTRATEGIA-DIGITAL.pdf) | 2024-04 | alta (existencia); contenido no revisado |
| Ecosistema startup | 154 startups (8.º mapeo TIC): Santa Cruz 63, La Paz 52, Cochabamba 31 | [Ecosistema Startup](https://ecosistemastartup.com/bolivia-154-startups-y-el-reto-de-vender-a-grandes-empresas/) | 2026 | baja-media |
| Diagnóstico BID del ecosistema emprendedor | Ecosistema "naciente". Elaborado con CAINCO. | [BID](https://publications.iadb.org/es/diagnostico-del-ecosistema-de-emprendimiento-innovador-e-inversion-en-etapas-tempranas-en-bolivia) | 2026-02 | alta |
| CEPAL: transformación digital del sector productivo y municipios | Documento de trabajo (R. Katz) | [BCB/CEPAL doc](https://www.bcb.gob.bo/webdocs/Ev_del_grado_de_desarrollo_digital.pdf) | s/f | media |

**Datos que faltan:** no encontré una cifra oficial reciente del porcentaje de empresas bolivianas con ERP, CRM o nube. El BID tiene "Chequeo Digital" con datos de Bolivia ([BID región andina](https://publications.iadb.org/publications/spanish/document/Transicion-productiva-y-digitalizacion-empresarial-en-la-region-andina.pdf)), pero no extraje cifras.

### 1.5 Sectores bolivianos priorizados (razonamiento, no estadística)

Estos son juicios cualitativos basados en los disparadores anteriores, sin cifras de demanda verificadas.

| Sector | Por qué compra software a medida | Disparador concreto |
|---|---|---|
| Distribuidoras, importadoras y retail con sucursales | Facturación SIN multi-sucursal, inventario, POS, homologación de productos | RND de facturación, Ley 1733 |
| Agroindustria y exportadores (Santa Cruz) | Trazabilidad, logística, integración con aduana y bancos | Traslado de mercancías en frontera (RND 102600000006) |
| Salud privada (clínicas y redes) | HIS a medida, facturación a seguros, agendas | Facturación sectorial |
| Universidades privadas | Gestión académica, pagos, integración con facturación | Facturación de servicios educativos |
| Cooperativas y financieras (reguladas por ASFI) | Core, reporting regulatorio | No investigado en esta ronda |
| Construcción e inmobiliarias | Gestión de proyectos y ventas, CRM | — |
| Minería y logística | Control de flota, mantenimiento, integración con ERP | — |

### 1.6 Directorios, registros, gremios y eventos (Bolivia)

| Recurso | Qué ofrece | ¿Descarga o API? | Fuente | Fecha | Confianza |
|---|---|---|---|---|---|
| **SEPREC** (ex FUNDEMPRESA) | Registro de comercio, boletines estadísticos mensuales en PDF, consulta de matrícula | Solo PDFs agregados. **No encontré** descarga masiva ni API de empresas. | [seprec.gob.bo](https://www.seprec.gob.bo/wp-content/uploads/2025/12/Memoria-2022-2025_v1.pdf) | 2025-12 | alta (existencia) / no verificado (API) |
| **CAINCO** (Santa Cruz) | Gremio de industria, comercio, servicios y turismo (fundado en 1915). Codirige Fexpocruz. Organiza la Rueda de Negocios Internacional (USD 95,2 M en intenciones en 2024). | No encontré un directorio público descargable ni tarifas de afiliación. | [ConnectAmericas](https://connectamericas.com/es/node/55680), [Fexpocruz](https://www.fexpocruz.com.bo/en/sobre-nosotros) | s/f | media |
| **Expocruz / Fexpocruz** | Feria anual en Santa Cruz | Fechas 2026 no verificadas | [Fexpocruz](https://www.fexpocruz.com.bo/en/sobre-nosotros) | s/f | media |
| **IBCE** | Comercio exterior: publicaciones ("Comercio Exterior", "Exportemos") | No encontré un directorio descargable de exportadores | [IBCE](https://ibce.org.bo/images/publicaciones/exportemos19.pdf) | varios | media |
| **CANEB / CAMEX / CADEXCO** | Cámaras de exportadores nacional, de La Paz y de Cochabamba | No verificado | [IBCE pubs](https://ibce.org.bo/images/publicaciones/exportemos11.pdf) | s/f | baja |
| **Cámara Nacional de Industrias, CNC Bolivia, CEPB** | Gremios nacionales | No encontré información sobre directorios ni beneficios | [CEPB](https://www.cepb.org.bo/wp-content/uploads/2024/04/CEPB-ESTRATEGIA-DIGITAL.pdf) | — | no verificado |
| **Mapeo del Ecosistema de Tecnología Digital** | Lista de startups (8.ª edición) | Publicación (formato por confirmar) | [Ecosistema Startup](https://ecosistemastartup.com/bolivia-154-startups-y-el-reto-de-vender-a-grandes-empresas/) | 2026 | baja-media |

**Advertencia:** no existe una fuente abierta y masiva de empresas bolivianas con datos de contacto. Cualquier enriquecimiento debe salir de fuentes públicas por empresa, respetando la privacidad, y sin inventar datos.

### 1.7 Compras públicas Bolivia: SICOES

| Aspecto | Hallazgo | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| Portal oficial | SICOES (sicoes.gob.bo) es el sistema oficial de publicación y gestión de contrataciones estatales según las NB-SABS (DS 0181) | [Manual Operaciones SICOES (ASFI)](https://www.asfi.gob.bo/images/ASFI/DOCS/TRANSPARENCIA/Contrataciones_SABS/Manual_Operaciones_SICOES.pdf), [DS 181](https://www.lexivox.org/norms/BO-DS-N181.html) | 2009+ (actualización 2023) | alta |
| ¿Pueden ofertar empresas extranjeras? | **Depende del DBC.** Un DBC de servicios generales del BCB admite "personas jurídicas nacionales o extranjeras", mientras que un DBC de obra restringe a constructoras nacionales. | [DBC BCB servicios](https://www.bcb.gob.bo/webdocs/licitacionesbcb/DBC_121.docx), [DBC obra](https://www.bcb.gob.bo/webdocs/licitacionesbcb/01%20DBC%20OBRA%20DE%20CABLEADO.docx) | 2024-2026 | alta |
| RUPE | Registro Único de Proveedores del Estado. Según prensa, se exige también a internacionales. El umbral de 20.000 Bs viene de una cita de 2019. | [eju.tv](https://eju.tv/?p=2539634) | 2019 / 2024 | baja (verificar el reglamento vigente) |
| Ejemplos de convocatorias TI | El BCB publica ANPE de software, por ejemplo la "suscripción sistema de recursos humanos" (ANPE C N°76/2026) | [BCB convocatoria](https://www.bcb.gob.bo/webdocs/licitacionesbcb/02%20CONVOCATORIA%20ANPE%20C%20N%C2%B076%202026%201C%20SUSCRIP.%20SISTEMA%20DE%20RECURSOS%20HUMANOS.pdf) | 2026 | alta |
| Datos abiertos | Hay un dataset OCDS de AGETIC en datos.gob.bo, **anual y de 2019**, consultado por OCP por última vez en 2022. **No encontré** API ni feed actual de SICOES. | [OCP registry](https://data.open-contracting.org/en/publication/20) | 2022 | alta (sobre lo que existe) |

**Cómo detectar licitaciones de software** (procedimiento sugerido, no probado):
1. Revisar a diario el buscador público de SICOES filtrando por objeto: "software", "sistema", "desarrollo", "plataforma", "licencia", "implementación".
2. Revisar los sitios propios de entidades que publican sus DBC, como bcb.gob.bo/webdocs/licitacionesbcb.
3. Revisar los PAC (Programas Anuales de Contratación) de las entidades para anticipar procesos.

Antes de automatizar la consulta de SICOES, hay que verificar sus términos de uso y robots.txt.

---

## 2. SUDAMÉRICA (por país, más breve)

### 2.1 Perú

| Tema | Hallazgo | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| CPE (SUNAT) | RS 75-2026/SUNAT: todo contribuyente queda designado emisor electrónico desde su inscripción en el RUC. Desde el 1-6-2026 ya no existe la consulta del padrón de obligados. | [gob.pe – padrón](https://www.gob.pe/25603-obligados-a-emitir-comprobantes-de-pago-electronico-consultar-padron-de-obligados-a-emitir-comprobantes-de-pago-electronico), [gob.pe noticia](https://www.gob.pe/institucion/sunat/noticias/1398485-contribuyentes-seran-designados-como-emisores-electronicos-desde-que-se-inscriban-en-el-ruc) | 2026 | alta |
| SIRE | Prórrogas para empresas con ingresos superiores a 2.300 UIT | [El Peruano](https://elperuano.pe/noticia/299237-sunat-extiende-plazo-del-sire-para-empresas-con-ingresos-superiores-a-2300-uit) | 2026 | media |
| Padrón RUC | **Descarga gratuita** del "Padrón reducido del RUC" (RS 304-2024/SUNAT). Incluye RUC, razón social, estado, condición y domicilio fiscal. | [SUNAT orientación](https://orientacion.sunat.gob.pe/padron-reducido-del-ruc-para-descarga) | s/f (base legal 2024) | alta |
| Compras públicas | Ley 32069 vigente desde el 22-04-2025. El OSCE pasó a ser OECE. El reglamento (DS 009-2025-EF) regula la plataforma PLADICOP, que integrará el RNP y el sistema. La transición completa desde SEACE no está verificada. | [El Peruano](https://www.elperuano.pe/noticia/265279-nueva-ley-de-contrataciones-publicas-entra-en-vigencia-el-22-de-abril-de-2025), [CMS](https://cms.law/es/per/publication/publican-el-reglamento-de-la-ley-general-de-contrataciones-publicas), [OECE](https://www.gob.pe/institucion/oece/colecciones/45029-ley-n-32069-ley-general-de-contrataciones-publicas-y-su-reglamento) | 2025-2026 | alta / media |
| Proveedor extranjero | Puede inscribirse en el RNP como "extranjero no domiciliado" mediante trámite en línea con tasa. Si no tiene representante en Perú, la constancia solo sirve para la entidad que pidió la inscripción (Res. 124-2024-OSCE-PRE). | [gob.pe RNP no domiciliado](https://www.gob.pe/22021), [anexo Res. 124-2024](https://cdn.www.gob.pe/uploads/document/file/6873548/5943923-anexo-resolucion-n-124-2024-osce-pre.pdf) | 2024 | alta |
| Datos abiertos | Contrataciones abiertas OCDS: descargas masivas mensuales (Excel/JSON) | [gob.pe – Portal OCDS](https://www.gob.pe/52005-acceder-al-portal-de-contrataciones-abiertas-de-la-compra-publica-ocds), [OCP](https://data.open-contracting.org/en/publication/135) | s/f | alta |
| Gremios | Cámara de Comercio de Lima: dice tener "más de 15.000 asociados" y ofrece directorio de asociados, asesoría en compras públicas y facturación electrónica gratuita para socios. | [lacamara.pe](https://lacamara.pe/ccl-ofrece-servicios-para-crecer-en-el-mercado/?print=pdf) | s/f | media (autodeclarado) |
| Exportadores | Exportemos.pe (PromPerú) tiene un directorio. No encontré una versión actual descargable. | [PromPerú boletín 2015](https://boletines.exportemos.pe/recursos/boletin/Directorio%20Manufacturas%20Diversas%202015.pdf) | 2015 | baja |

**Lectura:** como la facturación electrónica ya es universal en Perú, la oportunidad está en integraciones con ERP, SIRE y OSE, no en "empezar a facturar".

### 2.2 Chile

| Tema | Hallazgo | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| Ley 21.719 de datos personales | Entra en vigor el **1-12-2026**, salvo que se apruebe la postergación al 15-10-2027 (aprobada en el Senado el 28-10-2026 y pendiente en la Cámara). Multas de hasta 20.000 UTM o 4 % de ingresos. | [Garrigues](https://www.garrigues.com/es_ES/noticia/chile-ejecutivo-refuerza-futura-agencia-proteccion-datos-concede-ano-adicional-adaptacion.md), [Diario Constitucional](https://www.diarioconstitucional.cl/2026/06/12/la-ley-21-719-entra-en-vigor-el-1-de-diciembre-y-expone-vacios-en-regulacion-de-pequenas-empresas/), [Usercentrics](https://usercentrics.com/es/knowledge-hub/ley-proteccion-datos-chile/) | 2026-06/10 | media |
| Registro de empresas | El SII publica nóminas de personas jurídicas en TXT, con tramo de ventas, trabajadores, región, rubro y actividad. Es un filtro excelente para empresas medianas y grandes. | [SII nómina](https://www.sii.cl/sobre_el_sii/nominapersonasjuridicas.html), [SII descargas](https://www.sii.cl/destacados/ogp/descargainfo_estadisticas.html) | s/f | alta |
| Compras públicas | La API de Mercado Público tiene endpoints de licitaciones, órdenes de compra, proveedores y organismos, con un ticket que se obtiene mediante Clave Única. En 2026 se licitó un nuevo portal API (869591-10-LP26) que contempla una vía de registro para integradores extranjeros; su adjudicación no está verificada. | [ChileCompra API](https://www.chilecompra.cl/api/), [ChileCompra licitación API](https://www.chilecompra.cl/2026/08/participa-de-la-licitacion-para-el-servicio-de-diseno-y-desarrollo-del-nuevo-portal-api-de-mercado-publico/) | 2026-08 | alta |
| Proveedor extranjero | Puede registrarse en ChileProveedores como persona extranjera. Debe pagar una cuota de habilitación y solo los habilitados pueden ofertar. | [ChileAtiende ficha](https://www.chileatiende.gob.cl/fichas/547/1/pdf) | 2025-07 | media (hay fichas contradictorias) |
| Barrera práctica | La Clave Única es chilena, lo que es un obstáculo para extranjeros sin RUT (inferencia a partir de la licitación API) | idem | 2026 | baja |

### 2.3 Argentina

| Tema | Hallazgo | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| Factura electrónica (ARCA) | RG 5866/2026, vigente desde el 1-7-2026, con implementación escalonada hasta marzo de 2027. Crea la "Liquidación Electrónica Mensual". Bancos obligados desde el 1-10-2026 (leasing y comercio exterior); monotributistas sociales desde el 1-11-2026. | [Perfil](https://www.perfil.com/noticias/economia/factura-electronica-arca-que-cambia-cuando-debe-emitirse-y-cuales-son-los-nuevos-requisitos-a40.phtml), [Misiones Online](https://misionesonline.net/2026/08/19/el-gobierno-implementa-cambios-en-la-factura-electronica-y-fija-nuevas-obligaciones-para-empresas-y-contribuyentes/), [iProfesional](https://www.iprofesional.com/impuestos/458684-arca-cambia-el-calendario-de-facturacion-electronica-quienes-tendran-mas-tiempo) | 2026-07/08 | media (prensa; verificar en el Boletín Oficial) |
| Compras públicas | COMPR.AR (bienes y servicios) y CONTRAT.AR (obras). El ex-SIPRO se integra en una base unificada SICO (Decreto 206/25). Según la ONC 8/2026, la inscripción previa en SIPRO no es exigible para ofertar en COMPR.AR. | [ONC 8/2025](https://www.infoleg.gob.ar/wp-content/uploads/2025/05/COMUNICACION-GENERAL-ONC-8_2025.pdf), [ONC 8/2026](https://www.infoleg.gob.ar/wp-content/uploads/2026/06/COMUNICACION-GENERAL-ONC-8_2026.pdf) | 2025-2026 | alta |
| Proveedor extranjero / OCDS | No verificado en esta ronda | — | — | — |

### 2.4 Brasil

| Tema | Hallazgo | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| Reforma tributaria (IBS/CBS) | Desde 2026 la NF-e y la NFC-e deben llevar los grupos IBS/CBS y cClassTrib (NT 2025.002). Varias fuentes sitúan la rechazo automático por SEFAZ desde el 3-8-2026, pero las fechas difieren entre fuentes. Obliga a actualizar ERP y emisores de NF-e. | [SEFAZ-ES nota](https://sefaz.es.gov.br/Media/Sefaz/Links/Nota%20IBS%20CBS%20Sefaz.pdf), [contadores.cnt.br](https://contadores.cnt.br/projetos/46/noticias/tecnicas/2026/07/22/nf-e-passa-a-exigir-ibs-e-cbs-para-as-empresas-a-partir-de-3-de-agosto.html), [Edicom](https://edicomgroup.com/br/blog/reforma-tributaria-brasil) | 2026-04/07 | media |
| Registro de empresas | **Dados Abertos CNPJ** (Receita Federal): CSV completo de Empresas, Estabelecimentos y Sócios. Actualización mensual o trimestral según la fuente; licencia no verificada. | [Receita Federal – dados](https://www.gov.br/receitafederal/dados?b_start%3Aint=30) | 2025-08 | alta (existencia) / baja (frecuencia) |
| Compras públicas | La **API de consultas del PNCP** es pública y no requiere login (Swagger en pncp.gov.br/api/consulta). Además existe la API de Dados Abertos de Compras.gov.br. | [Manual API PNCP](https://www.gov.br/pncp/pt-br/acesso-a-informacao/manuais/ManualPNCPAPIConsultasVerso1.0.pdf), [FAQ PNCP](https://www.gov.br/pncp/pt-br/pncp/perguntas-e-respostas), [Manual API Compras](https://www.gov.br/compras/pt-br/acesso-a-informacao/manuais/manual-dados-abertos/manual-api-compras.pdf) | s/f | alta |
| Proveedor extranjero | Existe un panel SICAF de empresas extranjeras acreditadas, lo que indica que pueden registrarse. Los requisitos concretos no están verificados. | [Compras.gov.br – Fornecedores Nacionais e Internacionais](https://www.gov.br/compras/pt-br/cidadao/Fornecedores%20Nacionais%20e%20Internacionais) | s/f | media |
| Idioma y mercado | Se requieren portugués y presencia o facturación local para la mayoría de los clientes privados (inferencia) | — | — | baja |

### 2.5 Paraguay

| Tema | Hallazgo | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| SIFEN (e-Kuatia) | RG DNIT 52/2026 fija 6 grupos de obligados: 1-6-2026, 1-9-2026, 1-12-2026, 2-3-2027, 1-6-2027 y 1-9-2027. Permite una prórroga única de 3 meses con carta y cronograma **firmados también por el desarrollador informático**. | [impuestospy.com](https://impuestospy.com/impuestos/resolucion-general-dnit-n-52-2026/) | 2026-05-05 | media (verificar en dnit.gov.py) |
| Proveedores del Estado | Adhesión obligatoria al SIFEN desde el 2-1-2026 | [DNIT](https://www.dnit.gov.py/web/portal-institucional/w/dnit-establece-obligatoriedad-de-adhesi%C3%B3n-al-sifen-para-proveedores-del-estado) | 2025-2026 | alta |
| Adopción | Más de 50.000 facturadores electrónicos | [DNIT](https://www.dnit.gov.py/web/portal-institucional/w/paraguay-supera-los-50.000-facturadores-electr%C3%B3nicos-y-avanza-en-la-digitalizaci%C3%B3n-tributaria) | 2026-09-11 | alta |
| Digitalización industrial | Encuesta BID-UIP a más de 150 empresas: "sólo 1 de cada 10" realiza acciones concretas de transformación digital | [BID blog](https://blogs.iadb.org/innovacion/es/la-travesia-4-0-de-la-industria-paraguaya) | s/f | media (fecha no confirmada) |
| Compras públicas | DNCP con **API OCDS v3** (contrataciones.gov.py/datos/api/v3/doc). Un informe de 2025 la sitúa como la única de ALC con 100 % de disponibilidad de datos abiertos. | [OCP registry](https://data.open-contracting.org/en/publication/63), [La Nación PY](https://www.lanacion.com.py/negocios/2025/08/29/en-america-latina-paraguay-es-el-pais-con-mayor-disponibilidad-de-datos-abiertos-en-compras-publicas/) | 2025-2026 | alta |
| Proveedor extranjero | No verificado | — | — | — |

**Lectura:** Paraguay es un mercado vecino con un calendario SIFEN activo hasta septiembre de 2027 y con datos de compras de primera calidad. Es un buen candidato como segundo mercado.

### 2.6 Uruguay

| Tema | Hallazgo | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| Compras públicas | ARCE publica OCDS (API y descargas históricas). Los datasets de RUPE (proveedores) son abiertos por año (2022–2026) e incluyen el país del proveedor. | [OCP ARCE API](https://data.open-contracting.org/en/publication/43), [ARCE datos abiertos](https://www.gub.uy/agencia-reguladora-compras-estatales/datos-y-estadisticas/datos-abiertos) | 2026 | alta |
| Proveedor extranjero | Existe una guía RUPE para empresas extranjeras (actualizada el 26-02-2026). Hay supuestos de no domiciliados según el art. 33 del TOCAF. | [Guía RUPE extranjeras](https://www.gub.uy/agencia-reguladora-compras-estatales/sites/agencia-reguladora-compras-estatales/files/2026-03/81.%20RUPE%20Guia%20para%20proveedores_Empresas_extranjeras.pdf), [ARCE proveedor extranjero](https://www.gub.uy/agencia-reguladora-compras-estatales/politicas-y-gestion/proveedor-extranjero) | 2026-02 | alta |
| Sector TI | Uruguay es un fuerte exportador de software (el 76 % de las empresas TIC vende al exterior). Es más competidor que cliente. | [Uruguay XXI TIC 2026](https://www.uruguayxxi.gub.uy/uploads/informacion/260827-9b44/Informe%20Final%20TICs%202026.pdf) | 2026 | alta |
| e-Factura (CFE) | No verificado en esta ronda | — | — | — |

### 2.7 Colombia

| Tema | Hallazgo | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| Facturación DIAN | El marco está consolidado en la Resolución Única DIAN 000227 (23-09-2025). Incluye POS electrónico (Res. 165/2023), nómina electrónica, documento soporte y RADIAN (factura como título valor). | [Siempre al Día](https://siemprealdia.co/colombia/impuestos/sistema-de-facturacion-electronica-en-colombia/), [Sovos](https://sovos.com/es/blog/iva/la-resolucion-000165-dian-revoluciona-la-facturacion-electronica/) | 2025-2026 | media |
| Registro de empresas | El RUES (Confecámaras) permite consulta básica gratuita. No encontré una descarga masiva oficial gratuita. | [actualicese](https://actualicese.com/como-consultar-virtual-y-gratuitamente-los-datos-basicos-de-los-inscritos-en-camaras-de-comercio/), [CCB](https://www.ccb.org.co/es/tramites-y-consultas/sobre-registros/registro-unico-empresarial-y-social) | s/f | media |
| Compras públicas | Los datos de SECOP I, SECOP II y TVEC están en datos.gov.co (Socrata), con actualización diaria y API sin clave (token opcional). Incluye el dataset "Proponentes por Proceso SECOP II". | [Manual datos abiertos CCE](https://colombiacompra.gov.co/wp-content/uploads/2024/09/manual_de_datos_abiertos_actualizado.pdf) | 2024-09 | alta |
| Proveedor extranjero | Colombia Compra Eficiente publica una guía específica para proveedores extranjeros en SECOP II | [Guía CCE](https://colombiacompra.gov.co/wp-content/uploads/2024/08/cce_guia_proveedores_extranjeros.pdf) | 2024-08 | alta |

### 2.8 Ecuador

| Tema | Hallazgo | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| Facturación SRI | La **transmisión inmediata** de comprobantes es obligatoria desde el 1-1-2026 | [Primicias](https://www.primicias.ec/economia/transmision-facturas-electronicas-sri-obligatoria-enero2026-112780/), [Expreso](https://www.expreso.ec/actualidad/economia/factura-electronica-2026-el-cambio-obligatorio-del-sri-que-rige-desde-enero-269991.html) | 2025-2026 | media-alta |
| Registro de proveedores de software de facturación | La Res. NAC-DGERCGC26-00000027 crea un registro obligatorio de proveedores de sistemas de facturación electrónica. Los comprobantes deben incluir el RUC del proveedor del sistema. El plazo de inscripción se reportó hasta el 4-11-2026. **Un proveedor extranjero sin RUC ecuatoriano podría quedar excluido** (inferencia). | [Moore Ecuador](https://ec.moore-global.com/wp-content/uploads/sites/12/2026/09/Conectados-Moore-No.-168-SRI-crea-el-Registro-de-Proveedores-de-Sistemas-Informaticos-y-Servicios-de-Facturacion-Electronica.pdf), [Primicias](https://www.primicias.ec/economia/facturacion-electronica-sri-proveedores-plazo-catastro-listado-136322/), [El Mercurio](https://elmercurio.com.ec/nacional/2026/07/28/sri-registro-ruc-proveedores-facturacion-electronica-ecuador/) | 2026-07/09 | media |
| Compras públicas | SERCOP permite el registro y habilitación en línea en el RUP de personas naturales y jurídicas extranjeras no domiciliadas | [gob.ec trámite](https://www.gob.ec/sercop/tramites/registro-habilitacion-personas-naturales-juridicas-extranjeras-sistema-oficial-conttratacion-publica-ecuador) | s/f | alta |
| OCDS / API SERCOP | No verificado | — | — | — |

### 2.9 Venezuela

No investigué Venezuela en profundidad. El BID tiene un capítulo "Chequeo Digital" sobre el país en su informe andino ([BID](https://publications.iadb.org/publications/spanish/document/Transicion-productiva-y-digitalizacion-empresarial-en-la-region-andina.pdf)), pero no extraje cifras. Antes de prospectar habría que revisar el riesgo de sanciones (OFAC/UE) y de pagos. **Datos que faltan.**

### 2.10 Panorama regional (América Latina)

| Dato | Valor | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| ILIA 2025: líderes | Chile 70,56, Brasil 67,39, Uruguay 62,32 ("pioneros") | [CEPAL ILIA 2025](https://www.cepal.org/es/publicaciones/82514-indice-latinoamericano-inteligencia-artificial-ilia-2025), [Revista Mercado](https://revistamercado.do/technology/artificial-intelligence/los-paises-que-lideran-la-revolucion-de-la-ia-en-latinoamerica/) | 2025 | media |
| Mipymes sin presencia en internet | La CEPAL dice ">70 %" (jun-2025). Otra nota de la CEPAL (oct-2025) cita "96 % de pymes sin presencia web", cifra que no pude verificar en el texto original por un error 403. | [CEPAL nota](https://www.cepal.org/es/notas/cepal-advierte-que-la-transformacion-digital-debe-enmarcarse-estrategia-integral-desarrollo) | 2025 | baja (no leída directamente; las dos cifras se contradicen) |
| Estudio BID: pymes y digitalización | Publicación de referencia | [BID](https://publications.iadb.org/publications/spanish/document/Las-pymes-frente-al-reto-de-la-digitalizacion-El-esfuerzo-de-America-Latina-por-acelerar-la-digitalizacion-de-sus-empresas-pequenas-y-medianas.pdf) | s/f | alta (existencia) |

---

## 3. MÉXICO Y CENTROAMÉRICA (breve)

| País | Tema | Hallazgo | Fuente | Fecha | Confianza |
|---|---|---|---|---|---|
| México | CFDI | El CFDI 4.0 sigue vigente; el "CFDI 5.0" no es oficial. Hay nuevos complementos y validaciones en la RMF 2026 (Anexo 29), el complemento de hidrocarburos (abril de 2026) y nuevas versiones de Carta Porte (3.0/3.1, versión por confirmar). | [SAT Anexo 29 RMF2026](https://www.sat.gob.mx/minisitio/NormatividadRMFyRGCE/documentos2026/rmf/anexos/Anexo_29_RMF2026-09012026.pdf), [Sovos](https://sovos.com/mx/blog/iva/primera-modificacion-rmf-2026-principales-cambios-cfdi-empresas/), [The Logistics World](https://thelogisticsworld.com/actualidad-logistica/sat-lanza-version-3-0-del-complemento-carta-porte) | 2026 | media |
| México | Compras públicas | **Compras MX** sustituye a CompraNet desde abril de 2025. Un acuerdo de 2026 la hace medio único federal. Los datos se publican en "Data Buen Gobierno" (julio de 2026). No encontré documentación de API ni reglas para extranjeros. | [Crónica](https://www.cronica.com.mx/nacional/2025/04/19/compras-mx-sustituye-a-compranet), [Excélsior](https://www.excelsior.com.mx/nacional/habilitan-seccion-contrataciones-publicas-plataforma-data-buen-gobierno), [Tiempo](https://tiempo.com.mx/tecnologia/tienda-digital-lineamientos-compras-mx-unico-medio-de-contrataciones-2026/) | 2025-2026 | media |
| Panamá | e-factura | La Res. DGI 201-6299 entró en vigor el 1-1-2026. Las personas jurídicas con ingresos superiores a B/. 36.000 o más de 100 facturas al mes deben usar un PAC. Se prepara un nuevo calendario. | [Edicom](https://edicomgroup.com/es/blog/estado-factura-electronica-panama), [DPL News](https://dplnews.com/?p=204966) | 2025-2026 | media-baja |
| El Salvador | DTE | Actualización al formato 2.0 prevista para diciembre de 2026 | [Edicom (FR)](https://edicomgroup.com/fr/blog/comment-fonctionne-la-facture-electronique-au-salvador) | 2026 | baja |
| Guatemala | FEL | Se anuncia una "nueva arquitectura" (FEL Summit 2026), sin fechas verificadas | [News in America](https://newsinamerica.com/pdcc/noticias/economia/2026/fel-summit-2026-reunira-en-guatemala-a-mas-de-300-lideres-regionales-para-analizar-el-futuro-de-la-transformacion-fiscal-digital/) | 2026 | baja |
| Costa Rica, Honduras, Nicaragua, R. Dominicana | — | No investigado | — | — | — |

---

## 4. ESPAÑA Y UNIÓN EUROPEA

### 4.1 Brecha digital y disparadores

| Dato | Valor | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| Empresas españolas (≥10 empleados) que usan IA | 21,1 % (1T-2025) | [INE nota ETICCE 2024-25](https://www.ine.es/dyngs/Prensa/ETICCE20241T2025.htm) | 2025-10-22 | alta |
| Empresas españolas con cloud de pago | 44,3 % (1T-2025) | mismo | 2025-10-22 | alta |
| Empresas españolas que venden por comercio electrónico | 29,0 % en 2025 (ventas por 419.706 M€) | [INE ETICCE 2025-26](https://ine.es/dyngs/Prensa/ETICCE20251T2026.pdf) | 2026 | alta (vista vía buscador) |
| Pymes de la UE con intensidad digital básica | 71 % en 2025 (grandes empresas: 96 %; objetivo 2030: 90 %) | [Eurostat Digitalisation 2026](https://ec.europa.eu/eurostat/web/interactive-publications/digitalisation-2026) | 2026 | alta |
| Pymes de la UE con intensidad digital básica (dato 2024) | 73 % | [State of the Digital Decade 2025](https://digital-strategy.ec.europa.eu/en/library/state-digital-decade-2025-report) | 2025-06 | alta |
| Verifactu (España) | Aplazado otra vez. La mayoría de fuentes indica **octubre de 2028**; alguna dice octubre de 2027. Hay que confirmarlo en el BOE. | [CMS](https://cms.law/en/esp/publication/factura-electronica-b2b-arranca-la-cuenta-atras-y-veri-factu-se-aplaza-a-2028), [B2Brouter](https://www.b2brouter.net/es/verifactu-octubre-2028/), [Diario de León](https://www.diariodeleon.es/economia/261006/2099460/hacienda-retrasa-verifactu-octubre-2027-hacerlo-coincidir-factura-electronica_amp.html) | 2026 | media (fechas en conflicto) |
| Factura electrónica B2B (Ley Crea y Crece) | Avanza. La Orden HAC/1028/2026 "inicia la cuenta atrás", según CMS. | [CMS](https://cms.law/en/esp/publication/factura-electronica-b2b-arranca-la-cuenta-atras-y-veri-factu-se-aplaza-a-2028) | 2026 | media |

### 4.2 Registros y directorios

| Recurso | Datos | Acceso | Fuente | Fecha | Confianza |
|---|---|---|---|---|---|
| BORME (BOE) | Actos inscritos en el Registro Mercantil: constituciones, nombramientos, etc. | **API REST** de sumario diario en JSON/XML (`/datosabiertos/api/borme/sumario/{AAAAMMDD}`), sujeta a la licencia de reutilización del BOE | [BOE API BORME (PDF)](https://www.boe.es/datosabiertos/documentos/APIsumarioBORME.pdf), [FAQ BORME](https://boe.es/datosabiertos/faq/borme.php) | s/f | alta |
| Registro Mercantil, notas simples | De pago, por empresa | — | No verificado en esta ronda | — | — |
| BRIS / e-Justice (UE) | Interconexión de registros mercantiles | No verificado | — | — | — |
| OpenCorporates | Agregador | No verificado (términos y precios) | — | — | — |

### 4.3 Compras públicas

| Portal | Datos y feeds | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| **PLACSP** (Plataforma de Contratación del Sector Público) | Feeds ATOM con sindicación: ZIP mensuales y anuales desde 2012, actualización diaria, 500 entradas por página con enlace "next". Hay feeds separados para contratos menores, agregadas y consultas preliminares. **datos.gob.es reportó incidencias en 2026** (licitaciones faltantes y enlaces ZIP rotos). | [Hacienda – datos abiertos](https://www.hacienda.gob.es/es-ES/GobiernoAbierto/Datos%20Abiertos/Paginas/LicitacionesContratante.aspx), [datos.gob.es](https://datos.gob.es/es/catalogo/e05250001-licitaciones-publicadas-en-los-perfiles-del-contratante-ubicados-en-la-plataforma-de-contratacion-del-sector-publico-excluyendo-los-contratos-menores), [Especificación sindicación v1.3](https://www.hacienda.gob.es/Documentacion/Publico/D.G.%20PATRIMONIO/Plataforma_Contratacion/especificacion-sindicacion-1-3.pdf) | 2020 (espec.) / 2026 (incidencias) | alta |
| **TED** (UE) | La API de búsqueda es **anónima** (`https://api.ted.europa.eu/v3/notices/search`), con consultas "expert", formatos eForms y antiguo, y una política de uso justo. Filtrar por CPV 72000000 (servicios TI) es lo lógico, pero la sintaxis no está verificada. | [TED API docs](https://docs.ted.europa.eu/api/latest/index.html), [TED Developers' corner](https://ted.europa.eu/en/simap/developers-corner-for-reusers) | 2025-2026 | alta |
| Participación de empresas de terceros países | No verificado. Bolivia no es parte del Acuerdo sobre Contratación Pública (GPA) de la OMC según mi conocimiento, **pero no lo verifiqué**. Muchas licitaciones exigen solvencia, garantías y firma electrónica cualificada. | — | — | no verificado |

### 4.4 Kit Digital y canales de partners en España

| Tema | Hallazgo | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| Plazo de justificación | Ampliado al **30-06-2026** | [BOE-A-2025-19423](https://boe.es/boe/dias/2025/10/01/pdfs/BOE-A-2025-19423.pdf), [INAP](https://laadministracionaldia.inap.es/noticia.asp?id=1518856) | 2025-10 | alta |
| Orden TDF/39/2026 | Publicada en el BOE el 28-01-2026. Rige "hasta el agotamiento total de los fondos" y obliga a Red.es a reinvertir remanentes incluso después de 2026. **No abre plazo de solicitudes**: las nuevas convocatorias quedan "cuando proceda". | [Law&Trends](https://www.lawandtrends.com/noticias/derecho-de-las-tics/la-orden-tdf-39-2026-abre-la-puerta-a-nuevas-ayudas-del-kit-digital-1.html) | 2026-01-28 (actualizado 2026-08-28) | media |
| Requisitos de agente digitalizador | Domicilio fiscal y centro de prestación en la UE, y facturación acumulada de al menos 100.000 € en los dos años anteriores. Este umbral fue aclarado en el BOE-A-2024-9523. | [Guía MAPA](https://www.mapa.gob.es/va/prensa/minaecoydigayudaskit_digitalguia_agentesdigitalizadores_tcm39-585837.pdf), [Legálitas](https://www.legalitas.com/actualidad/que-es-agente-digitalizador), [BOE-A-2024-9523](https://www.boe.es/boe/dias/2024/05/11/pdfs/BOE-A-2024-9523.pdf) | 2022-2024 | media-alta |
| **Conclusión para Astra Nexus** | Sin una sociedad o establecimiento en la UE no puede ser agente digitalizador. La vía práctica es **subcontratar o hacer white-label para agentes digitalizadores españoles** que aún ejecuten proyectos. Su volumen después de junio de 2026 es incierto. | inferencia | — | baja |
| Kit Espacios de Datos | Es otro programa de Red.es, con solicitudes hasta el 31 de marzo (año por confirmar en la fuente) | [La Moncloa](https://www.lamoncloa.gob.es/serviciosdeprensa/notasprensa/transformacion-digital-y-funcion-publica/paginas/2026/solicitar-ayuda-kit-espacios-datos.aspx) | 2026 | media |
| ICEX | Apoya la internacionalización de empresas **españolas**. Una empresa extranjera no es beneficiaria; Invest in Spain (ICEX) sí asesora a quien se implanta en España. **No verificado en esta ronda.** | — | — | no verificado |
| Cámaras de Comercio (España) | No investigado | — | — | — |

### 4.5 Programas UE y UE-ALC (para una empresa latinoamericana)

| Programa | Hallazgo | Fuente | Fecha | Confianza |
|---|---|---|---|---|
| EU-LAC Digital Accelerator (Global Gateway) | La 6.ª convocatoria estuvo abierta del 21-09 al **30-11-2026 (hoy cierra)**, con prioridad para IA. Se postula en alianzas corporación + startup y las startups reciben hasta 10.500 € para una prueba de concepto. | [EEAS Chile](https://www.eeas.europa.eu/delegations/chile/sexta-convocatoria-del-eu-lac-digital-accelerator_es), [Ecosistema Startup](https://ecosistemastartup.com/eu-lac-digital-accelerator-abre-su-sexta-convocatoria-con-foco-en-ia/) | 2026-09 | alta |
| Alianza Digital UE-ALC | Presupuesto Team Europe de 214,5 M€ | [EEAS PDF ene-2026](https://www.eeas.europa.eu/sites/default/files/2026/documents/EULACDigital%20Alliance_Jan%202026_FINAL_EN_0.pdf) | 2026-01 | alta |
| AL-INVEST Verde → AL-INVEST Next | AL-INVEST Verde tiene un presupuesto de 40 M€ y termina el 31-12-2026; le sucede AL-INVEST Next. No encontré convocatorias abiertas para empresas. | [capacity4dev Verde](https://capacity4dev.europa.eu/projects/al-invest-verde-0_en), [capacity4dev Next](https://capacity4dev.europa.eu/projects/al-invest-next_en) | 2026 | media |

---

## 5. MULTILATERALES (licitaciones)

| Organismo | Elegibilidad / registro | Datos y feeds | Fuente | Fecha | Confianza |
|---|---|---|---|---|---|
| **BID (IDB)**, proyectos | Pueden participar firmas de los **48 países miembros**, Bolivia incluida, salvo que el pliego diga otra cosa. No pueden participar las sancionadas. | Avisos en projectprocurement.iadb.org y UNDB | [IDB FAQ](https://www.iadb.org/en/how-we-can-work-together/procurement/procurement-projects/frequently-asked-questions), [IDB Project Procurement FAQ](https://projectprocurement.iadb.org/en/faq) | s/f | alta |
| BID, compras corporativas | Formulario de registro de proveedores | — | [IDB registro proveedores](https://www.iadb.org/es/como-trabajar-juntos/adquisiciones/adquisiciones-corporativas/formulario-de-registro-de-proveedores) | s/f | alta (existencia) |
| **Banco Mundial** | — | Dataset "Procurement Notice" bajo licencia CC-BY 4.0, con endpoint `search.worldbank.org/api/procnotices` (o v2), sin clave según terceros | [WB Data Catalog](https://datacatalog.worldbank.org/search/dataset/0037776/procurement-notice), [Finances One](https://financesone.worldbank.org/procurement-notice/DS00979) | 2026-01-24 (metadata) | alta (dataset) / media (endpoint v2) |
| **UNGM** (ONU) | Abierto a cualquier empresa constituida. El nivel Basic es obligatorio para la Secretaría; el nivel 1 exige al menos 3 años de existencia. No verifiqué si es gratuito. | Avisos en ungm.org; el servicio de alertas puede ser de pago (no verificado) | [UNGM help](https://help.ungm.org/hc/en-us/articles/360012808340-What-are-the-requirements-for-registration-on-UNGM) | s/f | alta |
| **CAF** | Tiene un "Registro de proveedores CAF". Ha licitado internacionalmente servicios TI: S/4HANA, CRM bancario, core bancario, salas multimedia. | Avisos públicos en caf.com | [CAF CRM bancario](https://www.caf.com/media/2678877/aviso_publico-seleccion-de-proveedores-para-implementacion-del-crm-bancario-010720.pdf), [CAF S/4HANA](https://www.caf.com/media/3463/aviso-publico-de-consultoria-sap-s4hana.pdf), [Lineamientos](https://www.caf.com/media/3381465/lineamientos-de-adquisiciones-bienes-servicios-obras.pdf) | 2020-2025 | media (procedimiento de registro actual no verificado) |

---

## 6. MARKETPLACES DE FREELANCE Y PROYECTOS

**Aviso sobre las comisiones:** las páginas oficiales de Upwork, Workana y Malt devolvieron 403 a la lectura automática. Las cifras vienen de snippets de sus centros de ayuda o de terceros, así que hay que verificarlas manualmente antes de usarlas.

| Plataforma | Comisión al proveedor (vigente) | API / RSS oficial para buscar trabajos | Restricciones de ToS | Fuentes | Fecha | Confianza |
|---|---|---|---|---|---|---|
| **Upwork** | Variable del **0–15 %** por contrato desde el 1-5-2025, fijada al enviar la propuesta. Connects a 0,15 USD cada uno. Precio de Freelancer Plus no confirmado (14,99 o 19,99 USD). | El API es solo para "select commercial partners with prior written permission". Hay un nuevo API/MCP cuyos términos prohíben "enumerate or continuously monitor" el contenido. | Prohíbe **scraping de datos públicos o privados y herramientas de job-alert que scrapeen o ejecuten búsquedas, incluso con API key**. Puede suspender el acceso al API. | [Upwork – bots/automation](https://support.upwork.com/hc/en-us/articles/43342677368467-Use-bots-and-other-automation-properly), [Upwork – Commercial API use](https://support.upwork.com/hc/en-us/articles/17995890765459--Commercial-API-use), [ElevatePay](https://www.elevatepay.co/blog/upwork-freelancer-service-fee), [UpHunt](https://uphunt.io/blog/upwork-job-scraper-2026) | 2025-2026 | media (comisión) / media-alta (prohibición de scraping) |
| **Workana** | Por cliente: **20 %** hasta USD 300 facturados, **10 %** entre 300 y 3.000, **5 %** por encima. Planes opcionales de 4,90, 16,90 y 24,90 USD/mes (nombres de plan inconsistentes entre fuentes). | No encontré API pública | No verificado | [Workana Help (snippet)](https://help.workana.com/hc/es/articles/360040846094--Cu%C3%A1nto-cuesta-usar-Workana), [Hackceleration](https://hackceleration.com/es/labs/cambiar/upwork) | 2026 | media |
| **Freelancer.com** | 10 % o 5 USD (lo que sea mayor), según terceros | Existe un API (OAuth2) con endpoints de projects y bids. **No verifiqué** sus términos para búsqueda automatizada. | No verificado | [Freelancer vs Fiverr (freelancer.com)](https://www.freelancer.com/articles/freelancer-vs-fiverr), [rollout.com](https://rollout.com/integration-guides/freelancer/api-essentials) | 2026 | baja-media |
| **Fiverr** | **20 %** fijo, incluidas propinas | No (modelo de "gigs") | Prohíbe el negocio fuera de la plataforma y compartir contactos con ese fin. El ToS (vía ConductAtlas, 5-5-2026) prohíbe "automatedly crawl or query… including screen and database scraping". | [Fiverr – Off-platform policy](https://help.fiverr.com/hc/en-us/articles/38728907371665-Community-Standards-Off-platform-policy), [ConductAtlas](https://conductatlas.com/platform/fiverr/fiverr-terms-of-service/off-platform-transaction-prohibition/) | 2026-05 | alta (fuera de plataforma) / media (scraping) |
| **Malt** (Europa) | Al freelancer: **10 %** en la primera misión, **5 %** tras 6 meses con el mismo cliente, **2 %** si el freelancer trae al cliente. Al cliente: Starter 10–15 %, Advanced 15 %, Enterprise a medida (varía por país). | No verificado | No verificado | [Malt Help – Fees](https://help.malt.com/hc/en-150/articles/29539691425938-Fees-at-Malt), [Malt – offers](https://help.malt.com/hc/en-150/articles/29567589850002-What-are-Malt-service-fees-and-offers) | s/f | media (hay snippets contradictorios) |
| **Toptal** | Red de talento individual, no marketplace abierto. **No encontré** programa para agencias. | No | No verificado | [Toptal – how](https://www.toptal.com/how) | s/f | baja |
| **GetOnBoard** (empleo tech LATAM) | Cobra a las empresas por publicar (por aviso o suscripción). Es un portal de empleo, no de proyectos. | No verificado | No verificado | [GetOnBoard help](https://www.getonbrd.com/help/debo-pagar-para-publicar-empleos-en-get-on-board) | s/f | media |
| **99Freelas** (Brasil) | 5–20 % según plan, con mínimo de R$10 (las fuentes discrepan sobre quién lo paga). Planes de R$54,90 a R$89,90/mes. | No verificado | No verificado | [eCarts](https://ecarts.com.br/tecnologia/99freelas-em-2026-quanto-paga-taxas-e-como-ganhar-dinheiro/) | 2026 | baja |
| **Soyfreelancer** | ~20 % (las fuentes discrepan sobre si se carga al cliente) y plan de 7,99 USD/mes | No verificado | No verificado | búsqueda agregada (blogs) | 2026 | baja |

**Conclusión operativa para el sistema de leads:** no conviene automatizar scraping ni alertas sobre Upwork ni Fiverr, porque está prohibido. Las alternativas válidas son:
- Usar las notificaciones nativas por email de cada plataforma.
- Usar un API oficial solo con permiso escrito (Upwork).
- En Freelancer.com, revisar primero los términos de su API antes de cualquier integración.

---

## 7. CANALES DE PARTNERS (resumen)

| Canal | Qué aporta | Estado / fuente | Confianza |
|---|---|---|---|
| CAINCO (Bolivia) | Rueda de Negocios Internacional y red empresarial cruceña. Tarifas y beneficios no publicados en lo que encontré. | [ConnectAmericas](https://connectamericas.com/es/node/55680) | media |
| Cámara de Comercio de Lima | Directorio de asociados, eventos y asesoría en compras públicas (autodeclarado) | [lacamara.pe](https://lacamara.pe/ccl-ofrece-servicios-para-crecer-en-el-mercado/?print=pdf) | media |
| Agentes digitalizadores españoles (Kit Digital) | Subcontratación o white-label. El volumen después del 30-06-2026 es incierto. | [BOE-A-2025-19423](https://boe.es/boe/dias/2025/10/01/pdfs/BOE-A-2025-19423.pdf), [Law&Trends](https://www.lawandtrends.com/noticias/derecho-de-las-tics/la-orden-tdf-39-2026-abre-la-puerta-a-nuevas-ayudas-del-kit-digital-1.html) | media |
| Integradores de facturación (Bolivia, Paraguay, Ecuador) | Las resoluciones crean dependencia de "desarrolladores" o proveedores registrados. En Paraguay, la prórroga exige firma del desarrollador; en Ecuador hay un registro SRI de proveedores. | ver §2.5 y §2.8 | media |
| Contadores y estudios tributarios | Son quienes detectan primero la necesidad de adaptar sistemas a las RND (inferencia) | — | baja |
| EU-LAC Digital Accelerator | Alianzas corporación + startup con foco en IA (convocatoria 6 cerrada hoy). Conviene vigilar la 7.ª. | [EEAS](https://www.eeas.europa.eu/delegations/chile/sexta-convocatoria-del-eu-lac-digital-accelerator_es) | alta |
| Agencias de marketing y consultoras | No investigado (no hay fuentes) | — | — |

---

## 8. Pendientes y huecos (no inventar)

- **Bolivia:**
  - Reglamento RUPE vigente y requisitos para empresas extranjeras.
  - Existencia de un API o datos abiertos actuales de SICOES.
  - Directorios descargables de CAINCO, CNI, CNC y CANEB.
  - Fechas de Expocruz 2026 o 2027.
  - Estado del DS reglamentario de la Ley 1733 a fecha de hoy.
- **Uruguay:** e-Factura/CFE.
- **Argentina:** datos abiertos y reglas para extranjeros en COMPR.AR.
- **Ecuador:** OCDS de SERCOP.
- **Venezuela:** no investigado.
- **Centroamérica:** calendarios oficiales de Guatemala y Costa Rica.
- **España:** fecha definitiva de Verifactu (BOE), ICEX y Cámaras, participación de empresas de terceros países en PLACSP/TED, y si Bolivia está o no en el GPA de la OMC.
- **Marketplaces:** confirmar manualmente las comisiones vigentes en Upwork, Workana y Malt (403 a la lectura automática), y revisar los términos del API de Freelancer.com.
- **Estadísticas:** cifras de adopción de ERP/CRM por país en LATAM (Chequeo Digital BID), y verificar la cifra CEPAL "96 % de pymes sin presencia web" frente a ">70 %".
