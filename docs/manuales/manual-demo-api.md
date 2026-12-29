# Manual de demo API — solicitud única, correo de acceso y límites

**Fecha:** 2026-12-28  
**Audiencia:** solicitantes externos de la demo y operadores que validan el flujo.  
**Sitio de entrada:** `https://med.origen.ar` → en la barra principal de navegación, ítem **Servicios** (abre el formulario de Solicitud de Servicios; visible solo si el enlace público de solicitudes está habilitado).  
**Evidencia:** `portal/Controllers/ServiceRequestController.php`, `portal/Services/ServiceRequestService.php`, `portal/Services/TrialApiProvisioner.php`, `api/http/ApiKeyAuthenticator.php`, `api/index.php`, `portal/Views/service-request.php`, `portal/Views/partials/nav-links.php`, `portal/translations/messages.es-AR.yaml`, `portal/SmtpMailer.php`, `README-ENV.md`.

> **Cómo usar este manual:** cada captura se indica **entre paréntesis** en el paso correspondiente (**Captura DEMO-NN**): pantalla/correo/respuesta, qué debe verse y pie sugerido. **Nunca** capturar la clave demo real: reemplazarla por `org_demo_XXXX...` y tapar el email del solicitante.

## 1. Qué hace (y qué no hace) una solicitud demo

Desde el inicio de `https://med.origen.ar`, tocar **Servicios** en la barra superior y agregar el producto **`API-DEMO-10D`** (10 días) desde el formulario **Solicitud de Servicios**:

1. Se emite **en el acto** una clave `org_demo_...` que queda registrada en la base de la API con su vencimiento y límites (`rate_limit_per_second`, `daily_limit`, `expires_at`, `is_active`).
2. Se registra la solicitud con una referencia `SR-...` en el registro de solicitudes públicas.
3. Se envía **únicamente un correo de acceso API Demo** en español, con la clave, la referencia, el vencimiento UTC y los límites.
4. **No** se envían el aviso interno ni la confirmación genérica de «revisión humana». La pantalla de éxito dice **«Acceso API Demo activado»**.
5. Si las notificaciones de WhatsApp están activas, el operador recibe el aviso con el sufijo `[DEMO 10D EMITIDA]`.
6. **Una sola demo por correo electrónico.** Un reintento con el mismo email se rechaza sin emitir clave ni registrar una nueva solicitud.

Requisitos de habilitación: `API_TRIAL_ENABLED=true` y `API_TRIAL_PRODUCT_KEY=API-DEMO-10D` (valor por defecto).

---

## 2. Paso a paso para el solicitante

### 2.1 Llegar al formulario y completarlo
1. Abrir el navegador en el inicio de `https://med.origen.ar`.
2. En la barra de navegación superior, tocar **Servicios** (o el botón/enlace de solicitud de acceso que aparezca en la página de inicio): se abre la página **Solicitud de Servicios**.
3. En el bloque **Servicios disponibles** buscar la tarjeta cuyo título es **`API-DEMO-10D`**, dejar la **Cantidad** en `1` y pulsar el botón **Agregar** de esa tarjeta. El producto queda incluido en **Tu selección de servicios**.
4. En el bloque **Datos de tu organización** completar **Organización** *, **Nombre y apellido** *, **Correo institucional** *, **País** (opcional), **Identificador fiscal (opcional)** y **Comentarios** (opcional), y marcar la casilla «Acepto que Origen Salud me contacte para evaluar esta solicitud.».
5. Presionar el botón **Enviar solicitud**.

(**Captura DEMO-01**: formulario **Solicitud de Servicios** abierto desde `https://med.origen.ar` tocando **Servicios**, con la tarjeta `API-DEMO-10D` y su botón **Agregar** junto al bloque **Tu selección de servicios**; pie sugerido: *«Solicitud pública de demo API: 10 días, una clave por correo electrónico, sin cuenta ni revisión humana.»*; ocultar datos reales)

### 2.2 Confirmación en pantalla
Tras presionar **Enviar solicitud**, la misma página muestra el aviso **«Acceso API Demo activado»**, el texto «Te enviamos un único correo con tu clave de acceso de prueba por 10 días...» y el número de referencia `SR-...`. La clave **no** se muestra en pantalla: llega por correo.

(**Captura DEMO-02**: mensaje de confirmación en pantalla tras enviar la demo; mostrar «Acceso API Demo activado», el texto del correo único y la referencia; pie sugerido: *«La demo emite la clave en el acto y avisa en pantalla que la clave llega por correo.»*)

