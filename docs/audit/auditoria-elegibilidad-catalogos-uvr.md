# Auditoría y adecuación del módulo UVR — Elegibilidad de catálogos prestacionales

**Proyecto:** Origen Salud (`code-api`)  
**Fecha:** 2026-12-16  
**Estado:** FASE 1–3 implementadas en el repositorio local (ver informe en [`docs/audit/implementacion-elegibilidad-catalogos-uvr.md`](implementacion-elegibilidad-catalogos-uvr.md)). Despliegue en producción (VPS) pendiente de backup y autorización expresa.

---

## 1. Resumen ejecutivo

En **Administración → Gestión → UVR → Catálogos editables** (`/admin/uvr/catalogs`) aparecen actualmente catálogos de diagnósticos (`dentar-dx`, `oftar-dx`), familias (`dentar`, `oftar`), catálogos auxiliares (`dentar-an`, `dentar-cl`) y nomencladores externos (`nomenclador-oftalmologico-cao-ar`, `nomenclador-oftalmologico-regional-ar`, `nomenclador-odontologico-ar`).

**Causa raíz verificada en código (`[REPO]`):**
1. El controlador `AdminUvrController::catalogs()` llama a `UvrGovernanceService::editableCatalogs()`.
2. `UvrGovernanceService::editableCatalogs()` consulta **`CatalogReferenceRepository::all()`** (`SELECT code, name, short_name FROM public.os_catalog WHERE is_active = true`), filtrando únicamente por *grants* de edición del usuario, **sin consultar `public.os_uvr_eligible_catalog` ni filtrar por `product_role` o finalidad clínica**.
3. En paralelo, `UvrGovernanceService::proposalCatalogs()` sí usa `CatalogReferenceRepository::uvrCatalogs()`, pero lo hace mediante una **lista negra estática en PHP** (`$excluded`), que tampoco consulta `os_uvr_eligible_catalog` y omite excluir `dentar-an` y `dentar-cl`.
4. En el backend, la tabla `public.os_uvr_eligible_catalog` y el trigger `trg_os_uvr_valuation_eligible` (`sql/08_arquitectura/fase6_uvr.sql`) ya implementan una guarda en PostgreSQL para `os_uvr_valuation`, pero inicialmente solo habilitan `dentar-pr` (falta `oftar-pr`) y en el modo transversal U7-B (`propose()` cuando `transversal() === true`) PHP omite validar `isUvrCatalog()`.

**Recomendación principal:** unificar la elegibilidad en **`public.os_uvr_eligible_catalog`** (como fuente única de verdad en BD) y consumirla desde un método centralizado en `CatalogReferenceRepository` para **ambas** vistas (`editableCatalogs()` y `proposalCatalogs()`) y para todas las validaciones backend (`propose()`, `decide()`, `publish()`).

---

## 2. Arquitectura actual del módulo UVR

El módulo UVR coexiste en dos capas sobre la base de datos de terminología (`origen_codes`) y la base administrativa (`os_admin`):

1. **Flujo clásico U0–U6 (`sql/08_arquitectura/fase6_uvr.sql`, `uvr_gobernanza_d*.sql`):**
   - Valora ítems individuales de catálogo (`os_uvr_valuation.service_item_id` → `os_catalog_item.id`) con tres componentes (`work`, `practice_expense`, `professional_liability`) en `os_uvr_component`.
   - El total (`total_uvr`) nunca se almacena: se calcula en la vista `v_os_uvr_valuation_total`.
   - Conversión monetaria separada en `os_uvr_conversion` e índices geográficos en `os_uvr_geo_index`.
2. **Flujo transversal U7-B (`sql/08_arquitectura/uvr_transversal_prestaciones.sql`):**
   - Modela la prestación independiente del catálogo en `os_prestacion` (`prestation_type`, `is_valuable`, `eligibility_evidence`), vinculada a códigos mediante `os_prestacion_codigo` (`catalog_code`, `item_id`, `external_code`, `correspondence_type`, `review_status`).
   - Las valoraciones se guardan en `os_uvr_valuation_prestacion` + `os_uvr_component_prestacion` y se publican en la vista `v_os_uvr_prestacion_public`.
   - `UvrGovernanceService::transversal()` activa este flujo solo cuando el esquema U7-B existe **y** `os_prestacion` y `os_uvr_profile` contienen filas.

---

## 3. Archivos y componentes involucrados

