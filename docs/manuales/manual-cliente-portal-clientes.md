# Manual de cliente — Portal de clientes

**Fecha:** 2026-12-28  
**Audiencia:** usuarios de una organización cliente (responsable, administrador de organización, administrador técnico, desarrollador u observador, según el rol asignado).  
**Sitio de entrada:** `https://med.origen.ar` → botón **Portal Cliente** de arriba a la derecha → pantalla de acceso **Ingresar al portal de clientes** (o, si ya tenés sesión iniciada, menú lateral del portal).  
**Evidencia:** `portal-clientes/Router.php`, `portal-clientes/Controllers/{Auth,Invitation,Organization,Member,Credential,Service,Billing,Support}Controller.php`, `portal-clientes/Services/{AuthService,AccessControl,ApiCredentialService}.php`, vistas y menú lateral del Portal de clientes, traducciones `messages.es-AR.yaml` del portal de clientes.

> **Cómo usar este manual y regla de privacidad:** cada captura se indica entre paréntesis en el paso correspondiente (**Captura CLI-NN**): pantalla, qué debe verse y pie sugerido. En la foto mostrá siempre la URL visible del navegador y el encabezado de la pantalla, pero para navegar usá solo los botones y menús indicados (no hace falta teclear rutas). Nunca captures contraseñas, tokens de invitación o restablecimiento ni claves API completas. En las capturas de credenciales la clave recién generada debe aparecer **tapada o enmascarada** (por ejemplo, solo los primeros 4 caracteres visibles seguidos de asteriscos). Para capacitación, preferí entorno de prueba o datos ficticios.

---

## 1. Acceso y cuenta

### 1.1 Alta por invitación (no hay auto-registro)

1. Pedile a una persona de tu organización con permiso de invitación (el responsable con rol `organization_owner` o un miembro con rol `organization_admin` —Administrador de organización—) que entre al Portal de clientes y vaya a **Usuarios y permisos** para enviarte la invitación desde **Invitar miembro**.
2. Recibís un correo con un enlace de invitación al Portal de clientes. El enlace tiene fecha de vencimiento y es de un solo uso.
3. Abrís ese enlace en el navegador: se abre la pantalla **Aceptar invitación** del Portal de clientes. En la tarjeta se lee «Se lo invitó a incorporarse a...» con el nombre de la organización y el **Correo invitado**.
4. Completá **Nombre completo** y **Nueva contraseña** (mínimo 12 caracteres) y pulsá el botón **Aceptar invitación**.
5. El sistema crea tu usuario, asigna el rol de la invitación, marca la invitación como aceptada y deja registro en auditoría. **No inicia sesión de forma automática:** te lleva a la pantalla de inicio de sesión con el aviso «Invitación aceptada. Ingrese con su contraseña.». Iniciá sesión con tu correo y la contraseña recién creada (§1.2).

(**Captura CLI-01**: pantalla **Aceptar invitación** del Portal de clientes abierta desde el enlace del correo; mostrar el título **Aceptar invitación**, el texto con la organización invitada y el correo invitado, los campos **Nombre completo** y **Nueva contraseña** vacíos o sin mostrar el contenido y el botón **Aceptar invitación**; pie sugerido: *«Aceptación de invitación al Portal de clientes: el usuario define su nombre y una contraseña de al menos 12 caracteres.»*; ocultar el token de la URL si se desea y tapar el correo real del invitado)

### 1.2 Iniciar sesión

1. Entrá al inicio de `https://med.origen.ar` y tocá el botón de arriba a la derecha **Portal Cliente**.
2. Se abre el Portal de clientes. Si todavía no iniciaste sesión, vas a ver directamente la pantalla **Ingresar al portal de clientes**; si ya entraste a alguna vista pública del portal sin sesión, tocá el botón/enlace **Iniciar sesión** de arriba a la derecha (en pantallas chicas está dentro del menú desplegable).
3. Completá **Correo electrónico** y **Contraseña** y pulsá el botón **Ingresar** (en la pantalla de login el botón dice **Ingresar**; **Iniciar sesión** es el enlace del encabezado que te lleva hasta esa pantalla). Hay límite de intentos: si fallan, se muestra un mensaje de error genérico.
4. Si olvidaste la contraseña, tocá el enlace **Olvidé mi contraseña** debajo del formulario (§1.3).

