<?php

declare(strict_types=1);

namespace OrigenSalud\Commercial;

use PDO;
use PDOException;

/**
 * Conexión dedicada usada solo por la sección comercial de /admin.
 *
 * Reutiliza el rol operativo existente (origen_customer) y la misma base
 * aislada del portal de clientes, pero mantiene una configuración y un ciclo
 * de vida separados. No inicia sesión ni comparte identidad con os_admin.
 */
final class CommercialAdminDatabase
{
    private static ?PDO $connection = null;

    public static function available(): bool
    {
        return self::config()['dsn'] !== '';
    }

    /** @return array{dsn: string, user: string, pass: string, timeout: int} */
    private static function config(): array
    {
        if (!class_exists(\OrigenSalud\Portal\Config::class)) {
            return ['dsn' => '', 'user' => '', 'pass' => '', 'timeout' => 3];
        }

        return \OrigenSalud\Portal\Config::commercialAdminDatabase();
    }

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $config = self::config();
        if ($config['dsn'] === '') {
            throw new CommercialException('commercial_database_unavailable');
        }

        try {
            $connection = new PDO($config['dsn'], $config['user'], $config['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $timeout = max(1, $config['timeout']);
            $connection->exec('SET statement_timeout = ' . $timeout * 1000);
            self::$connection = $connection;

            return $connection;
        } catch (PDOException $exception) {
            throw new CommercialException('commercial_database_unavailable', 0, $exception);
        }
    }

    public static function reset(): void
    {
        self::$connection = null;
    }
}
