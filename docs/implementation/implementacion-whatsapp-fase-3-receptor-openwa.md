# Implementación WhatsApp Fase 3 — Receptor de webhooks de OpenWA

Fecha: 2026-12-07  
Estado: receptor implementado y probado con pruebas unitarias/de contrato (sin
despliegue, sin webhook real disparado desde OpenWA)  
Referencia: `docs/audit/auditoria-integracion-whatsapp-openwa-freescout.md`  
Antecedente: `docs/implementation/implementacion-whatsapp-fase-2.md`

## 1. Objetivo

Cerrar el circuito mínimo de entrada para que OpenWA pueda entregar eventos en
Origen Salud y el botón **Probar** del webhook deje de devolver 404:

```
OpenWA --POST firmado--> api.origen.ar/v1/integrations/openwa/webhook
```

Esta fase **solo acepta y deduplica** eventos. No crea conversaciones, no
escribe en base de datos, no llama a FreeScout y no envía mensajes. La
persistencia y la creación de conversaciones siguen siendo una fase posterior.

## 2. Endpoint

| Propiedad | Valor |
|---|---|
| Método | `POST` (otros métodos: `405`) |
| Ruta | `/v1/integrations/openwa/webhook` |
| Autenticación | HMAC-SHA256 del cuerpo crudo, no API Key B2B |
| Respuesta aceptada | `202 Accepted` (primera entrega) |
| Respuesta duplicada | `200 OK` con `"status":"duplicate"` |
| Persistencia | Ninguna |

La ruta se evalúa en `api/index.php` **antes** del bloque que exige API Key para
`/v1/*`. No se relaja la autenticación del resto de la API.

## 3. Firma

OpenWA envía:

```text
X-OpenWA-Signature: sha256=<hex>
```

El digest es `HMAC-SHA256(secreto, bytes exactos del cuerpo)`. El receptor:

1. Lee el cuerpo crudo desde `php://input` (`Request::rawBody()`).
2. Exige el prefijo `sha256=` y 64 caracteres hexadecimales.
3. Compara con `hash_equals` (tiempo constante).
4. Nunca usa `X-OpenWA-Event` ni `X-OpenWA-Idempotency-Key` como fuente de
   verdad: esos headers no están firmados. El evento y la clave se leen del
   JSON ya verificado.

No se valida la frescura del `timestamp` del cuerpo: OpenWA reintenta entregas
antiguas y la deduplicación por `idempotencyKey` evita reprocesos.

## 4. Validaciones y códigos

El orden es deliberado: tamaño, firma, JSON y contrato. Nunca se parsea un
cuerpo no autenticado.

| Condición | HTTP | `error` |
|---|---|---|
| `OPENWA_WEBHOOK_ENABLED=false` | 503 | `integration_disabled` |
| `OPENWA_WEBHOOK_SECRET` vacío | 503 | `integration_misconfigured` |
| `Content-Type` distinto de `application/json` | 415 | `unsupported_media_type` |
| Cuerpo mayor a `OPENWA_WEBHOOK_MAX_BYTES` | 413 | `payload_too_large` |
| Firma ausente, mal formada o incorrecta | 401 | `invalid_signature` |
| Cuerpo no JSON o JSON que no es objeto | 400 | `invalid_json` |
| `event` inválido, falta `idempotencyKey` o campo opcional mal tipado | 400 | `invalid_payload` |
| Almacén de idempotencia no disponible | 503 | `temporarily_unavailable` |
| Primera entrega válida | 202 | — |
| Entrega repetida (misma `event` + `idempotencyKey`) | 200 | — |

`Content-Type` vacío se tolera porque algunos proxies lo eliminan; la firma
sigue siendo la autoridad y el cuerpo debe ser un objeto JSON.

## 5. Idempotencia

OpenWA entrega con semántica *at-least-once*. El receptor usa
`api/services/WebhookIdempotencyStore.php`:

- Reclama la clave `event + "\0" + idempotencyKey` con `fopen(..., 'x')`, que
  es atómico.
