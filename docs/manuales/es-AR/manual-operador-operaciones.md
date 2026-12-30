# Manual del operador — Operaciones comerciales

**Fecha:** 2026-12-28  
**Audiencia:** personal interno de Operaciones con cuenta habilitada en el panel de Administración del sitio y permisos comerciales asignados.  
**Sitio de entrada:** `https://med.origen.ar` → botón **Gestión** de arriba a la derecha → pantalla **Acceso al panel** → en el menú lateral, opción **Operaciones**.  
**Evidencia:** `CommercialOperationsController.php`, `src/Commercial/{ServiceRequestLifecycle,CommercialLinkService,InvoiceNinjaClientProvisioner}.php`, vistas `commercial` de Operaciones, `Rbac.php`, `fase3_comercial_permisos.sql`, `README-ENV.md`.

> **Cómo usar este manual:** cada captura se indica entre paréntesis en el paso correspondiente (**Captura OPS-NN**): pantalla, qué debe verse y pie sugerido. Mostrar siempre la URL visible en la barra de direcciones del navegador y el encabezado de la pantalla, sin teclear rutas técnicas: se llega con los botones y menús indicados. Usar entorno de prueba o datos ficticios; tapar CUITs, emails personales, tokens y claves. En las aprobaciones, capturar el estado **antes** y **después**.

## 1. Entrada al área, permisos y separación de flujos

1. Abrí `https://med.origen.ar` y tocá el botón **Gestión** de arriba a la derecha.
2. En la pantalla **Acceso al panel** ingresá tu **Correo electrónico** y tu **Contraseña**, y pulsá **Ingresar**. Si no recordás la contraseña, usá el enlace **Olvidé mi contraseña** y seguí el correo de restablecimiento (vínculo de un solo uso).
3. Ya dentro del panel, en el menú lateral izquierdo tocá **Operaciones** (debajo de **Panel de administración** y arriba de **Gestión UVR**). Si no ves **Operaciones**, tu cuenta no tiene el permiso `commercial.link.read`.
4. Si tu usuario pertenece a más de una organización interna, en la barra superior vas a ver un desplegable de contexto junto al botón **Cambiar**: elegí la organización correspondiente antes de operar.

Al entrar en **Operaciones**, la marca lateral cambia a **Operaciones** y el menú ofrece tres opciones:

- **Comercial:** vínculos entre organizaciones técnicas y clientes de Invoice Ninja (`commercial.link.read`).
- **Solicitudes de servicios:** bandeja de solicitudes comerciales autenticadas (`commercial.request.review`).
- **Panel de administración:** vuelve al panel general de gestión de catálogos y colaboradores.

**Permisos exactos (importante):**

| Permiso | Qué habilita |
|---|---|
| `commercial.link.read` | Ver **Comercial**, abrir la ficha de una organización y pulsar **Consultar clientes** en Invoice Ninja. No alcanza para guardar cambios. |
| `commercial.link.manage` | **Guardar clave fiscal**, **Vincular manualmente**, **Desvincular** y **Resolver** coincidencias pendientes. Los formularios pueden verse en pantalla, pero si el usuario solo tiene lectura el servidor rechaza el envío con error de acceso denegado. |
| `commercial.request.review` | Ver **Solicitudes de servicios**, abrir el detalle y la **Vista previa PDF**, **Cambiar estado**, **Pedir información** y guardar **Nota interna**. |

Los tres permisos se entregan por defecto al rol **Superadministrador** (`superadmin`). Un colaborador con roles editoriales habituales (**Colaborador**, **Editor**, **Revisor**, **Publicador**, **Administrador de catálogos**) **no** entra en Operaciones salvo que un administrador le asigne esos permisos en la base. El permiso se valida siempre en el servidor.

**Separación de flujos:**

