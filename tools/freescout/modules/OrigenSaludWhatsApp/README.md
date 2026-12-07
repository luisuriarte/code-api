# Módulo FreeScout: OrigenSaludWhatsApp

Canal WhatsApp para FreeScout a través de **Origen Salud**, que actúa como
intermediario con OpenWA. FreeScout no conoce ni almacena credenciales de
OpenWA: no hay API Key, Session ID ni Webhook Secret de OpenWA en este módulo,
en su base de datos ni en su `.env`.

## Arquitectura

```
WhatsApp  <->  OpenWA  <->  Origen Salud  <->  módulo OrigenSaludWhatsApp  <->  FreeScout
```

- **Entrante:** `OpenWA -> Origen Salud -> POST /origen-whatsapp/inbound`.
- **Saliente:** `FreeScout (chat_conversation.send_reply) -> Origen Salud ->
  OpenWA -> WhatsApp`.
- **Estados:** `Origen Salud -> POST /origen-whatsapp/status`.
- **Salud:** `Origen Salud -> GET /origen-whatsapp/health`.

La autenticidad se valida servidor-a-servidor con HMAC-SHA256; no se confía en
cabeceras que no estén firmadas.

## Alcance de esta versión (Fase 2)

Implementado y verificable:

- Registro del canal `whatsapp` en `CustomerChannel` (`channels.list` y
  `channel.name`).
- Pantalla administrativa para activar/desactivar, elegir buzón, probar la
  comunicación con Origen Salud y ver/limpiar errores recientes.
- `POST /origen-whatsapp/inbound`: valida firma, ventana de tiempo, audiencia,
  nonce anti-replay, `event_id`, JSON, tamaño máximo, teléfono/chatId y tipo de
  mensaje. Responde 202 sin persistir conversaciones.
- `POST /origen-whatsapp/status`: valida firma y el estado recibido; responde
  202 sin persistir.
- `GET /origen-whatsapp/health`: valida firma (cuerpo vacío) y devuelve estado.
- Hook `chat_conversation.send_reply`: detecta la respuesta pública del agente,
  excluye notas internas, mensajes de sistema y mensajes originados por el
  propio módulo, genera un `event_id` único y **prepara** el evento firmado.
- Filtro defensivo `conversation.skip_send_reply_to_customer`: nunca devuelve
  `true` para conversaciones WhatsApp de tipo chat (eso suprimiría también el
  envío por WhatsApp); solo evita correo en conversaciones WhatsApp que no sean
  de tipo chat.

No incluido en esta fase:

- Crear conversaciones, hilos o clientes a partir de un entrante.
- Enviar el evento saliente a Origen Salud/OpenWA.
- Cola, reintentos y persistencia de deduplicación.
- Webhooks reales de OpenWA en Origen Salud.
- Migraciones de base de datos.
- Recepción de adjuntos o mensajes no textuales.

## Requisitos

- FreeScout 1.8.254 (Laravel 5.5.40, PHP de FreeScout).
- Módulo activo en **Manage > Modules**.
- `ORIGEN_WHATSAPP_SHARED_SECRET` de al menos 32 caracteres en el `.env` del
  servidor FreeScout. Debe ser **el mismo valor** que
  `FREESCOUT_WHATSAPP_SHARED_SECRET` en Origen Salud.
- Comunicación HTTPS entre Origen Salud y FreeScout.

## Variables de entorno (lado FreeScout)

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

- `ORIGEN_WHATSAPP_ENABLED` es el valor por defecto; la pantalla administrativa
  puede activarlo o desactivarlo en la tabla `options` de FreeScout.
- `ORIGEN_WHATSAPP_BASE_URL` es la API pública de Origen Salud, no la del portal
  ni la de OpenWA.
- `ORIGEN_WHATSAPP_OUTBOUND_PATH` se usará en la Fase 4; en Fase 2 el evento
  saliente solo se prepara y se registra en el log.
- No hay ninguna variable `OPENWA_*` en FreeScout.

## Contrato HMAC

Cabeceras:

```
X-Origen-Timestamp: <unix seconds>
X-Origen-Nonce:     <32+ caracteres aleatorios>
X-Origen-Audience:  origen-whatsapp-v1
X-Origen-Signature: <HMAC-SHA256 hex>
X-Origen-Event-Id:  <metadata opcional; no es fuente de verdad>
```

