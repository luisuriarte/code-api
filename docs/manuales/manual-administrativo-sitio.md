# Manual del administrativo — pasos y pantallas por caso

**Fecha:** 2026-12-27  
**Audiencia:** personal administrativo de Origen Salud que gestiona altas de clientes, cobros, vínculos, habilitaciones y colaboradores.  
**Acceso:** manual interno; requiere sesión `/admin` y HTTPS en producción.  
**Evidencia:** `docs/manuales/manual-administrador-portal-clientes.md`, `manual-operador-operaciones.md`, `manual-cobranza-invoice-ninja.md`, `manual-colaboradores-codigos-descripciones-uvr-admin.md`, `manual-cliente-portal-clientes.md`, `tools/sql/portal_clientes/provision_customer_organization.sql`.

> **Cómo usar este manual:** cada captura se indica entre paréntesis en el paso correspondiente (**Captura SIT-NN**): pantalla/URL, qué debe verse y pie sugerido. Mostrar siempre URL y encabezado. Tapar contraseñas, tokens, claves API completas, CUITs y emails reales; usar entorno de prueba o datos ficticios.

## Mapa rápido: qué página abrir en cada caso

| Caso | Página / sistema | Quién ingresa | Resultado |
|---|---|---|---|
| Alta comercial del cliente | `https://gestion.origen.ar` (Invoice Ninja) | Administrativo | Cliente con razón social, CUIT y email de contacto |
| Alta de la organización del cliente | Sin UI: `tools/sql/portal_clientes/provision_customer_organization.sql` en `origen_codes_portal_clientes` | Personal autorizado | `os_customer.organization` + invitación `organization_owner` |
| Aceptación del primer owner | `/portal-clientes/es-AR/invitations/{token}` | Responsable del cliente | `app_user` + `membership organization_owner` |
| Login y alta del equipo del cliente | `/portal-clientes/es-AR/login` → `/portal-clientes/es-AR/members` | Owner / admin de la organización cliente | Usuarios invitados con roles del portal |
| Solicitud de servicios del cliente | `/portal-clientes/es-AR/servicios` | Usuario con `service.request` | `os_customer.service_request` en `submitted` |
| Revisión y aprobación comercial | `/operaciones/commercial/requests` | Sesión `/admin` + `commercial.request.review` | Solicitud `under_review` → `approved` |
| Vínculo con Invoice Ninja | `/operaciones/commercial/organizations/{id}` | Sesión `/admin` + `commercial.link.manage` | `client_id` opaco enlazado |
| Ambigüedad de coincidencia | `/operaciones/commercial/reviews/{id}/resolve` | Sesión `/admin` | Decisión humana, sin duplicados |
| Presupuesto, factura y cobro | `https://gestion.origen.ar` | Administrativo / Cobranza | Fuente de verdad comercial |
| Contrato, pago verificado y habilitación | `/portal-clientes/es-AR/servicios` → «Panel del operador» | Superadmin de `/portal-clientes` | Entitlement `active` |
| Entrega de clave API | `/portal-clientes/es-AR/credentials` | Superadmin de `/portal-clientes` | Clave `org_...`, se muestra una sola vez |
| Facturación lado cliente | `/portal-clientes/es-AR/billing` | Usuario del cliente | Enlace al portal de Invoice Ninja |
| Alta de organización de colaboradores | `/admin/organizations` | Sesión `/admin` + `admin.orgs.manage` | `os_admin.organization` — **no** crea clientes |
| Invitación de colaboradores editoriales | `/admin/invitations` → `/admin/invite` | Sesión `/admin` + `admin.invites.manage` | Usuario `os_admin` + grants por catálogo |
| Demo API (sin cuenta) | `/es-AR/solicitud` | Solicitante externo | Clave `org_demo_...` por correo, 10 días |

**Reglas que gobiernan todo el flujo:** no hay auto-registro de clientes ni de usuarios; no hay sincronización de pagos ni webhooks desde Invoice Ninja; aprobar una solicitud no factura, no cobra ni habilita accesos; `/admin/organizations` y `/portal-clientes` son bases separadas sin sincronización.

---

## 1. Caso: dar de alta un cliente nuevo (paso a paso)

Ejemplo de responsable: `cliente.ejemplo@origen.ar`. Ese email en Invoice Ninja es **contacto comercial**; para ingresar al portal de clientes debe además recibir una invitación en `os_customer`.

