# Estrategia de Aranceles y Convenios — Origen Salud

**Ubicación propuesta en la plataforma:** `Administración → Gestión → Aranceles y convenios` (módulo independiente, conectado solo por referencia a prestaciones canónicas y UVR).

---

## 1. Propósito

Convertir a Origen Salud en una herramienta de consulta cotidiana para los profesionales de la salud, resolviendo la consulta de aranceles, códigos de facturación, vigencias y condiciones por financiador sin mezclar estos importes contractuales con la valoración técnica relativa (**UVR**).

---

## 2. Separación conceptual obligatoria

| Concepto | Qué representa | Naturaleza |
| --- | --- | --- |
| **Nomenclador** | Identifica y describe la prestación realizada | Terminológica / clínica |
| **UVR** | Valoración relativa por esfuerzo, gasto de práctica y responsabilidad | Metodológica / técnica (`os_uvr_*`) |
| **Arancel** | Importe monetario reconocido por un financiador/convenio en una vigencia | Contractual / comercial |

> Una misma prestación puede tener un código canónico (`DNT-PR-000001`), una valoración técnica (`15 UVR`) y múltiples aranceles monetarios distintos según obra social, plan, región y fecha. **Nunca** se sobrescriben ni sustituyen entre sí.
> Asimismo, una **equivalencia clínica aprobada** no demuestra que un financiador reconozca ese código, importe o condición contractual: las correspondencias arancelarias deben vincularse de forma explícita y validada, sin propagar importes ni coseguros por equivalencia clínica.

---

## 3. Alcance funcional del módulo propuesto

### Gestión administrativa (`Administración → Gestión → Aranceles y convenios`)
- Registrar **financiadores** (obras sociales, prepagas, aseguradoras, mutuales).
- Registrar **planes** por financiador y **convenios** (jurisdicción/región, vigencia `valid_from` / `valid_to`).
- Registrar **códigos externos** usados por cada financiador y su **correspondencia** con prestaciones canónicas (`DENTAR-PR`, `OFTAR-PR` u otras), indicando estado de revisión.
- Registrar **importes monetarios**, **moneda** (`ARS`, `USD`, etc.) y **vigencias** (sin sobrescribir históricos).
- Registrar condiciones operativas estructuradas: **coseguro**, **autorización previa**, **límite de sesiones**, **restricciones por plan/edad/tope** y **prestaciones agrupadas / módulos**.
- Marcar explícitamente registros **sin vigencia confirmada** o **pendientes de verificación**.

### Consulta profesional
- Búsqueda por financiador, plan, código externo, código canónico o descripción.
- Comparación de aranceles entre financiadores para una misma prestación.
- Consulta de historial de vigencias y condiciones particulares.

---

## 4. Clasificación obligatoria de fuentes y autoridad

Cada registro arancelario deberá conservar su procedencia (`source_type`, `source_reference`, `validation_status`):

1. **Publicación oficial de financiador:** comunicado o nomenclador formal emitido por la obra social o prepaga.
2. **Publicación de entidad profesional:** listado publicado por colegio, círculo o asociación (ej. arancel ético mínimo o convenio administrado).
3. **Convenio documentado:** acuerdo contractual específico con referencia documental verificable.
4. **Aporte de usuario:** dato informado por un profesional en terreno (**siempre** marcado como `pendiente de verificación` hasta validación editorial).
5. **Pendiente de verificación:** visible solo con advertencia explícita o restringido a revisión interna según política editorial.

**Regla de honestidad:** nunca presentar como arancel oficial un valor aportado por terceros o sin vigencia y fuente documentada.

---

## 5. Multi-disciplina y multi-región

El diseño contempla cobertura progresiva por especialidad (odontología, oftalmología, kinesiología, salud mental, etc.) y por jurisdicción (CABA, Provincia de Buenos Aires, Córdoba, Santa Fe, etc.), permitiendo que un mismo financiador tenga convenios y vigencias distintas según región y plan.
