# Implementación UVR multicatálogo (prioridad 1)

> Estado: **propuesta implementada en código, sin ejecutar en producción, sin commit/push**.
> Rama: `main` · HEAD base: `f4f2d0c` · Fecha: 2026-12-20.

## 1. Objetivo y alcance

Soportar UVR en Code/Browse para varios catálogos con precedencia
`nn-pmo`, `dentar-pr`, `oftar-pr`, y dejar la vía gobernada abierta para
catálogos profesionales compatibles posteriores, **reutilizando el motor
UVR/admin existente** (`portal/admin.php/gestion`, Fase 6 y U7-B).

No se reconstruyó el motor: se reutilizaron `os_catalog`, `os_catalog_item`,
`os_catalog_identifier`, `os_prestacion`, `os_prestacion_codigo`,
`os_uvr_prestacion_valuation`, los perfiles, componentes, conversiones,
autoría/validación y las vistas públicas ya existentes.

Fuera de alcance (según instrucción): deploy, VPS/DNS/Nginx, migraciones
productivas, commit/push, cambios de permisos `origen_med` y telemetría P1.

## 2. Estado previo verificado

| Comprobación | Resultado |
| --- | --- |
| `git status --short` antes de tocar archivos | limpio |
| `public.os_uvr_eligible_catalog` | solo `dentar-pr`, `oftar-pr` activos |
| `nn-pmo` | existe en `sql/02_catalogs/origen_catalog_engine.sql` como `product_role='catalog'`, pero no elegible UVR |
| `dentar-dx` / `oftar-dx` | existen, nunca elegibles |
| `CatalogReferenceRepository` | elegibilidad centralizada, sin lista negra hardcodeada |
| `v_os_uvr_prestacion_public` | filtraba publicación/estado/catálogo activo, **pero no vigencia ni tipo de prestación** |
| `UvrPublicRepository::publishedForItem()` | sin filtro de `valid_from` / `valid_to` |
| `UvrGovernanceService::valuations()` | N+1: `catalogCodesForPrestacionValuation()` por valoración |
| Admin vista A (`index`) | sin filtros de catálogo/especialidad/estado/validación/versión/código |

Claves i18n `admin.uvr.*` y `browse.uvr_published_*` ya existían en los cuatro
archivos `messages.*.yaml`; se agregaron solo las claves nuevas necesarias.

## 3. Cambios implementados

### 3.1 Elegibilidad (SQL)

- `sql/08_arquitectura/uvr_elegibilidad_catalogos.sql`
  - `IN ('dentar-pr', 'oftar-pr')` → `IN ('dentar-pr', 'nn-pmo', 'oftar-pr')`.
  - Comentarios de precedencia y reversión actualizados.
  - Sin `dentar-dx`, `oftar-dx`, `nbu`, `imagenes-ar` ni nomencladores externos.

- `sql/08_arquitectura/uvr_multicatalogo_prioridad1.sql` (**nuevo, versionado, aditivo**)
  - Confirma los tres catálogos canónicos en `os_uvr_eligible_catalog` con
    `ON CONFLICT ... DO UPDATE` (no borra nada).
  - Índices `IF NOT EXISTS` para `os_prestacion_codigo(catalog_code, external_code)`,
    `(catalog_code, item_id)`, `os_uvr_prestacion_valuation(review_status, published_at)`
    y `os_catalog_item(catalog_id, status)`.
  - Vista gobernada `public.v_os_uvr_multicatalog_work`: una fila por vínculo
    gobernado con catálogo, código original (`os_catalog_item.permanent_code`),
    prestación canónica, especialidad/scope, jurisdicción, metodología, versión,
    vigencia, autoría, estados de revisión y componentes/total derivados de
    `v_os_uvr_prestacion_total`.
  - Reglas de estado aplicadas en la vista:
    - `pc.correspondence_type IN ('corresponding','equivalent')`;
    - `pc.review_status IN ('approved','deprecated')`;
    - `p.is_valuable` **y** `p.prestation_type <> 'diagnostic_procedure'`;
    - `narrower|broader|related` no propagan; `draft|reviewed|proposed|rejected`
      no se exponen como confirmadas; `deprecated` queda solo como histórico.
  - `REVOKE ... FROM PUBLIC` y `GRANT SELECT` a `origen_admin` solo sobre la
    vista nueva. Sin `DROP`, `TRUNCATE`, `DELETE`, sin alterar tablas base ni
    `ALTER DEFAULT PRIVILEGES`, sin permisos nuevos para `origen_med`.
  - Envuelto en `BEGIN; ... COMMIT;` con preflight `to_regclass`.

