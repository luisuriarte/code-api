# Runbook de incidentes — sitio público, portal de clientes y API

> **Estado: BORRADOR OPERATIVO.** Responsables, suplente y canal **pendientes de
> asignación por el responsable del proyecto**. No inventar nombres ni horarios.
> **Fecha del borrador:** 2026-11-29.
> **Relación:** DOC-08 (`checklist-doc08-cierre-etapa13.md`, sección 4).
> Este runbook **no autoriza** operaciones en producción. Cada restauración o
> cambio en producción requiere acta de incidente y backup verificado.

## 1. Ámbito

Cubre incidentes de:

- Sitio público `https://med.origen.ar` y rutas localizadas.
- Portal de clientes `/portal-clientes`.
- Panel `/admin` y API pública `/v1`.
- Bases `origen_codes`, `origen_codes_portal_clientes` y la base de prueba
  `origen_codes_portal_clientes_test` cuando esté involucrada.

## 2. Responsables y escalado

| Campo | Valor |
|---|---|
| Responsable principal | **PENDIENTE DE ASIGNACIÓN** |
| Suplente | **PENDIENTE DE ASIGNACIÓN** |
| Canal de escalado | **PENDIENTE DE ASIGNACIÓN** |
| Horario de atención | **PENDIENTE DE ASIGNACIÓN** |
| Última revisión | **PENDIENTE** |

## 3. Criterios de activación

Activar este runbook ante cualquiera de estos síntomas:

- Respuestas `5xx` sostenidas en `/es-AR/`, `/docs`, `/portal-clientes` o `/v1`.
- Fallo de autenticación del portal de clientes o del panel `/admin` sin causa
  de credencial explicada.
- Base inaccesible, error de conexión o pérdida de funcionalidad que dependa de
  `origen_codes_portal_clientes`.
- Cambio de cabeceras, DSN o flag que no coincide con el último estado
  documentado.
- Sospecha de escritura no autorizada en Invoice Ninja o en `os_customer.audit_log`.

No activar por `404` de rutas deshabilitadas mediante flag: es comportamiento
esperado (`/solicitud` con `PORTAL_SERVICE_REQUEST_LINK_ENABLED=false`).

## 4. Secuencia de intervención

1. **Contener y registrar.** Hora de inicio, síntoma, URL/endpoint afectado y
   descripción del cambio reciente. No borrar evidencia.
2. **Confirmar backup y hash** antes de cualquier cambio (P4). Si no hay backup
   verificado, **no aplicar** restauración ni migración; escalar.
3. **Reversión reversible primero** (P5): desactivar flags en `.env`, devolver
   los DSN privados a `origen_codes_portal_clientes_test`, recargar `php-fpm`.
4. **Código** (P6): solo si hace falta, restaurar
   `code-api_20261126_163857.tar.gz` desde
   `/opt/origen-salud-data/backups/`.
5. **Datos** (P7): restaurar un dump **solo en base aislada**. En producción se
   requiere acta de incidente, backup separado y autorización explícita.
6. **Verificar** (P9): ejecutar los verificadores de las Etapas 12 y 13 contra
   el sitio real, además de una comprobación HTTP manual de las rutas afectadas.
7. **Registrar** (P10): fecha, actor, acciones, hash de la evidencia y resultado.
   Si el incidente no se resolvió, escalar con el estado exacto.

## 5. Prohibiciones explícitas (P8)

- No ejecutar `V10.002.down.sql`: es un cambio cluster-wide.
- No borrar `origen_codes_portal_clientes`.
- No reescribir ni limpiar `os_customer.audit_log`.
- No usar `TRUNCATE`, `DROP SCHEMA CASCADE` ni borrado de auditoría como
  rollback genérico.
- No reutilizar credenciales rotadas ni sacar secretos del `.env` al repositorio.
- No repetir una acción destructiva "a ver si funciona": documentar y escalar.

## 6. Verificadores de referencia

```bash
php tools/php/verificar_etapa12_despliegue.php --site=https://med.origen.ar --post
php tools/php/verificar_etapa13_produccion.php --site=https://med.origen.ar
```

Estado registrado antes de este runbook: `OK: 60 comprobaciones` (Etapa 12) y
`OK: 55 comprobaciones` con enlaces activados (Etapa 13). Esa evidencia es
histórica; en un incidente se debe repetir la ejecución.

## 7. Estado operativo conocido

- Roles: `origen_admin`, `origen_customer` y `origen_med` con `rolsuper=f`.
  `origen_api` figura con `rolsuper=t`: **estado conocido y preexistente**,
  no modificado por `V10.002` (que solo afectó a `origen_med`).
- `/sitemap.xml` y `/es-AR/sitemap` responden `404` en la comprobación del
  2026-11-29: hallazgo SEO-02 abierto, no impedimento para el runbook.
- `/solicitud` responde `404` porque el flag no está configurado y el default
  es `false`; no es un incidente.

## 8. Revisión

El runbook se considera operativo cuando P1, P2, P3 y la fecha de revisión dejen
de decir **PENDIENTE**. Hasta entonces es un borrador con procedimiento
verificado y responsabilidad sin asignar.
