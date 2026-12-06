# Configuración

Todos los secretos deben configurarse exclusivamente mediante variables de entorno (`.env`). Nunca versionar valores reales.

## En Origen Salud (`code-api/.env`)

| Variable | Ejemplo | Descripción |
|---|---|---|
| `FREESCOUT_SSO_ENABLED` | `false` / `true` | Habilita el botón y el endpoint S2S SSO |
| `FREESCOUT_SSO_BASE_URL` | `https://soporte.uriarte.ar` | URL base HTTPS de FreeScout |
| `FREESCOUT_SSO_AUDIENCE` | `freescout-soporte` | Identificador de audiencia acordado |
| `FREESCOUT_SSO_SHARED_SECRET` | *(mín. 32 chars aleatorios)* | Secreto compartido para firma HMAC-SHA256 |
| `FREESCOUT_SSO_TICKET_TTL` | `60` | Duración máxima del ticket en segundos (15–60) |

## En FreeScout (`<FREESCOUT_ROOT>/.env`)

| Variable | Ejemplo | Descripción |
|---|---|---|
| `ORIGEN_SSO_ENABLED` | `false` / `true` | Habilita el módulo en FreeScout |
| `ORIGEN_SSO_VERIFY_URL` | `https://med.origen.ar/portal-clientes/api/sso/consume` | Endpoint S2S de consumo en Origen Salud |
| `ORIGEN_SSO_AUDIENCE` | `freescout-soporte` | Debe coincidir exactamente con `FREESCOUT_SSO_AUDIENCE` |
| `ORIGEN_SSO_ISSUER` | `https://med.origen.ar/portal-clientes` | Emisor esperado en `data.iss`; debe coincidir con `PORTAL_CUSTOMER_BASE_URL` de Origen Salud |
| `ORIGEN_SSO_SHARED_SECRET` | *(idéntico al de Origen Salud)* | Secreto HMAC-SHA256 compartido |
| `ORIGEN_SSO_TIMEOUT` | `5` | Timeout HTTP S2S en segundos (2–15) |
| `ORIGEN_SSO_SESSION_TTL` | `3600` | Expiración de la sesión de cliente en segundos |
| `ORIGEN_SSO_MAILBOX_ID` | `3` | **ID numérico** (PK de la tabla `mailboxes`) del buzón destino. Un correo o valor no numérico deja la creación de tickets en 503. |
| `ORIGEN_SSO_PORTAL_URL` | `https://med.origen.ar/portal-clientes` | URL de retorno al cerrar sesión o ante error |
| `ORIGEN_SSO_EXPECTED_ORIGIN` | `https://med.origen.ar` | Origen exacto permitido en el `POST /origen-sso/callback` (esquema + host + puerto, sin path) |
