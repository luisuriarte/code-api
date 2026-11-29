# Auditoría técnica y arquitectónica — Invoice Ninja v5 como backend comercial de Origen Salud

**Fecha:** 2026-11-29  
**Tipo:** auditoría de solo lectura. **No implementa cambios.**  
**Rama observada:** `feat/relaciones-transversales` · **HEAD:** `4cbc355806dfc82578dcd62d047eac2ce6a1faa2` · árbol limpio al inicio de la auditoría.  
**Convención:** `[H]` verificado en repositorio/documentación consultada · `[I]` inferencia · `[P]` propuesta.  
**Clasificación usada:** **Implementada y funcional** / **Implementada parcialmente** / **Preparada pero no implementada** / **No implementada** / **No verificable**.

> **Advertencia de alcance:** «Implementada y funcional» significa que la implementación está completa en código/esquema versionado y sus verificadores estáticos la cubren. No implica que se haya ejecutado contra producción. Todo lo dependiente de la instalación remota, credenciales, datos reales o comportamiento HTTP real se marca **No verificable**.

---

## Resumen ejecutivo

`[H]` La integración efectiva con Invoice Ninja se reduce hoy a **dos operaciones de solo lectura** desde el sitio público: `GET /api/v1/products` y, solo si se activa explícitamente el opt-in, `GET /api/v1/clients`. Existe un segundo transporte HTTP en `portal-clientes`, pero **no tiene llamadores en runtime**: queda en modo `mock`.

`[H]` No hay endpoints locales para `quotes`, `invoices`, `payments`, `subscriptions` ni `contacts`. No hay receptor de webhooks. No hay creación, actualización ni borrado de clientes, productos, presupuestos, facturas ni pagos en Invoice Ninja. La emisión de una factura no se usa como pago confirmado; la activación técnica sigue siendo una decisión manual de un operador con pago verificado.

`[H]` El modelo cumple en gran medida la separación de responsabilidades: Invoice Ninja conserva productos, precios, clientes y facturación; Origen Salud conserva identidad técnica, organizaciones, servicios, entitlements, API keys, consumo/auditoría y vínculos opacos. El esquema prohíbe explícitamente columnas de precio, importe, factura, pago, razón social, correo o CUIT en las tablas técnicas de servicios/contratos.

`[H]` Las brechas críticas no son de escritura indebida, sino de **ciclo de vida incompleto**: falta cerrar revisión/aprobación de solicitudes, consultar estado público, cablear el matching de clientes, resolver conflictos de correspondencia, unir solicitud→contrato de forma trazable y definir la política de facturación/webhooks. También hay una decisión arquitectónica pendiente: el portal de clientes ofrece hoy un **enlace externo al Client Portal de Invoice Ninja**, lo que contradice la regla «el navegador nunca debe comunicarse directamente con Invoice Ninja» si se interpreta estrictamente.

`[H]` No se accedió a secretos ni se ejecutaron llamadas autenticadas, migraciones, escrituras, `psql`, navegador ni despliegues. Versión real, permisos del token, filtros soportados, webhooks y datos en producción: **No verificable**.

---

## A. Objetivo, alcance y método

`[H]` **Objetivo:** auditar la integración de Invoice Ninja v5 como backend comercial de Origen Salud, verificando código real y esquema versionado, sin asumir funcionalidad por la mera existencia de variables de configuración o clases.

`[H]` **Método aplicado:** lectura estática de PHP, SQL, YAML, documentación, `.env.example`, `tests/run.php` y OpenAPI oficial. Se consultó la API Reference publicada y el contrato OpenAPI del repositorio oficial `invoiceninja/invoiceninja`, rama `v5-stable`.

`[H]` **Fuente documental oficial:** `https://docs.invoiceninja.com/` → API Reference. La URL proporcionada originalmente, `https://invoiceninja.github.io/docs/api/`, devolvió **404**. El contrato estructurado usable se localizó en `openapi/api-docs.yaml` de `v5-stable`.

`[H]` **No se hizo:** instalar dependencias, ejecutar migraciones, conectar a PostgreSQL, crear clientes/productos/facturas/cotizaciones/pagos/API keys, modificar `.env`, tocar configuración de producción, publicar ni commitear.

`[H]` **Estado de los flags declarados en documentación:** `docs/audit/estado-actual.md:96` y `docs/portal-clientes/informe-ejecucion-etapa-13.md` afirman token real de solo lectura, `INVOICE_NINJA_ALLOW_TEST_CALLS=false`, `INVOICE_NINJA_ALLOW_LIVE_CALLS=true`. **No verificable** desde el repositorio; no se leyó el `.env` real ni se interrogó el entorno en ejecución.

---

## B. Arquitectura objetivo y responsabilidades

| Dominio | Fuente única de verdad | Responsabilidad | Estado |
|---|---|---|---|
| Clientes, CUIT, contactos | Invoice Ninja | Identidad comercial del cliente | Parcial: solo búsqueda; sin creación ni sincronización |
| Productos, planes, precios, moneda, impuestos | Invoice Ninja | Catálogo comercial y condiciones de precios | Parcial: `GET /products`; atributos opcionales solo si la API los devuelve |
| Cotizaciones, facturas, pagos, suscripciones | Invoice Ninja | Historia comercial y financiera | **No implementada** localmente |
| Usuarios, organizaciones técnicas, memberships | Origen Salud | Identidad técnica y gobernanza | Implementada y funcional |
| Servicios técnicos, permisos, API keys, límites, consumo, auditoría técnica | Origen Salud | Autorización y operación técnica | Parcial: consumo real no implementado; scopes/expiración pendientes |
| Vínculo organización↔cliente Invoice Ninja | Origen Salud solo guarda identificador opaco | Correspondencia técnica, nunca copia comercial | Parcial: esquema listo, flujo no cableado |

### Invariantes a preservar

