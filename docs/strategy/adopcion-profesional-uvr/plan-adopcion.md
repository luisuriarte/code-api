# Plan de Adopción Profesional — Origen Salud

## 1. Puertas de entrada estratégicas

Un profesional o institución puede acercarse a Origen Salud por cualquiera de las tres dimensiones:
1. **Consultar:** búsqueda de nomencladores y prestaciones (hoy en Browse Codes), y a futuro consulta de aranceles y convenios por financiador.
2. **Valorar:** consulta y análisis de valoraciones UVR publicadas y sus componentes metodológicos.
3. **Normalizar:** adopción progresiva de `DENTAR` (`dentar-pr/dx`) y `OFTAR` (`oftar-pr/dx`).

> Una puerta de entrada estratégica **no** implica que todas sus capacidades estén completamente implementadas hoy: la consulta de nomencladores y la infraestructura UVR ya existen en código (`IMPLEMENTADO EN REPOSITORIO`), mientras que la consulta contractual por financiador requiere desarrollo y datos validados (`PENDIENTE DE DESARROLLO`).

---

## 2. Fases del proyecto

### Fase 1 — Consolidación estratégica y auditoría documental
**Estado:** **COMPLETADA DOCUMENTALMENTE**

Incluye: definición de las tres dimensiones, estrategia de adopción profesional, auditoría de producto UVR, auditoría de búsqueda (`BrowseController`/`BrowseService` y `/search`), análisis funcional de Regional IV Capital, análisis conceptual de aranceles y diseño conceptual de consulta unificada.

### Fase 2 — Verificación operativa y especificación técnica
**Estado:** **DOCUMENTADA, CON VERIFICACIONES OPERATIVAS PENDIENTES**

- **Comprobado en código (`IMPLEMENTADO EN REPOSITORIO`):** flujo administrativo UVR (`/admin/uvr/*`), elegibilidad en `os_uvr_eligible_catalog` (`dentar-pr`, `oftar-pr`), arquitectura de `BrowseService` / `UvrPublicRepository`, modelo `os_prestacion*`, limitaciones de `os_fee_*` / `os_pricing_values`, y especificación técnica sin N+1.
- **No comprobado en base viva (`NO VERIFICABLE`):** conteos de registros publicados en producción (`v_os_uvr_valuation_public`, `v_os_uvr_prestacion_public`, `os_prestacion`, `os_uvr_profile`, `os_fee_schedule`, `os_oftar_nomenclador_match`) y verificación directa en el VPS del estado de `os_uvr_eligible_catalog`.

### Fase 3 — Implementación de consulta profesional unificada
**Estado:** **PENDIENTE DE AUTORIZACIÓN**

- Evolucionar **Browse Codes** sin crear un buscador paralelo ni reconstruir `/search`.
- Alcance inicial: búsqueda única, filtros existentes, agrupación por prestación canónica cuando corresponda, identificación de códigos de origen, equivalencias aprobadas, UVR publicada y ficha en 4 bloques.
- Los aranceles por financiador quedan condicionados a contar con modelo y datos validados.

### Fase 4 — Piloto odontológico
**Estado:** **PENDIENTE**

- Utilizar `nomenclador-odontologico-ar`, `dentar-pr`, equivalencias aprobadas, UVR publicada cuando exista y aranceles verificados únicamente si están disponibles.

### Fase 5 — Expansión oftalmológica
**Estado:** **PENDIENTE**

- Reutilizar el mismo motor de consulta adaptando las particularidades de `oftar-pr` y los nomencladores CAO/Regionales.

### Fase 6 — Ampliación de aranceles y convenios
**Estado:** **PENDIENTE DE DISEÑO E IMPLEMENTACIÓN**

- Desarrollar el modelo de financiadores, planes, convenios, coseguros, autorizaciones y vigencias ([`modelo-datos-aranceles.md`](modelo-datos-aranceles.md)), sin asumir que `os_fee_schedule` / `os_fee_item` actuales cubren esa necesidad.
