# Acta de autorización — Etapa 4: Preparación técnica

> **Estado:** AUTORIZADA y **CERRADA como preparación técnica**; sus resultados
> quedaron absorbidos por las Etapas 5 a 13. **Producción intacta hasta la Etapa 12;
> la apertura controlada de producción corresponde a la Etapa 13.**
> **Fecha:** 2026-11-24.
> **Autorizado por:** responsable del proyecto.
> **Relación:** complementa `acta-aprobacion-etapas-1-2.md`.

## 1. Autorización recibida

> Autorizo la Etapa 4 — Preparación técnica del portal `/portal-clientes`, limitada a entorno de prueba/base independiente, configuración sin secretos reales, migraciones versionadas reversibles, backup y rollback, datos ficticios y verificaciones de solo lectura autorizadas. No autorizo la Etapa 5 ni siguientes, cambios en producción, creación de esquemas de clientes, credenciales reales, operaciones comerciales reales, modificación de Nginx/Invoice Ninja/FreeScout ni commit, push o deploy.

## 2. Alcance habilitado

Se autoriza únicamente:

1. Definir un entorno de prueba o base independiente, separada de `origen_codes` productiva.
2. Documentar variables de configuración con placeholders, sin secretos reales.
3. Definir convención de migraciones versionadas y reversibles.
4. Definir procedimiento de backup y rollback para ese entorno.
5. Definir datos ficticios de prueba.
6. Ejecutar verificaciones de solo lectura autorizadas.
7. Producir documentación revisable en `docs/portal-clientes/`.

## 3. Alcance prohibido

No se autoriza:

- Etapa 5 ni siguientes.
- Creación real de `os_customer_*` ni de otros esquemas de clientes.
- DDL, DML, `COMMIT`, `INSERT`, `UPDATE`, `DELETE`, `CREATE`, `ALTER` ni `DROP` en producción.
- Cambios en `os_admin`, `os_catalog_*`, `api_clients`, autenticación de API, catálogos ni importadores.
- Creación de roles o grants reales.
- Uso de credenciales reales de Invoice Ninja, FreeScout, SMTP ni API.
- Creación de clientes, contactos, presupuestos, facturas ni pagos reales.
- Modificación de Nginx, PHP-FPM, certificados, backups reales ni servicios del VPS.
- Commit, push ni deploy.

## 4. Estado actual de ejecución

| Elemento | Estado final documentado |
|---|---|
| Acta de autorización | **Emitida** (2026-11-24). |
| Documentación de alcance | **Producida**: `alcance-etapa-4-preparacion-tecnica.md`, `entorno-prueba-configuracion.md`, `plan-migraciones-versionadas.md`, `plan-backup-rollback-etapa4.md`, `datos-ficticios-etapa4.md`, `verificaciones-solo-lectura-etapa4.md`. |
| Entorno de prueba real | **Creado y utilizado**: `origen_codes_portal_clientes_test` y, desde la Etapa 13, `origen_codes_portal_clientes`; ver `acta-autorizacion-etapa-5.md` e `informe-ejecucion-etapa-13.md`. |
| Migraciones reales | **Ejecutadas en prueba**: V5.001 a V10.001 según las actas de las Etapas 5, 6, 7, 8, 10 y 13. |
| Backup real | **Ejecutado y verificado**; hashes registrados en las actas de Etapa 5, Etapa 8, Etapa 12 e `informe-ejecucion-etapa-13.md`. |
| Datos ficticios reales cargados | **Cargados** en los entornos de prueba; ver `datos-ficticios-etapa4.md` y las suites `tests/functional_postgres.php`. |
| Verificaciones en vivo | **Ejecutadas por el responsable** en el VPS; el asistente documentó los procedimientos y resultados. |
| Etapa 5 | **Autorizada y cerrada en prueba**; ver `acta-autorizacion-etapa-5.md`. |

## 5. Regla de cierre

La Etapa 4 terminó cuando el responsable revisó los artefactos, ejecutó las
verificaciones de solo lectura y emitió la autorización de la Etapa 5. Las
actividades de preparación no crearon nada en producción: la base
`origen_codes` se mantuvo intacta hasta la autorización expresa de la Etapa 13.
Este acta queda como registro histórico; no habilita trabajo adicional.
