<?php

declare(strict_types=1);

namespace OrigenSalud\Commercial;

use OrigenSalud\CustomerPortal\Config;
use OrigenSalud\CustomerPortal\Services\InvoiceNinja\HttpInvoiceNinjaTransport;
use OrigenSalud\CustomerPortal\Services\InvoiceNinja\InvoiceNinjaTransport;
use OrigenSalud\CustomerPortal\Services\InvoiceNinja\MockInvoiceNinjaTransport;

/**
 * Adaptador de escritura de I1: alta idempotente de clientes en Invoice Ninja.
 *
 * Reglas:
 * - Fail closed: sin `INVOICE_NINJA_WRITE_ENABLED` no se realiza ninguna
 *   llamada, ni siquiera de búsqueda.
 * - Busca primero por identificador fiscal y razón social; una coincidencia
 *   exacta se enlaza sin crear, la ambigüedad queda para revisión humana y
 *   solo la ausencia total de coincidencias provoca un alta.
 * - Solo circulan identificadores opacos: nunca precios, facturas, pagos ni
 *   datos de facturación.
 */
final class InvoiceNinjaClientProvisioner
{
    private InvoiceNinjaGateway $gateway;

    public function __construct(
        private readonly InvoiceNinjaTransport $transport,
        private readonly bool $writeEnabled
    ) {
        $this->gateway = new InvoiceNinjaGateway($transport);
    }

    /** Construye el adaptador desde la configuración del portal de clientes. */
    public static function fromConfig(): self
    {
        $config = Config::invoiceNinja();
        $transport = Config::invoiceNinjaHttpEnabled()
            ? new HttpInvoiceNinjaTransport(
                $config['base_url'],
                $config['api_prefix'],
                $config['token'],
                $config['timeout'],
                $config['retries']
            )
            : new MockInvoiceNinjaTransport();

        return new self($transport, Config::invoiceNinjaWriteEnabled());
    }

    public function enabled(): bool
    {
        return $this->writeEnabled;
    }

    /**
     * @param array{tax_id?: string, legal_name?: string} $criteria
     * @return array{
     *     status: string,
     *     reason: string,
     *     action: string,
     *     client_id: ?string,
     *     matched_by: string
     * }
     */
    public function ensureClient(array $criteria): array
    {
        if (!$this->writeEnabled) {
            return self::outcome('disabled', 'write_disabled', 'skipped', null, '');
        }

        $taxId = trim((string) ($criteria['tax_id'] ?? ''));
        $legalName = mb_substr(trim((string) ($criteria['legal_name'] ?? '')), 0, 120);
        if ($taxId === '' && $legalName === '') {
            return self::outcome('error', 'legal_name_required', 'error', null, '');
        }

        $search = $this->gateway->search(['tax_id' => $taxId, 'legal_name' => $legalName]);
        if ($search['status'] === 'error') {
            return self::outcome('error', (string) $search['reason'], 'error', null, '');
        }

        if ($search['status'] === 'exact') {
            $candidate = is_array($search['candidates'][0] ?? null) ? $search['candidates'][0] : [];
            $clientId = trim((string) ($candidate['client_id'] ?? ''));
            if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $clientId) !== 1) {
                return self::outcome('error', 'invalid_client_reference', 'error', null, '');
            }

            return self::outcome(
                'exact',
                'exact_match',
                'linked',
                $clientId,
                $this->matchedBy((string) ($candidate['matched_by'] ?? ''), $taxId)
            );
        }

        if ($search['status'] === 'needs_review') {
            return self::outcome('needs_review', (string) $search['reason'], 'needs_review', null, '');
        }

        // Sin coincidencias: alta nueva. Sin razón social no hay cliente.
        if ($legalName === '') {
            return self::outcome('error', 'legal_name_required', 'error', null, '');
        }

        $body = ['name' => $legalName];
        if ($taxId !== '') {
            $body['vat_number'] = $taxId;
        }

        $response = $this->transport->post('/clients', $body);
        if (!($response['ok'] ?? false)) {
            return self::outcome('error', (string) ($response['error'] ?? 'transport_error'), 'error', null, '');
        }

        $payload = is_array($response['data'] ?? null) ? $response['data'] : [];
        $created = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
        $clientId = trim((string) ($created['id'] ?? ''));
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $clientId) !== 1) {
            return self::outcome('error', 'invalid_client_reference', 'error', null, '');
        }

        return self::outcome('created', 'client_created', 'created', $clientId, $taxId !== '' ? 'tax_id' : 'legal_name');
    }

    /** Convierte el criterio de coincidencia al vocabulario de vinculación. */
    private function matchedBy(string $candidate, string $taxId): string
    {
        if (in_array($candidate, ['tax_id', 'legal_name', 'contact'], true)) {
            return $candidate;
        }

        return $taxId !== '' ? 'tax_id' : 'legal_name';
    }

    /**
     * @return array{
     *     status: string,
     *     reason: string,
     *     action: string,
     *     client_id: ?string,
     *     matched_by: string
     * }
     */
    private static function outcome(
        string $status,
        string $reason,
        string $action,
        ?string $clientId,
        string $matchedBy
    ): array {
        return [
            'status' => $status,
            'reason' => $reason,
            'action' => $action,
            'client_id' => $clientId,
            'matched_by' => $matchedBy,
        ];
    }
}
