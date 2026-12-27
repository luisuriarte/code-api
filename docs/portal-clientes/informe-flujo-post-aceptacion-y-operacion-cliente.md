# Informe: flujo post-aceptación de presupuesto y operación de cliente

**Fecha:** 2026-12-23  
**Alcance:** análisis estático del código local del workspace (`HEAD 7ff3272` + cambios locales no commiteados del fix demo API).  
**Método:** revisión de código/rutas/SQL/docs. No se ejecutó SQL, no se probó producción y no se realizaron cambios en Invoice Ninja.

## 1. Resumen ejecutivo

- Existen **dos flujos distintos**:
  1. **Solicitud pública / demo API** (`/solicitud`, sin login en portal-clientes): guarda en `os_customer.public_service_request` y, para demo, provisiona clave en `public.api_trial_clients`. No crea usuario/organización/contrato/entitlement.
  2. **Solicitud comercial autenticada** (portal-clientes, ligada a organización): guarda en `os_customer.service_request` y la gestiona `/operaciones/commercial`.
- **No hay “aceptación por cliente” como estado separado** en el ciclo comercial. El paso operativo relevante es la **aprobación interna** (`approved`) en `/operaciones/commercial/requests`.
- Al aprobar una solicitud comercial, el sistema puede **asegurar/vincular el cliente en Invoice Ninja** (`ensureClientForOrganization`) solo si `INVOICE_NINJA_WRITE_ENABLED=true`. Es idempotente y auditable; si la escritura está apagada, no revierte la aprobación local.
- **Invoice Ninja (`gestion.origen.ar`)** es la fuente de verdad comercial/financiera (presupuesto, factura, cobro/estado de pago). Este repo no evidencia creación automática de presupuesto/factura/pago ni webhooks de pago.
- El **asiento/confirmación en este sistema** es manual y administrativo: crear contrato, verificar pago/condición comercial (`commercial_verified`) y luego activar entitlement. No guarda importes.
- Las **credenciales API** del portal-clientes se generan/rotan/revocan desde `/credentials`; el secreto se muestra una sola vez.
- **No se encontró automatización** para avisos de vencimiento de cuota/entitlement/contrato. El estado “al día” comercial debe consultarse en Invoice Ninja; el acceso técnico en portal-clientes/DB.

## 2. Evidencia principal (código)

| Área | Evidencia |
|---|---|
| Solicitud pública/demo | `portal/Services/ServiceRequestService.php`, `portal/Services/TrialApiProvisioner.php`, `portal/Controllers/ServiceRequestController.php`, `portal/Repositories/PublicServiceRequestRepository.php` |
| Solicitud comercial autenticada | `src/Commercial/ServiceRequestService.php`, `src/Commercial/ServiceRequestLifecycle.php`, `src/Commercial/CommercialLinkService.php` |
| Operaciones comerciales | `portal/Controllers/CommercialOperationsController.php` |
| Portal clientes (rutas) | `portal-clientes/Router.php` |
| Auth/invitación/reset | `portal-clientes/Controllers/AuthController.php`, `portal-clientes/Controllers/InvitationController.php`, `portal-clientes/Services/AuthService.php`, `portal-clientes/Services/CustomerNotification.php` |
| Organizaciones/miembros | `portal-clientes/Controllers/OrganizationController.php`, `portal-clientes/Controllers/MemberController.php`, `portal-clientes/Repositories/*` |
| Credenciales API | `portal-clientes/Controllers/CredentialController.php`, `portal-clientes/Services/ApiCredentialService.php`, `portal-clientes/Views/credentials.php` |
| Servicios/contratos/entitlements | `portal-clientes/Controllers/ServiceController.php`, `portal-clientes/Services/EntitlementService.php`, `portal-clientes/Repositories/ContractRepository.php`, `portal-clientes/Repositories/EntitlementRepository.php` |
| Facturación / Invoice Ninja | `portal-clientes/Controllers/BillingController.php`, `src/Commercial/InvoiceNinjaGateway.php`, `src/Commercial/InvoiceNinjaClientProvisioner.php`, `portal-clientes/Config.php` |
| Modelo/actas | `docs/portal-clientes/modelo-servicios-entitlements.md`, `docs/portal-clientes/modelo-comercial-invoice-ninja.md`, `docs/portal-clientes/arquitectura-credenciales-api.md`, `sql/10_portal_clientes/V7.001__services_entitlements.up.sql`, `sql/10_portal_clientes/V12.002__service_request_lifecycle.up.sql` |