| Componente | Archivo | Responsabilidad observada |
| --- | --- | --- |
| Enrutamiento | `portal/Router.php` | Expone `/admin/uvr`, `/admin/uvr/catalogs`, `/admin/uvr/proposals`, `/admin/uvr/propose`, etc. |
| Controlador Admin UVR | `portal/Controllers/AdminUvrController.php` | `catalogs()` (línea 47), `proposals()` (línea 66), `propose()` (línea 337), `review()`, `decide()`, `publish()`. |
| Servicio de gobernanza | `portal/Admin/UvrGovernanceService.php` | `editableCatalogs()` (línea 161), `proposalCatalogs()` (línea 229), `isUvrCatalog()` (línea 259), `propose()` (línea 291), `decide()` (línea 503), `publish()` (línea 571). |
| Repositorio de catálogos | `portal/Repositories/CatalogReferenceRepository.php` | `all()` (línea 47) y `uvrCatalogs()` (línea 73) sobre `PortalDatabase::connection()`. |
| Repositorio UVR | `portal/Repositories/UvrRepository.php` | Lectura/escritura de valoraciones, propuestas, revisiones, decisiones y publicación. |
| Vista Catálogos editables | `portal/Views/admin/uvr/catalogs.php` | Renderiza `$catalogs` sin filtros adicionales de frontend. |
| Esquema base catálogos | `sql/02_catalogs/origen_catalog_engine.sql` | Define `os_catalog`, `os_catalog_release`, `os_catalog_item`, `os_catalog_identifier`. |
| Esquema UVR U0–U6 | `sql/08_arquitectura/fase6_uvr.sql` | Define `os_uvr_eligible_catalog`, `os_uvr_valuation`, `os_uvr_component`, `os_uvr_conversion`, `os_uvr_geo_index` y `trg_os_uvr_valuation_eligible`. |
| Esquema UVR U7-B | `sql/08_arquitectura/uvr_transversal_prestaciones.sql` | Define `os_prestacion`, `os_prestacion_codigo`, `os_uvr_profile`, `os_uvr_valuation_prestacion`, `v_os_uvr_prestacion_public`. |
| Mapeos OFTAR | `sql/03_oftar/nomencladores_oftar_mapping.sql`, `aprobar_mapeo_nomencladores_oftar.sql` | Tabla `os_oftar_nomenclador_match` (`proposed` / `approved` / `rejected`) y publicación como `referencia_literal`. |
| Resolución pública / API | `api/services/RelatedCodesResolver.php`, `api/services/CatalogEngineService.php` | `collectUvr()` consulta `v_os_uvr_prestacion_public` por `item_id` o `(catalog_code, external_code)`. |

---

## 4. Tablas y relaciones de base de datos

### 4.1 Modelo de catálogos (`os_catalog`)
Definido en `sql/02_catalogs/origen_catalog_engine.sql:12-40`:
- `code` (`VARCHAR(50) UNIQUE`), `name`, `organization`, `country_code`.
- `domain_type`: `CHECK (domain_type IN ('dental', 'medical', 'biochemical', 'rehabilitation', 'mental_health', 'pharma', 'terminology'))`.
- `family_code` (`VARCHAR(50)`): agrupa miembros de una familia (ej. `dentar`, `oftar`).
- `product_role` (`VARCHAR(20)`): `CHECK (product_role IN ('family', 'catalog'))`.
- `short_name`, `description`, `is_active`.

**Limitación del modelo actual en `os_catalog`:** `os_catalog` **no distingue** prestaciones vs. diagnósticos vs. anatomía/hallazgos: `dentar-pr`, `dentar-dx`, `dentar-an`, `dentar-cl`, `oftar-pr`, `oftar-dx` y los nomencladores externos comparten `product_role = 'catalog'` y `domain_type = 'dental'` o `'medical'`. Por lo tanto, `domain_type` y `product_role` por sí solos **no alcanzan** para determinar elegibilidad UVR.

### 4.2 Tablas UVR y elegibilidad
1. **`public.os_uvr_eligible_catalog` (`fase6_uvr.sql:66`):**
   - Columnas: `catalog_code` (PK), `source_reference`, `is_active`, `created_at`.
   - Sembrado inicial: únicamente `'dentar-pr'`.
2. **`public.os_uvr_valuation` (`fase6_uvr.sql:85`):**
   - Asocia la valoración UVR **al código/ítem individual** (`service_item_id -> os_catalog_item(id) ON DELETE RESTRICT`) y al release (`release_id -> os_catalog_release(id) ON DELETE SET NULL`), con `(service_item_id, release_id, version_tag, methodology)` único.
   - Trigger `trg_os_uvr_valuation_eligible` (`BEFORE INSERT OR UPDATE OF service_item_id`) llama a `os_uvr_assert_eligible_service()`, que exige que `os_catalog.code` exista activo en `os_uvr_eligible_catalog`.
