<?php

declare(strict_types=1);

/**
 * Verificación de los endpoints del catálogo técnico de /portal-clientes
 * (V7.003: odontología, oftalmología, kinesiología y nomencladores publicados).
 *
 * Modo local, sin red ni secretos:
 *   php portal-clientes/bin/verificar_endpoints_catalogos.php
 *
 * Modo HTTP real (solo GET contra https://api.origen.ar, ejecutado en el VPS):
 *   PORTAL_CUSTOMER_API_TEST_KEY=<clave> \
 *   php portal-clientes/bin/verificar_endpoints_catalogos.php --http
 *
 * Nunca imprime la clave, el cuerpo de las respuestas ni datos clínicos.
 * No ejecuta SQL, no modifica archivos y no crea clientes, facturas ni pagos.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__, 2);
$live = in_array('--http', array_slice($argv, 1), true);

$read = static function (string $relative) use ($root): string {
    $path = $root . '/' . $relative;

    return is_file($path) ? (string) file_get_contents($path) : '';
};

$index = $read('api/index.php');
$catalogService = $read('api/services/CatalogEngineService.php');
$openapi = $read('docs/api/openapi-3.1.yaml');
$readmeApi = $read('README-API.md');
$up = $read('sql/10_portal_clientes/V7.003__published_catalogs_services.up.sql');

/** @var list<array{code: string, route: string, pattern: string, live: ?string}> */
$routes = [
    ['code' => 'api.dentar', 'route' => '/v1/catalogs/dentar-pr/items', 'pattern' => "#^/v1/catalogs/([a-z0-9\\-]+)/items$#", 'live' => '/v1/catalogs/dentar-pr/items?limit=1'],
    ['code' => 'api.dentar_dx', 'route' => '/v1/odontologia/diagnosticos', 'pattern' => "\$path === '/v1/odontologia/diagnosticos'", 'live' => '/v1/odontologia/diagnosticos?limit=1'],
    ['code' => 'api.oftar', 'route' => '/v1/catalogs/oftar-pr/items', 'pattern' => "#^/v1/catalogs/([a-z0-9\\-]+)/items$#", 'live' => '/v1/catalogs/oftar-pr/items?limit=1'],
    ['code' => 'api.oftar_dx', 'route' => '/v1/catalogs/oftar-dx/items', 'pattern' => "#^/v1/catalogs/([a-z0-9\\-]+)/items$#", 'live' => '/v1/catalogs/oftar-dx/items?limit=1'],
    ['code' => 'api.kinesiologia', 'route' => '/v1/catalogs/kinesiologia/items', 'pattern' => "#^/v1/catalogs/([a-z0-9\\-]+)/items$#", 'live' => '/v1/catalogs/kinesiologia/items?limit=1'],
    ['code' => 'api.nn_pmo', 'route' => '/v1/catalogs/nn-pmo/items', 'pattern' => "#^/v1/catalogs/([a-z0-9\\-]+)/items$#", 'live' => '/v1/catalogs/nn-pmo/items?limit=1'],
    ['code' => 'api.nbu', 'route' => '/v1/catalogs/nbu/items', 'pattern' => "#^/v1/catalogs/([a-z0-9\\-]+)/items$#", 'live' => '/v1/catalogs/nbu/items?limit=1'],
    ['code' => 'api.nhpgd', 'route' => '/v1/catalogs/nhpgd/items', 'pattern' => "#^/v1/catalogs/([a-z0-9\\-]+)/items$#", 'live' => '/v1/catalogs/nhpgd/items?limit=1'],
    ['code' => 'api.andis', 'route' => '/v1/catalogs/andis/items', 'pattern' => "#^/v1/catalogs/([a-z0-9\\-]+)/items$#", 'live' => '/v1/catalogs/andis/items?limit=1'],
    ['code' => 'api.salud_mental', 'route' => '/v1/catalogs/salud-mental/items', 'pattern' => "#^/v1/catalogs/([a-z0-9\\-]+)/items$#", 'live' => '/v1/catalogs/salud-mental/items?limit=1'],
    ['code' => 'api.imagenes_ar', 'route' => '/v1/catalogs/imagenes-ar/items', 'pattern' => "#^/v1/catalogs/([a-z0-9\\-]+)/items$#", 'live' => '/v1/catalogs/imagenes-ar/items?limit=1'],
    ['code' => 'api.pmo_ar', 'route' => '/v1/catalogs/pmo-ar/items', 'pattern' => "#^/v1/catalogs/([a-z0-9\\-]+)/items$#", 'live' => '/v1/catalogs/pmo-ar/items?limit=1'],
    ['code' => 'api.catalog_releases', 'route' => '/v1/catalogs/{catalog_code}/releases', 'pattern' => "#^/v1/catalogs/([a-z0-9\\-]+)/releases$#", 'live' => '/v1/catalogs/dentar-pr/releases'],
    ['code' => 'api.catalog_item', 'route' => '/v1/catalogs/{catalog_code}/items/{item}', 'pattern' => "#^/v1/catalogs/([a-z0-9\\-]+)/items/([A-Za-z0-9\\.\\-_]+)$#", 'live' => null],
];

