# CRUD administrativo directo y auditable de relaciones

**Convención:** `[H]` verificado en repositorio/documentación o en la salida del responsable · `[I]` inferencia · `[P]` propuesta.

**Estado:** aplicado en el VPS por el responsable; verificado en producción. **Sin commit, push ni deploy final por el agente.**

---

## 1. Decisión del usuario

`[H]` El usuario pidió «editar/agregar/borrar relaciones» y eligió **Directo con auditoría**: el cambio se aplica de inmediato por un rol con permiso, pero queda en `draft`/pendiente y **no se publica** hasta una revisión formal.

`[H]` Alcance elegido: **las tres tablas** — `os_catalog_relation`, `os_concept_mapping` y `os_oftar_nomenclador_match`.

`[H]` Restricciones vigentes: `os_catalog` es el motor único; `oftar` es `family_code`, nunca `domain_type`; no se inventan datos, aprobaciones ni equivalencias; `SIN_DATOS`/`GAP_DOCUMENTADO` no son `PASS`; sin endpoints por familia; `rejected`/`pending_review`/`draft` no son publicables.

### 1.1 Cómo buscar un código y editar sus relaciones

`[P]` 1. En **Administración → Relaciones**, usar **«Ver y editar relaciones de un código»**: elegir el catálogo (p. ej. `oftar-pr`) y buscar por código permanente (`OFT-PR-000001`), identificador (`460105`) o término. La búsqueda también reconoce sinónimos de `os_catalog_term`.

`[P]` 2. En los resultados, pulsar **«Ver relaciones»**. La vista queda centrada en ese ítem y muestra: relaciones entrantes y salientes, mapeos terminológicos y pares CAO/Regional ↔ OFT-PR.

`[P]` 3. En cada fila, **Editar** abre el formulario con los datos cargados; el cambio se graba como `draft`/`proposed` y la baja como `deprecated`/`rejected`. Nunca fija `approved`. El enlace conserva catálogo e ítem, así que al guardar se vuelve a la misma ficha.

`[P]` 4. Alternativamente, en **Gestión de catálogos** se elige el catálogo, se busca el código y se abre **«Detalle del código»**; allí hay un botón **«Gestionar relaciones»** que lleva a la misma vista centrada.

`[P]` 5. En **Gestión de catálogos**, el buscador acepta código permanente, identificador y término; la tabla muestra la columna **Identificadores** para que el código externo sea visible. El orden prioriza la coincidencia exacta.

---

## 2. Lo que se implementó

### 2.1 Capa SQL

`[P]` `sql/08_arquitectura/relaciones_crud_auditable.sql` crea `public.os_relation_admin_write(text, text, bigint, jsonb, text, bigint, text)`:

- `[P]` `SECURITY DEFINER`, `SET search_path = public, pg_temp`. `origen_admin` recibe solo `EXECUTE`; **no** recibe `INSERT`/`UPDATE`/`DELETE` sobre las tablas base.
- `[P]` Entidades admitidas: `catalog_relation`, `concept_mapping`, `nomenclador_match`. Operaciones: `create`, `update`, `delete`.
- `[P]` Motivo (`p_reason`) obligatorio, mínimo 4 caracteres; actor obligatorio. El motivo se guarda en la auditoría.
- `[P]` Devuelve `before`/`after` en JSONB para que PHP audite con el estado completo.

Estados forzados por la función:

| Entidad | Alta / edición | Baja lógica | CHECK de la tabla |
|---|---|---|---|
| `os_catalog_relation` | `draft` | `deprecated` | `('draft','reviewed','approved','deprecated')` |
| `os_concept_mapping` | `draft` | `deprecated` | `('draft','reviewed','approved','deprecated')` |
| `os_oftar_nomenclador_match` | `proposed` | `rejected` | `('proposed','approved','rejected')` |

`[H]` Los CHECK se verificaron en `sql/03_oftar/aprobar_mapeo_nomencladores_oftar.sql:200-221`, `sql/02_catalogs/origen_catalog_engine.sql:119-133` y `sql/03_oftar/nomencladores_oftar_mapping.sql:38-55`. La función **nunca escribe `approved`**.

`[P]` La función escribe solo columnas del esquema base ya existente. No usa `relation_type_code`, `relation_kind`, `valid_from`, `valid_to`, `reviewed_by` ni `reviewed_at` de `os_catalog_relation`, para no depender de las fases 3/5 que aún no se aplicaron en el VPS. Los metadatos (`os_mapping_metadata`) se escriben solo si `to_regclass('public.os_mapping_metadata')` existe.

`[P]` Deduplicación previa acorde a las UNIQUE reales de cada tabla; validación de enums y de existencia de ítems/sistemas; baja **lógica**, sin `DELETE FROM`, `TRUNCATE` ni `DROP TABLE`.

