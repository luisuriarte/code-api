# Ciclo completo reproducible de validación V12.001 / V12.002 contra PostgreSQL aislado.
#
# Uso (PostgreSQL portable ya inicializado):
#   powershell -ExecutionPolicy Bypass -File docs/validation/run_cycle.ps1 `
#     -Psql 'C:\ruta\pgsql\bin\psql.exe' -Recreate
#
# Uso (Docker Compose):
#   powershell -ExecutionPolicy Bypass -File docs/validation/run_cycle.ps1 `
#     -Psql 'docker compose -f docs/validation/docker-compose.yml exec -T db psql' -Recreate
#
# La base debe llamarse origen_codes_portal_clientes_test o
# origen_codes_portal_clientes_validation. Nunca acepta otros nombres.

param(
    [string]$Psql = 'psql',
    [string]$PgHost = '127.0.0.1',
    [int]$PgPort = 55432,
    [string]$PgUser = 'postgres',
    [string]$Database = 'origen_codes_portal_clientes_test',
    [switch]$Recreate,
    [string]$LogDir = (Join-Path $PSScriptRoot 'logs')
)

# Los NOTICE de psql se escriben en stderr pero no son errores: se decide por EXITCODE.
$ErrorActionPreference = 'Continue'
$allowed = @('origen_codes_portal_clientes_test', 'origen_codes_portal_clientes_validation')
if ($allowed -notcontains $Database) {
    throw "Base no permitida: $Database. Solo se permiten bases de validación aisladas."
}

$root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$sqlDir = Join-Path $root 'sql/10_portal_clientes'
New-Item -ItemType Directory -Force -Path $LogDir | Out-Null

function Invoke-Sql {
    param([string]$Label, [string]$File, [string]$TargetDb = $Database)

    $log = Join-Path $LogDir ("{0}.log" -f $Label)
    if ($File) {
        $target = Join-Path $sqlDir $File
        & $Psql -h $PgHost -p $PgPort -U $PgUser -d $TargetDb -v ON_ERROR_STOP=1 -f $target *>&1 |
            Tee-Object -FilePath $log | Out-Null
    } else {
        & $Psql -h $PgHost -p $PgPort -U $PgUser -d $TargetDb -v ON_ERROR_STOP=1 -f $log *>&1 |
            Tee-Object -FilePath $log | Out-Null
    }
    $code = $LASTEXITCODE
    Write-Host ("{0}: EXIT={1} LOG={2}" -f $Label, $code, $log)
    if ($code -ne 0) {
        throw "Fallo en $Label (EXIT=$code). Revisar $log"
    }
}

if ($Recreate) {
    & $Psql -h $PgHost -p $PgPort -U $PgUser -d postgres -v ON_ERROR_STOP=1 `
        -c ("DROP DATABASE IF EXISTS {0}" -f $Database) *>&1 |
        Tee-Object -FilePath (Join-Path $LogDir '00_recreate.log') | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo eliminar la base de validación.' }
    & $Psql -h $PgHost -p $PgPort -U $PgUser -d postgres -v ON_ERROR_STOP=1 `
        -c ("CREATE DATABASE {0}" -f $Database) *>&1 |
        Tee-Object -FilePath (Join-Path $LogDir '00_recreate.log') -Append | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo crear la base de validación.' }
    & $Psql -h $PgHost -p $PgPort -U $PgUser -d $Database -v ON_ERROR_STOP=1 `
        -c "DO `$do$ BEGIN IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'origen_med') THEN CREATE ROLE origen_med LOGIN; END IF; END `$do$;" *>&1 |
        Tee-Object -FilePath (Join-Path $LogDir '00_recreate.log') -Append | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo crear el rol origen_med.' }
}

# Baseline previo a V12 (V10.002 y V11.001 se omiten: ALTER ROLE de clúster y otra base).
$baseline = @(
    'V5.001__os_customer_identity.up.sql',
    'V6.001__invoice_ninja_links.up.sql',
    'V7.001__services_entitlements.up.sql',
    'V7.002__dentar_oftar_services.up.sql',
    'V8.001__api_credentials.up.sql',
    'V10.001__public_service_requests.up.sql'
)
$i = 0
foreach ($file in $baseline) {
    $i++
    Invoke-Sql -Label ("baseline_{0:d2}" -f $i) -File $file
}

# Ciclo exacto solicitado.
$cycle = @(
    'V12.001__commercial_identity.up.sql',
    'V12.001__commercial_identity.verify.sql',
    'V12.002__service_request_lifecycle.up.sql',
    'V12.002__service_request_lifecycle.verify.sql',
    'V12.002__service_request_lifecycle.down.sql',
    'V12.002__service_request_lifecycle.verify_rollback.sql',
    'V12.001__commercial_identity.down.sql',
    'V12.001__commercial_identity.verify_rollback.sql',
    'V12.001__commercial_identity.up.sql',
    'V12.002__service_request_lifecycle.up.sql',
    'V12.001__commercial_identity.verify.sql',
    'V12.002__service_request_lifecycle.verify.sql'
)
$i = 0
foreach ($file in $cycle) {
    $i++
    Invoke-Sql -Label ("cycle_{0:d2}" -f $i) -File $file
}

# Auditoría profunda de objetos, CHECK, FK, índices, ACL y privilegios.
$integrity = Join-Path $PSScriptRoot 'integrity_checks.sql'
& $Psql -h $PgHost -p $PgPort -U $PgUser -d $Database -v ON_ERROR_STOP=1 -f $integrity *>&1 |
    Tee-Object -FilePath (Join-Path $LogDir '13_integrity.log') | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'Falló la auditoría de integridad.' }
Write-Host '13_integrity: EXIT=0'

Write-Host 'CICLO COMPLETO: EXIT=0'
