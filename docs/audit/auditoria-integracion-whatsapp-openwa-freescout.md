# Auditoría técnica: integración WhatsApp ↔ Origen Salud ↔ FreeScout ↔ OpenWA

Fecha: 2026-12-07  
Estado: Fase 1 completada (auditoría previa a implementación)  
Alcance: solo lectura/verificación. No se modificó core de FreeScout, no se modificó OpenWA, no se ejecutó DDL, no se expusieron secretos.

## 1. Resumen ejecutivo

- La integración WhatsApp existente en Origen **no es bidireccional**: solo envía una notificación saliente (`OpenWaClient::notify`) al crear una solicitud de servicios.
- El cliente actual de OpenWA (`portal/Services/OpenWaClient.php`) está implementado contra un contrato distinto (tipo `open-wa/wa-automate`): usa `GET /health` + `POST /api/messages/sendText` con `X-Session-Id` y payload `{to, content, options}`. **No coincide** con el contrato real verificado de OpenWA v0.36.0.
- El OpenWA real expuesto en `https://wa.origen.ar` responde como **OpenWA (rmyndharis/OpenWA, API NestJS)**: `GET /api/health` y `GET /api/health/ready` públicos devuelven `ok`; endpoints autenticados responden `401 {"message":"API key is required"}` sin clave. Contrato real verificado por documentación oficial v0.36.0 y por bundle publicado.
- FreeScout real (`/var/www/html/uriarte.ar/freescout`, `https://soporte.uriarte.ar`) está operativo: versión `1.8.254` (Laravel 5.5.40, PHP artisan), MySQL, buzón existente `1 | Soporte Origen Salud | soporte@origen.ar`, módulo propio `OrigenSaludSso` activo.
- FreeScout no tiene API/Webhooks comercial habilitado como dependencia del proyecto; la integración debe hacerse con **módulo propio** en `tools/freescout/modules/OrigenSaludWhatsApp/`, siguiendo el patrón real de `OrigenSaludSso`.
- La vía técnica viable en FreeScout para WhatsApp es tratarlo como conversación de canal/chat (`Conversation::TYPE_CHAT` / canal personalizado), persistiendo hilos con `Thread::createExtended()` / `Conversation::create()` y evitando correo saliente al cliente mediante el filtro `conversation.skip_send_reply_to_customer` y la acción `chat_conversation.send_reply`.
- No se puede declarar la integración completa sin pruebas reales. Esta fase deja contratos, riesgos, decisiones y diseño verificable para implementar en fases 2–7.

## 2. Evidencia recolectada

### 2.1 Repositorio Origen (`D:\docs\luis\Documentos\sitios\code-api`)

- Rama/estado al auditar: `main`, limpio, último commit `cd8ec64 feat: add Google site verification HTML file`.
- OpenWA actual:
  - `portal/Services/OpenWaClient.php`: `configured()` exige `OPENWA_API_URL`, `OPENWA_API_KEY`, `WHATSAPP_NOTIFY_TO`; normaliza destino a `@c.us`; hace `GET /health`; envía `POST /api/messages/sendText` con `X-API-Key` y opcional `X-Session-Id`.
  - `portal/Config.php::openWa()` lee `OPENWA_API_URL`, `OPENWA_API_KEY`, `OPENWA_SESSION_ID`, `OPENWA_TIMEOUT`.
  - `.env.example` ya contiene bloque OpenWA previo (`OPENWA_API_URL`, `OPENWA_API_KEY`, `OPENWA_SESSION_ID`, `OPENWA_TIMEOUT`, `WHATSAPP_NOTIFY_TO`) y bloque FreeScout/SSO.
- Uso actual de WhatsApp: solo notificación de contacto/solicitud (`portal/Controllers/PortalContactController.php`, `portal/Controllers/PortalServiceRequestController.php`).
- API pública Origen:
  - Front controller `api/index.php` enruta solo `/health` y `/v1/*`.
  - `api.origen.ar.conf` enruta todo a `index.php` y aplica caché FastCGI para GET/HEAD; POST no debe cachearse, por lo que un webhook receptor debe ser POST y responder JSON explícito.
  - `med.origen.ar.conf` bloquea `location ^~ /api { return 404; }`; por seguridad/consistencia el webhook receptor debe exponerse en `api.origen.ar` (o vía ruta pública controlada), no bajo `med.origen.ar/api`.