- `sql/08_arquitectura/verificacion_uvr_multicatalogo_prioridad1.sql` (**nuevo**)
  - `BEGIN READ ONLY; ... ROLLBACK;`. Comprueba catálogos activos, ausencia de
    diagnósticos, vista e índices, estados de vínculos, filas no confirmadas,
    ausencia de diagnósticos en la vista de trabajo, exposición pública
    publicada+vigente y grants mínimos.

### 3.2 Repositorios y servicio

- `portal/Repositories/UvrRepository.php`
  - `hasMultiCatalogSchema()`: detecta la vista; si no existe, el panel conserva
    el comportamiento anterior (fail-safe, sin fingir datos).
  - `multiCatalogWork(array $catalogCodes)`: **una sola consulta** con IN por
    lote para catálogos visibles. Resuelve catálogo/código original/canónica y
    metadatos; elimina el N+1.
  - `originalCodesForValuations(array $valuationIds)`: **una sola consulta** con
    IN por lote para los códigos originales del listado.

- `portal/Admin/UvrGovernanceService.php`
  - `valuations()` usa la vista gobernada cuando está aplicada; si no, mantiene
    el flujo legacy con `prestacionValuations()` + `catalogCodesForPrestacionValuation()`.
  - `multiCatalogRow()`: proyección con todos los campos nuevos.
  - `filterValuations()`: filtros en memoria (sin consultas adicionales) para
    catálogo, especialidad, estado, estado del vínculo, versión, código original,
    prestación canónica, texto libre y `only_pending`.
  - Autoridad/validación se leen de la vista (`calculated_by_user_id`,
    `approved_by_user_id`, `source_reference`); no se inventan valores.
  - La cadena propuesta → revisión → decisión → publicación permanece intacta.

- `portal/Controllers/AdminUvrController.php`
  - Helper `uvrFilters()` normaliza y limita los parámetros GET (nunca llegan a SQL).
  - Vista A aplica `UvrGovernanceService::filterValuations()` y pasa opciones de
    catálogo/especialidad derivadas de los datos visibles.

- `portal/Views/admin/uvr/index.php`
  - Formulario de filtros: catálogo, especialidad, estado, estado del vínculo,
    versión, código original, prestación canónica, texto libre y solo pendientes.
  - Columnas nuevas: código original (+ catálogo), especialidad (+ jurisdicción),
    versión, vigencia y estado del vínculo. La publicación sigue sendo la acción
    gobernada existente para filas `approved`.

- `portal/Repositories/UvrPublicRepository.php`
  - `publishedForItem()` exige `published_at IS NOT NULL` y que `CURRENT_DATE`
    esté dentro de `valid_from`/`valid_to` cuando la fuente los declaró.
  - Selecciona `review_status` para mostrar el estado real.
  - Mantiene el bloqueo de `dentar-dx`/`oftar-dx` y la resolución por
    `item_id`, `external_code` y alternos.

- `portal/Views/partials/browse/detail/uvr.php`
  - Muestra autoridad/fuente (jurisdicción + metodología + catálogo) y estado de
    revisión, además de versión, vigencia, componentes, total e importe
    referencial derivado. Sin importes estimados.
  - **Contrato HTTP de Browse sin cambios**: se reutiliza la sección `uvr` ya
    existente adjuntada por `BrowseService`. No se agregaron rutas ni parámetros.

- `portal/translations/messages.{es,es-AR,en,pt-BR}.yaml`
  - Nuevas claves `browse.uvr_published_authority`, `browse.uvr_published_state`
    y `admin.uvr.{col_specialty,col_original_code,col_canonical_code,
    col_link_status,col_validity,only_pending,filter_submit,filter_clear}`.

### 3.3 Pruebas

