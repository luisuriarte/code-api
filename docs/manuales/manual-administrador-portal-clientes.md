# Manual del administrador — registro interno del Portal de clientes

**Fecha:** 2026-12-28  
**Audiencia:** superadmin activo en el Portal de clientes (registro `os_customer.operator`) y personal autorizado para aprovisionar organizaciones de clientes.  
**Sitio de entrada:** `https://med.origen.ar` → botón de arriba a la derecha **Portal Cliente** → iniciar sesión con cuenta de superadmin.  
**Evidencia:** `portal-clientes/Controllers/{Service,Member,Auth}Controller.php`, `portal-clientes/Services/{AuthService,AccessControl,EntitlementService}.php`, `portal-clientes/Repositories/{ContractRepository,EntitlementRepository,OrganizationRepository}.php`, `tools/sql/portal_clientes/provision_customer_organization.sql`, `docs/portal-clientes/informe-flujo-post-aceptacion-y-operacion-cliente.md`.

> **Cómo usar este manual:** cada captura se indica **entre paréntesis** en el paso correspondiente (**Captura PADM-NN**): pantalla, qué debe verse y pie sugerido. Usar entorno de prueba o datos ficticios; tapar CUITs, emails y referencias externas reales. Capturar antes y después de cada activación o cambio de estado.

## Principio clave

**No existe auto-registro de organizaciones ni habilitación automática por factura o webhook.** El alta de la organización en el Portal de clientes, la verificación de la condición comercial (pago confirmado) y la activación de la habilitación técnica son **tres hechos manuales y distintos**, registrados con actor y auditados.

---

## 1. Alta de la organización de cliente en el Portal de clientes

**No existe ninguna pantalla para crear una organización de cliente.** En el sitio `https://med.origen.ar`, el botón de arriba a la derecha **Gestión** abre la pantalla de inicio de sesión del panel de administración de catálogos, y su opción **Organizaciones** crea organizaciones de **colaboradores** editoriales: **no** crea organizaciones del Portal de clientes, y entre ambos espacios no hay sincronización. Dentro del Portal de clientes, la opción **Mi organización** solo cambia la organización activa y actualiza sus datos visibles.

El alta de una organización cliente es un **aprovisionamiento manual y autorizado** en la base aislada `origen_codes_portal_clientes` (esquema `os_customer`), con `tools/sql/portal_clientes/provision_customer_organization.sql` (probar antes en `origen_codes_portal_clientes_test` con datos ficticios, sin ejecutar SQL en producción sin autorización):

1. Generar un token opaco (64 hex) con `bin2hex(random_bytes(32))` y calcular su hash SHA-256. **El token en claro nunca se guarda ni se loguea**: se envía solo por correo al responsable.
2. Ejecutar el script con `psql -v` pasando el código, razón social, nombre visible y correo del responsable, junto con el hash del token y su vencimiento. Crea la organización activa y su invitación con rol `organization_owner` dentro de una transacción con guardia de nombre de base.
3. Enviar al responsable por el canal autorizado el enlace de invitación al Portal de clientes (`https://med.origen.ar`), sin exponer el token en la captura.
4. El responsable abre ese enlace y completa **Nombre y apellido** y **Contraseña**: el sistema crea su usuario y su membresía con rol `organization_owner`, marca la invitación aceptada y registra `invitation.accepted`.
5. Recién entonces el responsable entra a `https://med.origen.ar` → botón **Portal Cliente** → **Iniciar sesión** → **Usuarios y permisos**, y desde **Invitar miembro** invita al resto del equipo.

(**Captura PADM-01**: pantalla de aceptación de invitación del Portal de clientes y, luego de aceptar, la sección **Usuarios y permisos**; mostrar organización invitada, rol `organization_owner`, campos Nombre y apellido / Contraseña y luego la tabla de miembros; pie sugerido: *«Alta autorizada de la organización de cliente y de su primer responsable por invitación; no existe auto-registro ni alta desde Administración.»*; ocultar token, CUIT y email real)

### 1.1 Diferencia con el panel «Gestión» (colaboradores)
- En `https://med.origen.ar`, botón **Gestión** → inicio de sesión → **Organizaciones** e **Invitaciones** se gestionan **organizaciones y colaboradores** de catálogos/UVR, con roles y permisos por catálogo; ver `manual-colaboradores-codigos-descripciones-uvr-admin.md`.
- En **Portal Cliente → Usuarios y permisos** se gestionan **usuarios de una organización cliente**: invitar, cambiar rol y revocar. Los roles asignables desde esa pantalla son `organization_admin`, `technical_admin`, `developer` y `viewer`; `organization_owner` se asigna solo en el aprovisionamiento inicial.

