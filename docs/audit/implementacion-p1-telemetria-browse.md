# Implementación P1 de telemetría Browse

## 1. Estado y commits

| Campo | Valor |
|---|---|
| Rama | `main` |
| Tracking | `origin/main` |
| Commit de implementación P1 | `db5a9862ac096f3d477c032a54cdd6777772af95` (`feat: add browse telemetry services for event tracking and recording`) |
| Commit posterior relacionado en historial | `cfbb236` (`feat: add browse-explorer.js script for navigation and history management`) |
| Working tree local (esta sesión) | Limpio; fixes alineados en código (ver sección 11) |
| Ejecución en producción | Ninguna |

La aprobación operativa para **instalar en producción** y las decisiones abiertas de la sección 14 de la especificación siguen pendientes. La validación real se hizo en DB de prueba aislada `origen_codes_test_browse_p1` (no `origen_salud`).

## 2. Arquitectura implementada

```mermaid
flowchart LR
    A[BrowseController - sin cambios] --> B[BrowseService]
    B -->|Búsqueda / ficha| C[BrowseCatalogGateway]
    C --> D[CatalogRepository / PortalDatabase - solo lectura]
    B --> E[BrowseTelemetry]
    E --> F[BrowseTelemetryRecorderInterface]
    F --> G[BrowseTelemetryRecorder]
    G --> H[BrowseTelemetryRepository]
    H --> I[PostgreSQL os_browse_telemetry.browse_event]
```

- `BrowseController` conserva el comportamiento HTTP, parámetros, SEO y render. No contiene telemetría.
- `BrowseService` identifica las operaciones y emite los eventos. El resultado funcional de `search()` y `detail()` es idéntico; solo se agregan emisiones best-effort.
- `BrowseCatalogGateway` es una frontera para pruebas. La implementación de producción (`PortalBrowseCatalogGateway`) delega literalmente en `CatalogRepository`.
- `BrowseTelemetry` genera UUIDv4 en backend: `request_id` efímero por proceso PHP, `operation_id` por operación lógica y `event_id` por registro.
- `BrowseTelemetryRecorder` aplica allowlist, valida tipos, descarta texto libre y nunca lanza excepciones hacia Browse.
- `BrowseTelemetryRepository` usa sentencias preparadas y `ON CONFLICT (event_name, operation_id) DO NOTHING`.
- `BrowseTelemetryDatabase` reutiliza el patrón PDO + `statement_timeout`, con credencial dedicada y sin reutilizar `PortalDatabase`.

## 3. Archivos PHP creados o modificados

Creados:

- `portal/Services/BrowseCatalogGateway.php`
- `portal/Services/PortalBrowseCatalogGateway.php`
- `portal/Services/BrowseTelemetry.php`
- `portal/Services/BrowseTelemetryRecorderInterface.php`
- `portal/Services/BrowseTelemetryRecorder.php`
- `portal/Repositories/BrowseTelemetryDatabase.php`
- `portal/Repositories/BrowseTelemetryRepository.php`

Modificados:

- `portal/Services/BrowseService.php`: instrumentación de los cuatro eventos y frontera de catálogo; sin cambios en resultados ni en el controlador.
- `portal/Config.php`: nuevo método `browseTelemetry()`.
- `tests/run.php`: integración de los casos P1 en la suite existente.
- `.env.example`: variables dedicadas, ejemplo no sensible y comportamiento sin configuración.

## 4. Archivos SQL creados

- `sql/11_browse_telemetry/V14.001__browse_telemetry.up.sql`
- `sql/11_browse_telemetry/V14.001__browse_telemetry.verify.sql`

La migración es aditiva: crea esquema, tabla, restricciones, índices y comentarios. No contiene `DROP`, `TRUNCATE`, `DELETE FROM` ni modificación de estructuras existentes. No se entrega migración de reversión destructiva; la reversión operativa prevista es revocar privilegios del rol de escritura. El verificador es solo lectura (`BEGIN READ ONLY` / `ROLLBACK`).

**Ejecutada solo en DB de prueba aislada** `origen_codes_test_browse_p1` (no producción): up y verify OK. Falta autorización/ejecución en producción.

## 5. Eventos y campos persistidos

