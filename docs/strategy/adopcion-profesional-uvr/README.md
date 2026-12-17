# Proyecto de Adopción Profesional UVR — Origen Salud

**Tipo:** Proyecto estratégico de producto y adopción profesional  
**Plataforma:** Origen Salud (`med.origen.ar`, `api.origen.ar`, `/portal-clientes`, `/admin`)  
**Alcance:** Consulta de nomencladores y futuros aranceles, valoración profesional UVR y catálogos normalizados (`DENTAR`, `OFTAR` y futuras especialidades).

*(Nota: se conserva el nombre histórico "Adopción Profesional UVR", ampliado para integrar **aranceles y convenios** como línea futura junto con UVR y los catálogos propios.)*

---

## 1. Propósito y dimensiones estratégicas

Las tres dimensiones representan **líneas complementarias** (no módulos con idéntico grado de madurez actual):

| Dimensión | Capacidades actuales (`IMPLEMENTADO EN REPOSITORIO`) | Capacidades futuras (`PENDIENTE DE DESARROLLO` / `DATOS`) |
| --- | --- | --- |
| **1. Consultar** | Browse Codes (`/{locale}/browse`), búsqueda por código y descripción, filtros facetados, relaciones/equivalencias existentes según su estado, y UVR pública cuando exista valoración publicada. | Consulta de aranceles por financiador, planes, convenios, coseguros, autorizaciones, topes/restricciones, vigencias contractuales y comparación de aranceles. |
| **2. Valorar (UVR)** | Sistema administrativo UVR (`/admin/uvr/*`): componentes (`work`, `practice_expense`, `professional_liability`), cálculo por prestación, perfiles/especialidades, gobernanza (`draft` → `review` → `approved` → `published`), versiones, vigencias y conversión monetaria separada (`os_uvr_conversion`). | Carga piloto gobernada de valoraciones y consulta enriquecida en el listado unificado de Browse. *(No se reconstruye el motor UVR.)* |
| **3. Normalizar** | Catálogos propios `DENTAR-PR/DX` y `OFTAR-PR/DX`, equivalencias gobernadas con nomencladores externos y API `/v1/*` + `/fhir/*`. | Adopción progresiva sin ser requisito obligatorio para usar Browse o consultar UVR. |

### Separación conceptual obligatoria
- **Nomenclador:** identifica y describe **qué prestación** se realiza.
- **UVR:** expresa la **valoración relativa técnica** mediante metodología documentada (nunca es un precio ni arancel oficial).
- **Arancel:** representa el **importe monetario reconocido o acordado** según financiador, convenio, plan, región y vigencia.

---

## 2. Índice documental

### Estrategia
- [`plan-adopcion.md`](plan-adopcion.md) — Puertas de entrada y Fases 1 a 6 actualizadas.
- [`estrategia-dentar-oftar.md`](estrategia-dentar-oftar.md) — Puente nomencladores ↔ catálogos propios ↔ UVR ↔ aranceles.
- [`estrategia-institucional.md`](estrategia-institucional.md) — Actores institucionales, fuentes, validadores y reglas de aval.
- [`estrategia-aranceles-convenios.md`](estrategia-aranceles-convenios.md) — Propuesta del módulo futuro `Administración → Gestión → Aranceles y convenios`.

### Auditoría de producto y búsqueda
- [`auditoria-producto-uvr.md`](auditoria-producto-uvr.md) — Relevamiento del módulo `/admin/uvr/*` y brechas de adopción.
- [`auditoria-busqueda-profesional.md`](auditoria-busqueda-profesional.md) — Auditoría de `BrowseController`, `BrowseService`, `CatalogRepository`, `UvrPublicRepository` y `/search`.

### Verificación operativa (Fase 2)
- [`verificacion-operativa-uvr.md`](verificacion-operativa-uvr.md) — Flujo UVR, tablas canónicas, estados, elegibilidad y consultas de verificación.
- [`verificacion-equivalencias.md`](verificacion-equivalencias.md) — Modelo canónico `os_prestacion*`, estados de relaciones y pilotos.
- [`verificacion-aranceles.md`](verificacion-aranceles.md) — Auditoría de `os_pricing_unit`, `os_fee_schedule`, `os_fee_item`, `os_pricing_values` y matriz real.

### Diseño funcional y especificación técnica
- [`analisis-regional4-capital.md`](analisis-regional4-capital.md) — Referencia funcional observada en `regional4.org.ar/aranceles.php`.
- [`diseno-consulta-unificada.md`](diseno-consulta-unificada.md) — Diseño de búsqueda unificada y ficha en 4 bloques independientes.
- [`modelo-datos-aranceles.md`](modelo-datos-aranceles.md) — Modelo conceptual futuro de financiadores, planes y convenios.
- [`especificacion-tecnica-consulta-unificada.md`](especificacion-tecnica-consulta-unificada.md) — Reutilización de Browse, ampliaciones batch y funcionalidades condicionadas.

### Métricas y adopción
- [`metricas-adopcion.md`](metricas-adopcion.md) — Indicadores por dimensión, sin doble conteo y con política de cero estimaciones.

---

## 3. Estado ejecutivo del proyecto

- **Fase 1 (Consolidación estratégica y auditoría documental):** **COMPLETADA DOCUMENTALMENTE**.
- **Fase 2 (Verificación operativa y especificación técnica):** **DOCUMENTADA, CON VERIFICACIONES OPERATIVAS PENDIENTES** (`NO VERIFICABLE` localmente sobre producción por falta de conexión a `origen_codes`).
- **Fase 3 (Implementación de consulta profesional unificada sobre Browse):** **PENDIENTE DE AUTORIZACIÓN**.
- **Próxima decisión necesaria:** autorizar/ejecutar en el VPS las consultas de solo lectura sobre `origen_codes` (para cerrar las verificaciones `NO VERIFICABLE`) y aprobar el alcance de la **Fase 3** sobre Browse Codes.