1. `[H]` El navegador **no construye ni firma llamadas** a la API de Invoice Ninja; el token vive solo en el backend.
2. `[H]` Factura emitida ≠ pago confirmado. El pago es un hecho comercial separado; la habilitación técnica requiere decisión humana.
3. `[H]` Los webhooks, si algún día se implementan, son **notificaciones**, no prueba suficiente para conceder acceso.
4. `[H]` No se duplican clientes, productos, precios, monedas, impuestos, facturas ni pagos en PostgreSQL.
5. `[H]` No se activa sincronización automática sin reglas de correspondencia y resolución de conflictos.
6. `[H]` Mercado inicial Argentina, ARS y precios manuales en Invoice Ninja; IVA configurable allí; sin conversiones paralelas ni cálculo fiscal propio en Origen Salud.

### Diagrama de flujo actual y objetivo

```mermaid
flowchart LR
    V[Visitante / Cliente] -->|HTTPS| P[Origen Salud<br/>portal público / portal-clientes]
    O[Operador técnico] -->|HTTPS| P
    P --> B[Backend Origen Salud<br/>cURL + token solo en servidor]
    B -->|GET /products · GET /clients| IN[Invoice Ninja v5<br/>fuente comercial]
    B --> DB[(PostgreSQL Origen Salud<br/>identidad · servicios · vínculos · auditoría)]
    IN -.->|Futuro opcional: webhook firmado<br/>nunca autoriza acceso por sí solo| B
    P -.->|Enlace externo actual<br/>decisión pendiente| IN
```

`[H]` El diagrama distingue el flujo API (backend→Invoice Ninja) del enlace externo al Client Portal, que hoy sí lleva al navegador a Invoice Ninja y debe ser objeto de decisión formal.

---

## C. Contrato oficial de Invoice Ninja v5 observado

`[H]` La OpenAPI de `v5-stable` declara, entre otros, los recursos `/api/v1/clients`, `/api/v1/products`, `/api/v1/quotes`, `/api/v1/invoices`, `/api/v1/payments`, `/api/v1/subscriptions` y `/api/v1/webhooks`, con operaciones `GET`/`POST`/`PUT`/`DELETE` según el recurso.

`[H]` `openapi/components/parameters.yaml` define `X-API-TOKEN` como cabecera requerida: *«The API token to be used for authentication»*. También define `X-Requested-With: XMLHttpRequest` como cabecera requerida en los ejemplos. `per_page` y `page` existen como parámetros de paginación.

`[H]` Los clientes cURL locales envían `X-Api-Token` —equivalente por case-insensitivity HTTP— pero **no envían `X-Requested-With`**. Que la instalación remota acepte esa combinación es **No verificable**.

`[H]` En `app/Filters/ClientFilters.php` de `v5-stable` aparecen métodos de filtro `name`, `email`, `client_id`, `id_number`, `number`, `vat_number`, `classification`, `country_id`, `filter` y otros. **No aparecen** `tax_id` ni `legal_name`. Por tanto, no puede afirmarse que los filtros usados localmente tengan efecto en esa versión. La compatibilidad de la versión instalada es **No verificable**.

`[H]` La existencia de endpoints oficiales **no implica** que estén implementados en Origen Salud. La matriz de la sección L separa «API oficial disponible» de «integración local implementada».

---

## D. Configuración y superficie declarada

### D.1 Variables `INVOICE_NINJA_*` del portal público

| Variable | Evidencia | Uso real | Clasificación |
|---|---|---|---|
| `INVOICE_NINJA_BASE_URL` | `.env.example:79`; `portal/Config.php:94-97` | Concatenada en `InvoiceNinjaCatalogService.php:179`; default forzado `https://gestion.uriarte.ar` | **Implementada y funcional** en código; valor real **No verificable** |
| `INVOICE_NINJA_API_PREFIX` | `.env.example:80`; `portal/Config.php:99-102,106` | Default `/api/v1`; se recorta `/` final | **Implementada y funcional**; prefijo real **No verificable** |
| `INVOICE_NINJA_API_TOKEN` | `.env.example:81` vacío; `portal/Config.php:107` | Solo cabecera HTTP en `InvoiceNinjaCatalogService.php:195` | **Implementada y funcional**; token/permisos **No verificable** |
| `INVOICE_NINJA_ALLOW_TEST_CALLS` | `.env.example:82`; `portal/Config.php:108,129-142` | Compuerta fail-closed | **Implementada y funcional** en código |
| `INVOICE_NINJA_ALLOW_LIVE_CALLS` | `.env.example:83`; `portal/Config.php:109,145-152` | Compuerta fail-closed; `invoiceNinjaLiveEnabled()` no tiene llamadores en runtime | **Implementada parcialmente** |
| `INVOICE_NINJA_CLIENT_MATCHING` | `.env.example:87-89`; `portal/Config.php:115,123-126` | Si es `false`, devuelve `not_checked` sin consultar `/clients` | **Implementada y funcional** en el flujo público; no gobierna `portal-clientes` |
| `INVOICE_NINJA_TIMEOUT` / `RETRIES` / `CATALOG_LIMIT` | `.env.example:84-86`; `portal/Config.php:110-112` | Acotados a 1-30 s, 0-2 reintentos y 1-100 productos | **Implementada y funcional** |

`[H]` Fail-closed real: token vacío deshabilita; ambos flags activos deshabilitan; al menos uno debe estar activo (`portal/Config.php:129-142`). `mode()` devuelve literalmente `http-test` aun con live activo (`InvoiceNinjaCatalogService.php:38-41`), por lo que test/live no son semánticamente distintos: solo cambian la compuerta.

### D.2 Variables `PORTAL_CUSTOMER_IN_*` del portal de clientes

`[H]` `portal-clientes/Config.php:130-172` lee `PORTAL_CUSTOMER_IN_MODE`, `BASE_URL`, `API_PREFIX`, `TOKEN`, `ALLOW_TEST_CALLS`, `TIMEOUT` y `RETRIES`. **No están documentadas en `.env.example`**; aparecen en `portal-clientes/README.md:62-68` y ya fueron registradas como defecto en `docs/audit/problemas-detectados.md:562-569`.

