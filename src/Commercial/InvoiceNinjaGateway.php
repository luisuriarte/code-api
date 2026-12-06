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
 * productos, cotizaciones, facturas, pagos ni suscripciones: el alta de
 * clientes de I1 vive en InvoiceNinjaClientProvisioner, detrás de la bandera
 * INVOICE_NINJA_WRITE_ENABLED. El correo se usa solo como complemento: nunca
 * basta para identificar una organización.
 */
final class InvoiceNinjaGateway
{
    private InvoiceNinjaTransport $transport;

    public function __construct(?InvoiceNinjaTransport $transport = null)
    {
        // Con un transporte inyectado no se lee configuración: las pruebas
        // construyen el gateway sin variables de entorno.
        if ($transport instanceof InvoiceNinjaTransport) {
            $this->transport = $transport;

            return;
        }

        $config = Config::invoiceNinja();
        $this->transport = Config::invoiceNinjaHttpEnabled()
            ? new HttpInvoiceNinjaTransport(
                $config['base_url'],
                $config['api_prefix'],
                $config['token'],
                $config['timeout'],
                $config['retries']
            )
            : new MockInvoiceNinjaTransport();
    }

    public function mode(): string
    {
        return $this->transport instanceof HttpInvoiceNinjaTransport ? 'http' : 'mock';
    }

    /**
     * Productos publicados, indexados por product_key (solo lectura).
     *
     * Devuelve únicamente atributos que Invoice Ninja informa: descripción,
     * precio y moneda. Sin consulta posible devuelve una lista vacía: nunca
     * se completa con valores propios ni se convierte moneda.
     *
     * @return array<string, array<string, mixed>>
     */
    public function productsByKey(): array
    {
        $response = $this->transport->get('/products', ['per_page' => 100]);
        if (!$response['ok'] || !is_array($response['data'])) {
            return [];
        }

        $rows = $response['data']['data'] ?? $response['data'];
        if (!is_array($rows)) {
            return [];
        }

        $products = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $key = trim((string) ($row['product_key'] ?? ''));
            if ($key === '' || ($row['is_deleted'] ?? false) === true || ($row['is_active'] ?? true) === false) {
                continue;
            }

            $currency = trim((string) ($row['currency_code'] ?? $row['currency'] ?? ''));
            $products[$key] = [
                'key' => $key,
                'notes' => trim((string) ($row['notes'] ?? '')),
                'price' => self::priceValue($row['price'] ?? null),
                'currency' => preg_match('/^[A-Z]{3}$/', $currency) === 1 ? $currency : null,
            ];
        }