(**Captura CLI-02**: pantalla **Ingresar al portal de clientes** del Portal de clientes; mostrar el título, los campos **Correo electrónico** y **Contraseña** con la contraseña vacía, el botón **Ingresar**, el enlace **Olvidé mi contraseña** y la URL visible del navegador; pie sugerido: *«Pantalla de acceso al Portal de clientes de Origen Salud.»*)

### 1.3 Olvidé mi contraseña y restablecimiento

1. En la pantalla **Ingresar al portal de clientes** tocá **Olvidé mi contraseña**. Se abre la pantalla **Recuperar contraseña**.
2. Escribí tu dirección en **Correo electrónico** y pulsá **Enviar enlace**. Por seguridad la respuesta es siempre genérica: «Si la cuenta existe, enviamos un correo con instrucciones para recuperar la contraseña.» (no confirma si el email está registrado).
3. Si el usuario existe, llega un correo con un enlace de restablecimiento de un solo uso. Abrilo: se abre la pantalla **Nueva contraseña**. Escribí la nueva contraseña (mínimo 12 caracteres) en el campo **Nueva contraseña** y pulsá **Guardar contraseña**.
4. Al terminar aparece el aviso «Contraseña actualizada. Ingrese nuevamente.» y podés volver a **Ingresar al portal de clientes** (si hace falta, desde `https://med.origen.ar` → **Portal Cliente**).

(**Captura CLI-03**: pantalla **Recuperar contraseña** del Portal de clientes abierta desde el enlace **Olvidé mi contraseña**; mostrar el título **Recuperar contraseña**, el campo **Correo electrónico** con un email ficticio y el botón **Enviar enlace**; pie sugerido: *«Recuperación de contraseña: el portal envía un enlace de un solo uso al correo registrado sin revelar si la cuenta existe.»*)

### 1.4 Cerrar sesión

- En el encabezado superior derecho del Portal de clientes tocá el botón **Cerrar sesión** (en pantallas chicas está dentro del menú desplegable del ícono de tres líneas). Cierra la sesión del portal y vuelve a la vista pública del portal.

---

## 2. Inicio y organización

### 2.1 Inicio

- Después de iniciar sesión (o al tocar **Inicio** en el menú lateral), se abre la pantalla principal del portal con la organización activa y el menú de secciones disponibles para tu rol.

(**Captura CLI-04**: pantalla **Inicio** del Portal de clientes después de ingresar; mostrar el menú lateral con las opciones visibles para el usuario, la organización activa y el contenido principal de bienvenida; pie sugerido: *«Inicio del Portal de clientes: organización activa y accesos disponibles según el rol del usuario.»*; tapar correos reales)

### 2.2 Mi organización

1. En el menú lateral izquierdo tocá **Mi organización**. Se abre la pantalla **Datos de la organización**.
2. En la parte superior ves tarjetas de solo lectura con **Razón social**, **Nombre visible**, **Identificador fiscal** y **País**.
3. Si tu rol tiene permiso de edición (`org.update`, que tienen `organization_owner` y `organization_admin`), vas a ver el formulario **Actualizar datos**: podés modificar **Razón social** (obligatoria), **Nombre visible** e **Identificador fiscal** y pulsar **Guardar**.
4. Más abajo, si pertenecés a más de una organización, está el bloque **Organizaciones disponibles**: cada organización tiene un botón para pasar a usarla como activa. Tocá ese botón para cambiar el contexto sobre el que trabajás (servicios, credenciales, etc.).
5. **Importante:** desde esta pantalla **no se crea una organización nueva**. La opción **Organizaciones** del panel interno de Administración (`https://med.origen.ar` → botón **Gestión**) crea organizaciones de colaboradores editoriales, no clientes. El alta inicial de una organización cliente la realiza Origen Salud de forma autorizada.

(**Captura CLI-05**: pantalla **Datos de la organización** abierta desde **Mi organización**; mostrar las tarjetas de datos, el formulario **Actualizar datos** con el botón **Guardar** si el rol lo permite, y la sección **Organizaciones disponibles** si el usuario pertenece a más de una; pie sugerido: *«Datos de la organización cliente y selección de organización activa; el alta inicial la realiza Origen Salud.»*; tapar identificadores fiscales reales)

---

## 3. Usuarios y permisos

Requiere permiso de lectura de miembros (`member.read`, presente en `organization_owner`, `organization_admin`, `technical_admin` y `developer`). Para invitar, cambiar roles o revocar se necesita además el permiso correspondiente (`member.invite`, `member.update`, `member.revoke`), que en la matriz estándar tienen únicamente `organization_owner` y `organization_admin`.

