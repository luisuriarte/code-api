<?php

declare(strict_types=1);

/**
 * Runner de los casos C1…C8 del anexo 6B-2.
 *
 * Uso (en el VPS, con .env de prueba ya configurado):
 *   php docs/portal-clientes/fixtures/anexo6b2_run_cases.php all
 *   php docs/portal-clientes/fixtures/anexo6b2_run_cases.php C1
 *
 * Solo invoca CommercialLinkService::searchClients(). NUNCA llama a link():
 * no crea vínculos. El servicio registra eventos/auditoría y, para los casos
 * needs_review, una revisión: eso es esperado y se mide en E4.
 *
 * Salida: solo estados, motivos, conteos, matched_by y hash opaco del
 * client_id (primeros 12 hex de SHA-256). No imprime token, correos ni
 * razones sociales. La comparación con lo esperado es orientativa: la
 * aprobación la registra el responsable en el anexo.
 */

use OrigenSalud\Commercial\CommercialAudit;
use OrigenSalud\Commercial\CommercialLinkRepository;
use OrigenSalud\Commercial\CommercialLinkService;
use OrigenSalud\Commercial\InvoiceNinjaGateway;
use OrigenSalud\CustomerPortal\Config;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este script solo se ejecuta por CLI.\n");
    exit(1);
}

$root = dirname(__DIR__, 3);

// Archivo de entorno seguro opcional. Se carga ANTES de bootstrap.php: como
// bootstrap usa Dotenv::createImmutable(), los valores ya presentes no se
// sobrescriben. La ruta se pasa como ANEXXO6B2_ENV_FILE (sin secretos en argv).
$extraEnv = (string) (getenv('ANEXXO6B2_ENV_FILE') ?: '');
if ($extraEnv !== '') {
    if (!is_file($extraEnv) || !is_readable($extraEnv)) {
        fwrite(STDERR, "ABORTADO: ANEXXO6B2_ENV_FILE no legible: {$extraEnv}\n");
        exit(1);
    }
    if (!class_exists(\Dotenv\Dotenv::class)) {
        fwrite(STDERR, "ABORTADO: Dotenv no disponible; no se puede cargar el entorno seguro.\n");
        exit(1);
    }
    \Dotenv\Dotenv::createImmutable(dirname($extraEnv), basename($extraEnv))->safeLoad();
}

require $root . '/bootstrap.php';

// CommercialAdminDatabase usa Portal\Config, cuyo autoloader no está en el
// bootstrap raíz (sí en portal/bootstrap.php, que además inicia sesión). Se
// registra aquí solo ese prefijo, sin efectos de sesión ni de i18n.
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'OrigenSalud\\Portal\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $path = $root . '/portal/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});

function fail(string $message, int $code): void
{
    fwrite(STDERR, "ABORTADO: {$message}\n");
    exit($code);
}

$database = 'origen_codes_portal_clientes';
$adminUserId = 2; // actor admin de la Etapa 6B (acta 6B:180).
$baseUrl = 'https://gestion.uriarte.ar';
$prefix = '/api/v1';

try {
    $repository = new CommercialLinkRepository();
    $connection = $repository->connection();
} catch (Throwable $exception) {
    $cfg = \OrigenSalud\Portal\Config::commercialAdminDatabase();
    $safeParts = [];
    foreach (explode(';', $cfg['dsn']) as $part) {
        $lower = strtolower($part);
        if (str_starts_with($lower, 'host=') || str_starts_with($lower, 'port=') || str_starts_with($lower, 'dbname=')) {
            $safeParts[] = $part;
        }
    }
    $detail = $exception->getPrevious() instanceof Throwable
        ? $exception->getPrevious()->getMessage()
        : $exception->getMessage();
    foreach ([$cfg['user'], $cfg['pass']] as $secret) {
        if ($secret !== '') {
            $detail = str_replace($secret, '[redactado]', $detail);
        }
    }
    $detail = preg_replace('/password=[^;\s]+/i', 'password=[redactado]', $detail) ?? $detail;
    fail(
        'No se pudo abrir la base comercial. pdo_pgsql='
        . (extension_loaded('pdo_pgsql') ? 'yes' : 'no')
        . ' dsn_seguro=' . implode(';', $safeParts)
        . ' detalle=' . $detail
        . '. No se ejecutó ninguna búsqueda.',
        2
    );
}

