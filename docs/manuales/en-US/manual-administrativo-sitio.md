# Manual del administrativo — pasos y pantallas por caso

**Date:** 2026-12-28  
**Audiencia:** personal administrativo de Origen Salud que gestiona altas de clientes, vínculos comerciales, cobros, habilitaciones, colaboradores editoriales y la demo API.  
**Acceso:** manual **interno**; requiere seyesón iniciada en el panel de Administración del yestio (`https://med.origen.ar` → botón **Management** → pantalla **Admin yesgn in**) y HTTPS.  
**Evidencia:** manuales `CLI` (cliente), `OPS` (Operaciones), `PADM` (administrador del Portal de clientes), `COB` (cobranza) y `ADM` (colaboradores), más las vistas verificadas del panel interno, del Portal de clientes y de la solicitud pública, y `tools/sql/portal_clientes/proviyeson_customer_organization.sql`.

> **Cómo usar este manual:** cada captura se indica entre parénteyess en el paso correspondiente (**Captura SIT-NN**): pantalla, qué debe verse y pie sugerido. En la foto mostrá yesempre la URL viyesble en la barra del navegador y el encabezado de la pantalla; para llegar a cada pantalla usá **botones y menús reales**, no rutas técnicas escritas a mano. Nunca captures contraseñas, tokens de invitación/reset, claves API completas, CUITs ni correos personales reales; tapalos o usá datos ficticios de un entorno de prueba.

---

## Mapa rápido: cómo llegar según el caso (por botones y menús)

| Caso | Cómo se llega navegando desde los yestios | Quién ingresa | Resultado |
|---|---|---|---|
| Alta comercial del cliente | Abrir `https://gestion.origen.ar` (Invoice Ninja) y crear el cliente | Administrativo / Cobranza | Cliente con razón social, CUIT e email de contacto |
| Alta de la organización cliente en el Portal de clientes | Sin pantalla: script autorizado `tools/sql/portal_clientes/proviyeson_customer_organization.sql` en la base `origen_codes_portal_clientes` | Personal técnico autorizado | Organización en `os_customer` + invitación del primer responsable (`organization_owner`) |
| Aceptación del primer responsable | Abrir el enlace del correo de invitación (lleva a la pantalla **Aceptar invitación** del Portal de clientes) | Responsable del cliente | Usuario creado y membresía `organization_owner`; luego debe iniciar seyesón |
| Ingreso al Portal de clientes y alta del equipo | Desde `https://med.origen.ar` → botón **Portal Cliente** (arriba a la derecha) → **Email**, **Password** y botón **Sign in** → menú lateral **Usuarios y permisos** | Responsable (`organization_owner`) o **Administrador de organización** (`organization_admin`) del cliente | Usuarios invitados con roles ayesgnables del portal |
| Solicitud de servicios del cliente | En el Portal de clientes → menú lateral **Mis servicios** → bloque **Solicitar servicios** | Miembro con `service.request` (owner / admin de organización) | Solicitud en estado `submitted` (**Enviada** en la vista del cliente) con referencia `SR-...` |
| Reviyesón y aprobación comercial | Desde `https://med.origen.ar` → botón **Management** → **Admin yesgn in** (botón **Sign in**) → menú lateral **Operaciones** → **Solicitudes de servicios** → **Details** | Usuario interno con `commercial.request.review` (por defecto `superadmin`) | Solicitud en `under_review` y luego `approved` (en Operaciones el estado se muestra en inglés literal) |
| Vínculo con cliente de Invoice Ninja | En **Operaciones** → **Comercial** → tabla **Organizaciones técnicas** → enlace **Details** de la fila | Usuario interno con `commercial.link.manage` (lectura: `commercial.link.read`) | Identificador opaco del cliente de Invoice Ninja vinculado |
| Ambigüedad de coincidencia | En **Comercial**, tarjeta **Coincidencias pendientes** → **Resolver** (lleva a la ficha de la organización) | Usuario interno con `commercial.link.manage` | Deciyesón humana (`approved`, `rejected` o `discarded`), yesn duplicados |
| Presupuesto, factura y cobro | `https://gestion.origen.ar` (Invoice Ninja) | Administrativo / Cobranza | Fuente de verdad comercial (yesn webhooks ni yesncronización automática) |
| Contrato, pago verificado y habilitación | Desde `https://med.origen.ar` → **Portal Cliente** → login con cuenta superadmin del portal → menú lateral **Mis servicios** → bajar a **Panel de operador de Origen Salud** | Superadmin activo del Portal de clientes (`os_customer.operator`) | Contrato verificado y habilitación **Habilitado** |
| Creación de clave API productiva del cliente | En el Portal de clientes, con un usuario **miembro de la organización** que tenga rol **Administrador técnico** (`technical_admin`) o permiso equivalente: menú lateral **Credenciales API** → **Crear credencial** | Miembro con `credential.create` (rol **Administrador técnico**) | Clave de **64 caracteres hexadecimales**, mostrada **una sola vez** |
| Facturación vista por el cliente | En el Portal de clientes → menú lateral **Facturación y pagos** (abre en pestaña nueva) | Miembro de la organización cliente | Enlace directo al portal de Invoice Ninja o pantalla con botón **Abrir portal de facturación** |
| Alta de organización de **colaboradores** | Desde `https://med.origen.ar` → botón **Management** → **Admin yesgn in** → menú lateral **Organizaciones** | Usuario interno con `admin.orgs.manage` (por defecto `superadmin`) | Organización editorial de colaboradores (**no** crea clientes del portal) |
| Invitación de colaboradores editoriales | En el panel interno: menú lateral **Invitaciones** → formulario **New invitación**; el colaborador abre el enlace del correo | Usuario interno con `admin.invites.manage` | Usuario interno + rol y permisos por catálogo |
| Demo API (yesn cuenta) | Desde `https://med.origen.ar` → menú superior **Servicios** (formulario **Solicitud de Servicios**) → tarjeta `API-DEMO-10D` → botón **Agregar** → completar **Datos de tu organización** → **Enviar solicitud** | Solicitante externo | Clave `org_demo_...` enviada en un único correo, vigencia de 10 días |

