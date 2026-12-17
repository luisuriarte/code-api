# Estrategia DENTAR y OFTAR: Nomencladores, UVR, Aranceles y Catálogos Propios

## 1. Integración de las cuatro capas sin confusión conceptual

Un profesional debe poder buscar un código que ya conoce (nomenclador habitual o código de financiador) y visualizar claramente cuatro capas separadas:

1. **Identificación y catálogo de origen:** código consultado, descripción y catálogo (`nomenclador-odontologico-ar`, `nomenclador-oftalmologico-cao-ar`, etc.).
2. **Equivalencia canónica y estado de validación:** correspondencia hacia `DENTAR-PR` u `OFTAR-PR` con su estado explícito (`approved` vs. `proposed` / parcial / sin correspondencia).
3. **Valoración UVR publicada (si existe):** derivada exclusivamente de la prestación canónica elegible (`dentar-pr` u `oftar-pr`).
4. **Aranceles por financiador y convenio (si existen):** valores monetarios, moneda, vigencia, coseguro y condiciones de autorización por obra social/plan.

---

## 2. Reglas estrictas de propagación y seguridad semántica

- **Sin propagación no validada:** si una correspondencia entre nomenclador externo (o código de financiador) y `DENTAR-PR` / `OFTAR-PR` está en estado `proposed`, `rejected` o es parcial sin validar, **no** se propaga UVR ni equivalencia monetaria automáticamente.
- **Sin UVR en diagnósticos:** `DENTAR-DX` (odontología) y `OFTAR-DX` (oftalmología, CIE-10 H00–H59) permanecen estrictamente separados como catálogos diagnósticos; nunca reciben valoración UVR.
- **Sin duplicación:** los nomencladores externos no duplican la prestación ni generan índices UVR paralelos.

---

## 3. Ruta progresiva por especialidad

### Odontología (Piloto — Fase 4)
- **Puente habitual:** `nomenclador-odontologico-ar` (135 ítems) + `ADA CDT 2025`.
- **Catálogo canónico de prestaciones:** `dentar-pr` (844 ítems, 270 relaciones `referencia_literal` existentes).
- **Catálogo diagnóstico complementario:** `dentar-dx` (223 ítems, sin UVR).

### Oftalmología (Expansión — Fase 5)
- **Puente habitual:** `nomenclador-oftalmologico-cao-ar` y `nomenclador-oftalmologico-regional-ar`.
- **Catálogo canónico de prestaciones:** `oftar-pr` (154 ítems, habilitado en `os_uvr_eligible_catalog`), gobernado por `os_oftar_nomenclador_match`.
- **Catálogo diagnóstico complementario:** `oftar-dx` (sin UVR).

### Otras especialidades (futuro, posterior a Fase 5–6)
- `kinesiologia`, `salud-mental`, `imagenes-ar` y `nn-pmo` pueden ingresar primero por consulta de nomencladores/aranceles, evaluando sus metodologías de valoración de forma independiente.
