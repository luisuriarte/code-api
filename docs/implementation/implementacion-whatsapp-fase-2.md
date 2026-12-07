# Implementación WhatsApp Fase 2

Fecha: 2026-12-07  
Estado: Fase 2 implementada y probada localmente (sin despliegue, sin commit, sin envío real de mensajes)  
Referencia: `docs/audit/auditoria-integracion-whatsapp-openwa-freescout.md`

## 1. Objetivo de la fase

Dejar preparadas las piezas base de la integración bidireccional:

```
WhatsApp <-> OpenWA <-> Origen Salud <-> módulo OrigenSaludWhatsApp <-> FreeScout
```

Origen Salud es el intermediario obligatorio. FreeScout no recibe credenciales
de OpenWA ni llama directamente a OpenWA. Esta fase **no** procesa mensajes de
punta a punta: valida, prepara eventos y deja contratos verificables para las
fases siguientes.

## 2. Alcance real entregado

### 2.1 Configuración y cliente OpenWA (Origen)

- `portal/Config.php::openWa()` actualizado al contrato real de OpenWA v0.36.0.
  - `OPENWA_BASE_URL` tiene precedencia sobre `OPENWA_API_URL` (legacy).
  - La base se normaliza sin `/api`; el cliente agrega el prefijo.
  - Si `OPENWA_ENABLED` no está definido, se mantiene el comportamiento legacy:
    habilitado solo con URL, API key y sesión.
  - `OPENWA_TIMEOUT` se acota entre 2 y 60 segundos.
  - `OPENWA_VERIFY_TLS` se expone como booleano.
- `portal/Config.php::freeScoutWhatsApp()` agrega la configuración del gateway
  Origen -> FreeScout, derivando `status` y `health` del prefijo del webhook.
- `portal/Services/OpenWaClient.php` reescrito contra el contrato real:
  - `GET /api/health`
  - `GET /api/sessions/{sessionId}/status`
  - `POST /api/sessions/{sessionId}/messages/send-text`
  - Autenticación `X-API-Key`.
  - Payload `{chatId, text}`.
  - HTTP 201/2xx se interpreta como **aceptado**, nunca como entregado.
  - Métodos: `configured()`, `healthCheck()`, `getSessionStatus()`,
    `sendTextMessage()`, `normalizeChatId()`, `mapAckState()` y `notify()`
    como wrapper compatible con la notificación existente.
  - Errores normalizados: `openwa_disabled`, `openwa_not_configured`,
    `openwa_missing_api_key`, `openwa_missing_session`, `openwa_unreachable`,
    `openwa_unauthorized`, `openwa_session_not_found`, `openwa_rate_limited`,
    `openwa_rejected`, `openwa_invalid_*`.
- `portal/Services/HttpClient.php` acepta `verify_tls` sin cambiar el
  comportamiento por defecto (TLS verificado, sin redirecciones).
- `portal/Services/FreeScoutWhatsAppGateway.php` nuevo:
  - Firma HMAC-SHA256 con canónico
    `timestamp\nnonce\naudience\nrawBody`.
  - Cabeceras `X-Origen-Timestamp`, `X-Origen-Nonce`, `X-Origen-Audience`,
    `X-Origen-Signature` y `X-Origen-Event-Id`.
  - `sendInboundMessage()`, `updateMessageStatus()`, `healthCheck()`,
    `sendAuthenticatedRequest()`.
  - Timeout acotado, TLS obligatorio, sin redirecciones, errores normalizados.
  - Rechaza rutas no absolutas, `..`, métodos distintos de GET/POST y secretos
    menores a 32 caracteres.

### 2.2 Módulo FreeScout `OrigenSaludWhatsApp`

Creado en `tools/freescout/modules/OrigenSaludWhatsApp/` siguiendo el patrón
real de `OrigenSaludSso`, compatible con FreeScout 1.8.254 / Laravel 5.5.40.

