# Diseño Funcional de la Consulta Profesional Unificada

**Objetivo:** evolucionar **Browse Codes** (`/{locale}/browse`) para integrar **Consultar** (nomencladores y futuros aranceles), **Valorar** (UVR publicada) y **Normalizar** (`DENTAR` / `OFTAR`) con cuatro bloques independientes, respetando [`especificacion-tecnica-consulta-unificada.md`](especificacion-tecnica-consulta-unificada.md).

---

## 1. Búsqueda única y agrupación

- **Barra única (`q`):** busca por código, descripción, nombre de prestación o nomenclador.
- **Filtros:** dominio/especialidad, catálogo de origen y facetas existentes (`family`, `type`, `category`, `status`, `version`, `validity`). Los filtros futuros de financiador quedan condicionados a la Fase 6.
- **Agrupación sin duplicados:** cuando códigos de nomencladores externos convergen en una misma prestación canónica mediante equivalencia **aprobada**, se agrupa la vista preservando visibles el código y catálogo de origen consultados.

---

## 2. Ficha de Prestación en 4 bloques independientes

| Bloque | Comportamiento con datos válidos | Comportamiento cuando no hay datos / no está habilitado |
| --- | --- | --- |
| **1. Identificación** | Nombre localizado, código oficial, código permanente, catálogo de origen, especialidad y marca explícita si es diagnóstico (`sin UVR`). | — *(siempre presente para cualquier ítem de catálogo)*. |
| **2. Equivalencias** | Muestra únicamente equivalencias **aprobadas** como confirmadas, indicando catálogo de origen, tipo de relación (incluidas parciales `narrower`/`broader`/`related`) y procedencia. | Indica *"Sin equivalencias confirmadas registradas"* (nunca expone pares `proposed`/`rejected` ni propaga UVR/aranceles). |
| **3. UVR** | Muestra `total_uvr`, componentes (`work`, `practice_expense`, `professional_liability`), perfil, versión, vigencia e `importe_referencial` (si hay conversión aprobada), rotulado como estimación metodológica. | Para diagnósticos (`dentar-dx`, `oftar-dx`) indica *"No aplica UVR a diagnósticos"*; para prestaciones sin publicación indica *"Sin valoración UVR publicada aún"*. |
| **4. Aranceles y Convenios** | Muestra únicamente información económica con naturaleza, fuente, vigencia y permisos comprobados (cuando exista el módulo de la Fase 6). | Indica *"Módulo de aranceles por financiador en desarrollo / sin datos verificados"* sin mostrar valores ficticios ni generar error. |

---

## 3. Pilotos por especialidad

- **Piloto odontológico (Fase 4):** `nomenclador-odontologico-ar` + `dentar-pr` + equivalencias aprobadas + UVR publicada cuando exista + aranceles verificados únicamente si están disponibles. No exige adoptar `DENTAR` ni usar UVR para consultar nomencladores.
- **Expansión oftalmológica (Fase 5):** reutiliza exactamente el mismo motor sobre `oftar-pr`, `nomenclador-oftalmologico-cao-ar` y `nomenclador-oftalmologico-regional-ar`, sujeta a aprobación editorial de `os_oftar_nomenclador_match`.