| Evento | Punto real | Campos específicos |
|---|---|---|
| `browse.search_executed` | Después de resolver la búsqueda, incluida la caché (con `cache_hit=true`) | `has_q`, `has_filters`, `filter_keys`, `catalog_codes`, `domain_codes`, `result_count`, `result_status`, `page`, `page_limit`, `cache_hit` |
| `browse.search_rejected` | Antes de ejecutar la búsqueda: dominio inválido, catálogo inválido, no configurado, rate limit | `reason_code` |
| `browse.search_failed` | Excepción de repositorio durante la búsqueda | `error_code` |
| `browse.item_opened` | Solo cuando la ficha existe y se resolvió, incluida la caché | `item_key`, `item_kind`, `item_domain`, `catalog_code`, `cache_hit` |

Comunes: `event_id`, `event_name`, `event_version=1`, `occurred_at_utc`, `channel=browse`, `request_id`, `operation_id`, `locale`, `outcome`.

Códigos controlados implementados:

- `reason_code`: `invalid_domain`, `invalid_catalog`, `not_configured`, `rate_limited`.
- `error_code`: `repository_error` (fallback general `unknown_error`).
- `outcome`: `ok`, `no_results`, `rejected`, `failed`.
- `result_status`: `ok`, `no_results`.

`item_kind` se toma del `kind` normalizado por `CatalogRepository`. Se persiste solo si pertenece a la lista conocida. La lista preliminar de prestaciones (`medical_procedure`, `dental_procedure`, `imaging_procedure`, `nomenclator_procedure`) se usa solo para consultas futuras; `procedure` y `os_catalog_item` quedan como elementos de catálogo hasta aprobación.

## 6. Variables de entorno

| Variable | Propósito | Ejemplo no sensible | Sin configuración |
|---|---|---|---|
| `PORTAL_TELEMETRY_ENABLED` | Activa/desactiva la telemetría | `false` | Deshabilitada; Browse funciona igual |
| `PORTAL_TELEMETRY_DB_DSN` | DSN PostgreSQL dedicado | `pgsql:host=127.0.0.1;port=5432;dbname=origen_codes_test` | Deshabilitada |
| `PORTAL_TELEMETRY_DB_USER` | Rol de escritura mínima | `origen_browse_telemetry` | Deshabilitada |
| `PORTAL_TELEMETRY_DB_PASS` | Credencial del rol (solo en servidor) | (vacío en el ejemplo) | Deshabilitada |
| `PORTAL_TELEMETRY_DB_STATEMENT_TIMEOUT` | Timeout en segundos | `3` | Usa `PORTAL_DB_STATEMENT_TIMEOUT` o `3` |

No se incluyen contraseñas en el repositorio. No se modificó `.env` de producción.

## 7. Privilegios PostgreSQL requeridos

Para un rol dedicado aprobado, sustituyendo los marcadores de la migración:

```sql
GRANT USAGE ON SCHEMA os_browse_telemetry TO <ROL_TELEMETRIA>;
GRANT INSERT ON TABLE os_browse_telemetry.browse_event TO <ROL_TELEMETRIA>;
-- Requerido por ON CONFLICT (event_name, operation_id) DO NOTHING:
GRANT SELECT (event_name, operation_id) ON TABLE os_browse_telemetry.browse_event TO <ROL_TELEMETRIA>;
GRANT USAGE ON SCHEMA os_browse_telemetry TO <ROL_LECTURA_TELEMETRIA>;
GRANT SELECT ON TABLE os_browse_telemetry.browse_event TO <ROL_LECTURA_TELEMETRIA>;
```

- Sin `UPDATE` ni `DELETE` sobre telemetría; sin acceso a catálogos, UVR, `os_admin`, `os_customer` ni gobernanza.
- Sin ampliación de `origen_med`, `origen_admin` ni roles funcionales.
- `REVOKE ... FROM PUBLIC` ya está incluido en la migración.
- **Salvedad aprobada/observada en prueba:** PostgreSQL exige `SELECT` sobre las columnas de conflicto para `INSERT ... ON CONFLICT ... DO NOTHING`. En prueba se otorgó solo `SELECT(event_name, operation_id)` al writer (no SELECT completo de tabla). Esto debe quedar documentado y aprobado antes de productivo; alternativa: cambiar estrategia de idempotencia.

## 8. Procedimiento de instalación controlada (pendiente de autorización)

