# Implementación P1 de telemetría Browse

## 1. Estado y commits

| Campo | Valor |
|---|---|
| Rama | `main` |
| Tracking | `origin/main` |
| Commit de implementación P1 | `db5a9862ac096f3d477c032a54cdd6777772af95` (`feat: add browse telemetry services for event tracking and recording`) |
| Commits posteriores de código | `f8f94a4`, `e22900d`, `c653c17` (refinamientos de `BrowseTelemetryRepository`); `cfbb236` (`feat: add browse-explorer.js script...`) |
| Commit de documentación P1 | `a3f6da0` (`docs: add implementation documentation for browse telemetry P1`) |
| Commit de auditoría multi-palabra | `4856d55` (`docs: add audit and technical design for multi-word search in Code Browser`) |
| Commit de cierre técnico | `a93826b` (`feat: implement browse telemetry services and database schema`) — UUID CSPRNG, protección fail-open en `BrowseService`, plantilla de grants SQL, pruebas P1-23..P1-30 y actualización documental |
| Commit de reconciliación documental | `2517de5` (`docs: add implementation documentation for browse telemetry P1`) |
| HEAD / working tree verificado (esta sesión) | `2517de5` (`main`, tracking `origin/main`); `origin/main` = `2517de5`; working tree con esta edición documental local sin commit (actualizado 2026-12-19 con E2E + autorización de producción) |
| Ejecución en producción | Ninguna |

La aprobación operativa para **instalar en producción** sigue pendiente. Los dos pendientes técnicos de la sección 14 (UUID/CSPRNG y plantilla de grants) están resueltos y publicados en `a93826b`, con pruebas automatizadas. La validación real de DB se hizo en `origen_codes_test_browse_p1` (no `origen_salud`); falta revalidar privilegios reales con roles definitivos, prueba end-to-end en navegador y autorización expresa.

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
- **Excepción aprobada (2026-12-18, sección 14.2):** PostgreSQL exige `SELECT` sobre las columnas de conflicto para `INSERT ... ON CONFLICT ... DO NOTHING`. Se aprueba el grant mínimo `SELECT(event_name, operation_id)` al writer (no SELECT completo de tabla) como excepción documentada al principio de escritura exclusiva. La plantilla de la migración (`V14.001__browse_telemetry.up.sql`) ya incluye ese grant y la nota de excepción (actualización 2026-12-19).

## 8. Procedimiento de instalación productiva (preparado, NO autorizado)

**Este procedimiento es un documento de preparación. No constituye autorización para ejecutarlo.** La autorización debe otorgarse por separado, por escrito, después de cerrar los temas de la sección 14. Ningún paso de esta sección se ejecutó en producción durante esta revisión; la ejecución real fue solo en `origen_codes_test_browse_p1`.

1. Confirmar la base: `origen_codes` o `origen_codes_test*`; la migración rechaza otras bases.
2. Crear el rol de escritura y, si corresponde, el rol de lectura con los privilegios mínimos anteriores. El rol de escritura requiere `USAGE` + `INSERT` y, por la idempotencia `ON CONFLICT (event_name, operation_id) DO NOTHING`, el grant explícito `SELECT(event_name, operation_id)` (solo esas dos columnas, aprobado como excepción).
3. Ejecutar `sql/11_browse_telemetry/V14.001__browse_telemetry.up.sql`. La plantilla de grants ya incluye `GRANT SELECT (event_name, operation_id) ON TABLE os_browse_telemetry.browse_event TO <ROL_TELEMETRIA>;`.
4. Ejecutar `sql/11_browse_telemetry/V14.001__browse_telemetry.verify.sql` y revisar que todas las comprobaciones devuelvan `true`.
5. Configurar `PORTAL_TELEMETRY_*` solo en el servidor de pruebas; dejar `PORTAL_TELEMETRY_ENABLED=false` hasta que la verificación termine.
6. Habilitar la telemetría, ejecutar unas búsquedas y una apertura de ficha, y confirmar los eventos con el rol de lectura.
7. Probar fallo de telemetría (DSN/credencial inválida) y confirmar que Browse responde normalmente; luego restaurar.
8. No replicar ninguno de estos pasos en producción sin autorización expresa.

