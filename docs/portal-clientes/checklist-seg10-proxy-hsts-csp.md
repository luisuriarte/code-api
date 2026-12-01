# Checklist SEG-10 — Evidencia del proxy y decisión HSTS/CSP

> **Estado: FASE 1 EJECUTADA el 2026-11-30; FASE 2 CERRADA el 2026-12-01 (HSTS `86400`, CSP enforce, `nosniff` único).**
> **Fecha:** 2026-11-29 (fase 1); 2026-12-01 (fase 2).
> **Responsable de completarla:** responsable del proyecto, con acceso al VPS.
> **Origen:** `docs/audit/informe-final.md:46,72,165,182` (SEG-05 / SEG-10) y
> `docs/audit/problemas-detectados.md:79-85,284-291`.
>
> Este documento **no autoriza** cambios en Nginx, PHP-FPM ni `.env`. Solo
> organiza la evidencia necesaria para decidir *dónde* emitir `Strict-Transport-Security`
> y `Content-Security-Policy`. El asistente no verifica el VPS por instrucción
> expresa del responsable.

## 1. Estado actual en el repositorio

| Frente | Cabeceras que sí existen | HSTS / CSP |
|---|---|---|
| Sitio público (`web/index.php`, `web/.htaccess`) | `nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `X-Frame-Options: SAMEORIGIN` (nginx) | Ausentes |
| Portal de clientes (`web/portal-clientes/index.php:14-20`) | `nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Cache-Control: private, no-store`; `X-Frame-Options` **solo de nginx** | Ausentes |
| API (`api/http/Response.php:21-37`, `api/.htaccess`) | `nosniff`, `Referrer-Policy: no-referrer`, `Cache-Control: no-store` | Ausentes |
| `/admin` (`portal/Controllers/AdminAuthController.php:119`) | `Referrer-Policy: no-referrer` en páginas con token | Ausentes |

`X-Frame-Options` tuvo un conflicto de doble emisión (PHP + nginx) y se resolvió
dejando **una sola fuente**: nginx (`acta-acceso-sitio-publico.md:113-139`,
regresión en `tests/run.php:3506-3511`). HSTS y CSP deben seguir el mismo
criterio: **una única fuente por cabecera**, nunca `add_header` y `header()`
superpuestos.

La guardia HTTPS del portal depende de `PORTAL_CUSTOMER_REQUIRE_HTTPS` y
`PORTAL_CUSTOMER_TRUSTED_PROXY_IPS` (`portal-clientes/Config.php:33-80`,
`web/portal-clientes/index.php:24-27`). Sin TLS detectado responde `403`;
`X-Forwarded-Proto: https` solo se acepta si `REMOTE_ADDR` está en la lista de
proxies de confianza (IP exacta o CIDR IPv4). Lista vacía = no confiar.

## 2. Evidencia a capturar en el VPS

Pegar salidas **sin secretos**. Dominios reales según el repositorio: sitio
público y portal `https://med.origen.ar`, API `https://api.origen.ar`.

| # | Evidencia | Comando sugerido | Estado |
|---|---|---|---|
| E1 | Cabeceras del sitio público | `curl -sS -o /dev/null -D - https://med.origen.ar/es-AR/` | Capturado 2026-11-30 |
| E2 | Cabeceras del portal de clientes | `curl -sS -o /dev/null -D - https://med.origen.ar/portal-clientes/es-AR/login` | Capturado 2026-11-30 |
| E3 | Cabeceras de la API (sin credenciales) | `curl -sS -o /dev/null -D - https://api.origen.ar/v1/domains` | Capturado 2026-11-30 |
| E4 | Redirección HTTP→HTTPS | `curl -sS -o /dev/null -D - http://med.origen.ar/es-AR/` | Capturado 2026-11-30 |
| E5 | Configuración vigente de nginx (solo líneas relevantes) | `nginx -T 2>&1 \| grep -iE 'add_header\|proxy_set_header\|X-Forwarded-Proto\|listen .*ssl\|Strict-Transport\|Content-Security'` | Capturado 2026-11-30 |
| E6 | Valores del entorno sin secretos | imprimir solo `PORTAL_CUSTOMER_REQUIRE_HTTPS` y `PORTAL_CUSTOMER_TRUSTED_PROXY_IPS` | Capturado 2026-11-30 |
| E7 | Duplicados actuales de cabeceras | contar líneas de cada cabecera en E1…E3 | Capturado 2026-11-30 |
| E8 | ¿Existe CSP/HSTS ya en el proxy? | `grep -iE 'strict-transport-security\|content-security-policy'` sobre E1…E5 | Capturado 2026-11-30 |