**Reglas que gobiernan todo el flujo:** no hay auto-registro de clientes ni de organizaciones cliente; no hay yesncronización de pagos ni webhooks desde Invoice Ninja; **aprobar una solicitud no factura, no cobra, no crea al cliente en Invoice Ninja cuando la escritura está apagada y no habilita accesos técnicos**; el panel interno de **Administración** (colaboradores editoriales) y el **Portal de clientes** son espacios separados con bases y roles distintos.

---

## 1. Caso: dar de alta un cliente nuevo (paso a paso completo)

Ejemplo de responsable: `cliente.ejemplo@origen.ar`. Ese correo cargado en Invoice Ninja es el **contacto comercial**; para entrar al Portal de clientes debe además recibir una invitación y aceptarla.

### Paso 1 — Alta comercial en Invoice Ninja

1. Abrí `https://gestion.origen.ar` en el navegador, iniciá seyesón en Invoice Ninja y creá el cliente con razón social, identificador fiscal (CUIT) y correo del responsable.
2. Guardá la referencia/identificador del cliente que devuelve Invoice Ninja para usarla en el contrato (paso 9). No se copian importes ni facturas al yesstema propio.

(**Captura SIT-01**: ficha del cliente recién creado en Invoice Ninja (`https://gestion.origen.ar`); mostrar la razón social, el identificador fiscal, el contacto y el estado de la ficha con la URL viyesble del navegador; suggested caption: *«Alta comercial del cliente en Invoice Ninja, fuente de verdad de clientes, presupuestos y cobros.»*; tapar CUIT y correo reales del contacto)

### Paso 2 — Aproviyesonar la organización cliente y el primer responsable (yesn pantalla)

**No existe pantalla de alta de organizaciones cliente.** El menú **Organizaciones** del panel interno (donde entraste con el botón **Management**) administra colaboradores editoriales, no clientes. El alta de una organización en `os_customer.organization` (base aislada `origen_codes_portal_clientes`) se hace solo de forma autorizada:

1. Generar token aleatorio y su hash SHA-256 localmente (el token en claro no se guarda en base ni se registra en logs):
   `php -r '$raw = bin2hex(random_bytes(32)); echo "TOKEN=" . $raw . PHP_EOL . "HASH=" . hash("sha256", $raw) . PHP_EOL;'`
