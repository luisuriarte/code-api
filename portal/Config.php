<?php

declare(strict_types=1);

namespace OrigenSalud\Portal;

/**
 * Configuración del portal. Todas las credenciales se leen del entorno.
 */
final class Config
{
    public static function baseUrl(): string
    {
        $base = rtrim(trim((string) env('WEB_BASE_URL', 'https://med.origen.ar')), '/');

        return $base === '' ? 'https://med.origen.ar' : $base;
    }

    /**
     * Base del panel de administración (M2).
     *
     * Puede vivir en un host distinto del portal público. Los vínculos de
     * invitación y recuperación se construyen con esta base, nunca con el host
     * de la petición, para evitar host header injection.
     */
    public static function adminBaseUrl(): string
    {
        $configurado = rtrim(trim((string) env('ADMIN_BASE_URL', '')), '/');

        return $configurado !== '' ? $configurado : self::baseUrl();
    }

    /** @return array{dsn: string, user: string, pass: string, timeout: int} */
    public static function database(): array
    {
        return [
            'dsn' => (string) env('PORTAL_DB_DSN', ''),
            'user' => (string) env('PORTAL_DB_USER', 'origen_med'),
            'pass' => (string) env('PORTAL_DB_PASS', ''),
            'timeout' => (int) env('PORTAL_DB_STATEMENT_TIMEOUT', '3'),
        ];
    }

    /**
     * Almacén independiente de telemetría de Browse (P1).
     *
     * No reutiliza `PORTAL_DB_*`: el rol público de solo lectura no debe
     * obtener permisos de escritura. Sin configuración explícita la telemetría
     * queda deshabilitada y Browse sigue funcionando (fail-open).
     *
     * @return array{enabled: bool, dsn: string, user: string, pass: string, timeout: int}
     */
    public static function browseTelemetry(): array
    {
        return [
            'enabled' => filter_var(env('PORTAL_TELEMETRY_ENABLED', false), FILTER_VALIDATE_BOOL),
            'dsn' => (string) env('PORTAL_TELEMETRY_DB_DSN', ''),
            'user' => (string) env('PORTAL_TELEMETRY_DB_USER', ''),
            'pass' => (string) env('PORTAL_TELEMETRY_DB_PASS', ''),
            'timeout' => max(1, (int) env(
                'PORTAL_TELEMETRY_DB_STATEMENT_TIMEOUT',
                (string) env('PORTAL_DB_STATEMENT_TIMEOUT', '3')
            )),
        ];
    }

    /**
     * Conexión exclusiva de la Solicitud de Servicios (Etapa 10).
     *
     * El sitio público sigue leyendo desde `PORTAL_DB_DSN`. Las tablas de la
     * solicitud viven en la base aislada de prueba, por eso requieren un DSN
     * propio y configurado solo en el servidor. Sin configuración, el flujo se
     * deshabilita con un mensaje localizado en vez de caer en 500.
     *
     * @return array{dsn: string, user: string, pass: string, timeout: int}
     */
    public static function serviceRequestDatabase(): array
    {
        return [
            'dsn' => (string) env('SERVICE_REQUEST_DB_DSN', ''),
            'user' => (string) env('SERVICE_REQUEST_DB_USER', 'origen_med'),
            'pass' => (string) env('SERVICE_REQUEST_DB_PASS', ''),
            'timeout' => (int) env('SERVICE_REQUEST_DB_STATEMENT_TIMEOUT', (string) env('PORTAL_DB_STATEMENT_TIMEOUT', '3')),
        ];
    }

    /**
     * DSN dedicado para las operaciones comerciales desde /operaciones.
     *
     * Usa el rol operativo existente (origen_customer), pero es una conexión
     * separada y solo se emplea después de AdminGuard. No comparte la sesión
     * ni las identidades de os_admin con el portal de clientes.
     *
     * @return array{dsn: string, user: string, pass: string, timeout: int}
     */
    public static function commercialAdminDatabase(): array
    {
        return [
            'dsn' => (string) env(
                'COMMERCIAL_ADMIN_DB_DSN',
                (string) env('PORTAL_CUSTOMER_DB_DSN', '')
            ),
            'user' => (string) env('COMMERCIAL_ADMIN_DB_USER', (string) env('PORTAL_CUSTOMER_DB_USER', 'origen_customer')),
            'pass' => (string) env('COMMERCIAL_ADMIN_DB_PASS', (string) env('PORTAL_CUSTOMER_DB_PASS', '')),
            'timeout' => (int) env('COMMERCIAL_ADMIN_DB_STATEMENT_TIMEOUT', '3'),
        ];
    }

