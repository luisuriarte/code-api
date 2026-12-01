# Acta de autorización SEG-10 fase 2 — HSTS, CSP enforce y `nosniff` único

> **Estado: BORRADOR. NO AUTORIZADO. No ejecutar hasta la firma.**
> **Fecha:** 2026-12-01.
> **Responsable de firmar y ejecutar:** responsable del proyecto, con acceso al VPS.
> **Origen:** `docs/portal-clientes/checklist-seg10-proxy-hsts-csp.md` §5–§6;
> `docs/portal-clientes/acta-autorizacion-seg10-hsts-csp.md`; `docs/audit/informe-final.md`.
>
> Esta acta **no autoriza** cambios en `.env`, en la base de datos, en la
> configuración de PHP-FPM ni en otros vhosts. Solo cubre los dos archivos de
> nginx que sirven a los tres frentes, la recarga de servicios y el despliegue
> del front controller del portal que deja de emitir `nosniff`.

## 1. Estado de partida

La fase 1 se ejecutó el 2026-11-30 bajo acta firmada y quedó así:

| Frente | HSTS | CSP | `nosniff` |
|---|---|---|---|
| Sitio público | `max-age=300` | `Report-Only` | 1 |
| Portal | `max-age=300` | `Report-Only` | **2 (PHP + nginx)** |
| API | `max-age=300` | `Report-Only` | 1 |

Evidencia: `docs/validation/logs/seg10_20261130.log`. La fase 1 no usó
`includeSubDomains` ni `preload`.

Decisiones del responsable para esta fase, registradas el 2026-12-01:

1. HSTS pasa a `max-age=86400`; `31536000` queda para una verificación posterior.
2. **No** se agrega `includeSubDomains` ni `preload`.
3. CSP pasa a modo enforce con la misma política de la fase 1.
4. El `nosniff` duplicado se corrige quitando el `header()` de PHP del portal;
   nginx queda como fuente única.

## 2. Alcance y condiciones

### 2.1 Archivos que se modifican

- `/etc/nginx/sites-enabled/med.origen.ar.conf`
- `/etc/nginx/sites-enabled/api.origen.ar.conf`
- `web/portal-clientes/index.php` (despliegue del cambio ya preparado en el repo)

No se modifica `nginx.conf`, el `map $uri $portal_customer_frame_options`, los
`.htaccess`, `.env`, PHP-FPM, la API ni la base de datos.

### 2.2 Inventario que sostiene el enforce

Revisión del repositorio antes de esta acta:

- Los tres frentes usan CSS/JS/fuentes locales; no hay CDN ni fuentes externas.
- Las llamadas de navegador a la API van a `https://api.origen.ar`, ya incluidas
  en `connect-src`.
- `web/uvr.php:679` y `web/docs.php:1113` tienen `<script>` en línea, por lo que
  se conserva `'unsafe-inline'` de forma provisional.
- No se agrega `frame-ancestors`: `X-Frame-Options` sigue siendo la única fuente.

### 2.3 Riesgo aceptado

CSP enforce puede bloquear un recurso no inventariado. Por eso la verificación
incluye los tres frentes y el rollback inmediato. HSTS `max-age=86400` es
reversible en el servidor, pero un navegador que ya recibió la cabecera puede
conservarla hasta 24 horas aunque se reduzca el valor.

## 3. Valores exactos

### 3.1 HSTS

Reemplazar en los tres lugares:

```nginx
add_header Strict-Transport-Security "max-age=300" always;
```

por:

```nginx
add_header Strict-Transport-Security "max-age=86400" always;
```

Sin `includeSubDomains`, sin `preload`.

### 3.2 CSP

Reemplazar el nombre de la cabecera en los tres lugares, conservando la política
exacta:

```nginx
add_header Content-Security-Policy "default-src 'self'; base-uri 'self'; form-action 'self'; object-src 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; connect-src 'self' https://api.origen.ar" always;
```

Debe quedar **cero** `Content-Security-Policy-Report-Only` en estos dos archivos.

### 3.3 Ubicaciones

- `med.origen.ar.conf`: las dos directivas están a nivel `server`, después de
  `X-Frame-Options`, `X-Content-Type-Options` y `X-XSS-Protection`. Se reemplazan
  ahí; `location /` y `location ~ \.php$` no definen `add_header` propios.
- `api.origen.ar.conf`: las dos directivas están duplicadas en `location /` y en
  `location ~ \.php$`, porque esos bloques no heredan del `server`. Se
  reemplazan en **ambas** ubicaciones.

### 3.4 `nosniff` del portal

El cambio de código elimina esta línea de `web/portal-clientes/index.php`:

```php
header('X-Content-Type-Options: nosniff');
```

nginx sigue emitiendo `X-Content-Type-Options: "nosniff"` desde el bloque
`server` de `med.origen.ar.conf`. El `.htaccess` del portal se conserva como
respaldo para Apache, pero nginx no lo procesa. La regresión está en
`tests/run.php` y exige que el front controller no vuelva a emitir la cabecera.

## 4. Procedimiento de aplicación

