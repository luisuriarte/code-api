# Checklist DOC-08 — Ensayo de cierre de la Etapa 13

> **Estado: COMPLETADO el 2026-11-30.** Registro y ensayo de restauración
> ejecutados por el responsable el 2026-11-29; runbook operativo desde el
> 2026-11-30. El asistente no verificó el VPS y solo transcribió la evidencia
> aportada.
> **Fecha del ensayo:** 2026-11-29. **Cierre:** 2026-11-30.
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

## 2. Datos de registro

Transcrito sin secretos. Las **contraseñas no se registran**; los usuarios se
conservan porque no son credenciales y ya figuran en `.env.example` y en el
acta de roles de la Etapa 13. Solo se registran host, puerto y nombre de base.

| # | Dato | Valor registrado | Estado |
|---|---|---|---|
| R1 | Hash SHA-256 de `origen_codes_portal_clientes_test_20261126_163857.dump` | `546bc3dbe7e0bbc5af5511f8bcfd9ed7458d1a54114c007bb96f717c8109bc77` | ✓ |
| R2 | `sha256sum` ejecutado sobre el archivo exacto del backup previo a la Etapa 13 | Igual que R1; mismo archivo verificado el 2026-11-29 | ✓ |
| R3 | Salida del `grep` de DSNs del `.env` del VPS con credenciales enmascaradas: `PORTAL_DB_DSN`, `PORTAL_CUSTOMER_CREDENTIAL_DB_DSN` | ver abajo | ✓ |
| R4 | Fecha y hora en que se tomaron R1 y R3 | `2026-11-29 15:43:15 -03` | ✓ |
| R5 | Actor que aporta la evidencia | `root` (responsable del proyecto) | ✓ |

