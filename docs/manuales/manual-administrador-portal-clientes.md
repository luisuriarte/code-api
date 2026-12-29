# Manual del administrador — Portal de clientes

**Fecha:** 2026-12-28  
**Audiencia:** superadmin activo en el Portal de clientes (registro `os_customer.operator`) y personal autorizado para aprovisionar organizaciones de clientes.  
**Sitio de entrada:** desde el inicio de `https://med.origen.ar`, botón de arriba a la derecha **Portal Cliente** → pantalla **Ingresar al portal de clientes** → iniciar sesión con cuenta de superadmin (**Correo electrónico**, **Contraseña**, botón **Ingresar**).  
**Evidencia:** `portal-clientes/Controllers/{Service,Member,Auth}Controller.php`, `portal-clientes/Services/{AuthService,AccessControl,EntitlementService}.php`, `portal-clientes/Repositories/{ContractRepository,EntitlementRepository,OrganizationRepository}.php`, `tools/sql/portal_clientes/provision_customer_organization.sql`, `docs/portal-clientes/informe-flujo-post-aceptacion-y-operacion-cliente.md`.

> **Cómo usar este manual:** cada captura se indica **entre paréntesis** en el paso correspondiente (**Captura PADM-NN**): pantalla, qué debe verse y pie sugerido. Usar entorno de prueba o datos ficticios; tapar CUITs, emails y referencias externas reales. Capturar antes y después de cada activación o cambio de estado.

## Principio clave

**No existe auto-registro de organizaciones ni habilitación automática por factura o webhook.** El alta de la organización en el Portal de clientes, la verificación de la condición comercial (pago confirmado) y la activación de la habilitación técnica son **tres hechos manuales y distintos**, registrados con actor y auditados.

---

## 1. Alta de la organización de cliente en el Portal de clientes

**No existe ninguna pantalla para crear una organización de cliente.** Desde el inicio de `https://med.origen.ar`, el botón de arriba a la derecha **Gestión** abre la pantalla **Acceso al panel** del sistema interno (botón **Ingresar**), y su opción **Organizaciones** crea organizaciones de **colaboradores** editoriales: **no** crea organizaciones del Portal de clientes, y entre ambos espacios no hay sincronización. Dentro del Portal de clientes, la opción **Mi organización** solo cambia la organización activa y actualiza sus datos visibles.

El alta de una organización cliente es un **aprovisionamiento manual y autorizado** en la base aislada `origen_codes_portal_clientes` (esquema `os_customer`), con `tools/sql/portal_clientes/provision_customer_organization.sql` (probar antes en `origen_codes_portal_clientes_test` con datos ficticios, sin ejecutar SQL en producción sin autorización):

1. Generar un token opaco (64 hex) con `bin2hex(random_bytes(32))` y calcular su hash SHA-256. **El token en claro nunca se guarda ni se loguea**: se envía solo por correo al responsable.
2. Ejecutar el script con `psql -v` pasando el código, razón social, nombre visible y correo del responsable, junto con el hash del token y su vencimiento. Crea la organización activa y su invitación con rol `organization_owner` dentro de una transacción con guardia de nombre de base.
3. Enviar al responsable por el canal autorizado el enlace de invitación al Portal de clientes (`https://med.origen.ar`), sin exponer el token en la captura.
4. El responsable abre ese enlace: se abre la pantalla **Aceptar invitación** del Portal de clientes, con el texto «Se lo invitó a incorporarse a...» y el **Correo invitado**. Completa **Nombre completo** y **Nueva contraseña** (mínimo 12 caracteres) y pulsa **Aceptar invitación**. El sistema crea su usuario y su membresía con rol `organization_owner`, marca la invitación aceptada y registra la auditoría. **No inicia sesión automáticamente:** redirige al login con el aviso «Invitación aceptada. Ingrese con su contraseña.».
5. Recién entonces, desde el inicio de `https://med.origen.ar` toca el botón de arriba a la derecha **Portal Cliente**; en la pantalla **Ingresar al portal de clientes** completa **Correo electrónico** y **Contraseña** y pulsa **Ingresar**. Ya dentro, en el menú lateral toca **Usuarios y permisos** y desde **Invitar miembro** invita al resto del equipo.

