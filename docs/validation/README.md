# Validación aislada de fases 1 y 2

Entorno reproducible para ejecutar el ciclo PostgreSQL de las migraciones
`V12.001` y `V12.002` sin tocar bases operativas.

## Archivos

- `docker-compose.yml`: PostgreSQL 16.4 efímero, solo en `127.0.0.1:55432`.
- `run_cycle.ps1`: baseline + ciclo up/verify/down/verify_rollback/reinstalación + auditoría.
- `integrity_checks.sql`: consultas reales de objetos, CHECK, FK, índices, ACL,
  privilegios, secuencias y unicidad.
- `logs/`: salida real de la corrida definitiva (no simulada).
- `../audit/validacion-integral-fases-1-2-invoice-ninja.md`: informe con resultados.

## Requisitos

- Docker Compose (opcional) **o** PostgreSQL portable 16.4 ya inicializado.
- Cliente `psql` 16.
- PHP 8.x con `pdo_pgsql` para `../../tests/functional_postgres.php`.

## Ejecución con Docker Compose

```powershell
docker compose -f docs/validation/docker-compose.yml up -d
powershell -ExecutionPolicy Bypass -File docs/validation/run_cycle.ps1 `
  -Psql 'docker compose -f docs/validation/docker-compose.yml exec -T db psql' -Recreate
```

## Ejecución con PostgreSQL portable (sin Docker)

```powershell
$pg = 'C:\ruta\pg16\pgsql\bin'
& "$pg\initdb.exe" -D "$env:TEMP\opencode\pg16\data" -U postgres --auth=trust --encoding=UTF8 --locale=C
& "$pg\pg_ctl.exe" -D "$env:TEMP\opencode\pg16\data" -o "-p 55432 -h 127.0.0.1" start
powershell -ExecutionPolicy Bypass -File docs/validation/run_cycle.ps1 `
  -Psql "$pg\psql.exe" -Recreate
php -d extension=php_pgsql.dll -d extension=php_pdo_pgsql.dll tests/functional_postgres.php
```

## Salvaguardas

- El script solo acepta `origen_codes_portal_clientes_test` o
  `origen_codes_portal_clientes_validation` como nombre de base.
- Todas las sentencias se ejecutan con `ON_ERROR_STOP=1`.
- El volumen efímero de Docker se descarta al eliminar el contenedor. No se usan
  credenciales productivas ni se accede a Invoice Ninja.
- La suite PHP aborta si `current_database()` no es `origen_codes_portal_clientes_test`
  ni `origen_codes_portal_clientes`. En VPS con `peer authentication`, usar
  `VALIDATION_CUSTOMER_SET_ROLE=origen_customer` para reutilizar la conexión
  administrativa sin contraseña del rol operativo.

## Logs de la corrida definitiva

`00_recreate`, `baseline_01`…`baseline_06`, `cycle_01`…`cycle_12`,
`13_integrity`, `14_functional_php`, `15_static_suite`, `16_i18n`,
`17_permissions_regressions`, más `deploy_01`…`deploy_05` de la aplicación
`up` final. Todos los pasos terminaron con `EXIT=0`.
