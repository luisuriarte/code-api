<?php

declare(strict_types=1);

namespace OrigenSalud\Portal;

use OrigenSalud\Portal\Admin\AdminGuard;
use OrigenSalud\Portal\Controllers\AboutController;
use OrigenSalud\Portal\Controllers\AdminAuthController;
use OrigenSalud\Portal\Controllers\AdminCatalogController;
use OrigenSalud\Portal\Controllers\AdminContextController;
use OrigenSalud\Portal\Controllers\AdminHomeController;
use OrigenSalud\Portal\Controllers\AdminInvitationController;
use OrigenSalud\Portal\Controllers\AdminMembershipController;
use OrigenSalud\Portal\Controllers\AdminOrganizationController;
use OrigenSalud\Portal\Controllers\AdminRelationController;
use OrigenSalud\Portal\Controllers\AdminUvrController;
use OrigenSalud\Portal\Controllers\BrowseController;
use OrigenSalud\Portal\Controllers\CommercialOperationsController;
use OrigenSalud\Portal\Controllers\ContactController;
use OrigenSalud\Portal\Controllers\DentarController;
use OrigenSalud\Portal\Controllers\HomeController;
use OrigenSalud\Portal\Controllers\OftarController;
use OrigenSalud\Portal\Controllers\ServiceRequestController;
use OrigenSalud\Web\I18n;

/**
 * Enrutador del portal. Resuelve /{locale}/{sección} y mantiene redirecciones
 * legacy mientras se migran las páginas existentes.
 */
final class Router
{
    public function dispatch(): void
    {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';

        // Las rutas legacy viven fuera del árbol /{locale}. Se redirigen con
        // 301 a la URL canónica localizada (SEO-04/SEO-09). No se sirven aquí
        // para evitar duplicados con ?lang=.
        if ($path === '/docs' || $path === '/docs/') {
            $this->redirectLegacyPage('/docs');

            return;
        }

        if ($path === '/uvr' || $path === '/uvr/') {
            $this->redirectLegacyPage('/uvr');

            return;
        }

        if ($path === '/manuales' || $path === '/manuales/') {
            $this->redirectLegacyPage('/manuales');

            return;
        }

        // /search es una ruta funcional (noindex,follow). Se sirve desde el
        // front controller porque Nginx no la reescribe y el .htaccess de
        // Apache no aplica en producción (SEO-02).
        if ($path === '/search' || $path === '/search/') {
            if ($path === '/search/') {
                $this->redirect('/search' . $this->querySuffix(), 301);

                return;
            }

            $standalone = dirname(__DIR__) . '/web/search.php';

            if (is_file($standalone)) {
                require $standalone;
                exit;
            }
        }

        // Operaciones comerciales: área interna separada del gobierno de
        // catálogos. Comparte la sesión interna, no el menú de /admin.
        if ($path === '/operaciones' || str_starts_with($path, '/operaciones/')) {
            $this->operations($path);

            return;
        }

        // Panel de administración (Fase 1). Va antes del router localized:
        // /admin no lleva prefijo de idioma y tiene guardias propias.
        if ($path === '/admin' || str_starts_with($path, '/admin/')) {
            $this->admin($path);

            return;
        }

        // Normalización de variantes equivalentes (SEO-08): caja del locale,
        // barra final y forma de la home. Solo se redirige cuando la URL es
        // realmente equivalente; los parámetros funcionales se conservan.
        if (preg_match('#^/([^/]+)(/.*)?$#', $path, $normalized) === 1) {
            $canonicalLocale = I18n::canonical($normalized[1]);

            if ($canonicalLocale !== null) {
                $rest = (string) ($normalized[2] ?? '');
                $rest = $rest === '' ? '' : rtrim($rest, '/');
                $normalizedPath = '/' . $canonicalLocale . ($rest === '' ? '/' : $rest);

                if ($path !== $normalizedPath) {
                    $this->redirect($normalizedPath . $this->querySuffix(), 301);

                    return;
                }
            }
        }

        if ($path === '/') {
            // Entrada única: cookie explícita → Accept-Language → default.
            // Se mantiene 302 porque el destino depende de cabeceras/cookie.
            if (!headers_sent()) {
                header('Vary: Accept-Language, Cookie');
            }

            $this->redirect('/' . I18n::resolveEntry() . '/', 302);

            return;
        }

        if (preg_match('#^/([^/]+)(/.*)?$#', $path, $matches) !== 1) {
            $this->notFound();

            return;
        }

        $locale = I18n::canonical($matches[1]);

        if ($locale === null) {
            $this->notFound();

            return;
        }

        I18n::boot($locale);
        if (!headers_sent()) {
            header('Content-Language: ' . $locale);
        }

        $section = trim((string) ($matches[2] ?? ''), '/');
        $currentPath = '/' . $locale . '/' . ($section === '' ? '' : $section);

        $this->route($locale, $section, $currentPath);
    }

