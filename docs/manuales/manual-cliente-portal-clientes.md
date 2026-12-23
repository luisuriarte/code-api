# Manual de cliente — Portal de clientes

**Fecha:** 2026-12-23  
**Audiencia:** usuarios de una organización cliente (owner/admin/técnico/solo lectura según rol).  
**URL base:** `PORTAL_CUSTOMER_BASE_URL` + `/portal-clientes/{locale}/...` (locales: `es-AR`, `en`, `pt-BR`). Ejemplo: `/portal-clientes/es-AR/login`.  
**Evidencia:** `portal-clientes/Router.php`, `Controllers/{Auth,Invitation,Organization,Member,Credential,Service,CustomerRequest,Billing,Support}Controller.php`, `Services/{AuthService,ApiCredentialService,CustomerNotification}.php`, `Views/*`.

> **Regla de privacidad:** no capturar contraseñas, tokens de invitación/reset ni claves API completas. En capturas de credenciales mostrar solo prefijo/últimos 4 dígitos o usar `org_XXXX...`.

## 1. Acceso y cuenta

### 1.1 Alta por invitación (no hay auto-registro)
1. Un administrador de la organización invita tu email desde `/portal-clientes/{locale}/members` (permiso `member.invite`).
2. Recibís un correo con enlace a `/portal-clientes/{locale}/invitations/{token}`. El token expira (`invitation_hours`).
3. Abrís el enlace, completás **Nombre y apellido**, **Contraseña** (mínimo 12 caracteres) y enviás.
4. El sistema crea tu usuario, asigna el rol de la invitación, marca la invitación como aceptada, audita e inicia sesión.

**[CAPTURA CLI-02]**
- **Pantalla:** correo de invitación + `/portal-clientes/{locale}/invitations/{token}`.
- **Qué debe verse:** organización invitada, email invitado, campos Nombre y apellido / Contraseña, botón de aceptación.
- **Pie sugerido:** *«Aceptación de invitación: el usuario define su nombre visible y contraseña. El enlace vence según configuración.»* *(tapar token/email real)*

### 1.2 Iniciar sesión
- Ruta: `/portal-clientes/{locale}/login`.
- Campos: Email y Contraseña.
- Hay límite de intentos (throttle por sujeto/IP). Si falla, se muestra error genérico.

**[CAPTURA CLI-01]**
- **Pantalla:** `/portal-clientes/es-AR/login`.
- **Qué debe verse:** logo, Email, Contraseña, «Ingresar», «Olvidé mi contraseña».
- **Pie sugerido:** *«Login del portal de clientes.»*

### 1.3 Olvidé mi contraseña / restablecer
1. En login, ir a `/portal-clientes/{locale}/forgot`.
2. Ingresar email y enviar. La respuesta es genérica (no confirma si el email existe).
3. Si el usuario existe, llega un correo con enlace `/portal-clientes/{locale}/reset/{token}`.
4. Abrir el enlace, cargar nueva contraseña (mínimo 12 caracteres) y confirmar.

**[CAPTURA CLI-03]**
- **Pantalla:** `/forgot` y `/reset/{token}` (dos capturas o una compuesta).
- **Qué debe verse:** campo email; luego campo nueva contraseña y botón de guardado.
- **Pie sugerido:** *«Restablecimiento de contraseña con token de un solo uso y vencimiento.»* *(tapar token)*

### 1.4 Cerrar sesión
- Botón/formulario `POST /portal-clientes/{locale}/logout`.

## 2. Inicio y organización

### 2.1 Inicio
- Ruta: `/portal-clientes/{locale}/`.
- Muestra accesos según permisos de la organización activa.

**[CAPTURA CLI-04]**
- **Pantalla:** `/portal-clientes/es-AR/`.
- **Qué debe verse:** organización activa y tarjetas/menú de secciones disponibles.
- **Pie sugerido:** *«Home del portal de clientes con la organización activa.»*

### 2.2 Organizaciones
- Ruta: `/portal-clientes/{locale}/organizations`.
- Permite **cambiar** organización activa (`POST /organizations/switch`) y **actualizar** datos visibles (`POST /organizations/update`, según permisos).
- La creación de una organización nueva no se hace desde esta pantalla: la realiza un administrador interno en `/admin/organizations`.

**[CAPTURA CLI-05]**
- **Pantalla:** `/portal-clientes/es-AR/organizations`.
- **Qué debe verse:** organización activa, selector/listado para cambiar y formulario de actualización.
- **Pie sugerido:** *«Gestión de organización activa. El alta inicial de la organización la realiza Origen Salud.»*

## 3. Miembros y roles

- Ruta: `/portal-clientes/{locale}/members` (permiso `member.read`).
- Acciones:
  - **Invitar** (`POST /members/invite`, permiso `member.invite`): email + rol.
  - **Cambiar rol** (`POST /members/role`).
  - **Revocar** (`POST /members/revoke`).
- Los roles/permisos son los del portal-clientes (p. ej. owner/admin/técnico/observador, según configuración RBAC del portal).

**[CAPTURA CLI-06]**
- **Pantalla:** `/portal-clientes/es-AR/members`.
- **Qué debe verse:** tabla de miembros, invitaciones pendientes, formulario de invitación con rol.
- **Pie sugerido:** *«Miembros de la organización: invitación, cambio de rol y revocación.»*

## 4. Solicitud de servicios

