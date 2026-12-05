# Seguridad

- **Transporte:** HTTPS obligatorio tanto en la entrega del ticket por `POST` como en la llamada S2S `verify_url` (`CURLOPT_SSL_VERIFYPEER=true`, `CURLOPT_SSL_VERIFYHOST=2`, `CURLOPT_PROTOCOLS=CURLPROTO_HTTPS`).
- **Tickets de un solo uso:** aleatorios de 64 caracteres hex (`random_bytes(32)`), almacenados en Origen Salud únicamente mediante hash (`os_customer.sso_ticket.token_hash`), TTL <= 60s y consumidos atómicamente (`UPDATE ... WHERE consumed_at IS NULL AND expires_at > now()`).
- **Autenticación S2S:** firma `HMAC-SHA256` sobre `timestamp + "\n" + nonce + "\n" + audience + "\n" + rawBody`, verificada con `hash_equals()`, ventana de reloj de ±30s y nonce de un solo uso registrado en `os_customer.sso_nonce`. La respuesta debe coincidir en `aud` e `iss` (`hash_equals`).
- **Callback sin CSRF de FreeScout:** el `POST /origen-sso/callback` usa el grupo `origensso.web` (sesión/cookies, sin `VerifyCsrfToken`) porque el formulario se envía desde Origen Salud. Como compensación se exige que `Origin` (o `Referer`) coincida con `ORIGEN_SSO_EXPECTED_ORIGIN`, y el ticket se valida S2S, es aleatorio de 64 hex, de un solo uso y TTL <= 60s.
- **Aislamiento de sesión:** `session()->regenerate(true)` al autenticar (anti-session fixation), sesión dedicada `origen_sso_customer` separada del guard de agentes, expiración estricta (`expires_at`), cookies `HttpOnly`, `Secure` y `SameSite`.
- **Autorización por organización:** todas las consultas de tickets en `TicketController` filtran por los `freescout_customer_id` vinculados a `origen_org_id` en `origen_sso_identities`, y filtran `Thread::TYPE_CUSTOMER` / `Thread::TYPE_MESSAGE` (nunca `Thread::TYPE_NOTE`). El listado no muestra `preview` porque puede contener una nota interna.
- **Permisos:** crear y responder exigen `support.create`; la lectura queda disponible para cualquier miembro activo de la organización.
- **Sin cruce de organizaciones:** un `App\Customer` ya vinculado a otra `origen_org_id` no se reutiliza; el acceso se rechaza con conflicto.
- **Auditoría:** los logs registran eventos e identificadores (`user_id`, `org_id`, `customer_id`), nunca tickets, firmas, secretos ni IDs de sesión.