`[H]` Modo por defecto `mock`; triple condición para HTTP: `mode=http`, `allow_test_calls=true` y token no vacío. **Clasificación:** **Preparada pero no implementada** en runtime.

`[H]` `PORTAL_CUSTOMER_BILLING_URL` (`.env.example:185-190`; `portal-clientes/Config.php:192-205`) es una URL HTTPS configurable, vacía por defecto. **Clasificación:** **Implementada parcialmente**.

### D.3 Regla crítica de no confusión de contratos

`[H]` La API propia de Origen Salud usa `X-API-Key` o `Authorization: Bearer`; por comportamiento del proxy, `X-API-Key` es el mecanismo confiable documentado. `X-Api-Token` pertenece al contrato externo de Invoice Ninja y solo debe aparecer en código de servidor. El defecto histórico quedó registrado como API-01 y marcado como corregido en `docs/audit/informe-final.md:61`, pero debe mantenerse como regla de revisión.

---

## E. Cliente HTTP, endpoints y manejo de transporte

### E.1 Implementaciones existentes

| Vía | Archivo | Estado |
|---|---|---|
| Portal público | `portal/Services/HttpClient.php` + `portal/Services/InvoiceNinjaCatalogService.php` | **Implementada y funcional** |
| Portal de clientes | `portal-clientes/Services/InvoiceNinja/HttpInvoiceNinjaTransport.php` + `InvoiceNinjaService.php` | **Preparada pero no implementada** en runtime |

`[H]` Cableado público: `portal/Router.php:165-199` → `ServiceRequestController.php` → `InvoiceNinjaCatalogService.php` → `HttpClient::request('GET', …)`. Cableado del portal de clientes: no hay controlador, ruta ni comando que instancie `InvoiceNinjaService`; solo aparece en definiciones internas y `tests/run.php:3672`.

`[H]` Ambos transports usan cURL directo, HTTPS obligatorio, verificación TLS, sin redirects, timeouts acotados y reintentos solo en `429/500/502/503/504`. El transporte de `portal-clientes` usa backoff `usleep(100000 * ($attempt + 1))`; el catálogo público no tiene backoff. Ninguno procesa `Retry-After`.

### E.2 Endpoints construidos localmente

| Endpoint local | Método | Uso | Clasificación |
|---|---|---|---|
| `{BASE}{PREFIX}/products?per_page=N` | `GET` | Catálogo público de la Solicitud de Servicios | **Implementada y funcional** |
| `{BASE}{PREFIX}/clients?tax_id=…&legal_name=…&email=…` | `GET` | Solicitud pública; desactivado por defecto | **Implementada parcialmente** |
| `{BASE}{PREFIX}/clients` vía `InvoiceNinjaService` | `GET` | Matching del portal de clientes, sin llamadores | **Preparada pero no implementada** |
| `/invoices`, `/quotes`, `/payments`, `/subscriptions`, `/contacts` | — | Sin coincidencias en PHP | **No implementada** |
| Receptores HTTP de webhook | — | Ninguna ruta `webhook` en los routers | **No implementada** |

`[H]` Todas las operaciones existentes son `GET`. `tests/run.php:4106-4113` verifica estáticamente solo `GET`, `X-Api-Token`, `/products` y `/clients`.

### E.3 Errores, logs y caché

`[H]` Los errores se devuelven como códigos simbólicos: `invalid_path`, `curl_unavailable`, `http_request_failed`, `http_error_status`, `unexpected_content_type`, `invalid_json`, `invalid_json_shape`, `retry_limit_reached`. `curl_error()` se captura pero se descarta. No se distingue 401/403 de 5xx en el mensaje al usuario.

`[H]` **No hay log de errores HTTP de Invoice Ninja** en catálogo ni transports. Los únicos `error_log()` del repositorio corresponden a SMTP, contacto, notificaciones y rate limiter propio. La auditoría local de vínculos existe en `InvoiceNinjaService.php`, pero esa clase no se ejecuta.

`[H]` Caché de catálogo: `CACHE_TTL = 300`, estática por proceso, sin persistencia, sin clave por configuración y sin invalidación explícita. **Clasificación:** **Implementada parcialmente**.

---

## F. Solicitud pública de servicios

`[H]` Flujo: `GET /{locale}/solicitud` y acciones `agregar`, `quitar`, `restar`, `enviar` (`portal/Router.php:165-199`). Si `PORTAL_SERVICE_REQUEST_LINK_ENABLED=false`, ruta y enlaces devuelven 404. No hay cuenta de usuario ni relación autenticada con organización.

| Capacidad | Clasificación | Evidencia |
|---|---|---|
| Formulario, CSRF, honeypot, rate limit, validación | **Implementada y funcional** | `ServiceRequestService.php:26-62`; `Csrf.php`; `RateLimiter.php` |
| Selección múltiple, 20 ítems / 20 unidades | **Implementada y funcional** | `ServiceRequestService.php:20-23,173-210` |
| Persistencia en base aislada con grants `SELECT, INSERT` | **Implementada y funcional** | `V10.001__public_service_requests.up.sql:29-73`; `V10.002` |
| Dedupe por CUIT o `organization|email`, ventana de 30 días | **Implementada y funcional** | `ServiceRequestService.php:21,99-117` |
| Correo interno y confirmación; estados `sent/partial/failed` | **Implementada y funcional** | `ServiceRequestService.php:249-340` |
| Matching con clientes Invoice Ninja | **Implementada parcialmente** | `InvoiceNinjaCatalogService.php:128-170`; opt-in desactivado |
| Revisión/aprobación pública | **Preparada pero no implementada** | Estados `approved/rejected/converted` en CHECK SQL, sin `UPDATE` en PHP |
| Consulta pública de estado por `reference` | **No implementada** | Solo se muestra referencia y confirmación |
| Conversión a contrato/habilitación | **No implementada** | Tablas públicas aisladas, sin FK a contrato |
| API REST de solicitudes | **No implementada** | Sin rutas `/v1` ni esquema OpenAPI |

