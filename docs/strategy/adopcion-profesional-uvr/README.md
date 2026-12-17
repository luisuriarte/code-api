# Proyecto de Adopción Profesional UVR — Origen Salud

**Tipo:** Proyecto estratégico de producto y adopción profesional  
**Plataforma:** Origen Salud (`med.origen.ar`, `api.origen.ar`, `/portal-clientes`, `/admin`)  
**Alcance:** Consulta de nomencladores y futuros aranceles, valoración profesional UVR y catálogos normalizados (`DENTAR`, `OFTAR` y futuras especialidades).

*(Nota: se conserva el nombre histórico "Adopción Profesional UVR", ampliado para integrar **aranceles y convenios** como línea futura junto con UVR y los catálogos propios.)*

---

## 1. Las tres dimensiones complementarias y su alcance real

Las tres dimensiones representan **líneas estratégicas complementarias**, no módulos con el mismo grado de implementación actual:

| Dimensión | Qué está `IMPLEMENTADO EN REPOSITORIO` | Qué está `PENDIENTE DE DESARROLLO` / `DATOS` |
| --- | --- | --- |
| **1. Consultar** | Browse Codes (`/{locale}/browse`), búsqueda por código y descripción, filtros facetados, relaciones existentes según su estado y consulta de UVR pública cuando exista valoración publicada. | Consulta de aranceles por financiador, planes, convenios, coseguros, autorizaciones, topes, restricciones, comparación y vigencias contractuales (Fase 6). Agrupación por prestación canónica en el listado de Browse (Fase 3). |
| **2. Valorar (UVR)** | Sistema administrativo UVR (`/admin/uvr/*`): componentes, cálculo por prestación, perfiles/especialidades, gobernanza (`draft` → `in_review` → `approved` → `published`), versiones, vigencias y conversión monetaria separada (`os_uvr_conversion`). | Confirmación de registros UVR vivos en producción (`NO VERIFICABLE` localmente) y carga piloto gobernada. *(No se reconstruye el motor UVR.)* |
| **3. Normalizar** | Catálogos `DENTAR-PR/DX` y `OFTAR-PR/DX`, equivalencias gobernadas con nomencladores externos y API `/v1/*` + `/fhir/*`. | Adopción progresiva sin ser requisito previo para usar Browse ni para consultar UVR publicada. |

> **Regla:** la posibilidad de atraer usuarios por cualquiera de las tres dimensiones no implica que las tres estén completamente disponibles en producción hoy. La consulta de aranceles por financiador requiere desarrollo futuro (Fase 6) y datos validados.

---

## 2. Secuencia unificada de fases

1. **Fase 1 — Consolidación estratégica y auditoría documental:** `COMPLETADA DOCUMENTALMENTE`.
2. **Fase 2 — Verificación operativa y especificación técnica:** `DOCUMENTADA; con verificaciones de producción pendientes`.
3. **Fase 3 — Implementación de consulta profesional unificada (sobre Browse):** `PENDIENTE DE AUTORIZACIÓN`.
4. **Fase 4 — Piloto odontológico:** `PENDIENTE`.
5. **Fase 5 — Expansión oftalmológica:** `PENDIENTE`.
6. **Fase 6 — Aranceles y convenios:** `PENDIENTE DE DISEÑO E IMPLEMENTACIÓN`.

*(Detalle completo de cada fase en [`plan-adopcion.md`](plan-adopcion.md).)*

---

## 3. Índice documental

### Estrategia
- [`plan-adopcion.md`](plan-adopcion.md) — Puertas de entrada y Fases 1 a 6 unificadas.
- [`estrategia-dentar-oftar.md`](estrategia-dentar-oftar.md) — Integración progresiva de nomencladores, `DENTAR`, `OFTAR`, UVR y futuros aranceles.
- [`estrategia-institucional.md`](estrategia-institucional.md) — Actores institucionales, separación de roles y reglas de atribución.
- [`estrategia-aranceles-convenios.md`](estrategia-aranceles-convenios.md) — Propuesta funcional del módulo futuro `Aranceles y convenios` (Fase 6).

### Auditoría de producto y búsqueda
- [`auditoria-producto-uvr.md`](auditoria-producto-uvr.md) — Relevamiento del módulo `/admin/uvr/*` y brechas reales.
- [`auditoria-busqueda-profesional.md`](auditoria-busqueda-profesional.md) — Auditoría de `BrowseController`, `BrowseService`, `CatalogRepository`, `UvrPublicRepository` y `/search`.

### Verificación operativa (Fase 2)
- [`verificacion-operativa-uvr.md`](verificacion-operativa-uvr.md) — Flujo UVR, tablas canónicas, estados, elegibilidad y consultas `READ ONLY` para VPS.
- [`verificacion-equivalencias.md`](verificacion-equivalencias.md) — Modelo canónico `os_prestacion*`, semántica de estados y reglas de agrupación.
- [`verificacion-aranceles.md`](verificacion-aranceles.md) — Auditoría de `os_pricing_unit`, `os_fee_schedule`, `os_fee_item`, `os_pricing_values` y matriz de disponibilidad.

### Diseño funcional y especificación técnica
- [`analisis-regional4-capital.md`](analisis-regional4-capital.md) — Referencia funcional observada en `regional4.org.ar/aranceles.php`.
- [`diseno-consulta-unificada.md`](diseno-consulta-unificada.md) — Diseño de búsqueda unificada y ficha en 4 bloques independientes.
- [`modelo-datos-aranceles.md`](modelo-datos-aranceles.md) — Modelo conceptual futuro de financiadores, planes y convenios (Fase 6).
- [`especificacion-tecnica-consulta-unificada.md`](especificacion-tecnica-consulta-unificada.md) — Reutilización de Browse, consultas batch de Fase 3 y funcionalidades condicionadas.

### Métricas y adopción
- [`metricas-adopcion.md`](metricas-adopcion.md) — Indicadores por dimensión, sin doble conteo y con política de cero estimaciones.

---

## 4. Estado ejecutivo y limitaciones

- **Fase 1:** `COMPLETADA DOCUMENTALMENTE`.
- **Fase 2:** `DOCUMENTADA; con verificaciones de producción pendientes` (`PortalDatabase::connection()` devuelve `database_not_configured` en el entorno local, por lo que los conteos vivos en `origen_codes` permanecen como `NO VERIFICABLE` hasta ejecutarse manualmente las consultas de solo lectura de [`verificacion-operativa-uvr.md`](verificacion-operativa-uvr.md)).
- **Fase 3:** `PENDIENTE DE AUTORIZACIÓN`.
- **Próxima decisión necesaria:** ejecutar las consultas `BEGIN READ ONLY` sobre `origen_codes` en el VPS para verificar datos reales publicados y, con esa evidencia, autorizar el inicio de la **Fase 3 (evolución de Browse Codes)**.
