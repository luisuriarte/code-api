# Diseño Funcional de la Consulta Profesional Unificada

**Objetivo:** definir el comportamiento de **Browse Codes** (`/{locale}/browse`) para la **Fase 3**, manteniendo cuatro bloques independientes y diferenciando disponibilidad actual vs. Fase 6.

---

## 1. Búsqueda única y agrupación

- **Barra única (`q`):** código, descripción, nombre de prestación o nomenclador.
- **Filtros:** dominio/especialidad, catálogo de origen, facetas existentes y `has_uvr` (cuando exista UVR publicada y vigente).
- **Agrupación:** únicamente bajo las 5 reglas de [`verificacion-equivalencias.md`](verificacion-equivalencias.md#33-cinco-condiciones-para-agrupación-activa), conservando siempre código, catálogo y descripción originales.

---

## 2. Ficha de Prestación en 4 bloques independientes

| Bloque | Reglas de contenido válido | Comportamiento sin datos o en desarrollo |
| --- | --- | --- |
| **A. Identificación** | Código original, descripción, catálogo de origen, especialidad e identificador canónico cuando exista. | Siempre presente desde `os_catalog` / `os_catalog_item`. |
| **B. Equivalencias** | Separa explícitamente: (1) **Equivalencias vigentes (`approved`)**, (2) **Correspondencias parciales** (`narrower`/`broader`/`related`, sin herencia automática), (3) **Propuestas** (solo si está autorizado) y (4) **Históricas (`deprecated`)** en sección separada, nunca como activas. | *"Sin equivalencias confirmadas registradas"*. |
| **C. UVR** | Muestra únicamente valoraciones **publicadas**, **vigentes**, de **catálogos elegibles**, con versión y perfil metodológico identificables. Cualquier importe derivado (`os_uvr_conversion`) se rotula como **estimación metodológica**, nunca como arancel contractual. | Diagnósticos (`dentar-dx`, `oftar-dx`): *"No aplica UVR a diagnósticos"*. Sin publicación: *"Sin valoración UVR publicada vigente"*. |
| **D. Aranceles** | Pertenece conceptualmente al diseño, pero el módulo completo por financiador depende de la **Fase 6** (no bloquea la Fase 3). Si existe un dato económico previo con naturaleza, fuente, vigencia y permisos documentados, debe mostrarse con su clasificación exacta sin llamarlo arancel contractual ni confundirlo con conversión UVR o precio genérico. | *"Consulta de aranceles por financiador pendiente de desarrollo (Fase 6) / sin datos verificados"* (sin valores ficticios ni errores). |
