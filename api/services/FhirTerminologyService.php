<?php

declare(strict_types=1);

namespace OrigenSalud\Api\Services;

use OrigenSalud\Api\Http\ApiException;
use OrigenSalud\Api\Http\Request;
use PDO;

/**
 * Proyección HL7 FHIR R4 de solo lectura sobre los catálogos y terminologías
 * clínicas de Origen Salud.
 */
final class FhirTerminologyService
{
    /** @var array<string, array{type: string, key: string, name: string}> */
    public const SYSTEM_MAP = [
        'http://snomed.info/sct' => [
            'type' => 'domain',
            'key' => TerminologySearchService::DOMAIN_SNOMED,
            'name' => 'SNOMED CT',
        ],
        'http://hl7.org/fhir/sid/icd-10' => [
            'type' => 'domain',
            'key' => TerminologySearchService::DOMAIN_CIE10,
            'name' => 'CIE-10 / ICD-10',
        ],
        'http://loinc.org' => [
            'type' => 'domain',
            'key' => TerminologySearchService::DOMAIN_LOINC,
            'name' => 'LOINC',
        ],
        'http://www.ada.org/cdt' => [
            'type' => 'domain',
            'key' => TerminologySearchService::DOMAIN_ODONTOLOGIA,
            'name' => 'ADA CDT 2025',
        ],
        'https://origen.ar/fhir/CodeSystem/dentar-procedures' => [
            'type' => 'catalog',
            'key' => 'dentar-pr',
            'name' => 'DENTAR Procedures',
        ],
        'https://origen.ar/fhir/CodeSystem/dentar-diagnoses' => [
            'type' => 'catalog',
            'key' => 'dentar-dx',
            'name' => 'DENTAR Diagnoses',
        ],
        'https://origen.ar/fhir/CodeSystem/oftar-procedures' => [
            'type' => 'catalog',
            'key' => 'oftar-pr',
            'name' => 'OFTAR Procedures',
        ],
        'https://origen.ar/fhir/CodeSystem/oftar-diagnoses' => [
            'type' => 'catalog',
            'key' => 'oftar-dx',
            'name' => 'OFTAR Diagnoses',
        ],
        'https://origen.ar/fhir/CodeSystem/ar-nomenclador-odontologico' => [
            'type' => 'catalog',
            'key' => 'nomenclador-odontologico-ar',
            'name' => 'Nomenclador Odontológico Argentino',
        ],
        'https://origen.ar/fhir/CodeSystem/ar-nomenclador-nacional' => [
            'type' => 'domain',
            'key' => TerminologySearchService::DOMAIN_NOMENCLADOR,
            'name' => 'Nomenclador Nacional / PMO',
        ],
        'https://origen.ar/fhir/CodeSystem/anmat-medicamentos' => [
            'type' => 'domain',
            'key' => TerminologySearchService::DOMAIN_ANMAT,
            'name' => 'ANMAT Medicamentos',
        ],
        'https://origen.ar/fhir/CodeSystem/ar-vademecum' => [
            'type' => 'domain',
            'key' => TerminologySearchService::DOMAIN_VADEMECUM,
            'name' => 'Vademécum Comercial',
        ],
    ];

    public function __construct(private readonly PDO $db)
    {
    }