### Paso 1 — Alta comercial en Invoice Ninja
1. Abrir `https://gestion.origen.ar` y crear el cliente con razón social, identificador fiscal (CUIT) y email de contacto del responsable.
2. Registrar el `client_id` opaco que devuelve Invoice Ninja; no copiar precios ni importes al sistema propio.

(**Captura SIT-01**: Invoice Ninja `https://gestion.origen.ar` → ficha del cliente recién creado; mostrar razón social, identificador fiscal, contacto y estado; pie sugerido: *«Alta comercial del cliente: Invoice Ninja es la fuente de verdad de clientes, presupuestos y cobros.» *(tapar CUIT/contacto real)*)

### Paso 2 — Aprovisionar la organización y el primer owner (`os_customer`)
**No hay pantalla para esto.** `/admin/organizations` crea organizaciones de colaboradores, no de clientes. Se ejecuta con autorización en la base aislada `origen_codes_portal_clientes`:
1. Generar token y hash: `php -r '$raw = bin2hex(random_bytes(32)); echo "TOKEN=" . $raw . PHP_EOL . "HASH=" . hash("sha256", $raw) . PHP_EOL;'`
2. Ejecutar `tools/sql/portal_clientes/provision_customer_organization.sql` con `psql -v` y `org_code`, `legal_name`, `display_name`, `owner_email` (`cliente.ejemplo@origen.ar`), `invite_token_hash` y `invite_expires_at`. Probar antes en `origen_codes_portal_clientes_test` con datos ficticios; **no ejecutar SQL en producción sin autorización**.
3. Enviar el enlace `/portal-clientes/es-AR/invitations/{token}` al responsable por el canal autorizado. El token en claro **nunca** se guarda ni se loguea.

(**Captura SIT-02**: consola/terminal con el comando de aprovisionamiento parametrizado y el resultado `organization_id` + invitación `organization_owner`, con token, hash y emails tapados; pie sugerido: *«Aprovisionamiento autorizado de la organización de cliente y su invitación de owner; sin pantalla de alta.» *(tapar token/hash/email real)*)

### Paso 3 — El responsable acepta la invitación
1. Abrir `/portal-clientes/es-AR/invitations/{token}`.
2. Completar **Nombre y apellido** y **Contraseña** (mínimo 12 caracteres) y aceptar.
3. `AuthService::acceptInvitation()` crea `app_user` + `membership` con rol `organization_owner`, marca la invitación aceptada y audita `invitation.accepted`.

(**Captura SIT-03**: `/portal-clientes/es-AR/invitations/{token}`; mostrar organización invitada, email, campos Nombre y apellido / Contraseña y botón de aceptación; pie sugerido: *«Aceptación de la invitación del primer owner: define su contraseña y queda activo en la organización.» *(tapar token/email real)*)

### Paso 4 — Ingreso y alta del equipo del cliente
1. Owner abre `/portal-clientes/es-AR/login` e ingresa con su email y contraseña.
2. Abre `/portal-clientes/es-AR/members` → «Invitar miembro» y carga email + rol (`organization_admin`, `technical_admin`, `developer` o `viewer`).
3. Cada invitado recibe el enlace por correo y completa su alta en `/portal-clientes/es-AR/invitations/{token}`.

(**Captura SIT-04**: `/portal-clientes/es-AR/members`; mostrar tabla de miembros, invitaciones pendientes y formulario «Invitar miembro» con selector de rol; pie sugerido: *«Equipo de la organización cliente: solo owner/admin tienen member.invite.» *(tapar emails reales)*)

### Paso 5 — El cliente solicita servicios
1. Abrir `/portal-clientes/es-AR/servicios`.
2. Marcar los servicios del catálogo verificado, agregar una nota opcional y enviar (`POST /servicios/request`).
3. La solicitud queda en `os_customer.service_request` con estado `submitted` y referencia `SR-...`. El catálogo **no** otorga permisos técnicos ni publica precios.

(**Captura SIT-05**: `/portal-clientes/es-AR/servicios` → bloques «Catálogo verificado» y «Solicitar servicios»; pie sugerido: *«Solicitud de servicios autenticada del cliente; no habilita accesos automáticamente.»*)

### Paso 6 — Revisión y aprobación en `/operaciones`
1. Ingresar con sesión `/admin` y abrir `/operaciones/commercial/requests`.
2. Filtrar por estado/organización y abrir la referencia `SR-...`.
3. Cambiar a `under_review` y luego a `approved` según transición permitida (o pedir datos con `additional_information_required`).

