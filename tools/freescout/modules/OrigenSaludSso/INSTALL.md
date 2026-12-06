# Instalación y actualización en FreeScout

> Compatible con FreeScout `1.8.252` o superior. No instalar ni modificar módulos pagos.

## 1. Requisitos previos en Origen Salud (`code-api`)

1. Aplicar la migración aditiva `sql/10_portal_clientes/V13.001__sso_tickets.up.sql` en `origen_codes_portal_clientes` y verificarla con `V13.001__sso_tickets.verify.sql`.
2. Configurar las variables `FREESCOUT_SSO_*` en el `.env` de `code-api` (ver [CONFIGURATION.md](CONFIGURATION.md)).

## 2. Instalación del módulo en FreeScout

1. Copiar la carpeta `tools/freescout/modules/OrigenSaludSso` hacia `<FREESCOUT_ROOT>/Modules/OrigenSaludSso`.
2. Ajustar propietario/permisos (ej. `chown -R www-data:www-data Modules/OrigenSaludSso`).
3. Agregar las variables `ORIGEN_SSO_*` al `.env` de FreeScout.
4. No es necesario modificar `app/Http/Middleware/VerifyCsrfToken.php`: el módulo registra el grupo `origensso.web` (sesión y cookies, sin CSRF) solo para `POST /origen-sso/callback`, y valida el origen del POST contra `ORIGEN_SSO_EXPECTED_ORIGIN`.
5. Ejecutar migración y activar módulo:
   ```bash
   php artisan module:migrate OrigenSaludSso
   php artisan module:enable OrigenSaludSso
   php artisan freescout:clear-cache
   ```

## 3. CSP del portal de Origen Salud (obligatorio)

El flujo SSO usa una página intermedia en el portal que envía el ticket por `POST` a `https://soporte.uriarte.ar/origen-sso/callback`. La CSP del portal debe permitir ese destino en `form-action`:

```nginx
add_header Content-Security-Policy "... form-action 'self' https://soporte.uriarte.ar; ..." always;
```

Sin esto el navegador bloquea el envío del formulario y la pantalla queda en “Redirigiendo al portal de soporte…”, sin que FreeScout reciba el ticket. Si el dominio de soporte cambia, actualizar además `FREESCOUT_SSO_BASE_URL` y esta directiva.

## 4. Actualización

1. Reemplazar los archivos de `Modules/OrigenSaludSso` manteniendo `.env` intacto.
2. Ejecutar:
   ```bash
   php artisan module:migrate OrigenSaludSso
   php artisan freescout:clear-cache
   ```

## 5. Rollback del módulo

1. Deshabilitar el módulo (`php artisan module:disable OrigenSaludSso`).
2. Revertir la migración del módulo (`php artisan module:rollback OrigenSaludSso`). Solo elimina la tabla `origen_sso_identities` creada por el módulo; no toca conversaciones, clientes ni correos de FreeScout.
3. En Origen Salud, revertir `V13.001__sso_tickets.down.sql` y verificar con `V13.001__sso_tickets.verify_rollback.sql`.
4. Retirar las variables `ORIGEN_SSO_*` / `FREESCOUT_SSO_*` y limpiar caché.

> La desinstalación no borra conversaciones ni clientes creados durante el uso del módulo: son datos operativos de la mesa de ayuda.