- **Se gestiona aquí:** las solicitudes comerciales de usuarios ya autenticados en el Portal de clientes (`os_customer.service_request`, con referencia `SR-...`), enviadas desde **Portal Cliente → Mis servicios**.
- **No aparece aquí:** las solicitudes públicas sin cuenta (`os_customer.public_service_request`), incluidas las de la demo API. Su seguimiento está en §6.
- **Este área no gestiona clientes ni cobros:** Invoice Ninja (`https://gestion.origen.ar`) es la fuente de verdad comercial. Operaciones solo consulta, guarda el identificador opaco del cliente vinculado, decide coincidencias y revisa solicitudes: no copia precios, facturas ni pagos.
- **Alta automática de clientes en Invoice Ninja al aprobar:** está **apagada por defecto** (`INVOICE_NINJA_WRITE_ENABLED=false`, ver §5).

---

## 2. Panel de vínculos comerciales (menú **Comercial**)

Desde **Operaciones**, tocá **Comercial** en el menú lateral. Se abre la pantalla **Identidad comercial y vínculos**, con el texto aclaratorio «Invoice Ninja es la fuente de verdad comercial...» y una insignia de **Modo de consulta** que indica si el conector está en **HTTP de solo lectura** o en **Simulación (sin llamadas HTTP)**.

1. En **Buscar organización técnica**, escribí el nombre o parte de la razón social y pulsá **Buscar**.
2. En la tabla **Organizaciones técnicas** revisá las columnas **Organización**, **CUIT / clave fiscal**, **Estado** y **Acciones**. Para entrar a la ficha, tocá el enlace **Detalle** de la columna **Acciones**.
3. Más abajo está la tarjeta **Coincidencias pendientes** (columnas `#`, **Organización**, **Criterio** y **Acciones**). Si muestra casos, el enlace **Resolver** lleva directamente a la ficha de esa organización.

(**Captura OPS-01**: pantalla **Comercial** («Identidad comercial y vínculos») dentro del área **Operaciones**; mostrar el menú lateral de Operaciones, el encabezado con la insignia de Modo de consulta, el buscador **Buscar organización técnica** y la tabla **Organizaciones técnicas** con sus columnas y enlaces **Detalle**; pie sugerido: *«Área interna de Operaciones, opción Comercial: organizaciones técnicas del portal de clientes y su estado de vínculo comercial.»*; tapar CUIT reales)

### 2.1 Ficha de organización y vínculo con Invoice Ninja

Al tocar **Detalle** en una organización se abre **Detalle comercial de organización**. Arriba de todo el encabezado muestra el nombre de la organización, **CUIT / clave fiscal**, **Estado** y **Cliente vinculado** (el identificador opaco de Invoice Ninja, o la leyenda **Sin vínculo activo**).

1. **Revisar o corregir la clave fiscal (requiere `commercial.link.manage`):** en la tarjeta **CUIT, CUIL o clave fiscal** completá el número, elegí el **Tipo de identificador** (**CUIT argentino**, **CUIL argentino**, **Identificador extranjero** o **Sin verificar** — CUIT y CUIL validan dígito verificador; el correo electrónico nunca identifica al cliente) y escribí un **Motivo** obligatorio. Pulsá **Guardar clave fiscal**.
2. **Buscar en Invoice Ninja (requiere `commercial.link.read`):** en la tarjeta **Buscar cliente en Invoice Ninja** verificá el campo **CUIT, CUIL o clave fiscal** y **Razón social en Invoice Ninja**, agregá si hace falta **Correos complementarios** y pulsá **Consultar clientes**. La búsqueda solo consulta: no crea ni modifica clientes en Invoice Ninja.
3. Revisá la tabla **Candidatos** que aparece debajo (ID de cliente Invoice Ninja, **Criterio** por el que coincidió, e identificador fiscal del candidato).
4. **Vincular manualmente (requiere `commercial.link.manage`):** si la organización todavía no tiene vínculo activo, completá en la tarjeta **Vincular manualmente** el **ID de cliente Invoice Ninja** elegido, el **Criterio** (`manual`, `tax_id`, `legal_name` o `contact`), la **Confianza** (`manual`, `probable` o `exact`) y un **Motivo**. Pulsá **Vincular manualmente**. Verificá que el encabezado pase a mostrar **Cliente vinculado**.
5. Si ya existe un vínculo activo y está equivocado, en lugar del formulario de alta aparece la tarjeta **Desvincular**: escribí el **Motivo de la desvinculación** y pulsá **Desvincular** antes de volver a vincular.