1. Confirmar la base: `origen_codes` o `origen_codes_test*`; la migración rechaza otras bases.
2. Crear el rol de escritura y, si corresponde, el rol de lectura con los privilegios mínimos anteriores (incluyendo `SELECT(event_name,operation_id)` para el writer si se mantiene `ON CONFLICT DO NOTHING`).
3. Ejecutar `sql/11_browse_telemetry/V14.001__browse_telemetry.up.sql`.
4. Ejecutar `sql/11_browse_telemetry/V14.001__browse_telemetry.verify.sql` y revisar que todas las comprobaciones devuelvan `true`.
5. Configurar `PORTAL_TELEMETRY_*` solo en el servidor de pruebas; dejar `PORTAL_TELEMETRY_ENABLED=false` hasta que la verificación termine.
6. Habilitar la telemetría, ejecutar unas búsquedas y una apertura de ficha, y confirmar los eventos con el rol de lectura.
7. Probar fallo de telemetría (DSN/credencial inválida) y confirmar que Browse responde normalmente; luego restaurar.
8. No replicar ninguno de estos pasos en producción sin autorización expresa.

## 9. Pruebas ejecutadas

| Comando / evidencia | Resultado |
|---|---|
| `php -l` sobre todos los archivos PHP creados/modificados | Sin errores de sintaxis |
| `php tests/browse_telemetry.php` | 22/22 comprobaciones correctas |
| `php tests/run.php` | 4702/4702 comprobaciones correctas |
| Migración `V14.001__browse_telemetry.up.sql` en `origen_codes_test_browse_p1` (DB de prueba aislada) | OK (`COMMIT`) |
| `V14.001__browse_telemetry.verify.sql` en DB de prueba | OK (6 checks en `t`, `ROLLBACK`) |
| Privilegios reales (`has_table_privilege`/`has_column_privilege`) en DB de prueba | OK: writer con `USAGE/INSERT` y `SELECT` solo en `event_name,operation_id`; sin SELECT completo/UPDATE/DELETE/TRUNCATE; reader con USAGE/SELECT; `origen_med` sin acceso a telemetría |
| Inserción real + idempotencia DB (`ON CONFLICT DO NOTHING`) | OK: misma operación = 1 fila; nueva operación inserta |
| Integración real service+recorder+DB de prueba (CLI) | OK: `search_executed` ok/no_results, `cache_hit=true` en repetición, `search_rejected` (`invalid_domain`), `search_failed` (`repository_error`), `item_opened` solo para ficha existente; inexistente no emitió `item_opened` |
| Fail-open (credencial de telemetría inválida, proceso aislado) | OK: Browse respondió normal (`search_ok=true`, detalle no encontrado), sin romper |
| Fail-open web (ventana con pass inválida, host de prueba) + recuperación | OK: no se insertaron eventos durante la ventana (count estable) y tras restaurar `.env`/reload PHP-FPM se insertaron eventos nuevos (`11:19:20`, `11:21:02`) |
| Privacidad de esquema/filas reales | OK: 25 columnas allowlist; sin columnas `q/query/ip/user_agent/cookie/token/session_id`; filas sin texto de consulta/PII/SQL |

Cobertura de `tests/browse_telemetry.php`:

- Eventos: búsqueda con/sin resultados, rechazo por validación, rate limit, fallo técnico, apertura válida, ficha inexistente, elemento no prestación y caché.
- Privacidad: `q`, `query_fingerprint`, IP, User-Agent, cookies, valores libres de filtros y campos no permitidos son descartados; no se crean cookies ni identificadores persistentes.
- Idempotencia: mismo `event_name + operation_id` no duplica; nueva solicitud y apertura posterior sí generan eventos; clave inválida impide `item_opened`.
- Fail-open: deshabilitada, base no disponible, error de inserción y excepción del repositorio; Browse mantiene resultados y errores originales.
- Integración: emisión en los puntos correctos, `BrowseController` sin telemetría, migración aditiva y verificador solo lectura.

Pruebas **no ejecutadas / pendientes**:

- Pruebas funcionales PostgreSQL completas (`tests/functional_postgres.php`) en entorno con `pdo_pgsql` y base aislada.
- Evidencia web explícita de `cache_hit=true` e `item_opened` (ya confirmados por integración real proceso+DB).
- Cualquier prueba, migración o despliegue en producción.

## 10. Verificación de privacidad