3. **`public.os_uvr_valuation_prestacion` (`uvr_transversal_prestaciones.sql`):**
   - Asocia la valoración a `os_prestacion(id)` + `os_uvr_profile(id)`.

**Riesgo de pérdida de datos:** `os_uvr_valuation.service_item_id` tiene `ON DELETE RESTRICT` y ninguna tabla de elegibilidad elimina filas históricas al desactivar `is_active = FALSE`. No existe riesgo de pérdida de historial al excluir catálogos de la UI o desactivarlos en `os_uvr_eligible_catalog`.

---

## 5. Origen de la lista de catálogos editables y motivo por el que aparecen diagnósticos

En `portal/Admin/UvrGovernanceService.php:161-173`:

```php
public function editableCatalogs(array $actor): array
{
    $visible = $this->requireAnyCatalog($actor, 'edit_draft', 'catalog.edit_draft');
    $catalogs = [];

    foreach (CatalogReferenceRepository::all() as $catalog) {
        if (in_array((string) ($catalog['code'] ?? ''), $visible, true)) {
            $catalogs[] = $catalog;
        }
    }

    return $catalogs;
}
```

**Motivo técnico exacto:**
1. `CatalogReferenceRepository::all()` ejecuta `SELECT code, name, short_name FROM public.os_catalog WHERE is_active = true ORDER BY name, code` sin ningún filtro funcional.
2. Si el administrador tiene un *grant* global o específico (`edit_draft` / `catalog.edit_draft`) sobre catálogos como `dentar-dx` u `oftar-dx`, todos aparecen en **Catálogos editables**.
3. `portal/Views/admin/uvr/catalogs.php` tampoco filtra; simplemente renderiza el array `$catalogs`.

---

## 6. Validaciones actuales de frontend y backend

| Capa / Punto | Estado actual | Brecha detectada |
| --- | --- | --- |
| Vista `catalogs.php` | Sin filtro | Muestra familias, diagnósticos, auxiliares y externos. |
| `UvrGovernanceService::editableCatalogs()` | Solo valida *grants* + `os_catalog.is_active` | No filtra elegibilidad UVR. |
| `UvrGovernanceService::proposalCatalogs()` | Usa `CatalogReferenceRepository::uvrCatalogs()` (`product_role = 'catalog'` + `$excluded` hardcoded) | No excluye `dentar-an` ni `dentar-cl`; no lee `os_uvr_eligible_catalog`. |
| `UvrGovernanceService::propose()` (modo legacy) | Valida `$this->isUvrCatalog($catalogCode)` | Depende de la lista negra hardcoded en PHP (deja pasar `dentar-an`/`dentar-cl` si tienen `grant`). En BD, `trg_os_uvr_valuation_eligible` sí bloquea lo que no esté en `os_uvr_eligible_catalog`. |
| `UvrGovernanceService::propose()` (modo transversal U7-B) | Valida `linkedPrestaciones()` y `profiles()`, **no** llama a `isUvrCatalog()` | Si existiera un vínculo `os_prestacion_codigo` erróneo hacia un catálogo no elegible, PHP no lo rechaza por catálogo. |
| `decide()` y `publish()` | Valida permisos RBAC y *grants* | No revalidan elegibilidad UVR del catálogo (en legacy `publish()` asume `LEGACY_CATALOG_CODE = 'dentar-pr'`). |

---

## 7. Clasificación real de los 19 catálogos visibles del alcance

> **Nota sobre verificación en BD:** En este entorno local no hay conexión configurada a la base `origen_codes` del VPS (`PortalDatabase: database_not_configured`). Los metadatos siguientes provienen de los scripts SQL del repositorio (`[REPO]`); en §12 se incluyen las consultas de solo lectura para confirmar conteos e historial directamente en `origen_codes`.

### Grupo A — Catálogos canónicos inicialmente habilitados para UVR
| Código | `domain_type` / `product_role` (`[REPO]`) | Decisión | Justificación |
| --- | --- | --- | --- |
| `dentar-pr` | `dental` / `catalog` | **Habilitado (`Sí`)** | Catálogo canónico de prestaciones odontológicas (`DNT-PR-NNNNNN`). Único sembrado inicialmente en `os_uvr_eligible_catalog`. |
| `oftar-pr` | `medical` / `catalog` | **Habilitado (`Sí`)** | Catálogo canónico de prestaciones oftalmológicas (`OFT-PR-NNNNNN`). Debe incorporarse a `os_uvr_eligible_catalog` con evidencia de origen. |