(**Captura SIT-06**: `/operaciones/commercial/requests` y el detalle de la solicitud; mostrar filtros, referencia, estado anterior y posterior; pie sugerido: *«Revisión comercial interna: la aprobación no crea factura, cobro ni usuario del portal.»*)

### Paso 7 — Vincular la organización con el cliente de Invoice Ninja
1. Abrir `/operaciones/commercial/organizations/{id}`.
2. Revisar/actualizar el identificador fiscal (`tax-id`), ejecutar `search` y, ante coincidencia exacta, ejecutar `link` con el `client_id` opaco.
3. Ante `needs_review`, **no** crear duplicado: resolver en `/operaciones/commercial/reviews/{id}/resolve` con nota de decisión.
4. Hacer este paso antes de aprobar si `INVOICE_NINJA_WRITE_ENABLED=false` (apagado por defecto): `ensureClientForOrganization()` reutiliza el vínculo activo (`already_linked`) sin intentar escribir en Invoice Ninja.

(**Captura SIT-07**: `/operaciones/commercial/organizations/{id}`; mostrar razón social, resultado de `search`, `client_id` vinculado y botones «Vincular»/«Desvincular»; pie sugerido: *«Vínculo organización técnica ↔ cliente de Invoice Ninja; solo circulan identificadores opacos.» *(tapar CUIT real)*)

### Paso 8 — Presupuesto, factura y cobro en Invoice Ninja
1. En `https://gestion.origen.ar`, emitir presupuesto y factura al cliente y confirmar el cobro.
2. Tomar nota de la referencia externa del cliente y del ítem para el contrato del paso siguiente. **No** copiar importes al sistema propio.

(**Captura SIT-08**: presupuesto/factura cobrada en Invoice Ninja; mostrar referencia, estado de cobro y cliente; pie sugerido: *«Cobro confirmado en Invoice Ninja: evidencia comercial para la verificación manual.» *(tapar CUIT/importes reales)*)

### Paso 9 — Contrato, verificación de pago y activación técnica
Superadmin abre `/portal-clientes/es-AR/servicios` → **«Panel del operador»** (visible solo para superadmins activos de `os_customer`):
1. **Nuevo contrato**: `organization_id`, `client_ref` e `item_ref` opacos → `pending_verification`, sin importes.
2. **Verificar pago** recién después del paso 8: `ContractRepository::markPaymentVerified()` exige `status='pending'` y pasa a `active` con `commercial_condition='payment_confirmed'`, registrando actor y fecha.
3. **Crear entitlement** (`pending_activation`) y **Activar**: exige contrato verificado y vigente; si falta la verificación, se bloquea con `payment_required`.

(**Captura SIT-09**: `/portal-clientes/es-AR/servicios` → «Panel del operador», tarjetas de contrato/verificación y tabla «Habilitaciones pendientes de revisión» con botón Activar; pie sugerido: *«Verificación comercial y activación técnica son dos decisiones manuales separadas, auditadas y sin importes.»*)

### Paso 10 — Entrega de credenciales y facturación al cliente
1. Superadmin abre `/portal-clientes/es-AR/credentials` → **Crear**: genera `org_...`; el secreto se muestra **una sola vez** y se guarda como hash (`API_KEY_PEPPER`).
2. El cliente consulta `/portal-clientes/es-AR/billing` para abrir su facturación en Invoice Ninja y `/portal-clientes/es-AR/servicios` para ver sus habilitaciones.

(**Captura SIT-10**: `/portal-clientes/es-AR/credentials`; mostrar prefijo, últimos 4 caracteres, estado y aviso de copia única con la clave tapada; pie sugerido: *«Clave API: se muestra una sola vez; el sistema conserva solo el hash.» *(nunca capturar la clave completa)*)

---

## 2. Caso: alta de un colaborador u organización de colaboradores

`/admin` gestiona **colaboradores editoriales** (`os_admin`), no clientes. Un mismo Colegio profesional puede existir en ambos lados, pero **no hay sincronización**.

1. Sesión en `/admin/login` → `/admin/organizations` → crear organización con código, razón social y tipo (`external`, `ministry`, `health_center`, `university`, `professional_council`, `vendor`, `ngo`, `other`). Permiso `admin.orgs.manage`.
2. `/admin/organizations/{id}` → asignar miembros, actualizar o reactivar.
3. `/admin/invitations` → cargar organización, email, rol y **grants por catálogo** (`view`, `propose`, `edit_draft`, `review`, `approve`, `publish`); se envía correo con `/admin/invite?token=...`. Permiso `admin.invites.manage`.
4. Ajustar grants existentes en `/admin/grants/{membership_id}`.

