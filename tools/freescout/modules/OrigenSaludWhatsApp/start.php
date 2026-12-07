<?php

/*
|--------------------------------------------------------------------------
| OrigenSaludWhatsApp Module Bootstrap
|--------------------------------------------------------------------------
*/

if (!app()->routesAreCached()) {
    require __DIR__ . '/Routes/web.php';
}
