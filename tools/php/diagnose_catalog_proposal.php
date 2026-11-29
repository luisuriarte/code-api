<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/portal/bootstrap.php';

use OrigenSalud\Portal\Admin\CatalogGovernanceService;
use OrigenSalud\Portal\Config;
use OrigenSalud\Portal\Repositories\AdminDatabase;
use OrigenSalud\Portal\Repositories\CatalogGovernanceRepository;

/**
 * Diagnóstico de la escritura de propuestas gobernadas con ROLLBACK.
 *
 * Reproduce, con la conexión administrativa real, los INSERT que hace
 * CatalogGovernanceService::propose(): la solicitud, la auditoría de la app y
 * la auditoría del trigger de base. Usa IDs negativos explícitos para no
 * avanzar secuencias y termina siempre con ROLLBACK: no deja filas ni datos
 * de prueba en producción.
 *
 * Uso:
 *   php tools/php/diagnose_catalog_proposal.php
 *
 * No modifica datos persistentes.
 */

$config = Config::adminDatabase();
$dsn = $config['dsn'];
$user = $config['user'];
$pass = $config['pass'];
$timeout = max(1, $config['timeout']);

echo 'DSN: ' . preg_replace('/;password=[^;]*/i', ';password=***', $dsn) . "\n";
echo "USUARIO configurado: {$user}\n";
echo "TIMEOUT: {$timeout}s\n\n";

if ($dsn === '' || $user === '') {
    fwrite(STDERR, "PORTAL_ADMIN_DB_DSN o PORTAL_ADMIN_DB_USER vacíos.\n");
    exit(1);
}

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => false,
    ]);
    $pdo->exec("SET statement_timeout = '" . ($timeout * 1000) . "ms'");
    echo 'Conexión AdminDatabase: OK · current_user='
        . $pdo->query('SELECT current_user')->fetchColumn() . "\n\n";
} catch (PDOException $exception) {
    fwrite(STDERR, "Conexión AdminDatabase: FALLÓ\n");
    fwrite(STDERR, 'SQLSTATE: ' . $exception->getCode() . "\n");
    fwrite(STDERR, 'Mensaje: ' . $exception->getMessage() . "\n");
    exit(1);
}

echo "=== Privilegios ===\n";
$privileges = [
    ['tabla', 'public.os_governance_request', 'SELECT', 'has_table_privilege'],
    ['tabla', 'public.os_governance_request', 'INSERT', 'has_table_privilege'],
    ['secuencia', 'public.os_governance_request_id_seq', 'USAGE', 'has_sequence_privilege'],
    ['tabla', 'os_admin.audit_log', 'INSERT', 'has_table_privilege'],
    ['secuencia', 'os_admin.audit_log_id_seq', 'USAGE', 'has_sequence_privilege'],
    ['tabla', 'public.os_audit_log', 'INSERT', 'has_table_privilege'],
    ['secuencia', 'public.os_audit_log_id_seq', 'USAGE', 'has_sequence_privilege'],
];

foreach ($privileges as [$kind, $object, $right, $function]) {
    try {
        $statement = $pdo->prepare("SELECT {$function}(current_user, :object, :right)");
        $statement->execute([':object' => $object, ':right' => $right]);
        echo "{$kind} {$object} · {$right}: "
            . ($statement->fetchColumn() ? 't' : 'f') . "\n";
    } catch (PDOException $exception) {
        echo "{$kind} {$object} · {$right}: ERROR " . $exception->getMessage() . "\n";
    }
}

echo "\n=== Propuestas recientes (READ ONLY) ===\n";
try {
    $rows = $pdo->query(
        'SELECT id, subject_id, review_status, left(proposed_change, 240) AS change, created_at'
        . ' FROM public.os_governance_request'
        . ' ORDER BY id DESC LIMIT 10'
    )->fetchAll();

    if ($rows === []) {
        echo "Sin filas.\n";
    }

    foreach ($rows as $row) {
        echo 'id=' . $row['id']
            . ' | subject=' . $row['subject_id']
            . ' | estado=' . $row['review_status']
            . ' | ' . $row['created_at'] . "\n"
            . '  change: ' . $row['change'] . "\n";
    }
} catch (PDOException $exception) {
    echo "FALLÓ: SQLSTATE " . $exception->getCode() . ' · ' . $exception->getMessage() . "\n";
}

