# Manual del operador — `/operaciones` (operaciones comerciales)

**Fecha:** 2026-12-23  
**Audiencia:** operadores internos con sesión `/admin` y permiso `commercial.link.read` / `commercial.request.review`.  
**URL base:** `/operaciones` (redirige a `/operaciones/commercial`; sin prefijo de idioma).  
**Evidencia:** `portal/Router.php` (`operations()`, `commercial()`), `portal/Controllers/CommercialOperationsController.php`, `src/Commercial/{ServiceRequestLifecycle,ServiceRequestService,CommercialLinkService,InvoiceNinjaClientProvisioner}.php`, `portal/Views/operaciones/commercial/*`, `README-ENV.md`.

> **Cómo usar este manual:** cada captura se indica **entre paréntesis** en el paso correspondiente (**Captura OPS-NN**): pantalla/URL, qué debe verse y pie sugerido. Usar entorno de prueba o datos ficticios; tapar emails, CUITs, tokens y claves. Mostrar siempre la URL y el encabezado. En aprobaciones, capturar el estado **antes** y **después**.

## 1. Alcance y separación de flujos

`/operaciones` es el área interna de **operaciones comerciales** (vínculos organización ↔ Invoice Ninja y solicitudes comerciales autenticadas de `os_customer.service_request`). Usa un DSN dedicado y la sesión interna compartida con `/admin`; **no** concede permisos de catálogos ni comparte identidad con `/portal-clientes`.

- **Flujo comercial autenticado** (`src/Commercial/*`, `os_customer.service_request`): se gestiona aquí.
- **Flujo público** (`portal/Services/ServiceRequestService.php`, `os_customer.public_service_request`): incluye la demo API y las consultas sin cuenta; **no** tiene bandeja web en `/operaciones` (ver §6).
- El alta idempotente de clientes en Invoice Ninja (I1) ocurre **solo tras aprobar** una solicitud y queda **apagada por defecto** con `INVOICE_NINJA_WRITE_ENABLED=false`.

---

## 2. Panel de vínculos comerciales

Ruta: `/operaciones/commercial` (permiso `commercial.link.read`). Muestra organizaciones, estado del vínculo y accesos a búsqueda/resolución de coincidencias.

1. Ingresar con sesión de administrador interno y abrir `/operaciones/commercial`.
2. Localizar la organización por razón social o CUIT y abrir su ficha.

(**Captura OPS-01**: `/operaciones/commercial`; mostrar listado de organizaciones, estado del vínculo comercial y navegación a «Solicitudes»; pie sugerido: *«Área interna de operaciones comerciales: vínculos entre organizaciones técnicas y clientes de Invoice Ninja.»)

### 2.1 Ficha de organización y vínculo
Ruta: `/operaciones/commercial/organizations/{id}`. Acciones `POST`: `tax-id`, `search`, `link`, `unlink`.

1. Revisar/actualizar el identificador fiscal (`tax-id`).
2. Ejecutar `search` para buscar coincidencias en Invoice Ninja por identificador fiscal y razón social.
3. Si la coincidencia es **exacta**, vincular (`link`) con el `client_id` opaco; nunca copiar precios, facturas ni pagos al sistema propio.

(**Captura OPS-02**: `/operaciones/commercial/organizations/{id}`; mostrar CUIT/razón social, resultado de la búsqueda en Invoice Ninja, `client_id` y botones «Vincular»/«Desvincular»; pie sugerido: *«Vínculo entre la organización técnica y el cliente de Invoice Ninja; solo circulan identificadores opacos.» *(tapar CUIT real)*)

### 2.2 Resolución humana de coincidencias ambiguas
Ruta de resolución: `POST /operaciones/commercial/reviews/{id}/resolve` (desde la ficha/panel de revisiones). Cuando `InvoiceNinjaGateway` devuelve `needs_review`, el sistema **no crea ni vincula** nada: deja registrado el conflicto para decisión humana.

1. Comparar los candidatos (identificador fiscal, razón social, contacto).
2. Elegir la coincidencia correcta o rechazarla, con nota de resolución.
3. Confirmar que el vínculo resultante sea el esperado antes de aprobar solicitudes.

(**Captura OPS-03**: panel de revisión de coincidencia + `/operaciones/commercial/reviews/{id}`; mostrar candidatos, motivo de ambigüedad y campo de decisión/nota; pie sugerido: *«Resolución humana de coincidencias ambiguas: ante duda, no se crea un cliente nuevo.»)

---

## 3. Bandeja de solicitudes comerciales

Ruta: `/operaciones/commercial/requests` (permiso `commercial.request.review`). Filtros `GET`: `status` y `organization_id`.