## 9. Pruebas ejecutadas

### Pruebas automatizadas (PHP)

#### Lint PHP

Comando:

```bash
php -l portal/Services/BrowseTelemetry.php
php -l portal/Services/BrowseService.php
php -l portal/Services/BrowseTelemetryRecorder.php
php -l tests/browse_telemetry_cases.php
```

Resultado: **OK** (sin errores de sintaxis en los cuatro archivos).

#### Suite de telemetría

Comando:

```bash
php tests/browse_telemetry.php
```

Resultado: **30/30 comprobaciones OK**.

Cobertura clave:

- `search_executed` con resultados y con resultado vacío.
- `search_rejected` por dominio inválido y por rate limit.
- `search_failed` por excepción técnica del repositorio (código controlado).
- `item_opened` solo en ficha resuelta y con `item_key`/`item_kind` normalizados.
- No emisión de `item_opened` en ficha inexistente.
- Ficha de diagnóstico: no clasificada como prestación.
- Caché: cuenta como operación nueva y marca `cache_hit`.
- UUIDv4 generados en backend; columnas de lista normalizadas.
- Rechazo de campos sensibles/libres (`q`, fingerprint, IP, User-Agent, cookies, valores de filtro).
- Idempotencia por `event_name + operation_id`.
- Inserción posterior no bloqueada por ventana temporal.
- Fail-open: telemetría deshabilitada, DSN inválida y fallo de inserción.
- Verificaciones estáticas de código y migración (sin cookies/sesión/fingerprint/PII; migración aditiva con unicidad).
- `P1-23`: `uuid4()` genera UUIDv4 válido con CSPRNG por defecto.
- `P1-24`: `BrowseTelemetry.php` contiene `random_bytes(16)` y no contiene `mt_rand(`, `rand(`, `uniqid(` ni `microtime(`.
- `P1-25`: fallo simulado de CSPRNG en `uuid4()` lanza excepción y no devuelve UUID alternativo.
- `P1-26`: fallo de CSPRNG en `search()` no interrumpe la respuesta funcional y no emite eventos.
- `P1-27`: fallo de CSPRNG no interrumpe la respuesta de error de `search()`.
- `P1-28`: fallo de CSPRNG en `detail()` no interrumpe la ficha y no emite eventos.
- `P1-29`: tras restaurar el CSPRNG, Browse vuelve a emitir eventos con UUIDv4 válidos.
- `P1-30`: plantilla SQL de grants mínima con `SELECT (event_name, operation_id)` para el writer y sin grants amplios.

#### Verificación estática adicional (manual, sesión 2026-12-19)

Comprobación sobre `portal/Services/BrowseTelemetry.php`: `random_bytes=True`, `mt_rand=False`, `uniqid=False`, `microtime=False`.

#### Suite completa

Comando:

```bash
php tests/run.php
```

Resultado: **4710/4710 comprobaciones OK**.

#### Validación real de privilegios PostgreSQL (entorno de prueba)

Fecha: 2026-12-19. Host de prueba (`mail`, `/var/www/html/origen.ar/code-api`), DB `origen_codes_test_browse_p1`, usuario admin `postgres` vía `sudo -u postgres`. No producción.

Comandos/resultado:

- `SELECT current_database(), current_user;` → `origen_codes_test_browse_p1 | postgres`.
- `V14.001__browse_telemetry.verify.sql` (con `ON_ERROR_STOP=1`) → 6/6 `t`: `tabla_creada`, `columnas_allowlist_ok`, `unicidad_evento_operacion_ok`, `indices_agregados_ok`, `sin_acceso_publico_ok`, `comentario_tabla_ok`; `ROLLBACK`.
- Grants mínimos aplicados a roles de prueba `browse_telemetry_writer_test` / `browse_telemetry_reader_test` (`USAGE` schema; writer `INSERT` + `SELECT(event_name,operation_id)`; reader `SELECT` tabla; `REVOKE ALL` previo por rol).
- Writer (`SET LOCAL ROLE browse_telemetry_writer_test`): dos INSERT del mismo `event_name+operation_id` con `ON CONFLICT DO NOTHING` → `INSERT 0 1`, `INSERT 0 0`, `rows_in_tx=1`; `ROLLBACK`.
- Writer denegado (esperado, `permission denied`): `SELECT *`, `SELECT event_id`, `UPDATE`, `DELETE`, `TRUNCATE`.
- Writer permitido (excepción aprobada): `SELECT event_name, operation_id ... LIMIT 1` → OK (1 fila).
- Reader: `SELECT count(*)` → `118` (datos de prueba preexistentes); `INSERT` denegado; `DELETE` denegado.

No se reaplicó V14.001 (esquema/tabla ya existían). No se ejecutó en producción.

#### Prueba end-to-end en navegador (entorno de prueba)

Fecha: 2026-12-19. Entorno de prueba (navegador real, usuario). Resultado reportado: **pass funcional observado**.

- Con telemetría habilitada (`telemetry=true`): búsqueda `corneal` con resultados normales; búsqueda de término sin resultados con estado normal; apertura de ficha normal. Snapshot DB posterior mostró eventos recientes coherentes: `browse.search_executed` (`ok`, `result_status=ok`, `result_count>0`) y `browse.search_executed` (`no_results`, `result_count=0`) y `browse.item_opened` (`item_kind=os_catalog_item`, `item_domain=oftar`, `catalog_code=oftar-dx`). No se observan columnas sensibles en la consulta (solo metadatos allowlist).
- Con telemetría deshabilitada (`telemetry_false`) y mismas búsquedas: resultados UI normales; snapshot DB **idéntico** al anterior (misma fila tope `2026-12-19 13:42:54-03`) => **no se agregaron eventos nuevos** (fail-open / no-write confirmado en esta corrida).
- `search_failed` con `error_code=repository_error` aparece en filas previas (13:42:48-03 y anteriores) del histórico de prueba; no atribuible a esta corrida de deshabilitación y no bloqueó la UI.

Limitaciones de esta corrida E2E (no evidenciadas): no se capturó un caso con `cache_hit=true`; no se ejecutó un rechazo controlado específico (dominio inválido/filtro no permitido) con verificación de evento `*_rejected`/`reason_code`; no se repitió búsqueda idéntica para forzar cache hit observable. La prueba de deshabilitación valida fail-open/no-write, no un fallo interno de CSPRNG/DB con telemetría habilitada.

#### Instalación controlada en producción (`origen_codes`)

Fecha: 2026-12-19. Autorizada por el usuario. Host prod (`mail`, `/var/www/html/origen.ar/code-api`), admin `postgres`.