Canónico firmado:

```
timestamp + "\n" + nonce + "\n" + audience + "\n" + rawBody
```

La firma se calcula sobre los bytes exactos del cuerpo. La ventana de tiempo por
defecto es de 120 segundos. Los nonces y `event_id` se deduplican en caché con
TTL acotado; la deduplicación persistente llegará con la fase de persistencia.

## Payload entrante (Fase 2)

```json
{
  "event_id": "evt-...",
  "provider": "openwa",
  "direction": "inbound",
  "message_id": "wamid...",
  "chat_id": "5491123456789@c.us",
  "phone": "5491123456789",
  "sender_name": "Cliente",
  "message_type": "text",
  "text": "Hola",
  "timestamp": 1765000000
}
```

Reglas:

- `provider` debe ser `openwa`; `direction` debe ser `inbound`.
- `chat_id` debe ser `<dígitos>@c.us`. Los grupos `@g.us` se rechazan.
- `phone` debe ser E.164 sin `+` y coincidir con `chat_id`.
- `message_type` permitido: `text`.
- El texto debe tener entre 1 y 8000 caracteres.
- `event_id` único y acotado.

## Respuestas

| Situación | HTTP |
|---|---|
| Evento aceptado | `202` |
| Evento duplicado (`event_id` ya visto) | `200` |
| Firma/timestamp/audiencia inválidos | `401` / `403` |
| Replay de nonce | `409` |
| JSON o payload inválido | `400` / `422` |
| Cuerpo demasiado grande | `413` |
| Integración deshabilitada o mal configurada | `503` |

## Hooks de FreeScout usados

- `channels.list` / `channel.name`: registran el canal `whatsapp`.
- `chat_conversation.send_reply`: se dispara de forma diferida para
  conversaciones de tipo chat con `[$conversation, $replies, $customer]`.
- `conversation.skip_send_reply_to_customer`: se evalúa antes de
  `chat_conversation.send_reply`. Devolver `true` suprime ambos envíos, por eso
  el módulo nunca lo hace para conversaciones WhatsApp de tipo chat.
- `menu.manage.append`: agrega el acceso a la pantalla administrativa.

## Instalación

1. Copiar el directorio `OrigenSaludWhatsApp/` en
   `<freescout>/Modules/`.
2. Agregar las variables `ORIGEN_WHATSAPP_*` al `.env` del servidor FreeScout.
3. Ejecutar `php artisan config:clear` y, si corresponde, `php artisan cache:clear`.
4. Activar el módulo en **Manage > Modules**.
5. Entrar a **Manage > WhatsApp (Origen)**, seleccionar el buzón y activar el
   canal.
6. Probar la comunicación con Origen Salud desde la misma pantalla.

No se requieren migraciones ni cambios en el core de FreeScout.

## Seguridad

- Ningún secreto se escribe en la base de datos, en las vistas ni en los logs.
- Los diagnósticos guardan solo motivos, estados e identificadores opacos;
  nunca textos de mensajes, teléfonos, firmas, nonces ni secretos.
- Todas las peticiones S2S son HTTPS, con TLS verificado, sin redirecciones y
  con timeout acotado.
- El endpoint entrante no crea ni modifica datos en Fase 2.
- El módulo no llama directamente a OpenWA.

## Contrato de datos previsto (Fase 3)

La persistencia se definirá en la fase siguiente, sin migraciones definitivas en
esta entrega. Como mínimo deberá cubrir:

- `event_id` único por evento entrante y saliente.
- `message_id` de OpenWA y su estado (`accepted`, `sent`, `delivered`, `read`,
  `failed`).
- Relación con `conversation_id` y `thread_id` de FreeScout.
- Dirección (`inbound`/`outbound`) y huella del mensaje para deduplicar.
- Reintentos y errores normalizados.

## Pruebas

Las pruebas de Fase 2 viven en `tests/run.php` y no envían mensajes ni registran
webhooks reales. Cubren configuración, firma, replay, payloads inválidos,
normalización de teléfonos, clasificación de respuestas y protecciones de
seguridad del módulo.