- Infra de soporte ya existente: `HttpClient` cURL con TLS verificado, timeout y sin seguir redirecciones; `AdminDatabase`/`portal` PDO PostgreSQL; módulo FreeScout `OrigenSaludSso` con patrón HMAC + validación servidor-a-servidor.

### 2.2 OpenWA real (`https://wa.origen.ar`)

Comprobaciones HTTP (solo lectura):

| Comprobación | Resultado |
|---|---|
| `GET /` | `200`, HTML del dashboard OpenWA (Vite, `index-CcwcJH0O.js`) |
| `GET /api/health` | `200` `{"status":"ok","timestamp":"..."}` |
| `GET /api/health/ready` | `200` `{"status":"ok","details":{"mainDatabase":{"status":"up"},"dataDatabase":{"status":"up"}},"timestamp":"..."}` |
| `GET /api/sessions` sin clave | `401` `{"message":"API key is required"}` |
| `GET /api/webhooks` sin clave | `401` `{"message":"API key is required"}` |
| `GET /api/auth/session` sin clave | `401` `{"message":"API key is required"}` |
| `GET /api/stats/overview` sin clave | `401` `{"message":"API key is required"}` |
| `GET /api/openapi.json` / `/api/docs` / `/api/swagger.json` | `404` (no Swagger público) |
| Headers observados | `Server: nginx/1.28.3` |

Conclusión: la instancia es OpenWA (NestJS) y no el API antiguo asumido por el cliente local.

### 2.3 Contrato OpenWA verificado (documentación oficial v0.36.0)

Fuente: `rmyndharis/OpenWA` (`main`, `package.json` versión `0.36.0`, docs `06-api-specification.md` / `04-security-design.md`).

- Base URL: `http://<host>:2785/api` (en producción detrás de proxy, prefijo `/api` se mantiene).
- Autenticación: header `X-API-Key: <key>` (también acepta `Authorization: Bearer <key>` en REST; `X-API-Key` gana). No usar query param `apiKey`.
- Sesiones:
  - `POST /api/sessions` (crear)
  - `GET /api/sessions` (listar)
  - `GET /api/sessions/:sessionId`
  - `GET /api/sessions/:sessionId/status` (`sessionId`/`id` además de `status`)
  - `POST /api/sessions/:sessionId/stop|restart|logout`
- Envío:
  - `POST /api/sessions/:sessionId/messages/send-text`
  - Body: `{ chatId: "549...@c.us", text: "...", replyTo?, mentions? }`
  - Respuesta `201`: **aceptado/encolado por la sesión**, no entregado.
  - `GET /api/sessions/:sessionId/messages/:chatId` y `/messages/:chatId/:messageId` para consultar estado.
- Media (capacidad disponible, no obligatoria en fase inicial):
  - `POST /api/sessions/:sessionId/messages/send-image|send-video|send-audio|send-document` (`multipart/form-data`, campo `file`, `chatId`, `caption` según tipo).
- Webhooks:
  - `POST /api/sessions/:sessionId/webhooks` body `{url, events, secret?, headers?, filters?, retryCount?}`
  - `GET/PUT/DELETE /api/sessions/:sessionId/webhooks/:id`
  - `POST /api/sessions/:sessionId/webhooks/:id/test`
  - `GET /api/webhooks` (operador), `GET/POST /api/webhooks/delivery-failures...` (admin).
  - `secret` y `headers` son write-only; nunca se devuelven por lectura/export.
  - Validaciones: secret min 16 / max 255; eventos válidos + `*`; `message.receipt` no entra por `*`.