`[H]` `status='received'` por defecto; `needs_review` si hay duplicado o si `ninja_client_status !== 'exact'`. Con matching desactivado, `ninja_client_status='not_checked'` y toda solicitud queda en revisión. Esto es deliberado y seguro.

`[H]` No se crean cuentas técnicas, clientes comerciales, presupuestos, facturas ni pagos. Los importes se calculan en servidor para vista/correo y **no se guardan** (`V10.001…verify.sql` verifica ausencia de columnas comerciales).

`[H]` **Brecha detectada:** si el catálogo devuelve currencies distintas, el código muestra `currency=null` pero sigue sumando los importes (`ServiceRequestService.php:263-307`; `portal/Views/service-request.php:24-44`). No hay conversión, pero el total queda sin moneda y puede mezclar ARS con otra divisa. Debe decidirse política: exigir una sola moneda ARS o rechazar/amostrar aviso.

`[H]` No existe persistencia de `notification_status` con reintento/cola; el informe final lo dejó como decisión comercial abierta (`docs/audit/informe-final.md:53`).

---

## G. Identidad, organizaciones, vínculo de clientes y activación técnica

### G.1 Identidad

`[H]` Existen dos sistemas independientes: `/admin` usa `os_admin.app_user` y cookie `origen_portal`; `/portal-clientes` usa `os_customer.app_user` y cookie `origen_customer_portal`. No hay SSO ni usuario compartido. Para la fuente única técnica esto es aceptable, pero impide suponer que un usuario admin es automáticamente usuario cliente.

`[H]` El vínculo comercial se guarda por **organización**, no por usuario: `os_customer.invoice_ninja_client_link.organization_id ↔ invoice_ninja_client_id`. No existe columna `os_organization_id` ni mapa entre `os_admin.organization` y `os_customer.organization`.

### G.2 Matching y revisión

`[H]` Reglas implementadas en `InvoiceNinjaService.php`:

- Si ya hay vínculo `active`, devuelve `linked` y no consulta nada.
- Busca por `tax_id`, `legal_name` y hasta 5 correos de contacto.
- Varios candidatos → `needs_review`; coincidencia solo por correo → `needs_review`; un candidato por otro criterio → `exact`.
- `exact` crea vínculo y auditoría `invoice_ninja.link_created`.
- Ambiguo crea revisión y auditoría `invoice_ninja.review_requested`, sin vínculo.
- `resolveReview()` cambia estado y audita, pero **no crea el vínculo**.

`[H]` Limitaciones del esquema y del flujo:

| Limitación | Clasificación | Evidencia |
|---|---|---|
| `organization_id` es `UNIQUE`; una organización no puede tener dos clientes Ninja | **Implementada y funcional** | `V6.001:26-27` |
| `invoice_ninja_client_id` **no es único**; varias organizaciones podrían apuntar al mismo cliente | **No implementada** la regla de prevención | `V6.001:28,61-62` |
| Normalización canónica y validación de CUIT | **No implementada** | El portal público quita no alfanuméricos; `portal-clientes` guarda texto tal cual |
| Controlador/ruta/UI que invoque `findMatches()` y `resolveReview()` | **No implementada** | Solo definiciones y pruebas estáticas |
| Conversión de revisión aprobada en vínculo activo | **Preparada pero no implementada** | `InvoiceNinjaService.php:280-307` |
| Creación/actualización idempotente de clientes en Invoice Ninja | **No implementada** | No existe código de escritura |

`[H]` No debe habilitarse sincronización automática: el único flujo seguro hoy es organización canónica → búsqueda de solo lectura → coincidencia exacta o revisión humana → escritura controlada del identificador, sin crear datos comerciales en Invoice Ninja.

### G.3 Servicios, contratos y activación

`[H]` `os_customer.service` es catálogo técnico sin precios; `service_item.external_item_ref` es opaco. `contract` solo permite `commercial_condition='payment_confirmed'` y exige verificación humana para estar `active`. `entitlement` solo puede estar `active` si hay contrato activo, verificado, vigente y con pago confirmado; el trigger lo garantiza en base (`V7.001:204-240`).

`[H]` `EntitlementService.php:15-21` declara explícitamente que ni factura, webhook ni pago automático disparan habilitación. La activación requiere superadmin (`os_customer.operator`) y decisión manual. **Clasificación:** **Implementada y funcional** en código/esquema; ejecución real **No verificable**.

`[H]` Brechas: no hay `UPDATE` PHP que cierre `service_request` a `approved/rejected/converted` aunque las columnas `reviewed_by/reviewed_at` existan; `entitlement.request_id` se acepta sin validar pertenencia/estado de la solicitud; la medición real de consumo no existe.

---

## H. Productos, precios, moneda, impuestos y catálogo

`[H]` `InvoiceNinjaCatalogService::priceDetail()` extrae **solo** lo que Invoice Ninja devuelve: `currency_code`/`currency`, `frequency`/`billing_frequency`/`interval`, `tax_name1` + `tax_rate1`, y `is_recurring`/`recurring`. Si el campo no viene, no se inventa valor. **Clasificación:** **Implementada parcialmente**.

`[H]` `price()` acepta numérico o string numérico positivo y redondea a 2 decimales. No persiste precio en PostgreSQL. `V7.001__services_entitlements.verify.sql:43-61` falla si aparecen columnas `price|amount|total|product|invoice_number|payment|email|legal_name|tax_id` en tablas técnicas.

`[H]` No hay motor fiscal propio: el IVA se muestra como texto `tax_name1 + tax_rate1%` cuando viene del producto; no se decide si es inclusivo/exclusivo ni se calcula sobre el total. La política de IVA configurable debe resolverse dentro de Invoice Ninja, no duplicarla.

`[H]` No hay conversión de monedas. Pero tampoco hay una restricción ARS: si Invoice Ninja devuelve otra moneda, se muestra; si hay varias, el total se suma sin moneda. Ver brecha G-03 en la matriz.