### Grupo B — Nomencladores externos (fuentes de equivalencias, NO UVR directa)
| Código | `domain_type` / `product_role` (`[REPO]`) | Decisión | Justificación |
| --- | --- | --- | --- |
| `nomenclador-odontologico-ar` | `dental` / `catalog` | **Excluido de edición UVR directa (`No`)** | Nomenclador externo (135 ítems en `README.md`) con 270 relaciones `referencia_literal` hacia `dentar-pr`. Su valoración debe resolverse vía equivalencia validada contra `dentar-pr`, evitando duplicar índices. |
| `nomenclador-oftalmologico-cao-ar` | `medical` / `catalog` | **Excluido de edición UVR directa (`No`)** | Fuente externa (CAO). Sus correspondencias hacia `oftar-pr` pasan por `os_oftar_nomenclador_match` (`proposed` / `approved` / `rejected`). Solo los pares `approved` publican `referencia_literal`. |
| `nomenclador-oftalmologico-regional-ar` | `medical` / `catalog` | **Excluido de edición UVR directa (`No`)** | Fuente externa regional. Misma gobernanza en `os_oftar_nomenclador_match`; no hereda UVR automáticamente si el par está en `proposed` o `rejected`. |

### Grupo C — Catálogos auxiliares, familias y diagnósticos (excluidos)
| Código | `domain_type` / `product_role` (`[REPO]`) | Decisión | Justificación |
| --- | --- | --- | --- |
| `dentar` | `dental` / `family` | **Excluido (`No`)** | Agrupador de familia (`product_role = 'family'`), no contiene prestaciones valorables. |
| `oftar` | `medical` / `family` | **Excluido (`No`)** | Agrupador de familia (`product_role = 'family'`). |
| `dentar-dx` | `dental` / `catalog` | **Excluido (`No`)** | Catálogo de diagnósticos odontológicos (`DNT-DX-NNNNNN`). Los diagnósticos no llevan UVR. |
| `oftar-dx` | `medical` / `catalog` | **Excluido (`No`)** | Diagnósticos oftalmológicos (CIE-10 H00–H59). Sin UVR. |
| `dentar-an` | `dental` / `catalog` | **Excluido (`No`)** | Anatomía dental (no publicado). No es prestación profesional. |
| `dentar-cl` | `dental` / `catalog` | **Excluido (`No`)** | Hallazgos clínicos odontológicos (no publicado). No es prestación profesional. |

### Grupo D — Catálogos prestacionales sujetos a evaluación específica (no habilitar sin definición metodológica)
| Código | `domain_type` / `product_role` (`[REPO]`) | Unidad / Estructura actual (`[REPO]`) | Decisión provisional |
| --- | --- | --- | --- |
| `nbu` | `biochemical` / `catalog` | Nomenclador Bioquímico Único (CUBRA). Usa **Unidades Bioquímicas (UB)**, no UVR. | **Excluido de UVR** hasta definir soporte multi-unidad (`UB` vs `UVR`). |
| `nhpgd` | `medical` / `catalog` | Arancel hospitalario regulado en **PESOS** (`nomencladores_argentina.sql`). | **Excluido de UVR** (arancel fijo en moneda, no valoración relativa). |
| `andis` | `rehabilitation` / `catalog` | Prestaciones de discapacidad reguladas por **MODULO / SESION / PESOS (KM)**. | **Excluido de UVR** (aranceles regulados por unidad de módulo/sesión). |
| `kinesiologia` | `rehabilitation` / `catalog` | Prestaciones por **SESION** (`os_fee_schedule` con `unit_monetary_value`). | **En evaluación**: requiere perfil metodológico específico antes de habilitar. |
| `salud-mental` | `mental_health` / `catalog` | Psicoterapia/evaluaciones por **SESION** (`nomencladores_argentina.sql`). | **En evaluación**: verificar prestaciones vs. evaluaciones y metodología antes de habilitar. |
| `nn-pmo` | `medical` / `catalog` | Nomenclador Nacional Anexo I (`NN_PMO`), heterogéneo (consultas, cirugías, internación). | **En evaluación**: requiere desagregación por perfil metodológico; no habilitar en bloque. |
| `pmo-ar` | `medical` / `catalog` | Canasta básica Res. 201/2002 (`pmo_practicas`). | **En evaluación**: marco regulatorio de cobertura, no nomenclador UVR unificado. |
| `imagenes-ar` | `medical` / `catalog` | Prácticas diagnósticas por imágenes vinculadas a SNOMED CT y modalidad DICOM. | **En evaluación**: candidato futuro si se define perfil de valoración por imágenes/estudio. |

---

## 8. Integración con terminologías externas (SNOMED CT, CIE-10 y mapeos)

