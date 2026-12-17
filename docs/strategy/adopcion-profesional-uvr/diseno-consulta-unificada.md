# Diseño de la Experiencia de Consulta Profesional Unificada

**Objetivo:** diseñar una interfaz profesional cotidiana sobre `med.origen.ar` que integre **Consultar** (nomencladores y aranceles), **Valorar** (UVR) y **Normalizar** (`DENTAR` / `OFTAR`) reutilizando `BrowseService`, `CatalogRepository` y `UvrPublicRepository`, sin tocar el motor UVR ni depender de la API pública externa. Ver detalle técnico de contratos y consultas batch en [`especificacion-tecnica-consulta-unificada.md`](especificacion-tecnica-consulta-unificada.md).

---

## 1. Estrategia de búsqueda: búsqueda unificada con filtros + agrupación por prestación

Se evaluaron dos alternativas: buscadores separados por módulo vs. búsqueda unificada. Se recomienda **búsqueda unificada con barra única + filtros facetados + agrupación por prestación canónica**, por tres razones:
1. Un profesional suele recordar un código parcial (`02.10`, `300105`, `DNT-PR-...`) o un término clínico, sin saber en qué tabla vive.
2. Permite buscar en simultáneo por **código**, **descripción**, **nomenclador** o **financiador**.
3. **Evita duplicados visuales:** cuando distintos nomencladores refieren a la misma prestación canónica (con equivalencia `approved`), la lista agrupa o enlaza hacia la prestación principal mostrando el catálogo de origen del código coincidente.

### Filtros recomendados (reutilizando facetas de `BrowseService`)
- **Texto / Código:** buscador instantáneo único (`q`).
- **Especialidad / Dominio:** Odontología, Oftalmología, Kinesiología, Laboratorio, etc.
- **Catálogo / Nomenclador de origen:** `nomenclador-odontologico-ar`, `dentar-pr`, `oftar-pr`, `nomenclador-oftalmologico-cao-ar`, etc.
- **Financiador / Convenio** *(cuando exista el módulo Aranceles)*: obra social o prepaga + vigencia.
- **Disponibilidad:** con UVR publicada / con arancel vigente / con equivalencia aprobada.

---

## 2. Diseño conceptual de la Ficha de Prestación (4 bloques independientes)

Cada bloque es **autónomo**: si falta UVR o aún no hay aranceles cargados para un financiador, los demás bloques se muestran completos con un aviso honesto del bloque faltante.

### Bloque A — Identificación
- Nombre / término preferido (localizado `es-AR`, `en`, `pt-BR`).
- Código oficial y código permanente (`DNT-PR-NNNNNN`, `OFT-PR-NNNNNN` o código del nomenclador).
- Catálogo de origen y especialidad.
- Indicador explícito cuando el ítem es un **diagnóstico** (`dentar-dx`, `oftar-dx`: sin valoración UVR).

### Bloque B — Equivalencias
- Prestación canónica vinculada (`dentar-pr` / `oftar-pr` / `os_prestacion`), cuando exista.
- Catálogos externos relacionados (`nomenclador-odontologico-ar`, `CDT-2025`, `SNOMED CT`, `CIE-10`).
- **Semáforo explícito de correspondencia:** `Aprobada` | `Propuesta (sin propagación)` | `Parcial / Revisión` | `Sin equivalencia`.
- **Regla dura:** una correspondencia no aprobada nunca propaga UVR ni aranceles.

### Bloque C — Valoración UVR *(reutiliza `UvrPublicRepository` + `detail/uvr.php`)*
- Total UVR publicado (`total_uvr`) — solo para prestaciones elegibles.
- Desglose de componentes (`work_uvr`, `practice_expense_uvr`, `professional_liability_uvr`).
- Perfil metodológico, versión (`version_tag`) y vigencia (`valid_from` — `valid_to`).
- Importe referencial derivado si hay conversión aprobada (`v_os_uvr_prestacion_public`), rotulado como **estimación metodológica, no arancel oficial**.

### Bloque D — Aranceles y Convenios *(módulo nuevo propuesto en `modelo-datos-aranceles.md`)*
- Tabla filtrable por **Financiador** y **Plan** (inspirada funcionalmente en la claridad de Regional IV Capital).
- Columnas: Financiador, Plan, Código externo, Importe, Moneda, Vigencia, Condiciones (coseguro, autorización, tope de sesiones, restricciones / módulo agrupado), Fuente y Estado de verificación (`Publicado oficial`, `Entidad profesional`, `Convenio documentado`, `Pendiente de verificación`).

---

