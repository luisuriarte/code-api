# Decisión comercial COM-02 — Notificaciones de Solicitud de Servicios

> **Estado: DECIDIDA el 2026-11-29 por el responsable del proyecto.**
> **Decisión: aceptar el comportamiento vigente como riesgo comercial.**
> No implica cambios de código, migración, despliegue ni autorización de nuevas
> operaciones. El asistente no ejecutó nada en el VPS.
> **Origen:** `docs/audit/informe-final.md:53,167` y
> `docs/audit/problemas-detectados.md:149-157` (COM-02, P1).

## 1. Comportamiento vigente verificado en el código

La solicitud se persiste **antes** de enviar correos
(`portal/Services/ServiceRequestService.php:140-145`). Después se envían dos
mensajes (`ServiceRequestService.php:315-330`):

1. Correo interno al correo de contacto configurado, con BCC opcional y
   `Reply-To` del solicitante.
2. Correo de confirmación al solicitante, con la referencia de la solicitud.

El resultado se propaga y se muestra (`ServiceRequestService.php:332-340`,
`ServiceRequestService.php:164-170`, `portal/Views/service-request.php:80-82`,
claves `notification_partial` y `notification_failed` en los tres idiomas):

| Resultado | Significado |
|---|---|
| `sent` | Ambos correos aceptados por el transporte. |
| `partial` | Uno de los dos correos falló. |
| `failed` | Ambos correos fallaron. |

Ante un fallo se escribe en `error_log` con la referencia y el destinatario que
falló (`internal` o `confirmation`); no se expone el motivo interno en la
respuesta pública. La solicitud queda registrada de todos modos, se limpia la
selección y se rota el token CSRF para evitar reenvíos duplicados
(`ServiceRequestService.php:159-162`).

**Lo que no existe:** columna `notification_status`, reintento automático, cola
de reenvío ni reenvío manual desde `/admin`. No hay registro consultable del
estado de notificación más allá del `error_log` y del mensaje efímero mostrado
al solicitante.

## 2. Decisión registrada

El responsable decide **aceptar el estado actual**. No se implementará
`notification_status` persistido ni reintento/cola en esta tanda.

| Ítem | Decisión |
|---|---|
| Persistencia del estado de notificación | No |
| Reintento automático | No |
| Cola de reenvío | No |
| Correo de confirmación al solicitante | Sí, ya implementado; se conserva |
| Mensaje visible en `partial`/`failed` | Se conserva: indica que se contactará igual |
| Seguimiento de fallos | Revisión humana del `error_log` por la referencia |
| Cambios de código / migración / deploy | Ninguno por esta decisión |

## 3. Compensaciones operativas

Esta decisión traslada el seguimiento al proceso comercial, no al sistema:

- Si el solicitante ve `notification_partial` o `notification_failed`, debe
  considerar que la solicitud **sí quedó registrada** y que la respuesta puede
  demorarse; el texto público ya lo indica sin exponer detalles técnicos.
- El equipo interno debe revisar `error_log` buscando
  `service request mail failed` y la referencia, y contactar al solicitante por
  otro medio cuando corresponda.
- La responsabilidad de revisar y contactar es humana; no existe alerta
  automática ni panel de consulta.

Si cambia el volumen o la criticidad, la decisión puede reabrirse con un acta
nueva que autorice la migración `notification_status` y la cola de reintentos.
Ese trabajo **no está autorizado** por este documento.

## 4. Cierre del hallazgo

COM-02 queda **cerrado por decisión comercial**, no por corrección técnica.
`docs/audit/informe-final.md:53,167` se actualiza para reflejar que la decisión
fue tomada. El riesgo aceptado se mantiene documentado y no se marca como
“corregido”.
