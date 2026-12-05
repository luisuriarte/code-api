# OrigenSaludSso — Módulo SSO para FreeScout

Módulo propio e independiente para FreeScout (`1.8.252+`) que permite a los clientes autenticados en **Origen Salud** (`med.origen.ar/portal-clientes`) acceder a sus tickets de soporte sin volver a ingresar usuario ni contraseña y sin depender de módulos comerciales (`End-User Portal`, `SAML`).

## Características principales

- Origen Salud actúa como proveedor de identidad; FreeScout confía en tickets aleatorios de un solo uso (`TTL <= 60s`) validados servidor-a-servidor con **HMAC-SHA256**.
- Sesión aislada (`origen_sso_customer`), separada del guard de agentes de FreeScout.
- Aislamiento estricto por **organización** (`origen_org_id`): un usuario solo puede consultar, crear y responder conversaciones vinculadas a su organización.
- Nunca expone notas internas (`Thread::TYPE_NOTE`) ni guarda contraseñas en Origen Salud.
- No requiere modificar el core de FreeScout: el callback usa el grupo `origensso.web` sin `VerifyCsrfToken` y valida `Origin`/`Referer` contra el portal autorizado.
- Valida `aud` e `iss` de la respuesta S2S y exige el permiso `support.create` para crear o responder tickets.

## Documentación

- [Instalación y actualización](INSTALL.md)
- [Configuración](CONFIGURATION.md)
- [Seguridad](SECURITY.md)
- [Protocolo y API](API.md)
- [Historial de cambios](CHANGELOG.md)
