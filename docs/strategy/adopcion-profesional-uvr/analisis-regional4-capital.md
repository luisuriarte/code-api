# Análisis Funcional de Referencia: Regional IV Capital (`aranceles.php`)

**URL analizada:** `https://regional4.org.ar/aranceles.php`  
**Propósito:** Referencia funcional para entender qué consulta cotidianamente un profesional y qué valor aporta la dimensión **Consultar** en Origen Salud.

> [!NOTE]
> Este documento describe únicamente lo observado en la página pública como referencia funcional. No copia diseño, código ni contenidos; no implica scraping ni importación de datos; y no supone relación institucional ni oficialidad universal de los valores publicados.

---

## 1. Campos y elementos efectivamente observados

Al inspeccionar la página pública se verificaron los siguientes elementos:

| Elemento observado | Detalle real en la página |
| --- | --- |
| **Arancel ético de referencia** | Afiche/imagen oficial (`/aranceles.jpg`) con enlace para ampliar. |
| **Indicador de última vigencia** | Recuadro destacado (`Última vigencia registrada · Obras sociales`: `01/12/2026`). |
| **Agrupación por obra social** | Filas de grupo (`tr.fila-grupo`, `data-obra-social`) con el nombre del financiador y aclaraciones operativas en línea (ej. *"AMICOS (Se autoriza por Mican Salud)"*). |
| **Vigencia por financiador** | Fecha de vigencia visible en cada grupo (`Vigencia: 01/10/2026`, `data-vigencia`). |
| **Columnas de la tabla** | 4 columnas: `SESIÓN` (modalidad/prestación), `FINAL` (importe monetario), `CÓDIGOS` (código de prestación) y `DESCRIPCIÓN` (observaciones cuando existen). |
| **Buscador instantáneo** | Campo de texto único (`#filtroTabla`) que filtra en cliente por obra social, código o práctica, con botón *"Limpiar búsqueda"* y contador dinámico (`276 registros`). |
| **Exportación** | Descarga en Excel (`?export=excel`) y generación de PDF en cliente (`jsPDF` + `jspdf-autotable`). |

### Campos que **no** están estructurados como columnas independientes en esa vista
- **Planes específicos** (aparecen solo como texto libre en la descripción o grupo cuando aplica).
- **Coseguros**, **topes numéricos de sesiones** y **reglas formales de autorización** (no existen campos estructurados; ocasionalmente figuran como nota de texto junto al nombre de la obra social).
- **Equivalencias terminológicas** o vínculo con catálogos canónicos (`SNOMED CT`, `CIE-10`, `DENTAR`, `OFTAR`).
- **Valoración relativa (UVR)** separada del arancel monetario.

---

## 2. Qué problema cotidiano resuelve

Un profesional en consultorio necesita responder en segundos:
1. *¿Cuánto se reconoce hoy por esta práctica en esta obra social?*
2. *¿Con qué código se factura?*
3. *¿Desde qué fecha está vigente ese valor?*
4. *¿Requiere autorización previa o tiene alguna condición particular?*

Regional IV Capital resuelve esto centralizando todo en una sola vista buscable y exportable, evitando que el profesional recorra PDFs dispersos de cada obra social.

---

## 3. Qué toma Origen Salud como referencia y qué valor adicional aporta

### Referencias funcionales útiles
- Búsqueda única e instantánea por financiador, código o descripción.
- Fecha de vigencia visible por financiador/convenio y fecha de última actualización.
- Agrupación clara por financiador con exportación rápida (PDF/CSV).

### Valor diferencial que propone Origen Salud (no presente en la referencia)
1. **Estructura normalizada de condiciones:** separar en campos propios `plan`, `coseguro`, `autorización`, `límite de sesiones`, `restricciones` y `prestaciones agrupadas`.
2. **Separación conceptual obligatoria:** distinguir **Nomenclador** (qué práctica es) ↔ **UVR** (valoración relativa técnica) ↔ **Arancel** (importe reconocido por un financiador en una vigencia).
3. **Trazabilidad y fuente:** distinguir explícitamente arancel oficial de financiador, referencia de entidad profesional, convenio documentado o dato pendiente de verificación.
4. **Puente hacia catálogos propios:** mostrar la equivalencia validada con `DENTAR-PR` u `OFTAR-PR` y su mapeo `SNOMED CT` / `FHIR`.
