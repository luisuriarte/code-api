<?php

namespace Modules\OrigenSaludWhatsApp\Services;

use Modules\OrigenSaludWhatsApp\Support\EventId;
use Modules\OrigenSaludWhatsApp\Support\Phone;

/**
 * Detecta respuestas públicas de agentes en conversaciones WhatsApp.
 *
 * Se engancha a la acción `chat_conversation.send_reply` de FreeScout 1.8.254,
 * que se dispara de forma diferida para conversaciones de tipo chat con los
 * argumentos ($conversation, $replies, $customer).
 *
 * Fase 2: prepara y firma el evento saliente, pero no lo envía. El envío a
 * Origen Salud/OpenWA se implementa en la Fase 4.
 */
class AgentReplyService
{
    public function handle($conversation, $replies, $customer = null): void
    {
        $config = Settings::config();

        if (empty($config['enabled']) || !is_object($conversation) || !is_iterable($replies)) {
            return;
        }

        $channel = strtolower(trim((string) ($conversation->channel ?? '')));
        if ($channel !== 'whatsapp') {
            return;
        }

        $conversationId = (int) ($conversation->id ?? 0);
        $chatId = trim((string) ($conversation->channel_id ?? ''));
        $phone = Phone::fromChatId($chatId);

        if ($conversationId <= 0 || $chatId === '' || $phone === '') {
            Diagnostics::error('agent_reply', 'invalid_channel_id', [
                'conversation_id' => $conversationId,
            ]);

            return;
        }

        $client = new OrigenClient($config);

        // FreeScout entrega los hilos más recientes primero y ya excluye notas
        // y elementos de sistema. Solo el primero puede ser la respuesta que
        // originó este evento. La deduplicación persistente entre eventos
        // (y la distinción definitiva frente a una nota posterior) llega en la
        // fase de persistencia; aquí no se envía nada.
        $thread = $this->firstReply($replies);

        if (!is_object($thread)) {
            return;
        }

        $threadId = (int) ($thread->id ?? 0);
        $descriptor = [
            'type' => (int) ($thread->type ?? 0),
            'state' => (int) ($thread->state ?? 0),
            'body' => (string) ($thread->body ?? ''),
            'user_id' => (int) ($thread->user_id ?? 0),
            'meta' => method_exists($thread, 'getMetas') ? $thread->getMetas() : [],
        ];

        $verdict = ReplyClassifier::classify($descriptor);
        if (!$verdict['ok']) {
            return;
        }

        $text = $this->toPlainText((string) ($thread->body ?? ''));
        if ($text === '') {
            return;
        }

        $event = [
            'event_id' => EventId::uuidV4(),
            'provider' => 'openwa',
            'direction' => 'outbound',
            'message_type' => 'text',
            'text' => $text,
            'chat_id' => $chatId,
            'phone' => $phone,
            'timestamp' => $this->threadTimestamp($thread),
            'conversation_id' => $conversationId,
            'thread_id' => $threadId,
            'agent_id' => (int) ($thread->user_id ?? 0),
            'mailbox_id' => (int) ($conversation->mailbox_id ?? 0),
        ];

        $prepared = $client->prepareOutboundEvent($event);
        if (empty($prepared['ok'])) {
            Diagnostics::error('agent_reply', (string) ($prepared['error'] ?? 'prepare_failed'), [
                'conversation_id' => $conversationId,
                'thread_id' => $threadId,
            ]);

            return;
        }

        $dispatch = $client->dispatchOutboundEvent($prepared);
        if (empty($dispatch['ok'])) {
            $errorCode = (string) ($dispatch['error'] ?? 'dispatch_failed');
            Diagnostics::error('agent_reply', $errorCode, [
                'conversation_id' => $conversationId,
                'thread_id' => $threadId,
                'status' => (int) ($dispatch['status'] ?? 0),
            ]);

            if (class_exists('\Log')) {
                \Log::warning('OrigenSaludWhatsApp: fallo al enviar evento outbound', [
                    'event_id' => $event['event_id'],
                    'conversation_id' => $conversationId,
                    'thread_id' => $threadId,
                    'status' => (int) ($dispatch['status'] ?? 0),
                    'error' => $errorCode,
                ]);
            }

            return;
        }

        if (class_exists('\Log')) {
            \Log::info('OrigenSaludWhatsApp: evento outbound enviado', [
                'event_id' => $event['event_id'],
                'conversation_id' => $conversationId,
                'thread_id' => $threadId,
                'status' => (int) ($dispatch['status'] ?? 200),
            ]);
        }
    }

    /**
     * @param mixed $replies
     */
    private function firstReply($replies)
    {
        if ($replies instanceof \Traversable) {
            foreach ($replies as $reply) {
                return $reply;
            }

            return null;
        }

        if (is_array($replies)) {
            return $replies === [] ? null : reset($replies);
        }

        return null;
    }

    private function toPlainText(string $body): string
    {
        $text = str_ireplace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $body);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function threadTimestamp($thread): int
    {
        $createdAt = $thread->created_at ?? null;

        if ($createdAt instanceof \DateTimeInterface) {
            return $createdAt->getTimestamp();
        }

        if (is_string($createdAt) && $createdAt !== '') {
            $parsed = strtotime($createdAt);

            return $parsed !== false ? $parsed : time();
        }

        return time();
    }
}