        return $products;
    }

    /**
     * Resuelve el acceso al portal de facturación de un cliente vinculado.
     *
     * La URL passwordless (contact_key) solo se devuelve cuando la empresa no
     * exige usuario y contraseña. Si los exige, no se expone la credencial y
     * se informa `password_required` para que el portal explique el paso.
     *
     * @return array{url: string|null, password_required: bool}
     */
    public function clientPortalAccess(
        string $clientId,
        ?string $preferredEmail = null,
        ?string $baseUrl = null
    ): array {
        $client = $this->fetchClient($clientId);
        if ($client === null) {
            return ['url' => null, 'password_required' => false];
        }

        $companyId = trim((string) ($client['company_id'] ?? ''));
        if ($this->clientPortalPasswordRequired($companyId !== '' ? $companyId : null) === true) {
            return ['url' => null, 'password_required' => true];
        }

        return [
            'url' => $this->buildClientPortalUrl($client, $preferredEmail, $baseUrl),
            'password_required' => false,
        ];
    }

    /**
     * Obtiene la URL de acceso directo (magic link por contact_key) al portal
     * de clientes de Invoice Ninja para un cliente vinculado (solo GET).
     */
    public function clientPortalUrl(
        string $clientId,
        ?string $preferredEmail = null,
        ?string $baseUrl = null
    ): ?string {
        $client = $this->fetchClient($clientId);
        if ($client === null) {
            return null;
        }

        return $this->buildClientPortalUrl($client, $preferredEmail, $baseUrl);
    }

    /**
     * Indica si la empresa exige usuario y contraseña en el portal de clientes.
     *
     * Invoice Ninja desactiva el acceso por contact_key cuando la empresa
     * activa `enable_client_portal_password`. Devuelve null si no se puede
     * determinar (error de red o empresa no encontrada).
     */
    public function clientPortalPasswordRequired(?string $companyId = null): ?bool
    {
        $response = $this->transport->get('/companies', ['per_page' => 100]);
        if (!$response['ok'] || !is_array($response['data'])) {
            return null;
        }

        $companies = $response['data']['data'] ?? $response['data'];
        if (!is_array($companies)) {
            return null;
        }

        $companyId = $companyId !== null ? trim($companyId) : '';
        $found = false;

        foreach ($companies as $company) {
            if (!is_array($company)) {
                continue;
            }
            if ($companyId !== '' && (string) ($company['id'] ?? '') !== $companyId) {
                continue;
            }

            $settings = $company['settings'] ?? [];
            if (is_string($settings)) {
                $decoded = json_decode($settings, true);
                $settings = is_array($decoded) ? $decoded : [];
            }
            if (!is_array($settings)) {
                continue;
            }

            $found = true;
            if (filter_var($settings['enable_client_portal_password'] ?? false, FILTER_VALIDATE_BOOL)) {
                return true;
            }
        }

        return $found ? false : null;
    }

    /** @return array<string, mixed>|null */
    private function fetchClient(string $clientId): ?array
    {
        $clientId = trim($clientId);
        if ($clientId === '' || preg_match('/^[A-Za-z0-9_-]{1,64}$/', $clientId) !== 1) {
            return null;
        }

        $response = $this->transport->get('/clients/' . rawurlencode($clientId));
        if (!$response['ok'] || !is_array($response['data'])) {
            return null;
        }

        $client = $response['data']['data'] ?? $response['data'];
        if (!is_array($client) || ($client['is_deleted'] ?? false) === true) {
            return null;
        }

        return $client;
    }

    /**
     * @param array<string, mixed> $client
     */
    private function buildClientPortalUrl(
        array $client,
        ?string $preferredEmail,
        ?string $baseUrl
    ): ?string {
        $contacts = $client['contacts'] ?? [];
        if (!is_array($contacts) || $contacts === []) {
            return null;
        }

        $preferredEmail = $preferredEmail !== null ? mb_strtolower(trim($preferredEmail)) : '';
        $fallbackPrimary = null;
        $fallbackAny = null;
        $selected = null;

        foreach ($contacts as $contact) {
            if (!is_array($contact) || ($contact['is_deleted'] ?? false) === true) {
                continue;
            }
            $hasKeyOrLink = trim((string) ($contact['contact_key'] ?? '')) !== ''
                || trim((string) ($contact['link'] ?? '')) !== '';
            if (!$hasKeyOrLink) {
                continue;
            }

            $contactEmail = mb_strtolower(trim((string) ($contact['email'] ?? '')));
            if ($preferredEmail !== '' && $contactEmail === $preferredEmail) {
                $selected = $contact;
                break;
            }
            if ($fallbackPrimary === null && ($contact['is_primary'] ?? false) === true) {
                $fallbackPrimary = $contact;
            }
            if ($fallbackAny === null) {
                $fallbackAny = $contact;
            }
        }

        $chosen = $selected ?? $fallbackPrimary ?? $fallbackAny;
        if ($chosen === null) {
            return null;
        }

        $baseUrl = $baseUrl !== null && trim($baseUrl) !== ''
            ? rtrim(trim($baseUrl), '/')
            : rtrim((string) Config::invoiceNinja()['base_url'], '/');

        $directLink = trim((string) ($chosen['link'] ?? ''));
        if ($directLink !== '' && filter_var($directLink, FILTER_VALIDATE_URL) !== false) {
            $baseHost = parse_url($baseUrl, PHP_URL_HOST);
            $linkHost = parse_url($directLink, PHP_URL_HOST);
            $linkScheme = parse_url($directLink, PHP_URL_SCHEME);
            if ($linkScheme === 'https' && is_string($baseHost) && $linkHost === $baseHost) {
                return $directLink;
            }
        }

        $contactKey = trim((string) ($chosen['contact_key'] ?? ''));
        if ($contactKey !== '' && preg_match('/^[A-Za-z0-9_-]{8,128}$/', $contactKey) === 1 && $baseUrl !== '') {
            return $baseUrl . '/client/key_login/' . rawurlencode($contactKey);
        }

        return null;
    }

    /** Precio tal como llega de Invoice Ninja; null cuando no está informado. */
    private static function priceValue(mixed $raw): ?float
    {
        if (is_int($raw) || is_float($raw)) {
            $value = (float) $raw;
        } elseif (is_string($raw) && is_numeric(trim($raw))) {
            $value = (float) trim($raw);
        } else {
            return null;
        }

        return $value > 0 ? round($value, 2) : null;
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