Verificado en `api/services/RelatedCodesResolver.php:253-305` y `sql/08_arquitectura/uvr_transversal_prestaciones.sql`:
- `RelatedCodesResolver::collectUvr()` consulta `v_os_uvr_prestacion_public` filtrando por `item_id` o `(catalog_code, external_code)` del ítem consultado. No propaga ni escribe UVR hacia `snomed_concepts`, `cie10_codes` ni `os_concept_mapping`.
- En `os_oftar_nomenclador_match`, las correspondencias nacen en estado `proposed` (`match_basis = 'texto_identico_normalizado'` o `'revision_manual'`). Hasta que no pasan a `approved` y se ejecuta el script de aprobación, no generan relaciones `referencia_literal`.
- Regla obligatoria para la Fase 2/3: nunca heredar UVR desde `os_concept_mapping` ni desde pares `referencia_literal` en estado `proposed`/`rejected`.

---

## 9. Riesgos detectados

1. **Inconsistencia UI vs. BD:** `editableCatalogs()` muestra 19 catálogos, `proposalCatalogs()` muestra un subconjunto por lista negra PHP (`dentar-an` y `dentar-cl` siguen visibles ahí), y la BD solo acepta `dentar-pr` en `os_uvr_eligible_catalog`.
2. **Omisión de `oftar-pr` en `os_uvr_eligible_catalog`:** aunque `oftar-pr` es canónico de prestaciones oftalmológicas, el sembrado inicial de `fase6_uvr.sql` solo insertó `dentar-pr`.
3. **Acoplamiento en `UvrGovernanceService`:** la lista negra está duplicada/hardcoded en `CatalogReferenceRepository::uvrCatalogs()`, mientras `propose()` en modo transversal no valida elegibilidad por catálogo.
4. **Mezcla de unidades de valoración:** habilitar `nbu` (UB), `nhpgd`/`andis` (pesos/módulos) o `kinesiologia` (sesiones) dentro de la misma lista sin distinguir unidad metodológica mezclaría conceptos incompatibles con UVR.

---

## 10. Propuesta de solución técnica (sin modificar producción aún)

### Decisión de arquitectura: consolidar `os_uvr_eligible_catalog` (en lugar de agregar `supports_uvr` suelto en código)
1. **No inferir por nombre** (`LIKE '%PR%'`) ni mantener listas negras en PHP (`$excluded`).
2. **Usar `public.os_uvr_eligible_catalog` como fuente única de verdad en PostgreSQL:**
   - Ya existe en producción/arquitectura (`fase6_uvr.sql:66`), está protegida por `REVOKE ALL FROM PUBLIC/origen_admin` y la usa directamente el trigger `trg_os_uvr_valuation_eligible`.
   - Opcionalmente (aditivo, sin romper nada), añadir columna `valuation_system VARCHAR(30) NOT NULL DEFAULT 'uvr'` (ej. `'uvr'` para `dentar-pr` y `oftar-pr`, reservando `'ub'` o `'module'` para futuras unidades profesionales).
3. **Centralizar en `CatalogReferenceRepository::uvrEligibleCatalogs()`:**
   - Reemplaza la lista negra `$excluded` por una consulta real:
     ```sql
     SELECT c.code, c.name, c.short_name
       FROM public.os_catalog c
       JOIN public.os_uvr_eligible_catalog e
         ON e.catalog_code = c.code
        AND e.is_active = TRUE
      WHERE c.is_active = TRUE
        AND c.product_role = 'catalog'
      ORDER BY c.name, c.code
     ```
   - `UvrGovernanceService::editableCatalogs()` y `UvrGovernanceService::proposalCatalogs()` pasan a usar **este único método** (filtrando luego por los *grants* del actor).
4. **Endurecer backend en `UvrGovernanceService`:**
   - `isUvrCatalog($code)` consulta `CatalogReferenceRepository::isUvrEligible($code)` (contra `os_uvr_eligible_catalog`).
   - `propose()` valida `isUvrCatalog($catalogCode)` **tanto en modo legacy como en modo transversal**.
   - `decide()` y `publish()` revalidan `isUvrCatalog()` antes de aprobar o publicar.
   - El historial previo (`os_uvr_valuation` / `os_uvr_valuation_prestacion`) permanece intacto aunque un catálogo tenga `is_active = FALSE` en `os_uvr_eligible_catalog`.

---

## 11. Plan de implementación, pruebas y reversión (pendiente de autorización)

