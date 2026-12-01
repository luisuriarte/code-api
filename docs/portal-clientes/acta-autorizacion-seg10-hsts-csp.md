# Acta de autorización SEG-10 — HSTS y CSP en el proxy

> **Estado: BORRADOR. NO AUTORIZADO. No ejecutar hasta la firma.**
> **Fecha:** 2026-11-30.
> **Responsable de firmar y ejecutar:** responsable del proyecto, con acceso al VPS.
> **Origen:** `docs/portal-clientes/checklist-seg10-proxy-hsts-csp.md` §2, §6;
> `docs/audit/informe-final.md:46,72`.
>
> Esta acta **no autoriza** cambios en `.env`, PHP-FPM ni en otros vhosts. Solo
> propone directivas en los dos archivos de nginx que sirven a los tres frentes
> evaluados. El asistente no accede al VPS.

## 1. Evidencia que funda la decisión

| Evidencia | Resultado |
|---|---|
| E1 sitio público | `200`; sin HSTS ni CSP; `x-frame-options: SAMEORIGIN` |
| E2 portal | `200`; sin HSTS ni CSP; `x-frame-options: DENY`; `nosniff` duplicado |
| E3 API | `401` (esperable); sin HSTS ni CSP |
| E4 | `301` → `https://med.origen.ar/es-AR/` |
| E5/E5b/E5c | HSTS existe solo en otros vhosts, con `max-age` dispares; 0 CSP |
| E6 | `require_https=true`; `trusted_proxy_ips` vacía |
| E9 | `200/200`; `X-Forwarded-Proto` del cliente no engaña la guardia |
| E5b | `fastcgi_param HTTPS $https if_not_empty;` confirma SEG-05 |
| E5d | `map $uri $portal_customer_frame_options` en `nginx.conf:87-90` (`default SAMEORIGIN`, portal `DENY`) |
| 4.1 | Backups copiados a `/root/seg10_*.bak.$TS`; `nginx -t` OK con 4 warnings por `server_name api.origen.ar` duplicado (el `.bak` se ignora) |

Decisión según la matriz del checklist: **el proxy no emite ninguna de las dos**,
por lo que se elige **nginx como única fuente**, sin `header()` de PHP.

## 2. Valores propuestos

- **HSTS:** `Strict-Transport-Security: max-age=300` sin `includeSubDomains` ni
  `preload`. Es el primer escalón; se amplía solo tras verificar.
- **CSP:** `Content-Security-Policy-Report-Only` con política conservadora. No
  se pasa a modo `enforce` en esta ventana.
- La política se restringe a recursos `same-origin` (confirmado en el repo:
  CSS/JS locales, sin CDN). Se incluye `https://api.origen.ar` en
  `connect-src`. Se admiten `'unsafe-inline'` en `script-src` y `style-src` de
  forma **provisional** porque hay `<script>` en línea en
  `web/uvr.php:679` y `web/docs.php:1113`; la eliminación con nonces/hashes es
  un trabajo posterior.
- **No se incluye `frame-ancestors`**: `X-Frame-Options` sigue siendo la única
  fuente (map `$portal_customer_frame_options`) hasta que se decida migrar.

## 3. Directivas exactas

### 3.1 `/etc/nginx/sites-enabled/med.origen.ar.conf`

Dentro del bloque `server` de `listen 443 ssl`, **después** de las líneas:

```nginx
    add_header X-Frame-Options $portal_customer_frame_options always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-XSS-Protection "1; mode=block" always;
```

Agregar exactamente:

```nginx
    add_header Strict-Transport-Security "max-age=300" always;
    add_header Content-Security-Policy-Report-Only "default-src 'self'; base-uri 'self'; form-action 'self'; object-src 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; connect-src 'self' https://api.origen.ar" always;
```

No agregar nada en `location /portal-clientes/`, `location ~ \.php$` ni en el
bloque de estáticos: el primero no emite la respuesta final y los otros dos
heredan o tienen su propia cabecera. Si la verificación 4.3 muestra que E1 o E2
no reciben las cabeceras, se corrige en `location ~ \.php$` antes de dar por
fallida la ventana.

### 3.2 `/etc/nginx/sites-enabled/api.origen.ar.conf`

`location /` y `location ~ \.php$` definen `add_header` propios, así que **no
heredan** del `server`. Agregar las dos líneas siguientes:

1. En `location /`, después de las tres líneas de CORS `Access-Control-Allow-*`
   que están fuera del bloque `if ($request_method = 'OPTIONS')`.