### 2.2 Capa PHP

`[P]` `portal/Repositories/RelationAdminRepository.php`:

- Lecturas por `PortalDatabase` (solo lectura); escritura por `AdminDatabase` + `os_relation_admin_write()`.
- `beginTransaction()` → función → `AuditLogger::record()` → `commit()`; cualquier fallo hace `rollBack()` (**fail closed**).
- `matchTarget()` resuelve el destino de un par por `os_catalog_identifier` con `system_name='NOMENCLADOR-AR'` y `cat.code='oftar-pr'`; **no** por `permanent_code`. Es el criterio del caso H-02 (`460105 → 306002` resuelve a `OFT-PR-000025`).
- Las listas de pares muestran `target_permanent_code` calculado por el mismo identificador, y `unresolved` cuando no hay resolución.

`[P]` `portal/Controllers/AdminRelationController.php`:

- `catalog.view` para consultar; `catalog.edit_draft` para escribir (permiso ya asignado a `superadmin`, `catalog_admin` y `editor` en `sql/09_admin/fase1_identidad.sql:233,246,254,261`). **No se crea un permiso nuevo.**
- CSRF en todo POST, whitelist de entidades, razón obligatoria, mensajes flash estables.
- El alta de relaciones y mapeos recibe códigos permanentes y los resuelve a `item_id` en el servidor, sin aceptar IDs arbitrarios del navegador.

`[P]` Rutas planas en `portal/Router.php`: `GET /admin/relations` y `POST /admin/relations` con `op=create|update|delete`. Sin endpoints por familia.

`[P]` Vista `portal/Views/admin/relations/index.php`: tres secciones, búsqueda, edición en línea, baja con confirmación, aviso explícito de «no publicable», `datalist` de destinos por identificador y visualización de la resolución `NOMENCLADOR-AR`. Enlace en el menú administrativo con `catalog.view`.

`[P]` Traducciones añadidas en `messages.es-AR.yaml`, `messages.es.yaml`, `messages.en.yaml` y `messages.pt-BR.yaml`. Etiquetas nuevas, sin tocar códigos ni `family_code`.

`[P]` `php tests/run.php` → **OK: 4149 comprobaciones** (antes: 4116). Se ajustó el conteo de artefactos SQL de 16 a 17 y se agregaron comprobaciones de la función, RBAC, CSRF, transacción, auditoría, resolución por identificador, vistas y traducciones. Las últimas 9 comprobaciones cubren la búsqueda por identificador/término y el foco por código.

---

## 3. Lo que NO se hizo

`[H]` El agente no ejecutó SQL en producción ni copió archivos al VPS; el responsable aplicó el SQL y copió los archivos, y verificó el resultado (sección 5). No hay commit, push ni deploy final.

`[H]` No se publicaron relaciones ni equivalencias: no se escribe `approved`, no se aprueban los 90 pares `proposed`, no se crean equivalencias clínicas a partir de las matrices (`propuesta_no_publicada`).

`[H]` No se cambió `family_code`, `domain_type`, contratos de API (`OFT-PR-NNNNNN`, `OFT-DX-NNNNNN`, `mappings`, `related_codes`, `uvr`, `data.relations{clinical,terminological}`) ni la decisión de publicación ya tomada (solo sostén técnico).

`[H]` No se crearon datos de prueba en producción.

---

## 4. Riesgos y límites

`[I]` El flujo gobernado anterior (`/admin/catalogs/proposals`) sigue existiendo y puede publicar cambios aprobados con `catalog.publish`. El CRUD directo **no** habilita esa publicación: un registro creado aquí queda `draft`/`proposed` hasta que una revisión formal decide.

`[I]` La baja lógica conserva la fila; el exclusionismo depende de que las proyecciones públicas sigan filtrando `review_status='approved'` (corrección ya aplicada en `CatalogRepository.php`).

`[I]` La resolución por identificador se muestra, pero el alta de un par no crea automáticamente una relación navegable. Publicar ese enlace sigue requiriendo revisión formal y el script correspondiente, corregido para resolver por identificador.

`[I]` Si `origen_admin` no tiene `EXECUTE` sobre la función porque el parche no se aplicó, el panel mostrará `relation_write_failed` y la transacción se revertirá; no escribirá parcialmente.

---

## 5. Ejecución en el VPS y pendiente final

### 5.1 Ejecución ya realizada por el responsable

`[H]` Backup `origen_codes_20261128_161717.dump` creado y listado con `pg_restore -l` (sha256 `002984910f4d3cb7a8a4f752529b2610f8b865e1f5cc376ab6ce7a1ff91afbab`).