- `tests/run.php`
  - Actualiza el invariante `UVR-ELIG-05` a las tres catálogos y el conteo de
    artefactos SQL de 18 a 19.
  - Agrega `UVR-MULTI-01..03`: estados/correspondencias sin similitud, filtros
    y loteo admin, y exposición pública publicada+vigente con autoridad/estado.
  - `require_once` de `UvrGovernanceService` para verificar la lógica real.

- `tests/uvr_multicatalog_cases.php` (**nuevo**): 15 casos ejecutables sin
  PostgreSQL. Valida invariantes de artefactos y ejecuta la lógica real de
  `UvrGovernanceService::filterValuations()` en combinación y en pendientes.

## 4. Cobertura de los 15 casos solicitados

| # | Caso | Evidencia |
| --- | --- | --- |
| C1 | Precedencia `nn-pmo`, `dentar-pr`, `oftar-pr` | `uvr_multicatalog_cases.php` C1; `UVR-ELIG-05` |
| C2 | Sin diagnósticos/insumos/anatomía como catálogo UVR | C2; migración sin `dentar-dx`/`oftar-dx`; verificador §2 |
| C3 | Elegibilidad centralizada, sin lista negra | C3; `CatalogReferenceRepository` |
| C4 | Sin fusión por similitud textual | C4; solo `os_prestacion_codigo` gobernado |
| C5 | `approved`/`deprecated` participan; no confirmadas no | C5; verificador §6 |
| C6 | `narrower`/`broader`/`related` sin propagación | C6; `UVR-MULTI-01` |
| C7 | Código original + catálogo + canónica preservados | C7; vistas SQL |
| C8 | Valores derivados del motor, no inventados | C8; `v_os_uvr_prestacion_total` |
| C9 | Autoría, validación, versión y vigencia en admin | C9; columnas de vista A |
| C10 | Sin N+1 (consultas por lote) | C10; `multiCatalogWork` + `originalCodesForValuations` |
| C11 | Filtros admin presentes y aplicados | C11; `UVR-MULTI-02` |
| C12 | Filtros combinados | C12; ejecución real contra filas de prueba |
| C13 | Solo pendientes de publicación | C13; ejecución real |
| C14 | Browse solo publicado+vigente, autoridad/estado | C14; `UVR-MULTI-03` |
| C15 | SQL aditivo/versionado y verificador read-only | C15; `BEGIN/COMMIT`, sin `DROP/TRUNCATE/DELETE` |

## 5. Ejecución real (evidencia)

Comandos ejecutados en este workspace, con resultados literales:

```
$ php -l portal/Repositories/UvrRepository.php
No syntax errors detected in portal/Repositories/UvrRepository.php
... (ídem para UvrPublicRepository, UvrGovernanceService, AdminUvrController,
     portal/Views/admin/uvr/index.php, portal/Views/partials/browse/detail/uvr.php,
     tests/uvr_multicatalog_cases.php y tests/run.php)

$ php tests/uvr_multicatalog_cases.php
OK: 15 comprobaciones (15 casos UVR multicatálogo).

$ php tests/run.php
browse_telemetry: write_failed
OK: 4721 comprobaciones.

$ php tests/browse_telemetry.php
OK: 30 comprobaciones de telemetría Browse P1.
```

`browse_telemetry: write_failed` es la línea ya presente en la suite base: la
telemetría es fail-open y la base de telemetría no está disponible en este
entorno; las 30 comprobaciones de P1 pasan y no se alteró ese subsistema.

**No se ejecutó** `tests/functional_postgres.php`: requiere una base aislada que
no está disponible aquí. **No se ejecutaron** los archivos SQL en ninguna base.
Por eso la verificación en base queda documentada como pendiente (§7).

## 5b. Incidente de despliegue parcial (2026-12-20 10:19)

Se reportó un fatal en producción:

```
Call to undefined method OrigenSalud\Portal\Repositories\UvrRepository::multiCatalogWork()
in portal/Admin/UvrGovernanceService.php:35
GET /admin/uvr
```

**Causa:** despliegue parcial de PHP. El servidor tenía el
`UvrGovernanceService` nuevo (línea 35 llama al método) pero el
`UvrRepository` anterior (sin `multiCatalogWork()`). **No está relacionado con
los SQL**: el código ya degrada al flujo previo si la vista no existe, y el
fatal ocurrió antes de cualquier consulta a la vista.

