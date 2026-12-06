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
    private int $postCalls = 0;
    private int $getCalls = 0;

    /**
     * @param list<array<string, mixed>> $clients
     * @param list<array<string, mixed>> $products
     * @param list<array<string, mixed>> $portalCompanies
     * @param array<string, array<string, mixed>> $portalClients
     */
    public function __construct(
        private array $clients = [],
        private array $products = [],
        private array $portalCompanies = [],
        private array $portalClients = []
    ) {
    }

    /** Cantidad de lecturas realizadas, para las pruebas. */
    public function getCalls(): int
    {
        return $this->getCalls;
    }

    /** Cantidad de escrituras realizadas, para las pruebas. */
    public function postCalls(): int
    {
        return $this->postCalls;
    }

    public function get(string $path, array $query = []): array
    {
        $this->getCalls++;

        // Catálogo de productos: se devuelve tal como se cargó en la prueba.
        if ($path === '/products') {
            return ['ok' => true, 'status' => 200, 'data' => ['data' => $this->products], 'error' => null];
        }

        if ($path === '/companies') {
            return ['ok' => true, 'status' => 200, 'data' => ['data' => $this->portalCompanies], 'error' => null];
        }

        if (preg_match('#^/clients/([^/]+)$#', $path, $matches) === 1) {
            $clientId = rawurldecode($matches[1]);
            if (isset($this->portalClients[$clientId]) && is_array($this->portalClients[$clientId])) {
                return ['ok' => true, 'status' => 200, 'data' => ['data' => $this->portalClients[$clientId]], 'error' => null];
            }

            return ['ok' => false, 'status' => 404, 'data' => null, 'error' => 'mock_not_found'];
        }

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

    /**
     * Alta de cliente simulada: agrega el cliente a la colección para que la
     * búsqueda posterior lo encuentre y la operación quede idempotente.
     *
     * @param array<string, mixed> $body
     * @return array{ok: bool, status: int, data: ?array<string, mixed>, error: ?string}
     */
    public function post(string $path, array $body): array
    {
        $this->postCalls++;

        if ($path !== '/clients') {
            return ['ok' => false, 'status' => 404, 'data' => null, 'error' => 'mock_unsupported_path'];
        }

        $name = trim((string) ($body['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            return ['ok' => false, 'status' => 422, 'data' => null, 'error' => 'mock_invalid_body'];
        }

        $sequence = $this->postCalls;
        do {
            $clientId = 'CLI-MOCK-' . str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
            $sequence++;
        } while ($this->findClient($clientId) !== null);

        $client = [
            'id' => $clientId,
            'name' => $name,
            'id_number' => (string) ($body['id_number'] ?? ''),
            'vat_number' => (string) ($body['vat_number'] ?? ''),
            'number' => (string) ($body['number'] ?? ''),
            'contacts' => [],
        ];
        $this->clients[] = $client;

        return ['ok' => true, 'status' => 201, 'data' => ['data' => $client], 'error' => null];
    }

    /** @return array<string, mixed>|null */
    private function findClient(string $clientId): ?array
    {
        foreach ($this->clients as $client) {
            if (is_array($client) && (string) ($client['id'] ?? '') === $clientId) {
                return $client;
            }
        }

        return null;
    }
}