echo "\n=== Auditoría de la app reciente (READ ONLY) ===\n";
try {
    $rows = $pdo->query(
        'SELECT id, action, entity_id, catalog_code, request_id, occurred_at'
        . ' FROM os_admin.audit_log'
        . ' ORDER BY id DESC LIMIT 10'
    )->fetchAll();

    if ($rows === []) {
        echo "Sin filas.\n";
    }

    foreach ($rows as $row) {
        echo 'id=' . $row['id']
            . ' | ' . $row['action']
            . ' | entity=' . ($row['entity_id'] ?? '-')
            . ' | catalog=' . ($row['catalog_code'] ?? '-')
            . ' | request=' . ($row['request_id'] ?? '-')
            . ' | ' . $row['occurred_at'] . "\n";
    }
} catch (PDOException $exception) {
    echo "FALLÓ: SQLSTATE " . $exception->getCode() . ' · ' . $exception->getMessage() . "\n";
}

$actorIdRow = null;
try {
    $actorIdRow = $pdo->query('SELECT id, email FROM os_admin.app_user ORDER BY id LIMIT 1')->fetch();
} catch (PDOException) {
    // El FK se prueba con NULL si no hay usuarios legibles.
}
$actorId = is_array($actorIdRow) ? (int) $actorIdRow['id'] : null;
$actorEmail = is_array($actorIdRow) ? (string) $actorIdRow['email'] : 'diagnostico@invalid';

echo "\nActor usado en el ensayo: id=" . ($actorId ?? 'NULL') . " email={$actorEmail}\n";
echo "=== Ensayos con ROLLBACK (IDs negativos, sin avanzar secuencias) ===\n";

$steps = [
    'governance_request' => static function (PDO $pdo, ?int $actorId, string $actorEmail): string {
        $statement = $pdo->prepare(
            'INSERT INTO public.os_governance_request
                (id, request_type, subject_type, subject_id, proposed_change,
                 source_reference, requested_by, requested_by_user_id, review_status)
             VALUES
                (:id, :type, :subject, :subject_id, :change, :source,
                 :actor, :actor_id, :status)
             RETURNING id'
        );
        $statement->execute([
            ':id' => -900000001,
            ':type' => 'catalog_change',
            ':subject' => 'catalog_change',
            ':subject_id' => 'DIAG-ROLLBACK',
            ':change' => '{"catalog_code":"dentar-pr","operation":"update","item_id":1}',
            ':source' => 'DIAGNOSTICO ROLLBACK',
            ':actor' => $actorEmail,
            ':actor_id' => $actorId,
            ':status' => 'draft',
        ]);

        return 'id=' . $statement->fetchColumn();
    },
    'audit_app' => static function (PDO $pdo, ?int $actorId, string $actorEmail): string {
        $statement = $pdo->prepare(
            'INSERT INTO os_admin.audit_log
                (id, actor_user_id, actor_email, action, entity_type, entity_id,
                 catalog_code, before_state, after_state, reason,
                 ip_hash, user_agent_hash, request_id)
             VALUES
                (:id, :actor_id, :actor, :action, :entity_type, :entity_id,
                 :catalog, :before, :after, :reason, :ip, :agent, :request)
             RETURNING id'
        );
        $statement->execute([
            ':id' => -900000002,
            ':actor_id' => $actorId,
            ':actor' => $actorEmail,
            ':action' => 'catalog_change_proposed',
            ':entity_type' => 'catalog_change',
            ':entity_id' => 'DIAG-ROLLBACK',
            ':catalog' => 'dentar-pr',
            ':before' => '{}',
            ':after' => '{"operation":"update"}',
            ':reason' => null,
            ':ip' => str_repeat('0', 64),
            ':agent' => str_repeat('0', 64),
            ':request' => '-900000001',
        ]);

        return 'id=' . $statement->fetchColumn();
    },
    'audit_trigger_target' => static function (PDO $pdo, ?int $actorId, string $actorEmail): string {
        $statement = $pdo->prepare(
            'INSERT INTO public.os_audit_log
                (id, entity_type, entity_id, action, actor, actor_user_id,
                 request_id, before_state, after_state)
             VALUES
                (:id, :entity_type, :entity_id, :action, :actor, :actor_id,
                 :request, :before, :after)
             RETURNING id'
        );
        $statement->execute([
            ':id' => -900000003,
            ':entity_type' => 'os_governance_request',
            ':entity_id' => 'DIAG-ROLLBACK',
            ':action' => 'insert',
            ':actor' => $actorEmail,
            ':actor_id' => $actorId,
            ':request' => null,
            ':before' => null,
            ':after' => '{}',
        ]);

        return 'id=' . $statement->fetchColumn();
    },
];