**Corrección aplicada en código:** guardas `method_exists()` en
`UvrGovernanceService::valuations()` para `multiCatalogWork()` y
`originalCodesForValuations()`, en `AdminUvrController::index()` para
`filterValuations()`/`uvrFilters()`, y valores por defecto para las variables
nuevas en la vista. Con cualquier mezcla de archivos antiguos/nuevos, el panel
muestra el listado previo en lugar de lanzar un fatal. Verificado por
`UVR-MULTI-04` (`php tests/run.php`: 4721 comprobaciones).

**Acción necesaria en el servidor:** subir de forma **consistente todos** los
archivos PHP modificados, en particular
`portal/Repositories/UvrRepository.php` junto con
`portal/Admin/UvrGovernanceService.php`, y recargar OPcache/FPM. La guarda evita
el fatal, pero para obtener las mejoras (sin N+1, filtros, metadatos) debe
estár el repositorio nuevo desplegado.

## 5c. Aplicación y verificación en producción por el responsable (2026-12-20)

El responsable ejecutó backup, las dos migraciones y el verificador read-only
en `origen_codes`. Resultados literales relevantes:

- `pg_dump -Fc` completado en `/tmp/origen_codes_antes_uvr.dmp`.
- `uvr_elegibilidad_catalogos.sql`: `INSERT 0 3`, `COMMIT`.
- `uvr_multicatalogo_prioridad1.sql`: 4 `CREATE INDEX`, `CREATE VIEW`, `COMMIT`;
  catálogos activos `dentar-pr`, `nn-pmo`, `oftar-pr`; `vistas_multicatalogo=1`.
- Verificador read-only:
  - catálogos canónicos activos con `product_role='catalog'` (3 filas);
  - `dentar-dx`/`oftar-dx`: **0 filas**;
  - vista de trabajo presente (`vista_trabajo=t`, `es_vista=t`);
  - 4 índices presentes;
  - vínculos gobernados: `nn-pmo/corresponding/approved=4083`,
    `oftar-pr/corresponding/approved=1`;
  - `vistas_no_confirmadas=0`, `diagnosticos_en_trabajo=0`,
    `filas_publicas_fuera_de_vigencia=0`;
  - `ROLLBACK` final (no escribió).

### Hallazgo 1: `nn-pmo` no aparece en «catálogos editables»

No es un problema de elegibilidad: la verificación §1 lo muestra activo.
`UvrGovernanceService::editableCatalogs()` filtra además por **grants RBAC por
catálogo** (`os_admin.catalog_grant` vía `visibleCatalogCodes()` →
`canAccess()`). El usuario autenticado tiene grants para `dentar-pr` y
`oftar-pr`, pero no para `nn-pmo`.

**Acción del responsable:** en Admin → Organizaciones → membresía → Grants,
agregar `nn-pmo` con `view` y `edit_draft` (y `propose`/`review`/`approve`/
`publish` según el rol), con `admin.grants.manage`. No requiere cambiar código
ni SQL de elegibilidad.

### Hallazgo 2: grants no mínimos en la vista nueva

El verificador §8 mostró `origen_admin` con
`DELETE,INSERT,REFERENCES,SELECT,TRIGGER,TRUNCATE,UPDATE` porque los
`DEFAULT PRIVILEGES` del esquema conceden ALL a cada objeto nuevo. La vista
tiene joins y no es *updatable*, pero se corrigió la migración para revocar
explícitamente antes de conceder `SELECT`, y se agregó la comprobación
`origen_admin_solo_select` al verificador.

**Corrección a aplicar en producción** (idempotente, sobre la vista ya creada):

```bash
sudo -u postgres psql -v ON_ERROR_STOP=1 -d origen_codes -c "\
  REVOKE ALL PRIVILEGES ON TABLE public.v_os_uvr_multicatalog_work FROM origen_admin; \
  GRANT SELECT ON TABLE public.v_os_uvr_multicatalog_work TO origen_admin;"
```

No toca `origen_med` ni tablas base.

## 6. Estado del working tree

