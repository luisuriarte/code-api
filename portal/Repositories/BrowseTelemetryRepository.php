<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Repositories;

use PDO;
use PDOException;

/**
 * Persistencia append-only de eventos de Browse.
 *
 * Solo conoce columnas permitidas y usa parámetros ligados. La idempotencia
 * la garantiza la restricción UNIQUE (event_name, operation_id) con
 * ON CONFLICT DO NOTHING: no hay ventanas temporales ni dedupe por visitante.
 */
final class BrowseTelemetryRepository
{
    private const COLUMNS = [
        'event_id', 'event_name', 'event_version', 'occurred_at_utc', 'channel',
        'request_id', 'operation_id', 'locale', 'outcome', 'has_q', 'has_filters',
        'filter_keys', 'catalog_codes', 'domain_codes', 'result_count',
        'result_status', 'page', 'page_limit', 'cache_hit', 'reason_code',
        'error_code', 'item_key', 'item_kind', 'item_domain', 'catalog_code',
    ];

    private const JSON_COLUMNS = ['filter_keys', 'catalog_codes', 'domain_codes'];

    private const BOOL_COLUMNS = ['has_q', 'has_filters', 'cache_hit'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $table = 'os_browse_telemetry.browse_event',
        private readonly bool $jsonb = true
    ) {
    }

    /**
     * @param array<string, mixed> $event
     *
     * @throws RepositoryException
     */
    public function insert(array $event): bool
    {
        $event = array_intersect_key($event, array_flip(self::COLUMNS));
        foreach (self::COLUMNS as $column) {
            if (!array_key_exists($column, $event)) {
                $event[$column] = null;
            }
        }

        $columns = implode(', ', self::COLUMNS);
        $binds = [];
        $values = [];
        $types = [];
        foreach (self::COLUMNS as $column) {
            $placeholder = ':' . $column;
            $isJson = in_array($column, self::JSON_COLUMNS, true);
            $binds[] = $isJson && $this->jsonb
                ? 'CAST(' . $placeholder . ' AS jsonb)'
                : $placeholder;

            $value = $event[$column];
            if ($isJson) {
                if (is_array($value)) {
                    $value = json_encode(array_values($value), JSON_UNESCAPED_UNICODE);
                } elseif ($value === null) {
                    $value = '[]';
                }
            } elseif (in_array($column, self::BOOL_COLUMNS, true)) {
                $value = (bool) $value;
                $types[$placeholder] = PDO::PARAM_BOOL;
            }

            $values[$placeholder] = $value;
        }

        $sql = 'INSERT INTO ' . $this->table . ' (' . $columns . ') VALUES ('
            . implode(', ', $binds) . ') '
            . 'ON CONFLICT (event_name, operation_id) DO NOTHING';

        try {
            $statement = $this->pdo->prepare($sql);
            foreach ($values as $placeholder => $value) {
                $type = $types[$placeholder] ?? null;
                if ($type === PDO::PARAM_BOOL) {
                    $statement->bindValue($placeholder, $value, PDO::PARAM_BOOL);
                } elseif ($value === null) {
                    $statement->bindValue($placeholder, null, PDO::PARAM_NULL);
                } elseif (is_int($value)) {
                    $statement->bindValue($placeholder, $value, PDO::PARAM_INT);
                } else {
                    $statement->bindValue($placeholder, $value, PDO::PARAM_STR);
                }
            }
            $statement->execute();

            return $statement->rowCount() > 0;
        } catch (PDOException) {
            // El mensaje de PDO puede contener SQL o valores: nunca se expone.
            throw new RepositoryException('telemetry_write_failed');
        }
    }
}