## 3. Piloto odontológico vs. Piloto oftalmológico

### Piloto odontológico (inmediato tras verificación de BD)
- **Qué ya funciona hoy en `[REPO]`:** `dentar-pr` (844 ítems), `nomenclador-odontologico-ar` (135 ítems), 270 relaciones `referencia_literal` (`os_catalog_relation`), `dentar-pr` habilitado en `os_uvr_eligible_catalog` y `UvrPublicRepository` integrado en Browse.
- **Qué falta para el piloto completo:** verificar si hay UVR publicadas en `origen_codes` (o aprobar valoraciones piloto), incorporar el buscador rápido orientado a consultorio sobre `nomenclador-odontologico-ar` → `dentar-pr`, y cargar aranceles odontológicos verificados una vez creado el módulo de Aranceles.
- **Regla:** no asumir que toda correspondencia histórica está aprobada sin revisar `review_status`.

### Piloto oftalmológico (Fase 4 — diseño replicable, no desarrollar aún)
- **Base existente en `[REPO]`:** `oftar-pr` (154 ítems, ya habilitado en `os_uvr_eligible_catalog`), `oftar-dx` (diagnósticos sin UVR), `nomenclador-oftalmologico-cao-ar`, `nomenclador-oftalmologico-regional-ar` y tabla gobernada `os_oftar_nomenclador_match`.
- **Replicación prevista:** completar revisión humana de pares `proposed` → `approved` en `os_oftar_nomenclador_match`, publicar valoraciones UVR piloto sobre `oftar-pr` y habilitar la misma vista unificada para códigos CAO/Regionales.

---

## 4. Backlog priorizado

| # | Funcionalidad | Prioridad | Beneficio profesional | Dependencias | Reutilizable en repo | Cambios técnicos necesarios | Criterios de aceptación |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | Verificación de datos UVR y relaciones en `origen_codes` | **P0** | Asegura datos reales antes de exponer la experiencia. | Acceso de lectura al VPS | Consultas §13.5 de auditoría | Solo `SELECT` de diagnóstico | Conteo real verificado de UVR publicadas y relaciones aprobadas. |
| 2 | Vista unificada de consulta (Nomenclador + Equivalencia + UVR) en `med.origen.ar` | **P1** | Permite buscar código habitual y ver prestación canónica + UVR sin adoptar DENTAR/OFTAR antes. | #1 | `BrowseService`, `CatalogRepository`, `UvrPublicRepository`, `detail/uvr.php` | Vista simplificada / filtros en `BrowseController` y plantilla de ficha en 4 bloques (A–C activos, D placeholder). | Buscar `02.10` o `300105` muestra origen, estado de equivalencia y UVR publicada (0 UVR en diagnósticos). |
| 3 | Tablas y gestión `Administración → Gestión → Aranceles y convenios` | **P1** | Habilita carga gobernada de obras sociales, planes, vigencias, coseguros y autorizaciones. | Aprobación de `modelo-datos-aranceles.md` | `AdminGuard`, patrón RBAC de `UvrGovernanceService` | Migración SQL aditiva (`payer`, `fee_agreement`, etc.), repositorio, controlador y vistas admin. | Alta/edición con fuente y vigencia sin sobrescribir históricos ni tocar `os_uvr_*`. |
| 4 | Bloque D de Aranceles en Ficha y buscador por Financiador | **P1** | Resuelve la consulta cotidiana de consultorio (valor, código, vigencia, coseguro). | #2 y #3 | Vista de ficha unificada + `RateLimiter` | Servicio de consulta de aranceles vigentes + filtros por financiador/región en `BrowseService`. | Muestra solo aranceles autorizados con fuente/vigencia; nunca mezcla UVR con arancel. |
| 5 | Piloto odontológico con referentes | **P2** | Valida usabilidad real y recolección de observaciones. | #2 (y #4 si hay aranceles piloto) | FreeScout SSO / WhatsApp alertas | Carga piloto gobernada + seguimiento en `docs/adopcion/`. | Profesionales consultan `nomenclador-odontologico-ar` + `dentar-pr` + UVR con métricas trazables. |
| 6 | Expansión oftalmológica (`OFTAR-PR` + CAO/Regional) | **P3** | Replica el modelo en oftalmología. | #5 + aprobación `os_oftar_nomenclador_match` | `oftar-pr` en `os_uvr_eligible_catalog` | Aprobación editorial de correspondencias y carga de perfiles OFTAR. | Códigos CAO/Regional aprobados muestran equivalencia a `OFTAR-PR` y UVR publicada. |
