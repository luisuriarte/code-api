<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Repositories;

use OrigenSalud\Portal\Config;
use PDO;
use PDOException;

/**
 * Conexión de escritura acotada al esquema de telemetría de Browse.
 *
 * Replica el patrón de `PortalDatabase` (PDO parametrizado y
 * `statement_timeout` corto), pero usa credenciales dedicadas: el rol público
 * de solo lectura no se amplía. La configuración ausente deshabilita la
 * telemetría; nunca se utiliza la conexión funcional del portal para escribir.
 */
final class BrowseTelemetryDatabase
{
    private static ?PDO $pdo = null;

    public static function available(): bool
    {
        $config = Config::browseTelemetry();

        return $config['enabled']
            && $config['dsn'] !== ''
            && $config['user'] !== ''
            && $config['pass'] !== '';
    }

    /** @throws RepositoryException */
    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $config = Config::browseTelemetry();

        if (!$config['enabled'] || $config['dsn'] === '' || $config['user'] === '' || $config['pass'] === '') {
            throw new RepositoryException('telemetry_not_configured');
        }

        if (!str_starts_with($config['dsn'], 'pgsql:')) {
            throw new RepositoryException('telemetry_not_configured');
        }

        try {
            $pdo = new PDO($config['dsn'], $config['user'], $config['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_PERSISTENT => false,
            ]);

            $statement = $pdo->prepare("SELECT set_config('statement_timeout', :timeout, false)");
            $statement->execute([':timeout' => (string) ($config['timeout'] * 1000) . 'ms']);
        } catch (PDOException) {
            throw new RepositoryException('telemetry_database_unavailable');
        }

        return self::$pdo = $pdo;
    }

    public static function reset(): void
    {
        self::$pdo = null;
    }
}
