<?php

declare(strict_types=1);

namespace OrigenSalud\CustomerPortal\Services\InvoiceNinja;

/**
 * Adaptador de prueba determinista. Nunca abre una conexión de red.
 *
 * Los datos son identificadores ficticios. No contienen precios, facturas,
 * pagos ni datos personales reales.
 */
final class MockInvoiceNinjaTransport implements InvoiceNinjaTransport
{
    /**
     * @param list<array<string, mixed>> $clients
     */
    public function __construct(private readonly array $clients = [])
    {
    }

    public function get(string $path, array $query = []): array
    {
        if ($path !== '/clients') {
            return ['ok' => false, 'status' => 404, 'data' => null, 'error' => 'mock_unsupported_path'];
        }

        $taxIds = [];
        foreach (['id_number', 'vat_number', 'tax_id'] as $key) {
            $value = trim((string) ($query[$key] ?? ''));
            if ($value !== '') {
                $taxIds[] = $value;
            }
        }
        $name = trim((string) ($query['name'] ?? $query['legal_name'] ?? ''));
        $number = trim((string) ($query['number'] ?? ''));
        $email = strtolower(trim((string) ($query['email'] ?? '')));

        $matches = [];
        foreach ($this->clients as $client) {
            $clientTaxes = [];
            foreach (['id_number', 'vat_number', 'tax_id_normalized'] as $key) {
                $value = trim((string) ($client[$key] ?? ''));
                if ($value !== '') {
                    $clientTaxes[] = $value;
                }
            }
            $clientName = trim((string) ($client['name'] ?? $client['legal_name'] ?? ''));
            $clientNumber = trim((string) ($client['number'] ?? ''));
            $clientEmails = [strtolower(trim((string) ($client['contact_email'] ?? '')))];
            foreach (is_array($client['contacts'] ?? null) ? $client['contacts'] : [] as $contact) {
                if (is_array($contact)) {
                    $clientEmails[] = strtolower(trim((string) ($contact['email'] ?? '')));
                }
            }

            $byTax = false;
            foreach ($taxIds as $taxId) {
                if (in_array($taxId, $clientTaxes, true)) {
                    $byTax = true;
                    break;
                }
            }
            $byName = $name !== '' && $clientName === $name;
            $byNumber = $number !== '' && $clientNumber === $number;
            $byEmail = $email !== '' && in_array($email, $clientEmails, true);

            if ($byTax || $byName || $byNumber || $byEmail) {
                $matches[] = [
                    'id' => (string) ($client['id'] ?? ''),
                    'id_number' => (string) ($client['id_number'] ?? ''),
                    'vat_number' => (string) ($client['vat_number'] ?? $client['tax_id_normalized'] ?? ''),
                    'name' => $clientName,
                    'number' => $clientNumber,
                    'contact_email' => $clientEmails[0] ?? '',
                    'matched_by' => $byTax
                        ? 'tax_id'
                        : ($byName ? 'legal_name' : ($byNumber ? 'number' : 'contact')),
                ];
            }
        }

        return [
            'ok' => true,
            'status' => 200,
            'data' => ['data' => $matches],
            'error' => null,
        ];
    }
}