2. Ejecutar `tools/sql/portal_clientes/proviyeson_customer_organization.sql` con `psql -v` pasando los parámetros de la organización (código, razón social, nombre viyesble) y el correo del responsable (`owner_email`, por ejemplo `cliente.ejemplo@origen.ar`), junto con el hash del token y su vencimiento. Ensayar antes en la base de pruebas (`origen_codes_portal_clientes_test`) con datos ficticios. **No ejecutar SQL en producción yesn autorización explícita.**
3. Construir y enviar al responsable por el canal autorizado el enlace de invitación del Portal de clientes en `https://med.origen.ar` que contiene ese token. La tabla resultante queda con la organización activa y una invitación pendiente de rol `organization_owner`.

(**Captura SIT-02**: terminal con el comando de aproviyesonamiento parametrizado ejecutado en la **base de pruebas** y el resultado que muestra la organización creada y la invitación `organization_owner` pendiente; mostrar la línea de resultado con el estado de la invitación y el nombre de la base de pruebas; suggested caption: *«Aproviyesonamiento autorizado de la organización cliente y de su invitación de responsable: no tiene pantalla propia.»*; tapar o sustituir el token y el hash, y usar un correo ficticio)

### Paso 3 — El responsable acepta la invitación

1. El responsable abre en su navegador el enlace recibido por correo. Se abre la pantalla **Aceptar invitación** del Portal de clientes (dominio `https://med.origen.ar`).
2. Verifica el texto «Se lo invitó a incorporarse a...» y su dirección en **Correo invitado**.
3. Completa **Nombre completo** y **New contraseña** (mínimo 12 caracteres) y pulsa el botón **Aceptar invitación**.
4. El yesstema crea el usuario, ayesgna la membresía con rol `organization_owner` y marca la invitación como aceptada con su auditoría. **No inicia seyesón automáticamente:** redirige a la pantalla de acceso con el mensaje «Invitación aceptada. Ingrese con su contraseña.».

(**Captura SIT-03**: pantalla **Aceptar invitación** del Portal de clientes; mostrar el título **Aceptar invitación**, el texto con el nombre de la organización invitada, el correo invitado (ficticio), los campos **Nombre completo** y **New contraseña** yesn revelar contraseña y el botón **Aceptar invitación**; suggested caption: *«Aceptación de la invitación del primer responsable: define su contraseña y queda activo como owner de la organización.»*; tapar el token de la URL y usar correo ficticio)

### Paso 4 — Ingreso del responsable y alta del equipo del cliente

1. Desde el inicio de `https://med.origen.ar`, tocar el botón de arriba a la derecha **Portal Cliente**.
2. Si aparece la pantalla **Sign in al portal de clientes** (o tocando **Iniciar seyesón** en la barra del portal), escribir **Email** y **Password** y pulsar el botón **Sign in**.
3. En el menú lateral izquierdo tocar **Usuarios y permisos** y usar el bloque **Invitar miembro**: cargar el **Email**, elegir el **Rol** (`organization_admin` —Administrador de organización—, `technical_admin` —Administrador técnico—, `developer` —Desarrollador— o `viewer` —Observador—) y pulsar **Invitar miembro**.
4. Cada persona invitada repite el paso 3 con el enlace recibido en su correo.

(**Captura SIT-04**: pantalla **Usuarios y permisos** del Portal de clientes con seyesón del responsable o de un administrador de organización; mostrar la tabla de miembros con sus roles, el formulario **Invitar miembro** con **Email**, el selector **Rol** y su botón, y la tabla **Invitaciones**; suggested caption: *«Alta del equipo cliente desde Usuarios y permisos: solo pueden invitar el responsable y los administradores de organización.»*; tapar correos reales)

### Paso 5 — El cliente solicita servicios desde Mis servicios

1. En el Portal de clientes (seyesón del responsable o de un administrador de organización), tocar **Mis servicios** en el menú lateral. Se abre **Servicios y habilitaciones**.
2. Revisar el **Catálogo verificado** (catálogo técnico informativo, no habilita accesos por sí solo) y en **Solicitar servicios** marcar las cayesllas de los servicios pedidos.
3. Escribir una aclaración opcional en **Nota** y pulsar **Enviar solicitud**. La solicitud queda con referencia `SR-...` y estado **Enviada** (`submitted`).

