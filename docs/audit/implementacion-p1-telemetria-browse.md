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
| HEAD verificado en esta sesión | `8bce0c8` (`main`, tracking `origin/main`) |
| Working tree | Con cambios locales de cierre técnico (UUID CSPRNG + plantilla de grants + pruebas + este documento); sin commit/push |
| Ejecución en producción | Ninguna |

La aprobación operativa para **instalar en producción** sigue pendiente. Las decisiones abiertas de la especificación fueron cerradas en la sección 14 de este documento, salvo la implementación/prueba de la decisión UUID, que sigue bloqueante. La validación real se hizo en DB de prueba aislada `origen_codes_test_browse_p1` (no `origen_salud`).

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

### Pruebas no ejecutadas

- Suite completa de PHPUnit (`phpunit.xml`) y/o pruebas frontend: no ejecutadas.
- Prueba en navegador real contra el entorno de prueba (verificar navegación HTTP end-to-end): no ejecutada.
- Validación SQL de privilegios reales contra PostgreSQL de prueba: **no ejecutada** en esta sesión porque no hay cliente `psql` ni Docker disponible en este entorno local. La plantilla SQL y la aserción estática P1-30 sí fueron verificadas.
- No se ejecutaron pruebas contra producción.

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
- Decisiones cerradas en 14.2 (grant del writer, retención, rol de lectura y auditoría, clasificación de `item_kind`). Siguen bloqueando producción: la implementación/prueba de la decisión UUID (14.1), el reflejo del grant en la plantilla SQL, el nombre exacto del rol de lectura y la autorización expresa de despliegue.

## 14. Revisión final de cierre (2026-12-18)

Alcance de esta revisión: **solo lectura** de código, SQL, documentación e historial Git. No se ejecutaron pruebas, SQL, migraciones ni despliegue; no se modificó la implementación funcional. El único cambio es este documento y la corrección de su sección 1/8 para alinearlo con los commits publicados.

### 14.1 Hallazgo pendiente de resolver: fallback no criptográfico en UUID

- **Código:** `portal/Services/BrowseTelemetry.php:42-60`. `uuid4()` intenta `random_bytes(16)`; si falla, construye los 16 bytes con `mt_rand(0, 255)` (`:46-52`) y después fija bits de versión/variante (`:54-55`). El fallback fue introducido por `db5a986`, justamente el commit citado como implementación P1.
- **Requisito:** `docs/audit/especificacion-tecnica-telemetria-browse-fase-a.md:134` exige «UUIDv4/128-bit CSPRNG» generado en servidor; `:512-514` exige UUIDv4 de backend para `event_id`, `operation_id` y `request_id`. `mt_rand()` **no** es un generador criptográficamente seguro: el valor resultante tiene formato UUIDv4 pero no garantiza la entropía especificada.
- **Por qué no lo detectaron los tests:** `BrowseTelemetryRecorder::uuid()` (`:260-270`) valida solo el patrón de versión/variante; las comprobaciones de `tests/browse_telemetry_cases.php:337-338` validan formato, no origen de entropía. No hay ningún test que fuerce el fallo de `random_bytes()`.
- **Impacto:** los identificadores son correlación efímera, no secretos ni tokens de acceso; no hay PII, ni cambio de privilegios, ni regresión funcional. Es una desviación frente al requisito CSPRNG y frente al criterio de cierre manifestado, por lo que **bloquea la aprobación productiva** hasta resolverse.
- **Opciones (no implementadas aquí):**
  1. **Recomendada:** eliminar el fallback y, si el CSPRNG no está disponible, omitir la emisión de telemetría manteniendo el fail-open de Browse. Atención: `operationId()`/`requestId()` se obtienen en `BrowseService.php:62-63`, fuera del `try/catch` de `BrowseTelemetryRecorder::record()` (`:78-104`); sin proteger esa obtención, un fallo de CSPRNG sí rompería la búsqueda.
  2. **Alternativa mínima:** reemplazar `mt_rand(0, 255)` por `random_int(0, 255)`, que sí es CSPRNG. Cumple literalmente «sin fallback no criptográfico», pero conserva un fallback silencioso; requiere aprobación explícita.
- **Decisión cerrada (2026-12-18):** se aprueba la **opción 1**: eliminar el fallback y omitir la emisión de telemetría si el CSPRNG falla, conservando el fail-open de Browse. **No implementada en esta revisión**; su implementación y prueba siguen siendo requisito previo a producción.
- **Prueba futura obligatoria:** simular fallo de `random_bytes()` y verificar que Browse sigue respondiendo y que no se usa `mt_rand`/`uniqid`/`microtime`; añadir aserción estática que prohíba esos generadores en `BrowseTelemetry.php`.

### 14.2 Decisiones abiertas y cierre propuesto