1. Filtrar por estado y organización para localizar la solicitud.
2. Abrir el detalle desde la referencia (`SR-...`).

(**Captura OPS-04**: `/operaciones/commercial/requests`; mostrar filtros Estado y Organización, tabla con referencia, organización, solicitante, estado y fecha; pie sugerido: *«Bandeja de solicitudes comerciales autenticadas (os_customer.service_request).»)

### 3.1 Estados y transiciones (`src/Commercial/ServiceRequestLifecycle.php`)
Estados canónicos: `submitted`, `under_review`, `additional_information_required`, `approved`, `rejected`, `cancelled`.  
Equivalencias de lectura para registros anteriores a V12.002: `received → submitted`, `needs_info → additional_information_required`, `converted → approved`.

| Estado actual | Transiciones permitidas |
|---|---|
| `submitted` | `under_review`, `additional_information_required`, `rejected`, `cancelled` |
| `under_review` | `additional_information_required`, `approved`, `rejected`, `cancelled` |
| `additional_information_required` | `under_review`, `approved`, `rejected`, `cancelled` |
| `approved`, `rejected`, `cancelled` | ninguna (terminales) |

El formulario de cambio de estado solo ofrece las transiciones permitidas; un intento inválido se rechaza con error y no altera el historial.

---

## 4. Detalle, PDF y acciones

### 4.1 Detalle de la solicitud
Ruta: `/operaciones/commercial/requests/{id}`. Muestra referencia, estado, organización, email solicitante, cliente vinculado en Invoice Ninja, nota de resolución, ítems (con código, nombre, precio/notas del producto cuando están disponibles), formularios de acción e historial de eventos append-only.

(**Captura OPS-05**: `/operaciones/commercial/requests/{id}`; mostrar encabezado con referencia y badge de estado, datos de organización, lista de servicios e historial de eventos; pie sugerido: *«Detalle de solicitud comercial: datos, ítems, cliente vinculado y transiciones disponibles según el ciclo.»)

### 4.2 Vista previa del PDF
Ruta: `/operaciones/commercial/requests/{id}/pdf` (abre en pestaña nueva; misma sesión y permiso que el detalle). Se usa para respaldo o comunicación comercial.

(**Captura OPS-06**: `/operaciones/commercial/requests/{id}/pdf`; mostrar primera página del PDF con referencia, organización, servicios y estado; pie sugerido: *«PDF de la solicitud para respaldo y comunicación; se genera detrás de la sesión de /admin.»)

### 4.3 Cambio de estado
Formulario `POST /operaciones/commercial/requests/{id}/status`: selector `status` (solo transiciones válidas), `reason` (máx. 64), `visibility` (`internal` o `client_visible`) y `resolution_note` (máx. 2000).

1. Elegir el nuevo estado y la visibilidad del evento.
2. Completar motivo y nota de resolución cuando corresponda.
3. Enviar y verificar en el historial el evento registrado con actor, fecha, estado anterior/nuevo y visibilidad.

(**Captura OPS-07**: bloque «Cambiar estado» en `/operaciones/commercial/requests/{id}`; mostrar selector de estados permitidos, `reason`, `visibility`, `resolution_note` y botón; pie sugerido: *«Cambio de estado gobernado: solo se ofrecen transiciones válidas y el evento queda auditado.»)

### 4.4 Pedido de información y nota interna
- **Pedido de información:** `POST /operaciones/commercial/requests/{id}/information` con `message` (obligatorio, máx. 2000). Mueve la solicitud a `additional_information_required`; el cliente visualiza el requerimiento y puede responder desde `/portal-clientes/{locale}/servicios/requests/{id}`.
- **Nota interna:** `POST /operaciones/commercial/requests/{id}/note` con `note` (obligatorio, máx. 2000). No se muestra al cliente.

(**Captura OPS-08**: bloques «Solicitar información» y «Nota interna» en `/operaciones/commercial/requests/{id}`; mostrar ambos formularios y la tabla de eventos con columna «Visibilidad»; pie sugerido: *«Pedido de información al cliente y nota interna; la visibilidad de cada evento queda registrada.»)

---

## 5. Aprobación y gate `INVOICE_NINJA_WRITE_ENABLED`

Al enviar `status=approved`, además de registrar la aprobación local, `CommercialOperationsController::ensureInvoiceNinjaClient()` llama a `CommercialLinkService::ensureClientForOrganization()`.