### Migración SQL aditiva propuesta
1. Backup previo de `origen_codes` y `os_admin`.
2. Script SQL aditivo en `sql/08_arquitectura/`:
   - `ALTER TABLE public.os_uvr_eligible_catalog ADD COLUMN IF NOT EXISTS valuation_system VARCHAR(30) NOT NULL DEFAULT 'uvr';`
   - `INSERT INTO public.os_uvr_eligible_catalog (catalog_code, source_reference, is_active, valuation_system) SELECT c.code, 'os_catalog(code=''oftar-pr'')', TRUE, 'uvr' FROM public.os_catalog c WHERE c.code = 'oftar-pr' AND c.is_active ON CONFLICT (catalog_code) DO UPDATE SET is_active = TRUE;`
   - Mantener `GRANT SELECT` para el rol de lectura pública (`PortalDatabase`) sobre `public.os_uvr_eligible_catalog` (solo lectura; `origen_admin` nunca recibe escritura).

### Plan de pruebas (Fase 4 tras autorización)
- Mostrar `dentar-pr` y `oftar-pr` en `/admin/uvr/catalogs` y `/admin/uvr/proposals`.
- Excluir `dentar-dx`, `oftar-dx`, `dentar-an`, `dentar-cl`, `dentar`, `oftar`, `snomed`, `cie10` y nomencladores externos.
- Rechazar en backend (`propose()`, `decide()`, `publish()` y trigger BD) cualquier POST manipulado hacia `dentar-dx`, `oftar-dx`, `snomed` o `cie10`.
- Verificar que valoraciones históricas y mapeos SNOMED/CIE-10 existentes no sufren alteraciones.

### Estrategia de reversión
- Restaurar dump previo si fuera necesario revertir el DDL; o desactivar filas mediante `UPDATE public.os_uvr_eligible_catalog SET is_active = FALSE WHERE catalog_code = ...` sin borrar valoraciones históricas.

---

## 12. Consultas de verificación de solo lectura para ejecutar en el VPS (`origen_codes`)

Para confirmar conteos reales y comprobar si existe algún registro histórico asociado a catálogos no elegibles antes de autorizar cambios:

```sql
-- 1. Metadatos y conteo de ítems de los 19 catálogos visibles
SELECT c.code, c.name, c.domain_type, c.family_code, c.product_role, c.is_active,
       count(i.id) AS items_count,
       COALESCE(e.is_active, FALSE) AS uvr_eligible
  FROM public.os_catalog c
  LEFT JOIN public.os_catalog_item i ON i.catalog_id = c.id
  LEFT JOIN public.os_uvr_eligible_catalog e ON e.catalog_code = c.code
 GROUP BY c.code, c.name, c.domain_type, c.family_code, c.product_role, c.is_active, e.is_active
 ORDER BY c.code;

-- 2. Verificar si existen valoraciones UVR históricas en catálogos no elegibles
SELECT c.code AS catalog_code, count(v.id) AS valuations_count
  FROM public.os_uvr_valuation v
  JOIN public.os_catalog_item i ON i.id = v.service_item_id
  JOIN public.os_catalog c ON c.id = i.catalog_id
 GROUP BY c.code
 ORDER BY c.code;
```

---

## 13. Verificación complementaria y preparación definitiva de implementación

### 13.1 Estado real de la base de datos y limitación de acceso
En el entorno local de trabajo (`Windows`) no existe conexión configurada hacia PostgreSQL del VPS (`PortalDatabase::connection()` devuelve `database_not_configured`). Por lo tanto:
- Toda la verificación estructural y de código se realizó sobre los archivos PHP y SQL del repositorio (`[REPO]`).
- La comprobación de datos vivos (existencia efectiva de tablas U7-B, filas en `os_uvr_eligible_catalog`, historial en `os_uvr_valuation` / `os_uvr_prestacion_valuation`, vínculos en `os_prestacion_codigo` y permisos de roles en `origen_codes`) queda preparada mediante el bloque de consultas de **solo lectura** del §13.6 para su ejecución manual en el VPS o DBeaver.

### 13.2 Revisión del modelo transversal U7-B y brechas adicionales detectadas
Al inspeccionar `sql/08_arquitectura/uvr_transversal_prestaciones.sql` (líneas 50–260) y `sql/08_arquitectura/fase6_uvr.sql` (líneas 239–256) se identificaron **dos brechas críticas adicionales**:

1. **Exposición pública en `v_os_uvr_prestacion_public` sin filtro de elegibilidad por catálogo (`uvr_transversal_prestaciones.sql:254-257`):**
   - `v_os_uvr_prestacion_public` une `os_prestacion_codigo pc` con `os_catalog c ON c.code = pc.catalog_code AND c.is_active`, pero **no** valida `public.os_uvr_eligible_catalog`.
   - Además, `os_prestacion_codigo` no tiene trigger que impida vincular una prestación (`is_valuable = TRUE`) con `dentar-dx`, `oftar-dx` o un catálogo auxiliar. Si existiera una fila accidental con `review_status IN ('approved', 'deprecated')`, `v_os_uvr_prestacion_public` (y por extensión `RelatedCodesResolver::collectUvr()`) expondría UVR sobre ese código no prestacional.