| Tema | Estado verificado en código/prueba | Decisión cerrada (2026-12-18) y situación |
| --- | --- | --- |
| `SELECT(event_name, operation_id)` para el writer | En prueba se otorgó ese grant mínimo; es exigido por `ON CONFLICT (event_name, operation_id) DO NOTHING` (`BrowseTelemetryRepository.php:77-79`). La plantilla de grants de la migración (`:157-162`) **no** lo incluye; la documentación sí (sección 7). | **Aprobado** el grant mínimo de dos columnas como excepción documentada al principio de escritura exclusiva. Pendiente de reflejarlo en la plantilla de la migración y en el procedimiento productivo; no se modificó SQL en esta revisión. |
| Política de retención | `V14.001` declara explícitamente «sin eliminación automática ni política de retención ejecutada en P1» (`:9`). No hay job de purga ni anonimización. | **Aprobado: sin purga automática en P1.** Cualquier retención futura se implementará como migración separada y autorizada. |
| Roles definitivos de lectura | La migración solo revoca `PUBLIC`; el rol de lectura se crea fuera. `origen_med` no tiene acceso a telemetría. | **Aprobado: rol dedicado de solo lectura** (`USAGE` + `SELECT` en `os_browse_telemetry.browse_event`), sin acceso a catálogos ni auditoría. El nombre exacto se asigna en el procedimiento productivo. |
| Clasificación de `item_kind` | `KNOWN_KINDS` incluye `synonym`, `fsn`, `procedure`, `os_catalog_item`, etc. (`BrowseTelemetryRecorder.php:39-44`); `PROCEDURE_KINDS` es preliminar (`:46-50`) y `isProcedureKind()` existe (`:73-76`). En datos reales apareció `item_kind=synonym`. | **Aprobada la clasificación conservadora:** solo `medical_procedure`, `dental_procedure`, `imaging_procedure` y `nomenclator_procedure` cuentan como prestación. `synonym`, `procedure` y `os_catalog_item` quedan como elementos de catálogo. **No contar cada `item_opened` como consulta de prestación.** |
| Versión definitiva de eventos | `SCHEMA_VERSION = 1` (`BrowseTelemetryRecorder.php:30`); restricción `event_version >= 1` en la tabla (`:63`). | Cierre propuesto no sometido a votación: congelar `event_version=1` para P1; cambios semánticos futuros requieren nueva versión o nuevo `event_name`. Queda como recomendación operativa. |
| Agregados diarios | No hay tabla, vista ni job de agregados; solo índices sobre `occurred_at_utc`, `event_name`, `catalog_code`, `item_kind` (`V14.001:117-130`). | Cierre propuesto no sometido a votación: diferir a fase posterior. P1 entrega eventos crudos; no inventar métricas de adopción ni dashboards. |
| Auditoría de acceso a telemetría | No hay registro de lecturas dentro del esquema; la escritura es append-only y la migración revoca `PUBLIC`. | **Aprobado**: rol de lectura dedicado y registro de accesos mediante la auditoría estándar de PostgreSQL del administrador, con revisión periódica. |
| Instalación productiva | Migración ejecutada solo en `origen_codes_test_browse_p1`; `HEAD` en `4856d55`. | **No autorizada.** Requiere aplicar y probar la decisión de 14.1, reflejar los grants aprobados y emitir autorización escrita separada del procedimiento de la sección 8. |

### 14.3 Verificación documento ↔ commits

- El historial real publicado es: `db5a986` (servicios), `f8f94a4` → `e22900d` → `c653c17` (tres refinamientos de `BrowseTelemetryRepository`), `cfbb236` (Enter en `browse-explorer.js`), `a3f6da0` (documentación P1) y `4856d55` (auditoría de búsqueda multi-palabra). La sección 1 ahora refleja este orden; antes solo mencionaba `db5a986` y `cfbb236`.
- Antes de esta edición documental, `git status --short` estaba limpio en `4856d55`: no había cambios funcionales pendientes ni commits locales sin publicar. Esta revisión de cierre solo modifica `docs/audit/implementacion-p1-telemetria-browse.md`.
- Los hechos funcionales documentados siguen siendo válidos: mismos cuatro eventos, allowlist de 25 columnas, `ON CONFLICT DO NOTHING`, fail-open, separación de conexiones y validación real en `origen_codes_test_browse_p1`.
- Las dos discrepancias detectadas en esta revisión son el fallback `mt_rand` de 14.1 (decisión de eliminación aprobada, implementación pendiente) y la plantilla de grants incompleta de 14.2 (grant aprobado, reflejo en SQL pendiente). Ninguna se corrigió en código/SQL en esta revisión.

### 14.4 Gate de autorización (checklist)

Antes de autorizar la instalación en `origen_codes` deben estar marcados todos:

1. **UUID:** decisión tomada (eliminar fallback, sección 14.1); **falta implementarla y probarla**. Sigue bloqueante hasta que el código definitivo no contenga `mt_rand` y exista prueba de fallo de CSPRNG.
2. **Grant `SELECT(event_name, operation_id)`:** aprobado; pendiente reflejarlo en la plantilla SQL y en el procedimiento.
3. **Retención:** decidido «sin purga en P1»; sin acción adicional.
4. **Rol de lectura:** decidido rol dedicado + auditoría; pendiente asignar el nombre exacto en el procedimiento.
5. **Clasificación de `item_kind`:** decidida la lista conservadora de cuatro `procedure` kinds; sin acción adicional.
6. `event_version=1` congelado y agregados diferidos: recomendación operativa registrada.
7. Documentación alineada con `4856d55` (hecho en esta revisión).
8. Autorización expresa y separada para ejecutar la sección 8 en producción: **no concedida**.

**Estado del gate: NO aprobado.** No se ejecutó ningún paso productivo.

## 15. Confirmación actualizada

No se ejecutaron migraciones ni cambios en producción. La validación real se realizó en `origen_codes_test_browse_p1` (DB de prueba aislada). No se cambiaron DNS, Nginx, autenticación, cookies, UVR, API pública, Invoice Ninja ni dependencias. La alineación documento↔commits quedó verificada en la sección 14.3 contra `4856d55`. Las decisiones de permisos, retención, rol de lectura/auditoría y clasificación de `item_kind` quedaron cerradas en 14.2. Siguen pendientes, y bloquean producción, la implementación/prueba de la decisión UUID de 14.1, el reflejo del grant en la plantilla SQL y la autorización expresa de instalación productiva. Esta revisión de cierre fue solo lectura de código/SQL/historial: no se ejecutaron pruebas, SQL, migraciones ni despliegue, y no se modificó código funcional.
