<?php

namespace Modules\OrigenSaludWhatsApp\Http\Controllers;

use App\Mailbox;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\OrigenSaludWhatsApp\Services\Diagnostics;
use Modules\OrigenSaludWhatsApp\Services\OrigenClient;
use Modules\OrigenSaludWhatsApp\Services\Settings;

/**
 * Pantalla administrativa del módulo.
 *
 * Solo permite activar/desactivar el canal, elegir el buzón y ejecutar
 * diagnósticos. No expone ni permite editar el secreto compartido, el API Key
 * o el Session ID de OpenWA: esas credenciales viven únicamente en Origen.
 */
class AdminController extends Controller
{
    public function index()
    {
        $config = Settings::config();
        $mailboxes = Mailbox::orderBy('name')->get(['id', 'name']);

        $selectedMailboxId = (int) ($config['mailbox_id'] ?? 0);

        // Nunca se pasa el secreto compartido ni credenciales de OpenWA a la
        // vista: solo estado y valores operativos no sensibles.
        return view('origensaludwhatsapp::admin', [
            'enabled' => !empty($config['enabled']),
            'origenBaseUrl' => (string) ($config['origen_base_url'] ?? ''),
            'webhookPath' => (string) ($config['webhook_path'] ?? ''),
            'healthPath' => (string) ($config['health_path'] ?? ''),
            'mailboxes' => $mailboxes,
            'selectedMailboxId' => $selectedMailboxId,
            'secretConfigured' => Settings::secretConfigured(),
            'recentErrors' => Diagnostics::recent(10),
        ]);
    }

    public function save(Request $request)
    {
        $mailboxId = (int) $request->input('mailbox_id', 0);

        if ($mailboxId <= 0 || !Mailbox::where('id', $mailboxId)->exists()) {
            return redirect()->route('origensaludwhatsapp.admin.index')
                ->with('flash_error', __('Seleccione un buzón válido.'));
        }

        $enabled = $request->has('enabled');

        // Salvaguarda: no se puede activar sin secreto compartido configurado
        // en el entorno. El secreto nunca se guarda en la base de datos.
        if ($enabled && !Settings::secretConfigured()) {
            return redirect()->route('origensaludwhatsapp.admin.index')
                ->with('flash_error', __('Configure ORIGEN_WHATSAPP_SHARED_SECRET en el entorno antes de activar el canal.'));
        }

        Settings::save($enabled, $mailboxId);

        return redirect()->route('origensaludwhatsapp.admin.index')
            ->with('flash_success', __('Configuración guardada.'));
    }

    public function test()
    {
        $client = new OrigenClient(Settings::config());
        $result = $client->healthCheck();

        if (!empty($result['ok'])) {
            return redirect()->route('origensaludwhatsapp.admin.index')
                ->with('flash_success', __('Origen Salud respondió correctamente (HTTP :status).', [
                    'status' => (int) $result['status'],
                ]));
        }

        Diagnostics::error('admin_test', (string) ($result['error'] ?? 'origen_unhealthy'), [
            'http_status' => (int) ($result['status'] ?? 0),
        ]);

        return redirect()->route('origensaludwhatsapp.admin.index')
            ->with('flash_error', __('No se pudo verificar Origen Salud (:error, HTTP :status).', [
                'error' => (string) ($result['error'] ?? 'unknown'),
                'status' => (int) ($result['status'] ?? 0),
            ]));
    }

    public function clearErrors()
    {
        Diagnostics::clear();

        return redirect()->route('origensaludwhatsapp.admin.index')
            ->with('flash_success', __('Diagnósticos recientes eliminados.'));
    }
}
