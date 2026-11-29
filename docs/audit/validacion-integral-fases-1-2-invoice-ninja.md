# Validación integral de fases 1 y 2 — Origen Salud ↔ Invoice Ninja

Fecha: 2026-11-29. Alcance: validación técnica real, sin despliegue, sin bases
operativas, sin credenciales productivas y sin escritura en Invoice Ninja.

**Resultado:** el ciclo PostgreSQL completo (up → verify → down →
verify_rollback → reinstalación → verify) terminó con `EXIT=0` en los 12 pasos,
la auditoría profunda de objetos/CHECK/FK/índices/ACL terminó con `EXIT=0` y las
46 comprobaciones funcionales PHP/PostgreSQL pasaron sin fallos. Queda pendiente,
y **no se marca como aprobada**, la prueba HTTP real contra una instancia de
Invoice Ninja: no hay instancia de prueba ni token disponible.

Durante la ejecución real aparecieron dos defectos que la revisión estática no
detectó; ambos fueron corregidos localmente y se volvió a ejecutar el ciclo
completo. Esas correcciones siguen sin publicar.

---

## 1. Entorno aislado

| Elemento | Valor real |
|---|---|
| PostgreSQL | `PostgreSQL 16.4, compiled by Visual C++ build 1940, 64-bit` (EDB portable) |
| Docker | No disponible en el entorno; se entrega `docs/validation/docker-compose.yml` con `postgres:16.4` |
| Host/puerto | `127.0.0.1:55432` |
| Base | `origen_codes_portal_clientes_test` (creada exclusivamente para esta validación) |
| Roles | `origen_customer` (creado por V5.001) y `origen_med` (`LOGIN`, sin `SUPERUSER`). No se usó `origen_admin` |
| Datos | Solo identificadores ficticios (dominio `.invalid`, CUIT/CUIL de prueba) |

Baseline previo a V12, ejecutado con `ON_ERROR_STOP=1`: `V5.001`, `V6.001`,
`V7.001`, `V7.002`, `V8.001`, `V10.001`. Se omitieron deliberadamente
`V10.002` (`ALTER ROLE` de alcance de clúster) y `V11.001` (otra base/esquema,
ajena a este alcance).

Artefactos reproducibles: `docs/validation/README.md`, `docker-compose.yml`,
`run_cycle.ps1`, `integrity_checks.sql` y `docs/validation/logs/`.

---

## 2. Ciclo exacto ejecutado

Todos los comandos usaron
`psql -h 127.0.0.1 -p 55432 -U postgres -d origen_codes_portal_clientes_test -v ON_ERROR_STOP=1 -f <archivo>`.
El script `run_cycle.ps1` solo acepta bases `origen_codes_portal_clientes_test`
o `origen_codes_portal_clientes_validation`.

| # | Paso | Log | Salida |
|---|---|---|---|
| 1 | `V12.001 up` | `logs/cycle_01.log` | `EXIT=0`, `COMMIT` |
| 2 | `V12.001 verify` | `logs/cycle_02.log` | `EXIT=0`. 2 funciones nuevas; 4 columnas aditivas presentes; 0 CUIT inválidos; 0 tipos inconsistentes; 17 columnas con UPDATE permitido |
| 3 | `V12.002 up` | `logs/cycle_03.log` | `EXIT=0`, `COMMIT` |
| 4 | `V12.002 verify` | `logs/cycle_04.log` | `EXIT=0`. Historial presente; 7 columnas nuevas; `context` JSONB presente; `status_length = 32`; 9 estados en el CHECK; 0 referencias inválidas; 0 notas internas visibles; `update_tabla_completa = f`; 10 columnas actualizables; 0 privilegios indebidos en el historial |
| 5 | `V12.002 down` | `logs/cycle_05.log` | `EXIT=0`, `COMMIT` |
| 6 | `V12.002 verify_rollback` | `logs/cycle_06.log` | `EXIT=0`. 0 tablas/columnas restantes; `status_length = 24`; definición V7 restaurada (`1`); 0 filas con estados nuevos |
| 7 | `V12.001 down` | `logs/cycle_07.log` | `EXIT=0`, `COMMIT` |
| 8 | `V12.001 verify_rollback` | `logs/cycle_08.log` | `EXIT=0`. 0 objetos, 0 columnas y 0 funciones restantes; auditoría técnica conservada |
| 9 | `V12.001 up` (reinstalación) | `logs/cycle_09.log` | `EXIT=0`, mismos resultados que el paso 1 |
| 10 | `V12.002 up` (reinstalación) | `logs/cycle_10.log` | `EXIT=0`, `COMMIT` |
| 11 | `V12.001 verify` (reinstalación) | `logs/cycle_11.log` | `EXIT=0`, idéntico al paso 2 |
| 12 | `V12.002 verify` (reinstalación) | `logs/cycle_12.log` | `EXIT=0`, idéntico al paso 4 |