## 3. Flujo A: solicitud pública / demo API

**Entrada:** `POST /solicitud` (`portal/Controllers/ServiceRequestController.php`).

**Comportamiento:**
- Guarda solicitud pública en `os_customer.public_service_request` (+ items).
- Si el servicio es demo (`SERVICE_API_DEMO_10D`):
  - `TrialApiProvisioner::issue()` crea demo en `public.api_trial_clients` (una demo por email; `trial_already_requested` si ya existe) y genera clave con vencimiento (`+10 days`).
  - Con el fix local actual: la demo se emite **antes** de persistir la solicitud; si se emitió demo se suprime el aviso interno/confirmación genérica y se envía **solo** correo de acceso demo (`sendDemoAccessEmail`). La UI muestra mensaje demo. Se mantiene WhatsApp al operador con contexto `[DEMO 10D EMITIDA]`.
- Si no es demo: se notifica por email interno y confirmación al solicitante (según `ServiceRequestService.php`) y WhatsApp al operador.

**Qué NO hace este flujo:**
- No crea usuario del portal-clientes.
- No crea organización/membresía.
- No crea contrato ni entitlement.
- No crea cliente/factura/pago en Invoice Ninja.

## 4. Flujo B: solicitud comercial autenticada (portal-clientes)

**Entrada:** `POST /portal-clientes/{locale}/servicios/request` (`ServiceController::requestSubmit()`, permiso `service.request`).

**Persistencia:** `os_customer.service_request`, `os_customer.service_request_item`, `os_customer.service_request_event`.

**Estados canónicos** (`ServiceRequestLifecycle`):
- `submitted`
- `under_review`
- `additional_information_required` (legacy `needs_info`)
- `quoted`
- `approved`
- `rejected`
- `cancelled`
- `converted` (legacy, solo lectura)

**Reglas:**
- Transiciones validadas por actor (`client` / `admin`).
- El cliente puede responder información adicional y cancelar en estados permitidos.
- El flujo guarda solicitud/eventos; no publica precios; no factura; no habilita accesos.

## 5. Flujo post-aceptación de presupuesto (operación real)

No existe un estado “accepted_by_customer” en código. El flujo implementado es de revisión/decisión comercial interna.

### 5.1 Secuencia recomendada por evidencia de código

1. **Cliente presenta solicitud comercial** en portal-clientes (autenticado) → estado `submitted`.
2. **Operador revisa en `/operaciones/commercial/requests`** (permiso `commercial.request.review`).
   - Puede pasar a `under_review`.
   - Puede pedir datos (`additional_information_required`) con mensaje al cliente.
   - Puede agregar nota interna.
   - Puede marcar `quoted`, `approved`, `rejected`, `cancelled` según transición permitida.
3. **Presupuesto/factura/cobro** se gestionan en **Invoice Ninja** (fuente comercial). Este repo no muestra creación automática de estos objetos al aprobar.
4. **Aprobación interna (`approved`)** en `/operaciones/commercial/requests/{id}/status`.
   - El controlador intenta `ensureInvoiceNinjaClient()`.
   - `CommercialLinkService::ensureClientForOrganization()`:
     - Reutiliza vínculo existente `os_customer.organization_invoice_ninja_link` si ya existe.
     - Si no existe, obtiene datos de organización y llama `InvoiceNinjaClientProvisioner::ensureClient()`.
     - **Fail-closed:** si `INVOICE_NINJA_WRITE_ENABLED` no está activo, no realiza escritura (ni alta) y retorna `write_disabled`; **la aprobación local no se revierte**.
     - Si la escritura está habilitada: busca por identificación fiscal/razón social; coincidencia exacta => enlaza; ambigüedad => revisión humana; sin coincidencias => crea cliente en Invoice Ninja y enlaza.
     - Audita resultado/errores.
   - La aprobación **no** crea factura, **no** registra pago, **no** activa entitlement y **no** crea usuario del portal.
5. **Registro administrativo de pago/condición comercial** en portal-clientes `/servicios` (superadmin):
   - Crear contrato (`pending_verification`) con referencias externas (presupuesto/factura/etc.), sin importes.
   - Verificar pago/condición (`commercial_verified`) con nota/evidencia administrativa.
6. **Activación técnica manual** en portal-clientes `/servicios` (superadmin):
   - Activar entitlement para organización + servicio + contrato verificado.
   - Requiere contrato `commercial_verified` y vigencia.