`[H]` `php -l` sin errores en los cinco archivos PHP y `php tests/run.php` → `OK: 4140 comprobaciones` en el VPS. Los trece hashes de `/tmp/hashes_crud.txt` dieron `OK`.

`[H]` `sql/08_arquitectura/relaciones_crud_auditable.sql` aplicado por `postgres`: `CREATE FUNCTION`, `REVOKE`, `DO` y `COMMIT`, sin `ERROR`. Post-verificación `READ ONLY`: `ejecuta=t`, `owner=postgres`, `security_definer=t`, `ins/upd/del=f` para `origen_admin`, `auditoria_nueva=0` y conteos sin cambios (`os_catalog_relation reviewed=603`; `os_concept_mapping approved=2162`, `draft=2678`; `os_oftar_nomenclador_match approved=1`, `proposed=90`).

`[H]` El error de `/tmp/crud_pre.log` en `has_function_privilege` era esperado: la función aún no existía y `ON_ERROR_STOP=1` cortó la consulta antes de los conteos. No hubo escritura.

`[H]` Corrida v3 de T-01…T-38 ejecutada: `/tmp/T01_T38_sql_v3.log`, `EXIT=0`, `SIN FAIL`. T-31…T-34 cerrados con `X-API-Key` (T-32 `SIN_DATOS`); `Bearer` no llega al PHP por nginx, sin modificar la configuración.

`[H]` Panel: `/admin/login` → `200` y `/admin/relations` → `302` sin sesión en `https://med.origen.ar`. Falta la prueba con usuario `catalog.view` y sin permiso (403).

### 5.1.1 Ajuste de búsqueda y foco por código (working tree, sin subir al VPS)

`[H]` El responsable informó dos problemas de uso: la búsqueda de «Gestión de catálogos» no encontraba códigos y no era claro cómo ver/editar las relaciones de un código. `[I]` Causa raíz: `CatalogGovernanceRepository::items()` solo consultaba `permanent_code` y `preferred_term`, mientras el buscador público sí consulta `os_catalog_identifier` y `os_catalog_term`. Por eso búsquedas como `460105` o `11524-6` daban vacío en el panel administrativo.

`[P]` Cambios preparados localmente, **no copiados al VPS**:

- `CatalogGovernanceRepository`: la búsqueda incluye identificadores y términos, muestra la columna `identifiers` y ordena primero la coincidencia exacta; el listado ya no excluye ítems sin versión (`LEFT JOIN LATERAL`).
- `RelationAdminRepository`: nuevos `items()`, `item()`, `itemRelations()`, `itemMappings()` e `itemMatches()`; `itemByCode()` también resuelve identificadores. `matchTarget()` sigue resolviendo el destino CAO por `NOMENCLADOR-AR` (H-02 intacto).
- `AdminRelationController` y vista: formulario «Ver y editar relaciones de un código», candidatos con enlace «Ver relaciones», vista centrada en el ítem con relaciones entrantes/salientes, mapeos y pares, y enlaces de edición que conservan catálogo/ítem. La ficha del catálogo enlaza con esa vista.
- Cuatro traducciones actualizadas. `php -l` limpio y `php tests/run.php` → `OK: 4149 comprobaciones` en el working tree.

`[I]` El responsable probó esa UI en el VPS: el formulario «Ver y editar relaciones de un código», la columna `Identificadores` y el enlace «Ver relaciones» aparecen, por lo que el ajuste anterior ya estaría visible en el servidor. El agente no copió archivos ni ejecutó SQL en producción.

`[H]` Reportes posteriores del responsable:

1. En **Gestión de catálogos**, con `DENTAR-DX` seleccionado, buscar `caries` devuelve cero filas.
2. En **Relaciones**, el campo «Código» no muestra un listado; al escribir `DNT-PR-000001` aparecen dos candidatos, pero «Ver relaciones» muestra `0` en relaciones de catálogo, mapeos terminológicos y pares nomenclador ↔ OFT-PR.

`[P]` Segundo ajuste local, **también sin copiar al VPS**: el selector de catálogo del panel de relaciones se envía solo al cambiar (abre el listado de códigos del catálogo), el campo de búsqueda ofrece un `datalist` con códigos del catálogo, el listado vacío se rotula «Códigos del catálogo» y se añadieron las claves `lookup_list_hint` y `lookup_codes_title` en los cuatro idiomas. `php -l` limpio en los tres archivos PHP tocados y `php tests/run.php` → `OK: 4149 comprobaciones`.

`[H]` Nuevo reporte del responsable: en **Gestión de catálogos** eligió `DENTAR-PR`, buscó `Caries` y `DNT-PR-000001` y tampoco obtuvo filas; en **Relaciones** sigue sin verse el listado inicial de códigos. `[P]` Se amplió adicionalmente la búsqueda: ahora `CatalogGovernanceRepository::items()` y `RelationAdminRepository::items()` consultan `preferred_term` de **todas** las versiones/idiomas, no solo la última en `es-AR`. El listado inicial de códigos del panel de relaciones es justamente el cambio del segundo ajuste; si no aparece, el VPS todavía no tiene ese parche aplicado.