```text
E1  HSTS=ausente  CSP=ausente  X-Frame-Options=SAMEORIGIN (1)
    HTTP/2 200; cache-control=no-store, no-cache, must-revalidate;
    x-content-type-options=nosniff (1)
E2  HSTS=ausente  CSP=ausente  X-Frame-Options=DENY (1)
    HTTP/2 200; x-content-type-options=nosniff (2: PHP + nginx);
    referrer-policy=strict-origin-when-cross-origin;
    cache-control=private, no-store
E3  HSTS=ausente  CSP=ausente  HTTP=401 (esperable sin API key)
    x-content-type-options=nosniff (1); cache-control=no-store;
    referrer-policy=no-referrer
E4  código=301  Location=https://med.origen.ar/es-AR/
E6  require_https=true  trusted_proxy_ips=(no definida)
E8  fuentes_encontradas=4 directivas HSTS en nginx, todas en otros bloques
    server (max-age 31536000 ×2, 63072000 ×1, 63072000/includeSubDomains ×1;
    una sin `always`); 0 directivas CSP. Ninguna llega a los 3 frentes.
```

### E9 — Comportamiento de `X-Forwarded-Proto` (SEG-05)

Ejecutar sobre una ruta **pública y sin sesión** del portal, para no afectar
usuarios reales:

```bash
curl -sS -o /dev/null -w '%{http_code}\n' \
  -H 'X-Forwarded-Proto: http' \
  https://med.origen.ar/portal-clientes/es-AR/login
curl -sS -o /dev/null -w '%{http_code}\n' \
  -H 'X-Forwarded-Proto: https' \
  https://med.origen.ar/portal-clientes/es-AR/login
```

| Resultado | Interpretación |
|---|---|
| Ambos `200` | El proxy sobrescribe/ignora la cabecera del cliente; la guardia no es engañable desde fuera. |
| El primero `403` | La cabecera del cliente llega a PHP y `REMOTE_ADDR` figura como proxy de confianza: corregir **SEG-05 antes** de hablar de HSTS. |
| Otro resultado | Registrar código exacto y no concluir; revisar E5 y E6. |

```text
E9  spoof_http=200   spoof_https=200   conclusion=guardia no engañable desde
    fuera (el proxy sobrescribe X-Forwarded-Proto con $scheme o https). Como
    trusted_proxy_ips está vacía, el 200 no puede venir de la cabecera del
    cliente: TLS se detecta por la variable HTTPS que entrega nginx a PHP-FPM.
    Confirmar con E5b antes de cerrar SEG-05.
```

### E10 — Valores que ve PHP (opcional, con autorización)

Si E5/E9 no bastan, se puede usar un script temporal **fuera del repositorio**
que imprima únicamente `REMOTE_ADDR`, `HTTPS`, `HTTP_X_FORWARDED_PROTO` y la
lista de cabeceras recibidas. Debe eliminarse en la misma ventana y su creación
requiere autorización explícita. No imprimir cookies, tokens ni cuerpo.

```text
E10 ejecutado=  REMOTE_ADDR=  HTTPS=  X-Forwarded-Proto=  eliminado=
```

### 2.1 Bloque único de captura (sin secretos)