- Contexto verificado: `current_database=origen_codes`, `current_user=postgres`.
- Backup previo: `sudo -u postgres pg_dump -Fc -d origen_codes -f /var/backups/origen_codes/origen_codes_pre_v14_001_$(date +%F_%H%M%S).dump` (ejecutado antes de migración).
- Migración: `V14.001__browse_telemetry.up.sql` aplicada con `ON_ERROR_STOP=1` → `BEGIN/DO/CREATE SCHEMA/CREATE TABLE/CREATE INDEX x6/COMMENT x12/REVOKE x2/COMMIT`.
- Verificación: `V14.001__browse_telemetry.verify.sql` → 6/6 `t` (`tabla_creada`, `columnas_allowlist_ok`, `unicidad_evento_operacion_ok`, `indices_agregados_ok`, `sin_acceso_publico_ok`, `comentario_tabla_ok`), `ROLLBACK`.
- Roles/grants (mínimo privilegio): `browse_telemetry_writer` (LOGIN) y `browse_telemetry_reader` (NOLOGIN) creados; writer `USAGE` + `INSERT` + `SELECT(event_name,operation_id)`; reader `USAGE` + `SELECT`; `REVOKE ALL` previo por rol. `COMMIT`.
- Contraseña de `browse_telemetry_writer` establecida interactivamente (`\password`), no registrada.
- Validación de privilegios en prod: writer INSERT + idempotencia `ON CONFLICT` OK (`INSERT 0 1`, `INSERT 0 0`, `rows_in_tx=1`) con `ROLLBACK`; writer denegado `SELECT *` / `UPDATE` / `DELETE` (`permission denied`); reader denegado `INSERT` (`permission denied`); reader `SELECT count(*)` = `0` OK.
- `.env` productivo actualizado por el usuario para telemetría (valores no registrados en este doc).
- Smoke test prod con telemetría habilitada (2026-12-19): búsquedas realizadas por usuario. Lectura por `browse_telemetry_reader` en `origen_codes` mostró eventos nuevos coherentes: `search_executed` ok (`result_count` 2118/1948/1436/161, `result_status=ok`), `search_executed` no_results (`result_count=0`), `item_opened` ok (`item_kind=os_catalog_item`, `item_domain=oftar`, `catalog_code=oftar-dx`), y `search_failed` con `error_code=repository_error` (sin romper UI según reporte de uso). Sin columnas sensibles expuestas.
- Fail-open/no-write en prod (2026-12-19): con `PORTAL_TELEMETRY_ENABLED=0` el usuario realizó búsquedas; snapshot reader post-prueba mostró mismo tope (`2026-12-19 14:12:34-03`, mismas 5 filas) => sin eventos nuevos. **Restaurar `PORTAL_TELEMETRY_ENABLED=1` en `.env` prod si aún no se restauró** (confirmar estado final).
- Pendientes operativos: confirmación DBA de auditoría de acceso para `browse_telemetry_reader`; rotar contraseña de prueba del writer expuesta en historial shell (`browse_telemetry_writer_test` en `origen_codes_test_browse_p1`); registrar cambio en ticket/canal operativo.

### Pruebas no ejecutadas / pendientes

- Suite completa de PHPUnit (`phpunit.xml`) y/o pruebas frontend: no ejecutadas.
- E2E navegador: falta evidencia de `cache_hit=true` y de rechazo controlado (`reason_code`/`*_rejected`) en corrida dedicada.
- Confirmación DBA de auditoría de acceso PostgreSQL para rol de lectura productivo: pendiente (fuera del repo).
- Rotación de contraseña de prueba del writer expuesta en historial shell del servidor de prueba: pendiente.
- No se ejecutaron pruebas contra producción (pendientes smoke test controlado post-instalación).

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
- `item_kind` permite distinguir prestaciones solo de forma agregada, con la lista conservadora aprobada de cuatro `procedure` kinds (sección 14.2). `synonym`, `procedure` y `os_catalog_item` se tratan como elementos de catálogo; **no se cuenta cada `item_opened` como consulta de prestación**.
- Retención aprobada: sin purga ni anonimización automática en P1; cualquier política futura requiere migración separada y autorizada.
- Sin dashboard, exportaciones ni endpoints nuevos: solo queda habilitada la consulta agregada posterior por roles autorizados.
- Decisiones cerradas en 14.2 (UUID CSPRNG, grant del writer, retención, rol de lectura/auditoría, clasificación de `item_kind`). Implementación y pruebas de UUID/grant resueltas y publicadas en `a93826b`. Siguen pendientes antes de producción: nombre exacto del rol de lectura, validación real de privilegios en PostgreSQL aislado con roles definitivos, prueba end-to-end en navegador y autorización expresa de instalación.