1. En el menú lateral izquierdo tocá **Usuarios y permisos**.
2. En la tabla de miembros ves las columnas **Correo electrónico**, **Nombre completo**, **Rol**, **Estado** y **Acciones**. En **Rol** se ve el código del rol (por ejemplo `organization_owner`, `organization_admin`, `technical_admin`, `developer` o `viewer`).
3. Para **invitar a una persona** (si tenés `member.invite`), usá el bloque **Invitar miembro**:
   - Completá **Correo electrónico**.
   - Elegí en el selector **Rol** una de las opciones asignables: `organization_admin` (**Administrador de organización**), `technical_admin` (**Administrador técnico**), `developer` (**Desarrollador**) o `viewer` (**Observador**).
   - Pulsá el botón **Invitar miembro**. La invitación queda registrada y se envía el correo al invitado.
4. Para **cambiar el rol** de un miembro (con `member.update`): en su fila elegí el nuevo rol en el selector y pulsá **Guardar rol**.
5. Para **revocar el acceso** de un miembro (con `member.revoke`): pulsá **Revocar** en su fila. Por protección del sistema no podés cambiar el rol ni revocar al responsable principal (el badge de **Rol** muestra el código `organization_owner` literalmente), ni actuar sobre vos mismo desde esas acciones.
6. La tabla **Invitaciones** (columnas **Correo electrónico**, **Rol**, **Estado**, **Vencimiento**) muestra las invitaciones enviadas y su estado, pero **no tiene botón de reenvío** en esta pantalla: si venció o falló el envío, volvé a invitar con el formulario **Invitar miembro** según lo permita el sistema, o contactá a soporte.

**Qué puede hacer cada rol estándar en la práctica (resumen útil):**

| Rol en el portal | Etiqueta habitual | Invita usuarios | Pide servicios | Ve **Credenciales API** y qué hace ahí |
|---|---|---|---|---|
| `organization_owner` | Owner de organización | Sí | Sí | **No ve** el ítem en el menú |
| `organization_admin` | Administrador de organización | Sí | Sí | **No ve** el ítem en el menú |
| `technical_admin` | Administrador técnico | No | No | **Sí**: ve y puede **crear**, **rotar** y **revocar** credenciales |
| `developer` | Desarrollador | No | No | **Sí**: solo consulta la tabla (no crea, rota ni revoca) |
| `viewer` | Observador | No | No | **No ve** el ítem en el menú |

(**Captura CLI-06**: pantalla **Usuarios y permisos** del Portal de clientes abierta con una cuenta `organization_owner` o `organization_admin`; mostrar la tabla de miembros con sus roles, el formulario **Invitar miembro** con los campos **Correo electrónico** y **Rol** y su botón, y la tabla **Invitaciones**; pie sugerido: *«Usuarios y permisos del Portal de clientes: invitación de miembros, cambio de rol y revocación según permisos.»*; tapar correos reales)

---

## 4. Solicitud de servicios

### 4.1 Crear solicitud

1. En el menú lateral izquierdo tocá **Mis servicios** (abre la pantalla **Servicios y habilitaciones**). Crear solicitudes requiere permiso `service.request` (lo tienen `organization_owner` y `organization_admin`).
2. Arriba ves **Modalidades comerciales** (con las modalidades **Precio público**, **Desde un importe** y **Cotización personalizada**) y el bloque **Catálogo verificado**, que lista los servicios disponibles con su código y nombre. Ese catálogo es informativo/técnico: los productos y precios comerciales se gestionan en Invoice Ninja y no se copian en esta pantalla.
3. En el bloque **Solicitar servicios** (bajada: «La solicitud no habilita accesos. Requiere revisión humana.») seleccioná los servicios que necesitás en las casillas correspondientes.
4. Escribí una aclaración opcional en **Nota** y pulsá **Enviar solicitud**. Al terminar aparece un mensaje de confirmación con la referencia (`SR-...`).

(**Captura CLI-07**: pantalla **Servicios y habilitaciones** abierta desde **Mis servicios**, con la parte de **Catálogo verificado** y el bloque **Solicitar servicios**; mostrar las casillas de servicios, el campo **Nota** y el botón **Enviar solicitud**; pie sugerido: *«Solicitud de servicios desde el Portal de clientes: requiere revisión humana y no habilita accesos por sí sola.»*)

### 4.2 Seguimiento, respuesta y cancelación