7. **Entrega de acceso técnico**:
   - Usuario autorizado crea API key en `/credentials` (se muestra una sola vez).

## 6. Alta en portal de clientes: usuario y clave

### 6.1 Alta de organización
- **No hay ruta de creación de organización en la UI de portal-clientes**: allí solo se listan, cambian y actualizan organizaciones (`/portal-clientes/{locale}/organizations`).
- No hay alta desde `/admin/organizations`: ese formulario crea `os_admin.organization` (organizaciones de colaboradores editoriales), sin vínculo ni sincronización con `os_customer`.
- El alta se hace por **aprovisionamiento manual autorizado** en la base `origen_codes_portal_clientes` (esquema `os_customer`), con `tools/sql/portal_clientes/provision_customer_organization.sql`: crea `os_customer.organization` y una `os_customer.invitation` con rol `organization_owner` (token en claro solo por correo, `token_hash` SHA-256 en base). El owner acepta en `/portal-clientes/{locale}/invitations/{token}` y `AuthService::acceptInvitation()` crea `os_customer.app_user` + `os_customer.membership` con auditoría. Desde entonces el owner invita al resto en `/portal-clientes/{locale}/members`.

### 6.2 Alta de usuarios (sin auto-registro público)
- No hay ruta pública de registro en `portal-clientes/Router.php`.
- El alta se hace por invitación:
  1. Admin/owner con permiso `member.invite` carga email y rol en `/members`.
  2. `MemberController::inviteSubmit()` crea invitación con token aleatorio (se guarda hash), con expiración (`invitation_hours`).
  3. Se envía email con enlace `/portal-clientes/{locale}/invitations/{token}`.
  4. El invitado abre el enlace, completa nombre visible + contraseña + confirmación.
  5. `AuthService::acceptInvitation()` valida token, valida contraseña, crea usuario, asigna membresía del rol invitado, marca invitación aceptada, audita e inicia sesión.

### 6.3 Login / reset de contraseña
- Login: `/portal-clientes/{locale}/login` (email + contraseña). Throttle por sujeto/IP/ventana; auditoría; sesión server-side.
- Reset:
  - `/forgot`: solicita email; genera token de reset (si existe usuario) y envía correo. Respuesta genérica para no filtrar existencia.
  - `/reset/{token}`: define nueva contraseña con política de seguridad.

### 6.4 Dominios / URLs

| Sistema | URL/base | Uso |
|---|---|---|
| Portal clientes | `PORTAL_CUSTOMER_BASE_URL` (default placeholder `https://portal-clientes.test.example.invalid`) + `/portal-clientes/{locale}/...` | Login, invitaciones, organizaciones, miembros, credenciales, servicios, billing, soporte |
| API pública | `https://api.origen.ar` (config/README) | Consumo API con `X-API-Key` / Bearer |
| Invoice Ninja | `PORTAL_CUSTOMER_IN_BASE_URL` (default `https://gestion.uriarte.ar`) | Presupuesto/factura/cobro/portal nativo de facturación |
| Operaciones internas | `/operaciones/...` | Gestión interna comercial/solicitudes públicas |

Notas:
- No se observó allowlist por dominio de email para usuarios del portal; se valida formato/unicidad/estado.
- `Config::isTrustedForwardedProto()` solo confía en `X-Forwarded-Proto` desde proxies explícitos (`PORTAL_CUSTOMER_TRUSTED_PROXIES`).

## 7. Generación de API key por el cliente

**Ruta:** `/portal-clientes/{locale}/credenciales` (`CredentialController`, `ApiCredentialService`).

**Permisos:** `credential.read/create/rotate/revoke`. El servicio además exige superadmin activo (`requireSuperAdmin()`).

**Crear clave:**
1. Usuario autorizado envía formulario (nombre opcional).
2. El servidor genera secreto `org_` + 24 bytes aleatorios (48 hex).
3. Calcula `key_prefix` (12) y `key_last4`.
4. Inserta en `public.api_clients`:
   - esquema nuevo (V11): `key_hash` HMAC-SHA-256 con `API_KEY_PEPPER` + metadata (`key_prefix`, `key_last4`, versión de pepper), sin guardar texto plano;
   - fallback legacy: `api_key` en texto plano solo si el esquema viejo no tiene columnas hash.
5. Audita `credential.created`.
6. Muestra el secreto **una sola vez** (flash en sesión/UI). No se vuelve a mostrar.