- Firma/seguridad de entrega:
  - Header: `X-OpenWA-Signature: sha256=<hex>` (solo si hay secret).
  - HMAC-SHA256 sobre el **raw JSON body** (bytes exactos enviados), no sobre JSON re-serializado.
  - Verificar con comparación en tiempo constante.
  - Headers relevantes: `X-OpenWA-Event`, `X-OpenWA-Idempotency-Key`, `X-OpenWA-Delivery-Id`, `X-OpenWA-Retry-Count`, `X-OpenWA-Signature`. Los headers son metadata **no firmada**; rutear/deduplicar por campos del body verificado.
  - Semántica **at-least-once**: puede haber duplicados/reintentos/replay tras crash.
  - Idempotency key: estable entre reintentos del mismo evento; derivada por tipo de evento y sufijada por `webhookId`.
- Eventos confirmados (catálogo): `message.received`, `message.sent`, `message.ack`, `message.receipt` (opt-in, no incluido por `*`), `message.failed`, `message.revoked`, `message.reaction`, `message.edited`, `session.qr`, `session.authenticated`, `session.disconnected`, `session.reconnect_loop`, `session.status`, `group.join|leave|update|join_request`, `call.received|accepted|rejected|missed`, `presence.update`, `event.response`, `poll.vote`, `status.received`.
- Payload `message.received`/`message.sent` (campos útiles): `id`, `from`, `to`, `body`, `type`, `timestamp` (epoch seconds), `isGroup`, `kind`, `fromMe`, `chatId`, `media`, `contact`, `senderPhone` (solo si opt-in), etc.

Implicancia: la firma de OpenWA es compatible con verificación HMAC propia en PHP (no dependemos del gateway para validar autenticidad).

### 2.4 FreeScout real (`/var/www/html/uriarte.ar/freescout`)

Evidencia obtenida por SSH/comandos (solo lectura):

| Ítem | Valor |
|---|---|
| Versión FreeScout | `1.8.254` (`config/app.php`) |
| Framework | Laravel `5.5.40` (`php artisan --version`) |
| URL | `https://soporte.uriarte.ar` |
| DB | MySQL (`DB_CONNECTION=mysql`, host local, db `freescout`) |
| Zona horaria | `America/Argentina/Buenos_Aires` |
| Módulos instalados | `OrigenSaludSso` (`active=1`, alias `origensaludsso`) |
| Variables Origen SSO | presentes (`ORIGEN_SSO_*`), sin valores expuestos |
| Variables WhatsApp/OpenWA en FreeScout | no hay nombres `WHATSAPP_*` / `OPENWA_*` |
| Tablas relevantes | `conversations`, `threads`, `customers`, `customer_channel`, `mailboxes`, `users`, `origen_sso_identities` existen |
| Buzón existente | `1 | Soporte Origen Salud | soporte@origen.ar` |
| Usuarios | `1 | Luis Angel Uriarte | luis.uriarte@gmail.com | role=2 | status=1` |
| Cron/worker | `php artisan queue:work` activo como `www-data` (colas `emails,default,...`); `systemctl is-active freescout/freescout-queue` = inactive; `crontab -l | grep artisan` sin salida |
| Conectividad saliente | `api.origen.ar/health=200`, `med.origen.ar=302`, `wa.origen.ar/api/health=200` |
| Rutas artisan | `php artisan route:list --path=origen` falló con `RouteListCommand.php` “Trying to access array offset on null” (hallazgo de diagnóstico, no bloqueante para operación web) |

Observaciones de esquema FreeScout (MySQL, real):
- `conversations` incluye `channel`, `channel_id`, `source_via`, `source_type`, `type`, `mailbox_id`, `customer_id`, `meta`, `imported`, `state`, `status`.
- `threads` incluye `type`, `source_via`, `source_type`, `customer_id`, `created_by_user_id`, `body`, `to/cc/bcc`, `meta`, `imported`, `state`.
- `customer_channel` existe (`id, customer_id, channel, channel_id`).

## 3. Hallazgos de compatibilidad / brechas

### 3.1 Cliente OpenWA actual (Origen) — incompatible con OpenWA v0.36.0