La reinstalación posterior al rollback confirma que no quedaron dependencias
huérfanas y que el orden `V12.001 → V12.002` es reproducible.

### 2.1 Aplicación `up` en la base de prueba local

Tras confirmar backup verificado, se aplicó el despliegue `up` (sin `down`) sobre
la base de prueba local autorizada `origen_codes_portal_clientes_test`
(PostgreSQL 16.4, `127.0.0.1:55432`):

| Paso | Log | Salida |
|---|---|---|
| `V12.001 up` | `logs/deploy_01_*.log` | `EXIT=0` |
| `V12.001 verify` | `logs/deploy_02_*.log` | `EXIT=0` |
| `V12.002 up` | `logs/deploy_03_*.log` | `EXIT=0` |
| `V12.002 verify` | `logs/deploy_04_*.log` | `EXIT=0` |
| Suite funcional | `logs/deploy_05_functional.log` | 46 comprobaciones, 0 fallos |

No se ejecutó rollback ni recreación en esta aplicación; la base queda con
ambas migraciones instaladas y verificadas.

---

## 3. Defectos reales detectados y corregidos

### 3.1. Truncamiento del estado canónico (`VARCHAR(24)`)

La migración `V12.002` instalaba el CHECK con
`additional_information_required` (30 caracteres), pero `V7.001` dejó
`service_request.status VARCHAR(24)` y el propio `V12.002` creó
`from_status`/`to_status` como `VARCHAR(24)`. La ejecución real de la transición
falló con:

```
SQLSTATE[22001]: String data, right truncated
ERROR: value too long for type character varying(24)
```

Corrección aplicada (sin publicar):

- `V12.002 up`: `ALTER COLUMN status TYPE VARCHAR(32)` antes de instalar el CHECK;
  `from_status`/`to_status` pasan a `VARCHAR(32)`.
- `V12.002 down`: restaura `VARCHAR(24)` tras reescribir los estados nuevos.
- `verify` y `verify_rollback`: comprueban explícitamente `status_length` (32 y 24).
- `tests/run.php`: nueva comprobación estática de estas anchuras.

### 3.2. Parámetros sin tipo en `CASE` con prepared statements reales

Con `PDO::ATTR_EMULATE_PREPARES = false`, la sentencia de
`ServiceRequestRepository::updateStatus()` infería `:actor` como `text`:

```
SQLSTATE[42804]: Datatype mismatch
ERROR: column "reviewed_by" is of type bigint but expression is of type text
HINT: You will need to rewrite or cast the expression.
```

El efecto observable era `commercial_operation_failed` al cancelar una
solicitud, sin cambio de estado. Corrección aplicada (sin publicar):

```php
reviewed_by = CASE WHEN :kind = 'customer' THEN CAST(:actor AS bigint) ELSE NULL END,
admin_actor_user_id = CASE WHEN :kind = 'admin' THEN CAST(:actor AS bigint) ELSE NULL END,
```

Se agregó una comprobación estática para impedir la regresión. Tras ambas
correcciones se reconstruyó la base desde cero y se repitió el ciclo completo.

---

## 4. Auditoría profunda de la base

Ejecutada en `logs/13_integrity.log` sobre la base ya reinstalada:

- **Columnas/objetos:** presentes las 4 columnas de Fase 1, las 7 columnas
  aditivas de `service_request`, `context JSONB`, las 4 tablas nuevas de
  eventos/revisión/candidatos y `service_request_item`.