$serverInfo = $connection->query(
    'SELECT current_database() AS db, inet_server_addr() AS addr, inet_server_port() AS port'
)->fetch(PDO::FETCH_ASSOC);
$currentDatabase = (string) ($serverInfo['db'] ?? '');
if ($currentDatabase !== $database) {
    fail("base efectiva={$currentDatabase}; se requiere {$database}. Revisar COMMERCIAL_ADMIN_DB_DSN / PORTAL_CUSTOMER_DB_DSN. No se ejecutó ninguna búsqueda.", 2);
}

$gateway = new InvoiceNinjaGateway();
$config = Config::invoiceNinja();
$httpEnabled = Config::invoiceNinjaHttpEnabled();

if ($gateway->mode() !== 'http' || $httpEnabled !== true) {
    fail('mode=http y httpEnabled=true son obligatorios (token de prueba de PORTAL_CUSTOMER_IN_TOKEN). No se ejecutó ninguna búsqueda.', 3);
}
if (($config['base_url'] ?? '') !== $baseUrl || ($config['api_prefix'] ?? '') !== $prefix) {
    fail('base_url/api_prefix no coinciden con el tenant de prueba autorizado. No se ejecutó ninguna búsqueda.', 4);
}

$service = new CommercialLinkService($repository, $gateway, new CommercialAudit($connection));

/** Mapeo devuelto por el fixture: A=13, B=14, C=15, D=16. */
$expectedOrgs = [
    13 => ['A', 'ANEXO6B2-A'],
    14 => ['B', 'ANEXO6B2-B'],
    15 => ['C', 'ANEXO6B2-C'],
    16 => ['D', 'ANEXO6B2-D'],
];
$visibleRows = $connection->query(
    "SELECT id, code, status FROM os_customer.organization WHERE code LIKE 'ANEXO6B2-%' ORDER BY id"
)->fetchAll(PDO::FETCH_ASSOC);
$visible = [];
foreach ($visibleRows as $row) {
    $visible[] = ($row['id'] ?? '?') . ':' . ($row['code'] ?? '?') . ':' . ($row['status'] ?? '?');
}
$server = ($serverInfo['addr'] ?? 'socket') . ':' . ($serverInfo['port'] ?? '-');

$orgStatement = $connection->prepare(
    'SELECT code, status FROM os_customer.organization WHERE id = :id'
);
foreach ($expectedOrgs as $id => [$letter, $code]) {
    $orgStatement->execute([':id' => $id]);
    $org = $orgStatement->fetch(PDO::FETCH_ASSOC);
    if (!is_array($org) || ($org['code'] ?? '') !== $code || ($org['status'] ?? '') !== 'active') {
        fail(
            "organización {$letter} (id={$id}, code={$code}) no encontrada o no activa. "
            . "db={$currentDatabase} server={$server} filas_visibles=" . ($visible === [] ? 'ninguna' : implode(', ', $visible))
            . '. No se ejecutó ninguna búsqueda.',
            5
        );
    }
}