| Aspecto | Implementación actual | Contrato OpenWA v0.36.0 real | Acción |
|---|---|---|---|
| Config base URL | `OPENWA_API_URL` | se pide `OPENWA_BASE_URL`; API real bajo `${base}/api` | Mantener compatibilidad legacy y agregar `OPENWA_BASE_URL` |
| Health | `GET /health` | `GET /api/health` | Cambiar |
| Envío texto | `POST /api/messages/sendText` | `POST /api/sessions/{sessionId}/messages/send-text` | Cambiar |
| Payload | `{to, content, options}` | `{chatId, text, replyTo?, mentions?}` | Cambiar |
| Identidad sesión | header `X-Session-Id` | `sessionId` en path | Cambiar |
| Destino | `numero@c.us` (manual) | `chatId` (`phone@c.us` o `group@g.us`) | Normalizar a `chatId` |
| Semántica | asume envío ok | `201` = aceptado, no entregado | Modelar estado |
| Lectura estado | no existe | `GET /sessions/{id}/messages...`, webhooks `message.ack/sent/failed` | Implementar |
| Webhooks | no existe | CRUD + test + firma HMAC | Implementar |

### 3.2 FreeScout

- No se puede usar módulo comercial API & Webhooks (restricción del proyecto y además no instalado).
- Se debe usar módulo propio. Patrón existente `OrigenSaludSso` es válido: `module.json`, `ServiceProvider`, `start.php`/routes, config env, migraciones, vistas, HMAC server-to-server.
- Para evitar correo al cliente al responder una conversación WhatsApp, hay que enganchar:
  - `conversation.skip_send_reply_to_customer` => `true` para conversaciones WhatsApp.
  - `chat_conversation.send_reply` => enviar a OpenWA (Origen como intermediario o servicio interno del módulo).
- Para ingesta entrante, el módulo debe exponer endpoint interno/seguro (HMAC Origen↔FreeScout) que cree/actualice conversación y thread.
- FreeScout corre en MySQL: migraciones del módulo deben ser compatibles con MySQL/Laravel 5.5 (como la existente).

### 3.3 Configuración / seguridad

- `.env.example` ya tiene claves OpenWA antiguas; hay que **agregar** las nuevas solicitadas sin romper compatibilidad y sin duplicar confusamente.
- No hay `.env` local en workspace (correcto). No se deben tocar `.env` reales.
- Secretos: API key OpenWA, session id, webhook secrets y shared secret FreeScout solo en `.env`/secret manager del servidor.
- Logs: prohibido registrar cuerpos completos con datos sensibles, secretos, tokens, firmas o payloads crudos innecesarios.

## 4. Contrato objetivo propuesto (Origen)

### 4.1 Variables de entorno (nuevas, sin romper existentes)

Mantener existentes (`OPENWA_API_URL`, `OPENWA_API_KEY`, `OPENWA_SESSION_ID`, `OPENWA_TIMEOUT`, `WHATSAPP_NOTIFY_TO`) por compatibilidad temporal.

Agregar:
```env
# OpenWA (contrato v0.36.0)
OPENWA_ENABLED=false
OPENWA_BASE_URL=
OPENWA_SESSION_ID=
OPENWA_API_KEY=
OPENWA_WEBHOOK_SECRET=
OPENWA_TIMEOUT=10
OPENWA_VERIFY_TLS=true

# FreeScout WhatsApp (Origen -> FreeScout)
FREESCOUT_WHATSAPP_ENABLED=false
FREESCOUT_WHATSAPP_BASE_URL=https://soporte.uriarte.ar
FREESCOUT_WHATSAPP_SHARED_SECRET=
FREESCOUT_WHATSAPP_MAILBOX_ID=1
FREESCOUT_WHATSAPP_DEFAULT_USER_ID=
FREESCOUT_WHATSAPP_WEBHOOK_PATH=/origen-whatsapp/inbound
FREESCOUT_WHATSAPP_TIMEOUT=10
```

Reglas:
- `OPENWA_BASE_URL` puede ser `https://wa.origen.ar` (el cliente agregará `/api`).
- Si `OPENWA_BASE_URL` está vacío, se puede usar `OPENWA_API_URL` como fallback legacy.
- `FREESCOUT_WHATSAPP_MAILBOX_ID=1` por decisión (buzón soporte existente).

### 4.2 Endpoints internos/externos (propuestos)

Origen (API, autenticados por secreto/HMAC o token de webhook):
- `POST /v1/integrations/openwa/webhook` (receptor OpenWA; valida firma HMAC raw body + idempotencia + timestamp de tolerancia).
- `POST /v1/integrations/freescout/whatsapp/outbound` (opcional interno; recepción de evento de envío desde módulo FreeScout si se usa modo callback). 