    private function route(string $locale, string $section, string $currentPath): void
    {
        if ($section === '') {
            HomeController::index($locale, $currentPath);

            return;
        }

        if ($section === 'docs') {
            $this->standalone('/docs', $locale);

            return;
        }

        if ($section === 'uvr') {
            $this->standalone('/uvr', $locale);

            return;
        }

        if ($section === 'manuales' || str_starts_with($section, 'manuales/')) {
            $this->standalone('/manuales', $locale);

            return;
        }

        if ($section === 'terminos') {
            $this->legal($locale, $currentPath, 'terms');

            return;
        }

        if ($section === 'privacidad') {
            $this->legal($locale, $currentPath, 'privacy');

            return;
        }

        if ($section === 'dentar') {
            DentarController::index($locale, $currentPath);

            return;
        }

        if ($section === 'oftar') {
            OftarController::index($locale, $currentPath);

            return;
        }

        if ($section === 'browse') {
            BrowseController::index($locale, $currentPath);

            return;
        }

        if (str_starts_with($section, 'browse/')) {
            $id = substr($section, strlen('browse/'));

            if ($id === '' || str_contains($id, '/')) {
                $this->notFound($locale, $currentPath);

                return;
            }

            BrowseController::detail($locale, $currentPath, $id);

            return;
        }

        if ($section === 'about') {
            AboutController::index($locale, $currentPath);

            return;
        }

        if ($section === 'contact') {
            $this->contact($locale, $currentPath);

            return;
        }

        if ($section === 'contact/send') {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                $this->notFound($locale, $currentPath);

                return;
            }

            ContactController::submit($locale);

            return;
        }

        if ($section === 'solicitud') {
            // UX-07: si el flag oculta los enlaces, la ruta tampoco se publica.
            if (!Config::serviceRequestLinkEnabled()) {
                $this->notFound($locale, $currentPath);

                return;
            }

            ServiceRequestController::index($locale, $currentPath);

            return;
        }

        if (str_starts_with($section, 'solicitud/') && !Config::serviceRequestLinkEnabled()) {
            $this->notFound($locale, $currentPath);

            return;
        }

        $postActions = [
            'solicitud/agregar' => 'add',
            'solicitud/quitar' => 'remove',
            'solicitud/restar' => 'decrement',
            'solicitud/enviar' => 'send',
        ];
        if (isset($postActions[$section])) {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                $this->notFound($locale, $currentPath);

                return;
            }

            ServiceRequestController::{$postActions[$section]}($locale);

