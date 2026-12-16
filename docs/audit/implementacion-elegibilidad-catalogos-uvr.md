# Informe de implementación controlada — Elegibilidad UVR

**Proyecto:** Origen Salud (`code-api`)  
**Referencia:** [`docs/audit/auditoria-elegibilidad-catalogos-uvr.md`](auditoria-elegibilidad-catalogos-uvr.md)  
**Fecha:** 2026-12-16  
**Estado:** Implementado en repositorio local y verificado con `php -l` y `php tests/run.php`. **Pendiente de backup y ejecución en producción (VPS).**

---

## 1. Archivos modificados y creados

| Archivo | Cambio realizado |
| --- | --- |
| [`sql/08_arquitectura/uvr_elegibilidad_catalogos.sql`](../../sql/08_arquitectura/uvr_elegibilidad_catalogos.sql) *(nuevo)* | Migración aditiva e idempotente: habilita `oftar-pr` junto a `dentar-pr` en `public.os_uvr_eligible_catalog`, otorga `GRANT SELECT` a `origen_med`, actualiza `v_os_uvr_prestacion_public` para exigir catálogo elegible y agrega trigger `trg_os_uvr_prestacion_valuation_eligible` en `os_uvr_prestacion_valuation`. |
| [`portal/Repositories/CatalogReferenceRepository.php`](../../portal/Repositories/CatalogReferenceRepository.php) | Reemplaza la lista negra `$excluded` por `uvrEligibleCatalogs()` (JOIN contra `public.os_uvr_eligible_catalog`), mantiene `uvrCatalogs()` como alias compatible y agrega `isUvrEligible(string $code): bool`. |
| [`portal/Repositories/UvrRepository.php`](../../portal/Repositories/UvrRepository.php) | `linkedPrestaciones()` exige `JOIN public.os_uvr_eligible_catalog e ON e.catalog_code = pc.catalog_code AND e.is_active = TRUE`. |
| [`portal/Admin/UvrGovernanceService.php`](../../portal/Admin/UvrGovernanceService.php) | `editableCatalogs()` y `proposalCatalogs()` usan `CatalogReferenceRepository::uvrCatalogs()`; `isUvrCatalog()` delega a `isUvrEligible()`; `propose()` (legacy y transversal), `decide()` y `publish()` revalidan elegibilidad antes de operar. |
| [`tests/run.php`](../../tests/run.php) | Agrega verificaciones `UVR-ELIG-01` a `UVR-ELIG-06`. |
| [`docs/audit/auditoria-elegibilidad-catalogos-uvr.md`](auditoria-elegibilidad-catalogos-uvr.md) | Actualizada con estado de implementación local y pendiente de despliegue. |

---

## 2. Verificación ejecutada en entorno local

- `php -l` sobre `portal/Repositories/CatalogReferenceRepository.php`, `portal/Repositories/UvrRepository.php`, `portal/Admin/UvrGovernanceService.php` y `tests/run.php`: **sin errores de sintaxis**.
- `php tests/run.php`: **todas las comprobaciones locales en verde** (ver salida exacta en la respuesta de entrega).
- **Limitación conocida (sin simulación):** En este entorno local no hay conexión a PostgreSQL del VPS (`PortalDatabase: database_not_configured`). Las pruebas contra datos vivos de `origen_codes` (casos 1–13 en producción) deben ejecutarse tras aplicar la migración en el VPS.

---

## 3. Riesgos pendientes antes de producción

1. Si en `origen_codes` existiera alguna valoración histórica en `os_uvr_valuation` o `os_uvr_prestacion_valuation` asociada a un catálogo no elegible, **no se elimina** (se preserva intacta), pero no permitirá nuevas propuestas ni publicaciones sobre ese catálogo.
2. En el VPS debe confirmarse previamente el estado real de `os_uvr_eligible_catalog` y `os_uvr_valuation` con las consultas de solo lectura del §13.5 de la auditoría.

---

## 4. Instrucciones de despliegue controlado en el VPS (requiere autorización expresa)

### Paso 1: Respaldo obligatorio y hash SHA-256
```bash
BACKUP_DIR=/var/backups/origen-uvr-$(date +%Y%m%d-%H%M%S)
mkdir -p "$BACKUP_DIR"
sudo -u postgres pg_dump -Fc origen_codes -f "$BACKUP_DIR/origen_codes.dump"
sudo -u postgres pg_dump -Fc os_admin -f "$BACKUP_DIR/os_admin.dump"
sha256sum "$BACKUP_DIR"/*.dump | tee "$BACKUP_DIR/SHA256SUMS"
```

### Paso 2: Verificación de solo lectura previa
Ejecutar las consultas del §13.5 de `docs/audit/auditoria-elegibilidad-catalogos-uvr.md` en `origen_codes`.

### Paso 3: Aplicar migración SQL aditiva
```bash
cd /var/www/html/origen.ar/code-api
sudo -u postgres psql -d origen_codes -v ON_ERROR_STOP=1 \
  -f sql/08_arquitectura/uvr_elegibilidad_catalogos.sql
```

### Paso 4: Subir archivos PHP actualizados y recargar PHP-FPM
- `portal/Repositories/CatalogReferenceRepository.php`
- `portal/Repositories/UvrRepository.php`
- `portal/Admin/UvrGovernanceService.php`
```bash
sudo systemctl reload php*-fpm
```

### Paso 5: Reversión (Rollback)
- Si se requiere deshabilitar `oftar-pr` sin tocar historial:
  ```sql
  UPDATE public.os_uvr_eligible_catalog SET is_active = FALSE WHERE catalog_code = 'oftar-pr';
  ```
- Si se requiere reversión completa de BD: restaurar `$BACKUP_DIR/origen_codes.dump` con `pg_restore`.
