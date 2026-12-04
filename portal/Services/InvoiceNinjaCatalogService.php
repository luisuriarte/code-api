<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Services;

use OrigenSalud\Portal\Config;

/**
 * Catálogo comercial de solo lectura para la Solicitud de Servicios (Etapa 10).
 *
 * Reglas cumplidas aquí:
 * - Invoice Ninja es la fuente de verdad de productos y precios.
 * - Solo GET: nunca crea clientes, contactos, presupuestos, facturas ni pagos.
 * - El token de prueba viaja solo en cabecera, nunca en URL, HTML, logs ni errores.
 * - Los importes se calculan en servidor y no se guardan en PostgreSQL.
 * - Sin datos de prueba hardcodeados: si no hay consulta habilitada, el catálogo
 *   está vacío y la vista lo informa con un mensaje honesto.
 */
final class InvoiceNinjaCatalogService
{
    private const CACHE_TTL = 300;
    private const EXCHANGE_RATE_TTL = 43200; // 12 horas (~60 req/mes en Open Exchange Rates)

    /** @var array{at: int, products: array<string, array<string, mixed>>, truncated: bool}|null */
    private static ?array $cache = null;

    /** @var array{at: int, base_currency: ?string, currencies: array<string, array{code: string, symbol: string, name: string, exchange_rate: ?float, precision: int}>}|null */
    private static ?array $currencyCache = null;

    /** Monedas principales ordenadas para mostrar primero en el selector. */
    private const PRIORITY_CURRENCIES = ['ARS', 'USD', 'EUR', 'BRL', 'CLP', 'UYU', 'MXN', 'COP', 'PEN', 'PYG', 'BOB', 'GBP'];

    /** Mapeo de tags de idioma del navegador/SO a código ISO de moneda. */
    private const LOCALE_TO_CURRENCY = [
        'es-ar' => 'ARS',
        'pt-br' => 'BRL',
        'en-us' => 'USD',
        'en-gb' => 'GBP',
        'es-cl' => 'CLP',
        'es-uy' => 'UYU',
        'es-mx' => 'MXN',
        'es-co' => 'COP',
        'es-pe' => 'PEN',
        'es-py' => 'PYG',
        'es-bo' => 'BOB',
        'es-cr' => 'CRC',
        'es-do' => 'DOP',
        'es-gt' => 'GTQ',
        'es-hn' => 'HNL',
        'es-ni' => 'NIO',
        'es-es' => 'EUR',
        'de-de' => 'EUR',
        'fr-fr' => 'EUR',
        'it-it' => 'EUR',
        'es' => 'ARS',
        'pt' => 'BRL',
        'en' => 'USD',
        'de' => 'EUR',
        'fr' => 'EUR',
        'it' => 'EUR',
    ];

    /** @var array<string, mixed> */
    private array $config;

    private bool $enabled;

    public function __construct()
    {
        $this->config = Config::invoiceNinja();
        $this->enabled = Config::invoiceNinjaHttpEnabled();
    }

    public function mode(): string
    {
        return $this->enabled ? 'http-test' : 'disabled';
    }

    public function available(): bool
    {
        return $this->enabled;
    }

    /** El catálogo mostró solo la primera página de Invoice Ninja. */
    public function catalogTruncated(): bool
    {
        return is_array(self::$cache) && (bool) (self::$cache['truncated'] ?? false);
    }

    /**
     * Productos publicados por Invoice Ninja, indexados por identificador opaco.
     *
     * Las claves opcionales (currency, periodicity, tax, billing) solo se
     * incluyen cuando la versión instalada las devuelve; nunca se inventan.
     *
     * @return array<string, array<string, mixed>>
     */
    public function products(): array
    {
        if (!$this->enabled) {
            return [];
        }

        $now = time();
        if (is_array(self::$cache) && $now - self::$cache['at'] < self::CACHE_TTL) {
            return self::$cache['products'];
        }

        $response = $this->get('/products', ['per_page' => (int) $this->config['catalog_limit']]);
        if (!$response['ok'] || !is_array($response['data'])) {
            return [];
        }

        $rows = $response['data']['data'] ?? $response['data'];
        if (!is_array($rows)) {
            return [];
        }

        $currencyMeta = $this->currencyInfo();
        $baseCurrency = $currencyMeta['base_currency'];

        $products = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '' || ($row['is_deleted'] ?? false) === true || ($row['is_active'] ?? true) === false) {
                continue;
            }