Al final de la ficha, **Historial comercial** y **Auditoría técnica comercial** registran cada operación con fecha, operación, actor y resultado.

(**Captura OPS-02**: ficha de organización abierta desde **Comercial**, después de pulsar **Consultar clientes**; mostrar el encabezado con el nombre y el estado **Sin vínculo activo** o **Cliente vinculado**, la tabla **Candidatos** y la tarjeta **Vincular manualmente** con sus campos y su botón; pie sugerido: *«Vínculo entre la organización técnica y el cliente de Invoice Ninja: solo se enlaza el identificador opaco, nunca precios ni facturas.»*; tapar CUIT y correos reales)

### 2.2 Resolución humana de coincidencias ambiguas

Cuando el sistema detecta más de un candidato plausible (`needs_review`), **no crea ni vincula nada por su cuenta**: deja el caso pendiente para decisión humana. Aparece en **Comercial → Coincidencias pendientes** y dentro de la ficha de la organización.

1. Desde **Comercial**, en la tabla **Coincidencias pendientes** tocá **Resolver** en la fila del caso (o abrí **Detalle** de la organización y bajá a la tarjeta **Coincidencias pendientes**).
2. Compará el motivo de coincidencia (`match_reason`) y la lista de candidatos con la razón social y la clave fiscal. Si hace falta más información, usá **Buscar cliente en Invoice Ninja** en la misma ficha.
3. En el formulario del caso, elegí la **Decisión**:
   - `approved`: vincula la organización al **ID de cliente Invoice Ninja** que cargues (o al candidato sugerido si el campo queda con ese valor de referencia; completalo de forma explícita para evitar errores). No funciona si la organización ya tiene un vínculo activo o si ese cliente ya está vinculado activamente a otra organización.
   - `rejected`: cierra el caso como rechazado **sin** vincular.
   - `discarded`: descarta la coincidencia **sin** vincular.
4. Completá la **Nota de resolución** explicando el criterio y pulsá **Resolver**. Confirmá el resultado en el encabezado de la ficha (**Cliente vinculado** o **Sin vínculo activo**) y en **Historial comercial**.

(**Captura OPS-03**: tarjeta **Coincidencias pendientes** dentro de la ficha de una organización en **Comercial**; mostrar el número de caso, el motivo, la lista de candidatos sugeridos y el formulario con **Decisión**, **ID de cliente Invoice Ninja**, **Nota de resolución** y botón **Resolver**; pie sugerido: *«Resolución humana de coincidencias ambiguas: ninguna coincidencia dudosa crea o vincula un cliente sin decisión explícita.»*; tapar identificadores reales sensibles si corresponde)

---

## 3. Bandeja de solicitudes comerciales

Desde el menú lateral del área **Operaciones**, tocá **Solicitudes de servicios** (requiere `commercial.request.review`). Se abre la pantalla **Solicitudes de servicios**.

1. En **Estado** elegí un estado concreto o dejá **Todos**. Los valores del filtro se muestran en su código literal en inglés (`submitted`, `under_review`, `additional_information_required`, `approved`, `rejected`, `cancelled`).
2. En el campo **Organización** podés escribir el identificador numérico interno de la organización para acotar la búsqueda (dejalo vacío para todas). Pulsá **Filtrar**.
3. La tabla muestra las columnas **Identificador** (referencia `SR-...`), **Organización**, **Estado**, **Servicios** (cantidad de ítems solicitados), **Creado** y **Acciones**.
4. Tocá **Detalle** en la columna **Acciones** de la fila para abrir la solicitud.

(**Captura OPS-04**: bandeja **Solicitudes de servicios** del menú de Operaciones; mostrar el filtro **Estado** desplegado con sus opciones, el filtro **Organización**, el botón **Filtrar** y la tabla con referencia, organización, estado, cantidad de servicios, fecha y enlace **Detalle**; pie sugerido: *«Bandeja de solicitudes comerciales autenticadas enviadas desde el Portal de clientes, con filtros por estado y organización.»*)