Listo para pegar en el VPS. Guarda E1…E9 en un log; no imprime cookies, tokens
ni valores de `.env`. Si alguna línea de `nginx -T` mostrara un valor sensible,
redactarlo antes de pegar la salida.

```bash
cd /var/www/html/origen.ar/code-api
LOG=/root/seg10_$(date +%Y%m%d_%H%M%S).log
SITE=https://med.origen.ar
API=https://api.origen.ar
PAT='^(HTTP/|strict-transport-security:|content-security-policy:|x-frame-options:|x-content-type-options:|referrer-policy:|cache-control:|location:)'

{
  echo "=== E1 sitio publico ==="
  curl -sS -o /dev/null -D - "$SITE/es-AR/" | grep -iE "$PAT" || echo "(sin coincidencias)"

  echo "=== E2 portal ==="
  curl -sS -o /dev/null -D - "$SITE/portal-clientes/es-AR/login" | grep -iE "$PAT" || echo "(sin coincidencias)"

  echo "=== E3 API ==="
  curl -sS -o /dev/null -D - "$API/v1/domains" | grep -iE "$PAT" || echo "(sin coincidencias)"

  echo "=== E4 http->https ==="
  curl -sS -o /dev/null -D - "http://med.origen.ar/es-AR/" | grep -iE '^(HTTP/|location:)' || echo "(sin coincidencias)"

  echo "=== E5 nginx ==="
  sudo nginx -T 2>&1 | grep -iE 'add_header|proxy_set_header|X-Forwarded-Proto|listen .*ssl|Strict-Transport|Content-Security' || echo "(sin coincidencias)"

  echo "=== E6 entorno sin secretos ==="
  php -r 'require "bootstrap.php"; require "portal-clientes/Config.php"; $a=OrigenSalud\CustomerPortal\Config::auth(); echo "require_https=",($a["require_https"]?"true":"false"),PHP_EOL; $v=getenv("PORTAL_CUSTOMER_TRUSTED_PROXY_IPS"); echo "trusted_proxy_ips=",($v===false?"(no definida)":$v),PHP_EOL;'

  echo "=== E7 duplicados ==="
  for u in "$SITE/es-AR/" "$SITE/portal-clientes/es-AR/login" "$API/v1/domains"; do
    echo "URL=$u"
    h=$(curl -sS -o /dev/null -D - "$u" | grep -iE '^(strict-transport-security|content-security-policy|x-frame-options):' || true)
    if [ -n "$h" ]; then echo "$h" | sort | uniq -c; else echo "(ninguna)"; fi
  done

  echo "=== E8 fuentes HSTS/CSP ==="
  for u in "$SITE/es-AR/" "$SITE/portal-clientes/es-AR/login" "$API/v1/domains"; do
    echo "URL=$u"
    curl -sS -o /dev/null -D - "$u" | grep -iE '^(strict-transport-security|content-security-policy):' || echo "(ninguna)"
  done
  echo "nginx:"
  sudo nginx -T 2>&1 | grep -iE 'strict-transport-security|content-security-policy' || echo "(ninguna)"

  echo "=== E9 X-Forwarded-Proto ==="
  for p in http https; do
    printf 'spoof_%s=' "$p"
    curl -sS -o /dev/null -w '%{http_code}\n' -H "X-Forwarded-Proto: $p" "$SITE/portal-clientes/es-AR/login"
  done
} 2>&1 | tee "$LOG"
echo "LOG=$LOG"
```

## 3. Matriz de decisión

| Escenario según E1…E10 | Decisión |
|---|---|
| El proxy emite HSTS y CSP correctos en los tres frentes, sin duplicados | No cambiar código; versionar la evidencia E1…E8 y cerrar SEG-10 como “verificado en proxy”. |
| El proxy no emite ninguna de las dos | Elegir una única fuente (recomendación: nginx) y ejecutar el plan de la sección 4. Sin HSTS mientras E4 no confirme redirección HTTPS. |
| El proxy emite solo una | Completar la faltante en la misma fuente; no agregar la ya presente desde PHP. |
| E9 muestra que la cabecera del cliente engaña a la guardia | Cerrar SEG-05 primero (sobrescribir `X-Forwarded-Proto` en nginx y revisar `PORTAL_CUSTOMER_TRUSTED_PROXY_IPS`). No emitir HSTS todavía. |
| Hay duplicados (E7 > 1) | Eliminar la fuente secundaria antes de agregar nada nuevo. |