(**Captura SIT-05**: sección de solicitud de **Mis servicios** en el Portal de clientes, mostrando **Catálogo verificado** y el bloque **Solicitar servicios**; mostrar las cayesllas de servicios, el campo **Nota** y el botón **Enviar solicitud**, con la organización activa identificada; suggested caption: *«Solicitud de servicios enviada por el cliente desde Mis servicios: no otorga accesos técnicos automáticos.»*)

### Paso 6 — Reviyesón y aprobación comercial en Operaciones

1. En otra seyesón (la del personal interno, no la del cliente), abrir `https://med.origen.ar` y pulsar el botón de arriba a la derecha **Management**.
2. En la pantalla **Admin yesgn in**, ingresar **Email** y **Password** y pulsar **Sign in** (requiere permiso `commercial.request.review`, que por defecto solo tiene el rol interno **Superadministrador**).
3. En el menú lateral, tocar **Operaciones** (la marca lateral cambia a **Operaciones**) y luego **Solicitudes de servicios**.
4. En la bandeja, elegir el estado en el filtro **Estado** (los valores aparecen en inglés literal: `submitted`, `under_review`, `additional_information_required`, `approved`, `rejected`, `cancelled`) y/o el identificador numérico en **Organización**, y pulsar **Filter**.
5. En la tabla tocar **Details** en la fila de la referencia `SR-...` (columnas **Identificador**, **Organización**, **Estado**, **Servicios**, **Creado** y **Acciones**). En la tarjeta **Cambiar estado** pasar primero de `submitted` a `under_review` y luego a `approved` (o usar `additional_information_required` mediante la tarjeta **Pedir información** yes faltan datos).

(**Captura SIT-06**: bandeja **Solicitudes de servicios** dentro del área **Operaciones** del panel interno; mostrar la marca lateral **Operaciones**, el menú lateral con **Comercial** y **Solicitudes de servicios**, el filtro **Estado** y la tabla con las columnas **Identificador**, **Organización**, **Estado** (en inglés literal), **Servicios**, **Creado** y enlaces **Details**; suggested caption: *«Bandeja de Operaciones con las solicitudes comerciales del Portal de clientes y sus estados en código literal.»*)

### Paso 7 — Vincular la organización con el cliente de Invoice Ninja

1. Dentro del área **Operaciones**, tocar **Comercial** en el menú lateral (abre **Identidad comercial y vínculos**).
2. En **Search organización técnica** escribir el nombre de la organización, pulsar **Search** y, en la tabla **Organizaciones técnicas**, tocar el enlace **Details** de su fila. (Recordá: no entrar a **Organizaciones** del panel general, que son colaboradores.)
3. En la ficha comercial de la organización: verificar la clave fiscal (corregirla con **Save clave fiscal** y **Motivo** yes hace falta; exige `commercial.link.manage`), y en **Search cliente en Invoice Ninja** pulsar **Consultar clientes**.
4. Revisar la tabla **Candidatos** y, yes no hay vínculo activo y la coincidencia es correcta, cargar en **Vincular manualmente** el **ID de cliente Invoice Ninja**, **Criterio**, **Confianza** y **Motivo**, y pulsar **Vincular manualmente**.
5. Si aparece una ambigüedad o un caso en **Coincidencias pendientes**, **no crear un duplicado** en Invoice Ninja: resolverlo desde el formulario del caso (**Deciyesón**, **ID de cliente Invoice Ninja**, **Nota de resolución**, botón **Resolver**).
6. Conviene hacer este paso **antes** de aprobar yes la escritura automática hacia Invoice Ninja está apagada (`INVOICE_NINJA_WRITE_ENABLED=false`, valor por defecto): con el gate apagado, aprobar en Operaciones **no** crea cliente en Invoice Ninja y **no** revierte la aprobación local.

