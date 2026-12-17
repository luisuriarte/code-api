# Plan de Adopción Profesional — Origen Salud

## 1. Puertas de entrada estratégicas

Un profesional o institución puede ingresar al ecosistema Origen Salud por cualquiera de estas tres dimensiones:
1. **Consultar:** búsqueda de nomencladores y prestaciones (base actual en Browse Codes), y a futuro consulta de aranceles por financiador (Fase 6).
2. **Valorar:** consulta de valoraciones UVR publicadas y sus componentes metodológicos.
3. **Normalizar:** adopción progresiva de `DENTAR` (`dentar-pr`/`dentar-dx`) y `OFTAR` (`oftar-pr`/`oftar-dx`).

> La posibilidad de entrar comercialmente por cualquiera de las tres dimensiones **no** significa que las tres estén completamente disponibles en producción hoy. Browse y la infraestructura UVR existen en código (`IMPLEMENTADO EN REPOSITORIO`); el módulo completo de aranceles por financiador requiere desarrollo y datos validados (Fase 6).

---

## 2. Fases del proyecto (estructura unificada)

### Fase 1 — Consolidación estratégica y auditoría documental
**Estado:** **COMPLETADA DOCUMENTALMENTE**

Incluye: definición de las tres dimensiones, auditoría del producto UVR, auditoría de Browse, análisis de aranceles (`analisis-regional4-capital.md`, `estrategia-aranceles-convenios.md`, `modelo-datos-aranceles.md`), diseño conceptual de consulta unificada y estrategia de adopción profesional e institucional.

### Fase 2 — Verificación operativa y especificación técnica
**Estado:** **DOCUMENTADA; con verificaciones de producción pendientes**

- **Comprobado en repositorio (`IMPLEMENTADO EN REPOSITORIO`):** flujo UVR (`/admin/uvr/*`, `UvrGovernanceService`, `UvrPublicRepository`), elegibilidad en `public.os_uvr_eligible_catalog` (`dentar-pr`, `oftar-pr`), modelo canónico `os_prestacion*`, limitaciones de `os_fee_schedule` / `os_fee_item` / `os_pricing_values`, arquitectura directa de Browse (`BrowseController`/`BrowseService`/`CatalogRepository`) y especificación técnica sin N+1.
- **No comprobado en producción (`NO VERIFICABLE`):** conteos de filas vivas en `origen_codes` (`os_uvr_eligible_catalog`, `os_uvr_valuation`, `v_os_uvr_valuation_public`, `os_prestacion`, `os_uvr_profile`, `os_uvr_prestacion_valuation`, `v_os_uvr_prestacion_public`, `os_oftar_nomenclador_match`, `os_fee_schedule`).

### Fase 3 — Implementación de consulta profesional unificada
**Estado:** **PENDIENTE DE AUTORIZACIÓN**

Alcance sobre **Browse Codes** (sin crear un buscador paralelo):
- Búsqueda unificada y filtros por catálogo y especialidad.
- Agrupación por prestación canónica cuando exista correspondencia **aprobada y vigente** (nunca `deprecated` ni `proposed`).
- Presentación de códigos de origen, equivalencias confirmadas, UVR publicada y ficha profesional en bloques independientes.
- No incluye todavía un módulo completo de aranceles por financiador.

### Fase 4 — Piloto odontológico
**Estado:** **PENDIENTE**

Integrar `nomenclador-odontologico-ar`, `dentar-pr`, equivalencias aprobadas y vigentes, UVR publicada cuando exista, e información económica únicamente si su naturaleza y procedencia están verificadas. El profesional comienza consultando códigos que ya conoce, sin obligación de adoptar `DENTAR` ni UVR.

### Fase 5 — Expansión oftalmológica
**Estado:** **PENDIENTE**

Reutilizar la consulta unificada para los nomencladores `nomenclador-oftalmologico-cao-ar` y `nomenclador-oftalmologico-regional-ar`, `oftar-pr`, equivalencias aprobadas y UVR publicada cuando exista.

### Fase 6 — Aranceles y convenios
**Estado:** **PENDIENTE DE DISEÑO E IMPLEMENTACIÓN**

Incluye financiadores, planes, convenios, códigos externos, aranceles monetarios, vigencias, coseguros, autorizaciones, topes, restricciones, fuentes y trazabilidad ([`modelo-datos-aranceles.md`](modelo-datos-aranceles.md)). No condiciona la implementación de la consulta profesional básica (Fase 3).
