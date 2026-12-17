# Plan de Adopción Profesional — Origen Salud

## 1. Tres puertas de entrada (sin orden rígido)

Un profesional o institución puede ingresar al ecosistema Origen Salud por cualquiera de estas tres dimensiones:
1. **Consultar aranceles y convenios:** resolver una necesidad inmediata de consultorio/facturación (cuánto paga un financiador, vigencia, código, coseguro, autorización).
2. **Consultar y utilizar UVR:** comparar complejidad relativa técnica de prestaciones y metodologías documentadas.
3. **Utilizar catálogos propios (`DENTAR`, `OFTAR`):** adoptar terminología clínica normalizada, interoperable con SNOMED CT, CIE-10, CDT y FHIR R4.

### Recorrido demostrativo recomendado
`Consulta de nomencladores y aranceles` → `Conocimiento de UVR` → `Integración con prestaciones canónicas` → `Adopción de DENTAR / OFTAR` → `Utilización progresiva del ecosistema Origen Salud`.

---

## 2. Taxonomía de usuarios y niveles de adopción

> Un registro de usuario en la plataforma **no** constituye prueba de adopción real.

| Perfil | Qué hace | Evidencia verificable |
| --- | --- | --- |
| **Usuario que consulta** | Busca aranceles, códigos o nomencladores de forma puntual o frecuente. | Consultas registradas en logs / sesiones |
| **Usuario que utiliza UVR** | Consulta valoraciones UVR publicadas y sus componentes. | Consultas a `/uvr`, API o módulo UVR |
| **Usuario que aporta información** | Reporta actualizaciones o condiciones arancelarias (`pendiente de verificación`). | Envíos con trazabilidad de aporte |
| **Profesional validador** | Participa en revisión técnica de equivalencias o criterios metodológicos. | Registro de revisión en gobernanza |
| **Institución que adopta/respalda** | Colegio, asociación o financiador que valida criterios o publica información documentada. | Acta/referencia documental verificada |
| **Usuario que adopta catálogos propios** | Integra `DENTAR-PR/DX` u `OFTAR-PR/DX` en su práctica o software vía API (`/v1`, `/fhir`). | Consumo activo con API Key o portal |

---

## 3. Plan de fases actualizado

### Fase 1 — Consolidación estratégica y auditoría *(etapa actual)*
- Revisar la infraestructura UVR existente (`/admin/uvr`, `UvrGovernanceService`, `os_uvr_eligible_catalog`).
- Revisar la experiencia pública actual (`/uvr`, `/browse`, `/docs`).
- Analizar Regional IV Capital como referencia funcional ([`analisis-regional4-capital.md`](analisis-regional4-capital.md)).
- Auditar el modelo de datos existente y compatibilidad ([`modelo-datos-aranceles.md`](modelo-datos-aranceles.md)).
- Evaluar la disponibilidad y procedencia de información arancelaria.
- Identificar brechas funcionales y definir el módulo `Aranceles y convenios`.

### Fase 2 — Primera experiencia profesional
- Consulta unificada de prestaciones y nomencladores conocidos reutilizando `BrowseService` y `CatalogRepository` (sin depender de la API externa), según [`especificacion-tecnica-consulta-unificada.md`](especificacion-tecnica-consulta-unificada.md).
- Consulta pública transparente de valoraciones UVR publicadas (`UvrPublicRepository` / `v_os_uvr_prestacion_public`) y ficha en 4 bloques según [`diseno-consulta-unificada.md`](diseno-consulta-unificada.md).
- Consulta de aranceles y condiciones disponibles (exclusivamente cuando exista información validada y fuente documentada).
- Diseño de experiencia profesional centrada en consultorio (búsqueda rápida, vigencias visibles, sin jerga interna).

### Fase 3 — Piloto odontológico
- Integración operativa del `nomenclador-odontologico-ar`.
- Uso y ampliación de equivalencias validadas hacia `DENTAR-PR`.
- Consulta de UVR odontológicas publicadas.
- Consulta de aranceles y condiciones odontológicas disponibles por financiador.
- Prueba guiada con profesionales odontólogos referentes y recolección de observaciones.

### Fase 4 — Expansión oftalmológica
- Integración de nomencladores oftalmológicos (`nomenclador-oftalmologico-cao-ar`, `nomenclador-oftalmologico-regional-ar`).
- Aprobación de correspondencias hacia `OFTAR-PR` en `os_oftar_nomenclador_match`.
- Consulta UVR publicada sobre `OFTAR-PR` e incorporación diagnóstica con `OFTAR-DX` (sin UVR).
- Piloto con profesionales de oftalmología.

### Fase 5 — Expansión interdisciplinaria
- Evaluar `kinesiologia`, `salud-mental`, `imagenes-ar` y otras especialidades respetando sus metodologías y unidades propias.
- No incorporar disciplinas indiscriminadamente ni asumir que comparten la misma metodología de valoración que odontología u oftalmología.