    /** @return array<string, mixed> */
    public function capabilityStatement(): array
    {
        return [
            'resourceType' => 'CapabilityStatement',
            'status' => 'active',
            'date' => '2026-12-08T00:00:00Z',
            'publisher' => 'Origen Salud',
            'kind' => 'instance',
            'software' => [
                'name' => 'Origen Salud Terminology Server',
                'version' => '1.0.0',
            ],
            'fhirVersion' => '4.0.1',
            'format' => ['application/fhir+json', 'application/json'],
            'rest' => [
                [
                    'mode' => 'server',
                    'resource' => [
                        [
                            'type' => 'CodeSystem',
                            'operation' => [
                                [
                                    'name' => 'lookup',
                                    'definition' => 'http://hl7.org/fhir/OperationDefinition/CodeSystem-lookup',
                                ],
                            ],
                        ],
                        [
                            'type' => 'ValueSet',
                            'operation' => [
                                [
                                    'name' => 'expand',
                                    'definition' => 'http://hl7.org/fhir/OperationDefinition/ValueSet-expand',
                                ],
                                [
                                    'name' => 'validate-code',
                                    'definition' => 'http://hl7.org/fhir/OperationDefinition/ValueSet-validate-code',
                                ],
                            ],
                        ],
                        [
                            'type' => 'ConceptMap',
                            'operation' => [
                                [
                                    'name' => 'translate',
                                    'definition' => 'http://hl7.org/fhir/OperationDefinition/ConceptMap-translate',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function lookup(Request $request): array
    {
        $system = trim((string) ($request->query['system'] ?? ''));
        $code = trim((string) ($request->query['code'] ?? ''));

        if ($system === '' || $code === '') {
            throw ApiException::badRequest('Los parámetros system y code son obligatorios para $lookup.');
        }

        $resolved = $this->resolveSystem($system);
        if ($resolved === null) {
            throw ApiException::notFound("Sistema terminológico no soportado: {$system}");
        }

        $concept = $this->findConcept($resolved, $code, $request);
        if ($concept === null) {
            throw ApiException::notFound("No se encontró el código '{$code}' en '{$system}'.");
        }

        $parameters = [
            ['name' => 'name', 'valueString' => $resolved['name']],
            ['name' => 'display', 'valueString' => $concept['display']],
        ];

        if ($concept['language'] !== '') {
            $parameters[] = [
                'name' => 'designation',
                'part' => [
                    ['name' => 'language', 'valueCode' => $concept['language']],
                    ['name' => 'value', 'valueString' => $concept['display']],
                ],
            ];
        }

        foreach ($concept['properties'] as $propCode => $propVal) {
            $parameters[] = [
                'name' => 'property',
                'part' => [
                    ['name' => 'code', 'valueCode' => (string) $propCode],
                    ['name' => 'valueString', 'valueString' => (string) $propVal],
                ],
            ];
        }

        return [
            'resourceType' => 'Parameters',
            'parameter' => $parameters,
        ];
    }

    /** @return array<string, mixed> */
    public function expand(Request $request): array
    {
        $url = trim((string) ($request->query['url'] ?? $request->query['system'] ?? ''));
        $filter = trim((string) ($request->query['filter'] ?? ''));
        $count = isset($request->query['count']) && ctype_digit((string) $request->query['count'])
            ? max(1, min(100, (int) $request->query['count']))
            : (isset($request->query['limit']) && ctype_digit((string) $request->query['limit'])
                ? max(1, min(100, (int) $request->query['limit']))
                : 20);
        $offset = isset($request->query['offset']) && ctype_digit((string) $request->query['offset'])
            ? max(0, (int) $request->query['offset'])
            : 0;

        if ($url === '') {
            throw ApiException::badRequest('El parámetro url (o system) es obligatorio para $expand.');
        }

        $resolved = $this->resolveSystem($url);
        if ($resolved === null) {
            throw ApiException::notFound("ValueSet o sistema no soportado: {$url}");
        }

        $contains = [];
        $systemUri = $this->canonicalUriFor($resolved);

        if ($resolved['type'] === 'catalog') {
            $subQuery = array_merge($request->query, [
                'limit' => (string) $count,
                'offset' => (string) $offset,
            ]);
            if ($filter !== '') {
                $subQuery['q'] = $filter;
            }
            $subReq = new Request($request->method, $request->path, $subQuery, $request->headers, $request->requestId);
            $result = (new CatalogEngineService($this->db))->listItems($resolved['key'], $subReq);
            foreach ($result['data'] as $row) {
                $contains[] = [
                    'system' => $systemUri,
                    'code' => (string) ($row['code'] ?? $row['official_code'] ?? ''),
                    'display' => (string) ($row['display_name'] ?? $row['term'] ?? ''),
                ];
            }
        } else {
            $q = $filter !== '' ? $filter : 'a';
            $subQuery = array_merge($request->query, [
                'q' => $q,
                'limit' => (string) $count,
                'offset' => (string) $offset,
            ]);
            $subReq = new Request($request->method, $request->path, $subQuery, $request->headers, $request->requestId);
            $result = (new TerminologySearchService($this->db))->search($subReq, $resolved['key']);
            foreach ($result['data'] as $row) {
                $contains[] = [
                    'system' => $systemUri,
                    'code' => (string) ($row['code'] ?? $row['id'] ?? ''),
                    'display' => (string) ($row['term'] ?? ''),
                ];
            }
        }

        return [
            'resourceType' => 'ValueSet',
            'url' => $url,
            'status' => 'active',
            'expansion' => [
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                'total' => count($contains),
                'offset' => $offset,
                'contains' => $contains,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function validateCode(Request $request): array
    {
        $system = trim((string) ($request->query['system'] ?? $request->query['url'] ?? ''));
        $code = trim((string) ($request->query['code'] ?? ''));

        if ($system === '' || $code === '') {
            throw ApiException::badRequest('Los parámetros system (o url) y code son obligatorios para $validate-code.');
        }

        $resolved = $this->resolveSystem($system);
        if ($resolved === null) {
            return [
                'resourceType' => 'Parameters',
                'parameter' => [
                    ['name' => 'result', 'valueBoolean' => false],
                    ['name' => 'message', 'valueString' => "Sistema no soportado: {$system}"],
                ],
            ];
        }

        $concept = $this->findConcept($resolved, $code, $request);
        if ($concept === null) {
            return [
                'resourceType' => 'Parameters',
                'parameter' => [
                    ['name' => 'result', 'valueBoolean' => false],
                    ['name' => 'message', 'valueString' => "El código '{$code}' no existe en '{$system}'."],
                ],
            ];
        }

        return [
            'resourceType' => 'Parameters',
            'parameter' => [
                ['name' => 'result', 'valueBoolean' => true],
                ['name' => 'display', 'valueString' => $concept['display']],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function translate(Request $request): array
    {
        $code = trim((string) ($request->query['code'] ?? ''));
        $system = trim((string) ($request->query['system'] ?? ''));

        if ($code === '') {
            throw ApiException::badRequest('El parámetro code es obligatorio para $translate.');
        }

        $resolved = $system !== '' ? $this->resolveSystem($system) : null;
        $subQuery = ['code' => $code];
        if ($resolved !== null && $resolved['type'] === 'catalog') {
            $subQuery['catalog'] = $resolved['key'];
        }

        $subReq = new Request($request->method, $request->path, $subQuery, $request->headers, $request->requestId);
        $mappings = (new CatalogEngineService($this->db))->searchMappings($subReq);

        $matches = [];
        foreach (($mappings['data'] ?? []) as $row) {
            $targetCode = (string) ($row['external_code'] ?? $row['target_code'] ?? '');
            if ($targetCode === '') {
                continue;
            }
            $targetSystem = (string) ($row['target_uri'] ?? $row['target_system'] ?? 'http://snomed.info/sct');
            $targetDisplay = (string) ($row['external_display'] ?? $row['preferred_term'] ?? '');
            $equivalence = (string) ($row['mapping_type'] ?? 'equivalent');
            $matches[] = [
                'name' => 'match',
                'part' => [
                    ['name' => 'equivalence', 'valueCode' => $equivalence !== '' ? $equivalence : 'equivalent'],
                    [
                        'name' => 'concept',
                        'valueCoding' => [
                            'system' => $targetSystem,
                            'code' => $targetCode,
                            'display' => $targetDisplay,
                        ],
                    ],
                ],
            ];
        }

        $parameters = array_merge(
            [['name' => 'result', 'valueBoolean' => $matches !== []]],
            $matches
        );

        return [
            'resourceType' => 'Parameters',
            'parameter' => $parameters,
        ];
    }

    /** @return array{type: string, key: string, name: string}|null */
    public function resolveSystem(string $uri): ?array
    {
        $uri = rtrim(trim($uri), '/');
        if (isset(self::SYSTEM_MAP[$uri])) {
            return self::SYSTEM_MAP[$uri];
        }

        // Soportar URIs ValueSet/<key> o CodeSystem/<key>
        if (preg_match('#^https://origen\.ar/fhir/(?:CodeSystem|ValueSet)/([a-z0-9-]+)$#i', $uri, $m) === 1) {
            $slug = strtolower($m[1]);
            $catalogs = ['dentar-pr', 'dentar-dx', 'oftar-pr', 'oftar-dx', 'nomenclador-odontologico-ar', 'nn-pmo'];
            if (in_array($slug, $catalogs, true)) {
                return ['type' => 'catalog', 'key' => $slug, 'name' => strtoupper($slug)];
            }
            if (in_array($slug, TerminologySearchService::DOMAINS, true)) {
                return ['type' => 'domain', 'key' => $slug, 'name' => strtoupper($slug)];
            }
        }

        return null;
    }

    /** @param array{type: string, key: string, name: string} $resolved */
    private function canonicalUriFor(array $resolved): string
    {
        foreach (self::SYSTEM_MAP as $uri => $entry) {
            if ($entry['type'] === $resolved['type'] && $entry['key'] === $resolved['key']) {
                return $uri;
            }
        }

        return 'https://origen.ar/fhir/CodeSystem/' . $resolved['key'];
    }

    /**
     * @param array{type: string, key: string, name: string} $resolved
     * @return array{display: string, language: string, properties: array<string, string>}|null
     */
    private function findConcept(array $resolved, string $code, Request $request): ?array
    {
        if ($resolved['type'] === 'catalog') {
            try {
                $res = (new CatalogEngineService($this->db))->getItem($resolved['key'], $code, $request);
                $data = $res['data'] ?? null;
                if (!is_array($data)) {
                    return null;
                }

                $props = [];
                if (!empty($data['official_code'])) {
                    $props['official_code'] = (string) $data['official_code'];
                }
                if (!empty($data['permanent_code'])) {
                    $props['permanent_code'] = (string) $data['permanent_code'];
                }
                if (!empty($data['clinical_category'])) {
                    $props['clinical_category'] = (string) $data['clinical_category'];
                }

                return [
                    'display' => (string) ($data['preferred_term'] ?? $data['display_name'] ?? $data['term'] ?? $code),
                    'language' => (string) ($res['meta']['effective_language'] ?? $res['meta']['requested_language'] ?? 'es-AR'),
                    'properties' => $props,
                ];
            } catch (ApiException $e) {
                if ($e->status === 404) {
                    return null;
                }
                throw $e;
            }
        }

        $subQuery = ['q' => $code, 'limit' => '15'];
        $subReq = new Request($request->method, $request->path, $subQuery, $request->headers, $request->requestId);
        $res = (new TerminologySearchService($this->db))->search($subReq, $resolved['key']);

        foreach (($res['data'] ?? []) as $row) {
            $rowCode = (string) ($row['code'] ?? $row['id'] ?? '');
            if (strcasecmp($rowCode, $code) === 0) {
                return [
                    'display' => (string) ($row['term'] ?? ''),
                    'language' => (string) ($row['language'] ?? 'es'),
                    'properties' => [
                        'domain' => (string) ($row['domain'] ?? $resolved['key']),
                        'kind' => (string) ($row['kind'] ?? ''),
                    ],
                ];
            }
        }

        return null;
    }
}