2. **Privilegios revocados sobre `os_uvr_eligible_catalog` (`fase6_uvr.sql:239-256`):**
   - El script de Fase 7 ejecuta `REVOKE ALL PRIVILEGES ON TABLE public.os_uvr_eligible_catalog FROM PUBLIC` y `FROM origen_admin`.
   - Dado que `CatalogReferenceRepository` opera con `PortalDatabase::connection()` (rol de solo lectura `origen_med`), leer `public.os_uvr_eligible_catalog` desde PHP fallaría con *permission denied* a menos que la migración aditiva otorgue explícitamente `GRANT SELECT ON TABLE public.os_uvr_eligible_catalog TO origen_med;` (o al rol configurado en `PORTAL_DB_USER`, manteniendo revocada toda escritura).

*(Nota sobre nombres de tablas U7-B verificados en `uvr_transversal_prestaciones.sql`: las tablas reales de valoración transversal se denominan `os_uvr_prestacion_valuation` y `os_uvr_prestacion_component`.)*

### 13.3 Confirmación de la solución definitiva
Se confirma la arquitectura acordada **sin** agregar `supports_uvr` a `os_catalog` ni `valuation_system` en esta etapa:
- **Fuente única de verdad:** `public.os_uvr_eligible_catalog`.
- **Alcance inicial habilitado:** exclusivamente `dentar-pr` y `oftar-pr` (`is_active = TRUE`).
- **Exclusión explícita:** familias (`dentar`, `oftar`), diagnósticos (`dentar-dx`, `oftar-dx`), auxiliares (`dentar-an`, `dentar-cl`), nomencladores externos (`nomenclador-odontologico-ar`, `nomenclador-oftalmologico-cao-ar`, `nomenclador-oftalmologico-regional-ar`) y catálogos pendientes (`nbu`, `nhpgd`, `andis`, `kinesiologia`, `salud-mental`, `nn-pmo`, `pmo-ar`, `imagenes-ar`).

### 13.4 Plan definitivo de implementación (pendiente de autorización)

1. **SQL aditivo sobre `origen_codes` (con backup previo):**
   - Habilitar `oftar-pr` en `public.os_uvr_eligible_catalog` (`INSERT ... ON CONFLICT (catalog_code) DO UPDATE SET is_active = TRUE`), manteniendo `dentar-pr` activo y sin insertar ningún otro catálogo.
   - Otorgar `GRANT SELECT ON TABLE public.os_uvr_eligible_catalog TO origen_med` (solo lectura; `origen_admin` y `PUBLIC` sin escritura).
   - Actualizar la vista `public.v_os_uvr_prestacion_public` (`CREATE OR REPLACE VIEW`) añadiendo `JOIN public.os_uvr_eligible_catalog e ON e.catalog_code = c.code AND e.is_active = TRUE` para impedir que cualquier vínculo en `os_prestacion_codigo` hacia un catálogo no elegible exponga UVR.
   - *(Opcional en BD, si se autoriza)*: trigger en `os_uvr_prestacion_valuation` / `os_prestacion_codigo` que impida vincular o valorar códigos de catálogos no elegibles sin alterar vínculos históricos ya existentes.
2. **Repositorio centralizado (`portal/Repositories/CatalogReferenceRepository.php`):**
   - Reemplazar la lista negra `$excluded` de `uvrCatalogs()` por un método único `uvrEligibleCatalogs()` que consulte `public.os_catalog c JOIN public.os_uvr_eligible_catalog e ON e.catalog_code = c.code AND e.is_active = TRUE WHERE c.is_active = TRUE AND c.product_role = 'catalog'`.
   - Agregar `isUvrEligible(string $code): bool` contra `public.os_uvr_eligible_catalog`.
3. **Servicio de gobernanza (`portal/Admin/UvrGovernanceService.php`):**
   - `editableCatalogs()`: usar `CatalogReferenceRepository::uvrEligibleCatalogs()` en lugar de `CatalogReferenceRepository::all()`, manteniendo el filtro por *grants* del actor.
   - `proposalCatalogs()`: usar `CatalogReferenceRepository::uvrEligibleCatalogs()` (sin lista negra hardcodeada).
   - `isUvrCatalog(string $code)`: delegar en `CatalogReferenceRepository::isUvrEligible($code)`.
   - `propose()`: validar `!$this->isUvrCatalog($catalogCode)` **tanto en modo transversal U7-B como en modo legacy**, rechazando con `UvrGovernanceException('uvr_catalog_unavailable')` cualquier intento manipulado por POST aunque exista un vínculo en `os_prestacion_codigo`.
   - `decide()` y `publish()`: revalidar `isUvrCatalog()` sobre el catálogo de la propuesta / valoración antes de aprobar o publicar.
