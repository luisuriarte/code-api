<?php

declare(strict_types=1);

/**
 * Casos automatizados de la telemetría P1 de Browse.
 *
 * Se ejecutan con `php tests/browse_telemetry.php` o se integran en
 * `tests/run.php` mediante `run_browse_telemetry_cases($check)`.
 * No requieren PostgreSQL: usan SQLite en memoria y un gateway de catálogo
 * con fixtures para verificar los puntos reales de instrumentación.
 */

use OrigenSalud\Portal\Repositories\BrowseTelemetryRepository;
use OrigenSalud\Portal\Repositories\CatalogRepository;
use OrigenSalud\Portal\Repositories\PortalDatabase;
use OrigenSalud\Portal\Repositories\RepositoryException;
use OrigenSalud\Portal\Services\BrowseCatalogGateway;
use OrigenSalud\Portal\Services\BrowseService;
use OrigenSalud\Portal\Services\BrowseTelemetry;
use OrigenSalud\Portal\Services\BrowseTelemetryRecorder;
use OrigenSalud\Portal\Services\BrowseTelemetryRecorderInterface;

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        return $value === false || $value === null ? $default : $value;
    }
}

$root = dirname(__DIR__);
require_once $root . '/vendor/autoload.php';
require_once $root . '/portal/Config.php';
require_once $root . '/portal/Services/Validator.php';
require_once $root . '/portal/Services/Session.php';
require_once $root . '/portal/Services/RateLimiter.php';
require_once $root . '/portal/Repositories/RepositoryException.php';
require_once $root . '/portal/Repositories/PortalDatabase.php';
require_once $root . '/portal/Repositories/UvrPublicRepository.php';
require_once $root . '/portal/Repositories/CatalogRepository.php';
require_once $root . '/portal/Repositories/BrowseTelemetryDatabase.php';
require_once $root . '/portal/Repositories/BrowseTelemetryRepository.php';
require_once $root . '/portal/Services/BrowseTelemetryRecorderInterface.php';
require_once $root . '/portal/Services/BrowseTelemetry.php';
require_once $root . '/portal/Services/BrowseTelemetryRecorder.php';
require_once $root . '/portal/Services/BrowseCatalogGateway.php';
require_once $root . '/portal/Services/PortalBrowseCatalogGateway.php';
require_once $root . '/portal/Services/BrowseService.php';

/** Catálogo falso: permite probar la instrumentación sin tocar PostgreSQL. */
final class BrowseTelemetryFakeCatalog implements BrowseCatalogGateway
{
    public bool $available = true;

    public array $searchResult = ['items' => [], 'total' => 0, 'has_more' => false];

    public ?array $findResult = null;

    public array $sections = [];

    public bool $throwOnSearch = false;

    public function available(): bool
    {
        return $this->available;
    }

    public function search(
        string $query,
        array $domains,
        string $language,
        int $limit,
        int $offset,
        string $catalogs,
        array $filters
    ): array {
        if ($this->throwOnSearch) {
            throw new RepositoryException('repository_error');
        }

        return $this->searchResult;
    }

    public function find(string $id, string $language, string $catalogs): ?array
    {
        return $this->findResult;
    }

    public function detailSections(string $id, string $language, string $catalogs): array
    {
        return $this->sections;
    }
}

/** Recorder espía: captura el contexto antes de la normalización final. */
final class BrowseTelemetrySpyRecorder implements BrowseTelemetryRecorderInterface
{
    /** @var list<array{name: string, context: array<string, mixed>}> */
    public array $events = [];

    public function record(string $eventName, array $context): void
    {
        $this->events[] = ['name' => $eventName, 'context' => $context];
    }
}

