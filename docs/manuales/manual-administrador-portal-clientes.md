# Manual del administrador — `/admin` y registro interno de portal-clientes

**Fecha:** 2026-12-23  
**Audiencia:** administradores internos (`admin.orgs.manage` en `/admin` y superadmin activo en `/portal-clientes`).  
**URL base:** `/admin/organizations` (panel de gestión) y `/portal-clientes/{locale}/servicios` → bloque «Panel del operador» (solo visible para superadmin).  
**Evidencia:** `portal/Controllers/AdminOrganizationController.php`, `portal-clientes/Controllers/ServiceController.php`, `portal-clientes/Services/EntitlementService.php`, `portal-clientes/Repositories/{ContractRepository,EntitlementRepository,OrganizationRepository}.php`, `docs/portal-clientes/informe-flujo-post-aceptacion-y-operacion-cliente.md`.

> **Cómo usar este manual:** cada captura se indica **entre paréntesis** en el paso correspondiente (**Captura PADM-NN**): pantalla/URL, qué debe verse y pie sugerido. Usar entorno de prueba o datos ficticios; tapar CUITs, emails y referencias externas reales. Capturar antes y después de cada activación o cambio de estado.

## Principio clave

**No existe auto-registro de organizaciones ni habilitación automática por factura o webhook.** El alta de la organización técnica, la verificación de la condición comercial (pago confirmado) y la activación de la habilitación técnica son **tres hechos manuales y distintos**, registrados con actor y auditados.

---

## 1. Alta de la organización técnica (`/admin/organizations`)

Ruta: `/admin/organizations` (permiso `admin.orgs.manage`). El alta de una organización **no** se hace desde la UI de `/portal-clientes`.

1. Entrar a `/admin/organizations` y crear la organización con razón social, identificador fiscal y datos de contacto.
2. Asignar el owner / miembros iniciales desde `/admin/organizations/{id}` (`POST .../members`) y definir roles y grants.
3. Verificar que la organización quede `active`; si está desactivada, usar `POST /admin/organizations/{id}/reactivate`.

(**Captura PADM-01**: `/admin/organizations` y `/admin/organizations/{id}`; mostrar formulario de alta de organización, razón social, CUIT, estado y listado de miembros/owner; pie sugerido: *«Alta administrativa de la organización técnica: no existe auto-registro desde el portal de clientes.» *(tapar CUIT/email real)*)

### 1.1 Miembros y roles
- En `/admin` (gestión interna): `AdminOrganizationController` permite asignar miembros, actualizar y activar/desactivar organizaciones; los colaboradores de catálogos/UVR se invitan desde `/admin/invitations` con rol + grants por catálogo (ver `manual-colaboradores-codigos-descripciones-uvr-admin.md`).
- En `/portal-clientes/{locale}/members` (usuarios de la organización cliente): invitar, cambiar rol y revocar con permisos `member.read` / `member.invite`.

---

## 2. Registro del contrato y verificación de la condición comercial

El bloque **«Panel del operador»* aparece al final de `/portal-clientes/{locale}/servicios` **solo para superadmins activos** (`AccessControl::isSuperAdmin`). Todas las escrituras exigen superadmin y se auditan.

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
| No aparece la organización en `/portal-clientes/{locale}/organizations` | Alta no realizada en `/admin/organizations` o membership sin asignar | Crear/activar organización y asignar owner en `/admin/organizations/{id}` |
