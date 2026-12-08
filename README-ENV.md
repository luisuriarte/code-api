# Guía de Variables de Entorno (`.env`)

Referencia rápida de las variables de entorno usadas en `code-api` (`.env` en la raíz del proyecto, basado en [`.env.example`](.env.example)) y en el módulo FreeScout `OrigenSaludWhatsApp`.

> [!IMPORTANT]
> Nunca versiones `.env` ni pegues claves reales en documentación o commits.

---

## 1. Base de datos de Terminología y API (`code-api`)

| Variable | Descripción | Default / Ejemplo |
| --- | --- | --- |
| `DB_HOST`, `DB_PORT` | Host y puerto de PostgreSQL 18 | `127.0.0.1`, `5432` |
| `DB_NAME`, `DB_USER`, `DB_PASSWORD` | Base de terminología (`origen_codes`) y rol de lectura/API | `origen_salud` / `origen_codes` |
| `DB_CONNECT_TIMEOUT` | Timeout de conexión (seg) | `5` |
| `DB_STATEMENT_TIMEOUT` | Timeout por consulta SQL (seg). Subirlo si `/v1/search` multi-dominio en frío da `57014` | `5` |

---

## 2. API REST (`api.origen.ar`)

| Variable | Descripción | Default / Ejemplo |
| --- | --- | --- |
| `API_DEFAULT_LANG` | Idioma de respaldo para negociación `Accept-Language` / `lang` | `es` |
| `API_KEY_PEPPER` | Pepper secreto para hashear claves (`key_hash`) en `api_clients` y `api_trial_clients` | *(secreto largo)* |
| `API_INTERNAL_KEY` | Clave interna S2S opcional (diagnóstico/scripts; sin BD) | *(vacío = deshabilitada)* |
| `WEB_API_KEY` | API Key usada por el buscador público del portal (`med.origen.ar`) | *(clave en `api_clients`)* |

---

## 3. API Demo / Trial de 10 días (por email, anti-extracción)

Requiere ejecutar [`sql/09_admin/crear_tabla_api_trial_clients.sql`](sql/09_admin/crear_tabla_api_trial_clients.sql) en la base `DB_NAME` y tener un producto activo en Invoice Ninja con clave `API-DEMO-10D`.

| Variable | Descripción | Default |
| --- | --- | --- |
| `API_TRIAL_ENABLED` | Habilita emisión automática en Solicitud de Servicios y claves trial | `false` |
| `API_TRIAL_PRODUCT_KEY` | `product_key` de Invoice Ninja que dispara la emisión de clave `org_demo_...` | `API-DEMO-10D` |
| `API_TRIAL_DAYS` | Vigencia en días asignada al emitir una nueva clave Demo | `10` |
| `API_TRIAL_RATE_LIMIT_PER_SECOND` | Máximo de peticiones por segundo por clave Demo | `1` |
| `API_TRIAL_DAILY_LIMIT` | Cupo máximo de peticiones cada 24 h por clave Demo | `100` |
| `API_TRIAL_MAX_LIMIT` | Máximo `limit` permitido por búsqueda (`> 10` devuelve `403`) | `10` |
| `API_TRIAL_MAX_OFFSET` | Máximo `offset` permitido (`> 20` devuelve `403`, evita volcado completo) | `20` |
| `API_TRIAL_KEY` *(opcional)* | Clave fija de prueba manual (solo si querés probar sin emitir por email) | *(vacío)* |
| `API_TRIAL_STARTED_AT`, `API_TRIAL_EXPIRES_AT` | Vigencia de `API_TRIAL_KEY` fija (`YYYY-MM-DD`). No aplican a `org_demo_...` | *(vacío)* |

---

## 4. OpenWA y Webhooks (`wa.origen.ar` ↔ `api.origen.ar`)

| Variable | Descripción | Default |
| --- | --- | --- |
| `OPENWA_ENABLED` | Habilita cliente OpenWA v0.36.0 | `false` |
| `OPENWA_BASE_URL` | Raíz del servicio OpenWA (`https://wa.origen.ar`) | *(vacío)* |
| `OPENWA_API_KEY` | API Key de OpenWA (`X-API-Key`) | *(secreto)* |
| `OPENWA_SESSION_ID` | ID de sesión conectada en OpenWA | *(string)* |
| `OPENWA_WEBHOOK_SECRET` | Secreto compartido para validar webhooks de OpenWA | *(secreto)* |
| `OPENWA_TIMEOUT`, `OPENWA_VERIFY_TLS` | Timeout HTTP (seg) y verificación TLS | `10`, `true` |
| `OPENWA_WEBHOOK_ENABLED` | Activa `POST /v1/integrations/openwa/webhook` | `true` |
| `OPENWA_WEBHOOK_MAX_BYTES` | Tamaño máximo de payload de webhook | `1048576` |
| `OPENWA_WEBHOOK_IDEMPOTENCY_TTL` | TTL de deduplicación (seg) | `86400` |
| `OPENWA_WEBHOOK_IDEMPOTENCY_DIR` | Directorio de locks fuera del DocumentRoot | `var/openwa-webhook` |
| `OPENWA_API_URL` *(legacy)* | Se ignora si `OPENWA_BASE_URL` tiene valor | *(vacío)* |