---

## 2. Registro del contrato y verificación de la condición comercial

Al entrar con sesión de superadmin en `https://med.origen.ar` → **Portal Cliente** → **Mis servicios** (pantalla «Servicios y habilitaciones») y bajar al final, aparece el bloque **Panel de operador de Origen Salud**. Todas las escrituras exigen ser superadmin y se auditan.

### 2.1 Registrar contrato
En el bloque **Panel de operador de Origen Salud**, formulario **Registrar contrato verificado**:
- Seleccionar la **Organización**, cargar la **Referencia externa de cliente** (identificador del cliente en Invoice Ninja) y la **Referencia externa de ítem**.
- Presionar **Crear contrato**. Queda en estado pendiente y con condición a verificar de pago confirmado; **no almacena importes**.
- La verificación de pago y la activación posterior consultan la vigencia del contrato.

(**Captura PADM-02**: Portal de clientes → **Mis servicios** → bloque **Panel de operador de Origen Salud**, tarjeta «Registrar contrato verificado»; mostrar selector de Organización, Referencia externa de cliente, Referencia externa de ítem y botón «Crear contrato»; pie sugerido: *«Registro del contrato con referencias externas opacas; el sistema propio no guarda precios ni importes.»*)

### 2.2 Verificar pago / condición comercial
En la misma pantalla, tarjeta **Verificar pago confirmado**:
1. Confirmar **en Invoice Ninja** (`https://gestion.origen.ar`) que el presupuesto o la factura está cobrada y que la organización está al día (ver `manual-cobranza-invoice-ninja.md`).
2. Escribir el **ID de contrato** y presionar **Registrar verificación**. Solo se verifica un contrato pendiente no verificado: pasa a estado activo y condición «pago confirmado», y registra quién verificó y cuándo.
3. Si el contrato ya fue verificado o no está pendiente, la operación falla y queda auditada sin duplicar la marca.

(**Captura PADM-03**: misma tarjeta «Verificar pago confirmado» tras la verificación, con el mensaje de éxito de pago verificado; pie sugerido: *«Verificación manual de la condición comercial con evidencia externa; queda registrado quién verificó y cuándo, sin importes.»*)

---

## 3. Habilitación y activación técnica

### 3.1 Crear habilitación pendiente
En **Mis servicios** → **Panel de operador de Origen Salud**, formulario **Crear habilitación pendiente**:
- Seleccionar **Organización**, servicio, **ID de contrato** y, opcionalmente, **ID de solicitud**, y presionar **Crear habilitación**.
- Valida que la organización esté activa, el servicio disponible y que el contrato pertenezca a esa organización. Crea la habilitación en estado pendiente de activación.

### 3.2 Habilitar
En la tabla **Habilitaciones pendientes** presionar **Habilitar**:
- Exige superadmin, que la habilitación esté pendiente y que el contrato tenga el pago verificado y vigente.
- Si falta la verificación de pago, el sistema bloquea con el aviso «No se puede habilitar: el pago confirmado todavía no fue verificado» y lo registra en auditoría.
- Si ya hay una habilitación activa para la misma organización y servicio, la activación falla.

(**Captura PADM-04**: Portal de clientes → **Mis servicios** → tablas «Habilitaciones pendientes» y «Habilitaciones registradas» del Panel de operador; mostrar identificador, organización, servicio, contrato, estado y botones Habilitar / Suspender / Revocar; pie sugerido: *«Activación técnica manual posterior al pago verificado; la condición comercial y la decisión técnica son hechos separados.»*)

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
| «Pago requerido» al habilitar | Contrato sin verificación de pago o fuera de vigencia | Confirmar cobro en Invoice Ninja y registrar la verificación antes de habilitar |
| «No se pudo verificar el pago» | Contrato ya verificado o no pendiente | No reintentar; revisar el contrato vigente en la tabla |
| El cliente no ve sus accesos | Habilitación pendiente, suspendida, revocada o vencida | Revisar estado y vigencia en **Mis servicios**; habilitar o renovar contrato según corresponda |
| No aparece la organización en **Mi organización** | Falta el aprovisionamiento en el Portal de clientes o el responsable aún no aceptó la invitación | Aprovisionar con `tools/sql/portal_clientes/provision_customer_organization.sql` y hacer que el responsable acepte el enlace recibido por correo |
