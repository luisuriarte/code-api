<?php

return [
    'enabled' => (bool) env('ORIGEN_SSO_ENABLED', false),
    'verify_url' => rtrim((string) env('ORIGEN_SSO_VERIFY_URL', ''), '/'),
    'audience' => (string) env('ORIGEN_SSO_AUDIENCE', 'freescout-soporte'),
    'issuer' => rtrim((string) env('ORIGEN_SSO_ISSUER', 'https://med.origen.ar/portal-clientes'), '/'),
    'shared_secret' => (string) env('ORIGEN_SSO_SHARED_SECRET', ''),
    'timeout' => max(2, min(15, (int) env('ORIGEN_SSO_TIMEOUT', 5))),
    'session_ttl' => max(300, min(86400, (int) env('ORIGEN_SSO_SESSION_TTL', 3600))),
    // 0 = sin configurar: se rechaza la creación de tickets (503) en vez de
    // enviarlos silenciosamente a un buzón arbitrario.
    'mailbox_id' => (static function (): int {
        $raw = trim((string) env('ORIGEN_SSO_MAILBOX_ID', ''));

        return ctype_digit($raw) && (int) $raw > 0 ? (int) $raw : 0;
    })(),
    'portal_url' => rtrim((string) env('ORIGEN_SSO_PORTAL_URL', 'https://med.origen.ar/portal-clientes'), '/'),
    'expected_origin' => rtrim((string) env('ORIGEN_SSO_EXPECTED_ORIGIN', 'https://med.origen.ar'), '/'),
];
