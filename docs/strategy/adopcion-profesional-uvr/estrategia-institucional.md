# Estrategia de Vinculación Institucional

## 1. Objetivo

Construir legitimidad técnica y validar los criterios de valoración UVR y los catálogos DENTAR y OFTAR junto con actores representativos del sistema de salud, evitando publicar criterios propios como si fueran aranceles oficiales.

---

## 2. Segmentos de actores objetivo

| Segmento | Rol en el proyecto | Propuesta de valor |
| --- | --- | --- |
| **Colegios y círculos profesionales** | Validación de nomenclaturas habituales, tiempos clínicos y complejidad relativa en odontología y oftalmología. | Herramienta transparente para justificar honorarios relativos separados de la inflación nominal. |
| **Asociaciones de especialistas** | Revisión clínica de `DENTAR-PR/DX` y `OFTAR-PR/DX`, equivalencias y perfiles metodológicos. | Catálogos estructurados con respaldo SNOMED CT / CIE-10 / FHIR sin perder referencia local. |
| **Federaciones y confederaciones** | Difusión a escala, mesas técnicas de homogeneización y pilotos regionales. | Estándar común comparable entre jurisdicciones (`os_uvr_geo_index`). |
| **Instituciones académicas / cátedras** | Auditoría metodológica, revisión de literatura y estudios de tiempos/esfuerzo. | Base trazable y versionada para investigación en gestión y economía sanitaria. |
| **Profesionales referentes (early adopters)** | Participación en grupos piloto (Fase 2 odontología, Fase 4 oftalmología) y feedback temprano de usabilidad. | Acceso anticipado a API Demo / Portal de clientes y canal directo de sugerencias. |
| **Financiadores / áreas de auditoría** | Contraste de correspondencias con nomencladores vigentes (PMO, CAO, C.O.R.A.). | Reducción de ambigüedad entre prestación facturada, código canónico y diagnóstico. |

---

## 3. Dinámica de trabajo institucional

1. **Presentación institucional acotada:** mostrar el funcionamiento real de UVR (componentes `work`, `practice_expense`, `professional_liability`, separación del valor monetario) y las equivalencias con nomencladores existentes.
2. **Grupos de validación y piloto:** conformar grupos reducidos por especialidad (primero odontología, luego oftalmología) con objetivos claros de revisión de ítems prioritarios.
3. **Trazabilidad documental:** toda observación o validación institucional se registra como evidencia (`source_reference` / `eligibility_evidence`) en el módulo de gobernanza y en los informes mensuales de [`docs/adopcion/`](../../adopcion/README.md).
4. **Comunicación honesta:** distinguir siempre entre **metodología propuesta**, **propuesta en revisión institucional** y **criterio validado**.