FreeScout módulo (rutas bajo prefijo propio, sin colisión con SSO):
- `POST /origen-whatsapp/inbound` (Origen -> FreeScout, HMAC server-to-server).
- `POST /origen-whatsapp/status` (Origen -> FreeScout, actualización de estado de entrega; HMAC).
- `GET /origen-whatsapp/health` (solo diagnóstico local/autenticado o mínimo; sin secretos).

Todas las rutas sensibles: POST, JSON, sin secretos en URL, validación de timestamp/nonce/firma.

## 5. Mapeo de datos mínimo

### 5.1 Identidad WhatsApp

- Clave técnica: número normalizado en E.164 (ej. `54911...`) y `chatId` OpenWA (`54911...@c.us`).
- No usar nombre visible de WhatsApp como identificador.
- Asociación a cliente/organización: por teléfono normalizado en tablas de Origen (regla ya definida). Si hay múltiples coincidencias: no asociar automáticamente; crear/adjuntar conversación sin organización y registrar para asociación manual.

### 5.2 Mapeo FreeScout

- `customer`: por email técnico sintético estable o por teléfono/canal; preferir resolver/crear cliente con email real si existe match Origen, y enlazar canal WhatsApp en `customer_channel` (`channel='whatsapp'`, `channel_id=<telefono_e164_o_chatId_normalizado>`).
- `conversation`:
  - `mailbox_id = FREESCOUT_WHATSAPP_MAILBOX_ID` (1).
  - `type = TYPE_CHAT` (o constante equivalente en FS 1.8.254) para evitar semántica email.
  - `channel = 'wa'`/`'whatsapp'` (código corto consistente) y `channel_id = <chatId o número>`.
  - `source_via = Conversation::PERSON_CUSTOMER` para inbound; `source_type = Thread::SOURCE_TYPE_API`.
  - `customer_email`: email del customer resuelto (FreeScout lo usa en varias rutas); si no hay email real, usar email técnico controlado `wa+<e164>@whatsapp.origen.local` solo como identificador interno (sin envío).
  - estado inicial: activo/pendiente según política; sin asignación automática.
- `thread` inbound:
  - `type = Thread::TYPE_CUSTOMER`, `body` = texto, `source_via = customer`, `source_type = API`, `created_by_customer_id`.
- `thread` outbound (agente responde desde FreeScout):
  - crear como mensaje de usuario/agente (`TYPE_MESSAGE`) y además registrar resultado de envío OpenWA en metadatos/auditoría.

### 5.3 Idempotencia / deduplicación

Tabla propuesta en Origen (PostgreSQL, esquema `os_admin` o `os_integration`): `os_admin.whatsapp_message_events` (nombre tentativo, definir en DDL de fase 5) con unique por:
- `provider='openwa'`, `provider_event_id` o `idempotency_key` del body verificado.
- para outbound: `freescout_thread_id`/`origen_message_id` + hash de contenido/destino.

Regla: si ya existe evento procesado => responder 200 OK idempotente, sin duplicar hilo.

## 6. Flujo propuesto

### 6.1 Entrante (WhatsApp -> cliente)

1. OpenWA recibe mensaje y dispara webhook `message.received` a Origen.
2. Origen valida HMAC (`X-OpenWA-Signature`) sobre raw body, valida estructura y ventana de replay (timestamp del body + tolerancia).
3. Origen deduplica por `idempotencyKey`/evento.
4. Origen normaliza teléfono/chatId; busca match de organización/contacto en DB.
5. Origen registra evento inbound (pendiente/procesado) y llama a FreeScout módulo (`/origen-whatsapp/inbound`) con payload mínimo firmado.
6. Módulo FreeScout resuelve/crea customer + customer_channel; busca conversación WhatsApp abierta para ese número/buzón.
7. Si hay una abierta: agrega thread. Si no: crea conversación. Si hay ambigüedad: no mezcla; crea/deriva según regla segura y marca para revisión.
8. Responder 200 rápido a OpenWA; errores internos con retry controlado.