(**Captura PADM-01**: pantalla **Aceptar invitación** del Portal de clientes abierta desde el enlace del correo; mostrar la organización invitada en el texto de bienvenida, el correo invitado (ficticio o tapado), los campos **Nombre completo** y **Nueva contraseña** sin revelar contraseña y el botón **Aceptar invitación**; pie sugerido: *«Alta autorizada del primer responsable de la organización cliente por invitación: define su contraseña y luego ingresa manualmente al portal.»*; ocultar token, CUIT y email real)

### 1.1 Diferencia con el panel «Gestión» (colaboradores)
- En `https://med.origen.ar`, botón **Gestión** → pantalla **Acceso al panel** (botón **Ingresar**) → **Organizaciones** e **Invitaciones** se gestionan **organizaciones y colaboradores** de catálogos/UVR, con roles y permisos por catálogo; ver `manual-colaboradores-codigos-descripciones-uvr-admin.md`.
- En **Portal Cliente → Usuarios y permisos** se gestionan **usuarios de una organización cliente**: invitar, cambiar rol y revocar. Los roles asignables desde esa pantalla son `organization_admin`, `technical_admin`, `developer` y `viewer`; `organization_owner` se asigna solo en el aprovisionamiento inicial.

---

## 2. Registro del contrato y verificación de la condición comercial

Desde el inicio de `https://med.origen.ar`, tocar el botón de arriba a la derecha **Portal Cliente**, ingresar en **Ingresar al portal de clientes** con **Correo electrónico**, **Contraseña** y el botón **Ingresar** (cuenta de superadmin), y en el menú lateral tocar **Mis servicios** (pantalla «Servicios y habilitaciones»). Al bajar al final aparece el bloque **Panel de operador de Origen Salud**. Todas las escrituras exigen ser superadmin activo del portal y se auditan.

### 2.1 Registrar contrato
En el bloque **Panel de operador de Origen Salud**, formulario **Registrar contrato verificado**:
- Seleccionar la **Organización**, cargar la **Referencia externa de cliente** (identificador del cliente en Invoice Ninja) y la **Referencia externa de ítem**.
- Presionar **Crear contrato**. Queda en estado pendiente y con condición a verificar de pago confirmado; **no almacena importes**.
- La verificación de pago y la activación posterior consultan la vigencia del contrato.

(**Captura PADM-02**: Portal de clientes → **Mis servicios** → bloque **Panel de operador de Origen Salud**, tarjeta «Registrar contrato verificado»; mostrar selector de Organización, Referencia externa de cliente, Referencia externa de ítem y botón «Crear contrato»; pie sugerido: *«Registro del contrato con referencias externas opacas; el sistema propio no guarda precios ni importes.»*)

### 2.2 Verificar pago / condición comercial
En la misma pantalla, tarjeta **Verificar pago confirmado**:
1. Confirmar **en Invoice Ninja** (`https://gestion.origen.ar`) que el presupuesto o la factura está cobrada y que la organización está al día (ver `manual-cobranza-invoice-ninja.md`).
2. Escribir el **ID de contrato** y presionar **Registrar verificación**. Solo se verifica un contrato pendiente no verificado: pasa a estado activo y condición «pago confirmado», y registra quién verificó y cuándo. El mensaje de éxito es «Pago confirmado verificado. Falta la decisión técnica de habilitación.».
3. Si el contrato ya fue verificado o no está pendiente, la operación falla y queda auditada sin duplicar la marca.

(**Captura PADM-03**: tarjeta **Verificar pago confirmado** del bloque **Panel de operador de Origen Salud** tras pulsar **Registrar verificación**; mostrar el campo **ID de contrato**, el botón **Registrar verificación** y el mensaje de éxito «Pago confirmado verificado. Falta la decisión técnica de habilitación.»; pie sugerido: *«Verificación manual de la condición comercial con evidencia externa; queda registrado quién verificó y cuándo, sin importes.»*)

