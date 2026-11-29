# Revisión correctiva de las fases 1 y 2 — integración Origen Salud ↔ Invoice Ninja

> **Estado:** correcciones aplicadas en el árbol de trabajo local; **sin commit, push, merge ni deploy**.
> No se ejecutaron migraciones en producción ni en la base operativa actual. No se escribió en Invoice Ninja.

## 1. Alcance y estado real de Git

- Objetivo: revisar `V12.001` (identidad/vínculo comercial) y `V12.002` (ciclo de solicitudes), sus `up`, `down` y verificaciones, con criterios de reversibilidad, mínimo privilegio y tratamiento correcto de identificadores fiscales.
- Rama: `main`. HEAD al inicio y al cierre: `ef4ec965c3413beeb7bd31f1fb29c14532cb4e29` (`Merge pull request #2`). `origin/main` apunta al mismo commit.
- Commits recientes: `ef4ec96` (merge PR #2), `ceddc77` (`feat: implement commercial integration and Invoice Ninja customer linking phases 1 and 2`), `03a5b76` (merge PR #1), `0f982f6` (auditoría previa).
- **Corrección documental importante:** el informe anterior afirmaba «sin commit/push». Eso quedó obsoleto: tanto el código como los documentos de las fases 1 y 2 **ya fueron publicados** en `ceddc77` y fusionados en `main` mediante `ef4ec96`. La presente revisión no publica nada.
- Antes de esta revisión el árbol estaba limpio. Al cierre hay 18 archivos modificados (` M`) y este informe como archivo nuevo sin seguimiento (`??`), todos sin staged. Remoto configurado: `origin https://github.com/luisuriarte/code-api.git`.

## 2. Hallazgos

| ID | Severidad | Hallazgo |
|---|---|---|
| H-01 | Alta | `V12.002.up.sql` inserta en `os_customer.service_request_event` una columna `context` que la propia migración no creaba. El repositorio PHP escribe `CAST(:context AS jsonb)`: cualquier evento de Fase 2 fallaría en ejecución real. |
| H-02 | Alta | `V12.002.up.sql` reemplazaba `service_request_status_check` con un `DROP CONSTRAINT IF EXISTS` incondicional, sin comprobar la definición existente. Riesgo de descartar una restricción ajena. |
| H-03 | Alta | Los GRANT de V12 eran de tabla completa (`GRANT UPDATE ON TABLE ...`) y contradictorios con el comentario «UPDATE acotado». No había `GRANT UPDATE (columna, ...)`. |
| H-04 | Alta | Los `down` de V12 no revocaban los privilegios añadidos por sus `up`; los `verify.sql` no comprobaban ACL. Una verificación en verde no detectaba los GRANT amplios. |
| H-05 | Alta | `tax_id_cuit` validaba 11 dígitos con dígito verificador, pero **no distinguía CUIT de CUIL**. Un CUIL se persistía como «CUIT canónico». No existía representación explícita de `foreign` ni `unverified`. |
| H-06 | Media | `findOrganizationByTaxKey()` comparaba `tax_id_cuit = :key OR tax_id_normalized = :key`, permitiendo colisiones entre identificadores extranjeros numéricos y CUIT/CUIL. |
| H-07 | Media | El portal de clientes actualizaba `tax_id_normalized` sin invalidar `tax_id_cuit`/`tax_id_cuit_verified_at`, dejando metadatos desincronizados. |
| H-08 | Media | `V6.001` concedía `DELETE` sobre tablas de vínculo/revisión. V12 no lo revocaba, aunque el flujo solo hace bajas lógicas. |
| H-09 | Media | Un único rol SQL (`origen_customer`) atiende `/admin` y `/portal-clientes`; la separación real la hacen `AdminGuard`/`AccessControl` en PHP. PostgreSQL no puede distinguir admin de cliente. |
| H-10 | Baja | `fase3_comercial_permisos.sql` sigue «preparado, no ejecutado», pero `AuthService` inyecta `*` para `superadmin`, por lo que los guardias ya pasan en runtime. El catálogo SQL y la autorización efectiva divergen. |

## 3. Correcciones aplicadas

**Migraciones**

- `V12.001__commercial_identity.up.sql`
  - Nueva función `os_customer.tax_id_kind_for(TEXT)` (`cuit` para prefijos 30/33/34, `cuil` para 20/23/24/27, `NULL` en otro caso).
  - Nueva columna `organization.tax_id_kind` y constraint `organization_tax_id_kind_check`: `cuit`/`cuil` exigen `tax_id_cuit` y `tax_id_cuit_verified_at` y coherencia de prefijo; `foreign`/`unverified` exigen `tax_id_cuit IS NULL`.
  - Sin `GRANT UPDATE` de tabla completa. Se mantiene el `UPDATE` por columnas sobre vínculo y revisión, y se revoca el `DELETE` heredado de V6.001.
- `V12.001__commercial_identity.down.sql`: elimina el constraint, la columna y la función; restaura exactamente el baseline de V6.001 (`UPDATE` de tabla completa y `DELETE`) antes de borrar columnas, para que la lista de columnas del `REVOKE` siga existiendo.
- `V12.001__commercial_identity.verify.sql` / `verify_rollback.sql`: comprueban el tipo fiscal, la coherencia de prefijo, la ausencia de `UPDATE`/`DELETE` de tabla completa, los 17 `UPDATE` por columna y la desaparición de columnas/funciones tras el rollback.
- `V12.002__service_request_lifecycle.up.sql`
  - `context JSONB NOT NULL DEFAULT '{}'::jsonb` en `service_request_event` (corrige H-01).
  - Reemplazo del `CHECK` protegido por `pg_get_constraintdef`: solo se sustituye si todos los valores son conocidos y están los seis históricos; cualquier definición ajena aborta con `42809`.
  - `GRANT UPDATE` de tabla completa sustituido por `UPDATE` sobre las diez columnas que el ciclo escribe. Historial solo `SELECT, INSERT`.
- `V12.002__service_request_lifecycle.down.sql`: misma validación de definición antes de restaurar el `CHECK` V7, con guarda de reejecución que deja el `CHECK` intacto si ya está en la definición original; revocación simétrica de columnas y de los GRANT del historial antes de `DROP TABLE`.
- `V12.002__service_request_lifecycle.verify.sql`: añade comprobación de `context`, ausencia de `UPDATE` de tabla completa, las diez columnas actualizables y ausencia de `UPDATE`/`DELETE` en el historial. `verify_rollback.sql` confirma ahora que la definición del `CHECK` volvió exactamente a los seis valores de V7.

**Código PHP y traducciones**

- `src/Commercial/Cuit.php`: `kind()`, `isValidKind()` y constantes `KINDS`, `CUIT_PREFIXES`, `CUIL_PREFIXES`.
- `src/Commercial/CommercialLinkService.php`: `updateTaxId()` acepta el tipo explícito, valida coherencia prefijo/tipo y rechaza 11 dígitos con prefijo no argentino.
- `src/Commercial/CommercialLinkRepository.php`: búsqueda de duplicados **por tipo** (evita H-06) y escritura de `tax_id_kind`.
- `portal/Controllers/AdminCommercialController.php` y `portal/Views/admin/commercial/organization.php`: selector de tipo (`cuit`, `cuil`, `foreign`, `unverified`), displaying del tipo y mapeo del error `invalid_tax_id_kind`.
- `portal-clientes/Repositories/OrganizationRepository.php`: normaliza el valor con `Cuit::normalize()` y, si cambia, invalida `tax_id_cuit`, `tax_id_kind` y `tax_id_cuit_verified_at` (evita H-07).
- `portal/translations/messages.{es-AR,en,pt-BR,es}.yaml`: nuevas claves de tipo de identificador y del error, con paridad de claves.
- `tests/run.php`: 16 comprobaciones nuevas (clasificación CUIT/CUIL/extranjero, tipos admitidos, contenido de migraciones, simetría de GRANT, columna `context`, guardas del `CHECK`, reejecución del `down`, ACL en `verify` y claves i18n).

## 4. `service_request_status_check`: definición, motivo y restauración

- **Definición original** (`sql/10_portal_clientes/V7.001__services_entitlements.up.sql:66-79`):
  `CHECK (status IN ('received','under_review','needs_info','approved','rejected','converted'))`.
- **Motivo del reemplazo:** la Fase 2 introduce seis estados canónicos (`submitted`, `under_review`, `additional_information_required`, `approved`, `rejected`, `cancelled`). El valor inicial `submitted` y el estado `cancelled` no cabían en el CHECK de V7.
- **Estados históricos conservados:** `received`, `needs_info`, `converted` se mantienen en el CHECK y se normalizan solo para lectura/transición en `ServiceRequestLifecycle`. No hay backfill automático.
- **Definición resultante:** nueve valores (seis canónicos + tres históricos).
- **Ya no hay `DROP CONSTRAINT` indiscriminado:** `up` y `down` leen `pg_get_constraintdef`, validan que todos los tokens sean conocidos y que estén los seis históricos; si aparece un valor ajeno, abortan.
- **Restauración en `down`:** se reescriben `submitted → received`, `additional_information_required → needs_info`, `cancelled → rejected`; luego se restaura exactamente la definición de V7. Las solicitudes y su historial se conservan.

## 5. Privilegios mínimos y coherencia RBAC

| Objeto | Antes | Después |
|---|---|---|
| `invoice_ninja_client_link` | `SELECT, INSERT, UPDATE, DELETE` (V6) + `UPDATE` (V12.001) | `SELECT, INSERT`; `UPDATE` en 12 columnas; sin `DELETE` |
| `invoice_ninja_duplicate_review` | `SELECT, INSERT, UPDATE, DELETE` (V6) + `UPDATE` (V12.001) | `SELECT, INSERT`; `UPDATE` en 5 columnas; sin `DELETE` |
| `service_request` | `SELECT, INSERT` (V7) + `UPDATE` de tabla completa (V12.002) | `SELECT, INSERT`; `UPDATE` en 10 columnas |
| `service_request_event` | no existía | `SELECT, INSERT` en tabla; `USAGE` en secuencia; sin `UPDATE`/`DELETE` |
| `invoice_ninja_link_event` / `invoice_ninja_review_candidate` | no existían | `SELECT, INSERT`; `USAGE` en secuencia |

- No se crearon roles PostgreSQL nuevos ni se usó `ALTER DEFAULT PRIVILEGES`.
- Los permisos funcionales `commercial.link.read`, `commercial.link.manage` y `commercial.request.review` siguen perteneciendo a `os_admin` (`sql/09_admin/fase3_comercial_permisos.sql`, preparado no ejecutado). `V12.001` no inserta permisos en `os_customer`.
- `/portal-clientes` usa `AccessControl` sobre `os_customer.role_permission`; `/admin` usa `AdminGuard` + `Rbac` + CSRF. No hay sesiones ni identidades compartidas.
- **Limitación residual documentada:** `COMMERCIAL_ADMIN_DB_*` y `PORTAL_CUSTOMER_DB_*` usan el mismo rol SQL `origen_customer` sobre la misma base aislada. Aunque el `UPDATE` por columnas reduce la superficie (quedan fuera `organization_id`, `requested_by`, `note`, `created_at`, `id`), PostgreSQL **no puede impedir** que una conexión con ese rol modifique columnas administrativas si el código PHP correspondiente se cablea sin guardias. La separación admin/cliente sigue siendo competencia de RBAC en PHP. Recomendación pendiente, no aplicada por requerir acta y cambio de despliegue: rol `origen_commercial_admin` dedicado con `GRANT` propios y `COMMERCIAL_ADMIN_DB_USER` apuntando a él.
- `portal-clientes/Repositories/InvoiceNinjaLinkRepository.php` sigue siendo código muerto con capacidad latente de escritura; no se eliminó para no afectar código preexistente ajeno a estas fases. Se recomienda retirarlo o cablearlo solo desde `/admin`.

## 6. Identificadores fiscales

- `cuit`: 11 dígitos, dígito verificador válido y prefijo 30/33/34.
- `cuil`: 11 dígitos, dígito verificador válido y prefijo 20/23/24/27. Ya no se guarda como CUIT.
- `foreign`: identificador extranjero normalizado (alfanumérico en mayúsculas); `tax_id_cuit` y `verified_at` quedan `NULL`.
- `unverified`: valor normalizado sin forma argentina válida; nunca se presenta como CUIT.
- El tipo se elige explícitamente en `/admin` y se valida contra el valor: un prefijo declarado incorrecto devuelve `invalid_tax_id_kind`. Los 11 dígitos con dígito verificador inválido siguen devolviendo `invalid_cuit`.
- La verificación de duplicados ahora es **por tipo**, de modo que un identificador extranjero de 11 dígitos no bloquea la vinculación de un CUIT/CUIL legítimo.
- La vinculación sigue siendo **explícita y auditada** desde `/admin`: búsqueda de solo lectura en Invoice Ninja, correo solo como complemento y nunca suficiente; no hay auto-link por CUIT ni por email.

## 7. Verificación `up` → verificación → `down` → verificación → nueva `up`

- **No ejecutada.** No hay binarios de PostgreSQL (`psql`, `pg_ctl`, `initdb`) ni Docker en este entorno, y no hay una copia aislada autorizada. No se ejecutó nada contra la base operativa ni contra producción.
- Secuencia pendiente, para ejecutar solo sobre copia aislada `origen_codes_portal_clientes*`:

```text
V12.001.up.sql  → V12.001.verify.sql
V12.002.up.sql  → V12.002.verify.sql
V12.002.down.sql → V12.002.verify_rollback.sql
V12.001.down.sql → V12.001.verify_rollback.sql
V12.001.up.sql  → V12.002.up.sql → verify de ambas  (reejecución tras rollback)
```

- Resultados esperados de los `verify.sql` están anotados en cada consulta. Los `down` son re-ejecutables (`IF EXISTS`) y restauran los GRANT del baseline; la nueva `up` vuelve a crear columnas, constraints, funciones, índices y GRANT por columnas.
- Integridad de preexistentes: los `down` no tocan `os_catalog`, DENTAR/OFTAR/PMO, API pública ni autenticación; conservan `audit_log` y las solicitudes. Los únicos datos prescindibles son los creados por las propias fases 1/2.

## 8. Pruebas ejecutadas

- `php -l` sobre los siete archivos PHP modificados: **sin errores de sintaxis**.
- `php tests/run.php`: **OK: 4216 comprobaciones** (antes: 4200; se añadieron 16).
- Paridad de traducciones admin entre `es-AR`, `en`, `pt-BR` y `es`: incluida y superada en la suite.
- No se ejecutaron pruebas funcionales contra PostgreSQL ni llamadas a Invoice Ninja (ver §7 y §10).

## 9. Estado de publicación durante esta revisión

- **Sin commit, push, merge ni deploy.** Los cambios quedan como modificaciones locales sin staged sobre `main` en `ef4ec96`.
- La publicación previa (`ceddc77`, `ef4ec96`) ya incluía el código y los documentos originales de las fases 1 y 2; este informe y las correcciones **no** forman parte de esos commits.

## 10. Conclusiones y trabajo pendiente

1. Aplicar la secuencia de §7 en una copia aislada con acta y backup antes de cualquier despliegue.
2. Verificar contra la versión real de Invoice Ninja: token, filtros `/clients?tax_id|legal_name|email` y modo de prueba. Sigue pendiente; el matching de la solicitud pública permanece deshabilitado por defecto (`INVOICE_NINJA_CLIENT_MATCHING`).
3. Decidir, con acta nueva, si se crea el rol `origen_commercial_admin` para trasladar la frontera admin/cliente a PostgreSQL; mientras tanto, RBAC PHP es el único control efectivo.
4. Ejecutar o retirar `portal-clientes/Repositories/InvoiceNinjaLinkRepository.php` (capacidad latente de escritura).
5. Aplicar `sql/09_admin/fase3_comercial_permisos.sql` con acta, o eliminar la dependencia del wildcard `*` para que el catálogo SQL de `os_admin` sea la única fuente de autoridad.
6. Actualizar el `README.md` raíz, que hoy describe hasta V11.001, para reflejar V12.001/V12.002 y el módulo comercial.
7. Añadir pruebas funcionales de `updateTaxId()` y de los constraints SQL; la suite actual es mayormente estática.
