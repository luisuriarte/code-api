# Manual del administrador — registro interno de portal-clientes

**Fecha:** 2026-12-27  
**Audiencia:** superadmin activo en `/portal-clientes` (`os_customer`) y personal autorizado para aprovisionar organizaciones de clientes.  
**URL base:** `/portal-clientes/{locale}/servicios` → bloque «Panel del operador» (solo visible para superadmin) y `/portal-clientes/{locale}/members` (owner/admin de la organización cliente).  
**Evidencia:** `portal-clientes/Controllers/{Service,Member,Auth}Controller.php`, `portal-clientes/Services/{AuthService,AccessControl,EntitlementService}.php`, `portal-clientes/Repositories/{ContractRepository,EntitlementRepository,OrganizationRepository}.php`, `tools/sql/portal_clientes/provision_customer_organization.sql`, `docs/portal-clientes/informe-flujo-post-aceptacion-y-operacion-cliente.md`.

> **Cómo usar este manual:** cada captura se indica **entre paréntesis** en el paso correspondiente (**Captura PADM-NN**): pantalla/URL, qué debe verse y pie sugerido. Usar entorno de prueba o datos ficticios; tapar CUITs, emails y referencias externas reales. Capturar antes y después de cada activación o cambio de estado.

## Principio clave

**No existe auto-registro de organizaciones ni habilitación automática por factura o webhook.** El alta de la organización técnica, la verificación de la condición comercial (pago confirmado) y la activación de la habilitación técnica son **tres hechos manuales y distintos**, registrados con actor y auditados.

---

## 1. Alta de la organización de cliente (`os_customer`)

**No existe ninguna pantalla ni endpoint que cree una organización de cliente.** `/admin/organizations` gestiona `os_admin.organization` (organizaciones de **colaboradores** editoriales, ej. colegios profesionales) y **no** crea la organización donde entra el cliente; entre `os_admin` y `os_customer` no hay sincronización. Tampoco `/portal-clientes/{locale}/organizations` permite crearla: solo cambia la organización activa y actualiza datos visibles.

El alta de una organización cliente es un **aprovisionamiento manual y autorizado** en la base aislada `origen_codes_portal_clientes` (esquema `os_customer`), con `tools/sql/portal_clientes/provision_customer_organization.sql` (probar antes en `origen_codes_portal_clientes_test` con datos ficticios, sin ejecutar SQL en producción sin autorización):

1. Generar un token opaco (64 hex) con `bin2hex(random_bytes(32))` y calcular su hash SHA-256. **El token en claro nunca se guarda ni se loguea**: se envía solo por correo al responsable.
2. Ejecutar el script con `psql -v` pasando `org_code`, `legal_name`, `display_name`, `owner_email`, `invite_token_hash` y `invite_expires_at` (opcionales: `country_code`, `kind`, `tax_id_*`, `invited_by`). Crea `os_customer.organization` (`status='active'`) y `os_customer.invitation` con `role_code='organization_owner'`, dentro de una transacción con guard de nombre de base.
3. Enviar al owner el enlace `/portal-clientes/{locale}/invitations/{token}` por el canal autorizado (sin exponer el token en la captura).
4. El owner abre el enlace y completa Nombre y apellido + contraseña: `AuthService::acceptInvitation()` crea `os_customer.app_user` y `os_customer.membership` con rol `organization_owner`, marca la invitación aceptada y audita `invitation.accepted`.
5. Recién entonces el owner entra a `/portal-clientes/{locale}/members` e invita al resto de los usuarios con `member.invite`.

(**Captura PADM-01**: `/portal-clientes/es-AR/invitations/{token}` (con el token tapado) y `/portal-clientes/es-AR/members` tras la aceptación; mostrar organización invitada, rol `organization_owner`, Nombre y apellido / Contraseña y luego la tabla de miembros; pie sugerido: *«Alta autorizada de la organización de cliente y del primer owner por invitación; no existe auto-registro ni alta desde /admin/organizations.» *(tapar token/CUIT/email real)*)

### 1.1 Diferencia con `/admin` (colaboradores)
- `/admin/organizations` (`admin.orgs.manage`) y `/admin/invitations` gestionan **organizaciones y usuarios colaboradores** de catálogos/UVR (`os_admin`), con roles y grants por catálogo; ver `manual-colaboradores-codigos-descripciones-uvr-admin.md`.
- `/portal-clientes/{locale}/members` gestiona **usuarios de una organización cliente** (`os_customer`): invitar, cambiar rol y revocar con permisos `member.read` / `member.invite`. Los roles asignables desde la UI son `organization_admin`, `technical_admin`, `developer` y `viewer`; `organization_owner` se asigna solo en el aprovisionamiento inicial.

---

## 2. Registro del contrato y verificación de la condición comercial

El bloque **«Panel del operador»** aparece al final de `/portal-clientes/{locale}/servicios` **solo para superadmins activos** (`AccessControl::isSuperAdmin`). Todas las escrituras exigen superadmin y se auditan.

### 2.1 Crear contrato
Formulario `POST /portal-clientes/{locale}/servicios/contrato`:
- `organization_id` (organización activa), `client_ref` (referencia externa del cliente en Invoice Ninja, máx. 64), `item_ref` (referencia externa del ítem, máx. 64).
- El contrato se crea en estado `pending` con `commercial_condition = payment_confirmed` como condición a verificar; **no almacena importes**.
- La verificación de pago y la activación posterior consultan `valid_from` / `valid_to`.