    /**
     * Habilita los enlaces públicos a la Solicitud de Servicios (nav, footer y home).
     * Por defecto el flujo queda accesible solo por URL directa.
     */
    public static function serviceRequestLinkEnabled(): bool
    {
        return filter_var(env('PORTAL_SERVICE_REQUEST_LINK_ENABLED', false), FILTER_VALIDATE_BOOL);
    }

    /**
     * Integración de solo lectura con Invoice Ninja para la Solicitud de Servicios.
     *
     * El token vive solo en el servidor y nunca se expone. El modo prueba
     * requiere `INVOICE_NINJA_ALLOW_TEST_CALLS`; el modo producción requiere
     * `INVOICE_NINJA_ALLOW_LIVE_CALLS` con el modo prueba desactivado. Si ambos
     * están activos, las llamadas quedan deshabilitadas (fail closed).
     *
     * @return array{
     *     base_url: string,
     *     api_prefix: string,
     *     token: string,
     *     allow_test_calls: bool,
     *     allow_live_calls: bool,
     *     timeout: int,
     *     retries: int,
     *     catalog_limit: int
     * }
     */
    public static function invoiceNinja(): array
    {
        $baseUrl = rtrim(trim((string) env('INVOICE_NINJA_BASE_URL', 'https://gestion.uriarte.ar')), '/');
        if ($baseUrl === '' || !str_starts_with($baseUrl, 'https://')) {
            $baseUrl = 'https://gestion.uriarte.ar';
        }

        $prefix = trim((string) env('INVOICE_NINJA_API_PREFIX', '/api/v1'));
        if ($prefix === '' || !str_starts_with($prefix, '/')) {
            $prefix = '/api/v1';
        }

        return [
            'base_url' => $baseUrl,
            'api_prefix' => rtrim($prefix, '/'),
            'token' => (string) env('INVOICE_NINJA_API_TOKEN', ''),
            'allow_test_calls' => filter_var(env('INVOICE_NINJA_ALLOW_TEST_CALLS', false), FILTER_VALIDATE_BOOL),
            'allow_live_calls' => filter_var(env('INVOICE_NINJA_ALLOW_LIVE_CALLS', false), FILTER_VALIDATE_BOOL),
            'timeout' => max(1, min(30, (int) env('INVOICE_NINJA_TIMEOUT', '8'))),
            'retries' => max(0, min(2, (int) env('INVOICE_NINJA_RETRIES', '1'))),
            'catalog_limit' => max(1, min(100, (int) env('INVOICE_NINJA_CATALOG_LIMIT', '100'))),
            // El matching por tax_id/legal_name/email no fue validado contra la
            // versión instalada: queda deshabilitado salvo autorización explícita.
            'client_matching' => filter_var(env('INVOICE_NINJA_CLIENT_MATCHING', false), FILTER_VALIDATE_BOOL),
        ];
    }

    /**
     * Indica si el matching automático de clientes está autorizado.
     * Por defecto está desactivado y toda solicitud se marca para revisión.
     */
    public static function invoiceNinjaClientMatchingEnabled(): bool
    {
        return self::invoiceNinja()['client_matching'] === true;
    }

    /** Indica si están dadas las condiciones para consultar Invoice Ninja. */
    public static function invoiceNinjaHttpEnabled(): bool
    {
        $config = self::invoiceNinja();

        if ($config['token'] === '') {
            return false;
        }

        if ($config['allow_test_calls'] === true && $config['allow_live_calls'] === true) {
            return false;
        }

        return $config['allow_test_calls'] === true || $config['allow_live_calls'] === true;
    }

    /** Indica si el modo producción está correctamente habilitado. */
    public static function invoiceNinjaLiveEnabled(): bool
    {
        $config = self::invoiceNinja();

        return $config['allow_live_calls'] === true
            && $config['allow_test_calls'] !== true
            && $config['token'] !== '';
    }

