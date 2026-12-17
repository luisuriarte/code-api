# Diseño Funcional de la Consulta Profesional Unificada

**Objetivo:** definir el comportamiento funcional de **Browse Codes** (`/{locale}/browse`) para la Fase 3 y fases posteriores, manteniendo los cuatro bloques independientes y sin mostrar datos ficticios.

---

## 1. Búsqueda única y agrupación

- **Barra única (`q`):** busca por código, descripción, nombre de prestación o nomenclador.
- **Filtros actuales reutilizables:** dominio/especialidad, catálogo de origen y facetas (`family`, `type`, `category`, `status`, `version`, `validity`), más `has_uvr` cuando existan datos UVR publicados.
- **Agrupación:** únicamente bajo las 5 reglas de [`verificacion-equivalencias.md`](verificacion-equivalencias.md#32-cinco-condiciones-obligatorias-para-agrupar-por-prestación-canónica) (solo relaciones `approved` y vigentes, nunca `deprecated`, nunca por similitud textual), conservando visibles el código y catálogo originales.

---

## 2. Ficha de Prestación en 4 bloques independientes

| Bloque | Con datos válidos | Sin datos o funcionalidad aún no habilitada |
| --- | --- | --- |
| **1. Identificación** | Nombre localizado, código oficial, código permanente, catálogo de origen, especialidad y marca explícita si es diagnóstico. | — *(siempre presente desde `os_catalog` / `os_catalog_item`)*. |
| **2. Equivalencias** | Lista únicamente equivalencias **`approved` y vigentes** como confirmadas; muestra parciales (`narrower`/`broader`/`related`) explícitamente rotuladas; si existen relaciones `deprecated`, solo como antecedente histórico obsoleto (sin propagar UVR ni aranceles). | *"Sin equivalencias confirmadas registradas"* (nunca muestra `draft`/`reviewed`/`proposed` como aprobadas). |
| **3. UVR** | Muestra `total_uvr`, componentes (`work`, `practice_expense`, `professional_liability`), perfil, versión, vigencia e `importe_referencial` (si hay conversión aprobada), aclarando que es una **valoración relativa técnica, no un arancel oficial**. | Diagnósticos (`dentar-dx`, `oftar-dx`): *"No aplica UVR a diagnósticos"*. Prestaciones sin publicación: *"Sin valoración UVR publicada aún"*. |
| **4. Aranceles y Convenios** | En Fase 6, muestra aranceles por financiador/plan con vigencia, condiciones, fuente y estado de verificación. Valores genéricos previos (`os_fee_schedule` / `os_fee_item`) nunca se presentan como aranceles de obra social. | *"Módulo de aranceles por financiador pendiente de implementación / sin datos disponibles"* (sin valores ficticios ni errores de consulta). |