1. En la misma pantalla **Mis servicios**, bajá a la tabla **Solicitudes** (columnas de identificador/referencia, estado y fecha según el listado) y abrí el detalle de la solicitud que quieras seguir.
2. Se abre la pantalla **Detalle de solicitud**, con el aviso «La aprobación comercial no habilita accesos ni implica factura pagada.» y el bloque **Servicios solicitados** con los ítems pedidos.
3. Mirá el **Estado**:
   - `submitted` → **Enviada**
   - `under_review` → **En evaluación**
   - `additional_information_required` → **Requiere información adicional**
   - `approved` → **Aprobada**
   - `rejected` → **Rechazada**
   - `cancelled` → **Cancelada**
   - (En registros históricos anteriores también pueden verse las etiquetas **Recibida**, **Requiere información** o **Convertida**.)
4. **Si te piden información:** cuando el estado es **Requiere información adicional**, aparece el bloque **Información solicitada** con la pregunta de Operaciones. Escribí tu texto en **Su respuesta** y pulsá **Enviar respuesta**. Después del envío, Operaciones revisa tu respuesta y pasa la solicitud a evaluación o a decisión.
5. **Si necesitás cancelar:** mientras la solicitud esté en un estado cancelable, usá el botón **Cancelar solicitud** y confirmá con **Confirmar cancelación**.
6. En el bloque de **Historial** ves los eventos cronológicos. Las notas internas del equipo de Operaciones no se muestran: aparece la leyenda «Las notas internas no son visibles aquí.».

(**Captura CLI-08**: pantalla **Detalle de solicitud** abierta desde la tabla **Solicitudes** en **Mis servicios**, con la solicitud en estado **Requiere información adicional** para mostrar la acción de respuesta; mostrar la referencia, el estado, **Servicios solicitados**, el bloque **Información solicitada** con el campo **Su respuesta** y el botón **Enviar respuesta**, y el comienzo del historial; pie sugerido: *«Detalle de una solicitud de servicios: estado traducido, servicios pedidos y respuesta a información solicitada.»*)

---

## 5. Credenciales API

Esta sección depende de permisos específicos de credenciales (`credential.read`, `credential.create`, `credential.rotate`, `credential.revoke`), **no** de ser superadministrador ni de ser el responsable (`owner`) de la organización:

- Para que la opción **Credenciales API** aparezca en el menú lateral necesitás `credential.read`. En los roles estándar la tienen **Administrador técnico** (`technical_admin`) y **Desarrollador** (`developer`). Ni `organization_owner` ni `organization_admin` ven ese ítem salvo que tengan otro permiso adicional otorgado.
- Para **crear, rotar o revocar** necesitás `credential.create`, `credential.rotate` o `credential.revoke` respectivamente. Entre los roles estándar **solo el rol `technical_admin` (Administrador técnico)** los tiene. Un usuario con rol **Desarrollador** entra, ve la tabla y no dispone de botones de modificación.

**Pasos con un usuario `technical_admin` (Administrador técnico):**

1. Entrá al portal desde `https://med.origen.ar` → **Portal Cliente** (si aún no tenés sesión, ingresá con **Correo electrónico**, **Contraseña** y el botón **Ingresar**).
2. En el menú lateral izquierdo tocá **Credenciales API**. Se abre la pantalla **Credenciales de API**.
3. Verificá que arriba figure la organización correcta (la credencial toma automáticamente como institución el nombre de la **organización activa**; si tenés varias, cambiala primero desde **Mi organización**).
4. Para **crear una credencial** (con `credential.create`): pulsá el botón **Crear credencial** (junto a la explicación «Se crea una clave nueva con el nombre de la organización activa.»). El sistema genera un secreto aleatorio de **64 caracteres hexadecimales** (no empieza con `org_`).
5. Aparece arriba el bloque **Clave generada** con la etiqueta **Clave API** y el aviso «Copiá esta clave ahora: se muestra una sola vez y no podrá volverse a consultar. Para obtener otra, rotá la credencial.». **Copiala y guardala en un gestor seguro antes de navegar a otra pantalla o recargar:** por seguridad contra doble envío, la respuesta no conserva el secreto para volver a mostrarlo.
6. En la tabla **Credenciales de la organización** ves tus credenciales con las columnas **ID** (número interno con `#`), **Institución**, **Estado** (**Activa** o **Revocada**), **Creada**, **Rotada**, **Revocada** y **Acciones** (con los botones **Rotar** y **Revocar** cuando tenés permiso y la credencial está activa). La tabla **no muestra el secreto ni su prefijo**.
7. Sobre el guardado del secreto: según la configuración del servidor (`ApiKeyHash::enabled()` y migración de hash aplicada), el sistema guarda solo prefijo y hash con pepper, o bien el valor en formato legado con un aviso visible de limitaciones en la misma pantalla. En **ambos casos**, la interfaz **nunca vuelve a mostrar la clave completa** después de la pantalla de creación o rotación: si la perdés, usá **Rotar** para generar una nueva e invalidar la anterior.
8. **Rotar:** pulsá **Rotar** en la fila de la credencial activa que quieras renovar. Se genera un secreto nuevo de 64 hex que se muestra **una sola vez** en el bloque **Clave generada**; el anterior deja de servir según la lógica de rotación del servidor.
9. **Revocar:** pulsá **Revocar** en la fila correspondiente. El estado pasa a **Revocada** y la clave deja de aceptarse.

