<?php

declare(strict_types=1);

use OrigenSalud\Web\I18n;

// Las páginas legacy (docs/uvr) definen sus propios enlaces ?lang= antes de
// incluir el header compartido. El portal, en cambio, los deriva de la ruta.
if (!isset($languageAlternates) || !is_array($languageAlternates)) {
    $languageAlternates = I18n::alternateLinks($currentPath);
}

require __DIR__ . '/language-dropdown.php';