`[H]` Reporte posterior: en **Relaciones**, el selector rotulado «Código» (que en realidad elegía catálogo) no mostraba códigos y, junto a él, «Buscar» desplegaba decenas de códigos de todos los catálogos sin descripción. `[I]` La etiqueta usaba `admin.uvr.col_catalog`, cuyo valor es «Código»; y `codeHints` caía en `items($catalog, '')`, que con catálogo vacío devuelve los primeros 50 ítems globales. `[P]` Se agregó `admin.relations.col_catalog` («Catálogo») en los cuatro idiomas, el `datalist` solo se llena si hay catálogo o búsqueda, se muestran el término o el catálogo como contexto cuando no hay término, y la versión elegida para el término ignora valores vacíos.

`[H]` El responsable confirmó que el desplegable «Catálogo» seguía sin abrir opciones. `[I]` Causa raíz: `RelationAdminRepository::options()` evaluaba en una sola expresión lecturas de `os_relation_kind` y `os_relation_type`, tablas que **no están en el GRANT de `origen_med`**. La primera lectura lanzaba `RepositoryException`, el controlador devolvía `$options = []` y desaparecían también `catalogs`, `systems` y `match_targets`; el `datalist` seguía mostrando códigos porque `items()` solo usa tablas sí concedidas. `[P]` Se agregó `optionalRows()` y cada lectura de selector quedó aislada: una tabla sin permiso devuelve lista vacía sin tumbar las demás. `php tests/run.php` → `OK: 4256 comprobaciones`.

`[I]` Diagnóstico pendiente de datos, **solo para ejecución `READ ONLY` por el responsable**. La búsqueda de `Gestión de catálogos` está limitada al catálogo elegido y cubre `permanent_code`, `preferred_term` de todas las versiones, `os_catalog_identifier.value` y `os_catalog_term.term`; si `caries` no existe en el catálogo elegido, cero filas es el resultado correcto:

```sql
SELECT i.permanent_code, v.preferred_term, t.term, t.term_type
  FROM public.os_catalog_item i
  JOIN public.os_catalog c ON c.id = i.catalog_id AND c.code = 'dentar-dx'
  LEFT JOIN public.os_catalog_item_version v ON v.item_id = i.id
  LEFT JOIN public.os_catalog_term t ON t.item_version_id = v.id
 WHERE i.permanent_code ILIKE '%caries%'
    OR v.preferred_term ILIKE '%caries%'
    OR t.term ILIKE '%caries%'
 LIMIT 20;
```

`[H]` Para `DNT-PR-000001`, verificar primero que el ítem siga existiendo y en qué catálogo; la búsqueda exacta no puede fallar si esta consulta devuelve `dentar-pr`:

```sql
SELECT c.code AS catalog_code, i.id, i.permanent_code, i.status,
       (SELECT count(*) FROM public.os_catalog_item_version v WHERE v.item_id = i.id) AS versiones
  FROM public.os_catalog_item i
  JOIN public.os_catalog c ON c.id = i.catalog_id
 WHERE i.permanent_code = 'DNT-PR-000001';
```

`[I]` Para el foco con `0` filas, la vista consulta relaciones por `item_id` del ítem elegido, en ambos sentidos, y pares por identificadores del ítem. Si el ítem con relaciones es el del nomenclador (`01.01`) y se abre el candidato `DNT-PR-000001`, el foco no cruza automáticamente entre catálogos. Verificar con `READ ONLY`, sustituyendo `<item_id>` por el `id` mostrado en el candidato:

```sql
SELECT r.id, r.source_item_id, src.permanent_code AS source_code,
       r.target_item_id, tgt.permanent_code AS target_code,
       r.relation_type, r.review_status
  FROM public.os_catalog_relation r
  JOIN public.os_catalog_item src ON src.id = r.source_item_id
  JOIN public.os_catalog_item tgt ON tgt.id = r.target_item_id
 WHERE r.source_item_id = <item_id> OR r.target_item_id = <item_id>;

SELECT m.id, c.code AS catalog_code, i.permanent_code,
       sys.code AS system_code, m.external_code, m.review_status
  FROM public.os_concept_mapping m
  JOIN public.os_catalog_item i ON i.id = m.item_id
  JOIN public.os_catalog c ON c.id = i.catalog_id
  JOIN public.os_terminology_system sys ON sys.id = m.terminology_system_id
 WHERE m.item_id = <item_id>;

SELECT m.source_catalog_code, m.source_code, m.target_code, m.review_status
  FROM public.os_oftar_nomenclador_match m
 WHERE EXISTS (SELECT 1 FROM public.os_catalog_identifier si
                WHERE si.item_id = <item_id> AND si.value = m.source_code)
    OR EXISTS (SELECT 1 FROM public.os_catalog_identifier ti
                WHERE ti.item_id = <item_id> AND ti.value = m.target_code
                  AND ti.system_name = 'NOMENCLADOR-AR');
```