## 4. Plan propuesto si hay que emitirlas

Orden y precauciones; **los valores exactos se deciden con la evidencia**, no se
inventan en esta plantilla.

1. **HSTS solo después de E4 y E9 favorables.** Empezar con `max-age` corto
   (por ejemplo `300`), verificar, y ampliar en etapas (`86400`, luego
   `31536000`). `includeSubDomains` solo tras inventariar subdominios; `preload`
   solo con decisión explícita por ser difícil de revertir.
2. **CSP en modo `Report-Only` primero.** No existe un endpoint de reportes en
   el repo: la observación se hace por consola del navegador y por E1…E3.
   Solo pasar a `Content-Security-Policy` cuando no haya bloqueos inesperados.
3. **Inventario previo** de scripts, estilos, fuentes y recursos externos de
   los tres frentes. No copiar una CSP genérica que rompa el portal, el panel
   `/admin` o la API.
4. **Una sola fuente por cabecera**, como en `X-Frame-Options`. Registrar en E7
   el conteo posterior: exactamente una línea por cabecera.
5. **Cambio con acta**: modificar nginx o PHP, recargar `nginx`/`php8.5-fpm`,
   ejecutar `php tests/run.php` y repetir E1…E3.
6. **Rollback**: quitar la directiva agregada, recargar el servicio y repetir
   E1…E3 hasta volver al estado registrado. Sin `preload`, HSTS se revierte
   reduciendo `max-age`.

## 5. Verificación posterior y cierre

| # | Comprobación | Estado |
|---|---|---|
| V1 | HSTS/CSP presentes o ausentes según la decisión de la sección 3 | Ejecutado: HSTS `max-age=300` y CSP `Report-Only` en los 3 frentes (4.3) |
| V2 | Una sola línea por cabecera en los tres frentes | Ejecutado para HSTS/CSP: 1 + 1 por frente, 0 `Content-Security-Policy` enforce. `nosniff` sigue duplicado en el portal (hallazgo preexistente) |
| V3 | `/es-AR/`, `/portal-clientes/es-AR/login` y `/v1/domains` sin `5xx` | Ejecutado: `200`, `200`, `401` (esperable sin API key) |
| V4 | Flujo de login del portal sigue funcionando (si CSP pasó a enforce) | No aplica: CSP quedó en `Report-Only`, no hubo enforce |
| V5 | Guardia HTTPS: petición sin TLS sigue respondiendo `403` | **No ejecutada literalmente**: nginx responde `301` a HTTPS antes de PHP (E4), así que el `403` interno no es observable desde fuera. Guardia verificada en código y E9 |
| V6 | `php tests/run.php` en verde tras el cambio | Ejecutado: `OK: 4220 comprobaciones` |
| V7 | Evidencia guardada en `docs/validation/logs/seg10_<fecha>.log` sin secretos | Ejecutado: `docs/validation/logs/seg10_20261130.log`; además `/root/seg10_post_*.log` |
| V8 | Decisión registrada y `informe-final.md:46,72,165,182` actualizado | Ejecutado: ver §6 y el informe final |

**Estado:** SEG-10 **cerrado en producción con una reserva de verificación**
(V5 no ejecutada literalmente por la redirección `301` del proxy). La decisión
se ejecutó bajo acta firmada F1…F5, sin `preload`, sin `includeSubDomains` y
con CSP en modo `Report-Only`. La ampliación de `max-age`, `includeSubDomains`,
CSP enforce y la corrección del `nosniff` duplicado quedan para ventanas
separadas. E10 no se ejecutó: no hizo falta.

