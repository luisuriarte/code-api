# Implementación P1 de telemetría Browse

## 1. Estado y commits

| Campo | Valor |
|---|---|
| Rama | `main` |
| Tracking | `origin/main` (sin `ahead`/`behind` al inicio) |
| Commit inicial (HEAD) | `aeda9b2e656ff0a425aadb5d90e944f8f514163b` |
| Commit final | No creado. Los cambios quedan en el working tree para revisión; HEAD sigue siendo el commit inicial. |
| Working tree inicial | Limpio, sin archivos no rastreados |
| Ejecución en producción | Ninguna |

La instrucción de implementación prevaleció sobre la condición documental previa de “no implementar sin aprobación”. La aprobación operativa para **instalar** y las decisiones abiertas de la sección 14 de la especificación siguen pendientes.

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

**No ejecutada.** Debe ejecutarse manualmente en un entorno de prueba autorizado.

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
GRANT USAGE ON SCHEMA os_browse_telemetry TO <ROL_LECTURA_TELEMETRIA>;
GRANT SELECT ON TABLE os_browse_telemetry.browse_event TO <ROL_LECTURA_TELEMETRIA>;
```

- Sin `SELECT`, `UPDATE` ni `DELETE` sobre catálogos, UVR, `os_admin`, `os_customer` ni gobernanza.
- Sin ampliación de `origen_med`, `origen_admin` ni roles funcionales.
- `REVOKE ... FROM PUBLIC` ya está incluido en la migración.
- La verificación real con `has_table_privilege` / `has_sequence_privilege` **no se ejecutó**; debe hacerse en el entorno de prueba.

## 8. Procedimiento de instalación controlada (pendiente de autorización)

1. Confirmar la base: `origen_codes` o `origen_codes_test*`; la migración rechaza otras bases.
2. Crear el rol de escritura y, si corresponde, el rol de lectura con los privilegios mínimos anteriores.
3. Ejecutar `sql/11_browse_telemetry/V14.001__browse_telemetry.up.sql`.
4. Ejecutar `sql/11_browse_telemetry/V14.001__browse_telemetry.verify.sql` y revisar que todas las comprobaciones devuelvan `true`.
5. Configurar `PORTAL_TELEMETRY_*` solo en el servidor de pruebas; dejar `PORTAL_TELEMETRY_ENABLED=false` hasta que la verificación termine.
6. Habilitar la telemetría, ejecutar unas búsquedas y una apertura de ficha, y confirmar los eventos con el rol de lectura.
7. Probar fallo de telemetría (DSN inválido) y confirmar que Browse responde normalmente.
8. No replicar ninguno de estos pasos en producción sin autorización expresa.

## 9. Pruebas ejecutadas

| Comando | Resultado |
|---|---|
| `php -l` sobre todos los archivos PHP creados/modificados | Sin errores de sintaxis |
| `php tests/browse_telemetry.php` | 22/22 comprobaciones correctas |
| `php tests/run.php` | 4702/4702 comprobaciones correctas |

Cobertura de `tests/browse_telemetry.php`:

- Eventos: búsqueda con/sin resultados, rechazo por validación, rate limit, fallo técnico, apertura válida, ficha inexistente, elemento no prestación y caché.
- Privacidad: `q`, `query_fingerprint`, IP, User-Agent, cookies, valores libres de filtros y campos no permitidos son descartados; no se crean cookies ni identificadores persistentes.
- Idempotencia: mismo `event_name + operation_id` no duplica; nueva solicitud y apertura posterior sí generan eventos; clave inválida impide `item_opened`.
- Fail-open: deshabilitada, base no disponible, error de inserción y excepción del repositorio; Browse mantiene resultados y errores originales.
- Integración: emisión en los puntos correctos, `BrowseController` sin telemetría, migración aditiva y verificador solo lectura.

Pruebas **no ejecutadas**:

- Migración contra PostgreSQL real (sin autorización y sin `pdo_pgsql` en el entorno local).
- Verificación de privilegios reales con `has_table_privilege`.
- Pruebas funcionales PostgreSQL (`tests/functional_postgres.php`): requieren la extensión `pdo_pgsql` y base aislada.
- Cualquier prueba o despliegue en producción.

## 10. Verificación de privacidad

- No existe columna ni contexto persistido para `q`, texto libre, diagnósticos, IPs, User-Agent, cookies, tokens ni credenciales.
- `filter_keys`, `catalog_codes` y `domain_codes` se validan contra whitelist; los valores de filtro nunca se persisten.
- `item_key` es una clave técnica con formato estricto; `item_kind` es un `kind` normalizado, nunca una inferencia por nombre, código o similitud.
- `event_id`, `request_id` y `operation_id` son UUIDv4 generados en backend; no se leen del cliente ni se reutilizan entre solicitudes.
- No se introduce `session_key`, `origen_browse_sid`, `browse_session_id`, fingerprinting ni seguimiento entre visitas.
- No se identifica profesional ni organización; no se modifica autenticación ni sesión existente.

## 11. Verificación fail-open

- Configuración incompleta: `BrowseTelemetryDatabase::available()` devuelve `false`; el recorder no intenta conexión.
- Error de conexión, inserción, timeout o excepción del repositorio: `BrowseTelemetryRecorder::record()` captura `Throwable`, no reintenta y emite como máximo un log técnico controlado (`browse_telemetry: write_failed`), sin PII ni mensaje crudo.
- Los resultados de `BrowseService::search()` y `detail()` no dependen del recorder; las pruebas lo confirman con un repositorio que falla.
- No se usa la auditoría de seguridad como sustituto del almacén de telemetría.

## 12. Limitaciones y decisiones pendientes

- P1 mide operaciones backend, no personas, profesionales ni organizaciones. No habilita métricas de adopción profesional.
- Las recargas y navegaciones nuevas cuentan como operaciones nuevas.
- `item_kind` permite distinguir prestaciones solo de forma agregada y con la lista aprobada; `procedure` y `os_catalog_item` siguen pendientes de clasificación.
- Sin política de retención aprobada: no hay purga ni anonimización automática.
- Sin dashboard, exportaciones ni endpoints nuevos: solo queda habilitada la consulta agregada posterior por roles autorizados.
- Pendiente: retención final, roles de lectura, esquema/event_version definitivo, agregados diarios, auditoría de acceso y ejecución autorizada de la migración.

## 13. Confirmación

No se modificó código de producción fuera de los archivos listados; no se ejecutaron migraciones, no se conectó a PostgreSQL de producción, no se cambió configuración del VPS, DNS, Nginx, autenticación, cookies, UVR, API pública, Invoice Ninja ni dependencias. No se desplegó ningún cambio en producción.
