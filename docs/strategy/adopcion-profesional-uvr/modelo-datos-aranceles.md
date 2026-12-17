# Modelo Conceptual de Datos — Aranceles y Convenios

**Estado:** Diseño conceptual y análisis de compatibilidad (sin DDL ni migraciones en esta etapa).

---

## 1. Relevamiento del modelo existente en el repositorio (`[REPO]`)

Al revisar `sql/02_catalogs/origen_catalog_engine.sql`, `sql/08_arquitectura/fase6_uvr.sql` y `sql/08_arquitectura/uvr_transversal_prestaciones.sql` se verificaron las siguientes estructuras:

| Entidad verificada en repo | Qué resuelve hoy | Compatibilidad / diferencia |
| --- | --- | --- |
| `os_catalog`, `os_catalog_item`, `os_catalog_term` | Catálogos, ítems permanentes y términos multilingües | Base canónica intacta. No almacena financiadores ni aranceles. |
| `os_prestacion`, `os_prestacion_codigo` | Identidad transversal de prestaciones y vínculo con códigos externos | Reutilizable para vincular códigos arancelarios externos mediante correspondencias revisadas. |
| `os_uvr_eligible_catalog` | Catálogos habilitados para UVR (`dentar-pr`, `oftar-pr`) | Fuente única de elegibilidad UVR. No debe usarse para aranceles. |
| `os_uvr_valuation`, `os_uvr_prestacion_valuation` | Valoración relativa UVR versionada (nota: en repo se llama `os_uvr_prestacion_valuation`, no `os_uvr_valuation_prestacion`) | Motor UVR independiente. Nunca almacenar aranceles como componentes UVR. |
| `os_pricing_unit`, `os_fee_schedule`, `os_fee_item` (`origen_catalog_engine.sql:142-171`) | Aranceles genéricos ligados a `catalog_id` + `item_id` | **Insuficiente para financiadores/convenios:** no modela financiador, plan, convenio, coseguro, autorización, límite de sesiones, fuente ni flujo de validación. |
| `os_pricing_values` (`origen_catalog_engine.sql:177`) | Valores RVU legacy por `catalog_code` | No es un modelo de convenios por obra social ni multi-vigencia contractual. |
| `os_customer` / Invoice Ninja (`V8.001+`) | Clientes B2B de `code-api` y facturación propia de Origen Salud | Son clientes de la plataforma Origen Salud, **no** financiadores de prestaciones médicas/odontológicas. |

> [!NOTE]
> La existencia efectiva en producción de las tablas `os_prestacion*` y `os_fee_*` debe verificarse contra `origen_codes` antes de diseñar la migración definitiva.

---

## 2. Entidades conceptuales propuestas para Aranceles y Convenios

```text
[Financiador] ──< [Plan]
      │              │
      └──< [Convenio (región, vigencia, fuente, estado)]
                │
                ├──< [Ítem Arancelario (código externo, importe, moneda, vigencia, estado)]
                │         ├──> [Correspondencia Canónica] ──> os_prestacion / os_catalog_item (revisada)
                │         ├──< [Condiciones (coseguro, autorización, tope sesiones, restricciones)]
                │         └──< [Composición / Agrupación] (para módulos o prácticas agrupadas)
                │
                └──< [Historial / Auditoría de cambios] (append-only, sin sobrescribir)
```

### Descripción de los 13 conceptos requeridos
1. **Financiadores (`payer`):** obra social, prepaga, ART, mutual o aseguradora (CUIT/identificador, tipo, jurisdicción principal, estado).
2. **Planes (`payer_plan`):** planes dentro de un financiador (ej. Plan Básico, Plan 210, Plan Oro), permitiendo reglas específicas por plan o generales del financiador (`plan_id NULL`).
3. **Convenios (`fee_agreement`):** marco contractual entre financiador (y opcionalmente entidad profesional/colegio), región/jurisdicción, fecha inicio/fin y referencia documental.
4. **Prestaciones arancelarias (`fee_agreement_item`):** cada línea arancelable dentro de un convenio y vigencia.
5. **Códigos externos (`external_code`, `external_system`):** código con el que el financiador factura esa práctica (permite que un mismo código externo tenga condiciones/importes distintos según financiador o plan).
6. **Correspondencia con prestaciones canónicas (`fee_item_canonical_link`):** vínculo opcional hacia `os_prestacion` o `os_catalog_item` (`dentar-pr`, `oftar-pr`, etc.) con `correspondence_type` (`exact`, `narrower`, `broader`, `partial`) y `review_status` (`proposed`, `approved`, `rejected`). **Solo las correspondencias `approved` habilitan cruce con UVR.**
7. **Valores monetarios (`amount`):** importe reconocido (`NUMERIC(14,2)`), separado completamente de UVR.
8. **Monedas (`currency`):** código ISO (`ARS`, `USD`, etc.).
9. **Vigencias (`valid_from`, `valid_to`):** rango de fechas por convenio y/o ítem; un cambio de valor genera un nuevo registro con nueva vigencia sin pisar el anterior.
10. **Condiciones particulares (`fee_item_condition`):** estructura tipada para:
    - `copayment` (coseguro fijo o porcentaje)
    - `authorization_required` (requiere autorización / canal)
    - `session_limit` (tope de sesiones por período/tratamiento)
    - `plan_restriction` / `clinical_restriction` (edad, carencia, tope)
11. **Prestaciones compuestas o agrupadas (`fee_item_bundle`):** relación padre → hijos para módulos o paquetes arancelarios que agrupan múltiples códigos/prácticas.
12. **Fuentes de información (`source_type`, `source_reference`):** `payer_official`, `professional_entity`, `documented_agreement`, `user_submission`, `pending_verification`.
13. **Estados de validación e historial (`validation_status`, `audit_log`):** ciclo gobernado (`draft` → `proposed` → `verified` → `published` → `superseded`), con registro inmutable de quién creó, verificó o publicó cada cambio.

---

## 3. Reglas de compatibilidad e integridad

- **Cero duplicación:** no crea copias de `os_prestacion` ni de `os_catalog_item`.
- **Aislamiento de UVR:** ningún registro de `os_uvr_valuation` o `os_uvr_prestacion_valuation` se modifica por cambios arancelarios.
- **No propagación automática:** un código externo con vínculo `proposed` o `partial` nunca hereda UVR ni se presenta como equivalente confirmado.
- **Histórico preservado:** actualización de arancel = nueva fila con nueva vigencia (`valid_from`), nunca `UPDATE` destructivo sobre valores históricos.
