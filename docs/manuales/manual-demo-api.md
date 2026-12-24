# Manual de demo API — solicitud única, correo de acceso y límites

**Fecha:** 2026-12-23  
**Audiencia:** solicitantes externos de la demo y operadores que validan el flujo.  
**URL:** `/{locale}/solicitud` (p. ej. `/es-AR/solicitud`, según `I18n::localizedPath`; visible solo si `SERVICE_REQUEST_LINK_ENABLED` está activo).  
**Evidencia:** `portal/Controllers/ServiceRequestController.php`, `portal/Services/ServiceRequestService.php`, `portal/Services/TrialApiProvisioner.php`, `api/http/ApiKeyAuthenticator.php`, `api/index.php`, `portal/Views/service-request.php`, `portal/translations/messages.es-AR.yaml`, `portal/SmtpMailer.php`, `README-ENV.md`.

> **Cómo usar este manual:** cada captura se indica **entre paréntesis** en el paso correspondiente (**Captura DEMO-NN**): pantalla/correo/respuesta, qué debe verse y pie sugerido. **Nunca** capturar la clave demo real: reemplazarla por `org_demo_XXXX...` y tapar el email del solicitante.

## 1. Qué hace (y qué no hace) una solicitud demo

Al seleccionar el producto **`API-DEMO-10D`** en `/solicitud` y enviar el formulario:

1. Se emite **en el acto** una clave `org_demo_<40 hex>` y se inserta en `public.api_trial_clients` (con `key_prefix`, `key_hash` = SHA-256 con `API_KEY_PEPPER`, `rate_limit_per_second`, `daily_limit`, `started_at`, `expires_at`, `is_active=TRUE`).
2. Se registra la solicitud en `os_customer.public_service_request` con referencia `SR-...`.
3. Se envía **únicamente un correo de acceso API Demo** en español (`Content-Language: es-AR`), con la clave, la referencia, el vencimiento UTC y los límites.
4. **No** se envían el aviso interno ni la confirmación genérica de «revisión humana». La pantalla de éxito dice «Acceso API Demo activado» / «Te enviamos un único correo con tu clave de acceso de prueba por 10 días y los límites de la versión Demo».
5. Si las notificaciones de WhatsApp están activas, el operador recibe el aviso con el sufijo `[DEMO 10D EMITIDA]`.
6. **Una sola demo por correo electrónico** (normalizado a minúsculas, condición única en `api_trial_clients`). Un reintento con el mismo email se rechaza con `trial_already_requested` **sin emitir clave ni registrar solicitud** (la clave se emite antes del insert de la solicitud para no dejar solicitudes huérfanas).

Requisitos de habilitación: `API_TRIAL_ENABLED=true` y `API_TRIAL_PRODUCT_KEY=API-DEMO-10D` (default).

---

## 2. Paso a paso para el solicitante

### 2.1 Completar el formulario
1. Abrir `/solicitud` y seleccionar **API Demo (10 días)** (`API-DEMO-10D`).
2. Completar Organización, Nombre y apellido, Correo institucional, País, identificador fiscal (opcional), comentarios y aceptación de condiciones.
3. Enviar con «Enviar solicitud».

(**Captura DEMO-01**: `/es-AR/solicitud`; mostrar catálogo con `API-DEMO-10D` seleccionado, resumen de selección y formulario de datos; pie sugerido: *«Solicitud pública de demo API: 10 días, una clave por correo electrónico, sin cuenta ni revisión humana.» *(tapar datos reales)*)

### 2.2 Confirmación en pantalla
Tras el envío se muestra `success_demo_title` + `success_demo_text` y el número de referencia `SR-...`. La clave **no** se muestra en pantalla: llega por correo.

(**Captura DEMO-02**: pantalla de resultado tras enviar la demo; mostrar «Acceso API Demo activado», el texto «Te enviamos un único correo...» y la referencia; pie sugerido: *«La demo emite la clave en el acto; la UI no menciona revisión humana ni envía una segunda confirmación genérica.»)

### 2.3 Correo único de acceso
El correo (asunto `Origen Salud - Acceso API Demo (10 días) [SR-...]`, `Content-Language: es-AR`) contiene:
- Referencia `SR-...`.
- `API Key Demo: org_demo_...`.
- `Vence (UTC): YYYY-MM-DDTHH:MM:SSZ`.
- URL de ejemplo: `https://api.origen.ar/v1/search?q=diabetes&limit=10`.
- Encabezado: `X-API-Key: org_demo_...`.
- Límites: vigencia 10 días, 1 consulta/segundo, 100 consultas/día, máx. 10 resultados por consulta y offset máx. 20.