### 4.1 Preflight y backups

Ejecutar en el VPS, sin `set -e` en la shell interactiva:

```bash
cd /var/www/html/origen.ar/code-api
TS=$(date +%Y%m%d_%H%M%S)
echo "TS=$TS"
sudo cp -p /etc/nginx/sites-enabled/med.origen.ar.conf "/root/seg10f2_med.origen.ar.conf.bak.$TS"
sudo cp -p /etc/nginx/sites-enabled/api.origen.ar.conf "/root/seg10f2_api.origen.ar.conf.bak.$TS"
sudo cp -p web/portal-clientes/index.php "/root/seg10f2_portal_index.php.bak.$TS"
sudo nginx -t
for f in /etc/nginx/sites-enabled/med.origen.ar.conf /etc/nginx/sites-enabled/api.origen.ar.conf; do
  echo "== $f"
  echo -n "hsts300="; grep -c 'add_header Strict-Transport-Security "max-age=300" always;' "$f"
  echo -n "csp_report_only="; grep -c 'add_header Content-Security-Policy-Report-Only ' "$f"
done
```

Esperado:

- `nginx -t`: `syntax is ok` / `test is successful`.
- `med`: `hsts300=1`, `csp_report_only=1`.
- `api`: `hsts300=2`, `csp_report_only=2`.

Si algún conteo no coincide, **detener** y revisar. No aplicar.

Antes de tocar nginx, confirmar que el front controller desplegado ya no emite
la cabecera:

```bash
grep -n "header('X-Content-Type-Options:" web/portal-clientes/index.php || echo "portal_sin_header_php=ok"
```

Si aparece la línea, desplegar primero el cambio de código de esta acta y
volver a comprobar. No seguir con nginx hasta que el portal esté desplegado.

### 4.2 Aplicación

Script separado para que un fallo no cierre la terminal interactiva:

```bash
cat > /root/seg10_fase2.sh <<'SCRIPT'
#!/usr/bin/env bash
set -uo pipefail

TS="$1"
MED=/etc/nginx/sites-enabled/med.origen.ar.conf
API=/etc/nginx/sites-enabled/api.origen.ar.conf
MED_BAK="/root/seg10f2_med.origen.ar.conf.bak.$TS"
API_BAK="/root/seg10f2_api.origen.ar.conf.bak.$TS"

fail() {
  echo "ERROR: $*"
  echo "seg10_fase2=fallida ts=$TS"
  exit 2
}

[ -f "$MED_BAK" ] || fail "falta backup de med"
[ -f "$API_BAK" ] || fail "falta backup de api"
[ "$(grep -c 'add_header Strict-Transport-Security "max-age=300" always;' "$MED")" = "1" ] || fail "med: HSTS previo inesperado"
[ "$(grep -c 'add_header Content-Security-Policy-Report-Only ' "$MED")" = "1" ] || fail "med: CSP previa inesperada"
[ "$(grep -c 'add_header Strict-Transport-Security "max-age=300" always;' "$API")" = "2" ] || fail "api: HSTS previo inesperado"
[ "$(grep -c 'add_header Content-Security-Policy-Report-Only ' "$API")" = "2" ] || fail "api: CSP previa inesperada"

for f in "$MED" "$API"; do
  sudo sed -i \
    -e 's/add_header Strict-Transport-Security "max-age=300" always;/add_header Strict-Transport-Security "max-age=86400" always;/g' \
    -e 's/add_header Content-Security-Policy-Report-Only /add_header Content-Security-Policy /g' \
    "$f" || fail "sed en $f"
done

[ "$(grep -c 'add_header Strict-Transport-Security "max-age=86400" always;' "$MED")" = "1" ] || fail "med: HSTS posterior inesperado"
[ "$(grep -c 'add_header Content-Security-Policy ' "$MED")" = "1" ] || fail "med: CSP posterior inesperada"
[ "$(grep -c 'add_header Strict-Transport-Security "max-age=86400" always;' "$API")" = "2" ] || fail "api: HSTS posterior inesperado"
[ "$(grep -c 'add_header Content-Security-Policy ' "$API")" = "2" ] || fail "api: CSP posterior inesperada"

if ! sudo nginx -t; then
  sudo cp -p "$MED_BAK" "$MED"
  sudo cp -p "$API_BAK" "$API"
  fail "nginx -t falló; configuraciones restauradas"
fi

if ! sudo systemctl reload nginx; then
  sudo cp -p "$MED_BAK" "$MED"
  sudo cp -p "$API_BAK" "$API"
  sudo nginx -t && sudo systemctl reload nginx
  fail "no se pudo recargar nginx; configuraciones restauradas"
fi
echo "nginx_reload=ok"
echo "seg10_fase2=aplicada ts=$TS"
SCRIPT
chmod 700 /root/seg10_fase2.sh

# Si seguís en la misma terminal de 4.1:
bash /root/seg10_fase2.sh "$TS"; echo "rc=$?"

# Si abriste otra terminal, fijá el TS mostrado en 4.1 antes de ejecutar:
# TS="PEGAR_TS_DE_4.1"
# bash /root/seg10_fase2.sh "$TS"; echo "rc=$?"
```