```
 M portal/Admin/UvrGovernanceService.php
 M portal/Controllers/AdminUvrController.php
 M portal/Repositories/UvrPublicRepository.php
 M portal/Repositories/UvrRepository.php
 M portal/Views/admin/uvr/index.php
 M portal/Views/partials/browse/detail/uvr.php
 M portal/translations/messages.en.yaml
 M portal/translations/messages.es-AR.yaml
 M portal/translations/messages.es.yaml
 M portal/translations/messages.pt-BR.yaml
 M sql/08_arquitectura/uvr_elegibilidad_catalogos.sql
 M tests/run.php
?? sql/08_arquitectura/uvr_multicatalogo_prioridad1.sql
?? sql/08_arquitectura/verificacion_uvr_multicatalogo_prioridad1.sql
?? tests/uvr_multicatalog_cases.php
```

Diff de archivos modificados: 12 archivos, 543 inserciones, 39 borradas.
**No se hizo commit ni push.**

## 7. Pendiente para el responsable (no ejecutado por el agente)

1. Con backup verificado, aplicar en base **aislada** (nunca producción sin
   autorización):
   - `sql/08_arquitectura/uvr_elegibilidad_catalogos.sql`
   - `sql/08_arquitectura/uvr_multicatalogo_prioridad1.sql`
2. Ejecutar el verificador read-only:
   - `sql/08_arquitectura/verificacion_uvr_multicatalogo_prioridad1.sql`
   - `sql/08_arquitectura/verificacion_uvr_transversal.sql`
   - `sql/08_arquitectura/verificacion_uvr_browse.sql`
3. Si está disponible la base aislada, ejecutar `php tests/functional_postgres.php`.
4. Medir latencia de los índices trigram/`unaccent()` de la búsqueda Browse
   (tarea P1 pendiente, ajena a este cambio).
5. Catálogos profesionales compatibles posteriores se habilitan agregando filas
   a `public.os_uvr_eligible_catalog` con el mismo flujo gobernado; no hace falta
   tocar código ni listas hardcodeadas.

## 7b. Cierre operativo en producción (2026-12-22)

El responsable ejecutó en `origen_codes` los tres pasos pendientes y verificó el estado con una consulta `SELECT`-only de 10 comprobaciones (**10/10 `OK`**):

| Control | Resultado verificado |
| --- | --- |
| Catálogo `kinesiologia` activo | `1` (`product_role='catalog'`) |
| Ítems `KIN-PR` activos | `24 (KIN-PR-000001..KIN-PR-000024)` |
| Ítems con código anterior (`KF-*`/`KIN-2501xx`) | `0` |
| `os_catalog_identifier` `CODIGO_ANTERIOR` | `24` (trazabilidad conservada) |
| `os_catalog_identifier` `ORIGEN_KIN` primarios `KIN-PR-*` | `24` |
| Elegibilidad UVR activa | `dentar-pr, kinesiologia, nn-pmo, oftar-pr` |
| Diagnósticos UVR habilitados (`dentar-dx`, `oftar-dx`) | `0` |
| `origen_admin` solo `SELECT` en `v_os_uvr_multicatalog_work` | `true` |
| `origen_med` sin escritura en `v_os_uvr_multicatalog_work` | `true` |
| `os_admin.catalog_grant` para `nn-pmo` y `kinesiologia` | ambos con `view`, `edit_draft`, `propose`, `review`, `approve`, `publish` (`allowed=true`) |

Quedan fuera de este cierre, ajenos a UVR multicatálogo: `php tests/functional_postgres.php` en base aislada y la medición de latencia trigram/`unaccent()` de Browse P1.

## 8. Decisiones y límites

- No se modificaron valores publicados, conversiones ni perfiles.
- No se crearon prestaciones, vínculos ni componentes nuevos: la vista de
  trabajo solo lee lo ya gobernado.
- No se cambió el contrato HTTP de Browse; solo se enriqueció el contenido de
  la sección `uvr` ya existente con metadatos verificables.
- El modo multicatálogo es detectado en runtime; sin la migración aplicada, el
  panel y Browse mantienen exactamente el comportamiento previo.
- La telemetría P1 (`event_version=1`, UUID CSPRNG, allowlist, grants mínimos)
  no fue tocada.