$failures = [];
$checks = 0;
$check = static function (bool $condition, string $message) use (&$failures, &$checks): void {
    $checks++;
    if (!$condition) {
        $failures[] = $message;
    }
};

// 1. Toda ruta publicada en V7.003 existe en api/index.php y en la migración.
foreach ($routes as $entry) {
    $check(
        str_contains($up, "'" . $entry['code'] . "'") && str_contains($up, "'" . $entry['route'] . "'"),
        'V7.003 no declara ' . $entry['code'] . ' => ' . $entry['route'] . '.'
    );
    $check(
        str_contains($index, $entry['pattern']),
        'api/index.php no resuelve ' . $entry['route'] . '.'
    );
    $check(
        !preg_match('~(^|/)(fhir|uvr|cdt)(/|$)~i', $entry['route']),
        'Ruta no permitida en el catálogo técnico: ' . $entry['route'] . '.'
    );
}

// 2. El motor de catálogos y el contrato documentado cubren las rutas.
$check(
    str_contains($catalogService, 'function listCatalogs')
        && str_contains($catalogService, 'function listReleases')
        && str_contains($catalogService, 'function listItems')
        && str_contains($catalogService, 'function getItem'),
    'CatalogEngineService no expone los métodos de catálogos, releases e ítems.'
);
$check(
    str_contains($openapi, '  /v1/catalogs:')
        && str_contains($openapi, '  /v1/catalogs/{catalog_code}/items:')
        && str_contains($openapi, '  /v1/catalogs/{catalog_code}/releases:')
        && str_contains($openapi, '  /v1/catalogs/{catalog_code}/items/{item}:')
        && str_contains($openapi, '  /v1/odontologia/diagnosticos:'),
    'OpenAPI no documenta las rutas de catálogos ni de diagnósticos odontológicos.'
);

$engineSql = $read('sql/02_catalogs/origen_catalog_engine.sql');
$oftarSql = $read('sql/03_oftar/oftar_core.sql');
$nomencladoresSql = $read('sql/06_nomencladores/04_sync_catalog_y_prestaciones.sql');
$catalogSlugs = [
    'dentar-pr', 'dentar-dx', 'oftar-pr', 'oftar-dx', 'kinesiologia',
    'nn-pmo', 'nbu', 'nhpgd', 'andis', 'salud-mental', 'imagenes-ar', 'pmo-ar',
];
foreach ($catalogSlugs as $slug) {
    $registered = str_contains($engineSql, "'" . $slug . "'")
        || str_contains($oftarSql, "'" . $slug . "'")
        || str_contains($nomencladoresSql, "'" . $slug . "'");
    $check($registered && str_contains($readmeApi, '`' . $slug . '`'), 'Catálogo no registrado/documentado: ' . $slug . '.');
}

// 3. Verificación HTTP opcional: solo GET, HTTPS, host fijo, sin cuerpo ni clave.
if ($live) {
    $key = (string) getenv('PORTAL_CUSTOMER_API_TEST_KEY');
    if ($key === '' || strlen($key) > 128 || preg_match('/^[\x21-\x7E]+$/', $key) !== 1) {
        fwrite(STDERR, "FAIL: configure PORTAL_CUSTOMER_API_TEST_KEY solo en el servidor.\n");
        exit(2);
    }
    if (!function_exists('curl_init')) {
        fwrite(STDERR, "FAIL: falta la extensión curl de PHP.\n");
        exit(2);
    }

    $base = 'https://api.origen.ar';
    foreach ($routes as $entry) {
        if ($entry['live'] === null) {
            continue;
        }

        $handle = curl_init($base . $entry['live']);
        if ($handle === false) {
            $check(false, 'No se pudo iniciar GET ' . $entry['live'] . '.');
            continue;
        }

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPGET => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['X-API-Key: ' . $key, 'Accept: application/json'],
        ]);

        curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);

        if ($error !== '') {
            $check(false, 'Error de red en ' . $entry['live'] . '.');
            echo 'FAIL ' . $entry['code'] . ' ' . $entry['live'] . " => error de red\n";
            continue;
        }

        $ok = $status === 200;
        echo ($ok ? 'OK' : 'FAIL') . ' ' . $entry['code'] . ' ' . $entry['live'] . ' => ' . $status . "\n";
        $check($ok, $entry['code'] . ' devolvió HTTP ' . $status . ' (esperado 200) en ' . $entry['live'] . '.');
    }
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, 'FAIL ' . $failure . "\n");
    }
    echo count($checks) . " comprobaciones, " . count($failures) . " fallos.\n";
    exit(1);
}

echo 'OK: ' . $checks . ' comprobaciones de endpoints (' . ($live ? 'local + HTTP GET' : 'local') . "). No se imprimieron claves ni cuerpos.\n";
exit(0);