4. **Preservación de historial:**
   - Ninguna consulta elimina o modifica filas existentes en `os_uvr_valuation` ni `os_uvr_prestacion_valuation`; `valuations()` y consultas históricas siguen leyendo registros previos sin alterarlos.
5. **Pruebas positivas y negativas (`tests/run.php`):**
   - Verificar que `editableCatalogs()` y `proposalCatalogs()` devuelven solo `dentar-pr` y `oftar-pr` (excluyendo `dentar-dx`, `oftar-dx`, `dentar-an`, `dentar-cl`, `dentar`, `oftar` y externos).
   - Verificar que `propose()` (legacy y transversal), `decide()` y `publish()` rechazan `dentar-dx`, `oftar-dx`, `snomed`, `cie10`.
   - Verificar que `v_os_uvr_prestacion_public` exige `os_uvr_eligible_catalog` y que no se alteran valoraciones históricas.

### 13.5 Consultas SQL de solo lectura para ejecución manual en VPS / DBeaver (`origen_codes`)

```sql
BEGIN READ ONLY;

-- 1. Existencia de objetos UVR y U7-B
SELECT obj, to_regclass('public.' || obj) IS NOT NULL AS existe
  FROM unnest(ARRAY[
      'os_uvr_eligible_catalog', 'os_uvr_valuation', 'os_uvr_component',
      'os_uvr_conversion', 'os_uvr_geo_index', 'os_prestacion',
      'os_prestacion_codigo', 'os_uvr_profile', 'os_uvr_prestacion_valuation',
      'os_uvr_prestacion_component', 'v_os_uvr_prestacion_public'
  ]) AS obj;

-- 2. Columnas y restricciones de os_uvr_eligible_catalog
SELECT column_name, data_type, is_nullable, column_default
  FROM information_schema.columns
 WHERE table_schema = 'public' AND table_name = 'os_uvr_eligible_catalog'
 ORDER BY ordinal_position;

-- 3. Registros actuales en os_uvr_eligible_catalog + estado de dentar-pr y oftar-pr
SELECT c.code, c.is_active AS catalog_active, c.product_role, c.domain_type,
       e.is_active AS eligible_active, e.source_reference
  FROM public.os_catalog c
  LEFT JOIN public.os_uvr_eligible_catalog e ON e.catalog_code = c.code
 WHERE c.code IN ('dentar-pr', 'oftar-pr') OR e.catalog_code IS NOT NULL
 ORDER BY c.code;

-- 4. Valoraciones históricas legacy (os_uvr_valuation) por catálogo
SELECT c.code AS catalog_code, count(v.id) AS legacy_valuations
  FROM public.os_uvr_valuation v
  JOIN public.os_catalog_item i ON i.id = v.service_item_id
  JOIN public.os_catalog c ON c.id = i.catalog_id
 GROUP BY c.code
 ORDER BY c.code;

-- 5. Valoraciones transversales U7-B y vínculos os_prestacion_codigo (incl. no elegibles)
SELECT pc.catalog_code,
       COALESCE(e.is_active, FALSE) AS catalog_eligible,
       pc.review_status,
       count(DISTINCT pc.prestacion_id) AS prestaciones_count,
       count(DISTINCT pv.id) AS transversal_valuations
  FROM public.os_prestacion_codigo pc
  LEFT JOIN public.os_uvr_eligible_catalog e ON e.catalog_code = pc.catalog_code
  LEFT JOIN public.os_uvr_prestacion_valuation pv ON pv.prestacion_id = pc.prestacion_id
 GROUP BY pc.catalog_code, e.is_active, pc.review_status
 ORDER BY pc.catalog_code, pc.review_status;

-- 6. Permisos efectivos de roles de aplicación sobre os_uvr_eligible_catalog y vistas UVR
SELECT grantee, table_name, privilege_type
  FROM information_schema.role_table_grants
 WHERE table_schema = 'public'
   AND table_name IN ('os_uvr_eligible_catalog', 'os_uvr_valuation', 'v_os_uvr_prestacion_public')
   AND grantee IN ('origen_med', 'origen_admin', 'origen_api', 'PUBLIC')
 ORDER BY table_name, grantee, privilege_type;

ROLLBACK;
```

