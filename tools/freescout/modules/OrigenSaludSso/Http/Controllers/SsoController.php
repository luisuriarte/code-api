<?php

namespace Modules\OrigenSaludSso\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Modules\OrigenSaludSso\Exceptions\IdentityConflictException;
use Modules\OrigenSaludSso\Http\Middleware\OrigenSsoCustomerAuth;
use Modules\OrigenSaludSso\Services\CustomerResolver;
use Modules\OrigenSaludSso\Services\OrigenSsoClient;

class SsoController extends Controller
{
    public function callback(Request $request, OrigenSsoClient $client, CustomerResolver $resolver)
    {
        if (!config('origensaludsso.enabled')) {
            return response()->view('origensaludsso::error', [
                'message' => 'SSO de Origen Salud deshabilitado.',
                'portalUrl' => config('origensaludsso.portal_url'),
            ], 503);
        }

        if (!$this->isValidOrigin($request)) {
            Log::warning('OrigenSaludSso: callback rechazado por origen no autorizado', [
                'origin' => (string) $request->headers->get('Origin'),
            ]);

            return response()->view('origensaludsso::error', [
                'message' => 'El acceso SSO no proviene del Portal de Clientes autorizado.',
                'portalUrl' => config('origensaludsso.portal_url'),
            ], 403);
        }

        $rawTicket = trim((string) $request->input('ticket', ''));
        $result = $client->consumeTicket($rawTicket);

        if (empty($result['ok']) || !is_array($result['data'] ?? null)) {
            Log::warning('OrigenSaludSso: intento de callback SSO rechazado', [
                'reason' => $result['error'] ?? 'unknown',
            ]);

            return response()->view('origensaludsso::error', [
                'message' => 'No pudimos validar tu acceso SSO. Volvé a intentarlo desde el Portal de Clientes.',
                'portalUrl' => config('origensaludsso.portal_url'),
            ], 401);
        }

        $identity = $result['data'];
        $user = $identity['user'] ?? [];
        $org = $identity['organization'] ?? [];
        $membership = $identity['membership'] ?? [];

        if (($user['status'] ?? '') !== 'active'
            || ($org['status'] ?? '') !== 'active'
            || ($membership['status'] ?? '') !== 'active'
            || empty($user['email_verified'])
        ) {
            return response()->view('origensaludsso::error', [
                'message' => 'Tu usuario u organización no se encuentran activos para acceder a soporte.',
                'portalUrl' => config('origensaludsso.portal_url'),
            ], 403);
        }

        try {
            $resolved = $resolver->resolveAndSync($identity);
        } catch (IdentityConflictException $e) {
            Log::warning('OrigenSaludSso: identidad en conflicto entre organizaciones', [
                'origen_user_id' => (int) ($user['id'] ?? 0),
                'origen_org_id' => (int) ($org['id'] ?? 0),
            ]);

            return response()->view('origensaludsso::error', [
                'message' => 'Este correo ya está vinculado a otra organización en Soporte. Contactá al equipo de soporte para revisar el caso.',
                'portalUrl' => config('origensaludsso.portal_url'),
            ], 409);
        }

        // Prevención estricta contra session fixation.
        $request->session()->regenerate(true);
        $request->session()->put(OrigenSsoCustomerAuth::SESSION_KEY, [
            'user_id' => $resolved['user_id'],
            'org_id' => $resolved['org_id'],
            'org_code' => (string) ($org['code'] ?? ''),
            'org_name' => (string) ($org['legal_name'] ?? ''),
            'customer_id' => $resolved['customer_id'],
            'email' => (string) ($user['email'] ?? ''),
            'full_name' => (string) ($user['full_name'] ?? ''),
            'role_code' => (string) ($membership['role_code'] ?? ''),
            'permissions' => is_array($membership['permissions'] ?? null) ? $membership['permissions'] : [],
            'authenticated_at' => time(),
            'expires_at' => time() + (int) config('origensaludsso.session_ttl', 3600),
        ]);

        Log::info('OrigenSaludSso: sesión SSO iniciada', [
            'origen_user_id' => $resolved['user_id'],
            'origen_org_id' => $resolved['org_id'],
            'freescout_customer_id' => $resolved['customer_id'],
        ]);

        return redirect()->route('origensaludsso.tickets.index');
    }

    public function logout(Request $request)
    {
        $session = $request->session()->get(OrigenSsoCustomerAuth::SESSION_KEY);
        if (is_array($session)) {
            Log::info('OrigenSaludSso: cierre de sesión SSO', [
                'origen_user_id' => $session['user_id'] ?? null,
                'origen_org_id' => $session['org_id'] ?? null,
            ]);
        }

        $request->session()->forget(OrigenSsoCustomerAuth::SESSION_KEY);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->away((string) config('origensaludsso.portal_url', 'https://med.origen.ar/portal-clientes'));
    }

    /**
     * El POST del navegador debe provenir del portal configurado. Sin esta
     * comprobación un tercero podría inducir un login CSRF con un ticket ajeno.
     */
    private function isValidOrigin(Request $request): bool
    {
        $expected = $this->expectedOrigin();
        if ($expected === '') {
            Log::error('OrigenSaludSso: ORIGEN_SSO_EXPECTED_ORIGIN/PORTAL_URL inválidos');

            return false;
        }

        $origin = trim((string) $request->headers->get('Origin'));
        if ($origin === '') {
            $referer = trim((string) $request->headers->get('Referer'));
            $parts = $referer !== '' ? parse_url($referer) : null;
            if (is_array($parts) && !empty($parts['scheme']) && !empty($parts['host'])) {
                $origin = $parts['scheme'] . '://' . $parts['host']
                    . (!empty($parts['port']) ? ':' . $parts['port'] : '');
            }
        }

        return $origin !== '' && hash_equals($expected, rtrim($origin, '/'));
    }

    private function expectedOrigin(): string
    {
        $configured = rtrim(trim((string) config('origensaludsso.expected_origin', '')), '/');
        if ($configured !== '') {
            return $configured;
        }

        $portal = trim((string) config('origensaludsso.portal_url', ''));
        $parts = $portal !== '' ? parse_url($portal) : null;
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        return $parts['scheme'] . '://' . $parts['host']
            . (!empty($parts['port']) ? ':' . $parts['port'] : '');
    }
}
