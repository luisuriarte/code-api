<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Services;

use OrigenSalud\Portal\Repositories\BrowseTelemetryDatabase;
use OrigenSalud\Portal\Repositories\BrowseTelemetryRepository;
use OrigenSalud\Portal\Repositories\CatalogRepository;
use Throwable;

/**
 * Construye eventos P1 mediante allowlist y los persiste de forma best-effort.
 *
 * Reglas aplicadas aquí:
 *  - solo cuatro nombres de evento y columnas permitidas;
 *  - ningún texto libre: `q`, valores de filtro, IP, User-Agent, cookies,
 *    tokens ni mensajes de excepción pueden entrar en el evento;
 *  - identificadores generados en backend;
 *  - fallos de configuración, conexión o escritura se degradan sin lanzar
 *    excepciones hacia BrowseService y sin reintentos.
 */
final class BrowseTelemetryRecorder implements BrowseTelemetryRecorderInterface
{
    public const SEARCH_EXECUTED = 'browse.search_executed';
    public const SEARCH_REJECTED = 'browse.search_rejected';
    public const SEARCH_FAILED = 'browse.search_failed';
    public const ITEM_OPENED = 'browse.item_opened';

    public const SCHEMA_VERSION = 1;

    private const FILTER_KEYS = ['family', 'type', 'category', 'status', 'version', 'validity'];

    /**
     * `kind` observado en CatalogRepository. `procedure` y `os_catalog_item`
     * se persisten como clasificación estructurada, pero no se cuentan como
     * prestación hasta la aprobación pendiente.
     */
    private const KNOWN_KINDS = [
        'medical_procedure', 'dental_procedure', 'imaging_procedure',
        'nomenclator_procedure', 'procedure', 'os_catalog_item',
        'diagnosis', 'medication', 'loinc_observation', 'lab_test', 'vaccine',
        'program', 'commercial_drug', 'fsn', 'synonym', 'other',
    ];

    /** Lista preliminar: requiere aprobación formal para reportes de prestación. */
    private const PROCEDURE_KINDS = [
        'medical_procedure', 'dental_procedure', 'imaging_procedure',
        'nomenclator_procedure',
    ];

    private const CODE_PATTERN = '/^[a-z0-9_-]{1,40}$/';
    private const LOCALE_PATTERN = '/^[a-z]{2}([-_][A-Za-z]{2,4})?$/';
    private const ITEM_KEY_PATTERN = '/^[a-z0-9_]+:[A-Za-z0-9_.:-]{1,100}$/';

    private ?BrowseTelemetryRepository $repository = null;

    private bool $repositoryResolved = false;

    private static bool $failureLogged = false;

    public function setRepository(?BrowseTelemetryRepository $repository): void
    {
        $this->repository = $repository;
        $this->repositoryResolved = $repository !== null;
    }

    public static function resetDiagnostics(): void
    {
        self::$failureLogged = false;
    }

    public static function isProcedureKind(string $kind): bool
    {
        return in_array($kind, self::PROCEDURE_KINDS, true);
    }

    public function record(string $eventName, array $context): void
    {
        try {
            if (!in_array($eventName, [
                self::SEARCH_EXECUTED, self::SEARCH_REJECTED,
                self::SEARCH_FAILED, self::ITEM_OPENED,
            ], true)) {
                return;
            }

            $event = $this->normalize($eventName, $context);
            if ($event === null) {
                return;
            }

            $repository = $this->repository();
            if ($repository !== null) {
                $repository->insert($event);
            }
        } catch (Throwable) {
            // Sin PII, sin mensaje crudo, sin bucle de reintento.
            if (!self::$failureLogged) {
                self::$failureLogged = true;
                error_log('browse_telemetry: write_failed');
            }
        }
    }