El script restaura ambos archivos si `nginx -t` o la recarga fallan. No se
ejecuta `exit` en la shell interactiva.

### 4.3 Verificación obligatoria

Si el portal sigue mostrando dos `nosniff`, recargar PHP-FPM **sin cambiar su
configuración** y repetir:

```bash
sudo systemctl reload php8.5-fpm
```

Luego ejecutar la verificación. Guarda el log sin secretos y no imprime cookies
ni tokens:

```bash
LOG="/root/seg10f2_post_$(date +%Y%m%d_%H%M%S).log"
{
  for u in \
    "https://med.origen.ar/es-AR/" \
    "https://med.origen.ar/portal-clientes/es-AR/login" \
    "https://api.origen.ar/v1/domains"; do
    echo "URL=$u"
    body="$(curl -sS -o /dev/null -D - "$u")"
    printf '%s\n' "$body" | grep -iE '^(HTTP/|strict-transport-security:|content-security-policy:|content-security-policy-report-only:|x-frame-options:|x-content-type-options:)'
    echo -n "hsts86400="; printf '%s\n' "$body" | grep -ic '^strict-transport-security: max-age=86400' || true
    echo -n "csp_enforce="; printf '%s\n' "$body" | grep -ic '^content-security-policy:' || true
    echo -n "csp_report_only="; printf '%s\n' "$body" | grep -ic '^content-security-policy-report-only:' || true
    echo -n "nosniff="; printf '%s\n' "$body" | grep -ic '^x-content-type-options: nosniff' || true
    echo
  done
  php tests/run.php
} 2>&1 | tee "$LOG"
echo "LOG=$LOG"
```

Esperado:

| Frente | Estado | HSTS | CSP enforce | CSP Report-Only | `nosniff` |
|---|---|---|---|---|---|
| Sitio | `200` | 1 (`86400`) | 1 | 0 | 1 |
| Portal | `200` | 1 (`86400`) | 1 | 0 | **1** |
| API | `401` sin clave | 1 (`86400`) | 1 | 0 | 1 |

Además: `X-Frame-Options` sigue `SAMEORIGIN` en el sitio y `DENY` en el portal;
`php tests/run.php` termina en verde; no hay `5xx`.

La prueba funcional del portal (login, navegación y formularios) se hace en la
misma ventana: la CSP enforce es el único cambio con riesgo de bloquear algo en
el navegador. Revisar la consola del navegador en el sitio, el portal y `/admin`
antes de dar por cerrada la fase.

## 5. Rollback

Ante cualquier cabecera faltante o duplicada, `5xx`, error de CSP o suite en
rojo:

```bash
TS=<TS_de_4.1>
sudo cp -p "/root/seg10f2_med.origen.ar.conf.bak.$TS" /etc/nginx/sites-enabled/med.origen.ar.conf
sudo cp -p "/root/seg10f2_api.origen.ar.conf.bak.$TS" /etc/nginx/sites-enabled/api.origen.ar.conf
sudo cp -p "/root/seg10f2_portal_index.php.bak.$TS" /var/www/html/origen.ar/code-api/web/portal-clientes/index.php
sudo nginx -t && sudo systemctl reload nginx
```

Repetir la verificación hasta volver al estado de la fase 1: HSTS `300`, CSP
`Report-Only` y `nosniff` duplicado en el portal. Si se recargó PHP-FPM, volver
a recargarlo después de restaurar el archivo.

## 6. Cierre

La fase 2 se cierra solo si:

- F1…F6 están firmadas.
- El preflight y los backups quedaron registrados.
- La verificación muestra exactamente una cabecera HSTS `86400`, una CSP
  enforce, cero `Report-Only` y un solo `nosniff` en el portal.
- El sitio, el portal y `/admin` se probaron en navegador sin bloqueos de CSP.
- `php tests/run.php` está en verde.
- El log quedó en `docs/validation/logs/seg10f2_<fecha>.log` sin secretos.

La ampliación a `31536000`, `includeSubDomains`, `preload` y la eliminación de
`'unsafe-inline'` con nonces/hashes quedan **fuera** de esta acta.

## 7. Firmas

| # | Comprobación | Firma |
|---|---|---|
| F1 | Autorizo HSTS `max-age=86400` sin `includeSubDomains` ni `preload` en los dos archivos de nginx | X |
| F2 | Autorizo CSP enforce con la política exacta de §3.2 y `nosniff` único en nginx | X |
| F3 | Confirmo los backups y el preflight de §4.1 | X |
| F4 | Autorizo el despliegue de `web/portal-clientes/index.php` y las recargas de nginx/PHP-FPM de §4.2–§4.3 | X |
| F5 | Ejecuté la verificación §4.3, la prueba de navegador y guardé el log sin secretos | X |
| F6 | Acepto el rollback de §5 si falla cualquier comprobación | X |

**No ejecutar ningún comando de la sección 4 mientras F1…F4 estén sin firmar.**