`[H]` No se ejecutó SQL ni se copió archivo al VPS para este ajuste; los hashes vigentes en `/tmp/hashes_crud.txt` quedaron desactualizados y deben recalcularse antes de cualquier subida.

`[P]` Hashes del estado actual del working tree, calculados localmente:

```text
da51c63185cb51431857bbcc632b52151e48c56854e54329623d826c41198f8e  portal/Repositories/CatalogGovernanceRepository.php
49576e4d9b15ef28427704b13af601fb313445fef23327e426e07400d36efe9f  portal/Admin/CatalogGovernanceService.php
c3a59669934e23a7fed7b8571e3b2d26249a6e263aa35bc59a8003ea8b631708  portal/Repositories/RelationAdminRepository.php
0ec3084272700187feebeefda7867a2375989388138645b81feb344f4e8bcc90  portal/Controllers/AdminRelationController.php
a7d170105bcb2623e4ac14dfb7b3e9a28c8a6c7a751b04dca430b55bce8255ed  portal/Views/admin/relations/index.php
b3d3e9f4311aa9df8ffd146cfb595741db926a4b82490036ec591d1cd99f2237  portal/Repositories/CatalogRepository.php
e22f1d6ea189819a36f4570393fefaa8ba565af85c82ac0d2e14092085b0d70d  portal/Controllers/AdminForm.php
ed2f4af39e43d95d625f3a611ea490aa5a418725c0a74d438a459a5af1b1859b  tests/run.php
9a0d282a2f6420e7966c2914a995d3ddb6df29beca35bcc441430c33fb148a56  tools/php/diagnose_catalog_search.php
23af413e45590b548d8214849467148a9c1c4cadcdd7be0b80a478e5b59eaf54  tools/php/diagnose_catalog_proposal.php
daa2971cf023d4573fb4effb14935622d9f46acae378b7aa4cfc3c7126c5baa8  sql/portal/03_origen_med_permisos_restricted_selects.sql
3a5de567ce96e4487faa3bb42dafba8f71021aeb308df1c70847e668720caebe  sql/portal/04_permisos_propuesta_catalogo.sql
74b74e8a73f962653ee161db48fc7f2aff321324bbbdb2d5c66a89a711ffb064  portal-clientes/Views/auth/login.php
93bba158b871155f07901f6cfcf24611013e0ade6508303dce4836f516353421  portal-clientes/Views/layouts/customer.php
50e282c46b83bce8f5fe2df8f06058403ee7f2e8f357259e6e7e21698cef6680  portal/Views/layouts/main.php
041aa7b63b26a01836f4cdfd9f5b584a721e634c53c31e484b085d692ce4e85d  portal/Views/layouts/admin.php
37bca3fe7e1531010f96dd80fa0b4d95f5d5b1455b378601d561d36ec823790c  portal/Views/partials/language-switcher.php
```

`[P]` El responsable indicó que **no se generen más parches**: la entrega al VPS es por archivos completos. `patches/admin_search_foco_relaciones.patch` queda en desuso; los hashes vigentes son los de arriba. El commit local `afb5c6d` del responsable agrupó una parte intermedia; el acta se actualiza aparte. El agente no hizo commit, push ni deploy.

`[P]` Script de diagnóstico `READ ONLY` para ejecutar en el VPS si el panel sigue vacío:

```bash
cd /var/www/html/origen.ar/code-api
php tools/php/diagnose_catalog_search.php dentar-pr DNT-PR-000001
php tools/php/diagnose_catalog_search.php dentar-dx Caries
```

Imprime el DSN sin contraseña, usuario, timeout, los permisos SELECT de las tablas de catálogo y detalle, el resultado de una consulta simple, la consulta ampliada, `CatalogGovernanceRepository::items()`, `item()`, el foco de relaciones, el conteo de relaciones internas y cada sección del detalle (`versions`, `relations`, `releases`, `languages`), con SQLSTATE y mensaje si alguna falla.

`[H]` El responsable ejecutó el script: la conexión es correcta (`dbname=origen_codes`, usuario `origen_med`), la consulta simple devuelve `1 fila(s)`, la consulta ampliada devuelve `25 fila(s)` para `Caries`, pero `CatalogGovernanceRepository::items()` devuelve `catalog_read_unavailable`. `[I]` Hipótesis de permisos descartada: `origen_med` **sí tiene SELECT** en las cuatro tablas clínicas, según `has_table_privilege`.

