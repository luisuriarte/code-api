<?php
/** @var string $target_url */
/** @var string $ticket */
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex,nofollow">
    <title>Redirigiendo a Soporte...</title>
</head>
<body>
    <p>Redirigiendo al portal de soporte de forma segura...</p>
    <form id="origen-sso-form" method="post" action="<?= htmlspecialchars($target_url, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="ticket" value="<?= htmlspecialchars($ticket, ENT_QUOTES, 'UTF-8') ?>">
        <noscript>
            <button type="submit">Continuar a Soporte</button>
        </noscript>
    </form>
    <script>document.getElementById('origen-sso-form').submit();</script>
</body>
</html>
