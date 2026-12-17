<?php

declare(strict_types=1);

/**
 * Runner independiente de las pruebas P1 de telemetría de Browse.
 *
 * Uso: php tests/browse_telemetry.php
 */

$failures = [];
$checks = 0;

$check = static function (bool $condition, string $message) use (&$failures, &$checks): void {
    $checks++;
    if (!$condition) {
        $failures[] = $message;
        echo "[FAIL] {$message}\n";

        return;
    }
    echo "[OK] {$message}\n";
};

require_once __DIR__ . '/browse_telemetry_cases.php';

run_browse_telemetry_cases($check);

if ($failures !== []) {
    fwrite(STDERR, "FALLOS (" . count($failures) . " de {$checks})\n");
    exit(1);
}

echo "OK: {$checks} comprobaciones de telemetría Browse P1.\n";
