# Proyecto de Adopción Profesional UVR — Origen Salud

**Tipo:** Proyecto estratégico de producto y adopción profesional  
**Plataforma:** Origen Salud (`med.origen.ar`, `api.origen.ar`, `/portal-clientes`, `/admin`)  
**Alcance:** Consulta de aranceles y convenios, valoración profesional UVR y catálogos normalizados (`DENTAR`, `OFTAR` y futuras especialidades).

*(Nota: se conserva el nombre histórico "Adopción Profesional UVR", ampliado ahora para integrar **aranceles y convenios** como puerta de entrada cotidiana junto con UVR y los catálogos propios.)*

---

## 1. Propósito y problema que resuelve

Los profesionales de la salud enfrentan tres problemas cotidianos:
1. **Fragmentación arancelaria:** valores, códigos, coseguros, límites y vigencias dispersos por obra social o prepaga.
2. **Falta de referencia técnica objetiva:** dificultad para separar el valor relativo del trabajo profesional (**UVR**) de las negociaciones monetarias coyunturales.
3. **Nomencladores heterogéneos:** códigos poco normalizados que dificultan la trazabilidad clínica, auditoría e interoperabilidad.

---

## 2. Las tres dimensiones complementarias de Origen Salud

| Dimensión | Qué resuelve | Alcance |
| --- | --- | --- |
| **A. Consultar** | Necesidades cotidianas en consultorio y facturación | Nomencladores, aranceles por financiador, vigencias, coseguros, autorizaciones, topes de sesiones, restricciones por plan, prestaciones agrupadas y equivalencias. |
| **B. Valorar (UVR)** | Referencia técnica relativa basada en metodología | Componentes (`work`, `practice_expense`, `professional_liability`), cálculo por prestación, diferencias por especialidad, vigencias y autoridad de criterios. |
| **C. Normalizar** | Estabilidad semántica e interoperabilidad | Catálogos propios `DENTAR-PR`, `DENTAR-DX`, `OFTAR-PR`, `OFTAR-DX`, versiones, vigencias, mapeos SNOMED CT / CIE-10 / CDT y trazabilidad. |

### Separación conceptual obligatoria
- **Nomenclador:** identifica y describe **qué prestación** se realiza.
- **UVR:** expresa la **valoración relativa técnica** mediante una metodología documentada (nunca es un precio ni un arancel oficial).
- **Arancel:** representa el **importe monetario reconocido o acordado** según financiador, convenio, plan, región y vigencia.

---

## 3. Estrategia de adopción y etapas

No existe un orden rígido: un profesional puede entrar por **Consultar aranceles**, por **Valorar con UVR** o por **Normalizar con DENTAR/OFTAR**.

**Recorrido demostrativo recomendado:**
`Consulta de nomencladores y aranceles` → `Conocimiento de UVR` → `Integración con prestaciones canónicas` → `Adopción de DENTAR / OFTAR` → `Uso continuo del ecosistema Origen Salud`.

1. **Fase 1:** Consolidación estratégica y auditoría *(en curso — diseño y documentación)*.
2. **Fase 2:** Primera experiencia profesional (consulta de prestaciones, UVR publicadas y aranceles validados).
3. **Fase 3:** Piloto odontológico (`nomenclador-odontologico-ar` + `DENTAR-PR` + UVR + aranceles).
4. **Fase 4:** Expansión oftalmológica (`nomencladores CAO/Regional` + `OFTAR-PR` + UVR).
5. **Fase 5:** Expansión interdisciplinaria (kinesiología, salud mental, imágenes y otras, evaluadas por metodología).

---

## 4. Documentos del proyecto y estado

| Documento | Contenido | Estado |
| --- | --- | --- |
| [`plan-adopcion.md`](plan-adopcion.md) | Puertas de entrada, perfiles de usuario y Fases 1–5 actualizadas. | Actualizado |
| [`auditoria-producto-uvr.md`](auditoria-producto-uvr.md) | Verificación de `/admin/uvr`, `/uvr` y brechas para adopción profesional. | Actualizado |
| [`auditoria-busqueda-profesional.md`](auditoria-busqueda-profesional.md) | Auditoría de `BrowseController`, `BrowseService`, `UvrPublicRepository`, equivalencias y aranceles. | Completado |
| [`diseno-consulta-unificada.md`](diseno-consulta-unificada.md) | Diseño conceptual de búsqueda unificada, ficha de 4 bloques, pilotos y backlog. | Completado |
| [`verificacion-operativa-uvr.md`](verificacion-operativa-uvr.md) | Fase 2: auditoría operativa del flujo UVR, elegibilidad y vistas públicas. | Nuevo |
| [`verificacion-equivalencias.md`](verificacion-equivalencias.md) | Fase 2: modelo canónico `os_prestacion*`, equivalencias y pilotos DENTAR/OFTAR. | Nuevo |
| [`verificacion-aranceles.md`](verificacion-aranceles.md) | Fase 2: auditoría de `os_fee_*` / `os_pricing_*` y matriz real de disponibilidad. | Nuevo |
| [`especificacion-tecnica-consulta-unificada.md`](especificacion-tecnica-consulta-unificada.md) | Fase 2: arquitectura técnica sin N+1 sobre `BrowseService` y contratos de datos. | Nuevo |
| [`analisis-regional4-capital.md`](analisis-regional4-capital.md) | Análisis funcional de `regional4.org.ar/aranceles.php` como referencia. | Completado |
| [`estrategia-aranceles-convenios.md`](estrategia-aranceles-convenios.md) | Propuesta del módulo `Administración → Gestión → Aranceles y convenios`. | Completado |
| [`modelo-datos-aranceles.md`](modelo-datos-aranceles.md) | Modelo conceptual de financiadores, planes, convenios, condiciones y compatibilidad. | Completado |
| [`estrategia-dentar-oftar.md`](estrategia-dentar-oftar.md) | Puente nomencladores ↔ catálogos propios ↔ UVR ↔ aranceles. | Actualizado |
| [`estrategia-institucional.md`](estrategia-institucional.md) | Actores institucionales, fuentes, validadores y reglas de aval. | Actualizado |
| [`metricas-adopcion.md`](metricas-adopcion.md) | Indicadores de aranceles, UVR, conversión y retención. | Actualizado |