    /**
     * Configuración de OpenWA (contrato real v0.36.0).
     *
     * Precedencia explícita para no dejar configuraciones ambiguas:
     *  - `OPENWA_BASE_URL` gana sobre `OPENWA_API_URL`. La base se normaliza
     *    sin `/api` porque el cliente agrega ese prefijo.
     *  - `OPENWA_ENABLED`, si está definido en el entorno, manda. Si no está
     *    definido se mantiene la compatibilidad legacy: queda habilitado
     *    cuando hay URL, API key y sesión configuradas.
     *  - `OPENWA_API_KEY`, `OPENWA_SESSION_ID` y `OPENWA_TIMEOUT` son comunes a
     *    la configuración legacy y a la nueva; no se duplican.
     *
     * @return array{
     *     enabled: bool,
     *     base_url: string,
     *     api_key: string,
     *     session_id: string,
     *     webhook_secret: string,
     *     timeout: int,
     *     verify_tls: bool,
     *     url: string,
     *     key: string,
     *     session: string
     * }
     */
    public static function openWa(): array
    {
        $legacyUrl = rtrim(trim((string) env('OPENWA_API_URL', '')), '/');
        $baseUrl = rtrim(trim((string) env('OPENWA_BASE_URL', '')), '/');

        if ($baseUrl === '') {
            $baseUrl = $legacyUrl;
        }

        // Aceptar tanto https://host como https://host/api y quedarnos con la raíz.
        if (str_ends_with($baseUrl, '/api')) {
            $baseUrl = substr($baseUrl, 0, -4);
        }

        $apiKey = trim((string) env('OPENWA_API_KEY', ''));
        $sessionId = trim((string) env('OPENWA_SESSION_ID', ''));

        $explicitEnabled = env('OPENWA_ENABLED', null);
        $enabled = $explicitEnabled === null
            ? ($baseUrl !== '' && $apiKey !== '' && $sessionId !== '')
            : filter_var($explicitEnabled, FILTER_VALIDATE_BOOL);

        return [
            'enabled' => $enabled,
            'base_url' => $baseUrl,
            'api_key' => $apiKey,
            'session_id' => $sessionId,
            'webhook_secret' => trim((string) env('OPENWA_WEBHOOK_SECRET', '')),
            'timeout' => max(2, min(60, (int) env('OPENWA_TIMEOUT', '10'))),
            'verify_tls' => filter_var(env('OPENWA_VERIFY_TLS', true), FILTER_VALIDATE_BOOL),
            // Claves legacy conservadas para consumidores existentes.
            'url' => $baseUrl,
            'key' => $apiKey,
            'session' => $sessionId,
        ];
    }

    /**
     * Configuración del receptor de webhooks de OpenWA (Fase 3).
     *
     * Solo lectura: reutiliza `OPENWA_WEBHOOK_SECRET` del bloque OpenWA, de
     * modo que el secreto configurado en el webhook de OpenWA y el del
     * receptor sean exactamente el mismo valor.
     *
     * El directorio de idempotencia queda fuera del DocumentRoot de la API y
     * se crea con permisos 0700 en el primer evento. No se guarda contenido
     * de mensajes: solo un timestamp Unix cuyo archivo lleva el hash de la
     * clave.
     *
     * @return array{
     *     enabled: bool,
     *     secret: string,
     *     max_body_bytes: int,
     *     idempotency_ttl: int,
     *     idempotency_dir: string
     * }
     */
    public static function openWaWebhook(): array
    {
        $openWa = self::openWa();
        $maxBytes = (int) env('OPENWA_WEBHOOK_MAX_BYTES', '1048576');
        $ttl = (int) env('OPENWA_WEBHOOK_IDEMPOTENCY_TTL', '86400');
        $directory = trim((string) env('OPENWA_WEBHOOK_IDEMPOTENCY_DIR', ''));

        if ($directory === '') {
            $directory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'var' . DIRECTORY_SEPARATOR . 'openwa-webhook';
        }

        return [
            'enabled' => filter_var(env('OPENWA_WEBHOOK_ENABLED', true), FILTER_VALIDATE_BOOL),
            'secret' => $openWa['webhook_secret'],
            'max_body_bytes' => max(1024, min(10485760, $maxBytes > 0 ? $maxBytes : 1048576)),
            'idempotency_ttl' => max(300, min(604800, $ttl > 0 ? $ttl : 86400)),
            'idempotency_dir' => rtrim($directory, "/\\"),
        ];
    }