> **Importante sobre la demo pública:** las claves `org_demo_...` que se entregan por correo desde la Solicitud de Servicios pública del sitio **no** son las de esta pantalla: son claves de prueba de 10 días gestionadas aparte. Las credenciales de esta sección son de 64 caracteres hexadecimales y requieren además que la organización tenga la habilitación técnica vigente del servicio para consumir la API (ver el manual administrativo).

(**Captura CLI-09**: pantalla **Credenciales de API** abierta desde **Credenciales API** en el menú lateral con un usuario de rol **Administrador técnico**; mostrar el botón **Crear credencial** con su texto aclaratorio y la tabla **Credenciales de la organización** con columnas **ID**, **Institución**, **Estado**, **Creada**, **Rotada**, **Revocada** y los botones **Rotar** y **Revocar**; pie sugerido: *«Pantalla de credenciales API del Portal de clientes: visible para roles con permiso de lectura de credenciales; solo el administrador técnico crea, rota y revoca.»*)

(**Captura CLI-10**: bloque **Clave generada** que aparece arriba en la pantalla **Credenciales de API** inmediatamente después de pulsar **Crear credencial**; mostrar el título **Clave generada**, el aviso de que la clave se muestra una sola vez y la etiqueta **Clave API**, con la clave misma **tapada u oculta** para la documentación; pie sugerido: *«La clave generada se muestra una única vez al crearla o rotarla: hay que copiarla y guardarla antes de salir.»*; ocultar siempre la clave completa)

---

## 6. Facturación y pagos

El acceso a facturación se hace desde el menú lateral izquierdo tocando **Facturación y pagos**, que abre una acción directa en una pestaña nueva:

1. Si la organización está vinculada activamente con un cliente de Invoice Ninja y ese vínculo permite obtener un enlace de acceso directo, el portal **redirige directamente al portal nativo de facturación de Invoice Ninja** en la pestaña nueva (sin volver a pedir contraseña en Invoice Ninja). Las facturas, comprobantes y pagos se gestionan allí (fuente comercial: `https://gestion.origen.ar`).
2. Si **no** hay enlace directo disponible (por ejemplo, la organización todavía no está vinculada, la consulta falla o la empresa en Invoice Ninja exige usuario y contraseña), el portal muestra en cambio la pantalla interna **Facturación y pagos** con el texto explicativo correspondiente (por ejemplo el aviso de que el portal solicita usuario y contraseña) y el botón **Abrir portal de facturación**.
3. Ese botón abre también en una pestaña nueva la dirección general del portal de facturación, sin transmitir la sesión del Portal de clientes. Si el servidor no tiene configurada la URL de facturación, se muestra un aviso indicando que el enlace todavía no está configurado.

(**Captura CLI-11**: pantalla interna **Facturación y pagos** del Portal de clientes, vista cuando el acceso directo redirige a la vista con aviso; mostrar el título **Facturación y pagos**, el texto aclaratorio y el botón **Abrir portal de facturación**; pie sugerido: *«Acceso a facturación: el portal enlaza al sistema de facturación externo sin almacenar importes ni emitir facturas propias.»*)

---

## 7. Soporte

Desde el menú lateral izquierdo tocá **Soporte**:

- **Si el servidor tiene configurada la dirección del centro de soporte externo**, el propio ítem del menú **Soporte** lo abre directamente en una **pestaña nueva**.
- **Si no tiene esa URL externa configurada**, se abre la pantalla interna **Soporte** del Portal de clientes, que combina distintos canales según la configuración activa del servidor:
  - **Portal de Soporte (Acceso directo SSO):** tarjeta con el botón **Abrir Soporte**, que inicia sesión único hacia FreeScout con tu organización activa, sin volver a escribir contraseña. Se muestra cuando está habilitado el SSO de FreeScout.
  - **Mis tickets de soporte y Nuevo ticket de soporte:** cuando está habilitada la integración con FreeScout, ves a la izquierda la lista **Mis tickets de soporte** (con número, estado y asunto). Al tocar un ticket se despliegan sus mensajes y el formulario **Responder** (botón **Enviar respuesta**). A la derecha está el formulario **Nuevo ticket de soporte**, con los campos **Asunto** y **Mensaje** y el botón **Crear ticket** (se envía con tu cuenta autenticada).
  - **Centro de soporte:** tarjeta con el enlace/botón **Centro de soporte**, que abre la mesa de ayuda en una pestaña nueva sin transmitir la sesión (si no está disponible, muestra el aviso de usar el formulario de contacto).
  - **Información y contacto directo:** bloques **Cómo solicitar asistencia**, **¿Qué tipo de consultas podés realizar?** y **Seguimiento de solicitudes**, además de las tarjetas de enlace **Formulario de contacto** (abre el formulario público del sitio de Origen Salud) y Documentación técnica.

> **Advertencia que debés respetar siempre:** «No incluyas contraseñas, API Keys ni otros datos confidenciales en los mensajes de soporte.»

(**Captura CLI-12**: pantalla interna **Soporte** del Portal de clientes, con la sección de tickets habilitada; mostrar el título **Soporte**, el listado **Mis tickets de soporte** (o su estado vacío) y el formulario **Nuevo ticket de soporte** con **Asunto**, **Mensaje** y el botón **Crear ticket**; pie sugerido: *«Pantalla de soporte del Portal de clientes con consulta y creación de tickets cuando la integración está habilitada.»*; usar asuntos ficticios y sin claves ni contraseñas)

---

## 8. Problemas frecuentes

| Problema | Causa probable | Acción desde la interfaz |
|---|---|---|
| El enlace de invitación dice que no es válido o venció | El enlace venció, ya fue usado o está mal copiado | Pedí a un responsable (`organization_owner`) o administrador de organización (`organization_admin`) que te envíe una nueva invitación desde **Usuarios y permisos** |
| Acepté la invitación pero no entré al portal | Es el comportamiento previsto: la aceptación no inicia sesión automáticamente | En la pantalla **Ingresar al portal de clientes** ingresá **Correo electrónico** y **Contraseña** y pulsá **Ingresar** |
| No veo el formulario **Invitar miembro** | Mi rol no tiene `member.invite` (por ejemplo soy `technical_admin`, `developer` o `viewer`, o entré sin membresía activa) | Pedírselo al responsable o a un administrador de organización; verificar en **Mi organización** cuál es la organización activa |
| No veo **Credenciales API** en el menú lateral | Mi rol no tiene `credential.read` (`organization_owner`, `organization_admin` y `viewer` no lo tienen por defecto) | Pedir a la persona con rol **Administrador técnico** que gestione la clave, o que un administrador evalúe el rol adecuado |
| Entro a **Credenciales API** pero no hay botón **Crear credencial** ni **Rotar** | Tengo `credential.read` (por ejemplo rol **Desarrollador**) pero no permisos de creación/rotación | Pedir a un miembro con rol **Administrador técnico** que cree o rote la credencial |
| Perdí la clave API recién creada | La interfaz no vuelve a mostrar el secreto | Pedir a un usuario con permiso `credential.rotate` (rol **Administrador técnico**) que pulse **Rotar** y guarde la nueva clave en un gestor seguro |
| La solicitud sigue en «Requiere información adicional» después de responder | La respuesta queda registrada, pero Operaciones debe revisarla y cambiar el estado | Verificar en el historial del detalle que figure tu respuesta y esperar la revisión de Operaciones |
| Al tocar **Facturación y pagos** me pide contraseña o veo un aviso | La organización aún no está vinculada o la empresa en Invoice Ninja exige credenciales propias | Ingresar con las credenciales del portal de facturación si las tenés, o contactar a Cobranza/soporte |
| Al tocar **Soporte** se abre otra pestaña | El servidor tiene configurada la URL del centro de soporte externo | Es el comportamiento esperado: continuá la gestión en esa pestaña |