### 3.1 Estados y transiciones (`src/Commercial/ServiceRequestLifecycle.php`)

En la interfaz de Operaciones el estado se muestra como **código literal en inglés** (no traducido), tanto en el listado como en la insignia del detalle. En el Portal de clientes, en cambio, el cliente ve la etiqueta traducida: `submitted` = **Enviada**, `under_review` = **En evaluación**, `additional_information_required` = **Requiere información adicional**, `approved` = **Aprobada**, `rejected` = **Rechazada** y `cancelled` = **Cancelada**.

| Estado actual (literal en Operaciones) | Qué significa | Transiciones permitidas |
|---|---|---|
| `submitted` | Recién enviada por el cliente | `under_review`, `additional_information_required`, `rejected`, `cancelled` |
| `under_review` | En revisión interna | `additional_information_required`, `approved`, `rejected`, `cancelled` |
| `additional_information_required` | Se pidió información al cliente | `under_review`, `approved`, `rejected`, `cancelled` |
| `approved` | Aprobada comercialmente (terminal) | ninguna |
| `rejected` | Rechazada (terminal) | ninguna |
| `cancelled` | Cancelada (terminal) | ninguna |

Para registros anteriores a la migración V12.002, la lectura normaliza automáticamente `received` → `submitted`, `needs_info` → `additional_information_required` y `converted` → `approved`. El selector del formulario **Cambiar estado** solo ofrece las transiciones válidas desde el estado actual: un intento por fuera de esa lista se rechaza en el servidor y no altera el historial.

---

## 4. Detalle, PDF y acciones sobre la solicitud

### 4.1 Detalle de la solicitud

Al tocar **Detalle** en la bandeja se abre la pantalla con la referencia (`SR-...`) como título, la insignia de estado literal y el botón **Vista previa PDF** arriba a la derecha.

En la parte superior se leen las tarjetas con:

- **Organización** y **Solicitante** (datos de quien envió la solicitud).
- **Cliente vinculado:** identificador opaco del cliente en Invoice Ninja o la leyenda **Sin vínculo activo**.
- **Resolución:** nota de resolución cargada en las decisiones (si existe).
- **Servicios:** lista de servicios solicitados con su código y nombre; cuando hay información de producto muestra precio, y si no lo tiene indica **Precio a consultar**. Más abajo aparece la nota «Generado desde Origen Salud... este documento no es una factura».

Más abajo están las tarjetas de acción (**Cambiar estado**, **Pedir información**, **Nota interna**) y la tabla **Historial de la solicitud** con los eventos registrados. Si el cliente respondió un pedido de información, su texto figura en **Respuesta del cliente**.

(**Captura OPS-05**: detalle de una solicitud abierto desde la bandeja **Solicitudes de servicios**; mostrar la referencia `SR-...` como título, la insignia de estado literal, el botón **Vista previa PDF**, los bloques de organización, solicitante, cliente vinculado y la tabla de servicios solicitados; pie sugerido: *«Detalle de solicitud comercial: organización, solicitante, vínculo con Invoice Ninja, estado y servicios solicitados.»*; tapar datos personales reales)

### 4.2 Vista previa del PDF

1. En la parte superior del detalle de la solicitud tocá **Vista previa PDF**.
2. Se abre en una **pestaña nueva del navegador** con la misma sesión y el mismo permiso (`commercial.request.review`). Si la sesión venció, primero se pedirá volver a iniciar sesión.
3. El PDF sirve como respaldo o comunicación comercial, pero su pie aclara expresamente que **no es una factura** y que precios y descripciones provienen de Invoice Ninja.

(**Captura OPS-06**: primera página del PDF abierto desde el botón **Vista previa PDF**, en la vista previa del navegador; mostrar en la barra del navegador la URL visible del documento y en el PDF la referencia, la organización, los servicios y la leyenda aclaratoria de que no es una factura; pie sugerido: *«Vista previa en PDF de la solicitud comercial para respaldo interno: es un documento de gestión y no una factura.»*; tapar CUIT, importes reales si no son ficticios y datos personales)

### 4.3 Cambio de estado

En la tarjeta **Cambiar estado** del detalle:

1. En el selector **Estado** elegí una de las transiciones que ofrece la lista (solo muestra destinos válidos).
2. En **Motivo** escribí el código o texto breve del motivo (máximo 64 caracteres).
3. En **Visibilidad** elegí **Nota interna** (solo la ve el personal interno) o **Mensaje visible para el cliente** (el cliente lo ve en el historial de su Portal de clientes).
4. En **Resolución** escribí la nota explicativa para el cliente o el cierre (hasta 2000 caracteres; conviene completarla al aprobar o rechazar).
5. Pulsá el botón **Cambiar estado** y comprobá el nuevo valor en la insignia del encabezado y el evento agregado al final de **Historial de la solicitud**.

(**Captura OPS-07**: tarjeta **Cambiar estado** en el detalle de una solicitud, abierta desde **Solicitudes de servicios**; mostrar el desplegable **Estado** con las transiciones permitidas, los campos **Motivo**, **Visibilidad** con la opción **Mensaje visible para el cliente**, **Resolución** y el botón **Cambiar estado**; pie sugerido: *«Cambio de estado gobernado: el formulario solo ofrece transiciones válidas y registra visibilidad, motivo y resolución.»*)

### 4.4 Pedido de información y nota interna

Son dos tarjetas distintas del detalle, ambas con `commercial.request.review`:

- **Pedir información:** sirve para pedirle datos al cliente. Escribí el requerimiento concreto en el campo **Información pedida** (obligatorio, hasta 2000 caracteres) y pulsá **Enviar pedido**. La solicitud pasa automáticamente al estado `additional_information_required`. El cliente la ve en **Portal Cliente → Mis servicios → Solicitudes**, entra al detalle y responde en **Su respuesta** con el botón **Enviar respuesta**; esa respuesta queda visible para Operaciones en **Respuesta del cliente**.
- **Nota interna:** sirve para dejar acuerdos internos, por ejemplo el número de conversación con Cobranza o la confirmación telefónica con el cliente. Escribí el texto y pulsá **Guardar nota**. **Nunca se muestra al cliente**: en el Portal de clientes solo aparece la leyenda «Las notas internas no son visibles aquí.»

Revisá la columna de visibilidad/tipo de evento en **Historial de la solicitud** después de guardar para confirmar que un mensaje quedó como interno y otro como visible para el cliente según correspondía.

(**Captura OPS-08**: tarjeta **Pedir información** en el detalle de una solicitud abierta desde **Solicitudes de servicios**; mostrar el campo **Información pedida** completado con un texto de ejemplo no sensible y el botón **Enviar pedido**, con la tarjeta inmediata de **Cambiar estado** fuera del foco; pie sugerido: *«Pedido de información al cliente: al enviarlo, la solicitud pasa a Requiere información adicional hasta que el cliente responda.»*; no incluir datos personales reales)

> **Recordatorio sobre `OPS-08`:** la captura se centra en la tarjeta **Pedir información**. La tarjeta **Nota interna** está justo debajo en la misma columna de acciones y usa el mismo patrón de formulario (texto + botón **Guardar nota**), pero su efecto es privado.

---

## 5. Aprobación y regla de seguridad `INVOICE_NINJA_WRITE_ENABLED`

Cuando desde **Cambiar estado** se envía una solicitud a `approved`, además de registrar la aprobación local el sistema intenta asegurar el vínculo con Invoice Ninja (`CommercialLinkService::ensureClientForOrganization()`).

**Regla fundamental (falla cerrada):** la variable de entorno `INVOICE_NINJA_WRITE_ENABLED` vale **`false` por defecto**. Con ese valor en `false`:

- No se hace **ninguna llamada** a Invoice Ninja (ni siquiera de búsqueda) y el aprovisionador devuelve el resultado omitido (`skipped` / `write_disabled`).
- No se crea cliente ni se escribe en la tabla de vínculos por esa vía automática.
- **La aprobación local NO se revierte:** el cambio a `approved` queda guardado, el cliente lo ve como **Aprobada** y el equipo ve el mensaje de éxito. Es un comportamiento esperado, no un fallo de la interfaz.