- **CHECK reales (15):** incluyen `organization_tax_id_cuit_format`,
  `organization_tax_id_cuit_valid` (usa `cuit_is_valid`),
  `organization_tax_id_kind_check` (exige coherencia `cuit`/`cuil` con prefijo y
  dígito verificador; prohíbe `tax_id_cuit` en `foreign`/`unverified`),
  los CHECK de estado/visibilidad/motivo de Fase 1 y los 3 CHECK de estado del
  ciclo de Fase 2 (9 valores: 6 canónicos + 3 históricos de solo lectura).
- **FK reales (15):** `ON DELETE RESTRICT` en organización/solicitud,
  `ON DELETE SET NULL` en auditores y `ON DELETE CASCADE` en
  `service_request_item`, `service_request_event` y candidatos de revisión.
- **Índices (16):** únicos en `organization.code`, vínculo por organización,
  cliente activo, referencia `SR-[A-Z0-9]{8}`, par solicitud/servicio y
  candidato por revisión; índices por estado/fecha y por evento/fecha.
- **Funciones/triggers:** `tax_id_kind_for` existe con `prosecdef = f`
  (`SECURITY INVOKER`, sin escalada); los triggers de `touch_updated_at`,
  inmutabilidad de auditoría y del vínculo/enlace están presentes.
- **GRANT y privilegios efectivos:** `origen_customer` tiene `USAGE` de esquema,
  `INSERT` en `service_request`, **no** tiene `UPDATE` de tabla, **no** tiene
  `DELETE` y **no** tiene `CREATE` en el esquema. Tiene `USAGE` en las 3
  secuencias nuevas. Las ACL por tabla son `ar` (SELECT/INSERT) y los permisos
  de escritura son por columna: 17 columnas en Fase 1 y 10 en Fase 2.
- **Longitudes:** `columnas_ciclo_menores_a_30 = 0`. Ninguna columna del ciclo
  puede truncar `additional_information_required`.

---

## 5. Pruebas funcionales reales (PHP + PostgreSQL)

Suite: `tests/functional_postgres.php`, ejecutada con
`php -d extension=php_pgsql.dll -d extension=php_pdo_pgsql.dll`. Aborta si
`current_database()` no es la base de validación. Log:
`logs/14_functional_php.log`.

**Resultado: 46 comprobaciones, 0 fallos.** Solo inserta datos con prefijo
`VAL-` y dominio `.invalid`; al inicio limpia únicamente esos datos, dejando
`audit_log` inmutable.

Cobertura ejecutada:

- Clasificación CUIT/CUIL, dígito verificador, prefijos, extranjeros y no
  verificados.
- `updateTaxId()` contra PostgreSQL: persistencia de `tax_id_kind`,
  `tax_id_cuit` canónico y `verified_at`; rechazo de tipo declarado incorrecto,
  verificador roto y duplicados por tipo; colisiones entre tipos evitadas;
  eventos con `context` JSONB.
- Vinculación explícita `/admin`: vínculo activo con `admin_actor_user_id`,
  rechazo de cliente duplicado, organización duplicada y referencia inválida;
  búsqueda exacta sin auto-link; coincidencia solo por correo → `needs_review`.
- Solicitudes: referencia `SR-xxxxxxxx`, listado por organización, evento
  `created` con JSONB válido, transición a
  `additional_information_required`, respuesta del cliente → `under_review`,
  notas internas invisibles para el cliente, cancelación con estado canónico y
  visibilidad `client_visible`.
- Permisos efectivos: `origen_customer` no puede alterar
  `organization_id`, `requested_by`, `note`, `created_at`, ni borrar
  solicitudes, vínculos, revisiones, eventos ni auditoría; sí puede hacer
  `UPDATE` de `status` e `INSERT` en el historial (append-only).

---

## 6. Regresiones, sintaxis y traducciones

