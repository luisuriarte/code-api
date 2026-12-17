# Verificación de Aranceles y Convenios — Origen Salud

**Fase:** 2 (Verificación operativa y especificación técnica)  
**Restricción:** Solo lectura y diagnóstico; sin crear tablas ni modificar datos.

---

## 1. Inventario real de estructuras en el repositorio (`IMPLEMENTADO EN REPOSITORIO`)

| Estructura / Método | Ubicación real | Qué representa exactamente | ¿Constituye modelo de convenios/financiadores? |
| --- | --- | --- | --- |
| `os_pricing_unit` | `sql/02_catalogs/origen_catalog_engine.sql:142` | Unidad auxiliar de valoración (ej. `KM`). | **No.** |
| `os_fee_schedule` | `sql/02_catalogs/origen_catalog_engine.sql:150` | Estructura genérica de valores asociada a un `catalog_id` (`name`, `valid_from`, `valid_to`, `currency`, `unit_monetary_value`). | **No:** carece de financiador, plan, región, fuente y estado editorial. |
| `os_fee_item` | `sql/02_catalogs/origen_catalog_engine.sql:162` | Valor o composición económica de un ítem (`fee_schedule_id`, `item_id`, `pricing_unit_id`, `units_amount`, `fixed_price`, `expenses_amount`). | **No:** carece de código externo por financiador, coseguro, autorización, tope y restricciones. |
| `os_pricing_values` | `sql/02_catalogs/origen_catalog_engine.sql:177` | Estructura legacy de RVU/referencia (`work_rvu`, `conversion_factor`, `estimated_payment`). | **No:** nunca debe interpretarse ni presentarse como arancel de obra social. |
| `CatalogRepository::itemValues()` | `portal/Repositories/CatalogRepository.php:3385` | Lee `os_fee_item` + `os_fee_schedule` + `os_pricing_unit` por `item_id` (`ALLOW_RESTRICTED_SELECTS = true`). | **IMPLEMENTADO PARCIALMENTE:** devuelve valores genéricos de catálogo si existen filas, no convenios contractuales. |
| `os_uvr_conversion` | `sql/08_arquitectura/fase6_uvr.sql:121` | Factor de conversión monetaria de UVR (`uvr_value`, texto libre `payer`/`contract`, `period_start/end`). | Conversión metodológica UVR; no reemplaza un nomenclador arancelario. |
| `InvoiceNinjaCatalogService` | `portal/Services/InvoiceNinjaCatalogService.php` | Productos y precios comerciales propios de **Origen Salud** (`/solicitud`). | Uso comercial B2B de Origen Salud, ajeno a aranceles asistenciales. |

---

## 2. Matriz de disponibilidad real

| Dato requerido | Existe en código (`[REPO]`) | Existe en esquema SQL (`[REPO]`) | Registros en producción | Verificado |
| --- | --- | --- | --- | --- |
| **Financiadores (obras sociales/prepagas)** | **PENDIENTE DE DESARROLLO** | **PENDIENTE DE DESARROLLO** | No aplica | No |
| **Planes** | **PENDIENTE DE DESARROLLO** | **PENDIENTE DE DESARROLLO** | No aplica | No |
| **Convenios** | **PENDIENTE DE DESARROLLO** | **PENDIENTE DE DESARROLLO** | No aplica | No |
| **Códigos externos por financiador** | **PENDIENTE DE DESARROLLO** | **PENDIENTE DE DESARROLLO** | No aplica | No |
| **Importes y monedas genéricos** | **IMPLEMENTADO PARCIALMENTE** (`itemValues()`) | **IMPLEMENTADO EN REPOSITORIO** (`os_fee_schedule`, `os_fee_item`) | **NO VERIFICABLE** | No |
| **Vigencias genéricas** | **IMPLEMENTADO PARCIALMENTE** (`itemValues()`) | **IMPLEMENTADO EN REPOSITORIO** (`os_fee_schedule`) | **NO VERIFICABLE** | No |
| **Procedencia / fuente documental** | **PENDIENTE DE DESARROLLO** | **PENDIENTE DE DESARROLLO** | No aplica | No |
| **Coseguros, autorizaciones, topes y restricciones** | **PENDIENTE DE DESARROLLO** | **PENDIENTE DE DESARROLLO** | No aplica | No |

---

## 3. Alcance funcional permitido

- La consulta unificada solo podrá mostrar información económica existente cuando su **naturaleza** (valor genérico vs. convenio), **fuente**, **vigencia** y **permisos** estén comprobados. Nunca se rotulará un registro de `os_fee_item` o `os_pricing_values` como arancel contractual de obra social.
- El módulo completo de financiadores, planes y convenios queda en **PENDIENTE DE DESARROLLO** (Fase 6 de `plan-adopcion.md`, diseño conceptual en `modelo-datos-aranceles.md`).
