<?php

namespace Modules\OrigenSaludSso\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Middleware de sesión aislada para clientes SSO de Origen Salud.
 * Nunca utiliza el guard 'web' de agentes ni permite acceder al panel interno.
 */
class OrigenSsoCustomerAuth
{
    public const SESSION_KEY = 'origen_sso_customer';

    public function handle(Request $request, Closure $next)
    {
        if (!config('origensaludsso.enabled')) {
            return response()->view('origensaludsso::error', [
                'message' => 'El acceso SSO de soporte no está habilitado.',
                'portalUrl' => config('origensaludsso.portal_url'),
            ], 503);
        }

        $session = $request->session()->get(self::SESSION_KEY);
        if (!is_array($session) || empty($session['user_id']) || empty($session['org_id']) || empty($session['customer_id'])) {
            return response()->view('origensaludsso::error', [
                'message' => 'Tu sesión de soporte no es válida o expiró. Ingresá nuevamente desde Origen Salud.',
                'portalUrl' => config('origensaludsso.portal_url'),
            ], 401);
        }

        $expiresAt = (int) ($session['expires_at'] ?? 0);
        if ($expiresAt <= time()) {
            $request->session()->forget(self::SESSION_KEY);
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->view('origensaludsso::error', [
                'message' => 'Tu sesión de soporte expiró. Volvé a ingresar desde Origen Salud.',
                'portalUrl' => config('origensaludsso.portal_url'),
            ], 401);
        }

        return $next($request);
    }
}