## 6. Captura real del 2026-11-30 y decisión

Log sin secretos: `/root/seg10_20261130_101616.log` (capturado por el
responsable; el asistente no accedió al VPS).

**Decisión según la matriz de la sección 3 — caso "el proxy no emite ninguna":**
elegir **nginx como única fuente** para HSTS y CSP en los tres frentes. No se
modificó nginx, PHP-FPM ni `.env`: la ejecución del plan de la sección 4 queda
pendiente de acta y ventana de cambio.

- E4 confirma `301` a HTTPS, así que HSTS no está bloqueado por falta de TLS.
- E9 da `200/200`: la cabecera del cliente no engaña la guardia. SEG-05 queda
  *preliminarmente conforme*, pendiente de E5b.
- Las 4 directivas HSTS de E5 pertenecen a otros `server` blocks y **no llegan**
  a estos tres frentes (E8). No se pueden reutilizar "tal cual": difieren en
  `max-age` y una no usa `always`.
- CSP se introduciría primero como `Content-Security-Policy-Report-Only`.
  Inventario preliminar en el repo: CSS/JS/fuentes **same-origin**
  (`/assets/css/public.css`, `/assets/js/...`, layout de customer y admin). Hay
  `<script>` en línea en `web/uvr.php:679` y `web/docs.php:1113`, por lo que una
  CSP estricta sin `unsafe-inline`/nonces rompería esas páginas. El API es
  JSON, sin recursos cargables.
- **Hallazgo accesorio:** E2 muestra `x-content-type-options: nosniff` dos
  veces (PHP `web/portal-clientes/index.php:16` + `add_header` de nginx).
  Es el mismo patrón de duplicado que tuvo `X-Frame-Options`. No se cambia en
  este paso porque excede HSTS/CSP y requiere acta; queda registrado para la
  misma ventana de cambio.

### E5b — pendiente, necesario antes de escribir las directivas

Identificar los bloques `server` exactos y confirmar de dónde viene la variable
`HTTPS` que ve PHP:

```bash
sudo nginx -T 2>/dev/null | grep -n -B 12 -A 30 -E 'server_name[[:space:]]+(med\.origen\.ar|api\.origen\.ar)' | head -n 300
sudo nginx -T 2>/dev/null | grep -nE 'fastcgi_param[[:space:]]+HTTPS|map[[:space:]]+\$portal_customer_frame_options|proxy_set_header[[:space:]]+X-Forwarded-Proto' | head -n 80
```

**E5b capturado el 2026-11-30:**

- Bloques vigentes: `/etc/nginx/sites-enabled/med.origen.ar.conf` (líneas
  1566+) y `/etc/nginx/sites-enabled/api.origen.ar.conf` (líneas 236+).
  Ambos tienen `listen 80` con `return 301 https://$host$request_uri` y `listen
  443 ssl` con certificado wildcard de `origen.ar`.
- **SEG-05 confirmado:** los includes de `fastcgi_params` aportan
  `fastcgi_param HTTPS $https if_not_empty;` (líneas 352 y 380 del volcado),
  por lo que PHP recibe `HTTPS=on` en peticiones TLS sin depender de la
  cabecera del cliente. El `fastcgi_param HTTPS on;` de la línea 1203
  pertenece a otro vhost. Con `trusted_proxy_ips` vacía, E9 `200/200` es
  coherente y la guardia no es engañable.
- El bloque `med.origen.ar` ya tiene `add_header` a nivel `server`
  (`X-Frame-Options $portal_customer_frame_options`, `X-Content-Type-Options`,
  `X-XSS-Protection`; líneas 1594-1598). Es el punto de inserción natural para
  HSTS/CSP del sitio y del portal.
- El bloque `api.origen.ar` tiene `add_header` de CORS dentro de `location /`
  (líneas 273+). Por la regla de herencia de nginx, conviene agregar las
  cabeceras nuevas **en ese `location`**, no solo en `server`. Falta ver el
  bloque completo (E5c) antes de fijar la directiva exacta.
