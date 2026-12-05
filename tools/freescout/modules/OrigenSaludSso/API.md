# Protocolo y API SSO

## 1. Emisión en Origen Salud
- **Ruta:** `POST /portal-clientes/{locale}/support/sso`
- **Requisitos:** sesión autenticada, organización activa, permiso `support.create`, CSRF válido y rate limiting (`support_sso`).
- **Respuesta:** HTML auto-enviado por `POST` hacia `<FREESCOUT_SSO_BASE_URL>/origen-sso/callback` con campo `ticket` (64 hex).

## 2. Consumo servidor-a-servidor (FreeScout → Origen Salud)
- **Endpoint:** `POST https://med.origen.ar/portal-clientes/api/sso/consume`
- **Cabeceras:**
  - `X-Origen-Timestamp`: epoch UNIX en segundos
  - `X-Origen-Nonce`: cadena aleatoria (>=16 chars)
  - `X-Origen-Audience`: `freescout-soporte`
  - `X-Origen-Signature`: `hash_hmac('sha256', "$timestamp\n$nonce\n$audience\n$rawBody", $secret)`
- **Cuerpo JSON:** `{"ticket":"<64_hex>"}`
- **Respuesta `200 OK`:**
  ```json
  {
    "ok": true,
    "data": {
      "iss": "https://med.origen.ar/portal-clientes",
      "aud": "freescout-soporte",
      "iat": 1796470000,
      "user": { "id": 3, "email": "cliente@empresa.com", "full_name": "...", "status": "active", "email_verified": true },
      "organization": { "id": 19, "code": "cli-prueba-01", "legal_name": "...", "display_name": "...", "status": "active" },
      "membership": { "role_code": "organization_owner", "status": "active", "permissions": ["support.create"] }
    }
  }
  ```

- **Validaciones de respuesta:** `aud` debe coincidir con `ORIGEN_SSO_AUDIENCE` e `iss` con `ORIGEN_SSO_ISSUER` (este último igual a `PORTAL_CUSTOMER_BASE_URL`). El ticket se consume de forma atómica antes de resolver usuario, organización y permisos.

## 3. Rutas en FreeScout (`OrigenSaludSso`)
- `POST /origen-sso/callback` — valida ticket S2S e inicia sesión de cliente. Usa el grupo `origensso.web` sin CSRF de FreeScout y exige `Origin`/`Referer` igual a `ORIGEN_SSO_EXPECTED_ORIGIN`.
- `POST /origen-sso/logout` — destruye sesión y redirige a Origen Salud.
- `GET /origen-sso/tickets` — listado de conversaciones de la organización. Requiere sesión SSO; no muestra notas internas ni el `preview` de la conversación (podría contener una nota).
- `GET /origen-sso/tickets/create` y `POST /origen-sso/tickets/create` — alta de ticket. Requieren `support.create`.
- `GET /origen-sso/tickets/{id}` y `POST /origen-sso/tickets/{id}/reply` — detalle y respuesta. El detalle requiere sesión SSO; responder requiere `support.create`. Solo se muestran hilos `customer` y `message`.