Si la variable está en `true` (solo por decisión explícita del responsable técnico y funcional), los resultados posibles son:

| Resultado | Cuándo ocurre | Efecto |
|---|---|---|
| `already_linked` | La organización ya tiene vínculo activo | Reutiliza el cliente vinculado existente; no crea nada |
| `linked` | Coincidencia exacta (`exact` / `exact_match` por identificador fiscal, razón social o contacto) | Enlaza con ese cliente existente |
| `created` | No existe y la creación está habilitada (`client_created`) | Crea el cliente en Invoice Ninja solo con nombre y número fiscal |
| `needs_review` | Coincidencia ambigua | No crea ni vincula; genera un caso pendiente en **Coincidencias pendientes** (§2.2) |
| `skipped` | Gate apagado (`write_disabled`) | No llama a Invoice Ninja; la aprobación local sigue vigente |
| `error` | Falta razón social (`legal_name_required`), referencia inválida, error de transporte, etc. | No escribe en Invoice Ninja; deja rastro en auditoría y la aprobación local sigue vigente |

En ningún caso se envían ni copian importes, facturas, pagos ni presupuestos.

### Secuencia recomendada para aprobar sin sorpresas

1. **Paso previo (en la ficha comercial):** desde el menú lateral tocá **Comercial**, buscá la organización y pulsá **Detalle**. Verificá si en el encabezado ya figura **Cliente vinculado** o dice **Sin vínculo activo**. Si está sin vincular, lo más prolijo es vincularla manualmente antes (§2.1) para que la aprobación reutilice el vínculo y no dependa de la creación automática. Si `INVOICE_NINJA_WRITE_ENABLED` está en `false` y todavía no la vinculaste, coordiná el alta en `https://gestion.origen.ar` y el vínculo con Cobranza (manual de cobranza `COB` y §5 de `COB`). Volvé a **Solicitudes de servicios** → **Detalle** de la solicitud y capturá el estado previo.

(**Captura OPS-09**: parte superior del detalle de la solicitud **antes** de aprobarla, con estado `under_review` o `submitted` y bloque **Cliente vinculado** visible; mostrar referencia, insignia de estado anterior, bloque **Cliente vinculado** con ID opaco o **Sin vínculo activo**, y servicios solicitados; pie sugerido: *«Estado de la solicitud antes de aprobar y situación del vínculo con Invoice Ninja en ese momento.»*)

2. **Aprobar:** en la tarjeta **Cambiar estado** elegí `approved` en **Estado**, completá **Motivo** (por ejemplo `commercial_approved`, sin espacios ni caracteres especiales largos), elegí **Visibilidad** = **Mensaje visible para el cliente** si querés que el motivo quede a la vista del cliente, escribí la **Resolución** con las condiciones comunicadas y pulsá **Cambiar estado**.
3. **Verificar después:** confirmá que la insignia superior ahora dice `approved`, que el evento apareció en **Historial de la solicitud** y qué figura en **Cliente vinculado**. Recordá: si el gate está apagado, que no aparezca un cliente nuevo en Invoice Ninja es lo esperado — el vínculo se resuelve manualmente desde la ficha de la organización (§2.1). Tampoco se habilita ningún acceso técnico ni clave API por aprobar: eso se hace por separado en el Portal de clientes (contrato, verificación manual de pago y habilitación por superadmin, luego credencial por usuario con rol **Administrador técnico**).

(**Captura OPS-10**: detalle de la misma solicitud **después** de pulsar **Cambiar estado** con aprobación; mostrar la insignia `approved` en el encabezado y el evento correspondiente en **Historial de la solicitud** con estado anterior y nuevo; pie sugerido: *«Solicitud aprobada localmente: la aprobación comercial queda auditada y no revierte aunque la escritura automática en Invoice Ninja esté desactivada.»*)

---

## 6. Solicitudes públicas y demos API (sin bandeja web en Operaciones)

Las solicitudes enviadas desde los formularios públicos del sitio (por ejemplo desde el menú superior **Servicios** o **Solicitar acceso**, que emiten la demo API de 10 días con clave `org_demo_...`) se guardan en `os_customer.public_service_request` y `os_customer.public_service_request_item`, y las credenciales demo en `public.api_trial_clients`. **No pasan por la bandeja «Solicitudes de servicios» de Operaciones.**

