# Estrategia DENTAR y OFTAR: Nomencladores, UVR, Aranceles y Catálogos Propios

## 1. Integración de las cuatro capas sin confusión conceptual

Un profesional debe poder comenzar consultando un código que ya conoce (nomenclador habitual) y visualizar claramente cuatro capas separadas:
1. **Identificación y catálogo de origen:** código consultado, descripción y nomenclador.
2. **Equivalencia canónica y estado:** correspondencia hacia `DENTAR-PR` u `OFTAR-PR` distinguiendo vigentes (`approved`), parciales, propuestas (si está autorizado) e históricas (`deprecated`, fuera de la consulta activa).
3. **Valoración UVR publicada y vigente:** exclusivamente en prestaciones elegibles (`dentar-pr`, `oftar-pr`).
4. **Aranceles por financiador y convenio (Fase 6):** separados de UVR y solo visibles cuando fuente, vigencia y permisos estén comprobados.

---

## 2. Reglas obligatorias

- **`DENTAR-DX` y `OFTAR-DX` no reciben UVR:** los catálogos diagnósticos permanecen estrictamente separados.
- **Sin duplicación:** los nomencladores externos no duplican prestaciones canónicas.
- **Sin propagación parcial, obsoleta ni arancelaria:** una equivalencia parcial (`narrower`, `broader`, `related`) no transmite UVR automáticamente; una relación `deprecated` no participa en la consulta activa; y una equivalencia clínica **nunca** implica equivalencia arancelaria o contractual en un financiador.
- **Adopción progresiva:** el profesional no necesita adoptar `DENTAR` ni `OFTAR` para consultar sus códigos habituales o UVR.

---

## 3. Ruta progresiva por especialidad

### Odontología — Fase 4 (Piloto)
- **Puerta de entrada habitual:** `nomenclador-odontologico-ar` + `ADA CDT 2025` *(snapshot del repositorio al `2026-11-19`, fuente `README.md` raíz: `135` ítems en `nomenclador-odontologico-ar` y `270` relaciones `referencia_literal`; no demuestra aprobación ni publicación en producción, cuyo estado vivo es `NO VERIFICABLE` localmente)*.
- **Catálogo propio de prestaciones:** `dentar-pr` *(snapshot repositorio `2026-11-19`, `README.md` raíz: `844` ítems)*, elegible para UVR en `os_uvr_eligible_catalog`.
- **Catálogo diagnóstico separado:** `dentar-dx` *(snapshot repositorio `2026-11-19`, `README.md` raíz: `223` ítems; permanece sin UVR)*.

### Oftalmología — Fase 5 (Expansión)
- **Puerta de entrada habitual:** `nomenclador-oftalmologico-cao-ar` y `nomenclador-oftalmologico-regional-ar`.
- **Catálogo propio de prestaciones:** `oftar-pr` (elegible en `os_uvr_eligible_catalog`), gobernado por `os_oftar_nomenclador_match`.
- **Catálogo diagnóstico separado:** `oftar-dx` (permanece como diagnóstico, sin UVR).
