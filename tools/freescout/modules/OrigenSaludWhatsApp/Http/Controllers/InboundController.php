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
        $eventId = (string) ($payload['event_id'] ?? '');
        $direction = (string) ($payload['direction'] ?? 'inbound');
        $text = trim((string) ($payload['text'] ?? ''));

        if ($direction !== 'inbound' || $text === '') {
            return response()->json([
                'ok' => true,
                'status' => 'ignored',
                'event_id' => $eventId,
            ], 202, [], JSON_UNESCAPED_UNICODE);
        }

        $mailboxId = (int) ($config['mailbox_id'] ?? 0);
        if ($mailboxId <= 0 && class_exists('\App\Mailbox')) {
            $mailboxId = (int) (\App\Mailbox::orderBy('id', 'asc')->value('id') ?? 0);
        }

        if ($mailboxId <= 0) {
            Diagnostics::error('inbound', 'mailbox_not_configured', ['event_id' => $eventId]);

            return response()->json([
                'ok' => false,
                'error' => 'mailbox_not_configured',
            ], 503, [], JSON_UNESCAPED_UNICODE);
        }

        try {
            $persisted = $this->persistInboundMessage($payload, $config, $mailboxId);
        } catch (\Throwable $e) {
            Diagnostics::error('inbound', 'persist_failed', [
                'event_id' => $eventId,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'error' => 'inbound_persist_failed',
            ], 500, [], JSON_UNESCAPED_UNICODE);
        }

        return response()->json([
            'ok' => true,
            'status' => 'accepted',
            'event_id' => $eventId,
            'conversation_id' => $persisted['conversation_id'],
            'thread_id' => $persisted['thread_id'],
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

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $config
     * @return array{conversation_id: int, thread_id: int}
     */
    private function persistInboundMessage(array $payload, array $config, int $mailboxId): array
    {
        $rawPhone = trim((string) ($payload['phone'] ?? ''));
        $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
        $chatId = trim((string) ($payload['chat_id'] ?? ''));
        if ($chatId === '' && $digits !== '') {
            $chatId = $digits . '@c.us';
        }
        $senderName = trim((string) ($payload['sender_name'] ?? ''));
        $text = (string) ($payload['text'] ?? '');

        $runner = function () use ($digits, $chatId, $senderName, $text, $config, $mailboxId): array {
            $customer = $this->findOrCreateCustomer($digits, $senderName);
            $now = date('Y-m-d H:i:s');
            $preview = function_exists('mb_substr') ? mb_substr($text, 0, 200) : substr($text, 0, 200);
            $personCustomer = defined('\App\Conversation::PERSON_CUSTOMER')
                ? \App\Conversation::PERSON_CUSTOMER
                : 1;

            $conversation = \App\Conversation::where('channel', 'whatsapp')
                ->where('channel_id', $chatId)
                ->whereIn('status', [\App\Conversation::STATUS_ACTIVE, \App\Conversation::STATUS_PENDING])
                ->orderBy('id', 'desc')
                ->first();

            if ($conversation === null) {
                $conversation = new \App\Conversation();
                $conversation->type = (int) ($config['conversation_type'] ?? \App\Conversation::TYPE_CHAT);
                $conversation->channel = 'whatsapp';
                $conversation->channel_id = $chatId;
                $conversation->state = \App\Conversation::STATE_PUBLISHED;
                $conversation->subject = $senderName !== '' ? ('WhatsApp: ' . $senderName) : ('WhatsApp +' . $digits);
                $conversation->mailbox_id = $mailboxId;
                $conversation->customer_id = $customer->id;
            }

            $conversation->status = \App\Conversation::STATUS_ACTIVE;
            $conversation->preview = $preview;
            $conversation->last_reply_at = $now;
            $conversation->last_reply_from = $personCustomer;
            $conversation->save();

            $thread = new \App\Thread();
            $thread->conversation_id = $conversation->id;
            $thread->type = \App\Thread::TYPE_CUSTOMER;
            $thread->status = defined('\App\Thread::STATUS_NO_CHANGE') ? \App\Thread::STATUS_NO_CHANGE : 1;
            $thread->state = \App\Thread::STATE_PUBLISHED;
            $thread->body = nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            $thread->customer_id = $customer->id;
            $thread->created_by_customer_id = $customer->id;
            $thread->source_type = defined('\App\Thread::SOURCE_TYPE_API') ? \App\Thread::SOURCE_TYPE_API : 2;
            $thread->save();

            return [
                'conversation_id' => (int) $conversation->id,
                'thread_id' => (int) $thread->id,
            ];
        };

        if (class_exists('\DB') && method_exists('\DB', 'transaction')) {
            return \DB::transaction($runner);
        }

        return $runner();
    }

    private function findOrCreateCustomer(string $digits, string $senderName): \App\Customer
    {
        $e164 = $digits !== '' ? ('+' . $digits) : '';

        if ($digits !== '' && class_exists('\App\Phone')) {
            $phoneModel = \App\Phone::whereIn('value', [$e164, $digits])->first();
            if ($phoneModel !== null && $phoneModel->customer !== null) {
                return $phoneModel->customer;
            }
        }

        $syntheticEmail = 'wa.' . ($digits !== '' ? $digits : bin2hex(random_bytes(6))) . '@whatsapp.origen.invalid';
        if (class_exists('\App\Email')) {
            $emailModel = \App\Email::where('email', $syntheticEmail)->first();
            if ($emailModel !== null && $emailModel->customer !== null) {
                return $emailModel->customer;
            }
        }

        $customer = new \App\Customer();
        $customer->first_name = $senderName !== '' ? $senderName : ('WhatsApp +' . $digits);
        $customer->last_name = '';
        $customer->save();

        if (class_exists('\App\Email')) {
            $email = new \App\Email();
            $email->email = $syntheticEmail;
            $email->customer_id = $customer->id;
            $email->type = defined('\App\Email::TYPE_HOME') ? \App\Email::TYPE_HOME : 1;
            $email->save();
        }

        if ($e164 !== '' && class_exists('\App\Phone')) {
            $phone = new \App\Phone();
            $phone->value = $e164;
            $phone->customer_id = $customer->id;
            $phone->type = defined('\App\Phone::TYPE_MOBILE') ? \App\Phone::TYPE_MOBILE : 1;
            $phone->save();
        }

        return $customer;
    }
}