## 14. Revisión final de cierre (2026-12-18)

Alcance de esta revisión: **solo lectura** de código, SQL, documentación e historial Git. No se ejecutaron pruebas, SQL, migraciones ni despliegue; no se modificó la implementación funcional. El único cambio es este documento y la corrección de su sección 1/8 para alinearlo con los commits publicados.

### 14.1 Hallazgo pendiente de resolver: fallback no criptográfico en UUID

- **Código original (resuelto):** `portal/Services/BrowseTelemetry.php` usaba `random_bytes(16)` y, ante excepción, caía a `mt_rand(0, 255)` (introducido por `db5a986`). Eso contradecía el requisito CSPRNG de la especificación (`:134`, `:512-514`).
- **Corrección aplicada (2026-12-19, publicada en `a93826b`):**
  - `BrowseTelemetry::uuid4()` usa exclusivamente `random_bytes(16)` (o el generador inyectable de pruebas) y **no** tiene fallback no criptográfico.
  - Si el CSPRNG falla o devuelve salida inválida, `uuid4()` lanza `RuntimeException` (`browse_telemetry: csprng_invalid_output` / excepción del generador); no devuelve un UUID alternativo.
  - `BrowseTelemetry` permite inyectar un generador con `setRandomBytesGenerator(?callable $generator)` solo para pruebas aisladas; `reset()` lo limpia.
  - `BrowseService::search()` y `BrowseService::detail()` obtienen `operationId()`/`requestId()` dentro de un `try/catch` limitado a la instrumentación. Si falla, dejan los IDs en `null` y continúan la respuesta funcional.
  - Los helpers `reject` / `emitExecuted` / `emitItemOpened` no emiten telemetría cuando faltan IDs válidos. La captura no envuelve la lógica funcional de búsqueda/ficha.
- **Confirmaciones:**
  - No quedan `mt_rand(`, `rand(`, `uniqid(` ni `microtime(` en `portal/Services/BrowseTelemetry.php`; sí permanece `random_bytes(16)`.
  - Un fallo simulado de CSPRNG no interrumpe `search()` ni `detail()` y no inserta eventos (P1-25/26/27/28).
  - Tras restaurar el CSPRNG, la emisión vuelve a funcionar con UUIDv4 válidos (P1-29).

### 14.2 Decisiones y estado