$pdo->exec('BEGIN');

foreach ($steps as $name => $step) {
    $savepoint = 'sp_' . $name;
    $pdo->exec('SAVEPOINT ' . $savepoint);

    try {
        $detail = $step($pdo, $actorId, $actorEmail);
        echo "{$name}: OK {$detail}\n";
        $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
    } catch (PDOException $exception) {
        echo "{$name}: FALLÓ\n";
        echo '  SQLSTATE: ' . $exception->getCode() . "\n";
        echo '  Mensaje: ' . $exception->getMessage() . "\n";
        $pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
        $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
    }
}

$pdo->exec('ROLLBACK');
echo "\nROLLBACK ejecutado. No quedaron filas de diagnóstico.\n";

echo "\n=== Servicio completo propose() con ROLLBACK ===\n";
echo "Entrada mínima: dentar-pr / item 1 / clinical_category_code=CLIN-PROC\n";

$input = [
    'code' => 'dentar-pr',
    'operation' => 'update',
    'item_id' => 1,
    'source_reference' => 'DIAGNOSTICO ROLLBACK',
    'clinical_category_code' => 'CLIN-PROC',
];
$actor = [
    'user' => [
        'id' => $actorId ?? 0,
        'email' => $actorEmail,
    ],
    'permissions' => ['*'],
    'grants' => [],
];

$admin = null;

try {
    $admin = AdminDatabase::connection();
    $admin->beginTransaction();
    $proposalId = (new CatalogGovernanceService())->propose($input, $actor);
    echo "CatalogGovernanceService::propose(): OK id={$proposalId}\n";
} catch (Throwable $exception) {
    echo "CatalogGovernanceService::propose(): FALLÓ\n";
    echo '  Clase: ' . $exception::class . "\n";
    echo '  Mensaje: ' . $exception->getMessage() . "\n";
    echo '  Código: ' . $exception->getCode() . "\n";
} finally {
    if ($admin !== null && $admin->inTransaction()) {
        $admin->rollBack();
        echo "ROLLBACK del servicio ejecutado.\n";
    }
}

echo "\n=== Usuarios y actor de las sesiones web (READ ONLY) ===\n";
try {
    foreach ($pdo->query('SELECT id, email FROM os_admin.app_user ORDER BY id LIMIT 10')->fetchAll() as $row) {
        echo 'app_user id=' . $row['id'] . ' email=' . $row['email'] . "\n";
    }

    foreach ($pdo->query(
        'SELECT id, action, actor_user_id, actor_email FROM os_admin.audit_log'
        . ' ORDER BY id DESC LIMIT 5'
    )->fetchAll() as $row) {
        echo 'audit id=' . $row['id'] . ' | ' . $row['action']
            . ' | actor_user_id=' . ($row['actor_user_id'] ?? 'NULL')
            . ' | actor_email=' . ($row['actor_email'] ?? 'NULL') . "\n";
    }
} catch (PDOException $exception) {
    echo 'FALLÓ: SQLSTATE ' . $exception->getCode() . ' · ' . $exception->getMessage() . "\n";
}