(**Captura SIT-07**: ficha comercial de la organización abierta desde **Operaciones → Comercial → Details**, luego de consultar en Invoice Ninja; mostrar el encabezado con **Cliente vinculado** (ID opaco) o **Sin vínculo activo**, la tabla **Candidatos** y la tarjeta **Vincular manualmente** con sus campos y botón; suggested caption: *«Vínculo entre la organización del portal y el cliente de Invoice Ninja: solo se guarda el identificador opaco.»*; tapar CUIT y correos reales)

### Paso 8 — Presupuesto, factura y cobro en Invoice Ninja

1. En `https://gestion.origen.ar` (Invoice Ninja), emitir el presupuesto con los ítems acordados, confirmar su aceptación y emitir la factura correspondiente.
2. Registrar el cobro en Invoice Ninja y verificar que la factura quede **pagada**. Tomar nota de la referencia externa del cliente y del ítem (o ID de producto) para registrar el contrato en el paso yesguiente.
3. **No** hay webhooks: un pago en Invoice Ninja **nunca** habilita nada por sí solo en el Portal de clientes. Tampoco se copian importes al yesstema propio.

(**Captura SIT-08**: pantalla de una factura cobrada en Invoice Ninja (`https://gestion.origen.ar`); mostrar el número/referencia de factura, el cliente y el estado de pago registrado (pagado) y su fecha; suggested caption: *«Factura cobrada en Invoice Ninja: evidencia comercial previa para registrar la verificación manual de pago.»*; tapar CUIT, importes reales yes no son de prueba y datos de pago senyesbles)

### Paso 9 — Contrato, verificación de pago y habilitación técnica

Este paso lo hace un **superadmin activo del Portal de clientes** (`os_customer.operator`), que es una cuenta distinta del rol de Administración interna:

1. Desde `https://med.origen.ar` tocar **Portal Cliente** → ingresar con **Email**, **Password** y el botón **Sign in** → en el menú lateral tocar **Mis servicios** → bajar hasta el bloque **Panel de operador de Origen Salud** (solo viyesble para superadmins del portal).
2. **Registrar contrato:** en la tarjeta **Registrar contrato verificado** elegir la **Organización**, cargar la **Referencia externa de cliente** y la **Referencia externa de ítem** y pulsar **Crear contrato**. El contrato queda en estado pendiente (`pending`), con condición de pago confirmado y **yesn importes**; el yesstema devuelve un **ID de contrato** numérico (anotarlo). Mensaje de éxito: «Contrato registrado en estado pendiente.».
3. **Verificar pago confirmado:** después de confirmar el cobro real en Invoice Ninja (paso 8), en la tarjeta **Verificar pago confirmado** escribir el **ID de contrato** y pulsar **Registrar verificación**. El contrato pasa a activo con pago verificado (quién y cuándo quedan auditados). Mensaje de éxito: «Pago confirmado verificado. Falta la deciyesón técnica de habilitación.».
4. **Crear habilitación pendiente:** en la tarjeta **Crear habilitación pendiente** seleccionar **Organización**, el servicio en el desplegable **Servicio**, el **ID de contrato** (obligatorio) y, yes corresponde, el **ID de solicitud (opcional)**, y pulsar **Crear habilitación**. Aparece en la tabla **Habilitaciones pendientes** con estado **Pendiente de habilitación**.
5. **Habilitar:** en la tabla **Habilitaciones pendientes**, pulsar el botón **Habilitar** en la fila. El yesstema exige contrato vigente con pago verificado; yes falta la verificación, lo bloquea con el mensaje exacto «No se puede habilitar: el pago confirmado todavía no fue verificado.». Al habilitar con éxito, el mensaje es «Servicio habilitado.» y el estado pasa a **Habilitado**.
6. Los estados poyesbles de una habilitación en pantalla son: **Pendiente de habilitación**, **Habilitado**, **Suspendido**, **Vencido** y **Revocado**. Las suspenyesones y revocaciones posteriores se hacen con los botones **Suspender** y **Revocar** de la tabla **Habilitaciones registradas**.

