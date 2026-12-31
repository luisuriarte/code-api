<?php

declare(strict_types=1);

/**
 * Bootstrap del portal privado de clientes (/portal-clientes).
 *
 * Vive fuera del DocumentRoot, al igual que /portal, pero usa un namespace,
 * sesión, base y pepper propios. No comparte guardias ni identidad con
 * /admin ni con el portal público.
 */

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/portal/i18n/I18n.php';

// Transporte SMTP compartido: se carga directamente para no iniciar la sesión
// del portal público (portal/bootstrap.php llama a Session::start()).
require_once dirname(__DIR__) . '/portal/Config.php';
require_once dirname(__DIR__) . '/portal/Services/SmtpMailer.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'OrigenSalud\\CustomerPortal\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require_once $path;
    }
});

// Autoloader mínimo para clases compartidas del portal admin/público
// (p. ej. HttpClient). No carga portal/bootstrap.php para evitar iniciar
// la sesión del portal público.
spl_autoload_register(static function (string $class): void {
    $prefix = 'OrigenSalud\\Portal\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = dirname(__DIR__) . '/portal/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require_once $path;
    }
});

OrigenSalud\CustomerPortal\Services\CustomerSession::start();