(**Captura DEMO-03**: correo recibido en el cliente de email; mostrar asunto, referencia, clave enmascarada `org_demo_XXXX...`, vencimiento UTC y bloque de límites; pie sugerido: *«Se envía únicamente el correo de acceso demo, en español, con clave, vencimiento y límites.» *(tapar clave y email reales)*)

### 2.4 Rechazo por email ya usado
Si el correo ya tiene una demo registrada en `public.api_trial_clients`, `ServiceRequestService::submit()` devuelve `trial_already_requested` y la pantalla muestra: «Ya existe una clave de prueba registrada para este correo electrónico.»

No se genera nueva clave ni nueva solicitud. Para un nuevo acceso, el solicitante debe gestionar una credencial comercial con Origen Salud (no reenviar el formulario con el mismo correo).

(**Captura DEMO-04**: pantalla de error tras reenviar con un email que ya tuvo demo; mostrar «No pudimos enviar la solicitud» y «Ya existe una clave de prueba registrada para este correo electrónico.»; pie sugerido: *«Una demo por correo: el rechazo trial_already_requested no crea clave ni solicitud.»)

---

## 3. Uso de la clave y errores esperados

Enviar la clave en el encabezado `X-API-Key` a los endpoints `/v1/*`:

```bash
curl -H "X-API-Key: org_demo_XXXX..." "https://api.origen.ar/v1/search?q=diabetes&limit=10"
```

| Situación | Respuesta | `error_code` |
|---|---|---|
| Clave vigente y dentro de límites | `200` | — |
| Clave vencida (`expires_at` superado) o inactiva | `403` | `trial_expired` |
| Más de 1 consulta/segundo | `429` | `rate_limit_exceeded` |
| Más de 100 consultas en 24 h (ventana diaria) | `429` | `rate_limit_exceeded` (`trial: true`) |
| `limit` o `count` > 10 | `403` | `trial_limit_exceeded` |
| `offset` > 20 | `403` | `trial_pagination_limit` |
| Clave inexistente o revocada | `401` | mensaje genérico (no filtra existencia) |

Si `limit` o `count` no se envían, la API de prueba los fija automáticamente a 10. La clave se valida en cada solicitud contra `public.api_trial_clients` (hash con `API_KEY_PEPPER`); la autenticación usa el subject negativo `-100000 - id` para aplicar los límites de demo sin mezclarlos con clientes `api_clients`.

(**Captura DEMO-05**: salida de `curl`/Postman con `X-API-Key` enmascarada: una respuesta `200` y los errores `403 trial_expired`, `429 rate_limit_exceeded` y `403 trial_limit_exceeded`; pie sugerido: *«Validación de la clave demo: vigencia de 10 días, 1 req/s, 100 consultas/día y tope de resultados/paginación.» *(tapar clave real)*)

---

## 4. Verificación para operadores (solo lectura)

- Confirmar en el correo del solicitante que llegó **un solo** mensaje: el de acceso API Demo (sin aviso interno ni confirmación genérica).
- El aviso de WhatsApp interno, si está habilitado, incluye `[DEMO 10D EMITIDA]`.
- La solicitud queda en `os_customer.public_service_request` y la clave en `public.api_trial_clients` (`expires_at`, `rate_limit_per_second`, `daily_limit`, `is_active`). **Consultar con `SELECT`; no ejecutar SQL en producción.** La desactivación o un retest con el mismo email requiere instrucción explícita del responsable de la base.

## 5. Problemas frecuentes

| Síntoma | Causa probable | Acción |
|---|---|---|
| «Ya existe una clave de prueba registrada para este correo» | El email normalizado ya emitió demo | Usar el correo original o solicitar acceso comercial; no reenviar con el mismo email |
| `403 trial_expired` | Pasaron 10 días desde `started_at` o la clave fue desactivada | Solicitar acceso comercial (la demo no se reemite al mismo email) |
| `429 rate_limit_exceeded` | Superó 1 req/s o 100 consultas/día | Esperar 1 segundo o hasta la renovación de la ventana diaria |
| `403 trial_limit_exceeded` / `trial_pagination_limit` | `limit`/`count` > 10 u `offset` > 20 | Ajustar parámetros a los topes demo |
| No llegó el correo | Fallo SMTP (queda en `error_log` con la referencia) o filtro de spam | Revisar log `demo trial mail failed: reference=...`; el registro de `api_trial_clients` ya existe, por lo que **no** se puede reemitir con otro envío del formulario |