    /**
     * Configuración del gateway Origen Salud -> módulo FreeScout OrigenSaludWhatsApp.
     *
     * El módulo expone `/origen-whatsapp/inbound` y `/origen-whatsapp/status`;
     * las rutas de estado/salud se derivan del prefijo del webhook para no
     * agregar variables fuera del bloque solicitado.
     *
     * @return array{
     *     enabled: bool,
     *     base_url: string,
     *     shared_secret: string,
     *     mailbox_id: int,
     *     default_user_id: int,
     *     webhook_path: string,
     *     status_path: string,
     *     health_path: string,
     *     module_prefix: string,
     *     audience: string,
     *     timeout: int
     * }
     */
    public static function freeScoutWhatsApp(): array
    {
        $webhookPath = trim((string) env('FREESCOUT_WHATSAPP_WEBHOOK_PATH', '/origen-whatsapp/inbound'));
        if ($webhookPath === '') {
            $webhookPath = '/origen-whatsapp/inbound';
        }
        if (!str_starts_with($webhookPath, '/')) {
            $webhookPath = '/' . $webhookPath;
        }

        $modulePrefix = preg_replace('#/inbound/?$#', '', $webhookPath) ?: '';
        if ($modulePrefix === '' || !str_starts_with($modulePrefix, '/')) {
            $modulePrefix = '/origen-whatsapp';
        }

        $mailboxId = trim((string) env('FREESCOUT_WHATSAPP_MAILBOX_ID', '1'));
        $defaultUserId = trim((string) env('FREESCOUT_WHATSAPP_DEFAULT_USER_ID', ''));

        return [
            'enabled' => filter_var(env('FREESCOUT_WHATSAPP_ENABLED', false), FILTER_VALIDATE_BOOL),
            'base_url' => rtrim(trim((string) env('FREESCOUT_WHATSAPP_BASE_URL', 'https://soporte.uriarte.ar')), '/'),
            'shared_secret' => trim((string) env('FREESCOUT_WHATSAPP_SHARED_SECRET', '')),
            'mailbox_id' => ctype_digit($mailboxId) && (int) $mailboxId > 0 ? (int) $mailboxId : 0,
            'default_user_id' => ctype_digit($defaultUserId) && (int) $defaultUserId > 0 ? (int) $defaultUserId : 0,
            'webhook_path' => $webhookPath,
            'status_path' => $modulePrefix . '/status',
            'health_path' => $modulePrefix . '/health',
            'module_prefix' => $modulePrefix,
            'audience' => 'origen-whatsapp-v1',
            'timeout' => max(2, min(30, (int) env('FREESCOUT_WHATSAPP_TIMEOUT', '10'))),
        ];
    }

    /** @return array{host: string, port: int, user: string, pass: string, from: string, from_name: string} */
    public static function smtp(): array
    {
        // Postfix (y otros MTA) rechazan el sobre si MAIL FROM no coincide con
        // el usuario autenticado (reject_sender_login_mismatch). Por defecto
        // se usa SMTP_USER; SMTP_FROM permite override explícito.
        $from = trim((string) env('SMTP_FROM', ''));

        if ($from === '') {
            $from = (string) env('SMTP_USER', '');
        }

        if ($from === '') {
            $from = (string) env('CONTACT_EMAIL', 'contacto@origen.ar');
        }

        return [
            'host' => (string) env('SMTP_HOST', ''),
            'port' => (int) env('SMTP_PORT', '587'),
            'user' => (string) env('SMTP_USER', ''),
            'pass' => (string) env('SMTP_PASS', ''),
            'from' => $from,
            'from_name' => (string) env('CONTACT_NAME', 'Origen Salud'),
        ];
    }

    public static function contactEmail(): string
    {
        return (string) env('CONTACT_EMAIL', 'contacto@origen.ar');
    }