`[H]` Paginación: se envía `per_page` con tope 100; `catalogTruncated()` detecta `meta.pagination.total` o `meta.total_results` y la vista avisa. No se siguen páginas ni se envía `page`. `findClients()` cuenta solo la primera respuesta. **Clasificación:** **Implementada parcialmente**.

---

## I. Cotizaciones, facturas, pagos y suscripciones

`[H]` La API oficial expone los recursos, pero Origen Salud no los consume:

| Recurso | API oficial | Integración local | Clasificación |
|---|---|---|---|
| Quotes | `/api/v1/quotes`, `/create`, `/bulk`, acciones `mark_sent`, `approve`, `convert` | Sin código | **No implementada** |
| Invoices | `/api/v1/invoices`, `/create`, `/bulk` | Sin código | **No implementada** |
| Payments | `/api/v1/payments`, `/create`, `/refund`, `/bulk` | Sin código | **No implementada** |
| Subscriptions | `/api/v1/subscriptions`, `/create`, `/bulk` | Sin código | **No implementada** |
| Client Portal | Producto de Invoice Ninja | Solo enlace externo configurable | **Implementada parcialmente** |

`[H]` `BillingController.php:12-29` no consulta ni crea facturas; pasa una URL a la vista. `portal-clientes/Views/billing.php:30-40` muestra el enlace o mensaje de no configurado. No hay mapeo usuario/contacto ni verificación de que el Client Portal esté habilitado para cada usuario.

`[H]` Riesgo arquitectónico: ese enlace hace que el navegador se comunique directamente con Invoice Ninja. Si la regla «navegador nunca directo» es absoluta, debe decidirse entre mantenerlo como navegación comercial separada, sustituirlo por visualización backend o eliminarlo. **No se cambia en esta auditoría.**

`[H]` Regla vigente correcta: factura emitida no implica pago confirmado; `contract.commercial_condition` solo admite `payment_confirmed` y debe verificarse por operador. No hay consulta a `/payments` ni a `/invoices` para confirmar pago.

---

## J. Webhooks

`[H]` La API oficial permite gestionar `/api/v1/webhooks` con `target_url`, `format`, `headers`, `rest_method`, `event_id`, etc. No hay receptor local, verificación de firma, registro de eventos, idempotencia, reintentos ni reconciliación.

`[H]` `docs/portal-clientes/modelo-comercial-invoice-ninja.md:174-187` los trata como propuesta no verificada; `docs/portal-clientes/auditoria-invoice-ninja.md` concluye que no se observaron. **Clasificación:** **No implementada**.

`[P]` Si se aprueba en una fase futura, el diseño mínimo debe incluir: secreto/firma verificada en backend, tabla de eventos con `event_id` único, dedupe, `received_at`, payload mínimo sin datos sensibles, reconsulta `GET /payments` o `/invoices` desde servidor, y —aun así— **sin activación automática** de `entitlement` salvo decisión formal explícita. Un webhook puede cambiar `ninja_client_status` o sugerir revisión; no debe ser la prueba de pago.

---

## K. Seguridad, esquema, pruebas y observabilidad

### K.1 Secretos

`[H]` `INVOICE_NINJA_API_TOKEN=` está vacío en `.env.example:81`; `.gitignore` excluye `.env`, `.env.*` y `*.log`. El token solo se concatena en cabeceras HTTP (`InvoiceNinjaCatalogService.php:195`; `HttpInvoiceNinjaTransport.php:100`). No aparece en URL, HTML, JS, errores ni mensajes al usuario. No se encontró un token real versionado. **Clasificación:** **Implementada y funcional** en código; valor real **No verificable**.

`[H]` `.env.example` no contiene secretos reales: `APP_DEBUG=false`, contraseñas/peppers/clave interna vacías o placeholders y DSNs de prueba. `bootstrap.php` hace que `display_errors` siga a `APP_DEBUG` y mantiene `log_errors=1`; `e()` escapa con `ENT_QUOTES | ENT_SUBSTITUTE`. Los logs de API y notificaciones no incluyen tokens; IP/UA se hashean en auditoría. **Clasificación:** **Implementada y funcional**.

### K.2 Esquema versionado

`[H]` Resumen de tablas relevantes:

- `V5.001`: identidad `os_customer`, memberships, invitaciones, sesiones, RBAC, `audit_log` append-only.
- `V6.001`: `invoice_ninja_client_link` e `invoice_ninja_duplicate_review`; solo identificadores y metadatos.
- `V7.001`: `service`, `service_item`, `service_request`, `contract`, `entitlement`, `operator`; verificación prohíbe campos comerciales duplicados.
- `V10.001`: `public_service_request` e `item` en base aislada, con `SELECT, INSERT` para `origen_med`.
- `V11.001`: `key_hash`/`key_prefix`, **preparada pero no ejecutada** según README; soporte de lectura dual en `ApiKeyAuthenticator.php`. Estado real de columnas y pepper: **No verificable**.

`[H]` No hay tabla de consumo real; solo permiso declarativo `usage.read`. No hay scopes, expiración ni último uso de API keys. El rate limiter de `/v1` es local con `flock` y falla abierta ante errores de filesystem; usa `id de cliente + REMOTE_ADDR`, nunca `X-Forwarded-For`.

`[H]` La autenticación de API usa prepared statements, lectura dual `key_hash`→`api_key` y `hash_equals()` para `API_INTERNAL_KEY`. El self-service genera secretos de 32 bytes, los muestra una sola vez, valida propiedad con `findOwned()` y usa nonce de un solo uso. La escritura operativa en `public.api_clients` mediante DSN de administrador es una excepción autorizada en la Etapa 8, cerrada en prueba; en producción queda como **Implementada parcialmente** y debe documentarse de forma única.

`[H]` En SQL de runtime no se interpoló entrada del request: los filtros usan whitelists y valores acotados; `exec($sqlSync)` aparece solo en el importador CLI, fuera del web root. **Clasificación:** **Implementada y funcional**; herramienta CLI **Implementada parcialmente**.

