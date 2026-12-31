<?php

declare(strict_types=1);

namespace OrigenSalud\CustomerPortal;

/**
 * Configuración del portal de clientes.
 *
 * Todos los valores sensibles se leen del entorno. Los defaults son
 * placeholders de prueba: nunca habilitan una conexión real ni envían correo.
 */
final class Config
{
    public static function baseUrl(): string
    {
        $base = rtrim(trim((string) env('PORTAL_CUSTOMER_BASE_URL', 'https://portal-clientes.test.example.invalid')), '/');

        return $base === '' ? 'https://portal-clientes.test.example.invalid' : $base;
    }

    /** @return array{dsn: string, user: string, pass: string, timeout: int} */
    public static function database(): array
    {
        return [
            'dsn' => (string) env('PORTAL_CUSTOMER_DB_DSN', ''),
            'user' => (string) env('PORTAL_CUSTOMER_DB_USER', 'origen_customer'),
            'pass' => (string) env('PORTAL_CUSTOMER_DB_PASS', ''),
            'timeout' => (int) env('PORTAL_CUSTOMER_DB_STATEMENT_TIMEOUT', '3'),
        ];
    }

    /**
     * Indica si la petición llegó por TLS. `X-Forwarded-Proto` solo se acepta
     * cuando REMOTE_ADDR figura en la lista explícita de proxies de confianza;
     * una cabecera enviada por un cliente nunca puede activar la guardia.
     */
    public static function isSecureRequest(): bool
    {
        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off') {
            return true;
        }

