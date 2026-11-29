<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/portal/bootstrap.php';

use OrigenSalud\Portal\Config;
use OrigenSalud\Portal\Repositories\CatalogGovernanceRepository;
use OrigenSalud\Portal\Repositories\CatalogRepository;
use OrigenSalud\Portal\Repositories\RelationAdminRepository;

/**
 * Diagnóstico READ ONLY del buscador administrativo de catálogos.
 *
 * Uso:
 *   php tools/php/diagnose_catalog_search.php dentar-pr DNT-PR-000001
 *   php tools/php/diagnose_catalog_search.php dentar-dx Caries
 *
 * No escribe en la base.
 */

$catalog = $argv[1] ?? 'dentar-pr';
$query = $argv[2] ?? 'DNT-PR-000001';
$config = Config::database();

echo "DSN: " . preg_replace('/;password=[^;]*/i', ';password=***', $config['dsn']) . "\n";
echo "USUARIO: {$config['user']}\n";
echo "TIMEOUT: {$config['timeout']}s\n";
echo "CATALOGO: {$catalog}\n";
echo "BUSQUEDA: {$query}\n\n";

$dsn = $config['dsn'];
$user = $config['user'];
$pass = $config['pass'];
$timeout = max(1, $config['timeout']);

if ($dsn === '' || $user === '') {
    fwrite(STDERR, "PORTAL_DB_DSN o PORTAL_DB_USER vacíos.\n");
    exit(1);
}

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => false,
    ]);
    $statement = $pdo->prepare("SELECT set_config('statement_timeout', :timeout, false)");
    $statement->execute([':timeout' => ($timeout * 1000) . 'ms']);
    echo "Conexión PDO: OK\n";
} catch (PDOException $exception) {
    fwrite(STDERR, "Conexión PDO: FALLÓ\n");
    fwrite(STDERR, 'SQLSTATE: ' . $exception->getCode() . "\n");
    fwrite(STDERR, 'Mensaje: ' . $exception->getMessage() . "\n");
    exit(1);
}

$simple = 'SELECT count(*) AS total'
    . ' FROM public.os_catalog_item i'
    . ' JOIN public.os_catalog c ON c.id = i.catalog_id'
    . ' WHERE c.code = :code AND i.permanent_code ILIKE :q';

try {
    $statement = $pdo->prepare($simple);
    $statement->execute([':code' => $catalog, ':q' => '%' . $query . '%']);
    echo "Consulta simple (permanent_code): " . $statement->fetchColumn() . " fila(s)\n";
} catch (PDOException $exception) {
    echo "Consulta simple: FALLÓ\n";
    echo 'SQLSTATE: ' . $exception->getCode() . "\n";
    echo 'Mensaje: ' . $exception->getMessage() . "\n";
}

$readTables = [
    'os_catalog_identifier',
    'os_catalog_term',
    'os_clinical_category',
    'os_catalog_item_clinical_category',
    'os_catalog_category_clinical_map',
    'os_catalog_clinical_default',
    'os_catalog_item_version',
    'os_catalog_release',
    'os_catalog_language',
    'os_catalog_relation',
];

foreach ($readTables as $table) {
    try {
        $statement = $pdo->prepare(
            'SELECT CASE WHEN to_regclass(:name) IS NULL THEN FALSE'
            . " ELSE has_table_privilege(:name, 'SELECT') END"
        );
        $statement->execute([':name' => 'public.' . $table]);
        echo 'Permiso SELECT en public.' . $table . ': '
            . ($statement->fetchColumn() ? 't' : 'f') . "\n";
    } catch (PDOException $exception) {
        echo 'Permiso SELECT en public.' . $table . ': ERROR ' . $exception->getMessage() . "\n";
    }
}

echo "\n";

$full = 'SELECT i.id, i.permanent_code'
    . ' FROM public.os_catalog_item i'
    . ' JOIN public.os_catalog c ON c.id = i.catalog_id'
    . ' WHERE c.code = :code'
    . '   AND (i.permanent_code ILIKE :q'
    . "        OR EXISTS (SELECT 1 FROM public.os_catalog_item_version pv"
    . '                    WHERE pv.item_id = i.id AND pv.preferred_term ILIKE :q)'
    . '        OR EXISTS (SELECT 1 FROM public.os_catalog_identifier si'
    . '                    WHERE si.item_id = i.id AND si.value ILIKE :q)'
    . '        OR EXISTS (SELECT 1 FROM public.os_catalog_item_version sv'
    . '                    JOIN public.os_catalog_term st ON st.item_version_id = sv.id'
    . '                    WHERE sv.item_id = i.id AND st.term ILIKE :q))'
    . ' ORDER BY i.permanent_code'
    . ' LIMIT 200';