`[H]` Guardia HTTPS del panel admin acepta `X-Forwarded-Proto` sin lista de proxies confiables (`portal/Admin/AdminGuard.php`); el portal de clientes sí restringe cabeceras proxy y usa cookie `secure`, `httponly`, `SameSite=Lax`. La exigencia HTTPS del sitio público y de `/v1` depende del servidor y no puede verificarse desde el repositorio. Debe revisarse antes de emitir HSTS/CSP.

### K.3 Pruebas

`[H]` `tests/run.php` contiene verificaciones estáticas de texto y existencia: token en cabecera, solo `GET`, opt-in de matching, aviso de truncamiento, propagación SMTP. Las únicas pruebas funcionales reales dentro de la suite son la instanciación de `ApiException` y el parseo/recorrido de referencias de OpenAPI con Symfony YAML. No ejecuta transportes contra servidor simulado, no consulta DB real, no prueba SMTP real, no abre navegador y no verifica TLS del proxy. Registro previo del responsable: `php tests/run.php` → `OK: 4159 comprobaciones`. **No se repitió en esta auditoría** para evitar cualquier efecto fuera del alcance; en todo caso, no sustituye pruebas de integración ni live.

### K.4 Observabilidad

`[H]` No hay métricas de latencia, tasa de error, reintentos, 429 ni logs estructurados de Invoice Ninja. `X-RateLimit-Remaining`/`Limit` de la API oficial no se leen. La caché estática dificulta correlacionar una respuesta con una petición concreta.

---

## L. Matriz de clasificación y brechas

### L.1 Clasificación por funcionalidad

| # | Funcionalidad | Clasificación | Evidencia / nota |
|---|---|---|---|
| 1 | Variables `INVOICE_NINJA_*` y fail-closed | **Implementada y funcional** | `portal/Config.php:92-152`; valores reales **No verificable** |
| 2 | Variables `PORTAL_CUSTOMER_IN_*` | **Preparada pero no implementada** | No documentadas en `.env.example`; sin llamadores |
| 3 | Cliente HTTP cURL del portal público | **Implementada y funcional** | `HttpClient.php`; cableado desde `Router` |
| 4 | Cliente HTTP del portal de clientes | **Preparada pero no implementada** | `HttpInvoiceNinjaTransport.php`; sin instanciación en runtime |
| 5 | `GET /products` | **Implementada y funcional** | `InvoiceNinjaCatalogService.php:73` |
| 6 | Detalle de moneda/periodicidad/impuesto/cargo | **Implementada parcialmente** | `priceDetail()`; solo si IN lo devuelve |
| 7 | `GET /clients` en solicitud pública | **Implementada parcialmente** | Opt-in desactivado por defecto |
| 8 | `GET /clients` en portal de clientes | **Preparada pero no implementada** | Sin controlador que lo invoque |
| 9 | Matching público de clientes | **Implementada parcialmente** | Filtros no validados; `not_checked` por defecto |
| 10 | Matching del portal de clientes | **Preparada pero no implementada** | `InvoiceNinjaService::findMatches()` aislado |
| 11 | Esquema de vínculo organización↔cliente | **Implementada y funcional** | `V6.001`; solo identificadores |
| 12 | UI/ruta para crear el vínculo | **No implementada** | Sin controlador ni ruta |
| 13 | Resolución de revisión duplicada | **Implementada parcialmente** | `resolveReview()` valida, cambia estado y audita; no crea vínculo ni tiene ruta/UI |
| 14 | Regla de unicidad inversa del cliente Ninja | **No implementada** | `invoice_ninja_client_id` no único |
| 15 | Captura pública de solicitudes | **Implementada y funcional** | CSRF, validación, dedupe, `INSERT`, correo |
| 16 | Revisión/aprobación pública | **Preparada pero no implementada** | Estados SQL sin `UPDATE` PHP |
| 17 | Consulta pública de estado | **No implementada** | Solo referencia/localizador |
| 18 | Solicitudes internas por organización | **Implementada y funcional** | RBAC + FK real |
| 19 | Aprobación/rechazo formal interna | **Preparada pero no implementada** | Columnas de revisión sin uso en PHP |
| 20 | Verificación manual de pago | **Implementada y funcional** | `ContractRepository.php`; `payment_confirmed` |
| 21 | Activación técnica por superadmin | **Implementada y funcional** | `EntitlementService.php` + trigger DB |
| 22 | Endpoints invoices/quotes/payments/subscriptions | **No implementada** | Sin código local |
| 23 | Enlace al portal nativo de facturación | **Implementada parcialmente** | URL configurable; directo desde navegador |
| 24 | Receptores de webhook | **No implementada** | Sin ruta ni verificación |
| 25 | Manejo simbólico de errores HTTP | **Implementada parcialmente** | Sin 401/5xx diferenciados ni `Retry-After` |
| 26 | Log de errores HTTP de Invoice Ninja | **No implementada** | `curl_error` descartado |
| 27 | Timeouts y reintentos | **Implementada y funcional** | 1-30 s, 0-2 reintentos en 429/5xx |
| 28 | Caché de catálogo | **Implementada parcialmente** | 300 s, estática por proceso |
| 29 | Paginación | **Implementada parcialmente** | Aviso de truncamiento; sin `page` |
| 30 | Validación de respuestas | **Implementada parcialmente** | Content-Type/JSON/formato; sin esquema estricto |
| 31 | Flags test/live | **Implementada parcialmente** | Compuerta sí; semántica no |
| 32 | Protección del token | **Implementada y funcional** | Servidor-only, TLS, sin URL/HTML/JS/logs |
| 33 | No duplicación de datos comerciales en SQL | **Implementada y funcional** | Verificadores `V7.001`; con salvedad de leads públicos |
| 34 | Browser→Invoice Ninja API directo | **No implementada** | No hay JS con token ni endpoints externos |
| 35 | Hash/pepper de API keys desplegado | **Preparada pero no implementada** | `V11.001` no ejecutada; estado real **No verificable** |
| 36 | SSO `/admin`↔`/portal-clientes` | **No implementada** | Sesiones y esquemas distintos |
| 37 | Medición real de consumo | **No implementada** | Solo permiso `usage.read` |
| 38 | Versión/permisos/webhooks de la instalación | **No verificable** | Sin acceso autorizado |
| 39 | Filas reales y `.env` en producción | **No verificable** | No se consultaron |
| 40 | CSRF en ambos portales y secretos de API de un solo uso | **Implementada y funcional** | Tokens de 32 bytes, `hash_equals()`, nonce de un solo uso |
| 41 | HTTPS en `/admin` | **Implementada parcialmente** | `X-Forwarded-Proto` sin allowlist de proxies |
| 42 | HTTPS en `/portal-clientes` | **Implementada y funcional** | Proxies de confianza configurables; cookie `secure`/`httponly`/`SameSite=Lax` |
| 43 | HTTPS del sitio público y `/v1` a nivel de servidor | **No verificable** | No hay configuración nginx/Apache versionada |
| 44 | Prepared statements y whitelists contra SQL injection | **Implementada y funcional** | `exec($sqlSync)` solo en importador CLI, fuera de runtime web |
| 45 | Activación/cambio de estado de entitlements por ID global | **Implementada parcialmente** | Mitigado por `requireSuperAdmin()`; sin filtro por organización |

