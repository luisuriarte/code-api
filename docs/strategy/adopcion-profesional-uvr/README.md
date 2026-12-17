# Proyecto de Adopción Profesional UVR — Origen Salud

**Tipo:** Proyecto estratégico de producto y adopción profesional  
**Plataforma:** Origen Salud (`med.origen.ar`, `api.origen.ar`, `/portal-clientes`, `/admin`)  
**Alcance:** Consulta de nomencladores y futuros aranceles, valoración profesional UVR y catálogos normalizados (`DENTAR`, `OFTAR` y futuras especialidades).

---

## 1. Propósito, separación conceptual y tres puertas de entrada

**Propósito:** posicionar Origen Salud entre los profesionales de la salud mediante una plataforma de utilidad cotidiana que integra **Consultar** (nomencladores y futuros aranceles), **Valorar** (UVR) y **Normalizar** (`DENTAR`, `OFTAR` y futuras especialidades).

### Separación conceptual obligatoria
- **Nomenclador:** identifica y describe **qué prestación** se realiza.
- **UVR:** representa la **valoración relativa técnica** mediante metodología documentada (nunca es un precio ni arancel oficial).
- **Arancel:** representa el **importe monetario reconocido o acordado** según financiador, convenio, plan, región y vigencia.

### Tres dimensiones y puertas de entrada comerciales
Las tres dimensiones representan **líneas estratégicas complementarias** y puertas de entrada comerciales independientes (no módulos con el mismo grado de implementación actual):

- **Consultar:** Browse Codes (`/{locale}/browse`) y los catálogos publicados constituyen la base existente de consulta (`IMPLEMENTADO EN REPOSITORIO`). El módulo completo de **aranceles y convenios** por financiador corresponde a la **Fase 6** (`PENDIENTE DE DISEÑO E IMPLEMENTACIÓN`).
- **Valorar (UVR):** cuenta con motor administrativo (`/admin/uvr/*`) y vistas públicas (`UvrPublicRepository`) implementados en repositorio. La disponibilidad efectiva de registros UVR en producción requiere evidencia operativa (`NO VERIFICABLE` localmente).
- **Normalizar (`DENTAR` / `OFTAR`):** se adoptan progresivamente mediante prestaciones canónicas y equivalencias **aprobadas y vigentes** (`approved`), sin ser requisito previo para usar Browse ni para consultar UVR.

---

## 2. Secuencia unificada de fases

| Fase | Nombre | Estado |
| --- | --- | --- |
| 1 | Consolidación estratégica y auditoría documental | Completada documentalmente |
| 2 | Verificación operativa y especificación técnica | Documentada; verificaciones de producción pendientes |
| 3 | Implementación de consulta profesional unificada | Pendiente de autorización |
| 4 | Piloto odontológico DENTAR | Pendiente |
| 5 | Expansión oftalmológica OFTAR | Pendiente |
| 6 | Desarrollo de aranceles y convenios | Pendiente de diseño e implementación |

*(Detalle completo de cada fase en [`plan-adopcion.md`](plan-adopcion.md).)*

---

## 3. Índice documental

### Estrategia
- [`plan-adopcion.md`](plan-adopcion.md) — Puertas de entrada y Fases 1 a 6 unificadas.
- [`estrategia-dentar-oftar.md`](estrategia-dentar-oftar.md) — Adopción progresiva de `DENTAR` (Fase 4) y `OFTAR` (Fase 5).
- [`estrategia-institucional.md`](estrategia-institucional.md) — 7 roles institucionales, reglas de atribución y acercamiento progresivo.
- [`estrategia-aranceles-convenios.md`](estrategia-aranceles-convenios.md) — Propuesta del módulo futuro `Aranceles y convenios` (Fase 6).

### Auditoría y verificación operativa
- [`auditoria-producto-uvr.md`](auditoria-producto-uvr.md) — Relevamiento del módulo `/admin/uvr/*`.
- [`auditoria-busqueda-profesional.md`](auditoria-busqueda-profesional.md) — Auditoría de `BrowseController`, `BrowseService`, `CatalogRepository`, `UvrPublicRepository` y `/search`.
- [`verificacion-operativa-uvr.md`](verificacion-operativa-uvr.md) — Flujo UVR, tablas/vistas canónicas, estados `os_review_state` y consultas `READ ONLY`.
- [`verificacion-equivalencias.md`](verificacion-equivalencias.md) — Modelo canónico, estados/tipos de correspondencia y reglas de agrupación.
- [`verificacion-aranceles.md`](verificacion-aranceles.md) — Auditoría de `os_pricing_unit`, `os_fee_schedule`, `os_fee_item`, `os_pricing_values`.

### Diseño funcional y especificación técnica
- [`analisis-regional4-capital.md`](analisis-regional4-capital.md) — Referencia funcional observada en `regional4.org.ar/aranceles.php`.
- [`diseno-consulta-unificada.md`](diseno-consulta-unificada.md) — Diseño de búsqueda unificada y ficha en 4 bloques independientes.
- [`modelo-datos-aranceles.md`](modelo-datos-aranceles.md) — Modelo conceptual futuro de financiadores, planes y convenios (Fase 6).
- [`especificacion-tecnica-consulta-unificada.md`](especificacion-tecnica-consulta-unificada.md) — Especificación de Fase 3 sobre Browse, consultas batch y separación de Fase 6.

### Métricas
- [`metricas-adopcion.md`](metricas-adopcion.md) — Indicadores alineados a las 6 fases, con política de cero estimaciones.

---

## 4. Resumen de estado y próxima decisión

- **Implementado en repositorio:** Browse Codes, motor administrativo/público UVR, elegibilidad en `os_uvr_eligible_catalog` (`dentar-pr`, `oftar-pr`) y modelo `os_prestacion*`.
- **Pendiente de verificación en producción (`NO VERIFICABLE`):** conteos de datos vivos en `origen_codes` (sin acceso local a BD).
- **Siguiente paso:** ejecutar las consultas `READ ONLY` de [`verificacion-operativa-uvr.md`](verificacion-operativa-uvr.md) en el VPS y, con esa evidencia, autorizar la **Fase 3 (Implementación de consulta profesional unificada sobre Browse)**.