try {
    $statement = $pdo->prepare($full);
    $statement->execute([':code' => $catalog, ':q' => '%' . $query . '%']);
    $rows = $statement->fetchAll();
    echo "Consulta ampliada (repositorio): " . count($rows) . " fila(s)\n";
    foreach (array_slice($rows, 0, 10) as $row) {
        echo '  - ' . $row['id'] . ' | ' . $row['permanent_code'] . "\n";
    }
} catch (PDOException $exception) {
    echo "Consulta ampliada: FALLÓ\n";
    echo 'SQLSTATE: ' . $exception->getCode() . "\n";
    echo 'Mensaje: ' . $exception->getMessage() . "\n";
}

$exact = 'SELECT i.id, i.permanent_code, i.status, v.preferred_term,'
    . ' COALESCE(icc.clinical_category_code, map.clinical_category_code, def.clinical_category_code) AS clinical_category_code,'
    . ' catclin.name AS clinical_category_name,'
    . " (SELECT string_agg(COALESCE(si.system_name, '') || ':' || si.value, ', '"
    . ' ORDER BY si.is_primary DESC, si.id)'
    . ' FROM public.os_catalog_identifier si WHERE si.item_id = i.id) AS identifiers' . "\n"
    . '  FROM public.os_catalog_item i'
    . '  JOIN public.os_catalog c ON c.id = i.catalog_id'
    . ' LEFT JOIN public.os_catalog_item_clinical_category icc ON icc.item_id = i.id'
    . ' LEFT JOIN LATERAL ('
    . '     SELECT ccm.clinical_category_code'
    . '       FROM public.os_catalog_item_version cv'
    . '       JOIN public.os_catalog_category_clinical_map ccm ON ccm.category_id = cv.category_id'
    . '      WHERE cv.item_id = i.id'
    . '      ORDER BY cv.id DESC LIMIT 1'
    . ' ) map ON TRUE'
    . ' LEFT JOIN public.os_catalog_clinical_default def ON def.catalog_code = c.code'
    . ' LEFT JOIN public.os_clinical_category catclin'
    . '   ON catclin.code = COALESCE(icc.clinical_category_code, map.clinical_category_code, def.clinical_category_code)' . "\n"
    . '  LEFT JOIN LATERAL ('
    . '       SELECT v2.preferred_term'
    . '         FROM public.os_catalog_item_version v2'
    . '        WHERE v2.item_id = i.id'
    . "        ORDER BY (v2.language_code = 'es-AR') DESC, v2.id DESC"
    . '        LIMIT 1'
    . '  ) v ON TRUE'
    . ' WHERE c.code = :code'
    . '   AND (i.permanent_code ILIKE :query'
    . "        OR COALESCE(v.preferred_term, '') ILIKE :query"
    . ' OR EXISTS (SELECT 1 FROM public.os_catalog_item_version pv'
    . ' WHERE pv.item_id = i.id AND pv.preferred_term ILIKE :query)'
    . ' OR EXISTS (SELECT 1 FROM public.os_catalog_identifier si'
    . ' WHERE si.item_id = i.id AND si.value ILIKE :query)'
    . ' OR EXISTS (SELECT 1 FROM public.os_catalog_item_version sv'
    . ' JOIN public.os_catalog_term st ON st.item_version_id = sv.id'
    . ' WHERE sv.item_id = i.id AND st.term ILIKE :query))'
    . ' ORDER BY (lower(i.permanent_code) = lower(:needle)) DESC,'
    . ' (EXISTS (SELECT 1 FROM public.os_catalog_identifier ei'
    . ' WHERE ei.item_id = i.id AND ei.value = :needle)) DESC,' . "\n"
    . '          i.permanent_code'
    . ' LIMIT 200';

try {
    $statement = $pdo->prepare($exact);
    $statement->execute([
        ':code' => $catalog,
        ':query' => '%' . $query . '%',
        ':needle' => $query,
    ]);
    $rows = $statement->fetchAll();
    echo "Consulta exacta del repositorio: " . count($rows) . " fila(s)\n";
} catch (PDOException $exception) {
    echo "Consulta exacta del repositorio: FALLÓ\n";
    echo 'SQLSTATE: ' . $exception->getCode() . "\n";
    echo 'Mensaje: ' . $exception->getMessage() . "\n";
}

$rows = [];

try {
    $rows = CatalogGovernanceRepository::items($catalog, $query);
    echo "CatalogGovernanceRepository::items(): " . count($rows) . " fila(s)\n";
    foreach (array_slice($rows, 0, 10) as $row) {
        echo '  - ' . $row['id'] . ' | ' . $row['permanent_code']
            . ' | ' . (string) ($row['preferred_term'] ?? '') . "\n";
    }
} catch (Throwable $exception) {
    echo "CatalogGovernanceRepository::items(): FALLÓ\n";
    echo 'Clase: ' . $exception::class . "\n";
    echo 'Mensaje: ' . $exception->getMessage() . "\n";
}

$firstId = isset($rows[0]['id']) ? (int) $rows[0]['id'] : 1;
echo "\nITEM_ID usado para las pruebas de detalle/foco: {$firstId}\n";