        if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) !== 'https') {
            return false;
        }

        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if ($remote === '') {
            return false;
        }

        $trusted = array_filter(array_map(
            'trim',
            explode(',', (string) env('PORTAL_CUSTOMER_TRUSTED_PROXY_IPS', ''))
        ), static fn (string $value): bool => $value !== '');

        foreach ($trusted as $candidate) {
            if ($candidate === $remote
                || (str_contains($candidate, '/') && self::ipInCidr($remote, $candidate))) {
                return true;
            }
        }

        return false;
    }

    /** Comparación IPv4 simple para listas de proxy en CIDR. */
    private static function ipInCidr(string $ip, string $cidr): bool
    {
        [$network, $bits] = array_pad(explode('/', $cidr, 2), 2, '32');
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false
            || filter_var($network, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }

        $mask = 0xFFFFFFFF << (32 - max(0, min(32, (int) $bits)));

        return (ip2long($ip) & $mask) === (ip2long($network) & $mask);
    }

    /**
     * @return array{
     *     password_pepper: string,
     *     token_pepper: string,
     *     session_ttl: int,
     *     login_limit: int,
     *     login_window: int,
     *     lock_minutes: int,
     *     reset_ttl: int,
     *     invite_ttl: int,
     *     require_https: bool
     * }
     */
    public static function auth(): array
    {
        return [
            'password_pepper' => (string) env('PORTAL_CUSTOMER_PASSWORD_PEPPER', ''),
            'token_pepper' => (string) env('PORTAL_CUSTOMER_TOKEN_PEPPER', ''),
            'session_ttl' => (int) env('PORTAL_CUSTOMER_SESSION_TTL', '43200'),
            'login_limit' => (int) env('PORTAL_CUSTOMER_LOGIN_LIMIT', '5'),
            'login_window' => (int) env('PORTAL_CUSTOMER_LOGIN_WINDOW', '900'),
            'lock_minutes' => (int) env('PORTAL_CUSTOMER_LOCK_MINUTES', '15'),
            'reset_ttl' => (int) env('PORTAL_CUSTOMER_RESET_TTL', '3600'),
            'invite_ttl' => (int) env('PORTAL_CUSTOMER_INVITE_TTL', '604800'),
            'require_https' => filter_var(env('PORTAL_CUSTOMER_REQUIRE_HTTPS', true), FILTER_VALIDATE_BOOL),
        ];
    }

    /**
     * Integración con Invoice Ninja (Etapa 6).
     *
     * El modo por defecto es `mock`: no realiza ninguna llamada HTTP.
     * Para consultar la instancia designada como de prueba se requieren tres
     * condiciones simultáneas: modo `http`, el opt-in explícito de llamadas de
     * prueba y un token de prueba configurado. El token real está prohibido por
     * el acta de autorización y nunca se registra ni se expone.
     *
     * @return array{
     *     mode: string,
     *     base_url: string,
     *     api_prefix: string,
     *     token: string,
     *     allow_test_calls: bool,
     *     timeout: int,
     *     retries: int
     * }
     */
    public static function invoiceNinja(): array
    {
        $mode = strtolower(trim((string) env('PORTAL_CUSTOMER_IN_MODE', 'mock')));
        if (!in_array($mode, ['mock', 'http'], true)) {
            $mode = 'mock';
        }

        $baseUrl = rtrim(trim((string) env(
            'PORTAL_CUSTOMER_IN_BASE_URL',
            'https://gestion.uriarte.ar'
        )), '/');
        if ($baseUrl === '' || !str_starts_with($baseUrl, 'https://')) {
            $baseUrl = 'https://gestion.uriarte.ar';
        }

        $prefix = trim((string) env('PORTAL_CUSTOMER_IN_API_PREFIX', '/api/v1'));
        if ($prefix === '' || !str_starts_with($prefix, '/')) {
            $prefix = '/api/v1';
        }

        $allow = filter_var(env('PORTAL_CUSTOMER_IN_ALLOW_TEST_CALLS', false), FILTER_VALIDATE_BOOL);
        $token = (string) env('PORTAL_CUSTOMER_IN_TOKEN', '');

        return [
            'mode' => $mode,
            'base_url' => $baseUrl,
            'api_prefix' => rtrim($prefix, '/'),
            'token' => $token,
            'allow_test_calls' => $allow,
            'timeout' => max(1, min(30, (int) env('PORTAL_CUSTOMER_IN_TIMEOUT', '8'))),
            'retries' => max(0, min(2, (int) env('PORTAL_CUSTOMER_IN_RETRIES', '1'))),
        ];
    }

    /** Indica si están dadas las tres condiciones para una llamada HTTP de prueba. */
    public static function invoiceNinjaHttpEnabled(): bool
    {
        $config = self::invoiceNinja();

        return $config['mode'] === 'http'
            && $config['allow_test_calls'] === true
            && $config['token'] !== '';
    }

    /**
     * Escrituras comerciales hacia Invoice Ninja (I1).
     *
     * Fail closed: sin `INVOICE_NINJA_WRITE_ENABLED` no se escribe nada, ni
     * siquiera se consulta el catálogo. Además requiere las mismas condiciones
     * de llamada HTTP que la lectura, de modo que el alta de clientes nunca
     * ocurre en modo mock ni sin token.
     */
    public static function invoiceNinjaWriteEnabled(): bool
    {
        if (!filter_var(env('INVOICE_NINJA_WRITE_ENABLED', false), FILTER_VALIDATE_BOOL)) {
            return false;
        }

        return self::invoiceNinjaHttpEnabled();
    }

    /**
     * Conexión operativa de la Etapa 8 (Opción A): servicio de servidor que
     * escribe solo en public.api_clients. Vacía por defecto: sin credenciales
     * configuradas el self-service queda deshabilitado. Ningún valor viaja al
     * navegador, a logs ni a repositorio; solo se configura en .env del VPS.
     *
     * @return array{dsn: string, user: string, pass: string, timeout: int}
     */
    public static function apiCredentials(): array
    {
        return [
            'dsn' => (string) env('PORTAL_CUSTOMER_CREDENTIAL_DB_DSN', ''),
            'user' => (string) env('PORTAL_CUSTOMER_CREDENTIAL_DB_USER', ''),
            'pass' => (string) env('PORTAL_CUSTOMER_CREDENTIAL_DB_PASS', ''),
            'timeout' => (int) env('PORTAL_CUSTOMER_CREDENTIAL_DB_STATEMENT_TIMEOUT', '3'),
        ];
    }

    /**
     * URL del portal nativo de facturación (Etapa 9). Vacía por defecto:
     * la vista informa que el enlace no está configurado. Solo https.
     */
    public static function billingPortalUrl(): ?string
    {
        return self::externalPortalUrl('PORTAL_CUSTOMER_BILLING_URL');
    }

    /**
     * URL del portal de soporte para clientes (módulo End-User Portal de
     * FreeScout). Vacía o deshabilitada por defecto: sin el módulo instalado
     * no se publica un enlace que solo abre el acceso del personal. Solo https.
     */
    public static function supportPortalUrl(): ?string
    {
        if (!self::supportEndUserPortalEnabled()) {
            return null;
        }

        return self::externalPortalUrl('PORTAL_CUSTOMER_SUPPORT_URL');
    }

    /** El módulo End-User Portal de FreeScout debe habilitarse explícitamente. */
    public static function supportEndUserPortalEnabled(): bool
    {
        return filter_var(env('PORTAL_CUSTOMER_SUPPORT_END_USER_PORTAL', false), FILTER_VALIDATE_BOOL);
    }

    /**
     * Configuración de la API de FreeScout (módulo API & Webhooks) para tickets embebidos.
     *
     * @return array{enabled: bool, url: string, api_key: string, mailbox_id: int}
     */
    public static function freeScout(): array
    {
        $url = self::externalPortalUrl('FREESCOUT_API_URL') ?? '';
        // El servicio agrega /api/... a cada llamada; tolerar que el .env
        // incluya el sufijo /api evita URLs del tipo /api/api/customers.
        $url = preg_replace('#/api$#', '', $url) ?? $url;
        $apiKey = trim((string) env('FREESCOUT_API_KEY', ''));
        $mailboxId = max(0, (int) env('FREESCOUT_MAILBOX_ID', 0));

        return [
            'enabled' => $url !== '' && $apiKey !== '' && $mailboxId > 0,
            'url' => $url,
            'api_key' => $apiKey,
            'mailbox_id' => $mailboxId,
        ];
    }

    /**
     * Configuración del puente SSO hacia el módulo OrigenSaludSso de FreeScout.
     *
     * @return array{enabled: bool, base_url: string, audience: string, shared_secret: string, ticket_ttl: int}
     */
    public static function freeScoutSso(): array
    {
        $enabledFlag = filter_var(env('FREESCOUT_SSO_ENABLED', false), FILTER_VALIDATE_BOOL);
        $baseUrl = self::externalPortalUrl('FREESCOUT_SSO_BASE_URL') ?? '';
        $audience = trim((string) env('FREESCOUT_SSO_AUDIENCE', 'freescout-soporte'));
        $secret = trim((string) env('FREESCOUT_SSO_SHARED_SECRET', ''));
        $ttl = (int) env('FREESCOUT_SSO_TICKET_TTL', 60);
        $ttl = max(15, min(60, $ttl));

        return [
            'enabled' => $enabledFlag && $baseUrl !== '' && $audience !== '' && strlen($secret) >= 32,
            'base_url' => $baseUrl,
            'audience' => $audience,
            'shared_secret' => $secret,
            'ticket_ttl' => $ttl,
        ];
    }

    private static function externalPortalUrl(string $variable): ?string
    {
        $raw = trim((string) env($variable, ''));

        if ($raw === '' || preg_match('#^https://[^\s]+$#', $raw) !== 1) {
            return null;
        }

        return rtrim($raw, '/');
    }

    /** URL pública localizada, validada contra caracteres seguros. */
    public static function publicUrl(string $locale, string $path): string
    {
        $safeLocale = preg_match('/^[a-z]{2}(?:-[A-Z]{2})?$/', $locale) === 1 ? $locale : 'es-AR';
        $safePath = preg_match('/^[a-z-]+$/', $path) === 1 ? $path : 'docs';

        return '/' . $safeLocale . '/' . $safePath;
    }
}