`[H]` Causa raíz definitiva: la consulta exacta del repositorio devuelve **`SQLSTATE 42601`, syntax error at or near "FROM"**. `$identifierColumns` terminaba en coma y se concatenaba justo antes de `FROM`, dejando `..., (SELECT ...) AS identifiers,\n FROM ...`. Lo mismo ocurría en `item()`, por lo que el detalle del código también fallaba.

`[P]` Corrección: se quitó la coma final de `$identifierColumns` en `items()` y `item()`. `tableExists()` también pasó a ser `tableReadable()` (`to_regclass()` + `has_table_privilege`), como defensa adicional. El controlador convierte cualquier `RepositoryException` en lista vacía, por eso el navegador no mostraba el error.

`[H]` Con los listados ya visibles, el responsable reportó que al abrir un código aparece «El código solicitado no existe». El script confirmó `CatalogGovernanceRepository::items()`, `item()` y `RelationAdminRepository::item()` correctos para `item_id = 1`. `[I]` Causa: `CatalogGovernanceService::item()` también llama a `CatalogGovernanceRepository::relations()`, que consulta `public.os_catalog_relation`; esa tabla **no figuraba en los GRANT de `origen_med`**. El `42501` se propagaba y el controlador mostraba el mensaje rojo aunque el código existiera.

`[P]` Corrección: `relations()` ahora captura `RepositoryException` y devuelve `[]`, igual que `languages()`, para que una sección opcional no invalide toda la ficha. Además se agregó `'os_catalog_relation'` a la lista y a la verificación de `sql/portal/03_origen_med_permisos_restricted_selects.sql`: es un SELECT de solo lectura, sin escritura ni permisos de administración. El diagnóstico ahora imprime los permisos de las tablas del detalle, el conteo de relaciones y cada sección por separado.

`[H]` El responsable confirmó que la ficha abre y las relaciones se ven. Observó dos detalles nuevos: en el panel de relaciones solo aparecía el código, sin el nombre de la fuente (por ejemplo «Nomenclador Odontológico»), y al proponer el cambio de categoría del concepto a «Procedimientos» apareció «El servicio no está disponible. Intente más tarde.»

`[P]` Para la fuente, `RelationAdminRepository` ahora selecciona `sc.name AS source_catalog_name`, `tc.name AS target_catalog_name` y `sys.name AS system_name`, y la vista los muestra con el código entre paréntesis. No se inventan nombres: se usan los de `os_catalog` y `os_terminology_system`.

`[P]` Para la propuesta, `sql/08_arquitectura/uvr_gobernanza_datos.sql` ya documenta este síntoma: sin `USAGE` sobre `public.os_governance_request_id_seq`, el primer INSERT de `propose()` falla; si falta `INSERT` en `os_admin.audit_log`, la auditoría fail-closed produce el mismo mensaje. Se agregó `sql/portal/04_permisos_propuesta_catalogo.sql`, aditivo e idempotente, que concede solo esos permisos y los verifica. El agente no lo ejecutó en producción.

`[H]` El responsable informó además que en edición aparece «Criterios clínicos» pero Code Browser dice «No hay criterios clínicos registrados en la fuente» para `DNT-PR-000001`. El editor muestra el campo aunque esté vacío; Code Browser solo lo muestra si hay texto en alguna versión legible.

`[P]` Se amplió `tools/php/diagnose_catalog_search.php` con una sección READ ONLY que imprime, para el `ITEM_ID` resuelto, todas las versiones con `criteria_len` y luego lo que `CatalogRepository::detailSections()` devuelve para `clinical_criteria`, `definition`, `clinical_scope`, `short_definition` y `lay_terms`. Permite distinguir dato no guardado/no publicado de problema de lectura pública sin inventar contenido.

`[H]` El responsable ejecutó el diagnóstico en el VPS: `DNT-PR-000001` tiene `item_id=1`; la versión `1763` (release `15`, `es-AR`) guarda `criteria_len 1108`, pero `CatalogRepository` emitió `Undefined array key "versions"` y `"terms"` en las líneas 2496/2519. `detailSections()` devolvía criterios solo por el respaldo de `dentar_concept_version`.

`[I]` Causa raíz: `loadOsCatalogVariants()` devuelve un mapa indexado por `item_id`, pero `osCatalogDetail()` lo recorría como si fuera un array plano `['versions' => ..., 'terms' => ...]`. Eso descartaba todas las versiones y términos de `os_catalog_item_version` en la ficha pública. `[P]` Se corrigió para usar `$variants[$itemId] ?? ['versions' => [], 'terms' => []]` en ambos recorridos.