**Regla fundamental (fail-closed):** `INVOICE_NINJA_WRITE_ENABLED` vale **`false` por defecto**. Con el gate apagado, `InvoiceNinjaClientProvisioner::ensureClient()` devuelve `disabled / write_disabled / skipped` **sin hacer ninguna llamada** (ni siquiera de búsqueda) y **no escribe en Invoice Ninja ni en la tabla de vínculos**. La aprobación local **no se revierte** y la UI muestra el éxito del cambio de estado; el alta externa puede reintentarse más tarde desde el panel comercial (o habilitando el gate de forma explícita).

Con el gate activo, los resultados posibles son:

| `action` | `status` / `reason` | Efecto |
|---|---|---|
| `already_linked` | vínculo activo existente | No se crea nada; reutiliza `client_id` |
| `linked` | `exact` / `exact_match` | Enlaza por coincidencia exacta (tax_id, legal_name o contact) |
| `created` | `client_created` | Crea cliente nuevo con `name` y `vat_number` opacos |
| `needs_review` | `needs_review` | No crea ni vincula; queda registrado para resolución humana |
| `skipped` | `disabled` / `write_disabled` | Gate apagado; no se llama a Invoice Ninja |
| `error` | `legal_name_required`, `invalid_client_reference`, `transport_error`, etc. | No se escribe; queda auditado, la aprobación local sigue vigente |

No se transmiten precios, facturas, pagos ni datos de facturación: solo identificadores fiscales y razón social.

> **Checklist antes y después de aprobar (con/ sin gate)**
> 1. **(Antes)** Confirmar si `INVOICE_NINJA_WRITE_ENABLED` está activo en el entorno y si la organización ya tiene vínculo activo. (**Captura OPS-09**: detalle con estado previo y ficha de vínculo; pie sugerido: *«Estado antes de aprobar y vínculo comercial vigente, si existe.»)
> 2. Aprobar desde el selector de estados y registrar `reason` / `resolution_note`.
> 3. **(Después)** Verificar el evento `approved` en el historial y, si el gate está activo, revisar el `client_id` vinculado o el conflicto `needs_review`. Si el gate está apagado, **no** esperar un cliente nuevo en Invoice Ninja: coordinar el alta/conciliación manual con Cobranza (ver `manual-cobranza-invoice-ninja.md`). (**Captura OPS-10**: mismo detalle tras aprobar, con badge `approved`, evento en historial y cliente vinculado o aviso de gate desactivado; pie sugerido: *«Aprobación registrada; con INVOICE_NINJA_WRITE_ENABLED=false el alta externa queda pendiente y la aprobación local no se revierte.»)

---

## 6. Solicitudes públicas y demos API (sin bandeja web)

**Corrección importante:** no existe la ruta `/operaciones/solicitudes` en `portal/Router.php`. Las solicitudes públicas de `/solicitud` (incluidas las que emiten clave demo `org_demo_*`) se registran en `os_customer.public_service_request` / `public_service_request_item` y en `public.api_trial_clients`, y **no se muestran en la bandeja comercial de `/operaciones`**.

Para el seguimiento interno:
- Si las notificaciones de WhatsApp están habilitadas, el operador recibe `Nueva solicitud de servicios (<referencia>) [DEMO 10D EMITIDA]` (el sufijo solo aparece cuando se emitió una demo).
- La consulta de estos registros se hace con **SELECT** sobre `os_customer.public_service_request` (o con el correo recibido), nunca con escritura manual desde `/operaciones`.

(**Captura OPS-11**: mensaje de WhatsApp operativo `[DEMO 10D EMITIDA]` o resultado de un `SELECT` de solo lectura sobre `os_customer.public_service_request` en entorno de prueba; mostrar referencia, email, fecha y ítems; pie sugerido: *«Seguimiento de solicitudes públicas y demos: no hay bandeja web en /operaciones; se consultan por notificación o SELECT.» *(tapar email real)*)

---

## 7. Problemas frecuentes

| Síntoma | Causa probable | Acción |
|---|---|---|
| «No se ofrece el estado deseado» | Transición no permitida por `ServiceRequestLifecycle` | Revisar la tabla de §3.1; pasar por `under_review` o `additional_information_required` |
| Aprobé pero no aparece cliente en Invoice Ninja | `INVOICE_NINJA_WRITE_ENABLED=false` (default) o gate sin token configurado | Comportamiento esperado: la aprobación local está vigente; coordinar alta/vínculo desde §2 o con Cobranza |
| Aparece «coincidencia ambigua» | Varios candidatos por CUIT/razón social | Resolver en §2.2; no forzar alta duplicada |
| No veo la solicitud del cliente | Es una solicitud pública (`public_service_request`), no comercial | Buscar por notificación/SELECT (§6) |
| Error de CSRF al enviar formulario | Sesión expirada o formulario abierto hace mucho tiempo | Recargar `/operaciones/commercial/requests/{id}` y reenviar |
