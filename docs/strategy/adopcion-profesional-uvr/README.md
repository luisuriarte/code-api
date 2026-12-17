# Proyecto de Adopción Profesional UVR — Origen Salud

**Tipo:** Proyecto estratégico de producto y adopción profesional  
**Plataforma:** Origen Salud (`med.origen.ar`, `api.origen.ar`, `/portal-clientes`, `/admin`)  
**Alcance inicial:** UVR, DENTAR (`dentar-pr` / `dentar-dx`) y OFTAR (`oftar-pr` / `oftar-dx`)

---

## 1. Propósito

Posicionar Origen Salud entre los profesionales de la salud utilizando **UVR (Unidad de Valoración Relativa)** como producto transversal de entrada, permitiendo trabajar con los nomencladores habituales sin reemplazar de inmediato las herramientas actuales, y generando un camino progresivo hacia la adopción de los catálogos propios **DENTAR** y **OFTAR**.

**Estrategia central:** UVR facilita el ingreso; los catálogos propios amplían el valor; el ecosistema Origen Salud consolida la permanencia.

---

## 2. Estructura de la documentación

| Documento | Contenido |
| --- | --- |
| [`plan-adopcion.md`](plan-adopcion.md) | Etapas 1 a 5, objetivos específicos, entregables por fase y criterios de avance. |
| [`auditoria-producto-uvr.md`](auditoria-producto-uvr.md) | Diagnóstico real del módulo UVR (`AdminUvrController`, `UvrGovernanceService`, `web/uvr.php`, elegibilidad y brechas). |
| [`estrategia-dentar-oftar.md`](estrategia-dentar-oftar.md) | Integración con nomencladores habituales y adopción progresiva de `DENTAR-PR/DX` y `OFTAR-PR/DX`. |
| [`estrategia-institucional.md`](estrategia-institucional.md) | Vinculación con colegios, asociaciones, federaciones, universidades y referentes. |
| [`metricas-adopcion.md`](metricas-adopcion.md) | Indicadores de adopción, retención, cobertura terminológica y reglas de veracidad. |

---

## 3. Principios técnicos y de gobernanza

1. **Reutilizar la infraestructura existente:** aprovechar `portal/Controllers/AdminUvrController.php`, `UvrGovernanceService`, `UvrRepository` y las tablas `os_uvr_*` / `os_prestacion_*` sin duplicar motores.
2. **Separación estricta UVR vs. arancel:** los componentes relativos (`work`, `practice_expense`, `professional_liability`) viven aislados de la conversión monetaria (`os_uvr_conversion`).
3. **Elegibilidad explícita:** solo catálogos prestacionales habilitados en `public.os_uvr_eligible_catalog` (`dentar-pr`, `oftar-pr`) pueden recibir UVR; los diagnósticos (`dentar-dx`, `oftar-dx`) nunca reciben UVR.
4. **Sin duplicación de prestaciones:** los nomencladores externos se vinculan mediante equivalencias revisadas y versionadas (`os_catalog_relation` / `os_oftar_nomenclador_match` / `os_prestacion_codigo`), sin heredar UVR de mapeos no aprobados.
5. **Preservación histórica y autoridad:** las valoraciones históricas se mantienen intactas y ningún criterio se presenta como arancel oficial sin respaldo institucional.