`[H]` El responsable subió `CatalogRepository.php` y repitió el diagnóstico en el VPS: desaparecieron los `PHP Warning`, `criteria_len 1108` sigue en la versión `1763` y `detailSections()` devuelve `clinical_criteria: len 1132 … estado draft`. La diferencia de longitud es bytes UTF-8 (`strlen`) vs. caracteres (`length` de PostgreSQL), no un cambio de contenido. El responsable confirmó después: **Code Browser ya muestra los criterios clínicos**.

`[H]` El responsable aplicó `sql/portal/04_permisos_propuesta_catalogo.sql`; la verificación devolvió `t` para `public.os_governance_request`, su secuencia y `os_admin.audit_log`, pero el panel sigue respondiendo «El servicio no está disponible». `[I]` Falta el segundo destino de auditoría: `trg_os_governance_request_audit` no es `SECURITY DEFINER` e inserta en `public.os_audit_log` con los privilegios de `origen_admin`; `uvr_gobernanza_datos.sql` ya documenta `GRANT SELECT, INSERT ON TABLE public.os_audit_log` y `USAGE` sobre `public.os_audit_log_id_seq`. `[P]` Se agregaron ambos permisos y sus verificaciones al mismo archivo aditivo.

`[H]` El responsable volvió a aplicar el archivo corregido; las 5 verificaciones devolvieron `t`, pero el panel sigue con «El servicio no está disponible». Como los permisos ya están confirmados, el siguiente paso no puede ser otro grant a ciegas.

`[P]` Se creó `tools/php/diagnose_catalog_proposal.php`: usa la conexión administrativa real, reproduce los tres INSERT de `propose()` (solicitud, auditoría de la app y auditoría del trigger), usa IDs negativos para no avanzar secuencias y termina con `ROLLBACK`. Imprime `SQLSTATE` y mensaje de cada paso para identificar la sentencia que falla sin dejar datos.

`[H]` El responsable ejecutó el diagnóstico: los tres INSERT son `OK` y el `ROLLBACK` se completó. Por tanto el fallo del panel no está en los permisos ni en esas tres sentencias aisladas. `[P]` Se agregó al mismo diagnóstico una lectura de las 10 propuestas y las 10 entradas de auditoría recientes; no hay propuesta duplicada ni intento previo de `catalog_change_proposed`.

`[P]` Se agregó además una llamada real a `CatalogGovernanceService::propose()` con entrada mínima (`dentar-pr`, ítem 1, `CLIN-PROC`) dentro de una transacción de `AdminDatabase` que termina con `ROLLBACK`. Imprime la clase y el mensaje de la excepción exacta, para distinguir `catalog_read_unavailable`, `catalog_reference_unavailable`, `admin_database_unavailable` o `audit_unavailable` sin tocar datos persistentes.

`[H]` El responsable ejecutó esa llamada: `propose(): OK id=7`; el `ROLLBACK` se completó. El fallo del panel no está en la base ni en los permisos con la entrada mínima. `[I]` El ID `7` implica que la secuencia ya había entregado los IDs `2…6` en intentos anteriores sin filas persistentes, compatible con un error posterior al `INSERT` o con inserciones fallidas por restricción. `[P]` Se amplió el diagnóstico con los usuarios de `os_admin.app_user` y los `actor_user_id` de la auditoría web, y con una segunda llamada a `propose()` usando el payload completo del formulario de edición (release, término, criterios, relación e idioma leídos de la base), también con `ROLLBACK`.

`[H]` El responsable confirmó que ambas llamadas terminan `OK` (`id=8` y `id=9`) y que el error ocurre en **Catálogos → editar código → Guardar propuesta**. El actor web es `id=1`, existente en `os_admin.app_user`. `[I]` Como CLI y web usan la misma base y el mismo payload, la diferencia queda reducida al entorno PHP-FPM o al código cargado por éste (opcache/ruta distinta). `[P]` Se agregó un `error_log` temporal en `AdminForm::exception()` que registra solo la clase y el mensaje estable de la excepción; se retirará una vez identificada la causa.

`[H]` Tras subir `AdminForm.php` y reiniciar `php8.5-fpm`, el log de nginx mostró `RepositoryException: admin_database_unavailable`. Con los logs puntuales se obtuvo: `SQLSTATE=23503`, `insert or update on table "os_governance_request" violates foreign key constraint "os_governance_request_requested_by_user_id_fkey"`, `Key (requested_by_user_id)=(0) is not present in table "app_user"`.

