# Checklist DOC-08 — Ensayo de cierre de la Etapa 13

> **Estado: PLANTILLA PENDIENTE. No ejecutada ni verificada por el asistente.**
> **Fecha:** 2026-11-29.
> **Responsable de completarla:** responsable del proyecto, con acceso al VPS.
> **Origen del hallazgo:** `docs/audit/informe-final.md:121,168` y
> `docs/audit/problemas-detectados.md:683-690` (DOC-08, P3).
>
> Este documento **no autoriza** operaciones en producción. Cualquier restauración,
> cambio de DSN, borrado de base o despliegue requiere autorización explícita
> separada. El asistente no verifica el VPS por instrucción expresa del
> responsable; los datos se transcriben tal como los aporte el responsable.

## 1. Objetivo

Cerrar los tres puntos que quedaron abiertos tras la Etapa 13:

1. Completar los dos datos de registro ausentes en
   `informe-ejecucion-etapa-13.md:96-99`.
2. Ensayar un `pg_restore` en una **base aislada**, sin tocar `origen_codes` ni
   `origen_codes_portal_clientes`.
3. Publicar un runbook de incidentes con responsables, criterios de activación y
   rollback, de modo que la recuperación no dependa de decisiones ad hoc.

## 2. Datos de registro pendientes

Transcribir sin secretos. **Enmascarar usuario y contraseña** en la salida del
`grep`; solo se registran host, puerto y nombre de base.

| # | Dato | Valor a completar | Estado |
|---|---|---|---|
| R1 | Hash SHA-256 de `origen_codes_portal_clientes_test_20261126_163857.dump` | `________________________________________________` | ☐ |
| R2 | `sha256sum` ejecutado sobre el archivo exacto del backup previo a la Etapa 13 | `________________________________________________` | ☐ |
| R3 | Salida del `grep` de DSNs del `.env` del VPS con credenciales enmascaradas: `PORTAL_DB_DSN`, `PORTAL_CUSTOMER_CREDENTIAL_DB_DSN` | ver abajo | ☐ |
| R4 | Fecha y hora en que se tomaron R1 y R3 | `__________________` | ☐ |
| R5 | Actor que aporta la evidencia | `__________________` | ☐ |

```text
R3 — salida enmascarada (pegar aquí; nunca pegar contraseñas):

```

Nota: el hash de `code-api_20261126_163857.tar.gz` y de
`origen_codes_20261126_163857.dump` ya están registrados en
`informe-ejecucion-etapa-13.md:25-26`. R1/R2 se refieren al dump de la base de
prueba, que figuraba como “hash pendiente”.

## 3. Ensayo de restauración en base aislada

**Objetivo:** demostrar que el dump es restaurable. **No es un rollback de
producción.**

| # | Paso | Resultado |
|---|---|---|
| S1 | Confirmar que el hash de R1 coincide con el `sha256sum` actual del dump | ☐ |
| S2 | `pg_restore -l` sobre el dump: registrar formato y número de entradas TOC | ☐ |
| S3 | Crear una base nueva con nombre distinto, por ejemplo `origen_codes_portal_clientes_doc08_restore`. **Nunca** restaurar sobre `origen_codes` ni sobre `origen_codes_portal_clientes` | ☐ |
| S4 | Restaurar el dump en esa base aislada, con el mismo usuario con que se hizo el backup | ☐ |
| S5 | Verificación `SELECT`-only: `to_regclass('os_customer.organization')`, conteo de tablas en `os_customer` y de triggers | ☐ |
| S6 | Confirmar que no se reejecutó `V10.002` ni se modificaron roles cluster-wide | ☐ |
| S7 | Registrar salida en `docs/validation/logs/doc08_restore_<fecha>.log`, sin datos personales | ☐ |
| S8 | Éxito / fallo y causa, si la hubo | ☐ |

```text
S2  formato=             TOC=
S5  to_regclass=         tablas=         triggers=
S8  resultado=           observaciones=
```

**Limpieza:** la base aislada creada en S3 solo se elimina con autorización
explícita. Si se elimina, registrar fecha, actor y comprobación de que las bases
operativas siguen intactas. No usar `TRUNCATE`, `DROP SCHEMA CASCADE` ni borrado
de auditoría como rollback genérico (`plan-backup-rollback-etapa4.md:85`).

## 4. Runbook de incidentes a publicar

Contenido mínimo. Completar con datos reales; no inventar responsables ni tiempos.

| # | Campo | Valor a completar |
|---|---|---|
| P1 | Responsable principal y suplente | `__________________` |
| P2 | Criterios de activación (qué síntomas disparan el runbook) | `__________________` |
| P3 | Canal de escalado y horario | `__________________` |
| P4 | Antes de tocar nada: backup y hash verificados | ☐ |
| P5 | Secuencia de reversión reversible: desactivar flags en `.env`, devolver los DSN privados a la base de prueba, recargar `php-fpm` | ☐ |
| P6 | Restauración del tar `code-api_20261126_163857.tar.gz` solo si hace falta | ☐ |
| P7 | Restauración de dump **solo** en base aislada; en producción requiere acta de incidente | ☐ |
| P8 | Prohibiciones explícitas: no ejecutar `V10.002.down.sql`, no borrar `origen_codes_portal_clientes`, no reescribir `os_customer.audit_log` | ☐ |
| P9 | Verificación posterior con `verificar_etapa12_despliegue.php` y `verificar_etapa13_produccion.php` | ☐ |
| P10 | Registro del incidente: fecha, actor, acciones, hash de evidencia y resultado | ☐ |
| P11 | Ruta del runbook publicado y fecha de la última revisión | `__________________` |

## 5. Verificación HTTP posterior al despliegue

Ítems pendientes según `informe-final.md:166`. Registrar `status` y resultado;
no pegar HTML con secretos.

| # | Ruta | Esperado | Resultado |
|---|---|---|---|
| H1 | `/es-AR/` | sin `5xx` | ☐ |
| H2 | `/docs?lang=es-AR` | sin `5xx` | ☐ |
| H3 | `/sitemap.xml` | contiene `<urlset` | ☐ |
| H4 | `/robots.txt` | `200` | ☐ |
| H5 | `/terminos`, `/privacidad` | sin `5xx` | ☐ |
| H6 | `/solicitud` en `es-AR`, `en`, `pt-BR` | sin `5xx` | ☐ |
| H7 | `/forgot` | sin token de 64 hex en el HTML | ☐ |
| H8 | una `429` controlada | `429` + `Retry-After` | ☐ |

## 6. Cierre del hallazgo

| Comprobación | Estado |
|---|---|
| R1…R5 completados sin secretos | Pendiente |
| Ensayo S1…S8 ejecutado en base aislada | Pendiente |
| Runbook P1…P11 publicado | Pendiente |
| H1…H8 verificados en el VPS | Pendiente |
| `informe-ejecucion-etapa-13.md` actualizado con la evidencia | Pendiente |
| `docs/audit/informe-final.md` con DOC-08 marcado como cerrado | Pendiente |

**DOC-08 no se marca como cerrado hasta que el responsable registre las
comprobaciones anteriores.** Este checklist no sustituye la ejecución ni implica
autorización para operar en producción.