- `module.json`, `start.php`, provider y configuración `origensaludwhatsapp`.
- Canal `whatsapp` registrado mediante `channels.list` y `channel.name`.
- Acceso administrativo en `menu.manage.append`.
- Endpoints:
  - `POST /origen-whatsapp/inbound`
  - `POST /origen-whatsapp/status`
  - `GET /origen-whatsapp/health`
  - `GET|POST /origen-whatsapp/admin/*` (web + auth + `roles: admin`)
- Validación entrante:
  - HMAC sobre el cuerpo crudo.
  - Ventana de timestamp configurable (120 s por defecto).
  - Audiencia `origen-whatsapp-v1`.
  - Nonce anti-replay en caché con TTL.
  - `event_id` único; replay de evento devuelve `200 duplicate`.
  - JSON objeto, tamaño máximo, `provider=openwa`, `direction=inbound`,
    `message_type=text`, teléfono E.164 y coincidencia con `chat_id`.
  - Grupos `@g.us` rechazados en esta fase.
  - Respuestas sin persistencia: `202 accepted`; la creación de conversaciones
    queda para la fase siguiente.
- Hook de respuestas de agente:
  - `chat_conversation.send_reply` recibe `[$conversation, $replies, $customer]`.
  - Se clasifica el primer hilo como respuesta pública únicamente si es
    `Thread::TYPE_MESSAGE`, `STATE_PUBLISHED`, no está vacío y no lleva la marca
    del propio módulo.
  - Se excluyen notas internas (`TYPE_NOTE`), mensajes de sistema/chat/line
    items, borradores y hilos originados por la integración.
  - Se genera un `event_id` único y se **prepara** el evento firmado. No se
    envía a Origen/OpenWA en esta fase.
- Filtro `conversation.skip_send_reply_to_customer`:
  - Verificado en el core: se evalúa **antes** de
    `chat_conversation.send_reply`; devolver `true` suprime ambos envíos.
  - El módulo nunca devuelve `true` para conversaciones WhatsApp de tipo chat.
  - Solo bloquea correo en conversaciones WhatsApp que no sean de tipo chat.
- Pantalla administrativa:
  - Activar/desactivar el canal.
  - Elegir buzón destino.
  - Ver si el secreto está configurado (sin mostrarlo).
  - Ver URLs de Origen, webhook y health.
  - Probar comunicación con Origen Salud.
  - Ver y limpiar errores recientes (sin textos, teléfonos ni secretos).
  - No permite activar sin secreto configurado.
- Sin migraciones, sin DROP/TRUNCATE y sin modificar el core de FreeScout.

## 3. Contrato de autenticación S2S

```
X-Origen-Timestamp: <unix seconds>
X-Origen-Nonce:     <32+ caracteres aleatorios>
X-Origen-Audience:  origen-whatsapp-v1
X-Origen-Signature: HMAC-SHA256 hex de:
                    timestamp + "\n" + nonce + "\n" + audience + "\n" + rawBody
```

- El cuerpo se firma en sus bytes exactos.
- El nonce se registra después de validar la firma, para que peticiones no
  auténticas no consuman nonces legítimos.
- La deduplicación de eventos usa caché en Fase 2; la persistente queda para la
  fase de almacenamiento.
- Si la caché no está disponible se falla cerrado.

## 4. Variables de entorno

### Origen Salud (`.env.example`)

```dotenv
OPENWA_ENABLED=false
OPENWA_BASE_URL=
OPENWA_API_KEY=
OPENWA_SESSION_ID=
OPENWA_WEBHOOK_SECRET=
OPENWA_TIMEOUT=10
OPENWA_VERIFY_TLS=true

# Legacy
OPENWA_API_URL=
WHATSAPP_NOTIFY_TO=

FREESCOUT_WHATSAPP_ENABLED=false
FREESCOUT_WHATSAPP_BASE_URL=
FREESCOUT_WHATSAPP_SHARED_SECRET=
FREESCOUT_WHATSAPP_MAILBOX_ID=1
FREESCOUT_WHATSAPP_DEFAULT_USER_ID=
FREESCOUT_WHATSAPP_WEBHOOK_PATH=/origen-whatsapp/inbound
FREESCOUT_WHATSAPP_TIMEOUT=10
```