- No existe columna ni contexto persistido para `q`, texto libre, diagnósticos, IPs, User-Agent, cookies, tokens ni credenciales.
- `filter_keys`, `catalog_codes` y `domain_codes` se validan contra whitelist; los valores de filtro nunca se persisten.
- `item_key` es una clave técnica con formato estricto; `item_kind` es un `kind` normalizado, nunca una inferencia por nombre, código o similitud.
- `event_id`, `request_id` y `operation_id` son UUIDv4 generados en backend; no se leen del cliente ni se reutilizan entre solicitudes.
- No se introduce `session_key`, `origen_browse_sid`, `browse_session_id`, fingerprinting ni seguimiento entre visitas.
- No se identifica profesional ni organización; no se modifica autenticación ni sesión existente.
- Verificado en DB de prueba: no existen columnas sensibles (`q/query/ip/user_agent/cookie/token/session_id`) y las filas reales no contienen texto de búsqueda ni identificadores de persona.

## 11. Verificación fail-open

- Configuración incompleta: `BrowseTelemetryDatabase::available()` devuelve `false`; el recorder no intenta conexión.
- Error de conexión, inserción, timeout o excepción del repositorio: `BrowseTelemetryRecorder::record()` captura `Throwable`, no reintenta y emite como máximo un log técnico controlado (`browse_telemetry: write_failed`), sin PII ni mensaje crudo.
- Los resultados de `BrowseService::search()` y `detail()` no dependen del recorder; las pruebas lo confirman con un repositorio que falla.
- No se usa la auditoría de seguridad como sustituto del almacén de telemetría.
- Validado en prueba: credencial de telemetría inválida (proceso aislado) => Browse respondió normal. Ventana web con pass inválida (host de prueba) => count estable (sin inserts); tras restaurar `.env` y recargar PHP-FPM, volvió a insertar.

## 12. Incidencias encontradas y resueltas en prueba

- **DSN con typo (`dmname`)**: telemetría no insertaba por fail-open. Corregido en configuración del entorno de prueba.
- **Binding PDO JSONB/bool** (`portal/Repositories/BrowseTelemetryRepository.php`): `false` se casteaba a `''` (`invalid input syntax for type boolean: ""`) y arrays JSONB podían fallar según binding. Fix: serializar arrays JSONB y bindear bools como `'1'/'0'`. Verificado con `php -l`, `tests/browse_telemetry.php` (22/22) y `tests/run.php` (4702/4702).
- **Permisos para ON CONFLICT**: `INSERT ... ON CONFLICT (event_name, operation_id) DO NOTHING` requiere `SELECT` sobre columnas de conflicto. Se otorgó `SELECT(event_name,operation_id)` al writer en DB de prueba (mínimo necesario). Pendiente documentar/aprobar para instalación definitiva.
- **Permisos `.env` en host de prueba**: tras restore quedó con owner root y PHP-FPM no lo leyó; se corrigió owner/permisos y se recargó `php8.5-fpm`. Operativo, no de código.
- **UX Browse (pedido del usuario)**: Enter en búsqueda no disparaba submit; corregido en `web/assets/js/browse-explorer.js` (`keydown` Enter => `requestSubmit()`/submit del form), manteniendo flujo AJAX/clic existente. Validar en host de prueba con hard refresh/caché.

## 13. Limitaciones y decisiones pendientes

- P1 mide operaciones backend, no personas, profesionales ni organizaciones. No habilita métricas de adopción profesional.
- Las recargas y navegaciones nuevas cuentan como operaciones nuevas.
- `item_kind` permite distinguir prestaciones solo de forma agregada y con la lista aprobada; `procedure` y `os_catalog_item` siguen pendientes de clasificación (en evidencia real apareció `item_kind=synonym`).
- Sin política de retención aprobada: no hay purga ni anonimización automática.
- Sin dashboard, exportaciones ni endpoints nuevos: solo queda habilitada la consulta agregada posterior por roles autorizados.
- Pendiente: aprobar/documentar grant `SELECT(event_name,operation_id)` para writer o cambiar idempotencia; retención final; roles de lectura; esquema/event_version definitivo; agregados diarios; auditoría de acceso; despliegue controlado y ejecución autorizada en producción.

## 14. Confirmación

No se ejecutaron migraciones ni cambios en producción. La validación real se realizó en `origen_codes_test_browse_p1` (DB de prueba aislada). No se cambiaron DNS, Nginx, autenticación, cookies, UVR, API pública, Invoice Ninja ni dependencias. Quedan pendientes aprobación de instalación productiva y alineación final de despliegue/commit según el flujo de trabajo.
