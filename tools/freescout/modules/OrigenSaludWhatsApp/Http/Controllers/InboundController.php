<?php

namespace Modules\OrigenSaludWhatsApp\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\OrigenSaludWhatsApp\Services\Diagnostics;
use Modules\OrigenSaludWhatsApp\Services\InboundRequestValidator;
use Modules\OrigenSaludWhatsApp\Services\Settings;

/**
 * Endpoints servidor-a-servidor del módulo.
 *
 * Todos se autentican con el contrato HMAC de Origen Salud
 * (X-Origen-Timestamp / Nonce / Audience / Signature). Ninguno acepta
 * peticiones anónimas ni confía en cabeceras que no estén firmadas.
 *
 * Fase 2: validar y responder. No se crean conversaciones, hilos, clientes ni
 * registros persistentes; la deduplicación usa caché con TTL acotado.
 */
class InboundController extends Controller
{
    /** POST /origen-whatsapp/inbound */
    public function inbound(Request $request)
    {
        $config = Settings::config();
        $rawBody = (string) $request->getContent();

        $validator = new InboundRequestValidator($config);
        $result = $validator->validate($this->lowercaseHeaders($request), $rawBody);

        if (empty($result['ok'])) {
            Diagnostics::error('inbound', (string) $result['error'], [
                'http_status' => (int) $result['status'],
            ]);

            $body = [
                'ok' => false,
                'error' => (string) $result['error'],
            ];

            if (is_array($result['payload'] ?? null) && $result['payload'] !== []) {
                $body['errors'] = $result['payload'];
            }

            return response()->json($body, (int) $result['status'], [], JSON_UNESCAPED_UNICODE);
        }

        if (!empty($result['duplicate'])) {
            // Reintento legítimo de un evento ya aceptado. No se reprocesa.
            return response()->json([
                'ok' => true,
                'status' => 'duplicate',
            ], 200, [], JSON_UNESCAPED_UNICODE);
        }

        $payload = is_array($result['payload'] ?? null) ? $result['payload'] : [];

        // Fase 2: no se persiste. Se confirma la recepción del evento firmado.
        return response()->json([
            'ok' => true,
            'status' => 'accepted',
            'event_id' => (string) ($payload['event_id'] ?? ''),
        ], 202, [], JSON_UNESCAPED_UNICODE);
    }

    /** POST /origen-whatsapp/status */
    public function status(Request $request)
    {
        $config = Settings::config();
        $rawBody = (string) $request->getContent();
        $validator = new InboundRequestValidator($config);

        $signature = $validator->validateSignature($this->lowercaseHeaders($request), $rawBody);
        if (empty($signature['ok'])) {
            Diagnostics::error('status', (string) $signature['error'], [
                'http_status' => (int) $signature['status'],
            ]);

            return response()->json([
                'ok' => false,
                'error' => (string) $signature['error'],
            ], (int) $signature['status'], [], JSON_UNESCAPED_UNICODE);
        }

        $decoded = json_decode($rawBody, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return response()->json(['ok' => false, 'error' => 'invalid_json'], 400);
        }

        $messageId = trim((string) ($decoded['message_id'] ?? ''));
        $state = trim((string) ($decoded['state'] ?? ''));

        if ($messageId === '' || strlen($messageId) > 255) {
            return response()->json(['ok' => false, 'error' => 'invalid_message_id'], 422);
        }

        if (!in_array($state, ['accepted', 'sent', 'delivered', 'read', 'failed'], true)) {
            return response()->json(['ok' => false, 'error' => 'invalid_state'], 422);
        }

        return response()->json(['ok' => true, 'status' => 'accepted'], 202, [], JSON_UNESCAPED_UNICODE);
    }

    /** GET /origen-whatsapp/health (firmado, cuerpo vacío) */
    public function health(Request $request)
    {
        $config = Settings::config();
        $validator = new InboundRequestValidator($config);

        $signature = $validator->validateSignature($this->lowercaseHeaders($request), '');
        if (empty($signature['ok'])) {
            return response()->json([
                'ok' => false,
                'error' => (string) $signature['error'],
            ], (int) $signature['status'], [], JSON_UNESCAPED_UNICODE);
        }

        return response()->json([
            'ok' => true,
            'status' => 'ok',
            'integration' => 'origensaludwhatsapp',
            'enabled' => !empty($config['enabled']),
            'secret_configured' => Settings::secretConfigured(),
            'timestamp' => time(),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, string>
     */
    private function lowercaseHeaders(Request $request): array
    {
        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $value = is_array($values) ? (string) reset($values) : (string) $values;
            $headers[strtolower((string) $name)] = $value;
        }

        return $headers;
    }
}
