# Changelog

## 1.0.1 — 2026-12-05
- Callback sin `VerifyCsrfToken` mediante el grupo `origensso.web`; no requiere modificar el core de FreeScout.
- Validación de `Origin`/`Referer` contra `ORIGEN_SSO_EXPECTED_ORIGIN` para mitigar login CSRF.
- Validación de `iss` en la respuesta S2S (`ORIGEN_SSO_ISSUER`).
- Creación de conversaciones y respuestas mediante las APIs reales de FreeScout (`Conversation::create()` y `Thread::createExtended()`), con `folder_id`, `created_by_customer_id` y tipos/estados correctos.
- Rechazo de identidades cuyo correo ya está vinculado a otra organización; creación de clientes vía `Customer::create()`.
- Permiso `support.create` exigido al crear y responder tickets; lectura disponible para cualquier miembro activo de la organización.
- El listado no muestra `preview` de la conversación para evitar filtrar notas internas; el detalle solo renderiza hilos `customer`/`message` con HTML purificado por FreeScout.
- Las respuestas de cliente usan `Thread::createExtended()` para actualizar estado/contadores y disparar los eventos reales de FreeScout (`CustomerReplied`).
- Documentación de instalación, variables, migración y rollback.

## 1.0.0 — 2026-12-05
- Versión inicial del módulo `OrigenSaludSso` para FreeScout `1.8.252+`.
- Implementación del protocolo SSO con ticket aleatorio de un solo uso (TTL <= 60s), firma HMAC-SHA256 S2S y anti-replay por nonce.
- Sesión aislada de cliente con expiración, regeneración de ID de sesión y logout.
- Interfaz de tickets por organización (`origen_sso_identities`), sin exponer notas internas y sin depender de módulos pagos.
