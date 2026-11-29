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
     * @param array{tax_id?: string, legal_name?: string, number?: string, email?: list<string>} $criteria
     * @return array{status: string, reason: string, candidates: list<array<string, mixed>>}
     */
    public function search(array $criteria): array
    {
        /** @var list<array{param: string, value: string, criterion: string, matched_by: string}> $queries */
        $queries = [];

        $taxId = trim((string) ($criteria['tax_id'] ?? ''));
        if ($taxId !== '') {
            foreach ($this->taxQueryValues($taxId) as $value) {
                // El identificador externo puede estar en id_number o en
                // vat_number. La instalación validada usa vat_number para el CUIT.
                foreach (['id_number', 'vat_number'] as $param) {
                    $queries[] = [
                        'param' => $param,
                        'value' => $value,
                        'criterion' => 'tax_id',
                        'matched_by' => 'tax_id',
                    ];
                }
            }
        }

        $legalName = trim((string) ($criteria['legal_name'] ?? ''));
        if ($legalName !== '' && mb_strlen($legalName) <= 120) {
            $queries[] = [
                'param' => 'name',
                'value' => $legalName,
                'criterion' => 'legal_name',
                'matched_by' => 'legal_name',
            ];
        }

        $number = trim((string) ($criteria['number'] ?? ''));
        if ($number !== '' && mb_strlen($number) <= 64) {
            $queries[] = [
                'param' => 'number',
                'value' => $number,
                'criterion' => 'number',
                'matched_by' => 'number',
            ];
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
        foreach ($queries as $query) {
            $response = $this->transport->get('/clients', [$query['param'] => $query['value']]);
            if (!$response['ok']) {
                return [
                    'status' => 'error',
                    'reason' => (string) ($response['error'] ?? 'transport_error'),
                    'candidates' => [],
                ];
            }
            $criteriaUsed[] = $query['criterion'];
            $this->collect($response['data'] ?? [], $candidates, $query['matched_by']);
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
     * Formatos con los que un tenant puede guardar el identificador fiscal.
     *
     * @return list<string>
     */
    private function taxQueryValues(string $taxId): array
    {
        $values = [];
        $add = static function (string $value) use (&$values): void {
            if ($value !== '' && !in_array($value, $values, true)) {
                $values[] = $value;
            }
        };

        $add($taxId);
        $canonical = Cuit::canonical($taxId);
        if ($canonical !== null) {
            $add($canonical);
            $add(
                substr($canonical, 0, 2) . '-'
                . substr($canonical, 2, 8) . '-'
                . substr($canonical, 10)
            );

            return $values;
        }
        if (!Cuit::isCuitLike($taxId)) {
            $add(Cuit::normalize($taxId));
        }

        return $values;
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
                $taxValue = trim((string) ($row['vat_number'] ?? ''));
                if ($taxValue === '') {
                    $taxValue = (string) ($row['id_number'] ?? '');
                }
                $candidates[$clientId] = [
                    'client_id' => $clientId,
                    'tax_id_candidate' => Cuit::matchingKey($taxValue),
                    'legal_name_candidate' => mb_substr(
                        trim((string) ($row['name'] ?? $row['display_name'] ?? '')),
                        0,
                        120
                    ),
                    'number_candidate' => mb_substr(trim((string) ($row['number'] ?? '')), 0, 64),
                    'matched_by' => $matchedBy,
                ];
            }
        }
    }
}