| Tema | Estado verificado en código/prueba | Decisión / situación (2026-12-18/19) |
| --- | --- | --- |
| `SELECT(event_name, operation_id)` para el writer | Exigido por `ON CONFLICT (event_name, operation_id) DO NOTHING` (`BrowseTelemetryRepository.php:77-79`). | **Aprobado** (2026-12-18). Plantilla publicada (`a93826b`) verificada por P1-30. **Validado en PostgreSQL de prueba** `origen_codes_test_browse_p1` (2026-12-19): INSERT+ON CONFLICT OK, denegados SELECT*/UPDATE/DELETE/TRUNCATE, permitido SELECT(event_name,operation_id). Nombres productivos confirmados por usuario: `browse_telemetry_writer` / `browse_telemetry_reader`. Instalación en producción autorizada por usuario (2026-12-19), pendiente de ejecución controlada. |
| Política de retención | `V14.001` declara «sin eliminación automática ni política de retención ejecutada en P1». | **Aprobado: sin purga automática en P1.** Cualquier retención futura requiere migración separada y autorizada. |
| Roles definitivos de lectura | La migración solo revoca `PUBLIC`; el rol de lectura se crea fuera. `origen_med` no tiene acceso a telemetría. | **Aprobado: rol dedicado de solo lectura** (`USAGE` + `SELECT` en `os_browse_telemetry.browse_event`), sin acceso a catálogos ni auditoría. Nombre exacto pendiente en el procedimiento productivo. |
| Clasificación de `item_kind` | `KNOWN_KINDS`/`PROCEDURE_KINDS` en `BrowseTelemetryRecorder.php:39-50`; en datos reales apareció `item_kind=synonym`. | **Aprobada clasificación conservadora:** solo `medical_procedure`, `dental_procedure`, `imaging_procedure`, `nomenclator_procedure` cuentan como prestación. `synonym`, `procedure`, `os_catalog_item` = catálogo. **No contar cada `item_opened` como consulta de prestación.** |
| Versión definitiva de eventos | `SCHEMA_VERSION = 1` (`BrowseTelemetryRecorder.php:30`); `event_version >= 1` en tabla. | Recomendación operativa (no votada): congelar `event_version=1` para P1; cambios semánticos futuros = nueva versión/nombre. |
| Agregados diarios | Sin tabla/vista/job; solo índices base en V14.001. | Recomendación operativa (no votada): diferir; P1 entrega eventos crudos. |
| Auditoría de acceso a telemetría | Escritura append-only; `PUBLIC` revocado; sin registro de lecturas en el esquema. | **Aprobado**: rol de lectura dedicado + registro de accesos vía auditoría estándar PostgreSQL del administrador, con revisión periódica. |
| Instalación productiva | **Ejecución controlada en curso/cierre técnico (2026-12-19, autorizada por usuario)** en `origen_codes`. Backup OK. V14.001 up.sql aplicado + verify 6/6 `t`. Roles `browse_telemetry_writer` (LOGIN) / `browse_telemetry_reader` (NOLOGIN) con grants mínimos. Privilegios prod OK. `.env` actualizado. Smoke test prod OK. Fail-open/no-write con telemetría deshabilitada OK (sin eventos nuevos). | **Pendiente cierre operativo**: confirmar restauración `PORTAL_TELEMETRY_ENABLED=1` en prod, confirmación DBA de auditoría, rotación de clave de prueba expuesta, registrar en ticket/canal de cambio. |

### 14.3 Verificación documento ↔ commits / working tree

- Historial publicado (verificado): `db5a986` (servicios), `f8f94a4` → `e22900d` → `c653c17` (refinamientos de `BrowseTelemetryRepository`), `cfbb236` (Enter en `browse-explorer.js`), `a3f6da0` (documentación P1), `4856d55` (auditoría de búsqueda multi-palabra), `8bce0c8` (docs P1), `a93826b` (cierre técnico UUID/grants/pruebas), `2517de5` (docs P1, HEAD).
- Estado verificado en esta sesión: antes de esta edición `git status --short` limpio; `git branch -vv` = `main ... 2517de5 [origin/main]`; `git ls-remote --heads origin main` = `2517de5`. Esta edición deja solo `docs/audit/implementacion-p1-telemetria-browse.md` modificado localmente.
- Los hechos funcionales de P1 siguen siendo válidos: mismos cuatro eventos, allowlist de 25 columnas, `ON CONFLICT DO NOTHING`, fail-open, separación de conexiones y validación real previa en `origen_codes_test_browse_p1`.
- Las discrepancias de 14.1/14.2 (fallback `mt_rand` y plantilla de grants incompleta) quedaron resueltas en código/SQL publicado en `a93826b`; esta edición solo reconcilia la documentación.

### 14.4 Gate de autorización (checklist)

Antes de autorizar la instalación en `origen_codes` deben estar marcados todos:

1. **UUID/CSPRNG:** **resuelto y publicado en `a93826b`** (sin fallback no criptográfico; fail-open ante fallo de CSPRNG; P1-23..P1-29).
2. **Grant `SELECT(event_name, operation_id)`:** **aprobado, reflejado en plantilla SQL publicada** (P1-30) y **validado con roles reales en PostgreSQL de prueba** (`origen_codes_test_browse_p1`, 2026-12-19). Falta ejecución autorizada en producción.
3. **Retención:** decidido «sin purga en P1»; sin acción adicional.
4. **Rol de lectura:** decidido rol dedicado + auditoría. **Nombres confirmados por usuario (2026-12-19):** writer `browse_telemetry_writer`, reader `browse_telemetry_reader`. Falta confirmación DBA de auditoría y creación/aplicación en producción.
5. **Clasificación de `item_kind`:** decidida la lista conservadora de cuatro `procedure` kinds; sin acción adicional.
6. `event_version=1` congelado y agregados diferidos: recomendación operativa registrada.
7. **Documentación alineada** con `a93826b` (hecho en esta revisión).
8. Autorización expresa y separada para ejecutar la sección 8 en producción: **no concedida**.

**Estado del gate técnico de código/pruebas automatizadas: resuelto para los dos pendientes de la sección 14.**  
**Estado del gate de validación en prueba: avanzado** (verify SQL 6/6, privilegios reales OK y E2E navegador parcial OK en `origen_codes_test_browse_p1`; falta evidencia de cache hit/rechazo controlado dedicado).  
**Estado del gate de producción: AUTORIZADO y EJECUTADO CONTROLADAMENTE (2026-12-19, cierre técnico)**. Completado en `origen_codes`: backup previo, V14.001 aplicado, verify 6/6, roles `browse_telemetry_writer`/`browse_telemetry_reader` con grants mínimos, validación de privilegios OK, `.env` actualizado por usuario, smoke test OK, fail-open/no-write OK con telemetría deshabilitada. Pendiente operativo: confirmar `PORTAL_TELEMETRY_ENABLED=1` restaurado en prod, confirmación DBA de auditoría, rotación de clave de prueba expuesta, registro en ticket/canal de cambio. No ejecutar fuera de `origen_codes`/`origen_codes_test*`; no tocar `origen_med`/`origen_admin`.

### 14.5 Cierre técnico (2026-12-19)

Cambios efectuados (solo los dos pendientes), publicados en `a93826b`:

- `portal/Services/BrowseTelemetry.php`: eliminado `mt_rand()` fallback; `uuid4()` usa solo CSPRNG; se agregó `setRandomBytesGenerator()` para pruebas; `reset()` limpia el generador; excepción controlada si la salida CSPRNG es inválida.
- `portal/Services/BrowseService.php`: `operationId()`/`requestId()` protegidos por `try/catch` limitado a instrumentación en `search()` y `detail()`; no se emite telemetría si faltan IDs; no se captura la lógica funcional.
- `sql/11_browse_telemetry/V14.001__browse_telemetry.up.sql`: plantilla de grants actualizada con `GRANT SELECT (event_name, operation_id) ... TO <ROL_TELEMETRIA>;` y nota de excepción.
- `tests/browse_telemetry_cases.php`: agregadas P1-23..P1-30 (UUID válido, aserción estática de generadores prohibidos, fallo CSPRNG en `uuid4()`, fail-open en `search()`/respuesta de error/`detail()`, restauración de CSPRNG, plantilla de grants).
- `docs/audit/implementacion-p1-telemetria-browse.md`: actualizado procedimiento, pruebas, decisiones y gate.

Pruebas ejecutadas en este entorno (PHP 8.2.12 CLI, Windows):

| Prueba | Resultado |
| --- | --- |
| `php -l portal/Services/BrowseTelemetry.php` | OK |
| `php -l portal/Services/BrowseService.php` | OK |
| `php -l portal/Services/BrowseTelemetryRecorder.php` | OK |
| `php -l tests/browse_telemetry_cases.php` | OK |
| `php tests/browse_telemetry.php` | **30/30 OK** |
| `php tests/run.php` | **4710/4710 OK** |
| Verificación estática manual `random_bytes/mt_rand/uniqid/microtime` | `random_bytes=True`, `mt_rand=False`, `uniqid=False`, `microtime=False` |
| Privilegios reales en PostgreSQL de prueba | **OK (2026-12-19, `origen_codes_test_browse_p1`)**: verify 6/6; writer INSERT+ON CONFLICT OK/rollback; writer denegado SELECT*/UPDATE/DELETE/TRUNCATE; writer SELECT(event_name,operation_id) OK; reader SELECT OK, INSERT/DELETE denegados. |