| Comprobación | Resultado real |
|---|---|
| `php -l` sobre PHP modificado y nueva suite | Sin errores (3 archivos) |
| `php tests/run.php` | `OK: 4218 comprobaciones` (`logs/15_static_suite.log`) |
| Paridad de claves de fases 1/2 | 11/11 claves en `en`, `es-AR`, `es` y `pt-BR` (`logs/16_i18n.log`) |
| `git diff --check` | Sin errores (`logs/17_permissions_regressions.log`) |
| Llamadas HTTP de escritura en `src/Commercial` y adaptador | Ninguna; el gateway usa solo `GET /clients` |
| API pública y `os_catalog` | Sin cambios; ninguna migración de catálogos ejecutada |

Nota: `messages.es.yaml` es un subconjunto histórico del catálogo completo
(1227 claves frente a 1998), pero las claves introducidas por estas fases están
completas en los cuatro archivos. No se modificaron catálogos.

---

## 7. Integración HTTP real con Invoice Ninja — PENDIENTE, NO APROBADA

**No ejecutada.** No existe `.env`, `INVOICE_NINJA_API_TOKEN` está vacío en
`.env.example`, no hay variables `PORTAL_CUSTOMER_IN_*` documentadas allí y no
se proporcionó una instancia de prueba. No se inventaron credenciales ni se
hicieron llamadas de red.

Procedimiento a ejecutar cuando exista un entorno de prueba autorizado:

1. Crear un tenant de prueba y un token **de solo lectura**; configurar
   `INVOICE_NINJA_BASE_URL`, `API_PREFIX`, `API_TOKEN`, `ALLOW_TEST_CALLS=true`,
   `ALLOW_LIVE_CALLS=false`, `TIMEOUT` y `RETRIES`. Nunca apuntar a producción.
2. Configurar por separado `PORTAL_CUSTOMER_IN_MODE=http`,
   `PORTAL_CUSTOMER_IN_TOKEN` y `PORTAL_CUSTOMER_IN_ALLOW_TEST_CALLS=true`. No
   confundir este gateway comercial con el catálogo público (`INVOICE_NINJA_*`).
3. Repetir búsquedas por CUIT/CUIL, razón social y correo con el adaptador
   `MockInvoiceNinjaTransport` y con el transporte HTTP; comparar `status`,
   `candidates` y `reason`. Verificar que coincidencias ambiguas dan
   `needs_review` y que el correo nunca identifica por sí solo.
4. Revisar los logs del servidor de Invoice Ninja: solo debe haber
   `GET /api/v1/clients`; ningún `POST`, `PUT`, `PATCH` ni `DELETE`.
5. Confirmar en `invoice_ninja_link_event` y `audit_log` que se registraron los
   eventos con actor administrativo y resultado, sin crear vínculos
   automáticos.
6. Adjuntar las respuestas (sin datos personales reales) al acta. Hasta entonces
   esta prueba permanece como **no ejecutada**.

---

## 8. Propuesta: rol `origen_commercial_admin` (solo análisis, NO implementado)

Hoy `Config::commercialAdminDatabase()` usa por defecto el mismo DSN/usuario que
el portal de clientes (`origen_customer`). La conexión está separada a nivel de
PHP, pero **no** a nivel de rol de base de datos. Para materializar la
separación hace falta una migración de seguridad adicional, aprobada
expresamente.

Diseño propuesto (SQL ilustrativo, **no ejecutado**):

```sql
CREATE ROLE origen_commercial_admin LOGIN;  -- sin SUPERUSER, sin CREATEDB,
                                            -- sin BYPASSRLS, sin herencia de origen_customer
GRANT USAGE ON SCHEMA os_customer TO origen_commercial_admin;

GRANT SELECT, UPDATE (tax_id_normalized, tax_id_cuit, tax_id_kind,
                     tax_id_cuit_verified_at)
  ON os_customer.organization TO origen_commercial_admin;

GRANT SELECT, INSERT,
      UPDATE (status, matched_by, match_confidence, review_id, unlinked_at,
              unlinked_by, unlink_reason, admin_actor_user_id)
  ON os_customer.invoice_ninja_client_link TO origen_commercial_admin;
GRANT SELECT, INSERT,
      UPDATE (status, reviewed_by, reviewed_at, admin_actor_user_id)
  ON os_customer.invoice_ninja_duplicate_review TO origen_commercial_admin;
GRANT SELECT, INSERT ON os_customer.invoice_ninja_link_event,
                        os_customer.invoice_ninja_review_candidate
  TO origen_commercial_admin;

GRANT SELECT, INSERT,
      UPDATE (status, reviewed_by, reviewed_at, admin_actor_user_id,
              resolution_note, information_request, information_answer,
              information_requested_at, information_answered_at)
  ON os_customer.service_request TO origen_commercial_admin;
GRANT SELECT, INSERT ON os_customer.service_request_item,
                        os_customer.service_request_event
  TO origen_commercial_admin;
GRANT SELECT ON os_customer.audit_log TO origen_commercial_admin;

GRANT USAGE ON SEQUENCE os_customer.service_request_id_seq,
                        os_customer.service_request_event_id_seq,
                        os_customer.invoice_ninja_link_event_id_seq,
                        os_customer.invoice_ninja_review_candidate_id_seq
  TO origen_commercial_admin;
```