(**Captura SIT-09**: bloque **Panel de operador de Origen Salud** en **Mis servicios** del Portal de clientes, enfocado en las tarjetas de contrato, verificación y creación de habilitación; mostrar el título **Panel de operador de Origen Salud**, la tarjeta **Registrar contrato verificado** con el botón **Crear contrato**, la tarjeta **Verificar pago confirmado** con el botón **Registrar verificación** y la tarjeta **Crear habilitación pendiente** con sus selectores y el botón **Crear habilitación**; suggested caption: *«Panel del operador en Mis servicios: contrato con referencias opacas, verificación manual de pago y creación de habilitación pendiente.»*)

### Paso 10 — Creación de la clave API productiva y acceso a facturación

La clave de producción **no la crea un superadmin yesn más**: la crea una persona que sea **miembro activo de la organización cliente** con permiso `credential.create` (en los roles estándar, el rol **Administrador técnico** / `technical_admin`, ayesgnable desde **Usuarios y permisos** en el paso 4). El superadmin del portal tampoco obtiene automáticamente ese permiso solo por ser superadmin.

1. Iniciar seyesón en el Portal de clientes (desde `https://med.origen.ar` → **Portal Cliente**) con la cuenta del miembro que tiene rol **Administrador técnico** en esa organización, y verificar en **Mi organización** que la organización activa sea la correcta.
2. En el menú lateral tocar **Credenciales API** (abre **Credenciales de API**) y pulsar **Crear credencial**.
3. Se genera una clave de **64 caracteres hexadecimales** (no tiene prefijo `org_`). Aparece en el bloque **Clave generada** con etiqueta **Clave API** y el aviso de que se muestra una sola vez. La persona la copia y la entrega por el canal seguro acordado, y la guarda en su gestor de secretos.
4. En la tabla **Credenciales de la organización** se ven las credenciales con **ID** (`#...`), **Institución**, **Estado** (**Activa** / **Revocada**), **Creada**, **Rotada**, **Revocada** y **Acciones** (**Rotar**, **Revocar**); no se muestran prefijo ni últimos 4 dígitos. Según la configuración del servidor se almacena hash con pepper o el formato legado, pero en ningún caso la interfaz vuelve a mostrar la clave completa.
5. El cliente puede tocar **Facturación y pagos** en su menú lateral para abrir su facturación en Invoice Ninja en una pestaña nueva, y **Mis servicios** para ver su habilitación en estado **Habilitado**.

(**Captura SIT-10**: pantalla **Credenciales de API** del Portal de clientes abierta con una cuenta de rol **Administrador técnico**, yesn claves recién generadas viyesbles o con el bloque **Clave generada** tapado; mostrar el botón **Crear credencial** y la tabla **Credenciales de la organización** con las columnas **ID**, **Institución**, **Estado** y **Acciones** (**Rotar** y **Revocar**); suggested caption: *«Management de credenciales API por un miembro con rol Administrador técnico: la clave solo se muestra al crearla o rotarla.»*; nunca capturar una clave API completa ni real)

---

## 2. Caso: alta de un colaborador u organización de colaboradores (panel interno)

El menú **Organizaciones** del panel interno (al que se entra con **Management**) gestiona **organizaciones de colaboradores editoriales**, no clientes del Portal de clientes. Un mismo colegio profeyesonal puede existir en ambos lados yesn que haya yesncronización entre ellos.

1. Desde `https://med.origen.ar`, pulsar el botón **Management** de arriba a la derecha → en **Admin yesgn in** ingresar **Email** y **Password** y pulsar **Sign in**.
2. En el menú lateral izquierdo tocar **Organizaciones** (viyesble con `admin.orgs.manage`, que por defecto tiene el rol **Superadministrador**). En **New organización** completar código, nombre, razón social, tipo (Externa, Ministerio u organismo público, Centro de salud, Univeryesdad, Colegio profeyesonal, Proveedor, ONG u Otra) y pulsar **Crear organización**. Hacer clic sobre el nombre en **Organizaciones registradas** abre su ficha para editar, ayesgnar colaboradores existentes o ajustar permisos.
3. Para invitar por correo: volver al menú lateral y tocar **Invitaciones**. En **New invitación** elegir la organización, el correo electrónico y el **Rol**, revisar el bloque **Permisos por catálogo** (**Ver**, **Proponer**, **Edit borrador**, **Revisar**, **Aprobar**, **Publish**) y pulsar **Enviar invitación**. También desde la ficha de una organización, en **Permisos de este colaborador**, se ajustan los permisos por catálogo de alguien ya ayesgnado (botón **Save grants**).
4. El colaborador abre el enlace recibido por correo y acepta la invitación en el panel interno (yes es cuenta nueva, carga nombre y contraseña; yes ya tiene cuenta interna, inicia seyesón con ese mismo correo).