**Rotar:** genera nuevo secreto para la misma credencial activa; actualiza hash/prefix/last4; audita.
**Revocar:** marca `is_active = FALSE`; audita.

**Validación en API:** `ApiKeyAuthenticator` valida contra `public.api_clients` (y también soporta trial en `public.api_trial_clients`).

## 8. Pago al cliente y asiento en el sistema

### 8.1 Cobro/pago (comercial)
- **Dónde se hace:** Invoice Ninja (`gestion.origen.ar`), fuente de verdad comercial/financiera.
- **Evidencia en código:** lectura/enlace de cliente y URL de portal de facturación; provisión idempotente de cliente solo si está habilitada la escritura.
- **No evidenciado:** creación automática de presupuesto/factura/pago desde aprobación; webhooks de pago; sincronización automática de pagos a `os_customer`.

### 8.2 Asiento/registro interno (portal-clientes)
- **Dónde se hace:** `/portal-clientes/{locale}/servicios` (superadmin).
- **Pasos:**
  1. **Crear contrato**: organización, estado (`pending_verification` recomendado), referencias externas (`external_quote_id`, `external_invoice_id`, etc.), vigencia. Se guarda en `os_customer.contract` sin importes.
  2. **Verificar pago/condición**: marca `commercial_verified` con `verified_by_user_id`, fecha y nota/referencias. Es una verificación administrativa basada en evidencia externa.
  3. **Activar entitlement**: crea/activa `os_customer.entitlement` para el servicio si el contrato está verificado y vigente.
- **Auditoría:** eventos como `contract.created`, `contract.commercial_verified`, `entitlement.activated`.

## 9. Cuándo usar cada sistema

### Invoice Ninja (`gestion.origen.ar`)
Usar para:
- Alta comercial de cliente (cuando corresponda).
- Presupuesto, factura, cobro/pago y estado financiero.
- Portal nativo de facturación del cliente.

Variables relevantes:
- `PORTAL_CUSTOMER_IN_MODE` (`mock|http`)
- `PORTAL_CUSTOMER_IN_BASE_URL`
- `PORTAL_CUSTOMER_IN_API_PREFIX`
- `PORTAL_CUSTOMER_IN_TOKEN`
- `PORTAL_CUSTOMER_IN_ALLOW_TEST_CALLS`
- `INVOICE_NINJA_WRITE_ENABLED` (gate de escritura; default apagado)

### Portal de clientes (`/portal-clientes/{locale}/...`)
Usar para:
- Acceso de usuarios/clientes.
- Consulta, cambio y actualización de organización (la alta administrativa es en `/admin/organizations`).
- Invitaciones y aceptación con contraseña.
- Gestión de miembros/roles.
- Solicitudes comerciales del cliente (crear, ver, responder info, cancelar).
- Registro administrativo de contratos y verificación de pago/condición (superadmin).
- Activación/suspensión/revocación de entitlements (superadmin).
- Creación/rotación/revocación de API keys.
- Acceso al enlace de facturación (Invoice Ninja).
- Soporte.

Variables relevantes:
- `PORTAL_CUSTOMER_BASE_URL`
- `PORTAL_CUSTOMER_DB_*`
- `PORTAL_CUSTOMER_TRUSTED_PROXIES`
- Configuración auth/session/SMTP (`Config.php` / `README-ENV.md`)
- `API_KEY_PEPPER`

### /operaciones
Usar para:
- `/operaciones/commercial`: organizaciones, vínculos Invoice Ninja y revisiones de matching.
- `/operaciones/commercial/requests`: bandeja comercial; detalle/PDF; cambio de estado; pedido de información; nota interna; aprobación (dispara ensure cliente IN).
- `/operaciones/solicitudes`: solicitudes públicas (`public_service_request`), incluidas demos.

Variables/campos operativos relevantes:
- Solicitud comercial: `status`, `reason`, `resolution_note`, `visibility` (`internal`/`customer`), `message`, `request_id`, `organization_id`, `reference`.
- Vínculo IN: `decision` (link/reject etc.), `client_id`, `note`; resultados `linked/ambiguous/not_found/write_disabled/error`.

## 10. Notificaciones

