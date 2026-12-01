# Manual de uso de LeadScope

> Versión del manual: 2026-12-01 · Corresponde a LeadScope 2.0, fases 0–3 (commit `a92a89a`).
> Los nombres de menús y botones son los de la interfaz en español.

LeadScope encuentra empresas, analiza su presencia digital, calcula qué tan atractivas son como clientes y acompaña
todo el proceso comercial: desde la búsqueda hasta el email aprobado y el seguimiento en el pipeline de ventas.
Nada se envía sin aprobación humana y sin pasar los controles de cumplimiento.

---

## Índice

1. [Conceptos clave](#1-conceptos-clave)
2. [Flujo de trabajo recomendado](#2-flujo-de-trabajo-recomendado)
3. [Acceso, roles y navegación](#3-acceso-roles-y-navegación)
4. [Panel](#4-panel)
5. [Búsquedas de empresas (Discovery)](#5-búsquedas-de-empresas-discovery)
6. [Sectores](#6-sectores)
7. [Leads: listado y filtros](#7-leads-listado-y-filtros)
8. [Ficha de la empresa](#8-ficha-de-la-empresa)
9. [Análisis web, seguridad y técnico](#9-análisis-web-seguridad-y-técnico)
10. [Inteligencia de la empresa](#10-inteligencia-de-la-empresa)
11. [Personas y contactos](#11-personas-y-contactos)
12. [Puntuaciones: Lead Score y oportunidades](#12-puntuaciones-lead-score-y-oportunidades)
13. [Servicios y señales](#13-servicios-y-señales)
14. [Pipeline de ventas (CRM)](#14-pipeline-de-ventas-crm)
15. [Emails: redacción, revisión y envío](#15-emails-redacción-revisión-y-envío)
16. [Cumplimiento](#16-cumplimiento)
17. [Informes PDF](#17-informes-pdf)
18. [Procesos en segundo plano y actividad](#18-procesos-en-segundo-plano-y-actividad)
19. [Configuración](#19-configuración)
20. [Integraciones, costes y presupuestos](#20-integraciones-costes-y-presupuestos)
21. [Usuarios y errores del sistema](#21-usuarios-y-errores-del-sistema)
22. [Tareas de administración (consola)](#22-tareas-de-administración-consola)
23. [Preguntas frecuentes](#23-preguntas-frecuentes)
24. [Glosario](#24-glosario)

---

## 1. Conceptos clave

**Nunca se inventan datos.** Si un dato no se conoce, se muestra como ausente. Un dato ausente no cuenta como cero
en ninguna puntuación: reduce la *cobertura* y la *confianza*.

**Hecho, inferencia o desconocido.** Cada dato de una empresa tiene un tipo:

| Tipo | Significado | Ejemplo |
|---|---|---|
| Hecho | Respaldado por una fuente verificable (web, evaluación, Google Places, registro, proveedor, persona del equipo) | "Usa WordPress" detectado en su web |
| Inferencia | Deducido de señales débiles o propuesto por la IA | "Probablemente tenga 50–200 empleados" |
| Buscado y no encontrado | Se buscó y no apareció; nadie puede rellenarlo inventando | "Sin ID fiscal en la web" |

La IA solo puede proponer **inferencias**. Sus sugerencias nunca cambian el Lead Score ni los campos principales
de la empresa.

**Puntuar no es autorizar.** Una puntuación alta indica prioridad comercial, no permiso para contactar. El permiso
lo decide Cumplimiento (sección 16).

**Lo largo se hace en segundo plano.** Búsquedas, análisis, IA, informes y envíos van a colas. Puedes seguir
trabajando; la pantalla se actualiza sola al terminar.

## 2. Flujo de trabajo recomendado

```mermaid
flowchart LR
  A[Buscar empresas<br/>sector + ciudad] --> B[Revisar leads nuevos<br/>y duplicados]
  B --> C[Ejecutar todos<br/>los análisis]
  C --> D[Revisar Inteligencia,<br/>Lead Score y personas]
  D --> E[Crear oportunidad<br/>en el pipeline]
  E --> F[Preparar email<br/>con IA]
  F --> G[Revisión humana<br/>4 ojos]
  G --> H{Cumplimiento}
  H -- elegible --> I[Envío]
  H -- bloqueado --> X[No se envía]
  I --> J[Seguimiento:<br/>actividades, reuniones,<br/>propuestas]
  J --> K[Ganada / Perdida]
```

1. **Buscar** empresas por sector, país, región y ciudad (sección 5).
2. **Revisar** los resultados de la búsqueda y decidir los posibles duplicados.
3. En la ficha de cada lead interesante, pulsar **Ejecutar todos los análisis** (sección 9).
4. Revisar las pestañas **Inteligencia**, **Lead Score** y **Personas y contactos**; completar datos que conozcas
   con su fuente.
5. Crear una **oportunidad** (deal) en el pipeline para las empresas que quieras trabajar.
6. **Preparar email**, revisar el texto de la IA y **solicitar revisión**.
7. Otra persona **aprueba**; el sistema comprueba la **elegibilidad**; un administrador **pone en cola** el envío.
8. Registrar **actividades**, **reuniones** y **propuestas**, y cerrar la oportunidad como **Ganada** o **Perdida**.

## 3. Acceso, roles y navegación

Se entra con email y contraseña. Tras varios intentos fallidos el acceso se bloquea temporalmente. Cada usuario
elige su idioma (español, italiano o inglés).

### Roles

| Permiso | Administrador | Analista | Revisor |
|---|:-:|:-:|:-:|
| Ver leads, búsquedas, análisis, informes | Sí | Sí | Sí |
| Crear y editar leads, favoritos, notas | Sí | Sí | No |
| Eliminar y fusionar leads | Sí | No | No |
| Lanzar búsquedas | Sí | Sí | No |
| Ejecutar análisis e IA | Sí | Sí | No |
| Generar informes | Sí | Sí | No |
| Redactar emails y pedir revisión | Sí | Sí | No |
| Aprobar o rechazar emails | Sí | No | Sí |
| Enviar emails | Sí | No | No |
| Gestionar plantillas de email | Sí | No | No |
| Ver Cumplimiento | Sí | Sí | Sí |
| Registrar consentimientos y supresiones | Sí | No | Sí |
| Editar la matriz de contactabilidad | Sí | No | No |
| Ver el pipeline (CRM) | Sí | Sí | Sí |
| Gestionar oportunidades, actividades, reuniones, propuestas | Sí | Sí | No |
| Configuración, integraciones, costes, usuarios, errores | Sí | No | No |

El menú solo oculta lo que no puedes usar. El servidor comprueba siempre el permiso, aunque alguien escriba la URL a mano.

### Menú lateral

| Grupo | Entradas |
|---|---|
| General | Panel, Actividad reciente |
| Leads | Búsquedas, Todos los leads, Nuevos descubrimientos, Pendientes de análisis, Analizados, Email enviado, Favoritos |
| Ventas | Pipeline |
| Análisis | Análisis web, Oportunidades comerciales, Servicios y señales, Informes, Sectores, Comparativa de proveedores |
| Prospección | Borradores, Pendientes de revisión, Aprobados, Historial de comunicaciones, Plantillas de email, Cumplimiento |
| Sistema | Integraciones, Configuración, Usuarios, Errores y jobs fallidos |

Los contadores junto a las entradas muestran cuántos elementos hay (por ejemplo, emails pendientes de revisión).

## 4. Panel

El Panel resume la actividad. Arriba puedes elegir el **periodo** (7, 30, 90 días o 12 meses) y la **ciudad**.

| Bloque | Qué muestra |
|---|---|
| Indicadores superiores | Leads descubiertos, sitios analizados, análisis fallidos, análisis IA, con la variación frente al periodo anterior |
| Resumen de descubrimiento | Empresas descubiertas frente a sitios analizados por día |
| Distribución del Lead Score | Empresas por categoría: estratégico, alto, medio, bajo, datos insuficientes |
| Embudo de datos | Del descubrimiento a la conversión, con la conversión respecto a la etapa anterior |
| Distribución de la puntuación web | Empresas analizadas según la calidad de su web |
| Embudo CRM | Oportunidades que llegaron a cada etapa del pipeline |
| Resultados del CRM | Oportunidades abiertas, pipeline estimado, ganadas, ingreso real ganado, perdidas y motivos de pérdida. Los importes se agrupan por moneda, nunca se suman monedas distintas |
| Actividad de análisis | Análisis web e IA por día |
| Procesos en segundo plano | Búsquedas, análisis, IA e informes en curso; se actualiza cada 5 segundos |
| Actividad reciente | Últimos descubrimientos, análisis, informes, emails y errores de integración |

## 5. Búsquedas de empresas (Discovery)

Menú **Leads › Búsquedas** › **Nueva búsqueda**. También desde el Panel y la lista de leads.

### Campos del formulario

| Campo | Para qué sirve |
|---|---|
| Sector / Subsector | Elige un sector B2B de la taxonomía (sección 6). Se traduce automáticamente en los términos de búsqueda y tipos de Google adecuados |
| Tipo de negocio | Alternativa al sector: un tipo de la lista o texto libre ("ferretería mayorista") |
| Todos los tipos de negocio | Busca todo lo que haya dentro del círculo del mapa. Usa hasta 7 peticiones si la zona tiene muchos negocios |
| País | Determina las ciudades disponibles y el idioma de los resultados |
| Región / departamento | Opcional. Filtra las ciudades y se añade a la consulta |
| Ciudad | Obligatoria |
| Zona / Barrio | Opcional, por ejemplo "centro" |
| Zona de búsqueda (mapa) | Haz clic en el mapa o arrastra el punto. Solo se guardan negocios dentro del círculo. Sin punto se busca en toda la ciudad |
| Radio | Tamaño del círculo |
| Máximo de resultados | Hasta 60 por búsqueda (3 páginas de 20) |
| Sitio web | Con o sin sitio web, solo con sitio web, o solo sin sitio web |
| Excluir cerrados definitivamente | Descarta negocios marcados como cerrados por Google |

Debajo se muestra cuántas peticiones mensuales llevas usadas. Si la clave del proveedor no está configurada o el
presupuesto está agotado, la búsqueda se rechaza antes de gastar.

Países disponibles: los 18 de Latinoamérica (Bolivia, Perú, Paraguay, Chile, Argentina, Uruguay, Colombia, Ecuador,
Brasil, Venezuela, México, Guatemala, Honduras, El Salvador, Nicaragua, Costa Rica, Panamá, Belice), España e Italia.

### Resultado de una búsqueda

La búsqueda corre en segundo plano. Al terminar, su página muestra:

- **Encontrado**, **Empresas nuevas**, **Existentes (actualizadas)**, **Posibles duplicados** y **Peticiones al proveedor**.
- La tabla de **Resultados**, con la comprobación de duplicados de cada uno.

### Duplicados

Antes de guardar, cada resultado se compara con las empresas existentes por: Google place ID, dominio web, teléfono,
nombre parecido, cercanía geográfica e **ID fiscal**. Si es la misma empresa en otra dirección (mismo dominio o ID
fiscal, distinto place ID), se guarda como **sede** de la existente.

Cuando la coincidencia es dudosa, el resultado no se guarda automáticamente. Decide tú:

- **Misma empresa**: se fusiona con la existente.
- **Empresa distinta**: se crea una nueva.
- **Ignorar**: se descarta.

### Conservación de datos de Google

Por política de Google Places, el nombre, la dirección y las coordenadas de los resultados se borran a los 30 días
(aparece "Datos eliminados (política de conservación de Google)"). El place ID se conserva indefinidamente.

### Comparativa de proveedores

**Análisis › Comparativa de proveedores** compara resultados de proveedores de descubrimiento. Hoy solo está activo
Google Places.

## 6. Sectores

Menú **Análisis › Sectores**. Es la taxonomía B2B que usan la búsqueda y el Lead Score.

| Sector | Encaje con el cliente ideal |
|---|---|
| Distribución, importación y mayoristas | 90 |
| Agroindustria y exportación | 85 |
| Salud privada | 85 |
| Logística y transporte | 85 |
| Manufactura e industria | 80 |
| Educación privada | 80 |
| Construcción e inmobiliarias | 80 |
| Retail con sucursales | 75 |
| Financieras y cooperativas | 70 |
| Servicios profesionales | 65 |
| Hotelería y turismo | 60 |
| Restaurantes y gastronomía | 30 |

Cada sector tiene subsectores (por ejemplo, Distribución › alimentos y bebidas, farmacéutica, insumos industriales,
tecnología).

Para cada sector se define:

- **Código**: identificador interno.
- **Nombre** en español e inglés.
- **Encaje con el cliente ideal (0–100)**: cuánto se parece al cliente ideal. Entra en el Lead Score.
- **Tipos de Google**: categorías de Google Places que corresponden al sector. Sirven para asignar el sector
  automáticamente a las empresas encontradas.
- **Términos de búsqueda**: palabras que se envían al proveedor al buscar por ese sector.
- **Activo**: si aparece en el buscador.

Editar sectores requiere el permiso de configuración (administrador). Cada cambio queda auditado.

> La taxonomía y los valores de encaje son una propuesta inicial pendiente de validación del propietario.

## 7. Leads: listado y filtros

Menú **Leads › Todos los leads** (y las vistas Nuevos descubrimientos, Pendientes de análisis, Analizados, Email
enviado, Favoritos).

### Columnas

Empresa, Ubicación, Sitio web, Contacto, Puntuación web, **Lead Score** (con su categoría), Estado, Último correo
enviado y Último análisis.

### Búsqueda y filtros

El buscador encuentra por nombre, web, dirección o teléfono. Los **Filtros** permiten combinar:

- Estado comercial, ciudad, país, favoritos.
- Con o sin sitio web.
- Sector, tamaño de empresa, número de sedes.
- Categoría y rango de Lead Score.
- Tecnología detectada (WordPress, Shopify, etc.).
- Necesidad (señal de oportunidad) y servicio recomendado.
- Tipo de email (personal o genérico) y si tiene personas registradas.

Cada filtro activo aparece como una etiqueta que puedes quitar; **Quitar todos los filtros** los borra a la vez.

### Acciones

- **Nueva búsqueda**, **Añadir empresa** (alta manual), **Exportar CSV**, **Actualizar**.
- Por fila (menú **Más acciones**): Ver, Analizar sitio web, Generar informe, Preparar email, favorito, Fuentes e historial.
- En bloque (selecciona varias): **Cambiar estado** o **Archivar**. Las empresas archivadas se ocultan de los listados.

## 8. Ficha de la empresa

Se abre al pulsar una empresa. La cabecera muestra nombre, web, email, teléfono, número de sedes, ID fiscal,
fuentes y fecha de actualización, además del **estado comercial** (puedes cambiarlo desde la etiqueta).

### Botones de la cabecera

| Botón | Qué hace |
|---|---|
| Ejecutar todos los análisis | Análisis web, seguridad, técnico y de oportunidades. Reutiliza resultados vigentes para no gastar de más |
| Análisis IA | Hallazgos, oportunidades y resumen ejecutivo con IA (tiene coste) |
| Generar informe | Informe PDF: análisis web, oportunidades de negocio, resumen ejecutivo o consolidado |
| Preparar email | Crea un borrador para esta empresa |
| Editar | Modifica los datos básicos |
| Añadir a favoritos / Archivar | Marca o esconde la empresa |

Mientras hay análisis en curso aparece "Analizando este lead…" con el número de tareas. Si una tarea espera más de
un minuto en la cola, se avisa de que el worker de colas podría estar parado.

### Pestañas

| Pestaña | Contenido |
|---|---|
| Resumen | Vista general: puntuaciones, contacto, estado |
| Análisis web | Resultados de PageSpeed y de la inspección de la página de inicio (sección 9) |
| Hallazgos y oportunidades | Problemas detectados y oportunidades, con su evidencia |
| Seguridad | Evaluación de seguridad pasiva |
| Análisis técnico | SEO, móvil, accesibilidad, tecnologías, conversión, privacidad |
| Oportunidades comerciales | Señales detectadas, servicios recomendados y Business Opportunity Score |
| Informes | PDFs generados para esta empresa |
| Actividad y oportunidades | Oportunidades del CRM, comunicaciones reales y actividades (sección 14) |
| Inteligencia | Hechos de la empresa, sedes, ID fiscal y grupo (sección 10) |
| Lead Score | Desglose explicado de la puntuación (sección 12) |
| Personas y contactos | Personas, cargos y canales con su procedencia (sección 11) |
| Información del negocio | Datos de la ficha de Google y del negocio |
| Fuentes e historial | De dónde viene cada dato, cuándo caduca, notas e historial de estados |

### Estados comerciales

Nuevo, Interesante, En revisión, Contactado, Seguimiento, Convertido, Descartado. Si la empresa tiene una
oportunidad en el pipeline, el estado se actualiza solo al mover la oportunidad de etapa (sección 14).

## 9. Análisis web, seguridad y técnico

**Ejecutar todos los análisis** lanza, en segundo plano:

1. **Análisis web**: Google PageSpeed (móvil y escritorio: rendimiento, accesibilidad, buenas prácticas, SEO, métricas
   como LCP o CLS) e inspección de la página de inicio (HTTPS, cabeceras, título y descripción, enlaces de teléfono,
   email, formularios, reservas, WhatsApp). También extrae emails e **ID fiscal** publicados en la web.
2. **Evaluación de seguridad** (pasiva, no es una prueba de intrusión): certificado TLS, cabeceras de seguridad,
   cookies, SPF/DMARC/DKIM, información expuesta, contenido mixto, reputación del dominio.
3. **Evaluación técnica**: SEO técnico, móvil, accesibilidad básica, calidad del contenido, **tecnologías usadas**,
   conversión y reservas, privacidad y cookies.
4. **Oportunidades**: convierte los hallazgos en señales y servicios recomendados.

Cada evaluación muestra puntuación, **cobertura** (qué parte pudo medirse) y **confianza**. Un analizador puede
terminar como completado, no disponible, no configurado o con error; los no medidos no restan puntos.

**Análisis › Análisis web** lista todos los análisis y permite **comparar** dos análisis de la misma empresa en el tiempo.

### Puntuación web

Valora la calidad del sitio (0–100): rendimiento 25, SEO 20, móvil 20, seguridad 15, contactabilidad 10, buenas
prácticas 10. Los pesos se editan en Configuración.

## 10. Inteligencia de la empresa

Pestaña **Inteligencia** de la ficha. Reúne lo que se sabe de la empresa, cada dato con su evidencia.

### Tabla de datos

Columnas: Dato, Valor, Tipo (hecho / inferencia / buscado y no encontrado), Confianza, Fuente, Fecha y caducidad.

| Dato | Caduca a los |
|---|---|
| Sector | no caduca |
| Modelo de negocio, tamaño, empleados, obligación de facturación electrónica | 365 días |
| Número de sedes, tecnologías, tienda online, portal de clientes, reservas online | 180 días |
| Contratación, expansión, señales de procesos | 180 días |

Los datos llegan solos desde el descubrimiento (Google Places), las evaluaciones técnicas y la búsqueda. Al caducar
dejan de contar en las puntuaciones (se revisa cada noche).

### Añadir un dato a mano

Pulsa **Añadir dato**. Elige si es un **Hecho** o **Buscado y no encontrado**, indica el valor y, sobre todo, la
**Fuente (URL o referencia)**. Registra solo lo que puedas respaldar (una URL, un documento, una conversación).
Para quitar un dato usa **Retirar**; queda en el historial (**Mostrar historial**).

### Sedes, ID fiscal y grupo

- **Sedes**: direcciones de la empresa; una es la principal. Se crean cuando una búsqueda encuentra la misma empresa
  en otro lugar.
- **ID fiscal**: NIT, RUC, RUT, CUIT, CNPJ, RFC, NIF o Partita IVA. Se valida con su dígito de control según el país
  (Bolivia, Perú, Ecuador, Paraguay, Chile, Uruguay, Argentina, Brasil, Colombia, México, Italia, España). Un ID
  inválido no se guarda.
- **Grupo**: empresas del mismo grupo empresarial. Por ahora se asigna fuera de la interfaz.

## 11. Personas y contactos

Pestaña **Personas y contactos**.

### Personas

Solo se guardan personas **publicadas por la propia empresa**, **introducidas por ti** con su fuente o de un
**proveedor autorizado**. No se aceptan personas inferidas.

- **Añadir persona**: nombre completo, cargo, rol (propietario, fundador, CEO, gerente general, CTO, jefe de sistemas,
  líder técnico, gerente de operaciones, financiero, comercial, otro), fuente y perfil profesional público opcional.
  El rol se puede deducir del cargo ("Según el cargo").
- **Buscar en el sitio web**: lee como máximo 2 páginas de equipo de la web de la empresa ("nosotros", "equipo",
  "quiénes somos"…) y guarda solo nombre y cargo cuando aparecen juntos. Corre en segundo plano.
- **Añadir canal** a una persona: su email o teléfono.
- **Eliminar** borra a la persona y sus datos personales.

Cada persona muestra su **Origen** y cuándo **Caduca**:

| Origen | Se conserva |
|---|---|
| Publicado oficialmente por la empresa | 730 días |
| Proveedor autorizado | 365 días |
| Inferido | 180 días |
| Manual o entrante (nos escribió) | hasta que alguien lo elimine |

Al caducar, el dato se borra automáticamente cada noche.

### Canales de la empresa

Emails, teléfonos, web y formularios de la empresa, con: **Destinatario** (genérico como info@ o personal),
**Verificación** y **Obtenido** (cuándo y de dónde).

Un email solo aparece como **verificado** si alguien lo verificó con un método concreto. La verificación automática
por proveedor aún no está disponible (pendiente, decisión D6).

> Encontrar una persona o un email **no da permiso** para contactarla. Todo contacto pasa por la matriz de
> contactabilidad y la aprobación humana.

## 12. Puntuaciones: Lead Score y oportunidades

LeadScope usa dos puntuaciones complementarias:

- **Lead Score**: ¿esta empresa es un buen cliente para nosotros? (capacidad, encaje, momento).
- **Business Opportunity Score**: ¿qué necesita y cuánto le podemos ofrecer? (señales y servicios).

Ninguna la calcula la IA: son reglas deterministas. Los mismos datos dan siempre el mismo resultado.

### Lead Score (0–100)

| Dimensión | Peso | Cómo se calcula |
|---|---|---|
| Capacidad estimada | 20 | Tamaño de la empresa (micro 10, pequeña 25, pequeña con señales 45, mediana 70, grande 85, corporativa 100) × confianza del dato |
| Encaje con el cliente ideal | 25 | Encaje del sector × prioridad del país (Bolivia 1,0; Sudamérica 0,9; México, Centroamérica y España 0,8; resto 0,7) |
| Necesidad tecnológica observable | 20 | El Business Opportunity Score |
| Momento / crecimiento | 15 | Señales recientes (180 días): nueva sede 30, contratación 25, expansión 25, procesos 15 |
| Accesibilidad comercial | 10 | Canales legítimos: decisor 35, email verificado 25, email 15, teléfono 15, formulario 10, WhatsApp 10 |
| Calidad y frescura de datos | 10 | Completitud, antigüedad de la última actualización y número de fuentes |

Las dimensiones sin datos no puntúan cero: se excluyen y el resto se renormaliza. Por eso cada resultado muestra la
**cobertura** y la **confianza**.

### Categorías

| Categoría | Condición |
|---|---|
| Estratégico | Lead Score ≥ 75, Opportunity ≥ 55, empresa mediana o mayor (confianza ≥ 0,8) y un canal verificado |
| Alto | Lead Score ≥ 60 y Opportunity ≥ 45 |
| Medio | Lead Score ≥ 45, o Opportunity ≥ 60 con Lead Score ≥ 35 |
| Bajo | El resto |
| Datos insuficientes | Cobertura menor al 50 % |

> Los umbrales son una propuesta inicial pendiente de validación del propietario.

### Pestaña Lead Score

Muestra la puntuación, la categoría, la cobertura, la confianza, el modelo (`lead@1.0.0`) y la versión de pesos. La
tabla detalla cada dimensión: peso, valor, contribución, confianza y la evidencia o el motivo de que falte.
**Recalcular** fuerza un nuevo cálculo, aunque se recalcula solo cuando cambian los datos de la empresa.

### Business Opportunity Score (0–100)

Encaje del negocio 20, necesidades técnicas 30, potencial comercial 25, contactabilidad 15, confianza de datos 10.
Clasificación: Alta (≥ 80), Media (≥ 60), Baja (≥ 40), No priorizada.

**Análisis › Oportunidades comerciales** lista los leads ordenados por esta puntuación, con su problema más grave,
potencial de servicios y confianza. Se filtra por clasificación y servicio.

## 13. Servicios y señales

Menú **Análisis › Servicios y señales**. Es el catálogo con el que se detectan oportunidades.

- **Catálogo de servicios**: lo que vendemos. Cada servicio tiene código, nombre, categoría, **valor comercial (0–100)**
  y categorías de negocio en las que es relevante.
- **Señales de oportunidad**: necesidades observables, cada una con una **regla de detección** (JSON), prioridad,
  confianza base y servicios que recomienda. Una regla puede mirar hallazgos de las evaluaciones o hechos de la
  empresa (por ejemplo, "más de 3 sedes y sin portal de clientes").

Una señal solo se activa si su regla encuentra evidencia; la falta de datos nunca crea una oportunidad. Los cambios
del catálogo afectan a los análisis siguientes; los anteriores conservan su versión.

## 14. Pipeline de ventas (CRM)

Menú **Ventas › Pipeline**. Una **oportunidad** (deal) representa un intento de venta a una empresa. Una empresa
puede tener varias.

### Etapas

| Etapa | Estado comercial de la empresa |
|---|---|
| Descubierta | Nuevo |
| Investigada | En revisión |
| Calificada, Contacto preparado, Aprobada | Interesante |
| Contactada | Contactado |
| Respondió, Reunión programada, Propuesta enviada, Negociación | Seguimiento |
| Ganada | Convertido |
| Perdida | Descartado (solo si no queda otra oportunidad abierta) |

### Vista del pipeline

- **Columnas por etapa** o **Lista**.
- Filtros: estado (abiertas, ganadas, perdidas, todas), propietario ("Mis oportunidades") y buscador.
- **Mis actividades pendientes**: tus tareas por hacer.
- **Nueva oportunidad**: empresa, título, etapa, propietario, importe estimado, moneda y fuente (descubrimiento,
  referido, evento, licitación…).

Se muestran como máximo 500 oportunidades; usa los filtros si tienes más.

### Panel de la oportunidad

Al abrir una oportunidad:

- **Mover a…** otra etapa. Puedes añadir un comentario; cada cambio queda en el **Historial de etapas**.
- **Ganada**: pide el **importe real ganado** (el ingreso real, no el estimado; 0 si fue gratuito).
- **Perdida**: pide el **motivo**: sin respuesta, sin presupuesto, sin necesidad, mal momento, eligió a un
  competidor, no se llegó al decisor, precio demasiado alto, no encaja con nuestros servicios, otro.
- **Reabrir** una oportunidad cerrada borra su resultado.
- Datos editables: título, propietario, fuente, importe estimado, moneda, probabilidad %, cierre previsto.
- **Próxima actividad**: la tarea o reunión pendiente más cercana.

### Movimientos automáticos y sugerencias

- Cuando un email **se envía de verdad**, la oportunidad avanza sola a **Contactada** (si no había ninguna abierta,
  se crea). También se registra la comunicación y una actividad.
- Cuando un email **se aprueba**, el sistema **sugiere** la etapa Aprobada. Aparece "Etapa sugerida" con
  **Confirmar** o **Cerrar**.
- Los movimientos automáticos solo avanzan; nunca retroceden ni cierran una oportunidad. Ganar o perder siempre lo
  decide una persona.

### Actividades

Tipos: llamada, email, LinkedIn, WhatsApp, reunión, nota, tarea, propuesta. Indica asunto, notas opcionales y
dirección (saliente, entrante, interna).

- Sin **fecha límite**, se registra como ya hecha.
- Con fecha límite, queda pendiente hasta que pulses **Marcar como hecha**.

### Comunicaciones

Lista de contactos que **realmente ocurrieron** (por ejemplo, emails enviados). No se puede editar: es el registro real.

### Reuniones

**Programar reunión**: fecha y hora, duración, canal, lugar o enlace y agenda. Después se registra el **Resultado**.

### Propuestas

Las propuestas las escribes tú (título, importe, moneda, cuerpo). Cada cambio crea una **Nueva versión**.

- **Descargar PDF** genera el documento.
- El envío se hace fuera de la aplicación; después pulsa **Marcar como enviada**.
- Registra si fue **Aceptada** o **Rechazada**.

La pestaña **Actividad y oportunidades** de la ficha de la empresa muestra lo mismo para esa empresa.

## 15. Emails: redacción, revisión y envío

### Preparar el borrador

Desde la ficha o la lista: **Preparar email**. Se crea un borrador a partir de una plantilla y se abre el
**Redactor de emails**, con tres vistas: **Editor**, **Vista previa** y **Asistente**.

1. **Destinatario**: elige un contacto registrado. Si la empresa no tiene email, puedes añadirlo indicando su
   **Fuente** (manual, sitio web, llamada, tarjeta de visita) y dónde exactamente lo obtuviste.
2. **Asunto y cuerpo**: el redactor avisa si quedan marcadores sin completar.
3. **Adjuntos**: solo PDFs de informes ya generados.
4. El borrador se guarda solo; cada guardado crea una versión que puedes **Restaurar**.

### Asistente IA

La IA redacta el correo con los datos medidos de la empresa (aproximadamente 1 minuto). Puedes elegir el
**enfoque comercial** (consultivo, valor, directo) y pedir: regenerar, mejorar el tono, acortar, personalizar con los
hallazgos o corregir el idioma.

- Opcionalmente, un "especialista de marketing IA" reescribe el primer borrador (segunda pasada; duplica el coste).
- La IA no inventa precios, clientes, resultados ni datos de contacto. Si afirma pérdidas de clientes o ventas, se
  avisa al revisor.
- **Aplicar al editor** o **Descartar** la propuesta.

### Revisión humana

1. El autor pulsa **Solicitar revisión** (puede dejar una nota para el revisor).
2. El revisor lo ve en **Prospección › Pendientes de revisión** y lo aprueba o rechaza.
3. **Regla de cuatro ojos**: quien escribió la última versión no puede aprobarla.
4. Si el email cambia después de aprobado, la aprobación se invalida y hay que pedir revisión de nuevo.

### Envío

En el redactor, el panel lateral muestra lo que falta: aprobación, elegibilidad, servidor SMTP y datos del remitente.

- **Poner en cola de envío** (solo administrador). La elegibilidad se comprueba **otra vez justo antes** de que el
  email salga.
- Límite diario de envíos (por defecto 50). Los fallidos se reintentan cada hora.
- Cada email lleva un enlace de baja en un clic y, opcionalmente, una copia oculta interna.
- Si faltan los datos del remitente (empresa, email), el envío se bloquea.

### Listas de emails

| Menú | Contenido |
|---|---|
| Borradores | Emails en redacción |
| Pendientes de revisión | Esperando aprobación |
| Aprobados | Listos para enviar |
| Historial de comunicaciones | Envíos con intentos y cronología; un envío fallido se puede reencolar |
| Plantillas de email | Plantillas reutilizables y versionadas (es / it), con variables que se sustituyen al crear el borrador |

## 16. Cumplimiento

Menú **Prospección › Cumplimiento**. Decide si se puede contactar a alguien.

### Cómo se decide la elegibilidad

1. Las **bajas** (opt-out) y **supresiones** bloquean siempre.
2. Cada contacto necesita una **regla revisada** de la **matriz de contactabilidad** para el país del destinatario.
   La regla dice si basta con ofrecer la baja, o si hace falta consentimiento, interés legítimo documentado o revisión legal.
3. Sin regla revisada para el país (o con país desconocido), el contacto queda bloqueado.
4. Si **Exigir una base legal documentada** está activado (Configuración › Email; por defecto desactivado), además
   se necesita un consentimiento o una revisión legal aprobada.

Encontrar o verificar una dirección nunca autoriza el marketing por sí solo.

### Pestañas

| Pestaña | Uso |
|---|---|
| Matriz de contactabilidad | Reglas por país × canal × tipo de destinatario (genérico o personal) × origen del contacto. Hoy solo Bolivia está revisada; el resto está en borrador |
| Consentimientos | Registrar finalidad, fuente, fecha y evidencia de un consentimiento; se puede revocar |
| Revisiones legales | Resultado, base legal, notas, validez y revisor |
| Supresiones | Emails, dominios completos, teléfonos o perfiles que no se deben contactar. Se pueden levantar con motivo |
| Bajas | Personas que pidieron no ser contactadas |

**Comprobación de elegibilidad**: escribe un email (y país) y pulsa **Comprobar** para ver el resultado y la regla aplicada.

Editar una regla revisada crea una versión borrador nueva; la anterior sigue vigente hasta que se revise la nueva.
Todo queda auditado con el usuario responsable.

Los canales distintos del email (teléfono, WhatsApp, LinkedIn) solo se permiten con una regla de tipo "permitido con baja".

## 17. Informes PDF

Desde la ficha: **Generar informe**. Tipos:

- Informe de análisis web.
- Informe de oportunidades de negocio.
- Resumen ejecutivo.
- Informe de evaluación consolidado.

Se generan en segundo plano en español, italiano o inglés. Cada versión guarda los datos con los que se creó.
**Análisis › Informes** los lista para **Descargar**. Se pueden adjuntar a un email.

## 18. Procesos en segundo plano y actividad

- **Procesos en segundo plano** (Panel): búsquedas, análisis, IA e informes con su progreso.
- **General › Actividad reciente**: registro de lo que ha pasado (descubrimientos, análisis, emails, cambios en el
  CRM, errores), con módulo, fecha y responsable.

Si algo no avanza, revisa que el worker de colas esté en marcha (sección 22).

## 19. Configuración

Menú **Sistema › Configuración** (administrador). Aquí no hay claves ni contraseñas: esas viven en el archivo `.env`.

| Sección | Ajustes principales |
|---|---|
| General | Nombre de la aplicación, idioma, moneda, zona horaria, país predeterminado |
| Descubrimiento | Proveedor activo, máximo de resultados, ciudad y categoría predeterminadas, idioma, límite mensual de peticiones, analizar automáticamente las empresas nuevas |
| Inteligencia artificial | Proveedor de IA, nivel por defecto (básico, estándar, profundo), modelos por nivel, tokens máximos, idioma de salida, IA automática tras cada análisis web (desactivada por defecto), revisión de marketing (segunda pasada), **Servicios que ofrecemos** (los usa la IA de correos) |
| Análisis web | Estrategias móvil y escritorio, categorías de PageSpeed, tiempo máximo, frecuencia de reanálisis |
| Email | Remitente, empresa remitente, responder a, pie (equipo, email, teléfono, web), colores de marca, CCO interna, firma, límite diario, revisión a cuatro ojos, exigir base legal |
| Puntuación | Pesos de la puntuación web, de oportunidad y del Lead Score. Cada cambio crea una nueva versión del perfil |

El logo de los emails se lee de `public/brand-logo.png` (opcional).

Después de desplegar, revisa al menos: país, moneda, zona horaria, idioma, datos del remitente y servicios que ofrecemos.

## 20. Integraciones, costes y presupuestos

Menú **Sistema › Integraciones**.

### Estado de proveedores

Para cada proveedor (Google Places, PageSpeed, Claude, DeepSeek, Web Risk, DNS, SMTP): si está activado y
configurado, último éxito y último error, peticiones y fallos de las últimas 24 h y del mes. **Probar conexión**
verifica la credencial cuando existe un endpoint de prueba gratuito. Abajo aparecen las **Peticiones recientes**
(sin credenciales).

### Costes y presupuestos

Coste estimado del mes por proveedor y SKU, con los precios oficiales registrados. Se definen presupuestos mensuales
en USD: uno **global** y uno por proveedor, con un umbral de aviso.

Presupuestos acordados: global 30 USD, DeepSeek 20 USD, Google Places 10 USD al mes.

Al alcanzar un presupuesto se **bloquean las llamadas de pago** (búsquedas, IA). El CRM y las funciones locales siguen
funcionando. El uso sin precio conocido se marca como coste desconocido, nunca como cero.

## 21. Usuarios y errores del sistema

- **Sistema › Usuarios**: crear y editar usuarios (nombre, email, contraseña de al menos 10 caracteres con letras y
  números), asignar rol (Administrador, Analista, Revisor) y marcarlos como activos o inactivos. Muestra el último acceso.
- **Sistema › Errores y jobs fallidos**: jobs pendientes por cola, **jobs fallidos** (se pueden **Reintentar** o
  **Eliminar**), procesos fallidos, errores de integración de los últimos 7 días y el **registro de auditoría**
  (acción, objeto, usuario, IP, fecha). Usa el id de correlación para seguir un proceso entre módulos.

## 22. Tareas de administración (consola)

Para quien mantiene el servidor.

### Procesos que deben estar siempre activos

```bash
php artisan queue:work --queue=emails,ai,analysis,discovery,reports   # worker de colas
php artisan schedule:run                                              # cada minuto, por cron
```

Tras desplegar código nuevo: `php artisan queue:restart`.

### Tareas programadas (automáticas)

| Hora | Comando | Qué hace |
|---|---|---|
| 03:15 | `leads:enforce-source-retention` | Purga datos de proveedores caducados |
| 03:20 | `leads:enforce-contact-retention` | Borra personas y contactos caducados según su origen |
| 03:30 | `discovery:purge-expired-candidates` | Borra nombre, dirección y coordenadas de resultados de Google de más de 30 días |
| 03:45 | `intelligence:expire-facts` | Marca como caducados los datos de inteligencia vencidos |
| cada hora | reintento de emails | Reintenta envíos fallidos |

### Comandos manuales útiles

| Comando | Uso |
|---|---|
| `users:create-admin` | Crear el primer administrador |
| `integrations:smoke` | Probar los proveedores reales (gasta céntimos) |
| `opportunities:sync-catalog` | Cargar el catálogo de servicios y señales |
| `scoring:lead` | Recalcular el Lead Score |
| `intelligence:rebuild-facts` | Reconstruir los datos de inteligencia a partir de lo existente |
| `crm:backfill-deals` | Crear oportunidades para empresas antiguas (sin `--apply` solo muestra qué haría) |
| `leads:backfill-tax-ids` | Validar y migrar IDs fiscales existentes |
| `leads:backfill-contact-provenance` | Completar la procedencia de contactos antiguos |

Los comandos de retención y purga aceptan `--dry-run` para ver qué borrarían.

## 23. Preguntas frecuentes

**¿Por qué una empresa sale con "Datos insuficientes"?**
Porque se conoce menos del 50 % de lo que mide el Lead Score. Ejecuta los análisis y añade datos con fuente en
Inteligencia (tamaño, sector, sedes).

**¿Por qué la IA dice que la empresa es grande pero el Lead Score no lo refleja?**
Las sugerencias de la IA son inferencias y nunca entran en la puntuación. Si lo puedes confirmar, regístralo como
hecho con su fuente.

**No puedo enviar un email aprobado. ¿Qué pasa?**
Revisa el panel lateral del redactor. Lo habitual: el país del destinatario no tiene regla revisada en la matriz,
el destinatario está suprimido o dado de baja, faltan los datos del remitente, o se alcanzó el límite diario.

**No puedo aprobar mi propio email.**
Es la regla de cuatro ojos: debe aprobarlo otra persona.

**Una búsqueda se queda en "en cola".**
El worker de colas no está en marcha. Hay que iniciar `php artisan queue:work`.

**¿Por qué una búsqueda fue rechazada?**
Falta la clave del proveedor, se alcanzó el límite mensual de peticiones o el presupuesto está agotado (Integraciones).

**¿Puedo marcar una oportunidad como ganada automáticamente?**
No. Ganar o perder siempre lo decide una persona, indicando importe real o motivo.

**¿Por qué desaparecieron el nombre y la dirección de un resultado de búsqueda?**
Por la política de conservación de Google Places (30 días). La empresa ya guardada en Leads no se ve afectada.

## 24. Glosario

| Término | Significado |
|---|---|
| Lead / empresa | Registro de una empresa con sus fuentes, contactos, notas e historial |
| Búsqueda (Discovery run) | Una ejecución de búsqueda en un proveedor de datos |
| Sede | Otra ubicación de la misma empresa |
| Hecho / inferencia | Dato con fuente verificable / dato deducido o propuesto por la IA |
| Cobertura | Porcentaje del peso de una puntuación que pudo medirse con datos reales |
| Confianza | Qué tan fiables son los datos usados |
| Señal | Necesidad observable detectada por una regla |
| Lead Score | Atractivo de la empresa como cliente (0–100) |
| Business Opportunity Score | Necesidad y potencial de servicios (0–100) |
| Oportunidad (deal) | Intento de venta en el pipeline |
| Etapa sugerida | Etapa que el sistema propone y una persona confirma |
| Elegibilidad | Resultado de Cumplimiento: si se puede contactar o no, y por qué |
| Matriz de contactabilidad | Reglas por país, canal, tipo de destinatario y origen |
| Supresión / baja | Lista de no contactar / petición de no ser contactado; siempre bloquean |
| Regla de cuatro ojos | El autor de un email no puede aprobarlo |
| Proceso en segundo plano | Trabajo en cola visible en el Panel |
