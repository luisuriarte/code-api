<?php

declare(strict_types=1);

/**
 * Área interna de operaciones. Reutiliza la sesión y el diseño del panel,
 * pero con navegación propia: el gobierno de catálogos vive en /admin.
 *
 * @var array<string, mixed> $current
 */

$adminNav = [
    ['/operaciones/commercial', 'admin.commercial.nav', 'link', 'commercial.link.read'],
    ['/operaciones/commercial/requests', 'admin.commercial.requests', 'inbox', 'commercial.request.review'],
    ['/admin', 'admin.home.title', 'layout-dashboard', null],
];
$adminBrandKey = 'admin.operations.brand';
$adminFooterKey = 'admin.operations.footer';
$adminHomeHref = '/operaciones/commercial';

require __DIR__ . '/admin.php';