No se agregaron valores reales ni se modificó ningún `.env`.

### FreeScout (`.env` del servidor)

```dotenv
ORIGEN_WHATSAPP_ENABLED=false
ORIGEN_WHATSAPP_BASE_URL=https://api.origen.ar
ORIGEN_WHATSAPP_SHARED_SECRET=
ORIGEN_WHATSAPP_TIMEOUT=10
ORIGEN_WHATSAPP_TIMESTAMP_WINDOW=120
ORIGEN_WHATSAPP_MAX_BODY_BYTES=65536
ORIGEN_WHATSAPP_MAILBOX_ID=1
ORIGEN_WHATSAPP_OUTBOUND_PATH=/integrations/freescout/whatsapp/outbound
```

El secreto compartido debe ser el mismo valor en ambos servidores. FreeScout no
tiene ninguna variable `OPENWA_*`.

## 5. Archivos creados y modificados

### Modificados

- `portal/Config.php`
- `portal/Services/HttpClient.php`
- `portal/Services/OpenWaClient.php`
- `.env.example`
- `tests/run.php`

### Creados

- `portal/Services/FreeScoutWhatsAppGateway.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/module.json`
- `tools/freescout/modules/OrigenSaludWhatsApp/start.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Config/config.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Providers/OrigenSaludWhatsAppServiceProvider.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Routes/web.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Http/Controllers/InboundController.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Http/Controllers/AdminController.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Services/InboundRequestValidator.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Services/ReplyClassifier.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Services/ReplyHook.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Services/AgentReplyService.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Services/OrigenClient.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Services/Settings.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Services/Diagnostics.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Support/Signature.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Support/Phone.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Support/EventId.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Support/CurlTransport.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Resources/views/menu.blade.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/Resources/views/admin.blade.php`
- `tools/freescout/modules/OrigenSaludWhatsApp/README.md`
- `docs/implementation/implementacion-whatsapp-fase-2.md`

## 6. Hooks verificados

| Hook | Firma / momento | Uso en el módulo |
|---|---|---|
| `channels.list` | `filter($channels)` | Registra `whatsapp` en `CustomerChannel`. |
| `channel.name` | `filter($name, $channel)` | Devuelve el nombre visible `WhatsApp`. |
| `menu.manage.append` | `action()` | Enlace a la pantalla admin. |
| `chat_conversation.send_reply` | `action($conversation, $replies, $customer)` diferido | Detecta y prepara respuesta pública de agente. |
| `conversation.skip_send_reply_to_customer` | `filter($skip, $conversation, $replies)` antes del hook chat | Defensa para conversaciones WhatsApp no-chat. |

Se confirmó en el core que `conversation.skip_send_reply_to_customer` se evalúa
antes de `chat_conversation.send_reply`; por eso no se devuelve `true` para
conversaciones WhatsApp de tipo chat.

## 7. Endpoints

| Método | Ruta | Autenticación | Fase 2 |
|---|---|---|---|
| POST | `/origen-whatsapp/inbound` | HMAC | Valida y responde 202/200; no persiste. |
| POST | `/origen-whatsapp/status` | HMAC | Valida estado y responde 202; no persiste. |
| GET | `/origen-whatsapp/health` | HMAC (cuerpo vacío) | Devuelve estado del módulo. |
| GET | `/origen-whatsapp/admin` | web + auth + admin | Configuración y estado. |
| POST | `/origen-whatsapp/admin/save` | web + auth + admin | Guarda enabled/buzón. |
| POST | `/origen-whatsapp/admin/test` | web + auth + admin | Prueba salud de Origen. |
| POST | `/origen-whatsapp/admin/clear-errors` | web + auth + admin | Limpia diagnósticos. |

