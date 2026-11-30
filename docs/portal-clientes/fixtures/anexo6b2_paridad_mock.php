<?php

declare(strict_types=1);

/**
 * Paridad mock/HTTP para C1…C8 (V3 del anexo 6B-2).
 *
 * No abre red, no toca PostgreSQL y no escribe en Invoice Ninja. Los datos
 * son los mismos fixtures ficticios del anexo. C4 se resuelve en la capa de
 * servicio (Cuit::isValid), así que no produce llamadas en ningún transporte.
 *
 * Uso: php docs/portal-clientes/fixtures/anexo6b2_paridad_mock.php
 */

use OrigenSalud\Commercial\Cuit;
use OrigenSalud\Commercial\InvoiceNinjaGateway;
use OrigenSalud\CustomerPortal\Services\InvoiceNinja\MockInvoiceNinjaTransport;

$root = dirname(__DIR__, 3);
require $root . '/bootstrap.php';

/** Clientes ficticios tal como los creó el responsable en I.N. */
$clients = [
    [
        'id' => 'MOCK-AUR-001',
        'name' => 'Clínica Aurora Ficticia S.R.L.',
        'number' => 'FIN-AUR-001',
        'vat_number' => '30-31110000-5',
        'id_number' => '',
        'tax_id_normalized' => '30311100005',
        'contact_email' => 'facturacion@aurora.example.test',
    ],
    [
        'id' => 'MOCK-BET-001',
        'name' => 'Beta Servicios Ficticios S.A.',
        'number' => 'FIN-BET-001',
        'vat_number' => '',
        'id_number' => '',
        'tax_id_normalized' => '',
        'contact_email' => 'contacto@beta.example.test',
    ],
    [
        'id' => 'MOCK-DIAG-001',
        'name' => 'Instituto Diagnóstico Ficticio S.R.L.',
        'number' => 'FIN-DIAG-001',
        'vat_number' => '30-31110005-6',
        'id_number' => '',
        'tax_id_normalized' => '30311100056',
        'contact_email' => 'informes@diag.example.test',
    ],
    [
        'id' => 'MOCK-DIAG-002',
        'name' => 'Instituto Diagnóstico Ficticio S.R.L.',
        'number' => 'FIN-DIAG-002',
        'vat_number' => '33-31110003-9',
        'id_number' => '',
        'tax_id_normalized' => '33311100039',
        'contact_email' => 'informes2@diag.example.test',
    ],
    [
        'id' => 'MOCK-DELTA-001',
        'name' => 'Laboratorio Delta Ficticio S.A.',
        'number' => 'FIN-DELTA-001',
        'vat_number' => '',
        'id_number' => '30-31110009-9',
        'tax_id_normalized' => '30311100099',
        'contact_email' => 'admin@delta.example.test',
    ],
    [
        'id' => 'MOCK-ORG-001',
        'name' => 'Test de Origen Salud Codes',
        'number' => 'FIN-ORG-001',
        'vat_number' => '30-12345678-1',
        'id_number' => '',
        'tax_id_normalized' => '30123456781',
        'contact_email' => 'test_salud@origen.ar',
    ],
];

/** Resultados HTTP reales transcritos en E3b. */
$http = [
    'C1' => ['exact', 'exact_match', 1, 'tax_id'],
    'C2' => ['exact', 'exact_match', 1, 'legal_name'],
    'C3' => ['exact', 'exact_match', 1, 'number'],
    'C4' => ['error', 'invalid_cuit', 0, '-'],
    'C5' => ['none', 'no_match', 0, '-'],
    'C6' => ['needs_review', 'email_only_match', 1, 'contact'],
    'C7' => ['needs_review', 'multiple_candidates', 2, 'legal_name'],
    'C8' => ['exact', 'exact_match', 1, 'tax_id'],
];

$cases = [
    'C1' => ['tax_id' => '30-31110000-5'],
    'C2' => ['legal_name' => 'Clínica Aurora Ficticia S.R.L.'],
    'C3' => ['number' => 'FIN-AUR-001'],
    'C4' => ['tax_id' => '30-31110009-0'],
    'C5' => ['tax_id' => '30-31110004-8'],
    'C6' => ['email' => ['contacto@beta.example.test']],
    'C7' => ['legal_name' => 'Instituto Diagnóstico Ficticio S.R.L.'],
    'C8' => ['tax_id' => '30-31110009-9'],
];

$equal = 0;
foreach ($cases as $name => $criteria) {
    if ($name === 'C4') {
        $mock = Cuit::isValid((string) $criteria['tax_id'])
            ? ['exact', 'exact_match', 1, 'tax_id']
            : ['error', 'invalid_cuit', 0, '-'];
    } else {
        $gateway = new InvoiceNinjaGateway(new MockInvoiceNinjaTransport($clients));
        $result = $gateway->search($criteria);
        $candidates = $result['candidates'] ?? [];
        $matchedBy = '-';
        foreach ($candidates as $candidate) {
            $matchedBy = (string) ($candidate['matched_by'] ?? '-');
            break;
        }
        $mock = [
            (string) ($result['status'] ?? '-'),
            (string) ($result['reason'] ?? '-'),
            count($candidates),
            $matchedBy,
        ];
    }

    $ok = $mock === $http[$name];
    if ($ok) {
        $equal++;
    }
    printf(
        "%s http=%s/%s/%d/%s mock=%s/%s/%d/%s paridad=%s\n",
        $name,
        $http[$name][0], $http[$name][1], $http[$name][2], $http[$name][3],
        $mock[0], $mock[1], $mock[2], $mock[3],
        $ok ? 'SI' : 'NO'
    );
}

printf("resumen=%d/8 paridad; sin red, sin escrituras\n", $equal);