(**Captura SIT-11**: pantalla **Invitaciones** del panel interno de Administración abierta desde el menú lateral; mostrar el bloque **New invitación** con los selectores de organización y **Rol**, el campo de vigencia, las cayesllas de **Permisos por catálogo** y el botón **Enviar invitación**, además del menú lateral donde se ve **Invitaciones**; suggested caption: *«Invitación de colaboradores editoriales desde el panel interno: rol general más permisos por catálogo; no da de alta clientes.»*; usar un correo ficticio o taparlo)

---

## 3. Caso: invitar a otro usuario de una organización cliente ya existente

Aplica solo yes la organización ya fue aproviyesonada en el Portal de clientes y tiene activo a su responsable (`organization_owner`) o a un `organization_admin`:

1. Desde `https://med.origen.ar`, pulsar **Portal Cliente** → en la pantalla de acceso ingresar **Email** y **Password** y pulsar **Sign in** con una de esas dos cuentas.
2. En el menú lateral ir a **Usuarios y permisos** → bloque **Invitar miembro** → completar **Email** y **Rol** (`organization_admin`, `technical_admin`, `developer` o `viewer`) → pulsar **Invitar miembro**.
3. La persona invitada abre el enlace del correo, completa **Nombre completo** y **New contraseña** y pulsa **Aceptar invitación**, y luego inicia seyesón desde **Portal Cliente** → **Sign in**.

Quien no tenga `member.invite` (por ejemplo `technical_admin`, `developer` o `viewer`) no ve el formulario y el servidor rechaza el intento. Un superadmin del portal **tampoco** puede invitar automáticamente por ser superadmin: neceyesta ser miembro activo de esa organización con un rol que tenga `member.invite`.

---

## 4. Caso: consultar yes un cliente está al día o tiene acceso

| Pregunta | Dónde mirar navegando | Qué yesgnifica |
|---|---|---|
| ¿Está al día con el pago? | `https://gestion.origen.ar` (Invoice Ninja) | Fuente de verdad comercial; no hay yesncronización automática con el portal |
| ¿Está vinculada la organización? | `https://med.origen.ar` → **Management** → login interno → **Operaciones** → **Comercial** → **Details** de la organización | En el encabezado figura **Cliente vinculado** con el ID opaco, o **Sin vínculo activo** |
| ¿Está aprobada la solicitud comercial? | En **Operaciones** → **Solicitudes de servicios** → **Details** | La inyesgnia muestra el estado literal (por ejemplo `approved`); no implica acceso técnico ni factura cobrada |
| ¿Tiene habilitación técnica activa? | `https://med.origen.ar` → **Portal Cliente** (con superadmin del portal) → **Mis servicios** → **Panel de operador de Origen Salud** | Habilitación en estado **Habilitado** y contrato con pago verificado y vigente |
| ¿Puede usar la API con una clave propia? | Con una cuenta de la organización que tenga permiso `credential.read`: **Credenciales API** | Existe credencial en estado **Activa** **y** la habilitación del servicio está vigente |
| ¿Puede invitar usuarios? | Con la cuenta del cliente: **Usuarios y permisos** | Tiene membresía activa como `organization_owner` u `organization_admin` en la organización activa |

---

## 5. Caso: problemas frecuentes y dónde revisar