echo "\n=== Payload completo del formulario de edición con ROLLBACK ===\n";
$item = CatalogGovernanceRepository::item('dentar-pr', 1) ?? [];
$versions = CatalogGovernanceRepository::versions(1);
$releases = CatalogGovernanceRepository::releases('dentar-pr');
$relations = CatalogGovernanceRepository::relations(1);
$languages = CatalogGovernanceRepository::languages('dentar-pr');
$version = $versions[0] ?? [];
$releaseId = (int) ($version['release_id'] ?? 0);

if ($releaseId === 0) {
    foreach ($releases as $release) {
        if ((string) ($release['version_tag'] ?? '') === (string) ($version['version_tag'] ?? '')) {
            $releaseId = (int) ($release['id'] ?? 0);
            break;
        }
    }
}

$release = null;

foreach ($releases as $candidate) {
    if ((int) ($candidate['id'] ?? 0) === $releaseId) {
        $release = $candidate;
        break;
    }
}

$relation = $relations[0] ?? [];
$languageRow = $languages[0] ?? [];

$fullInput = [
    'code' => 'dentar-pr',
    'operation' => 'update',
    'item_id' => '1',
    'permanent_code' => (string) ($item['permanent_code'] ?? ''),
    'status' => (string) ($item['status'] ?? ''),
    'clinical_category_code' => 'CLIN-PROC',
    'release_id' => $releaseId > 0 ? (string) $releaseId : '',
    'version_tag' => (string) ($version['version_tag'] ?? ''),
    'valid_from' => substr((string) ($release['valid_from'] ?? ''), 0, 10),
    'valid_to' => substr((string) ($release['valid_to'] ?? ''), 0, 10),
    'release_status' => (string) ($release['status'] ?? ''),
    'preferred_term' => (string) ($version['preferred_term'] ?? ''),
    'definition' => (string) ($version['definition'] ?? ''),
    'clinical_criteria' => (string) ($version['clinical_criteria'] ?? ''),
    'language_code' => (string) ($version['language_code'] ?? 'es-AR'),
    'source_reference' => 'DIAGNOSTICO ROLLBACK',
    'relations' => [[
        'target_item_id' => (string) ($relation['target_item_id'] ?? ''),
        'relation_type' => (string) ($relation['relation_type'] ?? ''),
        'source_field' => (string) ($relation['source_field'] ?? ''),
        'source_value' => (string) ($relation['source_value'] ?? ''),
        'context_text' => (string) ($relation['context_text'] ?? ''),
        'provenance' => (string) ($relation['provenance'] ?? ''),
    ]],
    'languages' => [[
        'enabled' => '1',
        'language_code' => (string) ($languageRow['language_code'] ?? 'es-AR'),
        'coverage_status' => (string) ($languageRow['coverage_status'] ?? 'partial'),
    ]],
];

echo 'release_id=' . $fullInput['release_id']
    . ' | preferred_term=' . mb_substr($fullInput['preferred_term'], 0, 60)
    . ' | criteria_len=' . strlen($fullInput['clinical_criteria']) . "\n";
echo 'relations=' . count($fullInput['relations'])
    . ' | languages=' . count($fullInput['languages']) . "\n";

$admin = null;

try {
    $admin = AdminDatabase::connection();
    $admin->beginTransaction();
    $proposalId = (new CatalogGovernanceService())->propose($fullInput, $actor);
    echo "propose(payload completo): OK id={$proposalId}\n";
} catch (Throwable $exception) {
    echo "propose(payload completo): FALLÓ\n";
    echo '  Clase: ' . $exception::class . "\n";
    echo '  Mensaje: ' . $exception->getMessage() . "\n";
    echo '  Código: ' . $exception->getCode() . "\n";
} finally {
    if ($admin !== null && $admin->inTransaction()) {
        $admin->rollBack();
        echo "ROLLBACK del payload completo ejecutado.\n";
    }
}