- Guarda solo el timestamp Unix dentro de un archivo cuyo nombre es el hash
  SHA-256 de la clave. **No guarda contenido de mensajes ni teléfonos.**
- TTL configurable (`OPENWA_WEBHOOK_IDEMPOTENCY_TTL`, por defecto 24 h).
- Poda probabilística de archivos vencidos.
- Ante un fallo del almacén responde 503 para que OpenWA reintente; no acepta
  el evento sin deduplicar.

Directorio por defecto: `<raíz del proyecto>/var/openwa-webhook`, fuera del
DocumentRoot de `api.origen.ar`, creado con permisos `0700`.

## 6. Variables de entorno

Se reutiliza el bloque `OPENWA_*` existente:

```dotenv
OPENWA_WEBHOOK_SECRET=          # mismo valor configurado en el webhook de OpenWA
OPENWA_WEBHOOK_ENABLED=true
OPENWA_WEBHOOK_MAX_BYTES=1048576
OPENWA_WEBHOOK_IDEMPOTENCY_TTL=86400
# OPENWA_WEBHOOK_IDEMPOTENCY_DIR=   # opcional; por defecto <raíz>/var/openwa-webhook
```

`OPENWA_WEBHOOK_SECRET` es distinto de `FREESCOUT_WHATSAPP_SHARED_SECRET` /
`ORIGEN_WHATSAPP_SHARED_SECRET` y no debe reutilizarse.

## 7. Operación

1. Confirmar que existe **un solo** webhook activo por sesión apuntando a
   `https://api.origen.ar/v1/integrations/openwa/webhook`. Si hay duplicados,
   cada evento se entrega dos veces (la deduplicación lo absorbe, pero
   desperdicia entregas).
2. Verificar que el secreto del webhook coincide con `OPENWA_WEBHOOK_SECRET`.
3. Probar la entrega:

```bash
curl -i -s -X POST \
  "https://wa.origen.ar/api/sessions/TU_SESSION_ID/webhooks/TU_WEBHOOK_ID/test" \
  -H "X-API-Key: TU_API_KEY"
```

Resultado esperado: `202` en el receptor y `lastTriggeredAt` poblado en OpenWA.

4. Observar el rechazo de firmas inválidas en el log de la API. No se registran
   cuerpos, teléfonos ni secretos.

## 8. Pruebas

La suite `php tests/run.php` cubre WA-48 a WA-61:

- aceptación de un evento firmado con 202;
- firma incorrecta, ausente o sin prefijo `sha256=`;
- JSON inválido y JSON que no es objeto;
- cuerpo demasiado grande;
- evento o `idempotencyKey` inválidos;
- deduplicación de una entrega repetida;
- evento `test` del botón Probar;
- falla cerrada sin secreto o deshabilitado;
- `Content-Type` no JSON;
- orden de la ruta respecto de la API Key;
- ausencia de persistencia y de credenciales en el receptor;
- variables documentadas en `.env.example`.

Resultado local real:

```text
OK: 4439 comprobaciones.
```

**Alcance de la prueba:** unitaria/de contrato e inspección de fuentes. No se
disparó un webhook real desde OpenWA ni se levantó el endpoint en producción
durante esta fase.

## 9. Límites conocidos

- No hay persistencia de eventos: si el proceso falla después del 202, el
  evento se pierde. La outbox/reintentos persistentes corresponden a la fase de
  integración con FreeScout.
- La deduplicación es local al servidor que atiende la petición; en un
  despliegue multi-nodo con almacenamiento no compartido habría que moverla a
  un almacén común.
- El cuerpo del evento no se reenvía todavía al módulo
  `OrigenSaludWhatsApp`.
- No se procesan `message.sent`, `message.ack`, `message.failed` ni
  `message.receipt`: se aceptan y deduplican, pero no se interpretan.
- No se tocó el core de FreeScout ni se ejecutaron migraciones o DDL.
