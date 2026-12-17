# Verificación de Aranceles y Convenios — Origen Salud

**Fase:** 2 (Verificación operativa y especificación técnica)  
**Restricción:** Solo lectura y diagnóstico; sin crear tablas ni modificar datos.

---

## 1. Inventario real de estructuras en el repositorio (`[REPO]`)

Al auditar `sql/` y `portal/` se identificaron las siguientes tablas y servicios vinculados a precios/unidades:

| Elemento en repo | Archivo / Línea | Qué representa realmente | ¿Sirve para aranceles por financiador? |
| --- | --- | --- | --- |
| `os_pricing_unit` | `sql/02_catalogs/origen_catalog_engine.sql:142` | Unidades de medida genéricas (ej. `KM`). | Solo unidad auxiliar; no modela convenios. |
| `os_fee_schedule` | `sql/02_catalogs/origen_catalog_engine.sql:150` | Cabecera ligada a `catalog_id` (`name`, `valid_from`, `valid_to`, `currency`, `unit_monetary_value`). | **No:** carece de financiador, plan, región, fuente y estado editorial. |
| `os_fee_item` | `sql/02_catalogs/origen_catalog_engine.sql:162` | Ítem (`fee_schedule_id`, `item_id`, `pricing_unit_id`, `units_amount`, `fixed_price`, `expenses_amount`). | **No:** carece de código externo del financiador, coseguro, autorización, tope de sesiones y restricciones. |
| `os_pricing_values` | `sql/02_catalogs/origen_catalog_engine.sql:177` | Valores RVU legacy por `catalog_code` y `pricing_system`. | **No:** es un esquema previo de RVU/referencia, **nunca** un arancel de obra social. |
| `CatalogRepository::itemValues()` | `portal/Repositories/CatalogRepository.php:3385` | Lee `os_fee_item` + `os_fee_schedule` + `os_pricing_unit` por `item_id` (`ALLOW_RESTRICTED_SELECTS = true`). | **IMPLEMENTADO PARCIALMENTE:** muestra valores genéricos si existen filas, no convenios por financiador. |
| `os_uvr_conversion` | `sql/08_arquitectura/fase6_uvr.sql:121` | Factor de conversión monetaria UVR (`uvr_value`, `payer`, `contract`, `jurisdiction`, `period_start/end`). | Es conversión de unidad UVR, no un nomenclador arancelario por prestación/plan/coseguro. |
| `InvoiceNinjaCatalogService` | `portal/Services/InvoiceNinjaCatalogService.php` | Productos y precios propios de **Origen Salud** (`/solicitud`). | Uso comercial B2B de Origen Salud, ajeno a aranceles médicos. |

---

## 2. Matriz de disponibilidad real (Código vs. DB vs. Producción)

| Dato requerido | Existe en código (`[REPO]`) | Existe en esquema SQL (`[REPO]`) | Tiene registros en producción | Verificado |
| --- | --- | --- | --- | --- |
| **Financiadores (obras sociales/prepagas)** | **PENDIENTE DE DESARROLLO** | **PENDIENTE DE DESARROLLO** (solo texto libre `payer` en `os_uvr_conversion`) | No aplica | **IMPLEMENTADO EN REPOSITORIO** = No |
| **Planes** | **PENDIENTE DE DESARROLLO** | **PENDIENTE DE DESARROLLO** | No aplica | No |
| **Convenios** | **PENDIENTE DE DESARROLLO** | **PENDIENTE DE DESARROLLO** (`os_fee_schedule` es por `catalog_id`, no por financiador) | No aplica | No |
| **Códigos externos (por financiador)** | **PENDIENTE DE DESARROLLO** (solo `os_catalog_identifier`) | **PENDIENTE DE DESARROLLO** | **NO VERIFICABLE** | No |
| **Importes y monedas** | **IMPLEMENTADO PARCIALMENTE** (`CatalogRepository::itemValues()`) | **IMPLEMENTADO EN REPOSITORIO** (`os_fee_schedule`, `os_fee_item`) | **NO VERIFICABLE** | Pendiente consulta en VPS |
| **Vigencias** | **IMPLEMENTADO PARCIALMENTE** (`valid_from` / `valid_to` en `os_fee_schedule`) | **IMPLEMENTADO EN REPOSITORIO** (`os_fee_schedule`) | **NO VERIFICABLE** | Pendiente consulta en VPS |
| **Procedencia / fuente documental** | **PENDIENTE DE DESARROLLO** | **PENDIENTE DE DESARROLLO** (falta `source_type` y validación en `os_fee_*`) | No aplica | No |
| **Coseguros, autorizaciones, topes y restricciones** | **PENDIENTE DE DESARROLLO** | **PENDIENTE DE DESARROLLO** | No aplica | No |

---

## 3. Qué se puede consultar hoy vs. qué requiere desarrollo posterior

- **Consultable hoy (`IMPLEMENTADO PARCIALMENTE`):** si existen filas en `os_fee_schedule` / `os_fee_item` en `origen_codes`, `BrowseService::detail()` ya las devuelve en `$sections['values']` con vigencia y moneda. *(No debe confundirse con aranceles de obras sociales mientras no tenga financiador ni fuente verificada.)*
- **Requiere desarrollo posterior (`PENDIENTE DE DESARROLLO`):** implementar el modelo conceptual definido en [`modelo-datos-aranceles.md`](modelo-datos-aranceles.md) (`payer`, `payer_plan`, `fee_agreement`, `fee_agreement_item`, `fee_item_condition`, `fee_item_canonical_link`, `fee_item_bundle`) y el módulo `Administración → Gestión → Aranceles y convenios`.