(**Captura SIT-11**: `/admin/organizations` y `/admin/invitations` con el selector de organización/rol y chips de grants por catálogo; pie sugerido: *«Gestión de colaboradores editoriales: rol global más grants por catálogo. No da de alta clientes del portal.» *(tapar emails reales)*)

---

## 3. Caso: invitar a otro usuario de una organización cliente

Solo aplica si la organización ya existe en `os_customer` y hay un `organization_owner` o `organization_admin` activo:
1. Login en `/portal-clientes/es-AR/login` con esa cuenta.
2. `/portal-clientes/es-AR/members` → «Invitar miembro» → email + rol (`organization_admin`, `technical_admin`, `developer`, `viewer`).
3. El invitado abre `/portal-clientes/es-AR/invitations/{token}` y define su contraseña.

Quien no tenga `member.invite` (por ejemplo `technical_admin`, `developer` o `viewer`) no ve el formulario y recibe `403` al enviar. Un superadmin de Origen Salud **tampoco** obtiene `member.invite` automáticamente: necesita membresía activa con rol owner/admin en esa organización.

---

## 4. Caso: consultar si un cliente está al día o tiene acceso

| Pregunta | Dónde mirar | Qué significa |
|---|---|---|
| ¿Está al día con el pago? | `https://gestion.origen.ar` (Invoice Ninja) | Fuente de verdad comercial; no hay sincronización |
| ¿Está vinculada la organización? | `/operaciones/commercial/organizations/{id}` | `client_id` activo, sin importes copiados |
| ¿Tiene acceso técnico? | `/portal-clientes/es-AR/servicios` | Entitlement `active` y contrato `commercial_verified` vigente |
| ¿Puede usar la API? | `/portal-clientes/es-AR/credentials` | Credencial activa + entitlement vigente |
| ¿Puede invitar usuarios? | `/portal-clientes/es-AR/members` | Membresía activa con `organization_owner` o `organization_admin` |

---

## 5. Caso: problemas frecuentes y pantalla de diagnóstico

| Síntoma | Pantalla a abrir | Acción |
|---|---|---|
| El responsable no recibe el enlace de invitación | `/portal-clientes/es-AR/members` → invitaciones pendientes | Revisar email, estado y vencimiento; reenviar solo si corresponde |
| «Token inválido» al aceptar | Correo del invitado | El token venció o ya se usó; generar una invitación nueva |
| No aparece «Panel del operador» | `/portal-clientes/es-AR/servicios` | La cuenta no es superadmin activo en `os_customer` |
| «Pago requerido» al activar | `/portal-clientes/es-AR/servicios` → «Panel del operador» | Confirmar cobro en Invoice Ninja y ejecutar «Verificar pago» |
| Cliente no ve sus servicios | `/portal-clientes/es-AR/servicios` | Revisar entitlement (`pending_activation`, `suspended`, `revoked`, `expires_at`) |
| No aparece la organización para vincular | `/operaciones/commercial` | Falta el aprovisionamiento en `os_customer` (§1 paso 2) |
| No ve un catálogo en `/admin` | `/admin/grants/{membership_id}` | Revisar grants por catálogo del colaborador |
| Cliente demo no puede usar la clave | `/es-AR/solicitud` y correo de acceso | Demo de 10 días, una sola por email; vencimiento `403 trial_expired` |

---

## 6. Caso: demo API (sin cuenta ni aprobación)

1. Solicitante abre `/es-AR/solicitud` y elige **API Demo (10 días)** (`API-DEMO-10D`).
2. Completa el formulario y envía: se emite `org_demo_...`, se registra `SR-...` y **se envía un único correo de acceso** con clave, vencimiento UTC y límites. La clave no se muestra en pantalla.
3. Un reintento con el mismo email se rechaza (`trial_already_requested`) sin emitir nueva clave. La demo **no** crea organización, usuario ni vínculo con Invoice Ninja.

(**Captura SIT-12**: `/es-AR/solicitud` con `API-DEMO-10D` seleccionado y el aviso de confirmación; pie sugerido: *«Demo API: emisión automática de clave de 10 días por correo único, sin cuenta.» *(tapar datos reales y nunca capturar la clave)*)