### Comprobado
- **Invitación portal-clientes:** email con link de invitación (`CustomerNotification::invitation`).
- **Reset de contraseña:** email con link de reset (`CustomerNotification::passwordReset`).
- **Solicitud comercial:** eventos/auditoría y mensajes visibles según visibilidad en portal; pedido de información queda registrado. No se observó email SMTP específico en `src/Commercial/ServiceRequestService` para cambios de estado.
- **Solicitud pública no demo:** notificación interna + confirmación al solicitante (según flujo público).
- **Solicitud pública demo (estado local actual):** solo correo de acceso demo al solicitante; WhatsApp operador con marca `[DEMO 10D EMITIDA]`.
- **Soporte:** notificación WhatsApp operativa (OpenWA) según configuración.

### No evidenciado / no automático
- No se encontró cron/scheduler/job para avisos de vencimiento de cuota/entitlement/contrato.
- No se encontró notificación automática por “cuota por vencer” o “servicio vencido”.

## 11. Estado de cuota: “al día”, vencimiento y avisos

### 11.1 Qué datos existen hoy

| Objeto | Campos útiles | Uso |
|---|---|---|
| Demo API (`public.api_trial_clients`) | `expires_at`, estado activo, rate limit/cuota diaria | Acceso técnico demo; se puede calcular tiempo restante |
| Entitlement (`os_customer.entitlement`) | `status`, `starts_at`, `expires_at`, `decision_at`, `contract_id` | Acceso técnico por servicio |
| Contrato (`os_customer.contract`) | `status`, `valid_from`, `valid_to`, referencias externas | Verificación administrativa comercial |
| Sesión/reset/invitación/membresía | `expires_at`/`valid_to` | Vencimientos técnicos, no cuota comercial |

### 11.2 Qué NO existe hoy
- No hay modelo de cuota mensual, próximo pago, saldo, mora o “al día” comercial en `os_customer`.
- No hay reporte/pantalla que consolide por cliente: al día / vencido / vence en N días.
- No hay aviso automático de vencimiento.

### 11.3 Cómo responder hoy (operación manual)
- **¿Está al día con el pago?** Consultar en **Invoice Ninja** (fuente de verdad comercial).
- **¿Tiene acceso técnico activo?** Consultar en portal-clientes `/servicios` (entitlement activo/suspendido/revocado/expirado y contrato verificado/vigente).
- **¿Cuánto falta para que termine?**
  - Demo: `public.api_trial_clients.expires_at`.
  - Entitlement/contrato: `expires_at` / `valid_to` si fueron cargados. Si son `NULL`, no hay vencimiento técnico cargado.
- **Notificación de vencimiento:** manual (correo/WhatsApp/soporte) hasta implementar un mecanismo automatizado.

## 12. Checklist operativo para cliente nuevo

### A. Demo API (10 días)
1. Solicitar desde `/solicitud`.
2. Confirmar recepción de un solo correo demo con clave.
3. Validar consumo API y registrar `expires_at`.
4. Controlar expiración/cuota (no hay aviso automático).

### B. Cliente comercial
1. Crear/ubicar organización en portal-clientes.
2. Invitar usuario owner/admin y confirmar aceptación (define contraseña).
3. Recibir solicitud comercial en portal-clientes o registrar gestión interna.
4. Gestionar presupuesto/factura/cobro en Invoice Ninja.
5. En `/operaciones/commercial/requests`, avanzar estados hasta `approved` solo cuando corresponda.
6. Confirmar efecto del vínculo IN (si `INVOICE_NINJA_WRITE_ENABLED` está apagado, esperar `write_disabled` sin alta externa).
7. En portal-clientes `/servicios`, crear contrato con referencias externas y verificar pago/condición con evidencia.
8. Activar entitlement correspondiente.
9. Crear API key en `/credentials` y guardarla en gestor seguro (se muestra una sola vez).
10. Validar acceso API y responsable de la clave.
11. Controlar pago en Invoice Ninja y vigencia técnica en portal-clientes.

## 13. Pendientes / decisiones para cerrar operación

- Definir política final de activación comercial (quién/cuándo marca verificado y activa).
- Definir si y cuándo habilitar `INVOICE_NINJA_WRITE_ENABLED` en producción.
- Definir responsable de cargar `valid_to`/`expires_at` en contratos/entitlements.
- Definir si el control de “al día” se consultará solo en Invoice Ninja o se agregará sincronización/caché local.
- Si se requieren avisos automáticos: definir fuente de vencimiento, días previos, canal, plantilla, idempotencia y auditoría.
- Confirmar con prueba controlada el flujo comercial completo en entorno de prueba antes de usarlo con cliente real.