            $key = trim((string) ($row['product_key'] ?? ''));
            $notes = trim((string) ($row['notes'] ?? ''));
            $label = $notes;
            if ($label === '') {
                $label = $key;
            }
            if ($label === '') {
                $label = $id;
            }

            $price = $this->price($row['price'] ?? null);
            $detail = self::priceDetail($row);
            if (!isset($detail['currency']) && $baseCurrency !== null) {
                $detail['currency'] = $baseCurrency;
            }

            $products[$id] = array_merge([
                'id' => $id,
                'key' => $key,
                'label' => $label,
                // Descripción real del producto, tal como la informa Invoice
                // Ninja. null cuando no hay: nunca se rellena con texto propio.
                'notes' => $notes !== '' ? $notes : null,
                'price' => $price,
                'modality' => $price === null ? 'quote' : 'public',
            ], $detail);
        }

        self::$cache = [
            'at' => $now,
            'products' => $products,
            'truncated' => self::isTruncated($response['data'], count($rows)),
        ];

        return $products;
    }

    /**
     * Obtiene la moneda base global de la empresa (GET /companies) y el
     * catálogo de monedas con sus tasas exchange_rate (GET /statics).
     *
     * @return array{base_currency: ?string, currencies: array<string, array{code: string, symbol: string, name: string, exchange_rate: ?float, precision: int}>}
     */
    public function currencyInfo(): array
    {
        if (!$this->enabled) {
            return ['base_currency' => null, 'currencies' => []];
        }

        $now = time();
        if (is_array(self::$currencyCache) && $now - self::$currencyCache['at'] < self::CACHE_TTL) {
            return [
                'base_currency' => self::$currencyCache['base_currency'],
                'currencies' => self::$currencyCache['currencies'],
            ];
        }

        $baseCurrencyId = null;
        $compResp = $this->get('/companies', ['per_page' => 1]);
        if ($compResp['ok'] && is_array($compResp['data'])) {
            $compRows = $compResp['data']['data'] ?? $compResp['data'];
            if (is_array($compRows) && isset($compRows[0]) && is_array($compRows[0])) {
                $cid = trim((string) ($compRows[0]['settings']['currency_id'] ?? ''));
                if ($cid !== '') {
                    $baseCurrencyId = $cid;
                }
            }
        }

        $currencies = [];
        $baseCurrencyCode = null;
        $openExchangeRates = $this->openExchangeRates();

        $staticsResp = $this->get('/statics');
        if ($staticsResp['ok'] && is_array($staticsResp['data'])) {
            $rawCurrencies = $staticsResp['data']['currencies']
                ?? $staticsResp['data']['data']['currencies']
                ?? [];
            if (is_array($rawCurrencies)) {
                foreach ($rawCurrencies as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $code = strtoupper(trim((string) ($row['code'] ?? '')));
                    if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
                        continue;
                    }
                    $idStr = trim((string) ($row['id'] ?? ''));

                    $rate = null;
                    if (isset($openExchangeRates[$code]) && $openExchangeRates[$code] > 0.0) {
                        $rate = $openExchangeRates[$code];
                    } elseif (isset($row['exchange_rate']) && is_numeric($row['exchange_rate'])) {
                        $inRate = (float) $row['exchange_rate'];
                        // Invoice Ninja pone exchange_rate=1 como placeholder en monedas sin tasa real;
                        // solo aceptar 1.0 si la moneda es USD.
                        if ($inRate > 0.0 && ($code === 'USD' || abs($inRate - 1.0) > 0.000001)) {
                            $rate = $inRate;
                        }
                    }

                    $precision = isset($row['precision']) && is_numeric($row['precision'])
                        ? max(0, min(4, (int) $row['precision']))
                        : 2;

                    $currencies[$code] = [
                        'code' => $code,
                        'symbol' => trim((string) ($row['symbol'] ?? $code)),
                        'name' => trim((string) ($row['name'] ?? $code)),
                        'exchange_rate' => $rate,
                        'precision' => $precision,
                    ];

                    if ($baseCurrencyId !== null && $idStr === $baseCurrencyId) {
                        $baseCurrencyCode = $code;
                    }
                }
            }
        }

        self::$currencyCache = [
            'at' => $now,
            'base_currency' => $baseCurrencyCode,
            'currencies' => $currencies,
        ];

        return [
            'base_currency' => $baseCurrencyCode,
            'currencies' => $currencies,
        ];
    }

    /**
     * Lista de monedas disponibles para mostrar en el selector (la moneda base
     * y aquellas que tienen tasa exchange_rate > 0 en Invoice Ninja).
     *
     * @return list<array{code: string, symbol: string, name: string, exchange_rate: ?float, precision: int}>
     */
    public function availableDisplayCurrencies(): array
    {
        $info = $this->currencyInfo();
        $base = $info['base_currency'];
        $all = $info['currencies'];
        $baseHasRate = $base !== null && isset($all[$base]) && $all[$base]['exchange_rate'] !== null;

        $eligible = [];
        foreach ($all as $code => $item) {
            if ($code === $base || ($baseHasRate && $item['exchange_rate'] !== null)) {
                $eligible[$code] = $item;
            }
        }

        $ordered = [];
        foreach (self::PRIORITY_CURRENCIES as $code) {
            if (isset($eligible[$code])) {
                $ordered[] = $eligible[$code];
                unset($eligible[$code]);
            }
        }
        ksort($eligible);
        foreach ($eligible as $item) {
            $ordered[] = $item;
        }

        return $ordered;
    }

    /**
     * Resuelve la moneda a mostrar:
     * 1) Selección manual explícita (?currency= o cookie),
     * 2) Navegador / SO (Accept-Language),
     * 3) Locale del portal,
     * 4) Moneda base de Invoice Ninja.
     */
    public function resolvePreferredCurrency(?string $requestedCode, string $locale, ?string $acceptLanguage): ?string
    {
        $info = $this->currencyInfo();
        $base = $info['base_currency'];
        $available = [];
        foreach ($this->availableDisplayCurrencies() as $item) {
            $available[$item['code']] = true;
        }

        if ($available === []) {
            return $base;
        }

        if ($requestedCode !== null) {
            $candidate = strtoupper(trim($requestedCode));
            if (isset($available[$candidate])) {
                return $candidate;
            }
        }

        foreach (self::parseAcceptLanguageTags($acceptLanguage) as $tag) {
            $mapped = self::LOCALE_TO_CURRENCY[$tag] ?? null;
            if ($mapped !== null && isset($available[$mapped])) {
                return $mapped;
            }
        }

        $localeMapped = self::LOCALE_TO_CURRENCY[strtolower(trim($locale))] ?? null;
        if ($localeMapped !== null && isset($available[$localeMapped])) {
            return $localeMapped;
        }

        return $base;
    }

    /**
     * Convierte un importe usando las tasas exchange_rate (respecto a USD) de
     * Invoice Ninja. Devuelve null si falta alguna tasa.
     */
    public function convertAmount(float $amount, string $fromCode, string $toCode): ?float
    {
        $fromCode = strtoupper(trim($fromCode));
        $toCode = strtoupper(trim($toCode));
        if ($fromCode === $toCode) {
            return $amount;
        }

        $currencies = $this->currencyInfo()['currencies'];
        $fromRate = $currencies[$fromCode]['exchange_rate'] ?? null;
        $toRate = $currencies[$toCode]['exchange_rate'] ?? null;
        if ($fromRate === null || $toRate === null || $fromRate <= 0.0 || $toRate <= 0.0) {
            return null;
        }

        $precision = $currencies[$toCode]['precision'] ?? 2;

        return round(($amount / $fromRate) * $toRate, $precision);
    }

    /**
     * Consulta Open Exchange Rates (base USD) usando OPENEXCHANGE_APP_ID del .env,
     * con caché en disco de 12 horas en var/openexchange_rates.json.
     *
     * @return array<string, float>
     */
    private function openExchangeRates(): array
    {
        $appId = trim((string) env('OPENEXCHANGE_APP_ID', ''));
        if ($appId === '') {
            return [];
        }

        $cacheFile = dirname(__DIR__, 2) . '/var/openexchange_rates.json';
        $now = time();

        if (is_file($cacheFile) && is_readable($cacheFile)) {
            $raw = @file_get_contents($cacheFile);
            if (is_string($raw) && $raw !== '') {
                $cached = json_decode($raw, true);
                if (is_array($cached)
                    && isset($cached['fetched_at'], $cached['rates'])
                    && is_int($cached['fetched_at'])
                    && ($now - $cached['fetched_at']) < self::EXCHANGE_RATE_TTL
                    && is_array($cached['rates'])
                ) {
                    $rates = [];
                    foreach ($cached['rates'] as $code => $val) {
                        if (is_string($code) && is_numeric($val) && (float) $val > 0.0) {
                            $rates[strtoupper($code)] = (float) $val;
                        }
                    }
                    if ($rates !== []) {
                        return $rates;
                    }
                }
            }
        }

        $url = 'https://openexchangerates.org/api/latest.json?app_id=' . rawurlencode($appId);
        $response = HttpClient::request('GET', $url, ['Accept: application/json'], null, 5);
        if (!$response['ok'] || !str_contains(strtolower($response['content_type']), 'json')) {
            return [];
        }

        try {
            $decoded = json_decode($response['body'], true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        if (!is_array($decoded) || !isset($decoded['rates']) || !is_array($decoded['rates'])) {
            return [];
        }

        $rates = ['USD' => 1.0];
        foreach ($decoded['rates'] as $code => $val) {
            if (is_string($code) && preg_match('/^[A-Z]{3}$/', strtoupper($code)) === 1 && is_numeric($val) && (float) $val > 0.0) {
                $rates[strtoupper($code)] = (float) $val;
            }
        }

        $varDir = dirname($cacheFile);
        if ((is_dir($varDir) && is_writable($varDir)) || (!is_dir($varDir) && @mkdir($varDir, 0775, true))) {
            @file_put_contents(
                $cacheFile,
                json_encode(['fetched_at' => $now, 'base' => 'USD', 'rates' => $rates], JSON_UNESCAPED_SLASHES),
                LOCK_EX
            );
        }

        return $rates;
    }

    /** @return list<string> */
    private static function parseAcceptLanguageTags(?string $header): array
    {
        if (!is_string($header) || trim($header) === '') {
            return [];
        }

        $ranked = [];
        foreach (explode(',', $header) as $idx => $part) {
            $segments = explode(';', trim($part));
            $tag = strtolower(str_replace('_', '-', trim($segments[0])));
            if ($tag === '' || $tag === '*') {
                continue;
            }
            $q = 1.0;
            for ($i = 1, $n = count($segments); $i < $n; $i++) {
                if (preg_match('/^\s*q\s*=\s*([0-9.]+)\s*$/i', $segments[$i], $m) === 1) {
                    $q = (float) $m[1];
                }
            }
            if ($q > 0.0) {
                $ranked[] = ['tag' => $tag, 'q' => $q, 'idx' => $idx];
            }
        }

        usort($ranked, static fn (array $a, array $b): int => ($b['q'] <=> $a['q']) ?: ($a['idx'] <=> $b['idx']));

        $tags = [];
        foreach ($ranked as $item) {
            $tags[] = $item['tag'];
            if (str_contains($item['tag'], '-')) {
                $tags[] = explode('-', $item['tag'], 2)[0];
            }
        }

        return array_values(array_unique($tags));
    }

    /**
     * Busca coincidencias comerciales para evitar clientes duplicados.
     * Nunca crea nada: solo informa si hay 0, 1 o varias coincidencias.
     *
     * @return array{status: string, matches: int}
     */
    public function findClients(string $taxId, string $legalName, string $email): array
    {
        if (!$this->enabled) {
            return ['status' => 'unavailable', 'matches' => 0];
        }

        // Los filtros /clients no fueron validados contra la versión instalada:
        // no se clasifican clientes y toda solicitud pasa a revisión humana.
        if (!Config::invoiceNinjaClientMatchingEnabled()) {
            return ['status' => 'not_checked', 'matches' => 0];
        }

        $query = [];
        if ($taxId !== '') {
            $query['tax_id'] = $taxId;
        }
        if ($legalName !== '') {
            $query['legal_name'] = $legalName;
        }
        if ($email !== '') {
            $query['email'] = $email;
        }
        if ($query === []) {
            return ['status' => 'none', 'matches' => 0];
        }

        $response = $this->get('/clients', $query);
        if (!$response['ok'] || !is_array($response['data'])) {
            return ['status' => 'unavailable', 'matches' => 0];
        }

        $rows = $response['data']['data'] ?? $response['data'];
        if (!is_array($rows)) {
            return ['status' => 'unavailable', 'matches' => 0];
        }

        $matches = count($rows);
        if ($matches === 0) {
            return ['status' => 'none', 'matches' => 0];
        }

        return ['status' => $matches === 1 ? 'exact' : 'ambiguous', 'matches' => $matches];
    }

    /** @return array{ok: bool, status: int, data: ?array<string, mixed>, error: ?string} */
    private function get(string $path, array $query = []): array
    {
        if (!str_starts_with($path, '/') || str_contains($path, '://') || str_contains($path, '\\')) {
            return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'invalid_path'];
        }

        $url = (string) $this->config['base_url'] . (string) $this->config['api_prefix'] . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $attempts = 0;
        $retries = (int) $this->config['retries'];
        $lastStatus = 0;

        do {
            $attempts++;
            $response = HttpClient::request(
                'GET',
                $url,
                [
                    'Accept: application/json',
                    'X-Api-Token: ' . (string) $this->config['token'],
                ],
                null,
                (int) $this->config['timeout']
            );
            $lastStatus = $response['status'];

            if ($response['ok']) {
                break;
            }
        } while ($attempts <= $retries && in_array($response['status'], [429, 500, 502, 503, 504], true));

        if (!$response['ok']) {
            return [
                'ok' => false,
                'status' => $lastStatus,
                'data' => null,
                'error' => is_string($response['error'] ?? null) ? $response['error'] : 'http_error_status',
            ];
        }

        if (!str_contains(strtolower($response['content_type']), 'json')) {
            return ['ok' => false, 'status' => $lastStatus, 'data' => null, 'error' => 'unexpected_content_type'];
        }

        try {
            $decoded = json_decode($response['body'], true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return ['ok' => false, 'status' => $lastStatus, 'data' => null, 'error' => 'invalid_json'];
        }

        if (!is_array($decoded)) {
            return ['ok' => false, 'status' => $lastStatus, 'data' => null, 'error' => 'invalid_json_shape'];
        }

        return ['ok' => true, 'status' => $lastStatus, 'data' => $decoded, 'error' => null];
    }

    /**
     * Extrae solo los atributos comerciales que Invoice Ninja realmente envía.
     *
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    private static function priceDetail(array $row): array
    {
        $detail = [];

        $currency = self::firstString($row, ['currency_code', 'currency']);
        if ($currency !== null && preg_match('/^[A-Z]{3}$/', $currency) === 1) {
            $detail['currency'] = $currency;
        }

        $periodicity = self::firstString($row, ['frequency', 'billing_frequency', 'interval']);
        if ($periodicity !== null && preg_match('/^[\p{L}\p{N} _-]{1,40}$/u', $periodicity) === 1) {
            $detail['periodicity'] = $periodicity;
        }

        $taxName = self::firstString($row, ['tax_name1']);
        $taxRate = $row['tax_rate1'] ?? null;
        if ($taxName !== null && (is_int($taxRate) || is_float($taxRate) || is_string($taxRate))) {
            $rate = trim((string) $taxRate);
            if (is_numeric($rate) && (float) $rate > 0) {
                $detail['tax'] = $taxName . ' ' . rtrim(rtrim($rate, '0'), '.') . '%';
            }
        }

        foreach (['is_recurring', 'recurring'] as $key) {
            if (array_key_exists($key, $row) && is_bool($row[$key])) {
                $detail['billing'] = $row[$key] ? 'recurring' : 'one_time';
                break;
            }
        }

        return $detail;
    }

    /** @param array<string, mixed> $row @return list<string> */
    private static function firstString(array $row, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && is_string($row[$key]) && trim($row[$key]) !== '') {
                return trim($row[$key]);
            }
        }

        return null;
    }

    /** Compare el total informado por Invoice Ninja con las filas mostradas. */
    private static function isTruncated(array $data, int $shown): bool
    {
        $meta = $data['meta'] ?? $data;
        if (!is_array($meta)) {
            return false;
        }

        if (isset($meta['pagination']) && is_array($meta['pagination'])) {
            $meta = $meta['pagination'];
        }

        foreach (['total', 'total_results'] as $key) {
            if (isset($meta[$key]) && is_numeric($meta[$key])) {
                return (int) $meta[$key] > $shown;
            }
        }

        return false;
    }

    private function price(mixed $raw): ?float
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
}