---

## 5. Alertas WhatsApp por formulario (`med.origen.ar` y FreeScout)

| Variable | Descripción | Default |
| --- | --- | --- |
| `WHATSAPP_NOTIFY_TO` | Número destino por defecto (alertas de FreeScout / soporte y respaldo) | *(ej. `54911...`)* |
| `WHATSAPP_CONTACT_ENABLED` | Activa WhatsApp en el formulario de **Contacto** | *(compat. con `WHATSAPP_NOTIFY_TO`)* |
| `WHATSAPP_CONTACT_TO` | Celular destino para **Contacto** (si está vacío usa `WHATSAPP_NOTIFY_TO`) | *(vacío)* |
| `WHATSAPP_SERVICES_ENABLED` | Activa WhatsApp en **Solicitud de Servicios** | `false` |
| `WHATSAPP_SERVICES_TO` | Celular destino para **Servicios** (si está vacío usa `WHATSAPP_NOTIFY_TO`) | *(vacío)* |

---

## 6. SMTP y Contacto

| Variable | Descripción | Default |
| --- | --- | --- |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS` | Servidor SMTP saliente | `587` |
| `SMTP_FROM` | Remitente del sobre (si queda vacío usa `SMTP_USER`) | *(vacío)* |
| `CONTACT_EMAIL`, `CONTACT_NAME`, `CONTACT_BCC` | Destinatario principal, nombre visible y copias ocultas | `med@origen.ar` |
| `RATE_CONTACT` | Límite de envíos del formulario de contacto por ventana | `5` |

---

## 7. Integración FreeScout (`OrigenSaludSso` y `OrigenSaludWhatsApp`)

### En `code-api/.env`
| Variable | Descripción |
| --- | --- |
| `FREESCOUT_API_URL`, `FREESCOUT_API_KEY`, `FREESCOUT_MAILBOX_ID` | API REST de FreeScout para tickets embebidos en `/portal-clientes/support` |
| `FREESCOUT_SSO_ENABLED`, `FREESCOUT_SSO_BASE_URL`, `FREESCOUT_SSO_AUDIENCE`, `FREESCOUT_SSO_SHARED_SECRET`, `FREESCOUT_SSO_TICKET_TTL` | Puente SSO hacia el módulo `OrigenSaludSso` de FreeScout |
| `FREESCOUT_WHATSAPP_ENABLED`, `FREESCOUT_WHATSAPP_BASE_URL`, `FREESCOUT_WHATSAPP_SHARED_SECRET`, `FREESCOUT_WHATSAPP_MAILBOX_ID`, `FREESCOUT_WHATSAPP_TIMEOUT` | Gateway S2S firmado HMAC hacia `OrigenSaludWhatsApp` |

### En el `.env` de FreeScout (servidor FreeScout)
| Variable | Descripción | Default |
| --- | --- | --- |
| `ORIGEN_WHATSAPP_ENABLED` | Habilita el módulo `OrigenSaludWhatsApp` | `false` |
| `ORIGEN_WHATSAPP_BASE_URL` | Base pública de la API de Origen Salud | `https://api.origen.ar` |
| `ORIGEN_WHATSAPP_SHARED_SECRET` | **Mismo secreto** que `FREESCOUT_WHATSAPP_SHARED_SECRET` (mín. 32 chars) | *(secreto)* |
| `ORIGEN_WHATSAPP_MAILBOX_ID` | Buzón donde entran las conversaciones de WhatsApp | `1` |
| `ORIGEN_WHATSAPP_TIMEOUT`, `ORIGEN_WHATSAPP_TIMESTAMP_WINDOW`, `ORIGEN_WHATSAPP_MAX_BODY_BYTES` | Timeout, ventana anti-replay (seg) y tamaño máx. de payload | `10`, `120`, `65536` |

---

## 8. Invoice Ninja (Catálogo y alta comercial)

| Variable | Descripción | Default |
| --- | --- | --- |
| `PORTAL_CUSTOMER_IN_MODE` | `mock` o `http` | `mock` |
| `PORTAL_CUSTOMER_IN_BASE_URL`, `PORTAL_CUSTOMER_IN_API_PREFIX`, `PORTAL_CUSTOMER_IN_TOKEN` | URL base, prefijo (`/api/v1`) y token `X-Api-Token` | `https://gestion.uriarte.ar` |
| `PORTAL_CUSTOMER_IN_ALLOW_TEST_CALLS` | Debe ser `true` para habilitar consultas HTTP reales | `false` |
| `INVOICE_NINJA_WRITE_ENABLED` | Habilita alta idempotente de clientes al aprobar solicitudes | `false` |