## 8. Pruebas

Archivo: `tests/run.php`  
Comando: `php tests/run.php`

Cobertura agregada (sin mensajes reales ni webhooks reales):

- Precedencia y normalización de configuración OpenWA.
- Modo legacy y deshabilitado explícito.
- Configuración del gateway FreeScout y rutas derivadas.
- OpenWA: health, sesión, envío, 201 como aceptado, 401, 500, timeout, API key
  ausente, normalización de chatIds y estados `ack`.
- Gateway: HMAC sobre cuerpo exacto, health con cuerpo vacío, estados, payload
  incompleto, timeout/401/409/413/422/429/500, rutas y métodos inválidos, secreto
  corto.
- Módulo: firma canónica, teléfonos, IDs de evento, clasificación de notas,
  mensajes de sistema, borradores y mensajes del módulo.
- Endpoint: firma correcta/incorrecta, timestamp vencido, audiencia incorrecta,
  replay de nonce, `event_id` duplicado, JSON inválido, tamaño excesivo,
  teléfono/chatId inconsistentes, grupos, tipo no soportado, integración
  deshabilitada y secreto ausente.
- Source guards: endpoints reales de OpenWA, ausencia de credenciales/llamadas a
  OpenWA dentro del módulo, hooks y roles, admin sin secretos, `.env.example`
  completo y documentación presente.

Resultado de la última ejecución:

```
OK: 4425 comprobaciones.
```

## 9. Problemas y límites conocidos

- No se ejecutó integración contra un FreeScout vivo ni contra OpenWA real: las
  pruebas son unitarias/de contrato y de inspección de fuentes.
- El endpoint entrante no crea conversaciones ni clientes en Fase 2.
- El evento saliente se prepara y se registra, pero no se envía.
- La deduplicación persistente y la resolución de cliente por teléfono quedan
  para la fase de persistencia.
- El hook entrega los hilos más recientes y ya excluye notas; la distinción
  definitiva entre una respuesta y una nota posterior requiere persistencia
  (Fase 3).
- `route:list` en FreeScout falla por un problema preexistente del core
  (`RouteListCommand.php line 128`); no se modificó el core.
- Sigue pendiente confirmar el `sessionId` real de OpenWA y obtener las
  credenciales por canal seguro.
- Sigue pendiente decidir la política de email técnico para contactos WhatsApp
  sin email real y si se suscribe `message.receipt`.

## 10. Pendientes para Fase 3

1. Definir y aplicar el contrato de datos persistente (eventos, mensajes,
   estados, deduplicación, relaciones con conversaciones/hilos).
2. Crear o asociar cliente y conversación WhatsApp a partir de un inbound
   válido, usando el buzón configurado y sin asignar automáticamente.
3. Resolver clientes por teléfono normalizado y derivar ambigüedades a
   asociación manual.
4. Implementar el envío real del evento saliente hacia Origen Salud y el
   procesamiento de estados.
5. Definir la política de email técnico para clientes sin correo.
6. Implementar cola, reintentos y observabilidad persistentes.
7. Probar contra FreeScout y OpenWA reales en un entorno controlado.
8. Evaluar la suscripción a `message.receipt` en OpenWA.

## 11. Estado de despliegue

No se hizo commit, push ni deploy. No se modificó el core de FreeScout ni se
ejecutaron migraciones o DDL.

## 12. Actualización: receptor de Fase 3

Con posterioridad a esta fase se implementó el receptor mínimo
`POST /v1/integrations/openwa/webhook` en `api.origen.ar` (firma HMAC,
idempotencia y respuesta 202, sin persistencia). Ver
`docs/implementation/implementacion-whatsapp-fase-3-receptor-openwa.md`.

El receptor no cambia el alcance de Fase 2: el módulo FreeScout sigue sin
procesar mensajes de punta a punta y el hook saliente sigue sin enviar a
OpenWA.