(**Captura PADM-02**: `/portal-clientes/es-AR/servicios` → «Panel del operador», tarjeta «Nuevo contrato»; mostrar selector de organización, `client_ref`, `item_ref` y botón de creación; pie sugerido: *«Registro del contrato con referencias externas opacas; el sistema propio no guarda precios ni importes.»)

### 2.2 Verificar pago / condición comercial
Formulario `POST /portal-clientes/{locale}/servicios/payment` con `contract_id`.

1. Confirmar **en Invoice Ninja** (`gestion.origen.ar`) que el presupuesto/factura está cobrada y que la organización está al día (ver `manual-cobranza-invoice-ninja.md`).
2. Solo entonces ejecutar la verificación: `ContractRepository::markPaymentVerified()` exige `status='pending'` y `commercial_verified_at IS NULL`; pasa el contrato a `status='active'`, `commercial_condition='payment_confirmed'` y registra `commercial_verified_by` / `commercial_verified_at`.
3. Si el contrato ya fue verificado o no está `pending`, la operación falla y queda auditada (`service.contract.payment_verification_failed`) sin duplicar la marca.

(**Captura PADM-03**: misma tarjeta «Verificar pago» tras la verificación, con el mensaje de éxito y el contrato en estado verificado; pie sugerido: *«Verificación manual de la condición comercial con evidencia externa; queda registrado quién verificó y cuándo, sin importes.»)

---

## 3. Entitlement y activación técnica

### 3.1 Crear habilitación pendiente
Formulario `POST /portal-clientes/{locale}/servicios/entitlement`: `organization_id`, `service_id`, `contract_id`, `request_id` (opcional).
- Valida que la organización esté `active`, el servicio `available` y que el contrato pertenezca a esa organización.
- Crea el entitlement en `pending_activation` y registra `service.entitlement.created`.

### 3.2 Activar
Tabla «Habilitaciones pendientes de revisión» → botón **Activar** (`POST /portal-clientes/{locale}/servicios/activate`, `entitlement_id`).
- `EntitlementService::activate()` exige superadmin, estado `pending_activation` y que `ContractRepository::paymentVerified()` sea verdadero: contrato `active`, `commercial_condition='payment_confirmed'`, `commercial_verified_by` y `commercial_verified_at` completos, `valid_from <= now()` y (`valid_to IS NULL OR valid_to > now()`).
- Si falta la verificación de pago, se bloquea con `customer.service.payment_required` y se audita `service.entitlement.activation_blocked`.
- Si hay otra habilitación activa para la misma organización/servicio, la activación falla.

(**Captura PADM-04**: tabla «Habilitaciones pendientes de revisión» y «Habilitaciones del operador» en `/portal-clientes/es-AR/servicios`; mostrar ID, organización, servicio, contrato, estado `active`/`pending_activation` y botones Activar / Suspender / Revocar; pie sugerido: *«Activación técnica manual posterior al pago verificado; la condición comercial y la decisión técnica son hechos separados.»)

### 3.3 Suspensión, revocación y vencimiento
Desde «Habilitaciones del operador» (`POST /portal-clientes/{locale}/servicios/status`):
- `suspend`: permitido desde `active` o `suspended` (según transiciones del repositorio).
- `revoke`: permitido desde `pending_activation`, `active` o `suspended`; estado final `revoked`.
- `expire`: contemplado en el servicio/RBAC pero **no tiene botón en esta pantalla**; se aplica de forma administrativa/cuando corresponda, con `reason`.

**Vencimientos:**
- Contrato: `valid_from` / `valid_to` se validan en `paymentVerified()` y en `EntitlementRepository::activate()` y en la consulta de entitlements.
- Habilitación: `expires_at` se registra en la tabla `os_customer.entitlement` y se muestra en el listado; `EntitlementRepository` filtra por vigencia al resolver accesos.

> **Sin automatización:** no hay scheduler ni notificación automática de vencimiento de contrato, entitlement o cuota, ni sincronización de pagos desde Invoice Ninja. «Estar al día» se consulta en Invoice Ninja; el acceso técnico se verifica en `/portal-clientes` y en la base (`SELECT`-only). El vencimiento de la clave demo se valida en cada llamada a la API (`403 trial_expired`).

---

## 4. Verificación posterior y problemas frecuentes

| Síntoma | Causa probable | Acción |
|---|---|---|
| No aparece el «Panel del operador» | El usuario no es superadmin activo en `/portal-clientes` | Verificar rol/superadmin; el panel no se muestra ni acepta POST de otro usuario |
| «Pago requerido» al activar | Contrato sin `commercial_verified_at` o fuera de `valid_from`/`valid_to` | Confirmar cobro en Invoice Ninja y ejecutar §2.2 antes de §3.2 |
| «No se pudo verificar el pago» | Contrato ya verificado o distinto de `pending` | No reintentar; revisar el contrato vigente en la tabla |
| El cliente no ve sus accesos | Entitlement `pending_activation`/`suspended`/`revoked` o vencido | Revisar estado, `expires_at` y `valid_to`; activar o renovar contrato según corresponda |
| No aparece la organización en `/portal-clientes/{locale}/organizations` | Falta el aprovisionamiento en `os_customer` o la invitación del owner aún no se aceptó | Aprovisionar `os_customer.organization` + invitación `organization_owner` (`tools/sql/portal_clientes/provision_customer_organization.sql`) y hacer que el owner acepte el enlace |