function run_browse_telemetry_cases(callable $check): void
{
    global $root;

    $savedEnv = [];
    foreach ([
        'PORTAL_DB_DSN', 'PORTAL_DB_PASS', 'PORTAL_TELEMETRY_ENABLED',
        'PORTAL_TELEMETRY_DB_DSN', 'PORTAL_TELEMETRY_DB_USER',
        'PORTAL_TELEMETRY_DB_PASS', 'RATE_BROWSE', 'RATE_WINDOW',
    ] as $key) {
        $savedEnv[$key] = $_ENV[$key] ?? null;
    }
    $savedSession = $_SESSION ?? null;

    $_ENV['PORTAL_DB_DSN'] = '';
    $_ENV['PORTAL_DB_PASS'] = '';
    $_ENV['PORTAL_TELEMETRY_ENABLED'] = 'false';
    $_ENV['PORTAL_TELEMETRY_DB_DSN'] = '';
    $_ENV['PORTAL_TELEMETRY_DB_USER'] = '';
    $_ENV['PORTAL_TELEMETRY_DB_PASS'] = '';
    $_ENV['RATE_BROWSE'] = '120';
    $_ENV['RATE_WINDOW'] = '3600';
    $_SESSION = [];
    PortalDatabase::reset();
    BrowseTelemetry::reset();
    BrowseTelemetryRecorder::resetDiagnostics();

    $uuidPattern = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    // --- Eventos en los puntos correctos (gateway con fixtures) -------------
    $spy = new BrowseTelemetrySpyRecorder();
    BrowseTelemetry::setRecorder($spy);
    $catalog = new BrowseTelemetryFakeCatalog();
    BrowseService::setCatalogGateway($catalog);

    BrowseService::resetCaches();
    $catalog->searchResult = ['items' => [['id' => 'snomed:1']], 'total' => 7, 'has_more' => false];
    $withResults = BrowseService::search('fiebre', 'snomed', 'es', 1, 20, null, ['family' => 'x']);
    $check(
        $withResults['ok'] === true
            && $withResults['total'] === 7
            && count($spy->events) === 1
            && $spy->events[0]['name'] === BrowseTelemetryRecorder::SEARCH_EXECUTED
            && ($spy->events[0]['context']['result_status'] ?? '') === 'ok'
            && ($spy->events[0]['context']['result_count'] ?? 0) === 7
            && ($spy->events[0]['context']['has_q'] ?? null) === true
            && !array_key_exists('q', $spy->events[0]['context']),
        'P1-01: búsqueda con resultados emite search_executed y no incluye q.'
    );

    BrowseService::resetCaches();
    $catalog->searchResult = ['items' => [], 'total' => 0, 'has_more' => false];
    $withoutResults = BrowseService::search('fiebre2', '', 'es', 1, 20);
    $check(
        $withoutResults['ok'] === true
            && count($spy->events) === 2
            && $spy->events[1]['name'] === BrowseTelemetryRecorder::SEARCH_EXECUTED
            && ($spy->events[1]['context']['result_status'] ?? '') === 'no_results'
            && ($spy->events[1]['context']['result_count'] ?? -1) === 0,
        'P1-02: búsqueda sin resultados también es search_executed.'
    );

    BrowseService::resetCaches();
    $before = count($spy->events);
    $rejected = BrowseService::search('x', 'dominio_invalido', 'es', 1, 20);
    $check(
        $rejected['ok'] === false
            && $rejected['error'] === 'invalid_domain'
            && count($spy->events) === $before + 1
            && $spy->events[$before]['name'] === BrowseTelemetryRecorder::SEARCH_REJECTED
            && ($spy->events[$before]['context']['reason_code'] ?? '') === 'invalid_domain',
        'P1-03: dominio inválido emite search_rejected, nunca search_executed.'
    );

    BrowseService::resetCaches();
    $_SESSION['ratelimit.browse'] = array_fill(0, 120, time());
    $before = count($spy->events);
    $limited = BrowseService::search('ratelimit', '', 'es', 1, 20);
    $check(
        $limited['ok'] === false
            && $limited['error'] === 'error_query'
            && count($spy->events) === $before + 1
            && $spy->events[$before]['name'] === BrowseTelemetryRecorder::SEARCH_REJECTED
            && ($spy->events[$before]['context']['reason_code'] ?? '') === 'rate_limited',
        'P1-04: rate limit emite search_rejected con reason_code controlado.'
    );
    $_SESSION = [];

    BrowseService::resetCaches();
    $catalog->throwOnSearch = true;
    $before = count($spy->events);
    $failed = BrowseService::search('fallo', '', 'es', 1, 20);
    $catalog->throwOnSearch = false;
    $check(
        $failed['ok'] === false
            && $failed['error'] === 'error_query'
            && count($spy->events) === $before + 1
            && $spy->events[$before]['name'] === BrowseTelemetryRecorder::SEARCH_FAILED
            && ($spy->events[$before]['context']['error_code'] ?? '') === 'repository_error',
        'P1-05: fallo técnico emite search_failed sin mensaje crudo.'
    );

    BrowseService::resetCaches();
    $catalog->findResult = [
        'id' => 'snomed:4242',
        'code' => 'X1',
        'kind' => 'medical_procedure',
        'domain' => 'prestaciones',
        'catalog_code' => 'dentar-pr',
    ];
    $catalog->sections = [];
    $before = count($spy->events);
    $detail = BrowseService::detail('snomed:4242', 'es', null);
    $check(
        $detail['ok'] === true
            && count($spy->events) === $before + 1
            && $spy->events[$before]['name'] === BrowseTelemetryRecorder::ITEM_OPENED
            && ($spy->events[$before]['context']['item_key'] ?? '') === 'snomed:4242'
            && ($spy->events[$before]['context']['item_kind'] ?? '') === 'medical_procedure',
        'P1-06: ficha resuelta emite item_opened con clave y tipo normalizados.'
    );

    BrowseService::resetCaches();
    $catalog->findResult = null;
    $before = count($spy->events);
    $missing = BrowseService::detail('snomed:9999', 'es', null);
    $check(
        $missing['ok'] === false
            && $missing['error'] === 'no_results'
            && count($spy->events) === $before,
        'P1-07: ficha inexistente no emite item_opened.'
    );

    BrowseService::resetCaches();
    $catalog->findResult = [
        'id' => 'snomed:7777',
        'code' => 'D1',
        'kind' => 'diagnosis',
        'domain' => 'snomed',
        'catalog_code' => null,
    ];
    $before = count($spy->events);
    BrowseService::detail('snomed:7777', 'es', null);
    $check(
        count($spy->events) === $before + 1
            && ($spy->events[$before]['context']['item_kind'] ?? '') === 'diagnosis'
            && BrowseTelemetryRecorder::isProcedureKind('diagnosis') === false
            && BrowseTelemetryRecorder::isProcedureKind('medical_procedure') === true,
        'P1-08: un diagnóstico se registra como elemento, nunca como prestación.'
    );

    BrowseService::resetCaches();
    BrowseService::search('cache-hit', '', 'es', 1, 20);
    $before = count($spy->events);
    BrowseService::search('cache-hit', '', 'es', 1, 20);
    $check(
        count($spy->events) === $before + 1
            && ($spy->events[$before]['context']['cache_hit'] ?? null) === true,
        'P1-09: la caché cuenta como operación ejecutada y marca cache_hit.'
    );

    // --- Persistencia, privacidad e idempotencia (SQLite en memoria) -------
    $pdo = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("ATTACH DATABASE ':memory:' AS os_browse_telemetry");
    $pdo->exec('CREATE TABLE os_browse_telemetry.browse_event (
        event_id TEXT PRIMARY KEY,
        event_name TEXT NOT NULL,
        event_version INTEGER NOT NULL,
        occurred_at_utc TEXT NOT NULL,
        channel TEXT NOT NULL,
        request_id TEXT NOT NULL,
        operation_id TEXT NOT NULL,
        locale TEXT,
        outcome TEXT NOT NULL,
        has_q INTEGER NOT NULL,
        has_filters INTEGER NOT NULL,
        filter_keys TEXT NOT NULL,
        catalog_codes TEXT NOT NULL,
        domain_codes TEXT NOT NULL,
        result_count INTEGER,
        result_status TEXT,
        page INTEGER,
        page_limit INTEGER,
        cache_hit INTEGER NOT NULL,
        reason_code TEXT,
        error_code TEXT,
        item_key TEXT,
        item_kind TEXT,
        item_domain TEXT,
        catalog_code TEXT,
        UNIQUE (event_name, operation_id)
    )');

    $recorder = new BrowseTelemetryRecorder();
    $recorder->setRepository(new BrowseTelemetryRepository($pdo, 'os_browse_telemetry.browse_event', false));
    BrowseTelemetry::setRecorder($recorder);

    $operationId = BrowseTelemetry::operationId();
    $recorder->record(BrowseTelemetryRecorder::SEARCH_EXECUTED, [
        'request_id' => BrowseTelemetry::requestId(),
        'operation_id' => $operationId,
        'locale' => 'es-AR',
        'has_q' => true,
        'has_filters' => true,
        'filter_keys' => ['family', 'q'],
        'catalog_codes' => ['dentar-pr', 'catalogo-inventado'],
        'domain_codes' => ['snomed', 'dominio-inventado'],
        'result_count' => 3,
        'page' => 2,
        'limit' => 500,
        'q' => 'hipertension',
        'query_fingerprint' => 'hash-sensible',
        'ip' => '198.51.100.10',
        'user_agent' => 'Agente-Sensible',
        'cookies' => ['origen_portal' => 'secreto'],
        'filter_values' => ['family' => 'diagnostico-clinico'],
        'campo_no_permitido' => 'rechazado',
    ]);

    $rows = $pdo->query('SELECT * FROM os_browse_telemetry.browse_event')->fetchAll();
    $row = $rows[0] ?? [];
    $serialized = json_encode($rows, JSON_UNESCAPED_UNICODE);
    $check(
        count($rows) === 1
            && preg_match($uuidPattern, (string) ($row['event_id'] ?? '')) === 1
            && preg_match($uuidPattern, (string) ($row['request_id'] ?? '')) === 1
            && preg_match($uuidPattern, (string) ($row['operation_id'] ?? '')) === 1
            && ($row['event_version'] ?? null) == 1
            && ($row['channel'] ?? '') === 'browse',
        'P1-10: se persisten UUIDv4 generados en backend y esquema/channel controlados.'
    );
    $check(
        !str_contains($serialized, 'hipertension')
            && !str_contains($serialized, 'hash-sensible')
            && !str_contains($serialized, '198.51.100.10')
            && !str_contains($serialized, 'Agente-Sensible')
            && !str_contains($serialized, 'secreto')
            && !str_contains($serialized, 'diagnostico-clinico')
            && !str_contains($serialized, 'rechazado')
            && ($row['filter_keys'] ?? '') === '["family"]'
            && ($row['catalog_codes'] ?? '') === '["dentar-pr"]'
            && ($row['domain_codes'] ?? '') === '["snomed"]'
            && ($row['page_limit'] ?? null) == 100,
        'P1-11: allowlist descarta q, hashes, IP, User-Agent, cookies y valores libres.'
    );

    $recorder->record(BrowseTelemetryRecorder::SEARCH_EXECUTED, [
        'request_id' => BrowseTelemetry::requestId(),
        'operation_id' => $operationId,
        'result_count' => 99,
    ]);
    $check(
        (int) $pdo->query('SELECT count(*) FROM os_browse_telemetry.browse_event')->fetchColumn() === 1,
        'P1-12: el mismo event_name + operation_id no genera duplicado.'
    );

    $recorder->record(BrowseTelemetryRecorder::SEARCH_EXECUTED, [
        'request_id' => BrowseTelemetry::requestId(),
        'operation_id' => BrowseTelemetry::operationId(),
        'result_count' => 0,
    ]);
    $check(
        (int) $pdo->query('SELECT count(*) FROM os_browse_telemetry.browse_event')->fetchColumn() === 2,
        'P1-13: una nueva solicitud legítima genera un evento nuevo.'
    );

    $recorder->record(BrowseTelemetryRecorder::ITEM_OPENED, [
        'operation_id' => BrowseTelemetry::operationId(),
        'item_key' => 'snomed:12345',
        'item_kind' => 'medical_procedure',
        'item_domain' => 'prestaciones',
        'catalog_code' => 'dentar-pr',
    ]);
    $itemRows = $pdo->query(
        "SELECT * FROM os_browse_telemetry.browse_event WHERE event_name = 'browse.item_opened'"
    )->fetchAll();
    $check(
        count($itemRows) === 1
            && ($itemRows[0]['item_kind'] ?? '') === 'medical_procedure'
            && ($itemRows[0]['catalog_code'] ?? '') === 'dentar-pr',
        'P1-14: una apertura posterior no queda bloqueada por ventanas temporales.'
    );

    $recorder->record(BrowseTelemetryRecorder::ITEM_OPENED, [
        'operation_id' => BrowseTelemetry::operationId(),
        'item_key' => 'valor libre con espacios y carbs clinic@',
        'item_kind' => 'campo-inventado',
    ]);
    $check(
        (int) $pdo->query(
            "SELECT count(*) FROM os_browse_telemetry.browse_event WHERE event_name = 'browse.item_opened'"
        )->fetchColumn() === 1,
        'P1-15: una clave inválida o tipo no normalizado impide registrar item_opened.'
    );

    // --- Fail-open ---------------------------------------------------------
    $_ENV['PORTAL_TELEMETRY_ENABLED'] = 'false';
    BrowseTelemetry::setRecorder(null);
    $threw = false;
    try {
        BrowseTelemetry::recorder()->record(BrowseTelemetryRecorder::SEARCH_EXECUTED, [
            'operation_id' => BrowseTelemetry::operationId(),
        ]);
    } catch (Throwable) {
        $threw = true;
    }
    $check(!$threw, 'P1-16: telemetría deshabilitada no lanza excepciones.');

    $_ENV['PORTAL_TELEMETRY_ENABLED'] = 'true';
    $_ENV['PORTAL_TELEMETRY_DB_DSN'] = 'pgsql:host=127.0.0.1;port=1;dbname=sin_driver';
    $_ENV['PORTAL_TELEMETRY_DB_USER'] = 'rol_inexistente';
    $_ENV['PORTAL_TELEMETRY_DB_PASS'] = 'no-real';
    \OrigenSalud\Portal\Repositories\BrowseTelemetryDatabase::reset();
    BrowseTelemetry::setRecorder(null);
    BrowseTelemetry::reset();
    $threw = false;
    try {
        BrowseTelemetry::recorder()->record(BrowseTelemetryRecorder::SEARCH_EXECUTED, [
            'operation_id' => BrowseTelemetry::operationId(),
        ]);
    } catch (Throwable) {
        $threw = true;
    }
    $check(!$threw, 'P1-17: base no disponible no lanza excepciones hacia Browse.');

    BrowseService::resetCaches();
    $brokenPdo = new PDO('sqlite::memory:');
    $brokenRecorder = new BrowseTelemetryRecorder();
    $brokenRecorder->setRepository(new BrowseTelemetryRepository($brokenPdo, 'tabla_inexistente', false));
    BrowseTelemetry::setRecorder($brokenRecorder);
    $catalog->searchResult = ['items' => [], 'total' => 2, 'has_more' => false];
    $threw = false;
    try {
        $stillWorks = BrowseService::search('fail-open', '', 'es', 1, 20);
    } catch (Throwable) {
        $threw = true;
        $stillWorks = ['ok' => false];
    }
    $check(
        !$threw && ($stillWorks['ok'] ?? false) === true && ($stillWorks['total'] ?? 0) === 2,
        'P1-18: error de inserción no altera el resultado de Browse.'
    );

    BrowseService::resetCaches();
    $catalog->throwOnSearch = true;
    $threw = false;
    try {
        BrowseService::search('fail-open-error', '', 'es', 1, 20);
    } catch (Throwable) {
        $threw = true;
    }
    $catalog->throwOnSearch = false;
    $check(!$threw, 'P1-19: excepción del repositorio de telemetría no cambia la respuesta de error de Browse.');

    // --- UUID CSPRNG y fail-open por fallo de generación -------------------
    BrowseService::resetCaches();
    BrowseTelemetry::reset();
    BrowseTelemetryRecorder::resetDiagnostics();
    $uuid = BrowseTelemetry::uuid4();
    $check(
        preg_match($uuidPattern, $uuid) === 1,
        'P1-23: uuid4() genera un UUIDv4 válido con CSPRNG por defecto.'
    );

    $telemetrySource = (string) file_get_contents($root . '/portal/Services/BrowseTelemetry.php');
    $check(
        str_contains($telemetrySource, 'random_bytes(16)')
            && !str_contains($telemetrySource, 'mt_rand(')
            && !str_contains($telemetrySource, 'rand(')
            && !str_contains($telemetrySource, 'uniqid(')
            && !str_contains($telemetrySource, 'microtime('),
        'P1-24: BrowseTelemetry usa random_bytes() y no contiene generadores no criptográficos.'
    );

    $csprngSpy = new BrowseTelemetrySpyRecorder();
    BrowseTelemetry::setRecorder($csprngSpy);
    BrowseTelemetry::setRandomBytesGenerator(static function (int $length): string {
        throw new \RuntimeException('csprng_unavailable');
    });

    $threw = false;
    $uuidOnFailure = null;
    try {
        $uuidOnFailure = BrowseTelemetry::uuid4();
    } catch (Throwable) {
        $threw = true;
    }
    $check(
        $threw && $uuidOnFailure === null,
        'P1-25: si el CSPRNG falla, uuid4() no devuelve UUID alternativo ni fallback.'
    );

    BrowseService::setCatalogGateway($catalog);
    $catalog->throwOnSearch = false;
    $catalog->searchResult = ['items' => [['id' => 'snomed:1']], 'total' => 3, 'has_more' => false];
    $before = count($csprngSpy->events);
    $threw = false;
    $searchOnCsprngFailure = null;
    try {
        $searchOnCsprngFailure = BrowseService::search('csprng', '', 'es', 1, 20);
    } catch (Throwable) {
        $threw = true;
    }
    $check(
        !$threw
            && is_array($searchOnCsprngFailure)
            && ($searchOnCsprngFailure['ok'] ?? null) === true
            && ($searchOnCsprngFailure['total'] ?? -1) === 3
            && count($csprngSpy->events) === $before,
        'P1-26: fallo de CSPRNG en search() no interrumpe Browse y no emite eventos.'
    );

    BrowseService::resetCaches();
    $catalog->throwOnSearch = true;
    $before = count($csprngSpy->events);
    $threw = false;
    $searchFailedOnCsprngFailure = null;
    try {
        $searchFailedOnCsprngFailure = BrowseService::search('csprng-fail', '', 'es', 1, 20);
    } catch (Throwable) {
        $threw = true;
    }
    $catalog->throwOnSearch = false;
    $check(
        !$threw
            && is_array($searchFailedOnCsprngFailure)
            && ($searchFailedOnCsprngFailure['ok'] ?? null) === false
            && ($searchFailedOnCsprngFailure['error'] ?? '') === 'error_query'
            && count($csprngSpy->events) === $before,
        'P1-27: fallo de CSPRNG no interrumpe la respuesta de error de search().'
    );

    BrowseService::resetCaches();
    $catalog->findResult = [
        'id' => 'snomed:4242',
        'code' => 'X1',
        'kind' => 'medical_procedure',
        'domain' => 'prestaciones',
        'catalog_code' => 'dentar-pr',
    ];
    $catalog->sections = [];
    $before = count($csprngSpy->events);
    $threw = false;
    $detailOnCsprngFailure = null;
    try {
        $detailOnCsprngFailure = BrowseService::detail('snomed:4242', 'es', null);
    } catch (Throwable) {
        $threw = true;
    }
    $check(
        !$threw
            && is_array($detailOnCsprngFailure)
            && ($detailOnCsprngFailure['ok'] ?? null) === true
            && (($detailOnCsprngFailure['item']['id'] ?? '') === 'snomed:4242')
            && count($csprngSpy->events) === $before,
        'P1-28: fallo de CSPRNG en detail() no interrumpe Browse y no emite eventos.'
    );

    // Restaurar CSPRNG normal: una operación posterior puede volver a emitir.
    BrowseTelemetry::reset();
    $restoredRecorder = new BrowseTelemetryRecorder();
    $restoredPdo = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $restoredPdo->exec("ATTACH DATABASE ':memory:' AS os_browse_telemetry");
    $restoredPdo->exec('CREATE TABLE os_browse_telemetry.browse_event (
        event_id TEXT PRIMARY KEY,
        event_name TEXT NOT NULL,
        event_version INTEGER NOT NULL,
        occurred_at_utc TEXT NOT NULL,
        channel TEXT NOT NULL,
        request_id TEXT NOT NULL,
        operation_id TEXT NOT NULL,
        locale TEXT,
        outcome TEXT NOT NULL,
        has_q INTEGER NOT NULL,
        has_filters INTEGER NOT NULL,
        filter_keys TEXT NOT NULL,
        catalog_codes TEXT NOT NULL,
        domain_codes TEXT NOT NULL,
        result_count INTEGER,
        result_status TEXT,
        page INTEGER,
        page_limit INTEGER,
        cache_hit INTEGER NOT NULL,
        reason_code TEXT,
        error_code TEXT,
        item_key TEXT,
        item_kind TEXT,
        item_domain TEXT,
        catalog_code TEXT,
        UNIQUE (event_name, operation_id)
    )');
    $restoredRecorder->setRepository(new BrowseTelemetryRepository($restoredPdo, 'os_browse_telemetry.browse_event', false));
    BrowseTelemetry::setRecorder($restoredRecorder);
    BrowseService::resetCaches();
    $catalog->searchResult = ['items' => [['id' => 'snomed:1']], 'total' => 1, 'has_more' => false];
    $restoredSearch = BrowseService::search('restored', '', 'es', 1, 20);
    $restoredRows = $restoredPdo->query('SELECT * FROM os_browse_telemetry.browse_event')->fetchAll();
    $check(
        ($restoredSearch['ok'] ?? false) === true
            && count($restoredRows) === 1
            && preg_match($uuidPattern, (string) ($restoredRows[0]['event_id'] ?? '')) === 1
            && preg_match($uuidPattern, (string) ($restoredRows[0]['request_id'] ?? '')) === 1
            && preg_match($uuidPattern, (string) ($restoredRows[0]['operation_id'] ?? '')) === 1,
        'P1-29: tras restaurar el CSPRNG, Browse vuelve a emitir eventos con UUIDv4 válidos.'
    );

    // --- Superficie y migraciones ------------------------------------------
    $phpFiles = [
        'portal/Config.php',
        'portal/Repositories/BrowseTelemetryDatabase.php',
        'portal/Repositories/BrowseTelemetryRepository.php',
        'portal/Services/BrowseTelemetry.php',
        'portal/Services/BrowseTelemetryRecorder.php',
        'portal/Services/BrowseTelemetryRecorderInterface.php',
        'portal/Services/BrowseCatalogGateway.php',
        'portal/Services/PortalBrowseCatalogGateway.php',
        'portal/Services/BrowseService.php',
    ];
    $sources = '';
    foreach ($phpFiles as $file) {
        $sources .= (string) file_get_contents($root . '/' . $file);
    }
    $check(
        !str_contains($sources, 'setcookie')
            && !str_contains($sources, 'session_start')
            && !str_contains($sources, 'Set-Cookie')
            && !str_contains($sources, 'origen_browse_sid')
            && !str_contains($sources, 'browse_session_id')
            && !str_contains($sources, 'session_key')
            && !str_contains($sources, 'query_fingerprint')
            && !str_contains($sources, "['REMOTE_ADDR']")
            && !str_contains($sources, 'HTTP_USER_AGENT'),
        'P1-20: no hay cookies, sesión persistente, fingerprinting ni IP/User-Agent.'
    );
    $controllerSource = (string) file_get_contents($root . '/portal/Controllers/BrowseController.php');
    $check(
        !str_contains($controllerSource, 'BrowseTelemetry')
            && str_contains($controllerSource, 'BrowseService::search(')
            && str_contains($controllerSource, 'BrowseService::detail('),
        'P1-21: BrowseController conserva su comportamiento HTTP y no persiste telemetría.'
    );

    $migration = (string) file_get_contents(
        $root . '/sql/11_browse_telemetry/V14.001__browse_telemetry.up.sql'
    );
    $verify = (string) file_get_contents(
        $root . '/sql/11_browse_telemetry/V14.001__browse_telemetry.verify.sql'
    );
    $check(
        !str_contains($migration, 'DROP TABLE')
            && !str_contains($migration, 'TRUNCATE')
            && !str_contains($migration, 'DELETE FROM')
            && str_contains($migration, 'UNIQUE (event_name, operation_id)')
            && str_contains($migration, 'os_browse_telemetry.browse_event')
            && !preg_match('/\bq\s+(TEXT|VARCHAR)/i', $migration)
            && !str_contains($migration, 'user_agent')
            && str_starts_with(trim($verify), '--')
            && str_contains($verify, 'BEGIN READ ONLY;')
            && str_contains($verify, 'ROLLBACK;'),
        'P1-22: migración aditiva, con unicidad y verificación solo lectura.'
    );
    $check(
        str_contains($migration, 'GRANT USAGE ON SCHEMA os_browse_telemetry TO <ROL_TELEMETRIA>;')
            && str_contains($migration, 'GRANT INSERT ON TABLE os_browse_telemetry.browse_event TO <ROL_TELEMETRIA>;')
            && str_contains($migration, 'GRANT SELECT (event_name, operation_id) ON TABLE os_browse_telemetry.browse_event TO <ROL_TELEMETRIA>;')
            && str_contains($migration, 'GRANT USAGE ON SCHEMA os_browse_telemetry TO <ROL_LECTURA_TELEMETRIA>;')
            && str_contains($migration, 'GRANT SELECT ON TABLE os_browse_telemetry.browse_event TO <ROL_LECTURA_TELEMETRIA>;')
            && !str_contains($migration, 'GRANT SELECT ON TABLE os_browse_telemetry.browse_event TO <ROL_TELEMETRIA>;')
            && !str_contains($migration, 'GRANT ALL')
            && !str_contains($migration, 'GRANT UPDATE')
            && !str_contains($migration, 'GRANT DELETE')
            && !str_contains($migration, 'GRANT TRUNCATE'),
        'P1-30: plantilla SQL de grants mínima, con SELECT limitado a (event_name, operation_id) para el writer.'
    );

    // Restaurar estado global para no afectar al resto de la suite.
    BrowseService::setCatalogGateway(null);
    BrowseService::resetCaches();
    BrowseTelemetry::setRecorder(null);
    BrowseTelemetry::reset();
    BrowseTelemetryRecorder::resetDiagnostics();
    \OrigenSalud\Portal\Repositories\BrowseTelemetryDatabase::reset();
    PortalDatabase::reset();
    foreach ($savedEnv as $key => $value) {
        if ($value === null) {
            unset($_ENV[$key]);
        } else {
            $_ENV[$key] = $value;
        }
    }
    if ($savedSession === null) {
        unset($_SESSION);
    } else {
        $_SESSION = $savedSession;
    }
}