```text
R3 — salida enmascarada (sin contraseñas):

PORTAL_DB_DSN=pgsql:host=127.0.0.1;port=5432;dbname=origen_codes
PORTAL_DB_USER=origen_med
PORTAL_CUSTOMER_CREDENTIAL_DB_DSN=pgsql:host=127.0.0.1;port=5432;dbname=origen_codes
PORTAL_CUSTOMER_CREDENTIAL_DB_USER=origen_admin
PORTAL_DB_PASS=presente
PORTAL_CUSTOMER_CREDENTIAL_DB_PASS=presente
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
| S1 | Confirmar que el hash de R1 coincide con el `sha256sum` actual del dump | ✓ coincide |
| S2 | `pg_restore -l` sobre el dump: registrar formato y número de entradas TOC | ✓ `CUSTOM` v1.16-0, PostgreSQL 18.6, TOC 290 |
| S3 | Crear una base nueva con nombre distinto, por ejemplo `origen_codes_portal_clientes_doc08_restore`. **Nunca** restaurar sobre `origen_codes` ni sobre `origen_codes_portal_clientes` | ✓ `origen_codes_portal_clientes_doc08_restore` |
| S4 | Restaurar el dump en esa base aislada, con el mismo usuario con que se hizo el backup | ✓ `pg_restore --no-owner --no-privileges` sin errores |
| S5 | Verificación `SELECT`-only: `to_regclass('os_customer.organization')`, conteo de tablas en `os_customer` y de triggers | ✓ `os_customer.organization`, 23 tablas, 15 triggers |
| S6 | Confirmar que no se reejecutó `V10.002` ni se modificaron roles cluster-wide | ✓ sin reejecución; `origen_api` con `rolsuper=t` es estado conocido y preexistente |
| S7 | Registrar salida en `docs/validation/logs/doc08_restore_<fecha>.log`, sin datos personales | ✓ `docs/validation/logs/doc08_restore_20261129.log` |
| S8 | Éxito / fallo y causa, si la hubo | ✓ éxito; sin anomalías en la restauración |

```text
S2  formato=CUSTOM v1.16-0 (PostgreSQL 18.6)   TOC=290 (el grep -c ';' dio 300 líneas con comentarios)
S5  to_regclass=os_customer.organization        tablas=23        triggers=15
S6  origen_admin=f  origen_api=t  origen_customer=f  origen_med=f
S8  resultado=OK    observaciones=base aislada conservada; sin borrado ni restauración en producción
```

**Limpieza:** la base aislada creada en S3 solo se elimina con autorización
explícita. Si se elimina, registrar fecha, actor y comprobación de que las bases
operativas siguen intactas. No usar `TRUNCATE`, `DROP SCHEMA CASCADE` ni borrado
de auditoría como rollback genérico (`plan-backup-rollback-etapa4.md:85`).

## 4. Runbook de incidentes a publicar

Contenido mínimo. Completar con datos reales; no inventar responsables ni tiempos.

| # | Campo | Valor registrado |
|---|---|---|
| P1 | Responsable principal y suplente | ✓ responsable del proyecto / responsable de infraestructura/VPS (por rol) |
| P2 | Criterios de activación (qué síntomas disparan el runbook) | ✓ documentados en el runbook, sección 3 |
| P3 | Canal de escalado y horario | ✓ acta de incidente en este repositorio; sin horario fijo, según acta de incidente |
| P4 | Antes de tocar nada: backup y hash verificados | ✓ documentado; evidencia R1/R2 |
| P5 | Secuencia de reversión reversible: desactivar flags en `.env`, devolver los DSN privados a la base de prueba, recargar `php-fpm` | ✓ documentado en el runbook, sección 4 |
| P6 | Restauración del tar `code-api_20261126_163857.tar.gz` solo si hace falta | ✓ documentado como acción condicional |
| P7 | Restauración de dump **solo** en base aislada; en producción requiere acta de incidente | ✓ documentado; ensayo S1–S8 hecho en base aislada |
| P8 | Prohibiciones explícitas: no ejecutar `V10.002.down.sql`, no borrar `origen_codes_portal_clientes`, no reescribir `os_customer.audit_log` | ✓ documentadas en el runbook, sección 5 |
| P9 | Verificación posterior con `verificar_etapa12_despliegue.php` y `verificar_etapa13_produccion.php` | ✓ documentado como paso 6 del runbook; no reejecutado en esta tanda |
| P10 | Registro del incidente: fecha, actor, acciones, hash de evidencia y resultado | ✓ formato documentado; evidencia de este ensayo en el log |
| P11 | Ruta del runbook publicado y fecha de la última revisión | `docs/portal-clientes/runbook-incidentes-etapa13.md`; revisión **2026-11-30** |

El runbook quedó **operativo el 2026-11-30**: el procedimiento está completo y
P1, P3 y P11 se asignaron **por rol**, sin inventar nombres propios ni horarios
fijos. La responsabilidad nominal de cada incidente se documenta en su acta.

## 5. Verificación HTTP posterior al despliegue

Ítems de `informe-final.md:166`, verificados el 2026-11-29. Solo se registran
códigos y conteos; no se pega HTML con secretos.

| # | Ruta | Esperado | Resultado |
|---|---|---|---|
| H1 | `/es-AR/` | sin `5xx` | ✓ `200` |
| H2 | `/docs?lang=es-AR` | sin `5xx` | ✓ `200` |
| H3 | `/sitemap.xml` | contiene `<urlset` | ✓ reverificado el 2026-11-30 tras SEO-02: `200`, `content-type: application/xml; charset=UTF-8`, 1 `<urlset>`, 30 `<url>` y 30 `x-default`. El 2026-11-29 daba `404` |
| H4 | `/robots.txt` | `200` | ✓ `200` |
| H5 | `/es-AR/terminos`, `/es-AR/privacidad` | sin `5xx` | ✓ `200` / `200` |
| H6 | `/solicitud` en `es-AR`, `en`, `pt-BR` | sin `5xx` | ✓ `404` / `404` / `404`; flag `PORTAL_SERVICE_REQUEST_LINK_ENABLED` ausente, default `false` (`portal/Config.php:90-92`), ruta no publicada |
| H7 | `/portal-clientes/es-AR/forgot` | sin token de reset en el HTML | ✓ `200`; 1 coincidencia de `name="_csrf"` con 64 hex (token CSRF esperado, `Views/auth/forgot.php:20`); 0 coincidencias de `/reset/` o `token=` |
| H8 | una `429` controlada | `429` + `Retry-After` | ✓ ejecutada el 2026-11-30 contra el origen: 20 × `200`, 1 × `429` con `Retry-After: 1` y `error.code=rate_limit_exceeded`; cupo frenado en 20. Ver `checklist-h8-429-limitador.md` |

Se corrigieron las rutas del borrador: `/terminos`, `/privacidad` y `/forgot`
son localizadas o pertenecen al portal de clientes. `/es-AR/sitemap` devolvió
`404` el 2026-11-29, coherente con H3; la canónica acordada en DOC-01 es
`/sitemap.xml`, no esa ruta. H3 se cerró el 2026-11-30 bajo
`docs/portal-clientes/acta-autorizacion-seo02-sitemap-xml.md`: un primer intento
con `try_files /sitemap.php =404;` sirvió el fuente PHP como estático y fue
revertido; la directiva vigente es `rewrite ^ /sitemap.php last;` en el bloque
HTTPS de `med.origen.ar.conf`. El detalle de los comandos quedó en
`docs/validation/logs/doc08_restore_20261129.log`; como `.gitignore` excluye
`*.log`, ese archivo es un artefacto local y la evidencia relevante queda
transcrita en este checklist.

## 6. Cierre del hallazgo

| Comprobación | Estado |
|---|---|
| R1…R5 completados sin secretos | Completos |
| Ensayo S1…S8 ejecutado en base aislada | Ejecutado con éxito; base aislada conservada |
| Runbook P1…P11 publicado | Operativo el 2026-11-30; responsables por rol, canal por acta y revisión 2026-11-30 |
| H1…H8 verificados en el VPS | H1…H8 conformes. H3 cerrado el 2026-11-30 tras SEO-02; H8 ejecutado el 2026-11-30 contra el origen bajo acta de rotación de clave de prueba |
| `informe-ejecucion-etapa-13.md` actualizado con la evidencia | Hecho |
| `docs/audit/informe-final.md` con DOC-08 marcado como cerrado | Hecho |

**DOC-08 se cierra en cuanto a registro y ensayo de restauración: los dos datos
que faltaban están completos y el dump se restauró con éxito en base aislada, sin
tocar las bases operativas.** La `429` controlada se ejecutó el 2026-11-30
contra el origen, con `Retry-After: 1` y `error.code=rate_limit_exceeded`.
El runbook quedó operativo el 2026-11-30 con responsables asignados por rol,
canal por acta de incidente y revisión 2026-11-30, por lo que DOC-08 se cierra
sin reservas. SEO-02 quedó cerrado el 2026-11-30: `/sitemap.xml` responde `200`
con 30 URLs y 30 `x-default`. Tampoco implica autorización para operar en
producción.