            return;
        }

        $this->notFound($locale, $currentPath);
    }

    /** Rutas del panel: /admin, /admin/login, /admin/forgot, /admin/reset, /admin/audit, /admin/logout. */
    private function admin(string $path): void
    {
        AdminGuard::requireSecure();
        I18n::boot();
        if (!headers_sent()) {
            header('Content-Language: ' . I18n::locale());
        }

        $section = trim(substr($path, strlen('/admin')), '/');
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if ($section === '') {
            if ($method !== 'GET') {
                $this->notFound(I18n::locale(), $path);

                return;
            }

            // El panel exige sesión válida; AdminGuard redirige a /admin/login.
            AdminHomeController::index();

            return;
        }

        if ($section === 'login') {
            if ($method === 'POST') {
                AdminAuthController::loginSubmit();

                return;
            }

            AdminAuthController::login();

            return;
        }

        if ($section === 'logout') {
            if ($method !== 'POST') {
                $this->notFound(I18n::locale(), $path);

                return;
            }

            AdminAuthController::logout();

            return;
        }

        if ($section === 'forgot') {
            if ($method === 'POST') {
                AdminAuthController::forgotSubmit();

                return;
            }

            AdminAuthController::forgot();

            return;
        }

        if ($section === 'reset') {
            if ($method === 'POST') {
                AdminAuthController::resetSubmit();

                return;
            }

            AdminAuthController::reset();

            return;
        }

        if ($section === 'audit' && $method === 'GET') {
            AdminHomeController::audit();

            return;
        }

        // La antigua ruta comercial ya no vive en /admin: se conserva solo
        // como redirección a su nueva área de operaciones.
        if ($section === 'commercial' || str_starts_with($section, 'commercial/')) {
            $this->redirect('/operaciones/' . $section);

            return;
        }

        // CRUD auditable de relaciones, mapeos y pares CAO/Regional ↔ OFT-PR.
        if ($this->relations($section, $method)) {
            return;
        }

        // Gestión (M2): rutas con identificadores y acciones.
        $segments = $section === '' ? [] : explode('/', $section);

        if ($this->governance($segments, $method, $path)) {
            return;
        }

        $this->notFound(I18n::locale(), $path);
    }

    /** Área interna de operaciones comerciales: vínculos y solicitudes. */
    private function operations(string $path): void
    {
        AdminGuard::requireSecure();
        I18n::boot();
        if (!headers_sent()) {
            header('Content-Language: ' . I18n::locale());
        }

        $section = trim(substr($path, strlen('/operaciones')), '/');
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if ($section === '') {
            $this->redirect('/operaciones/commercial');

            return;
        }

        if ($this->commercial($section, $method, $path)) {
            return;
        }

        $this->notFound(I18n::locale(), $path);
    }

    /** Rutas de operaciones comerciales: vínculos y solicitudes. */
    private function commercial(string $section, string $method, string $path): bool
    {
        if ($section === 'commercial') {
            if ($method !== 'GET') {
                $this->notFound(I18n::locale(), $path);

                return true;
            }
            CommercialOperationsController::index();

            return true;
        }

        if ($section === 'commercial/requests') {
            if ($method !== 'GET') {
                $this->notFound(I18n::locale(), $path);

                return true;
            }
            CommercialOperationsController::requests();

            return true;
        }

        if (preg_match('#^commercial/organizations/(\d+)$#', $section, $matches) === 1) {
            if ($method !== 'GET') {
                $this->notFound(I18n::locale(), $path);

                return true;
            }
            CommercialOperationsController::organization((int) $matches[1]);

            return true;
        }

        $organizationActions = [
            'tax-id' => 'taxId',
            'search' => 'search',
            'link' => 'link',
            'unlink' => 'unlink',
        ];
        if (preg_match('#^commercial/organizations/(\d+)/([a-z-]+)$#', $section, $matches) === 1) {
            $action = $organizationActions[$matches[2]] ?? null;
            if ($action === null || $method !== 'POST') {
                $this->notFound(I18n::locale(), $path);

                return true;
            }
            CommercialOperationsController::{$action}((int) $matches[1]);

            return true;
        }

        if (preg_match('#^commercial/reviews/(\d+)/resolve$#', $section, $matches) === 1) {
            if ($method !== 'POST') {
                $this->notFound(I18n::locale(), $path);

                return true;
            }
            CommercialOperationsController::review((int) $matches[1]);

            return true;
        }

        if (preg_match('#^commercial/requests/(\d+)$#', $section, $matches) === 1) {
            if ($method !== 'GET') {
                $this->notFound(I18n::locale(), $path);

                return true;
            }
            CommercialOperationsController::request((int) $matches[1]);

            return true;
        }

        // Vista previa del PDF: misma sesión y permiso que el detalle.
        if (preg_match('#^commercial/requests/(\d+)/pdf$#', $section, $matches) === 1) {
            if ($method !== 'GET') {
                $this->notFound(I18n::locale(), $path);

                return true;
            }
            CommercialOperationsController::requestPdf((int) $matches[1]);

            return true;
        }

        $requestActions = [
            'status' => 'requestStatus',
            'information' => 'requestInformation',
            'note' => 'requestNote',
        ];
        if (preg_match('#^commercial/requests/(\d+)/([a-z]+)$#', $section, $matches) === 1) {
            $action = $requestActions[$matches[2]] ?? null;
            if ($action === null || $method !== 'POST') {
                $this->notFound(I18n::locale(), $path);

                return true;
            }
            CommercialOperationsController::{$action}((int) $matches[1]);

            return true;
        }

        return false;
    }

    /** Rutas planas para el CRUD auditable de relaciones. */
    private function relations(string $section, string $method): bool
    {
        if ($section === 'relations') {
            if ($method === 'GET') {
                AdminRelationController::index();

                return true;
            }

            if ($method === 'POST') {
                $operation = $_POST['op'] ?? '';

                if ($operation === 'create') {
                    AdminRelationController::create();
                } elseif ($operation === 'update') {
                    AdminRelationController::update();
                } elseif ($operation === 'delete') {
                    AdminRelationController::delete();
                } else {
                    $this->notFound(I18n::locale(), '/admin/relations');

                    return true;
                }

                return true;
            }

            return false;
        }

        return false;
    }

    /**
     * @param list<string> $segments
     */
    private function governance(array $segments, string $method, string $path): bool
    {
        $count = count($segments);
        $first = $segments[0] ?? '';
        $id = isset($segments[1]) && ctype_digit($segments[1]) ? (int) $segments[1] : 0;

        if ($this->catalogs($segments, $method)) {
            return true;
        }

        if ($this->uvr($segments, $method)) {
            return true;
        }

        if ($first === 'organizations' && $id > 0) {
            if ($count === 2) {
                if ($method === 'GET') {
                    AdminOrganizationController::show($id);

                    return true;
                }

                if ($method === 'POST') {
                    AdminOrganizationController::update($id);

                    return true;
                }

                return false;
            }

            if ($count === 3 && $method === 'POST') {
                $action = $segments[2];

                if ($action === 'deactivate') {
                    AdminOrganizationController::deactivate($id);

                    return true;
                }

                if ($action === 'reactivate') {
                    AdminOrganizationController::reactivate($id);

                    return true;
                }

                if ($action === 'members') {
                    AdminOrganizationController::assignMember($id);

                    return true;
                }
            }

            return false;
        }

        if ($first === 'organizations' && $count === 1) {
            if ($method === 'GET') {
                AdminOrganizationController::index();

                return true;
            }

            if ($method === 'POST') {
                AdminOrganizationController::store();

                return true;
            }

            return false;
        }

        if ($first === 'invitations' && $id > 0 && $count === 3 && $method === 'POST') {
            if ($segments[2] === 'resend') {
                AdminInvitationController::resend($id);

                return true;
            }

            if ($segments[2] === 'revoke') {
                AdminInvitationController::revoke($id);

                return true;
            }

            return false;
        }

        if ($first === 'invitations' && $count === 1) {
            if ($method === 'GET') {
                AdminInvitationController::index();

                return true;
            }

            if ($method === 'POST') {
                AdminInvitationController::store();

                return true;
            }

            return false;
        }

        if ($first === 'invite' && $count === 1 && $method === 'GET') {
            AdminInvitationController::showAccept();

            return true;
        }

        if ($first === 'invite' && $count === 2 && $segments[1] === 'accept' && $method === 'POST') {
            AdminInvitationController::accept();

            return true;
        }

        if ($first === 'memberships' && $id > 0 && $count === 3
            && $segments[2] === 'status' && $method === 'POST'
        ) {
            AdminMembershipController::status($id);

            return true;
        }

        if ($first === 'grants' && $id > 0 && $count === 2 && $method === 'POST') {
            AdminMembershipController::grant($id);

            return true;
        }

        if ($first === 'context' && $count === 1 && $method === 'POST') {
            AdminContextController::switch();

            return true;
        }

        return false;
    }

    /**
     * Gestión de catálogos y códigos. Las escrituras del catálogo publicado
     * se hacen solo desde la base, previa aprobación.
     *
     * @param list<string> $segments
     */
    private function catalogs(array $segments, string $method): bool
    {
        if (($segments[0] ?? '') !== 'catalogs') {
            return false;
        }

        $count = count($segments);
        $second = $segments[1] ?? '';
        $third = $segments[2] ?? '';
        $fourth = $segments[3] ?? '';
        $proposalId = ctype_digit($third) ? (int) $third : 0;
        $itemId = ctype_digit($fourth) ? (int) $fourth : 0;

        if ($count === 1) {
            if ($method === 'GET') {
                AdminCatalogController::index();

                return true;
            }

            if ($method === 'POST') {
                AdminCatalogController::propose();

                return true;
            }

            return false;
        }

        if ($second === 'proposals') {
            if ($count === 2) {
                if ($method === 'GET') {
                    AdminCatalogController::proposals();

                    return true;
                }

                if ($method === 'POST') {
                    AdminCatalogController::propose();

                    return true;
                }

                return false;
            }

            if ($proposalId > 0 && $count === 3 && $method === 'GET') {
                AdminCatalogController::proposal($proposalId);

                return true;
            }

            if ($proposalId > 0 && $count === 4 && $method === 'POST') {
                if ($fourth === 'review') {
                    AdminCatalogController::review($proposalId);

                    return true;
                }

                if ($fourth === 'decide') {
                    AdminCatalogController::decide($proposalId);

                    return true;
                }

                if ($fourth === 'publish') {
                    AdminCatalogController::publish($proposalId);

                    return true;
                }
            }

            return false;
        }

        if ($second !== '' && !ctype_digit($second) && $count === 2 && $method === 'GET') {
            AdminCatalogController::show($second);

            return true;
        }

        if ($second !== '' && !ctype_digit($second) && $third === 'items'
            && $itemId > 0 && $count === 4 && $method === 'GET'
        ) {
            AdminCatalogController::item($second, $itemId);

            return true;
        }

        return false;
    }

    /**
     * Gestión UVR (vistas A–G). Todas las rutas cuelgan de /admin y pasan
     * por AdminGuard en el controlador; no se crean rutas /v1 ni /fhir.
     *
     * @param list<string> $segments
     */
    private function uvr(array $segments, string $method): bool
    {
        $count = count($segments);

        if (($segments[0] ?? '') !== 'uvr') {
            return false;
        }

        $second = $segments[1] ?? '';
        $third = $segments[2] ?? '';
        $fourth = $segments[3] ?? '';
        $secondId = ctype_digit($second) ? (int) $second : 0;
        $thirdId = ctype_digit($third) ? (int) $third : 0;

        if ($count === 1 && $method === 'GET') {
            AdminUvrController::index();

            return true;
        }

        $staticViews = [
            'catalogs' => 'catalogs',
            'tasks' => 'tasks',
            'compare' => 'compare',
            'methodologies' => 'methodologies',
            'monetary' => 'monetary',
        ];

        if ($count === 2 && $method === 'GET' && isset($staticViews[$second])) {
            $action = $staticViews[$second];
            AdminUvrController::$action();

            return true;
        }

        if ($second === 'proposals') {
            if ($count === 2) {
                if ($method === 'GET') {
                    AdminUvrController::proposals();

                    return true;
                }

                if ($method === 'POST') {
                    AdminUvrController::propose();

                    return true;
                }

                return false;
            }

            if ($thirdId > 0 && $count === 3 && $method === 'GET') {
                AdminUvrController::proposal($thirdId);

                return true;
            }

            if ($thirdId > 0 && $count === 4 && $method === 'POST') {
                if ($fourth === 'review') {
                    AdminUvrController::review($thirdId);

                    return true;
                }

                if ($fourth === 'decide') {
                    AdminUvrController::decide($thirdId);

                    return true;
                }
            }

            return false;
        }

        if ($second === 'valuations' && $thirdId > 0 && $count === 4
            && $fourth === 'publish' && $method === 'POST'
        ) {
            AdminUvrController::publish($thirdId);

            return true;
        }

        return false;
    }

    private function legal(string $locale, string $currentPath, string $document): void
    {
        $document = $document === 'privacy' ? 'privacy' : 'terms';

        View::render('legal/' . $document, [
            'locale' => $locale,
            'currentPath' => $currentPath,
            'pageTitle' => trans('legal.' . $document . '.meta_title', [], $locale),
            'pageDescription' => trans('legal.' . $document . '.meta_description', [], $locale),
        ]);
    }

    private function contact(string $locale, string $currentPath): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            ContactController::submit($locale);

            return;
        }

        ContactController::index($locale, $currentPath);
    }

    /**
     * Sirve una página standalone (Docs/UVR) dentro del router localizado.
     * El script recibe $pageLocale para fijar idioma y canonical sin depender
     * de la cookie ni de ?lang=.
     */
    private function standalone(string $target, string $locale): void
    {
        // Un `?lang=` sobre una ruta ya localizada es redundante y puede
        // contradecir el idioma de la URL. Se consolida en un solo salto.
        if (isset($_GET['lang'])) {
            $this->redirect(I18n::localizedPath($locale, $target) . $this->querySuffix(), 301);

            return;
        }

        $standaloneScripts = [
            '/docs' => 'docs.php',
            '/uvr' => 'uvr.php',
            '/manuales' => 'manuales.php',
        ];
        $script = dirname(__DIR__) . '/web/' . ($standaloneScripts[$target] ?? 'docs.php');

        if (!is_file($script)) {
            $this->notFound($locale, '/' . $locale . $target);

            return;
        }

        $pageLocale = $locale;
        $canonicalRoute = $target;
        require $script;
        exit;
    }

    /**
     * Redirige una URL legacy /docs o /uvr a su forma localizada.
     * Mapea alias (es, pt), conserva parámetros funcionales y descarta lang.
     */
    private function redirectLegacyPage(string $target): void
    {
        $locale = I18n::canonical(isset($_GET['lang']) && is_string($_GET['lang']) ? $_GET['lang'] : null)
            ?? I18n::DEFAULT_LOCALE;

        $this->redirect(I18n::localizedPath($locale, $target) . $this->querySuffix(), 301);
    }

    /** Conserva la query actual salvo el parámetro legacy lang. */
    private function querySuffix(): string
    {
        $query = $_GET;
        unset($query['lang']);
        $suffix = http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        return $suffix === '' ? '' : '?' . $suffix;
    }

    private function redirect(string $target, int $status = 302): void
    {
        header('Location: ' . $target, true, $status);
        exit;
    }

    private function notFound(?string $locale = null, string $currentPath = '/'): void
    {
        $locale = I18n::canonical($locale) ?? I18n::DEFAULT_LOCALE;

        if (I18n::locale() !== $locale) {
            I18n::boot($locale);
        }

        if (!headers_sent()) {
            header('Content-Language: ' . $locale);
        }

        http_response_code(404);
        View::render('errors/404', [
            'locale' => $locale,
            'currentPath' => $currentPath,
            'pageTitle' => trans('errors.not_found.title', [], $locale),
            'pageDescription' => trans('errors.not_found.description', [], $locale),
            'isErrorPage' => true,
            'pageRobots' => 'noindex',
        ]);
    }
}