try {
    $detail = CatalogGovernanceRepository::item($catalog, $firstId);
    echo 'CatalogGovernanceRepository::item(): '
        . ($detail === null ? 'NULL' : 'OK ' . (string) ($detail['permanent_code'] ?? '')) . "\n";
} catch (Throwable $exception) {
    echo "CatalogGovernanceRepository::item(): FALLÓ\n";
    echo 'Clase: ' . $exception::class . "\n";
    echo 'Mensaje: ' . $exception->getMessage() . "\n";
}

try {
    $focus = (new RelationAdminRepository())->item($firstId);
    echo 'RelationAdminRepository::item(): '
        . ($focus === null ? 'NULL' : 'OK ' . (string) ($focus['permanent_code'] ?? '')) . "\n";
} catch (Throwable $exception) {
    echo "RelationAdminRepository::item(): FALLÓ\n";
    echo 'Clase: ' . $exception::class . "\n";
    echo 'Mensaje: ' . $exception->getMessage() . "\n";
}

try {
    $statement = $pdo->prepare(
        'SELECT count(*) FROM public.os_catalog_relation WHERE source_item_id = :id'
    );
    $statement->execute([':id' => $firstId]);
    echo 'Relaciones internas del índice ' . $firstId . ': '
        . $statement->fetchColumn() . " fila(s)\n";
} catch (PDOException $exception) {
    echo "Relaciones internas del índice {$firstId}: FALLÓ\n";
    echo 'SQLSTATE: ' . $exception->getCode() . "\n";
    echo 'Mensaje: ' . $exception->getMessage() . "\n";
}

$detailSections = [
    'versions' => static fn (): array => CatalogGovernanceRepository::versions($firstId),
    'relations' => static fn (): array => CatalogGovernanceRepository::relations($firstId),
    'releases' => static fn (): array => CatalogGovernanceRepository::releases($catalog),
    'languages' => static fn (): array => CatalogGovernanceRepository::languages($catalog),
];

foreach ($detailSections as $section => $read) {
    try {
        echo "CatalogGovernanceRepository::{$section}(): " . count($read()) . " fila(s)\n";
    } catch (Throwable $exception) {
        echo "CatalogGovernanceRepository::{$section}(): FALLÓ\n";
        echo 'Clase: ' . $exception::class . "\n";
        echo 'Mensaje: ' . $exception->getMessage() . "\n";
    }
}

echo "\n=== Criterios clínicos: dato guardado vs. lo que lee Code Browser (READ ONLY) ===\n";

try {
    $statement = $pdo->prepare(
        'SELECT v.id, v.release_id, v.language_code, v.review_status,'
        . " length(COALESCE(v.clinical_criteria, '')) AS criteria_len,"
        . " left(COALESCE(v.clinical_criteria, ''), 160) AS criteria_start"
        . ' FROM public.os_catalog_item_version v'
        . ' WHERE v.item_id = :id'
        . ' ORDER BY v.id DESC'
    );
    $statement->execute([':id' => $firstId]);
    $versions = $statement->fetchAll();

    if ($versions === []) {
        echo "Versiones del índice {$firstId}: 0 fila(s)\n";
    }

    foreach ($versions as $version) {
        echo 'Versión ' . $version['id']
            . ' | release ' . $version['release_id']
            . ' | idioma ' . $version['language_code']
            . ' | estado ' . $version['review_status']
            . ' | criteria_len ' . $version['criteria_len'] . "\n";
        if ((int) $version['criteria_len'] > 0) {
            echo '  inicio: ' . $version['criteria_start'] . "\n";
        }
    }
} catch (PDOException $exception) {
    echo "Versiones del índice {$firstId}: FALLÓ\n";
    echo 'SQLSTATE: ' . $exception->getCode() . "\n";
    echo 'Mensaje: ' . $exception->getMessage() . "\n";
}

try {
    $domain = in_array($catalog, CatalogRepository::OFTAR_CATALOGS, true)
        ? 'oftar'
        : 'odontologia';
    $resultKey = $domain . ':os_catalog:' . $catalog . ':' . $firstId;
    $sections = CatalogRepository::detailSections($resultKey, 'es-AR', $catalog);
    $clinical = is_array($sections['clinical'] ?? null) ? $sections['clinical'] : [];

    echo "CatalogRepository::detailSections({$resultKey}):\n";
    foreach (['clinical_criteria', 'definition', 'clinical_scope', 'short_definition', 'lay_terms'] as $field) {
        $entry = is_array($clinical[$field] ?? null) ? $clinical[$field] : null;
        $value = (string) ($entry['value'] ?? '');
        echo '  ' . $field . ': '
            . ($value === '' ? 'AUSENTE' : 'len ' . strlen($value) . ' | ' . mb_substr($value, 0, 160))
            . ' | estado ' . (string) ($entry['review_status'] ?? '-') . "\n";
    }
} catch (Throwable $exception) {
    echo "CatalogRepository::detailSections(): FALLÓ\n";
    echo 'Clase: ' . $exception::class . "\n";
    echo 'Mensaje: ' . $exception->getMessage() . "\n";
}
