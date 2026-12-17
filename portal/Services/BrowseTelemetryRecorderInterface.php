<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Services;

/**
 * Frontera de telemetría usada por BrowseService.
 *
 * Permite sustituir el recorder real en pruebas sin tocar la lógica de Browse.
 * Ninguna implementación puede lanzar excepciones hacia BrowseService.
 */
interface BrowseTelemetryRecorderInterface
{
    /** @param array<string, mixed> $context */
    public function record(string $eventName, array $context): void;
}
