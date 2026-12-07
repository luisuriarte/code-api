<?php

namespace Modules\OrigenSaludWhatsApp\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\OrigenSaludWhatsApp\Services\AgentReplyService;
use Modules\OrigenSaludWhatsApp\Services\Diagnostics;
use Modules\OrigenSaludWhatsApp\Services\OrigenClient;
use Modules\OrigenSaludWhatsApp\Services\ReplyHook;
use Modules\OrigenSaludWhatsApp\Services\Settings;

/**
 * Provider del módulo OrigenSaludWhatsApp.
 *
 * Registra:
 *  - configuración `origensaludwhatsapp` (env del servidor FreeScout);
 *  - vistas bajo el namespace `origensaludwhatsapp`;
 *  - el canal `whatsapp` para CustomerChannel;
 *  - el enlace y la pantalla administrativa;
 *  - los hooks de respuesta saliente y de supresión defensiva de correo.
 *
 * No contiene ni solicita credenciales de OpenWA.
 */
class OrigenSaludWhatsAppServiceProvider extends ServiceProvider
{
    protected const MODULE = 'origensaludwhatsapp';

    public function boot()
    {
        $this->registerConfig();
        $this->registerViews();
        $this->registerChannel();
        $this->registerAdminMenu();
        $this->registerReplyHooks();
        $this->registerCustomerNotificationHook();
    }

    public function register()
    {
        //
    }

    protected function registerConfig()
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path(self::MODULE . '.php'),
        ], 'config');

        $this->mergeConfigFrom(
            __DIR__ . '/../Config/config.php',
            self::MODULE
        );
    }

    protected function registerViews()
    {
        $viewPath = resource_path('views/modules/' . self::MODULE);
        $sourcePath = __DIR__ . '/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath,
        ], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path . '/modules/' . self::MODULE;
        }, \Config::get('view.paths')), [$sourcePath]), self::MODULE);
    }

    /**
     * Habilita el canal `whatsapp` en CustomerChannel, que es lo que permite a
     * FreeScout usar el modo chat y guardar `channel` / `channel_id` en la
     * conversación.
     */
    protected function registerChannel()
    {
        \Eventy::addFilter('channels.list', function ($channels) {
            if (!is_array($channels)) {
                $channels = [];
            }

            $channels['whatsapp'] = 'WhatsApp';

            return $channels;
        }, 20, 1);

        \Eventy::addFilter('channel.name', function ($name, $channel = null) {
            if (strtolower(trim((string) $channel)) === 'whatsapp') {
                return 'WhatsApp';
            }

            return $name;
        }, 20, 2);
    }

    protected function registerAdminMenu()
    {
        \Eventy::addAction('menu.manage.append', function () {
            if (!auth()->user() || !auth()->user()->isAdmin()) {
                return;
            }

            echo view(self::MODULE . '::menu')->render();
        });
    }

    protected function registerReplyHooks()
    {
        // Se dispara de forma diferida (Helper::backgroundAction) para
        // conversaciones de tipo chat. En Fase 2 solo prepara y registra el
        // evento firmado; el envío real se implementa en la Fase 4.
        \Eventy::addAction('chat_conversation.send_reply', function ($conversation, $replies, $customer = null) {
            try {
                (new AgentReplyService())->handle($conversation, $replies, $customer);
            } catch (\Throwable $exception) {
                // Nunca romper el envío del agente por un fallo del módulo.
                if (class_exists('\Log')) {
                    \Log::error('OrigenSaludWhatsApp: fallo al preparar evento saliente', [
                        'error' => get_class($exception),
                    ]);
                }
            }
        }, 20, 3);

        // FreeScout evalúa este filtro antes de disparar
        // `chat_conversation.send_reply`. Devolver true suprime también la
        // acción de chat, así que nunca se devuelve true para conversaciones
        // WhatsApp de tipo chat. Solo se usa como defensa para conversaciones
        // WhatsApp que no sean chat (por ejemplo una migrada desde email),
        // impidiendo que el contacto reciba un correo.
        \Eventy::addFilter('conversation.skip_send_reply_to_customer', function ($skip, $conversation, $replies = null) {
            try {
                return ReplyHook::skipSendReply($skip, $conversation, $replies);
            } catch (\Throwable $exception) {
                return $skip;
            }
        }, 20, 3);
    }

    protected function registerCustomerNotificationHook()
    {
        if (!class_exists('\App\Thread')) {
            return;
        }

        \App\Thread::created(function ($thread) {
            try {
                if (!Settings::enabled()) {
                    return;
                }

                if ((int) ($thread->type ?? 0) !== (int) \App\Thread::TYPE_CUSTOMER) {
                    return;
                }

                $conversation = $thread->conversation;
                if ($conversation === null || (string) ($conversation->channel ?? '') === 'whatsapp') {
                    return;
                }

                $customer = $conversation->customer;
                $customerName = $customer !== null
                    ? trim((string) (($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')))
                    : '';
                $customerEmail = '';
                if ($customer !== null && method_exists($customer, 'getMainEmail')) {
                    $customerEmail = (string) $customer->getMainEmail();
                }

                $bodyPlain = trim(html_entity_decode(strip_tags((string) ($thread->body ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $bodyPlain = preg_replace('/\s+/u', ' ', $bodyPlain) ?? $bodyPlain;
                if (function_exists('mb_substr')) {
                    $bodyPlain = mb_substr($bodyPlain, 0, 500);
                } else {
                    $bodyPlain = substr($bodyPlain, 0, 500);
                }

                $isNew = $conversation->threads()->count() <= 1;
                $header = ($isNew ? 'Nuevo ticket #' : 'Nueva respuesta en ticket #') . (string) ($conversation->number ?? $conversation->id);
                $lines = [
                    $header,
                    'Cliente: ' . ($customerName !== '' ? $customerName : 'Sin nombre') . ($customerEmail !== '' ? ' (' . $customerEmail . ')' : ''),
                    'Asunto: ' . (string) ($conversation->subject ?? ''),
                ];
                if ($bodyPlain !== '') {
                    $lines[] = $bodyPlain;
                }
                if (function_exists('url')) {
                    $lines[] = url('/conversation/' . $conversation->id);
                }

                $res = (new OrigenClient(Settings::config()))->sendTicketNotification([
                    'text' => implode("\n", $lines),
                    'conversation_id' => (int) $conversation->id,
                    'thread_id' => (int) $thread->id,
                ]);

                if (empty($res['ok'])) {
                    Diagnostics::error('ticket_notify', (string) ($res['error'] ?? 'notify_failed'), [
                        'conversation_id' => (int) $conversation->id,
                        'thread_id' => (int) $thread->id,
                        'status' => (int) ($res['status'] ?? 0),
                    ]);
                }
            } catch (\Throwable $exception) {
                $shortLoc = basename($exception->getFile()) . ':' . $exception->getLine();
                Diagnostics::error('ticket_notify', get_class($exception) . ' @ ' . $shortLoc);
                if (class_exists('\Log')) {
                    \Log::error('OrigenSaludWhatsApp ticket_notify: ' . $exception->getMessage(), [
                        'location' => $shortLoc,
                    ]);
                }
            }
        });
    }
}