### 4.1 Crear solicitud
- Ruta: `/portal-clientes/{locale}/servicios` (permiso `service.read` para ver; `service.request` para solicitar).
- El catálogo mostrado es **informativo/verificado** (`os_customer.service`, estado `available`); no publica precios ni habilita accesos automáticamente.
- Seleccionar uno o más servicios y agregar nota opcional. Enviar con `POST /servicios/request`.

**[CAPTURA CLI-09]**
- **Pantalla:** `/portal-clientes/es-AR/servicios` (bloque «Catálogo verificado» + «Solicitar servicios»).
- **Qué debe verse:** checkboxes de servicios, nota y botón de envío.
- **Pie sugerido:** *«Solicitud de servicios desde el portal. El catálogo es informativo y no otorga permisos técnicos.»*

### 4.2 Seguimiento y respuesta
- Listado de solicitudes propias: tabla «Solicitudes» en `/servicios`.
- Detalle: `/portal-clientes/{locale}/servicios/requests/{id}`.
- Estados posibles (ciclo comercial): `submitted`, `under_review`, `additional_information_required` (`needs_info` legacy), `quoted`, `approved`, `rejected`, `cancelled`.
- Si el estado requiere información, el cliente puede responder (`POST .../answer`).
- El cliente puede cancelar cuando la transición está permitida (`POST .../cancel`).

**[CAPTURA CLI-10]**
- **Pantalla:** `/portal-clientes/es-AR/servicios/requests/{id}`.
- **Qué debe verse:** referencia, estado, ítems, historial/eventos, caja de respuesta (si aplica) y cancelación (si aplica).
- **Pie sugerido:** *«Detalle de solicitud: estado, historial y acciones disponibles para el cliente.»*

## 5. Credenciales API

- Ruta: `/portal-clientes/{locale}/credentials` (permisos `credential.read/create/rotate/revoke`; la operación exige superadmin activo según `ApiCredentialService`).
- **Crear** (`POST /credentials/create`): genera una clave `org_...` en el servidor. La clave completa se muestra **una sola vez**; guardar en un gestor seguro.
- **Rotar** (`POST /credentials/rotate`): reemplaza el secreto de una credencial activa.
- **Revocar** (`POST /credentials/revoke`): desactiva la credencial (`is_active = FALSE`).
- La tabla muestra prefijo, últimos 4 caracteres, estado y fechas. Nunca vuelve a mostrar el secreto.
- Las claves se guardan como hash con pepper (`API_KEY_PEPPER`, esquema V11) en `public.api_clients`.

**[CAPTURA CLI-07]**
- **Pantalla:** `/portal-clientes/es-AR/credentials`.
- **Qué debe verse:** tabla con prefijo/últimos 4/estado y formularios/botones de crear, rotar, revocar.
- **Pie sugerido:** *«Gestión de credenciales API: el sistema solo conserva el hash; el secreto se muestra una vez.»*

**[CAPTURA CLI-08]**
- **Pantalla:** mensaje inmediato después de crear/rotar.
- **Qué debe verse:** aviso de copia única y la clave (enmascarada para el manual).
- **Pie sugerido:** *«La clave completa se muestra una sola vez. Guardarla antes de salir de la pantalla.»*

## 6. Facturación

- Ruta: `/portal-clientes/{locale}/billing`.
- Si la organización está vinculada a Invoice Ninja, el portal intenta obtener un enlace de acceso al portal nativo de facturación; si no, muestra la URL general configurada.
- `GET /billing/open` redirige al enlace externo cuando está disponible.
- La facturación, presupuestos, facturas y pagos se administran en **Invoice Ninja** (`gestion.origen.ar`), no en este portal.

**[CAPTURA CLI-11]**
- **Pantalla:** `/portal-clientes/es-AR/billing`.
- **Qué debe verse:** botón/enlace «Abrir facturación» y texto aclaratorio.
- **Pie sugerido:** *«Facturación: el portal de clientes enlaza al portal nativo de Invoice Ninja.»*

## 7. Soporte

- Ruta: `/portal-clientes/{locale}/support`.
- Funciones disponibles según configuración:
  - **SSO a FreeScout** (`POST /support/sso`) cuando `FREESCOUT_SSO_ENABLED` está activo.
  - **Listado de tickets, creación y respuesta** (`POST /support/create`, `POST /support/reply`) cuando la integración FreeScout está habilitada.
  - Enlaces de contacto/documentación.
- Las notificaciones operativas de soporte pueden salir por WhatsApp (OpenWA) según configuración.

**[CAPTURA CLI-12]**
- **Pantalla:** `/portal-clientes/es-AR/support`.
- **Qué debe verse:** botón «Abrir Soporte» (SSO), tickets existentes, formulario de nuevo ticket.
- **Pie sugerido:** *«Soporte desde el portal: SSO a FreeScout y/o tickets embebidos según configuración.»*

## 8. Problemas frecuentes

| Problema | Causa probable | Acción |
|---|---|---|
| El enlace de invitación no funciona | Token vencido, usado o inválido | Pedir nueva invitación a un admin de la organización |
| No puedo invitar miembros | Falta permiso `member.invite` o rol | Revisar rol en `/members` |
| No veo botón para crear API key | Falta `credential.create` o no sos superadmin activo | Revisar permisos/rol; la creación está restringida en `ApiCredentialService` |
| Perdí la API key | El secreto no se guarda en claro | Rotar la credencial y actualizar el sistema consumidor |
| No puedo solicitar servicios | Falta `service.request` o no hay organización activa | Seleccionar organización y revisar permisos |
| La facturación no abre el portal directo | Organización no vinculada o falta configuración IN | Usar la URL general mostrada y contactar a Origen Salud |