    /**
     * Copias ocultas del formulario de contacto.
     * Acepta varias direcciones separadas por coma o punto y coma.
     * `REPLY_TO` se conserva como alias, aunque no altera la cabecera Reply-To.
     *
     * @return list<string>
     */
    public static function contactBcc(): array
    {
        $raw = trim((string) env('CONTACT_BCC', ''));

        if ($raw === '') {
            $raw = trim((string) env('REPLY_TO', ''));
        }

        if ($raw === '') {
            return [];
        }

        $emails = [];

        foreach (preg_split('/[,;]/', $raw) ?: [] as $candidate) {
            $email = strtolower(trim($candidate));

            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            if (count($emails) >= 20 || in_array($email, $emails, true)) {
                continue;
            }

            $emails[] = $email;
        }

        return $emails;
    }

    /** @return array{contact: int, request: int, browse: int, window: int} */
    public static function rateLimits(): array
    {
        return [
            'contact' => (int) env('RATE_CONTACT', '5'),
            'request' => (int) env('RATE_REQUEST', '5'),
            'browse' => (int) env('RATE_BROWSE', '120'),
            'window' => (int) env('RATE_WINDOW', '3600'),
        ];
    }

    /**
     * Conexión de escritura acotada al esquema os_admin (M1).
     *
     * Es distinta de la conexión pública de solo lectura: el rol origen_admin
     * no tiene permisos sobre os_catalog_* ni sobre la API pública.
     *
     * @return array{dsn: string, user: string, pass: string, timeout: int}
     */
    public static function adminDatabase(): array
    {
        return [
            'dsn' => (string) env('PORTAL_ADMIN_DB_DSN', ''),
            'user' => (string) env('PORTAL_ADMIN_DB_USER', 'origen_admin'),
            'pass' => (string) env('PORTAL_ADMIN_DB_PASS', ''),
            'timeout' => (int) env('PORTAL_ADMIN_DB_STATEMENT_TIMEOUT', '3'),
        ];
    }

    /** @return array{pepper: string, session_lifetime: int, login_limit: int, login_window: int, lock_minutes: int, reset_ttl: int, invite_ttl: int, invite_max_ttl: int, invite_resend_min: int, require_https: bool} */
    public static function adminAuth(): array
    {
        return [
            'pepper' => (string) env('ADMIN_PASSWORD_PEPPER', ''),
            'session_lifetime' => (int) env('ADMIN_SESSION_LIFETIME', '43200'),
            'login_limit' => (int) env('ADMIN_LOGIN_LIMIT', '5'),
            'login_window' => (int) env('ADMIN_LOGIN_WINDOW', '900'),
            'lock_minutes' => (int) env('ADMIN_LOCK_MINUTES', '15'),
            'reset_ttl' => (int) env('ADMIN_RESET_TTL', '3600'),
            'invite_ttl' => (int) env('ADMIN_INVITE_TTL', '604800'),
            'invite_max_ttl' => (int) env('ADMIN_INVITE_MAX_TTL', '2592000'),
            'invite_resend_min' => (int) env('ADMIN_INVITE_RESEND_MIN', '300'),
            'require_https' => filter_var(env('ADMIN_REQUIRE_HTTPS', true), FILTER_VALIDATE_BOOL),
        ];
    }

    /**
     * Destinos y activación independiente de alertas WhatsApp para Contacto y Servicios.
     *
     * @return array{
     *     contact: array{enabled: bool, to: string},
     *     services: array{enabled: bool, to: string}
     * }
     */
    public static function whatsAppNotifications(): array
    {
        $fallbackTo = trim((string) env('WHATSAPP_NOTIFY_TO', ''));
        $contactTo = trim((string) env('WHATSAPP_CONTACT_TO', ''));
        $servicesTo = trim((string) env('WHATSAPP_SERVICES_TO', ''));

        $contactExplicit = env('WHATSAPP_CONTACT_ENABLED', null);
        $servicesExplicit = env('WHATSAPP_SERVICES_ENABLED', null);

        return [
            'contact' => [
                'enabled' => $contactExplicit === null
                    ? ($fallbackTo !== '' || $contactTo !== '')
                    : filter_var($contactExplicit, FILTER_VALIDATE_BOOL),
                'to' => $contactTo !== '' ? $contactTo : $fallbackTo,
            ],
            'services' => [
                'enabled' => $servicesExplicit === null
                    ? false
                    : filter_var($servicesExplicit, FILTER_VALIDATE_BOOL),
                'to' => $servicesTo !== '' ? $servicesTo : $fallbackTo,
            ],
        ];
    }
}
