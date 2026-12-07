<?php

namespace Modules\OrigenSaludWhatsApp\Services;

/**
 * Hook `conversation.skip_send_reply_to_customer`.
 *
 * Comportamiento verificado en FreeScout 1.8.254:
 *   App\Listeners\SendReplyToCustomer ejecuta este filtro ANTES de disparar
 *   `chat_conversation.send_reply`. Si el filtro devuelve true, se omite todo:
 *   el correo y también la acción de chat.
 *
 * Por eso no se usa para suprimir el correo de conversaciones WhatsApp de tipo
 * chat (eso ya lo hace el core: las conversaciones chat no envían correo salvo
 * que el agente marque explícitamente "enviar por email"). Se usa solo como
 * defensa para conversaciones WhatsApp que no sean de tipo chat, evitando que
 * un contacto de WhatsApp reciba un correo.
 */
final class ReplyHook
{
    /**
     * @param mixed $skip Valor actual del filtro.
     * @param mixed $conversation App\Conversation
     * @param mixed $replies Colección de App\Thread
     * @return bool
     */
    public static function skipSendReply($skip, $conversation, $replies = null): bool
    {
        if ($skip) {
            return true;
        }

        if (!is_object($conversation)) {
            return false;
        }

        $channel = strtolower(trim((string) ($conversation->channel ?? '')));
        if ($channel !== 'whatsapp') {
            return false;
        }

        if (method_exists($conversation, 'isChat') && $conversation->isChat()) {
            return false;
        }

        return true;
    }
}