$cases = [
    'C1' => [
        'org' => 13,
        'criteria' => ['tax_id' => '30-31110000-5'],
        'expect' => ['exact', 'exact_match', 1, 'tax_id'],
    ],
    'C2' => [
        'org' => 13,
        'criteria' => ['legal_name' => 'Clínica Aurora Ficticia S.R.L.'],
        'expect' => ['exact', 'exact_match', 1, 'legal_name'],
    ],
    'C3' => [
        'org' => 13,
        'criteria' => ['number' => 'FIN-AUR-001'],
        'expect' => ['exact', 'exact_match', 1, 'number'],
    ],
    'C4' => [
        'org' => 16,
        'criteria' => ['tax_id' => '30-31110009-0'],
        'expect' => ['error', 'invalid_cuit', 0, '-'],
    ],
    'C5' => [
        'org' => 14,
        'criteria' => ['tax_id' => '30-31110004-8'],
        'expect' => ['none', 'no_match', 0, '-'],
    ],
    'C6' => [
        'org' => 14,
        'criteria' => ['email' => ['contacto@beta.example.test']],
        'expect' => ['needs_review', 'email_only_match', 1, 'contact'],
    ],
    'C7' => [
        'org' => 15,
        'criteria' => ['legal_name' => 'Instituto Diagnóstico Ficticio S.R.L.'],
        'expect' => ['needs_review', 'multiple_candidates', 2, 'legal_name'],
    ],
    'C8' => [
        'org' => 16,
        'criteria' => ['tax_id' => '30-31110009-9'],
        'expect' => ['exact', 'exact_match', 1, 'tax_id'],
    ],
];

$requested = strtoupper(trim((string) ($argv[1] ?? 'all')));
if ($requested === 'ALL') {
    $selected = $cases;
} elseif (isset($cases[$requested])) {
    $selected = [$requested => $cases[$requested]];
} else {
    fail('Argumento inválido. Usar: all | C1 | C2 | C3 | C4 | C5 | C6 | C7 | C8', 6);
}

$tokenPresent = ($config['token'] ?? '') !== '' ? 'yes' : 'no';
echo 'fecha=' . gmdate('Y-m-d\TH:i:s\Z') . PHP_EOL;
echo "db={$currentDatabase} modo={$gateway->mode()} httpEnabled=true token_present={$tokenPresent} base_url={$baseUrl} prefix={$prefix} admin_user={$adminUserId}" . PHP_EOL;
echo 'hash=primeros 12 hex de sha256(client_id); coincidencia es orientativa, aprobacion pendiente' . PHP_EOL;

$matched = 0;
foreach ($selected as $name => $case) {
    $result = $service->searchClients($case['org'], $case['criteria'], $adminUserId);

    $status = (string) ($result['status'] ?? '-');
    $reason = (string) ($result['reason'] ?? '-');
    $candidates = is_array($result['candidates'] ?? null) ? $result['candidates'] : [];
    $count = count($candidates);
    $matchedBy = '-';
    $hashes = [];
    foreach ($candidates as $candidate) {
        $matchedBy = (string) ($candidate['matched_by'] ?? '-');
        $clientId = (string) ($candidate['client_id'] ?? '');
        $hashes[] = substr(hash('sha256', $clientId), 0, 12);
    }
    if ($count === 0 && isset($result['error'])) {
        $reason = (string) $result['error'];
    }

    [$expectedStatus, $expectedReason, $expectedCount, $expectedMatchedBy] = $case['expect'];
    $ok = $status === $expectedStatus
        && $reason === $expectedReason
        && $count === $expectedCount
        && $matchedBy === $expectedMatchedBy;
    if ($ok) {
        $matched++;
    }

    printf(
        "%s org=%d esperado=%s/%s/%d/%s obtenido=%s/%s/%d/%s coincide=%s candidatos=%s review_id=%s\n",
        $name,
        $case['org'],
        $expectedStatus,
        $expectedReason,
        $expectedCount,
        $expectedMatchedBy,
        $status,
        $reason,
        $count,
        $matchedBy,
        $ok ? 'SI' : 'NO',
        $hashes === [] ? '-' : implode(',', $hashes),
        isset($result['review_id']) && $result['review_id'] !== null ? (string) $result['review_id'] : '-'
    );
}

printf("resumen=%d/%d coincidencias; no constituye aprobacion\n", $matched, count($selected));