Para hacerles seguimiento interno sin tocar la base de producción:

- **Por WhatsApp:** si las notificaciones operativas están habilitadas, llega un mensaje con el formato `Nueva solicitud de servicios (<referencia>) [DEMO 10D EMITIDA]`. La marca `[DEMO 10D EMITIDA]` indica que la clave demo se emitió correctamente y se envió en un único correo al solicitante.
- **Por el correo de acceso del solicitante:** el cliente recibe un único correo con asunto `Origen Salud - Acceso API Demo (10 días) [SR-...]` que contiene la clave, el vencimiento (10 días) y los límites de uso.
- **Consulta técnica en entorno de prueba:** solo lectura (`SELECT`) sobre `os_customer.public_service_request` para cruzar referencia, email, fecha e ítems. **Nunca ejecutar SQL de escritura en producción** ni para «simular» estados de una solicitud pública.

(**Captura OPS-11**: mensaje operativo de WhatsApp de una solicitud demo en un chat interno de prueba, donde se lea la leyenda inicial de nueva solicitud de servicios, la referencia `SR-...` ficticia y la marca `DEMO 10D EMITIDA`; pie sugerido: *«Notificación operativa de demo API emitida: las solicitudes públicas se siguen por aviso interno y correo, no en la bandeja de Operaciones.»*; tapar número de teléfono, nombre y correo reales)

---

## 7. Problemas frecuentes

| Síntoma | Causa probable | Qué hacer desde la interfaz |
|---|---|---|
| No aparece la opción **Operaciones** en el menú lateral | La cuenta no tiene `commercial.link.read` (o está en otro contexto de organización interna) | Revisar el desplegable de contexto en la barra superior y pulsar **Cambiar**; si aún no aparece, pedir a un administrador interno la asignación del permiso |
| No aparece **Solicitudes de servicios** en el menú de Operaciones | Falta `commercial.request.review` | Pedir al administrador que habilite el permiso de revisión |
| Se ven los formularios de **Vincular manualmente** o **Guardar clave fiscal**, pero al enviar da acceso denegado | El usuario tiene `commercial.link.read` pero no `commercial.link.manage` | Pedir `commercial.link.manage` a quien administra los permisos internos; mientras tanto, anotar el caso para que lo resuelva un usuario con gestión |
| El selector **Estado** no ofrece `approved` | La solicitud está en `submitted` (primero debe pasar por `under_review` o `additional_information_required`) o ya está en un estado terminal | Pasar primero a `under_review` con un motivo, y luego evaluar `approved`; si es terminal (`approved`, `rejected`, `cancelled`), no se puede reabrir |
| Aprobé pero no se creó el cliente en Invoice Ninja | `INVOICE_NINJA_WRITE_ENABLED=false` (valor por defecto) | Es el comportamiento esperado: la aprobación local ya quedó guardada. Vinculá desde **Comercial** → **Detalle** de la organización o coordiná con Cobranza |
| Aparece una coincidencia en **Coincidencias pendientes** | Varios candidatos o datos fiscales incompletos | Resolver desde la ficha (§2.2) sin crear duplicados en `https://gestion.origen.ar` |
| El cliente dice que respondió información y sigue en «Requiere información adicional» | El cliente envió la respuesta, pero la solicitud no cambió de estado automáticamente | Abrir el detalle, leer **Respuesta del cliente** y usar **Cambiar estado** para pasar a `under_review` (revisión) o `approved` según corresponda |
| No encuentro la solicitud por referencia `SR-...` en la bandeja | Es una solicitud pública de la web/demo (`public_service_request`), no autenticada | Revisar la notificación de WhatsApp o el correo de la referencia (§6) |
| Mensaje de sesión expirada (CSRF) al enviar un formulario | La pantalla quedó abierta mucho tiempo o venció la sesión | Volver a entrar desde `https://med.origen.ar` → **Gestión**, iniciar sesión y repetir la acción desde **Operaciones** sin recargar formularios viejos |