- **Riesgo accesorio:** `/etc/nginx/sites-enabled/api.origen.ar.conf.bak.20261122155423`
  también está en `sites-enabled` y repite `server_name api.origen.ar` en 80 y
  443. No se edita; queda registrado para una ventana separada, porque un
  `server_name` duplicado puede hacer que nginx ignore uno de los dos bloques.

### E5c — capturado el 2026-11-30

Bloques completos de `api.origen.ar.conf` y `med.origen.ar.conf`:

- **`med.origen.ar.conf`:** `location /` y `location ~ \.php$` **no definen
  `add_header`**, por lo que heredan las directivas del `server`. Agregar HSTS y
  CSP a nivel `server` alcanza a E1 (sitio) y a la respuesta final de E2
  (portal, que termina en `location ~ \.php$` vía `try_files`). La ubicación
  `location /portal-clientes/` sí define `add_header`, pero no es la que emite
  la respuesta final. El bloque de estáticos define `Cache-Control`, así que
  no heredaría las cabeceras nuevas.
  - El doble `nosniff` de E2 se explica: `web/portal-clientes/index.php:16` +
    `add_header X-Content-Type-Options` del `server`, heredado en
    `location ~ \.php$`.
- **`api.origen.ar.conf`:** `location /` (CORS + `OPTIONS` → `204`) y
  `location ~ \.php$` (`X-Cache-Status` + CORS) **sí definen `add_header`**, así
  que no heredan del `server`. Las cabeceras nuevas deben agregarse **en ambos
  `location`** para cubrir la API. La respuesta final de E3 (`401`) sale por
  `location ~ \.php$`.
- `fastcgi.conf` y `fastcgi_params` confirman `fastcgi_param HTTPS $https
  if_not_empty;` (SEG-05).
- El `map $uri $portal_customer_frame_options` está definido en `nginx.conf`
  (líneas 87-90: `default SAMEORIGIN`, `~^/portal-clientes(/|$) DENY`). El grep
  con `map[[:space:]]+\$portal_...` no lo encontró porque el primer argumento
  del `map` es `$uri`; E5d con búsqueda literal lo confirmó el 2026-11-30.
- **`nginx -t` (2026-11-30):** sintaxis OK, pero emite 4 warnings de
  `conflicting server name "api.origen.ar"` en 80 y 443. Confirma que el
  `.bak` de `sites-enabled` está cargado y es ignorado; el bloque vigente es
  el primero (`api.origen.ar.conf`). No se modifica en esta ventana.

**Decisión operativa:** sin cambios aplicados. El borrador
`acta-autorizacion-seg10-hsts-csp.md` propone HSTS `max-age=300` en los tres
frentes y CSP en modo `Report-Only`, con backup, verificación y rollback.
Requiere firma F1…F3 antes de tocar nginx. V1…V8 siguen sin marcar.

El retiro del `.bak` se ejecutó el 2026-11-30 bajo
`acta-autorizacion-limpieza-vhost-y-rotacion.md` §A (B1…B5 firmadas): el archivo
salió de `sites-enabled` conservándose fuera del web root, `nginx -t` quedó sin
los 4 avisos de `server_name` duplicado, el `real_ip` sigue intacto y la
verificación HTTP dio `401/200/200` y portal `200/200`. Rollback no ejecutado.

## 7. Fase 2 — cerrada el 2026-12-01

Las mejoras diferidas (HSTS `86400`, CSP enforce y `nosniff` único) se ejecutaron
bajo `docs/portal-clientes/acta-autorizacion-seg10-fase2-hsts-csp.md`. El primer
log del 10:30 era anterior a la aplicación; tras desplegar los dos archivos de
`web_server/` y recargar nginx, sitio, portal y API muestran HSTS `86400`, CSP
enforce, cero `Report-Only` y un solo `nosniff`. `/admin` funciona en navegador.
`php tests/run.php`: `OK: 4221 comprobaciones`.