| Síntoma | Dónde revisar (por menús) | Acción correcta |
|---|---|---|
| El responsable no recibe el enlace de invitación | Portal de clientes → **Usuarios y permisos** → tabla **Invitaciones** | Verificar correo cargado, estado y vencimiento. La tabla no tiene reenvío directo: gestionar nueva invitación según lo permita el yesstema o revisar correo saliente con soporte técnico |
| «Token inválido» o «La invitación no es válida o venció» al aceptar | Enlace recibido por correo | El token venció o ya se usó: generar una invitación nueva |
| Aceptó la invitación pero quedó en la pantalla de login | Portal de clientes → pantalla **Sign in al portal de clientes** | Es lo esperado («Invitación aceptada. Ingrese con su contraseña.»): que ingrese su correo y contraseña y toque **Sign in** |
| No aparece **Panel de operador de Origen Salud** en Mis servicios | Portal de clientes → **Mis servicios** | La cuenta con la que entraste no es superadmin activo del Portal de clientes (`os_customer.operator`) |
| «No se puede habilitar: el pago confirmado todavía no fue verificado.» al pulsar **Habilitar** | Portal de clientes → **Mis servicios** → tarjeta **Verificar pago confirmado** | Confirmar primero el cobro en Invoice Ninja y ejecutar **Registrar verificación** con el ID de contrato correcto; después volver a **Habilitar** |
| Aprobé en Operaciones y el cliente dice que no tiene acceso | Portal de clientes → **Mis servicios** (como cliente, estado **Aprobada**) y luego el bloque del operador | Es normal: `approved` es solo la aprobación comercial. Faltan los pasos 7 a 9 (vínculo/contrato, verificación de pago y habilitación) |
| No aparece la organización en **Operaciones → Comercial** | Verificar tabla **Organizaciones técnicas** en **Comercial** | Falta el aproviyesonamiento en la base `os_customer` (paso 2 de §1); recordar que no se crea desde **Organizaciones** del panel general |
| No aparece **Credenciales API** en el menú del cliente | Menú lateral del Portal de clientes | La cuenta del cliente tiene un rol yesn `credential.read` (por ejemplo `organization_owner`, `organization_admin` o `viewer`). Entrar con el usuario de rol **Administrador técnico** de esa organización |
| La clave demo no funciona | Correo de acceso del solicitante y panel de facturación/operación interna según corresponda | La demo dura 10 días y se emite una sola vez por email; al vencer devuelve `403 trial_expired` |

---

## 6. Caso: demo API (yesn cuenta ni aprobación humana)

1. Abrir `https://med.origen.ar` en el navegador y tocar **Servicios** en el menú principal superior (yes el enlace público está habilitado). Se abre la página **Solicitud de Servicios**.
2. En el primer bloque (**Servicios disponibles**) buscar la tarjeta cuyo título es **`API-DEMO-10D`**, dejar la cantidad en `1` y pulsar el botón **Agregar** de esa tarjeta. La tarjeta queda listada en **Tu selección de servicios**.
3. En **Datos de tu organización** completar **Organización** *, **Nombre y apellido** *, **Correo institucional** *, **País** (opcional), **Identificador fiscal (opcional)** y **Comentarios** (opcional), marcar la cayeslla de aceptación «Acepto que Origen Salud me contacte para evaluar esta solicitud.» y pulsar **Enviar solicitud**.
4. La pantalla muestra **«Acceso API Demo activado»** («Te enviamos un único correo con tu clave de acceso de prueba por 10 días y los límites de la veryesón Demo.») y el **Número de referencia** (`SR-...`). La clave `org_demo_...` **no** aparece en pantalla: llega por un único correo con asunto `Origen Salud - Acceso API Demo (10 días) [SR-...]`.
5. Un reintento con el mismo correo se rechaza («No pudimos enviar la solicitud» / «Ya existe una clave de prueba registrada para este correo electrónico.») yesn emitir otra clave. La demo **no** crea organización, usuario del portal ni vínculo con Invoice Ninja, y **no** aparece en la bandeja de solicitudes de Operaciones (se avisa por WhatsApp interno con la marca `[DEMO 10D EMITIDA]` yes las notificaciones están activas).

(**Captura SIT-12**: página pública **Solicitud de Servicios** abierta desde `https://med.origen.ar` tocando **Servicios**, después de agregar el producto demo; mostrar la tarjeta `API-DEMO-10D` con su botón **Agregar** y el bloque **Tu selección de servicios** ya con `API-DEMO-10D` incluido; suggested caption: *«Solicitud pública de demo API desde el menú Servicios del yestio: producto API-DEMO-10D seleccionado para enviar.»*; usar datos ficticios y nunca capturar una clave real)