### L.2 Matriz de brechas

| ID | Brecha | Clasificación | Impacto | Prioridad | Acción propuesta — **no implementada** |
|---|---|---|---|---|---|
| G-01 | Versión, prefijo, cabeceras y permisos del token remotos sin verificar | **No verificable** | Puede invalidar supuestos de API | P1 | Prueba `GET` de solo lectura autorizada, sin secretos en informes |
| G-02 | `tax_id`/`legal_name` no aparecen en `ClientFilters` de `v5-stable` | **Implementada parcialmente** / **No verificable** | Matching erróneo o silencioso | P1 | Mantener off; validar equivalencia con `vat_number`/`name` |
| G-03 | Totales pueden sumar varias monedas sin etiqueta | **Implementada parcialmente** | Confusión financiera | P1 | Exigir una sola moneda ARS o rechazar mezcla; sin conversiones |
| G-04 | Enlace externo al Client Portal | **Implementada parcialmente** | Navegador se comunica directamente con IN | P1 | Decidir: mantener, proxyar o retirar |
| G-05 | Sin revisión/aprobación ni consulta de estado pública | **Preparada pero no implementada** | Lead sin cierre | P1 | Implementar flujo de operador y consulta por `reference` |
| G-06 | Sin aprobación/rechazo formal de solicitudes internas | **Preparada pero no implementada** | `service_request` queda en `received` | P1 | Usar `reviewed_by/reviewed_at` y auditar |
| G-07 | Sin webhooks ni verificación de pago por API | **No implementada** | No hay reconciliación comercial | P1 | Diseño firmado/idempotente; nunca activar por webhook |
| G-08 | Sin consulta de facturas/pagos/suscripciones | **No implementada** | Facturación solo enlace externo | P1 | Definir modelo de lectura y `contract↔invoice` opaco |
| G-09 | `InvoiceNinjaService` no cableado | **Preparada pero no implementada** | Matching inactivo | P2 | Llamar desde backend tras G-01/G-02 |
| G-10 | `invoice_ninja_client_id` no único | **No implementada** | Dos orgs→un mismo cliente | P2 | Regla global de conflictos y revisión humana |
| G-11 | `resolveReview()` cambia estado pero no crea vínculo y no tiene UI | **Implementada parcialmente** | Aprobación sin efecto comercial | P2 | Cablear ruta/UI y completar transición con auditoría |
| G-12 | CUIT no normalizado de forma canónica | **No implementada** | Falsos negativos/duplicados | P2 | Normalizador único y validación AR |
| G-13 | Sin log de errores HTTP de IN | **No implementada** | Incidentes opacos | P2 | Log sin token, con `request_id` y código simbólico |
| G-14 | Sin paginación, sin `Retry-After` en catálogo | **Implementada parcialmente** | Catálogo incompleto / retry ciego | P2 | Seguir `page` y respetar `Retry-After` |
| G-15 | Test/live no semánticamente distintos | **Implementada parcialmente** | Confusión operativa | P2 | Separar comportamiento o documentar con precisión |
| G-16 | `PORTAL_CUSTOMER_IN_*` ausentes de `.env.example` | **Preparada pero no implementada** | Deriva de configuración | P2 | Documentar variables sin valores secretos |
| G-17 | Sin mapa `os_admin.organization`↔`os_customer.organization` | **No implementada** | Gobernanza partida | P2 | Decidir si se requiere y cómo auditarlo |
| G-18 | API keys sin scopes/expiración/último uso | **Implementada parcialmente** | Los entitlements no se aplican en la API `/v1` | P2 | Diseño separado con acta |
| G-19 | Caché por proceso y sin invalidación | **Implementada parcialmente** | Precios desactualizados por worker | P3 | Definir TTL/invalidación compartida o quitar caché |
| G-20 | Pruebas solo estáticas | **Implementada parcialmente** | Falsos positivos de «funcional» | P3 | Test con servidor HTTP simulado y DB aislada |
| G-21 | `V11.001` preparada pero no aplicada | **Preparada pero no implementada** / **No verificable** | Claves en texto plano si no hay migración | P3 | Acta nueva; nunca reejecutar sin control |
| G-22 | `X-Forwarded-Proto` admin sin allowlist | **Implementada parcialmente** | Guardia HTTPS potencialmente engañable | P3 | Alinear con el portal de clientes |
| G-23 | Activación/cambio de estado de entitlements por ID global | **Implementada parcialmente** | Acceso cruzado mitigado solo por superadmin | P2 | Validar pertenencia a organización en cada transición |
| G-24 | HTTPS del sitio público y `/v1` a nivel de servidor | **No verificable** | No puede cerrarse desde el repositorio | P2 | Revisar configuración real del proxy con el responsable |
| G-25 | `exec($sqlSync)` en importador CLI | **Implementada parcialmente** | Riesgo acotado a herramienta fuera de runtime web | P3 | Mantener fuera del web root y documentar uso restringido |