Confirmaciones:

- Fallback no criptográfico eliminado.
- El fallo del CSPRNG no interrumpe Browse (`search()` y `detail()` siguen respondiendo).
- No se intenta insertar evento sin IDs válidos.
- Plantilla SQL de grants actualizada con SELECT limitado a `(event_name, operation_id)`.
- No se ejecutaron migraciones, no se modificó producción/VPS/DNS/Nginx/`.env`. El código quedó commiteado/publicado en `a93826b`; esta reconciliación documental queda local hasta nuevo commit.

## 15. Confirmación actualizada

Durante esta reconciliación no se tocaron DNS, Nginx, autenticación, cookies, UVR, API pública, Invoice Ninja ni dependencias. No se tocó `origen_med`/`origen_admin`.

Estado real verificado:
- Código y pruebas de los dos pendientes técnicos (UUID/CSPRNG y plantilla de grants) publicados en `a93826b` (`main` = `origin/main`).
- Pruebas automatizadas ejecutadas localmente: lint PHP OK (4 archivos), `php tests/browse_telemetry.php` **30/30 OK**, `php tests/run.php` **4710/4710 OK**.
- Validación PostgreSQL real en prueba (2026-12-19, `origen_codes_test_browse_p1`, admin `postgres`): verify V14.001 6/6 OK; grants mínimos aplicados a `browse_telemetry_writer_test`/`browse_telemetry_reader_test`; writer INSERT+ON CONFLICT idempotente OK (ROLLBACK); writer denegado SELECT*/UPDATE/DELETE/TRUNCATE; writer permitido SELECT(event_name,operation_id); reader SELECT OK, INSERT/DELETE denegados.
- E2E navegador en prueba (2026-12-19): UI normal para `corneal` y término sin resultados. Con telemetría habilitada se observaron eventos recientes (`search_executed` ok/no_results, `item_opened`). Con telemetría deshabilitada, mismas búsquedas sin nuevos eventos (snapshot idéntico) y UI normal (fail-open/no-write observado). No evidenciado: `cache_hit=true` ni rechazo controlado dedicado.
- **Producción (`origen_codes`, 2026-12-19, autorizado por usuario):** backup previo OK (`/var/backups/origen_codes/origen_codes_pre_v14_001_<timestamp>.dump`), V14.001 up.sql aplicado (COMMIT), verify 6/6 OK (ROLLBACK), roles `browse_telemetry_writer` (LOGIN) / `browse_telemetry_reader` (NOLOGIN) creados con grants mínimos, password de writer seteada interactivamente, validación de privilegios OK (writer INSERT+conflicto idempotente ROLLBACK; denegados SELECT*/UPDATE/DELETE; reader SELECT count=0 e INSERT denegado). `.env` actualizado por usuario. Smoke test prod: eventos observados (search_executed ok/no_results, item_opened; también search_failed repository_error en histórico) vía rol reader. Fail-open/no-write en prod verificado con `PORTAL_TELEMETRY_ENABLED=0` (snapshot sin eventos nuevos).
- Autorización de producción: concedida por el usuario en conversación (2026-12-19); registrar también en ticket/canal de cambio operativo.

Pendientes operativos finales: confirmar que `PORTAL_TELEMETRY_ENABLED=1` quedó restaurado en prod; confirmación DBA de auditoría de acceso PostgreSQL para rol de lectura; rotar contraseña de prueba del writer expuesta en historial shell del servidor de prueba; registrar cierre en ticket/canal de cambio.