`[I]` Causa raíz: `AdminGuard::require()` devuelve el actor con la forma `['user' => ['id' => …, 'email' => …], …]`, igual que en `UvrGovernanceService` y `GovernanceService`. `CatalogGovernanceService::actorId()`/`actorEmail()` y `RelationAdminRepository::write()` leían `$actor['id']`/`$actor['email']` en la raíz, por lo que en el panel se obtenían `0` y `''`. El CLI de diagnóstico pasaba el actor plano, por eso las pruebas daban `OK` y el navegador fallaba. En relaciones, `p_actor_email=''` además habría provocado `RELATION_ACTOR_REQUIRED`.

`[P]` Se alinearon ambos lectores a `$actor['user']['id']` y `$actor['user']['email']`; se actualizó el diagnóstico al mismo shape; se retiraron los tres logs temporales. `php -l` limpio y `php tests/run.php` → **`OK: 4159 comprobaciones`**.

`[H]` El responsable subió los archivos, reinició `php8.5-fpm` y confirmó: **la propuesta quedó registrada**. Con esto se cierra el error «El servicio no está disponible» del alta de propuestas. Sigue pendiente la revisión formal (dos aprobaciones), la decisión y la publicación manual, además de completar T-35/T-36 con verificación visual y la firma del acta. No se hizo commit, push ni deploy adicional.

`[P]` `php -l` limpio en los archivos PHP; `php tests/run.php` → **`OK: 4157 comprobaciones`**. No se escribió en la base, no se concedió ningún permiso desde el agente y no hubo commit, push ni deploy.

`[P]` Ajustes de UI pendientes de verificación visual en el VPS: en `portal-clientes/Views/auth/login.php` el enlace «Ir al Origen Salud» se movió dentro del `surface-card` del login, con separador y botón a ancho completo, igual que el enlace de retorno de `/admin/login`. `[I]` El responsable confirmó que ese botón quedó bien. `[P]` Los selectores de idioma del sitio principal (`portal/Views/partials/language-switcher.php`) y del Portal Cliente (`portal-clientes/Views/layouts/customer.php`) se reformularon con el patrón visual de `/admin/login`: botón con bandera rectangular 24×16, código en mayúsculas y chevron, menú desplegable con la opción activa en `bg-mint` y check. Se usa `<details>` para evitar depender de Flowbite/lucide en los portales públicos; se conservan las rutas localizadas de cada sitio y los atributos `hreflang`/`lang`/`aria-current`. `php -l` limpio en los tres archivos y `php tests/run.php` → **`OK: 4159 comprobaciones`**. No se copió ningún archivo al VPS.

`[P]` Favicon del sitio completo: `web/favicon.ico` y `web/favicon.png` ya existen en el DocumentRoot y se sirven como estáticos (`.htaccess` no los reescribe). Se agregaron las referencias en los tres layouts: `portal/Views/layouts/main.php`, `portal/Views/layouts/admin.php` y `portal-clientes/Views/layouts/customer.php`, con `rel="icon" sizes="any"` para ICO, `rel="icon" type="image/png"` y `rel="apple-touch-icon"` para PNG. `php -l` limpio y `php tests/run.php` → **`OK: 4159 comprobaciones`**.

### 5.2 Referencia de aplicación (para el expediente)

`[P]` 1. Aplicar `sql/08_arquitectura/relaciones_crud_auditable.sql` con `postgres`, tras backup verificado. Verificación `READ ONLY` posterior:

```sql
SELECT has_function_privilege(
  'origen_admin',
  'public.os_relation_admin_write(text,text,bigint,jsonb,text,bigint,text)',
  'EXECUTE'
);
SELECT review_status, count(*) FROM public.os_catalog_relation GROUP BY 1 ORDER BY 1;
SELECT review_status, count(*) FROM public.os_concept_mapping GROUP BY 1 ORDER BY 1;
SELECT review_status, count(*) FROM public.os_oftar_nomenclador_match GROUP BY 1 ORDER BY 1;
```

`[P]` 2. Copiar los archivos PHP, las cuatro traducciones y el enlace del menú; verificar `/admin/relations` con un usuario `catalog.view` y otro sin ese permiso (403).

`[P]` 3. Repetir la verificación original pendiente: aplicar `patches/verificacion_T01_T38_relaciones_transversales_v1_a_v3.patch`, ejecutar la v3 por `postgres` y capturar `/tmp/T01_T38_sql_v3.log`.

`[P]` 4. Repetir los `curl` autenticados con `X-API-Key: $API_KEY` sobre `/v1/catalogs`, `/v1/search?domains=oftar&q=OFT` y `/v1/catalogs/nomenclador-oftalmologico-cao-ar/items?limit=1`. No usar `Authorization: Bearer`: nginx no reenvía ese encabezado a PHP-FPM en este VPS.

`[P]` 5. Solo después de revisión formal y autorización explícita: commit, push, deploy y firma del acta. Rollback: restaurar backup `20261126` (ya verificado por el responsable).
