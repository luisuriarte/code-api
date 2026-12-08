<?php

declare(strict_types=1);

namespace OrigenSalud\Api\Controllers;

use OrigenSalud\Api\Http\ApiException;
use OrigenSalud\Api\Http\Request;
use OrigenSalud\Api\Http\Response;
use OrigenSalud\Api\Services\FhirTerminologyService;
use PDO;

/**
 * Controlador HL7 FHIR R4 (/fhir/*) sobre la misma infraestructura y guardia
 * de API Key / Rate Limit que /v1/*.
 */
final class FhirController
{
    public function handle(string $path, Request $request, PDO $db): never
    {
        if ($request->method !== 'GET') {
            throw ApiException::methodNotAllowed('GET, OPTIONS');
        }

        $service = new FhirTerminologyService($db);

        $payload = match ($path) {
            '/fhir/metadata' => $service->capabilityStatement(),
            '/fhir/CodeSystem/$lookup' => $service->lookup($request),
            '/fhir/ValueSet/$expand' => $service->expand($request),
            '/fhir/ValueSet/$validate-code' => $service->validateCode($request),
            '/fhir/ConceptMap/$translate' => $service->translate($request),
            default => throw ApiException::notFound("Operación FHIR no soportada: {$path}"),
        };

        Response::json($payload, 200, [
            'Content-Type' => 'application/fhir+json; charset=utf-8',
            'X-Request-Id' => $request->requestId,
        ]);
    }
}