### 2.3 Correo único de acceso
En la casilla de correo indicada llega un mensaje con asunto `Origen Salud - Acceso API Demo (10 días) [SR-...]` que contiene:
- Referencia `SR-...`.
- `API Key Demo: org_demo_...`.
- Vencimiento en UTC.
- URL de ejemplo: `https://api.origen.ar/v1/search?q=diabetes&limit=10`.
- Encabezado para usarla: `X-API-Key: org_demo_...`.
- Límites: vigencia 10 días, 1 consulta/segundo, 100 consultas/día, máximo 10 resultados por consulta y offset máximo 20.

(**Captura DEMO-03**: correo recibido en el cliente de email; mostrar asunto, referencia, clave enmascarada `org_demo_XXXX...`, vencimiento UTC y bloque de límites; pie sugerido: *«Se envía únicamente el correo de acceso demo, en español, con clave, vencimiento y límites.»*; ocultar clave y email reales)

### 2.4 Rechazo por email ya usado
Si se vuelve a enviar el formulario con el mismo correo electrónico (que ya tiene una demo registrada), la pantalla muestra **«No pudimos enviar la solicitud»** y **«Ya existe una clave de prueba registrada para este correo electrónico.»**

No se genera nueva clave ni nueva solicitud. Para un acceso comercial, el interesante debe contactar a Origen Salud (no reenviar el formulario con el mismo correo).

(**Captura DEMO-04**: mensaje de error en el formulario tras reenviar con un email que ya tuvo demo; mostrar «No pudimos enviar la solicitud» y el aviso de clave de prueba ya registrada; pie sugerido: *«Una demo por correo: el segundo intento no crea clave ni solicitud nueva.»*)

---

## 3. Uso de la clave y errores esperados

Las llamadas se hacen directamente a la API (`https://api.origen.ar`), no desde el sitio web: se envía la clave en el encabezado `X-API-Key`.

```bash
curl -H "X-API-Key: org_demo_XXXX..." "https://api.origen.ar/v1/search?q=diabetes&limit=10"
```

| Situación | Respuesta HTTP | Código de error |
|---|---|---|
| Clave vigente y dentro de límites | `200` | — |
| Clave vencida o inactiva | `403` | `trial_expired` |
| Más de 1 consulta/segundo | `429` | `rate_limit_exceeded` |
| Más de 100 consultas en 24 h | `429` | `rate_limit_exceeded` (marca de trial) |
| `limit` o `count` mayor a 10 | `403` | `trial_limit_exceeded` |
| `offset` mayor a 20 | `403` | `trial_pagination_limit` |
| Clave inexistente o revocada | `401` | mensaje genérico (no filtra existencia) |

Si no se envían `limit` o `count`, la API de prueba los fija automáticamente en 10. La clave se valida en cada solicitud contra el registro de demos.

(**Captura DEMO-05**: una sola corrida de `curl` o Postman contra `https://api.origen.ar/v1/search?q=diabetes&limit=10` con el encabezado `X-API-Key` enmascarado y la respuesta `200` con resultados; pie sugerido: *«Consulta válida con la clave demo vigente: los errores de vencimiento, velocidad, resultados y paginación se explican en la tabla anterior.»*; ocultar siempre la clave real)

---

## 4. Verificación para operadores (solo lectura)

- Confirmar en la casilla del solicitante que llegó **un solo** mensaje: el de acceso API Demo (sin aviso interno ni confirmación genérica).
- El aviso de WhatsApp interno, si está habilitado, incluye `[DEMO 10D EMITIDA]`.
- La solicitud pública y la clave demo quedan en la base de datos; **consultar solo con `SELECT` y sin ejecutar SQL en producción**. Desactivar una demo o reemitir para el mismo email requiere instrucción explícita del responsable de la base.

## 5. Problemas frecuentes

| Síntoma | Causa probable | Acción |
|---|---|---|
| «Ya existe una clave de prueba registrada para este correo» | El email ya emitió demo | Usar el correo original o solicitar acceso comercial; no reenviar con el mismo email |
| `403 trial_expired` | Pasaron 10 días desde la emisión o la clave fue desactivada | Solicitar acceso comercial (la demo no se reemite al mismo email) |
| `429 rate_limit_exceeded` | Superó 1 consulta/segundo o 100 consultas/día | Esperar 1 segundo o la renovación de la ventana diaria |
| `403 trial_limit_exceeded` / `trial_pagination_limit` | Límite de resultados mayor a 10 u offset mayor a 20 | Ajustar parámetros a los topes demo |
| No llegó el correo | Fallo de correo saliente o filtro de spam | Revisar el log de error del servidor por la referencia; el registro de la demo ya existe, por lo que **no** se puede reemitir reenviando el formulario |
