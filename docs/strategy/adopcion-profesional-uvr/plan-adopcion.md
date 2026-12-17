# Plan de Adopción Profesional — Origen Salud

## 1. Puertas de entrada estratégicas

Un profesional puede acercarse a Origen Salud por cualquiera de las tres dimensiones (**Consultar**, **Valorar**, **Normalizar**). Una puerta de entrada estratégica no implica que todas las funcionalidades futuras estén disponibles actualmente en producción: Browse Codes y el motor UVR existen en código (`IMPLEMENTADO EN REPOSITORIO`), mientras que el módulo completo de aranceles por financiador pertenece a la **Fase 6** (`PENDIENTE DE DISEÑO E IMPLEMENTACIÓN`).

---

## 2. Secuencia única de fases

| Fase | Nombre | Estado |
| --- | --- | --- |
| 1 | Consolidación estratégica y auditoría documental | Completada documentalmente |
| 2 | Verificación operativa y especificación técnica | Documentada; verificaciones de producción pendientes |
| 3 | Implementación de consulta profesional unificada | Pendiente de autorización |
| 4 | Piloto odontológico DENTAR | Pendiente |
| 5 | Expansión oftalmológica OFTAR | Pendiente |
| 6 | Desarrollo de aranceles y convenios | Pendiente de diseño e implementación |

### Fase 1 — Consolidación estratégica y auditoría documental (`Completada documentalmente`)
Incluye: estrategia de adopción, auditoría del producto UVR, auditoría de Browse, análisis conceptual de aranceles (`analisis-regional4-capital.md`, `estrategia-aranceles-convenios.md`, `modelo-datos-aranceles.md`), diseño de consulta unificada, estrategia DENTAR/OFTAR y estrategia institucional.

### Fase 2 — Verificación operativa y especificación técnica (`Documentada; verificaciones de producción pendientes`)
Incluye: verificación operativa UVR, elegibilidad de catálogos (`os_uvr_eligible_catalog`), equivalencias y prestaciones canónicas, verificación de datos arancelarios (`os_fee_*` / `os_pricing_*`), auditoría de componentes reutilizables y especificación técnica.  
*(Las comprobaciones de filas vivas en `origen_codes` permanecen como `NO VERIFICABLE` desde este entorno local.)*

### Fase 3 — Implementación de consulta profesional unificada (`Pendiente de autorización`)
Evolución de **Browse Codes** (sin crear buscador paralelo ni bloquearla por aranceles):
- Búsqueda única y filtros existentes + `has_uvr` cuando exista UVR publicada y vigente.
- Agrupación por prestación canónica (solo relaciones `approved` vigentes de tipo compatible).
- Identificación de nomenclador de origen, equivalencias aprobadas/vigentes, UVR publicada y ficha profesional en 4 bloques.

### Fase 4 — Piloto odontológico DENTAR (`Pendiente`)
Utilizar: nomenclador odontológico habitual (`nomenclador-odontologico-ar`), `dentar-pr`, equivalencias aprobadas y vigentes, UVR publicada cuando exista y datos económicos únicamente si su naturaleza y procedencia están verificadas.

### Fase 5 — Expansión oftalmológica OFTAR (`Pendiente`)
Reutilizar la consulta unificada para los nomencladores `nomenclador-oftalmologico-cao-ar` y `nomenclador-oftalmologico-regional-ar`, `oftar-pr`, equivalencias aprobadas y UVR publicada cuando exista.

### Fase 6 — Desarrollo de aranceles y convenios (`Pendiente de diseño e implementación`)
Desarrollo independiente de financiadores, planes, convenios, códigos externos, importes, monedas, vigencias, coseguros, autorizaciones, topes, restricciones y trazabilidad documental ([`modelo-datos-aranceles.md`](modelo-datos-aranceles.md)).