2. En `location ~ \.php$`, después de `add_header 'Access-Control-Allow-Origin' '*' always;`.

```nginx
        add_header Strict-Transport-Security "max-age=300" always;
        add_header Content-Security-Policy-Report-Only "default-src 'self'; base-uri 'self'; form-action 'self'; object-src 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; connect-src 'self' https://api.origen.ar" always;
```

No editar `/etc/nginx/sites-enabled/api.origen.ar.conf.bak.20261122155423` ni
ningún otro vhost. El `.bak` con `server_name` duplicado se trata en una
ventana separada.

## 4. Procedimiento de aplicación

### 4.1 Backup y comprobación previa

```bash
cd /var/www/html/origen.ar/code-api
TS=$(date +%Y%m%d_%H%M%S)
sudo cp -p /etc/nginx/sites-enabled/med.origen.ar.conf /root/seg10_med.origen.ar.conf.bak.$TS
sudo cp -p /etc/nginx/sites-enabled/api.origen.ar.conf /root/seg10_api.origen.ar.conf.bak.$TS
sudo nginx -t
sudo nginx -T 2>/dev/null | grep -n -B 2 -A 8 -F '$portal_customer_frame_options'
```

La última línea es E5d: debe mostrar el `map $uri $portal_customer_frame_options`.
Si no aparece, **detener** y revisar antes de seguir.

### 4.2 Aplicar

Editar los dos archivos con el contenido de la sección 3, luego:

```bash
sudo nginx -t
sudo systemctl reload nginx
```

### 4.3 Verificación inmediata

```bash
LOG=/root/seg10_post_$(date +%Y%m%d_%H%M%S).log
{
  for u in https://med.origen.ar/es-AR/ https://med.origen.ar/portal-clientes/es-AR/login https://api.origen.ar/v1/domains; do
    echo "URL=$u"
    curl -sS -o /dev/null -D - "$u" | grep -iE '^(HTTP/|strict-transport-security:|content-security-policy-report-only:|content-security-policy:|x-frame-options:|x-content-type-options:)'
  done
  php tests/run.php
} 2>&1 | tee "$LOG"
```

Esperado: una sola línea de HSTS y una sola de
`Content-Security-Policy-Report-Only` en cada frente; `x-frame-options` sin
cambios (`SAMEORIGIN`/`DENY`); `php tests/run.php` en verde.

## 5. Rollback

Si alguna cabecera falta, se duplica o aparece un `5xx`:

```bash
sudo cp -p /root/seg10_med.origen.ar.conf.bak.$TS /etc/nginx/sites-enabled/med.origen.ar.conf
sudo cp -p /root/seg10_api.origen.ar.conf.bak.$TS /etc/nginx/sites-enabled/api.origen.ar.conf
sudo nginx -t && sudo systemctl reload nginx
```

Repetir 4.3 hasta volver al estado E1…E3. HSTS con `max-age=300` se revierte
sin efecto persistente en navegadores; no se usó `preload`.

## 6. Ampliación posterior (no incluida)

- Subir `max-age` a `86400` y luego `31536000` solo tras verificación.
- `includeSubDomains` solo tras inventariar subdominios; `preload` requiere
  decisión explícita.
- Pasar CSP a `Content-Security-Policy` solo sin bloqueos inesperados.
- Quitar el `nosniff` duplicado del portal y retirar el `.bak` de
  `sites-enabled` en ventanas separadas.

## 7. Firmas

| # | Comprobación | Firma |
|---|---|---|
| F1 | Autorizo las directivas de la sección 3 en los dos archivos indicados | X |
| F2 | Confirmo backup y `nginx -t` previos (4.1) | X |
| F3 | Autorizo `systemctl reload nginx` en la ventana acordada | X |
| F4 | Ejecuté la verificación 4.3 y guardé el log sin secretos | X |
| F5 | Acepto el rollback de la sección 5 si falla alguna comprobación | X |

**No ejecutar ningún comando de la sección 4 mientras F1…F3 estén sin firmar.**

## 8. Fase 2

Las mejoras diferidas de la sección 6 se cerraron el 2026-12-01 bajo
`docs/portal-clientes/acta-autorizacion-seg10-fase2-hsts-csp.md`: HSTS `86400`,
CSP enforce y `nosniff` único, con sitio, portal y API conformes y `/admin` sin
bloqueos. Esta acta queda como registro de la fase 1 ejecutada.