---

## 3. Habilitación y activación técnica

### 3.1 Crear habilitación pendiente
En **Mis servicios** → **Panel de operador de Origen Salud**, formulario **Crear habilitación pendiente**:
- Seleccionar **Organización**, el servicio en el desplegable **Servicio**, el **ID de contrato** (obligatorio) y, si corresponde, el **ID de solicitud (opcional)**, y presionar **Crear habilitación**.
- Valida que la organización esté activa, el servicio disponible y que el contrato pertenezca a esa organización. Crea la habilitación en estado **Pendiente de habilitación** y aparece en la tabla **Habilitaciones pendientes** (mensaje «Habilitación creada en estado pendiente.»).

### 3.2 Habilitar
En la tabla **Habilitaciones pendientes** presionar **Habilitar**:
- Exige superadmin, que la habilitación esté pendiente y que el contrato tenga el pago verificado y vigente.
- Si falta la verificación de pago, el sistema bloquea con el aviso exacto `No se puede habilitar: el pago confirmado todavía no fue verificado.` y lo registra en auditoría.
- Si ya hay una habilitación activa para la misma organización y servicio, la activación falla. Al habilitar con éxito aparece «Servicio habilitado.» y la habilitación pasa a estado **Habilitado**, listada en **Habilitaciones registradas** (desde donde se usa **Suspender** o **Revocar**, explicado en §3.3).

(**Captura PADM-04**: tabla **Habilitaciones pendientes** del bloque **Panel de operador de Origen Salud** en **Mis servicios**; mostrar la fila con identificador, organización, servicio, contrato, estado **Pendiente de habilitación** y el botón **Habilitar**; pie sugerido: *«Activación técnica manual posterior al pago verificado: desde Habilitaciones pendientes se pulsa Habilitar; la condición comercial y la decisión técnica son hechos separados.»*)

### 3.3 Suspensión, revocación y vencimiento
Desde **Habilitaciones registradas** en el mismo bloque:
- **Suspender**: permite suspender una habilitación vigente según las transiciones permitidas.
- **Revocar**: la deja en estado revocado (estado final).
- **Vencimiento**: existe en el servicio y la base, pero **no tiene botón** en esta pantalla; se aplica de forma administrativa con motivo.

**Vencimientos:**
- El contrato valida sus fechas de vigencia al verificar pago, al habilitar y al resolver el acceso.
- La habilitación tiene fecha de vencimiento que se muestra en el listado y se valida al resolver accesos.

> **Sin automatización:** no hay tarea programada ni aviso automático de vencimiento de contrato, habilitación o cuota, ni sincronización de pagos desde Invoice Ninja. «Estar al día» se consulta en Invoice Ninja; el acceso técnico se verifica en el Portal de clientes. El vencimiento de la clave demo se valida en cada llamada a la API.

---

## 4. Verificación posterior y problemas frecuentes

| Síntoma | Causa probable | Acción |
|---|---|---|
| No aparece «Panel de operador de Origen Salud» | El usuario no es superadmin activo del Portal de clientes | Verificar que la cuenta tenga acceso de superadmin; el panel no se muestra ni acepta acciones de otro usuario |
| `No se puede habilitar: el pago confirmado todavía no fue verificado.` | Contrato sin verificación de pago o fuera de vigencia | Confirmar cobro en Invoice Ninja y pulsar **Registrar verificación** en la tarjeta **Verificar pago confirmado** con el **ID de contrato** antes de **Habilitar** |
| «No se pudo verificar el pago» | Contrato ya verificado o no pendiente | No reintentar; revisar el contrato vigente en la tabla |
| El cliente no ve sus accesos | Habilitación pendiente, suspendida, revocada o vencida | Revisar estado y vigencia en **Mis servicios**; habilitar o renovar contrato según corresponda |
| No aparece la organización en **Mi organización** | Falta el aprovisionamiento en el Portal de clientes o el responsable aún no aceptó la invitación | Aprovisionar con `tools/sql/portal_clientes/provision_customer_organization.sql` y hacer que el responsable acepte el enlace recibido por correo |