    /** @param array<string, mixed> $context */
    private function normalize(string $eventName, array $context): ?array
    {
        $requestId = $this->uuid($context['request_id'] ?? null) ?? BrowseTelemetry::requestId();
        $operationId = $this->uuid($context['operation_id'] ?? null) ?? BrowseTelemetry::operationId();

        $event = [
            'event_id' => BrowseTelemetry::uuid4(),
            'event_name' => $eventName,
            'event_version' => self::SCHEMA_VERSION,
            'occurred_at_utc' => gmdate('Y-m-d\TH:i:s.u\Z'),
            'channel' => 'browse',
            'request_id' => $requestId,
            'operation_id' => $operationId,
            'locale' => $this->locale($context['locale'] ?? null),
            'outcome' => 'ok',
            'has_q' => false,
            'has_filters' => false,
            'filter_keys' => '[]',
            'catalog_codes' => '[]',
            'domain_codes' => '[]',
            'result_count' => null,
            'result_status' => null,
            'page' => null,
            'page_limit' => null,
            'cache_hit' => false,
            'reason_code' => null,
            'error_code' => null,
            'item_key' => null,
            'item_kind' => null,
            'item_domain' => null,
            'catalog_code' => null,
        ];

        if ($eventName === self::SEARCH_EXECUTED) {
            $count = $this->nonNegativeInt($context['result_count'] ?? null);
            $status = $context['result_status'] ?? null;
            $status = $status === 'ok' || $status === 'no_results'
                ? $status
                : ($count !== null && $count > 0 ? 'ok' : 'no_results');
            $event['has_q'] = (bool) ($context['has_q'] ?? false);
            $event['has_filters'] = (bool) ($context['has_filters'] ?? false);
            $event['filter_keys'] = $this->encodeList($this->filterKeys($context['filter_keys'] ?? []));
            $event['catalog_codes'] = $this->encodeList($this->codes($context['catalog_codes'] ?? [], 'catalog'));
            $event['domain_codes'] = $this->encodeList($this->codes($context['domain_codes'] ?? [], 'domain'));
            $event['result_count'] = $count ?? 0;
            $event['result_status'] = $status;
            $event['page'] = $this->positiveInt($context['page'] ?? null);
            $event['page_limit'] = $this->boundedInt($context['limit'] ?? null, 1, 100);
            $event['cache_hit'] = (bool) ($context['cache_hit'] ?? false);
            $event['outcome'] = $status;

            return $event;
        }

        if ($eventName === self::SEARCH_REJECTED) {
            $event['outcome'] = 'rejected';
            $event['reason_code'] = $this->code($context['reason_code'] ?? null) ?? 'invalid_request';

            return $event;
        }

        if ($eventName === self::SEARCH_FAILED) {
            $event['outcome'] = 'failed';
            $event['error_code'] = $this->code($context['error_code'] ?? null) ?? 'unknown_error';

            return $event;
        }

        // ITEM_OPENED: solo fichas resueltas con clave técnica válida.
        $itemKey = $this->itemKey($context['item_key'] ?? null);
        if ($itemKey === null) {
            return null;
        }
        $kind = $this->kind($context['item_kind'] ?? null);
        $catalog = $this->code($context['catalog_code'] ?? null);
        $event['item_key'] = $itemKey;
        $event['item_kind'] = $kind;
        $itemDomain = $this->code($context['item_domain'] ?? null);
        $event['item_domain'] = $itemDomain !== null && CatalogRepository::isValidDomain($itemDomain)
            ? $itemDomain
            : null;
        $event['catalog_code'] = $catalog === null || !CatalogRepository::isValidCatalog($catalog)
            ? null
            : $catalog;
        $event['cache_hit'] = (bool) ($context['cache_hit'] ?? false);

        return $event;
    }

    private function repository(): ?BrowseTelemetryRepository
    {
        if (!$this->repositoryResolved) {
            $this->repositoryResolved = true;
            if (BrowseTelemetryDatabase::available()) {
                try {
                    $this->repository = new BrowseTelemetryRepository(BrowseTelemetryDatabase::connection());
                } catch (Throwable) {
                    $this->repository = null;
                }
            }
        }

        return $this->repository;
    }

    /** @return list<string> */
    private function filterKeys(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $keys = [];
        foreach ($raw as $key) {
            if (is_string($key) && in_array($key, self::FILTER_KEYS, true)) {
                $keys[$key] = true;
            }
        }
        $keys = array_keys($keys);
        sort($keys, SORT_STRING);

        return $keys;
    }

    /** @return list<string> */
    private function codes(mixed $raw, string $type): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $codes = [];
        foreach ($raw as $code) {
            if (!is_string($code)) {
                continue;
            }
            $valid = $type === 'catalog'
                ? CatalogRepository::isValidCatalog($code)
                : CatalogRepository::isValidDomain($code);
            if ($valid) {
                $codes[$code] = true;
            }
        }
        $codes = array_keys($codes);
        sort($codes, SORT_STRING);

        return $codes;
    }

    /** @param list<string> $list */
    private function encodeList(array $list): string
    {
        return (string) (json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]');
    }

    private function uuid(mixed $value): ?string
    {
        if (!is_string($value) || preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $value
        ) !== 1) {
            return null;
        }

        return $value;
    }

    private function locale(mixed $value): ?string
    {
        if (!is_string($value) || preg_match(self::LOCALE_PATTERN, $value) !== 1) {
            return null;
        }

        return $value;
    }

    private function code(mixed $value): ?string
    {
        if (!is_string($value) || preg_match(self::CODE_PATTERN, $value) !== 1) {
            return null;
        }

        return $value;
    }

    private function kind(mixed $value): ?string
    {
        if (!is_string($value) || !in_array($value, self::KNOWN_KINDS, true)) {
            return null;
        }

        return $value;
    }

    private function itemKey(mixed $value): ?string
    {
        if (!is_string($value) || preg_match(self::ITEM_KEY_PATTERN, $value) !== 1) {
            return null;
        }

        return $value;
    }

    private function nonNegativeInt(mixed $value): ?int
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            return null;
        }

        return max(0, (int) $value);
    }

    private function positiveInt(mixed $value): ?int
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            return null;
        }

        $number = (int) $value;

        return $number >= 1 ? $number : null;
    }

    private function boundedInt(mixed $value, int $min, int $max): ?int
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            return null;
        }

        return max($min, min($max, (int) $value));
    }
}