---

## M. Plan por fases, riesgos y decisiones pendientes

### M.1 Plan por fases — solo propuesta

**Fase 0 — Gobernanza y precondiciones**
- Aprobar explícitamente que Invoice Ninja es fuente comercial única y Origen Salud fuente técnica única.
- Confirmar que el token permitido es de solo lectura y que no se crearán objetos comerciales desde código.
- Fijar regla ARS/manual/IVA configurable en Invoice Ninja; prohibir conversiones y cálculo fiscal propio.
- No tocar `.env`, SQL ni producción sin acta nueva.

**Fase 1 — Verificación controlada del contrato remoto**
- Con autorización, ejecutar solo `GET` contra `/products` y `/clients` desde backend.
- Confirmar versión, `X-Requested-With`, paginación, filtros reales y significado de campos de moneda/impuesto.
- Registrar hallazgos sin credenciales. Si un filtro no existe, marcarlo y no usarlo.

**Fase 2 — Cerrar ciclo de solicitudes**
- Revisión pública por operador con transiciones trazables y consulta por `reference`.
- Aprobación/rechazo formal interna usando columnas ya previstas y auditoría.
- Validar `entitlement.request_id` y unir solicitud→contrato sin copiar precios.

**Fase 3 — Correspondencia de clientes**
- Cablear `InvoiceNinjaService` desde backend, con normalizador canónico de CUIT.
- Definir regla global de `invoice_ninja_client_id` y convertir revisiones aprobadas en vínculos con auditoría.
- Mantener email como evidencia auxiliar, nunca criterio único.

**Fase 4 — Facturación y pagos**
- Definir si se consultarán `/invoices`, `/payments` y `/subscriptions` en modo solo lectura.
- Guardar solo referencias externas opacas en `contract`; actualizar verificadores si se agrega un campo.
- Decir explícitamente que una factura emitida no cambia `payment_confirmed`.

**Fase 5 — Webhooks y reconciliación**
- Receptor firmado, idempotente y con dedupe; eventos no conceden acceso.
- Verificación backend contra la API antes de cualquier cambio de estado comercial.
- La activación técnica sigue requiriendo decisión humana salvo autorización formal contraria.

**Fase 6 — Hardening**
- Logs estructurados sin secretos, `Retry-After`, paginación, caché configurable.
- Tests con servidor simulado y base aislada; verificación de despliegue con `APP_DEBUG=false`.
- Alinear la confianza de `X-Forwarded-Proto` en `/admin`, verificar HTTPS del sitio público y `/v1`, y revisar hash de API keys, scopes y documentación.

### M.2 Riesgos

| Riesgo | Severidad | Mitigación propuesta |
|---|---|---|
| Cliente Ninja equivocado; factura a otra organización | Alta | CUIT canónico, revisión humana, unicidad global, auditoría |
| Total con monedas mezcladas | Alta | ARS única o rechazo; nunca sumar sin moneda |
| Webhook falso o reenviado | Alta | Firma, `event_id` idempotente, reconsulta API, sin auto-activación |
| Fuga de token | Alta | Servidor-only, `.env`, rotación, logs sin cabecera |
| Enlace directo al Client Portal | Media | Decisión formal; considerar sustitución por flujo backend |
| Deriva de esquema / migración no autorizada | Media | Acta nueva, guardas de base, `SELECT` verification, sin reejecución cluster-wide |
| «Funcional» inferido de tests estáticos | Media | Pruebas funcionales aisladas antes de cualquier activación |
| Duplicación comercial por nueva columna | Media | Verificadores de columnas prohibidas en cada cambio SQL |
| Transición por ID global de habilitación | Media | Validar organización/contrato en cada acción, no solo superadmin |
| Cabeceras proxy spoofadas en `/admin` | Media | Allowlist de proxies y verificación de TLS en infraestructura |
| Caché por worker con precios viejos | Baja | TTL/Invalidación documentada o eliminación |

### M.3 Decisiones pendientes

1. Autorizar o no la prueba `GET` de solo lectura contra la instalación real y quién la ejecuta.
2. Confirmar versión real, prefijo y aceptación de `X-Requested-With`.
3. Definir equivalencia oficial entre CUIT local y el campo real de Invoice Ninja (`vat_number` u otro).
4. Definir regla de correspondencia y resolución de conflictos para `invoice_ninja_client_id` compartido.
5. Elegir política de moneda: ARS obligatoria vs. rechazo de catálogo mixto; prohibir conversión.
6. Definir representación del IVA y si el precio mostrado es neto o final; sin cálculo propio.
7. Decir si el enlace al portal nativo se conserva, se sustituye por visualización backend o se elimina.
8. Aprobar o rechazar webhooks; en cualquier caso, confirmar que no activan entitlements por sí solos.
9. Determinar alcance real de la API propia: scopes por API key y si los entitlements deben aplicarse en `/v1`.
10. Decir si se requiere mapa admin↔customer organization y quién lo aprueba.
11. Definir responsable y visibilidad de la revisión pública de solicitudes.
12. Aprobar acta para `V11.001` y pepper, o documentar que las claves siguen en texto plano.
13. Confirmar la lista real de proxies confiables y la exigencia HTTPS del sitio público y `/v1`.
14. Exigir validación de organización en las transiciones de `entitlement`, además del rol de superadmin.
15. Autorizar explícitamente cualquier implementación; **este informe no la inicia**.

---

## Cierre de auditoría

`[H]` No se modificó PHP, JS, CSS, `.env`, configuración de producción, SQL, tablas, registros ni funcionalidades existentes. No se ejecutaron migraciones, escrituras en PostgreSQL ni operaciones comerciales en Invoice Ninja. No se hizo commit, push ni deploy.

`[H]` Único archivo creado: `docs/audit/auditoria-integracion-invoice-ninja.md`.