### 6.2 Saliente (agente responde en FreeScout -> WhatsApp)

1. Agente responde en conversación WhatsApp en FreeScout.
2. Hook del módulo (`chat_conversation.send_reply` / acción de hilo creado) detecta conversación WhatsApp.
3. Módulo envía a Origen endpoint interno firmado (o Origen llama a OpenWA directamente desde servicio local si se elige modo centralizado; decisión recomendada: **Origen centraliza OpenWA** para no poner API key en FreeScout).
4. Origen valida origen (FreeScout HMAC), deduplica por thread/conversation+hash, envía `send-text` a OpenWA.
5. Origen devuelve estado `accepted` con id de mensaje OpenWA; FreeScout guarda metadata/nota de sistema.
6. Webhooks `message.sent|ack|failed` actualizan estado en Origen y opcionalmente en FreeScout (sin marcar delivered antes de tiempo).

## 7. Riesgos y controles

| Riesgo | Impacto | Control |
|---|---|---|
| Duplicado de webhooks (at-least-once) | Mensajes/hilos duplicados | Idempotencia por `idempotencyKey` + unique DB |
| Firma inválida / replay | Inyección de eventos falsos | HMAC raw body + comparación constante + timestamp tolerance + logs de auditoría |
| Contrato OpenWA mal asumido | Envío/recepción rota | Usar solo endpoints verificados v0.36.0; pruebas de contrato |
| Cliente OpenWA viejo activo | Fallo silencioso o doble implementación | Encapsular nuevo cliente y adaptar `notify()` legacy como wrapper |
| Asociación errónea por nombre | PII cruzada | Prohibido; solo teléfono normalizado; ambigüedad => manual |
| Conversación mezclada | Respuestas a cliente incorrecto | Búsqueda por canal+chatId+buzón+estado; lock/transacción |
| Marcar entregado prematuramente | Estado falso | Separar `accepted/sent/delivered/read/failed` |
| Exposición de secretos | Compromiso integración | Solo `.env` servidor; nunca front/log/respuesta |
| FreeScout route:list con error | Diagnóstico CLI incompleto | No bloqueante; usar evidencia DB/rutas código; investigar aparte |
| Worker/cron FS inconsistente | Retries/notificaciones demoradas | Verificar `schedule:run` cron; documentar; no cambiar sin autorización |
| Nginx bloquea `/api` en med | Webhook inaccesible | Exponer receptor en `api.origen.ar` |

## 8. Decisiones confirmadas

- Buzón FreeScout destino: **existente** (`1 - Soporte Origen Salud <soporte@origen.ar>`).
- Asignación automática: **no** (queda sin asignar).
- Origen Salud actúa como intermediario; FreeScout es bandeja de atención.
- No core de FreeScout / no core OpenWA / no módulo comercial FreeScout.

## 9. Pendientes que requieren dato del servidor/operación (antes de Fase 2+)

1. Confirmar versión exacta de OpenWA instalada en `wa.origen.ar` (paquete/imagen/contenedor) y su `sessionId` real a usar. (Contrato ya verificado contra docs v0.36.0; falta confirmación operativa de instancia).
2. Confirmar ruta de despliegue de FreeScout en entorno objetivo usado por soporte (ya confirmada: `/var/www/html/uriarte.ar/freescout`).
3. Confirmar si existe cron `schedule:run` para FreeScout (no visible en crontab del root; worker queue sí está activo).
4. Definir/confirmar el email técnico para clientes WhatsApp sin email real (si se usará estrategia de email sintético) y política de privacidad asociada.
5. Confirmar si la instancia OpenWA usa `WEBHOOK_REQUIRE_SIGNATURE`/configuración global y si `message.receipt` se desea (no incluido en `*`).
6. Obtener/confirmar credenciales de prueba (API key OpenWA, sessionId) por canal seguro fuera del repo para pruebas de integración.

## 10. Criterio de salida de Fase 1

Fase 1 se considera completa para diseño: contratos OpenWA y puntos de extensión FreeScout verificados; riesgos y mapeos documentados. La implementación puede iniciar en Fase 2 con cambios acotados y reversibles, manteniendo compatibilidad y sin exponer secretos.