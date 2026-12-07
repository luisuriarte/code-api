<?php

/**
 * Configuración del módulo OrigenSaludWhatsApp.
 *
 * Estas variables viven en el `.env` del servidor FreeScout. Nunca contienen
 * API Key, Session ID ni secretos de OpenWA: esas credenciales existen solo en
 * Origen Salud.
 */
return [
    'enabled' => filter_var(env('ORIGEN_WHATSAPP_ENABLED', false), FILTER_VALIDATE_BOOL),

    // Base pública de la API de Origen Salud (no la del portal).
    'origen_base_url' => rtrim((string) env('ORIGEN_WHATSAPP_BASE_URL', 'https://api.origen.ar'), '/'),

    // Ruta pública del módulo para recibir eventos desde Origen Salud.
    'webhook_path' => '/origen-whatsapp/inbound',
    'status_path' => '/origen-whatsapp/status',
    'health_path' => '/origen-whatsapp/health',

    // Ruta de Origen Salud que recibirá los eventos salientes (Fase 4).
    'outbound_path' => (string) env('ORIGEN_WHATSAPP_OUTBOUND_PATH', '/v1/integrations/freescout/whatsapp/outbound'),

    'shared_secret' => (string) env('ORIGEN_WHATSAPP_SHARED_SECRET', ''),
    'audience' => 'origen-whatsapp-v1',
    'timeout' => max(2, min(30, (int) env('ORIGEN_WHATSAPP_TIMEOUT', 10))),
    'timestamp_window' => max(30, min(600, (int) env('ORIGEN_WHATSAPP_TIMESTAMP_WINDOW', 120))),
    'max_body_bytes' => max(4096, min(1048576, (int) env('ORIGEN_WHATSAPP_MAX_BODY_BYTES', 65536))),

    // Buzón por defecto. Puede sobrescribirse desde la pantalla administrativa.
    'mailbox_id' => (static function (): int {
        $raw = trim((string) env('ORIGEN_WHATSAPP_MAILBOX_ID', '1'));

        return ctype_digit($raw) && (int) $raw > 0 ? (int) $raw : 0;
    })(),

    // Tipo de conversación de FreeScout usada para WhatsApp.
    'conversation_type' => 3, // App\Conversation::TYPE_CHAT
    'channel' => 'whatsapp',
    'allowed_message_types' => ['text'],
];