Separación de conexiones: definir `COMMERCIAL_ADMIN_DB_DSN`,
`COMMERCIAL_ADMIN_DB_USER=origen_commercial_admin`, `COMMERCIAL_ADMIN_DB_PASS`
y `COMMERCIAL_ADMIN_DB_STATEMENT_TIMEOUT`, sin reutilizar las variables
`PORTAL_CUSTOMER_DB_*`. El código ya lee esas variables, pero el valor por
defecto actual debe eliminarse solo después de que el nuevo rol exista.

Impacto de despliegue y migración desde `origen_customer`:

1. Inventariar GRANT reales y sesiones activas; crear el rol y aplicar GRANT
   antes de publicar código.
2. Ejecutar las pruebas funcionales dos veces: una con `VALIDATION_CUSTOMER_*`
   apuntando al rol nuevo y otra con el rol actual, comparando resultados.
3. Desplegar la configuración del pool `/admin` con el nuevo DSN; mantener el
   fallback temporal solo durante la ventana de despliegue.
4. Solo después de verificar, revocar los permisos de escritura administrativa
   a `origen_customer` en tablas/columnas sensibles. Este paso cambia el
   comportamiento del portal de clientes y requiere aprobación y acta.
5. Rotar secretos, actualizar monitorización de conexiones y documentar el
   rollback (restaurar GRANT previos y variable de entorno anterior).

**No se creó el rol, no se modificaron GRANT ni se cambió código de conexión.**

---

## 9. `InvoiceNinjaLinkRepository.php` (código muerto)

Evidencia real (`logs/17_permissions_regressions.log`): 4 referencias en todo el
repositorio, todas declarativas/documentales —la declaración de la clase, una
mención en `docs/portal-clientes/acta-autorizacion-etapa-6.md` y dos menciones
en informes de auditoría—. No hay `new`, inyección, ruta, controlador ni test
que lo invoque en runtime.

El archivo contiene 4 métodos con capacidad de escritura local
(`createLink()`, `deactivateLink()`, `createReview()`, `resolveReview()`) que
escriben como `origen_customer` y no registran `admin_actor_user_id` ni
auditoría. Recomendación: **eliminarlo en un cambio separado y aprobado**, o
cablearlo exclusivamente al flujo `/admin` con el rol administrativo propuesto.
No se eliminó ni se modificó en esta validación.

---

## 10. Estado final y límites

- No se desplegó, no se escribió en Invoice Ninja, no se usaron credenciales
  productivas y no se modificaron `os_catalog`, catálogos ni la API pública.
- No se hizo `commit`, `push`, `merge` ni `deploy` en esta sesión. Estado actual:
  rama `main`, HEAD `e721ffe85a58684e795462335d57b8e37ee3754e`, alineado con
  `origin/main`. Ese commit ya incluye las correcciones SQL/PHP, la suite
  funcional y los artefactos de validación. Quedan modificados localmente solo
  este informe y `docs/validation/README.md`, para registrar el despliegue
  `up` final descrito en la sección 2.1.
- Conclusión: **las migraciones y el comportamiento a nivel de base están
  validados y son reproducibles**. La prueba HTTP real contra Invoice Ninja y la
  separación de roles requieren entorno/credenciales y aprobación; se registran
  como pendientes, no como aprobadas.
