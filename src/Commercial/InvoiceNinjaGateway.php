<?php

declare(strict_types=1);

namespace OrigenSalud\Commercial;

use OrigenSalud\CustomerPortal\Config;
use OrigenSalud\CustomerPortal\Services\InvoiceNinja\HttpInvoiceNinjaTransport;
use OrigenSalud\CustomerPortal\Services\InvoiceNinja\InvoiceNinjaTransport;
use OrigenSalud\CustomerPortal\Services\InvoiceNinja\MockInvoiceNinjaTransport;

/**
 * Única puerta de lectura a Invoice Ninja para la capa comercial.
 *
 * Reutiliza el adaptador HTTP/mock existente. No escribe ni crea clientes,
 * productos, cotizaciones, facturas, pagos ni suscripciones. El correo se usa
 * solo como complemento: nunca basta para identificar una organización.
 */
final class InvoiceNinjaGateway
{
    private InvoiceNinjaTransport $transport;
    private bool $httpEnabled;

    public function __construct(?InvoiceNinjaTransport $transport = null)
    {
        $config = Config::invoiceNinja();
        $this->httpEnabled = Config::invoiceNinjaHttpEnabled();

        if ($transport instanceof InvoiceNinjaTransport) {
            $this->transport = $transport;
        } elseif ($this->httpEnabled) {
            $this->transport = new HttpInvoiceNinjaTransport(
                $config['base_url'],
                $config['api_prefix'],
                $config['token'],
                $config['timeout'],
                $config['retries']
            );
        } else {
            $this->transport = new MockInvoiceNinjaTransport();
        }
    }

    public function mode(): string
    {
        return $this->httpEnabled ? 'http' : 'mock';
    }

    /**
     * @param array{tax_id?: string, legal_name?: string, email?: list<string>} $criteria
     * @return array{status: string, reason: string, candidates: list<array<string, mixed>>}
     */
    public function search(array $criteria): array
    {
        $queries = [];
        $taxId = trim((string) ($criteria['tax_id'] ?? ''));
        if ($taxId !== '') {
            $canonical = Cuit::canonical($taxId);
            if ($canonical !== null) {
                $queries['tax_id'] = $canonical;
            } elseif (!Cuit::isCuitLike($taxId)) {
                $queries['tax_id'] = Cuit::normalize($taxId);
            }
        }

        $legalName = trim((string) ($criteria['legal_name'] ?? ''));
        if ($legalName !== '' && mb_strlen($legalName) <= 120) {
            $queries['legal_name'] = $legalName;
        }

        $emails = [];
        foreach (is_array($criteria['email'] ?? null) ? $criteria['email'] : [] as $email) {
            $email = strtolower(trim((string) $email));
            if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false && count($emails) < 3) {
                $emails[hash('sha256', $email)] = $email;
            }
        }

        $candidates = [];
        $criteriaUsed = [];
        foreach ($queries as $key => $value) {
            $response = $this->transport->get('/clients', [$key => $value]);
            if (!$response['ok']) {
                return [
                    'status' => 'error',
                    'reason' => (string) ($response['error'] ?? 'transport_error'),
                    'candidates' => [],
                ];
            }
            $criteriaUsed[] = $key === 'tax_id' ? 'tax_id' : 'legal_name';
            $this->collect($response['data'] ?? [], $candidates, $key);
        }

        foreach ($emails as $email) {
            $response = $this->transport->get('/clients', ['email' => $email]);
            if (!$response['ok']) {
                return [
                    'status' => 'error',
                    'reason' => (string) ($response['error'] ?? 'transport_error'),
                    'candidates' => [],
                ];
            }
            $criteriaUsed[] = 'contact_email';
            $this->collect($response['data'] ?? [], $candidates, 'contact');
        }

        return self::classify($candidates, array_values(array_unique($criteriaUsed)));
    }

    /**
     * @param array<string, array<string, mixed>> $candidates
     * @param list<string> $criteriaUsed
     * @return array{status: string, reason: string, candidates: list<array<string, mixed>>}
     */
    public static function classify(array $candidates, array $criteriaUsed): array
    {
        if ($candidates === []) {
            return ['status' => 'none', 'reason' => 'no_match', 'candidates' => []];
        }

        $list = array_values($candidates);
        if (count($list) > 1) {
            return ['status' => 'needs_review', 'reason' => 'multiple_candidates', 'candidates' => $list];
        }
        if ($criteriaUsed === ['contact_email']) {
            return ['status' => 'needs_review', 'reason' => 'email_only_match', 'candidates' => $list];
        }

        return ['status' => 'exact', 'reason' => 'exact_match', 'candidates' => $list];
    }

    /**
     * @param mixed $response
     * @param array<string, array<string, mixed>> $candidates
     */
    private function collect(mixed $response, array &$candidates, string $matchedBy): void
    {
        if (!is_array($response)) {
            return;
        }

        $rows = is_array($response['data'] ?? null) ? $response['data'] : $response;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $clientId = trim((string) ($row['id'] ?? ''));
            if ($clientId === '' || preg_match('/^[A-Za-z0-9_-]{1,64}$/', $clientId) !== 1) {
                continue;
            }
            if (!isset($candidates[$clientId])) {
                $candidates[$clientId] = [
                    'client_id' => $clientId,
                    'tax_id_candidate' => Cuit::matchingKey((string) ($row['tax_id_normalized'] ?? '')),
                    'legal_name_candidate' => mb_substr((string) ($row['legal_name'] ?? ''), 0, 120),
                    'matched_by' => $matchedBy,
                ];
            }
        }
    }
}
