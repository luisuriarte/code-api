# Acta de autorización SEO-02 — publicar `/sitemap.xml`

> **Estado: EJECUTADO Y CERRADO el 2026-11-30 tras la firma S5.** El intento 1
> fue revertido; la directiva vigente es la de la sección 2 (`rewrite ... last`).
> **Fecha:** 2026-11-30.
> **Responsable de firmar y ejecutar:** responsable del proyecto, con acceso al VPS.
> **Origen:** `docs/audit/informe-final.md:56,58,166` (DOC-01 / SEO-02) y
> `docs/portal-clientes/checklist-doc08-cierre-etapa13.md:116,124-125,137,144`.
>
> Esta acta **no autoriza** cambios en PHP, `.env` ni en otros vhosts. Solo
> propone una directiva en el bloque HTTPS de `med.origen.ar.conf`. El asistente
> no accede al VPS.

## 1. Problema y causa

`web/sitemap.php` ya genera el sitemap canónico (30 URLs = 10 rutas × 3 locales,
con `x-default`), y `web/robots.txt` ya apunta a
`https://med.origen.ar/sitemap.xml`. Sin embargo, en el VPS `/sitemap.xml`
responde `404` y no contiene `<urlset>` (verificación H3 del 2026-11-29).

Causa: el sitio sirve con **nginx**, por lo que `web/.htaccess:18`
(`RewriteRule ^sitemap\.xml$ sitemap.php [L,QSA]`) es ignorado. El bloque
HTTPS de `med.origen.ar.conf` solo tiene `try_files $uri $uri/ /index.php?...`
en `location /`, así que `/sitemap.xml` llega al front controller y el router
responde `404`. `/robots.txt` funciona porque es un archivo estático real.

## 2. Directiva propuesta

En `/etc/nginx/sites-enabled/med.origen.ar.conf`, dentro del bloque
`server` de `listen 443 ssl`, agregar una ubicación exacta:

```nginx
    location = /sitemap.xml {
        rewrite ^ /sitemap.php last;
    }
```

`rewrite ... last` provoca una nueva búsqueda de `location`, de modo que
`/sitemap.php` cae en el `location ~ \.php$` existente y se ejecuta por
FastCGI. No se duplica el front controller y no se toca `location /`. El
`Content-Type: application/xml; charset=UTF-8` ya lo emite
`web/sitemap.php:45`.

**No usar `try_files /sitemap.php =404;`**: cuando `try_files` encuentra el
archivo lo sirve directamente **dentro del `location` actual**, que no tiene
`fastcgi_pass`; nginx entrega el código fuente de `sitemap.php` como archivo
estático con `default_type application/octet-stream`. Eso es exactamente lo
que ocurrió en el intento 1 (§3bis).

No se crea una ruta `/es-AR/sitemap`: la canónica acordada en DOC-01 es
`/sitemap.xml`, y `/es-AR/sitemap` fue registrado como `404` coherente.

## 3. Evidencia previa (solo lectura)

```bash
cd /var/www/html/origen.ar/code-api
ls -l web/sitemap.php web/robots.txt
curl -sS -o /dev/null -w 'sitemap.xml=%{http_code}\n' https://med.origen.ar/sitemap.xml
sudo grep -nE 'sitemap|robots' /etc/nginx/sites-enabled/med.origen.ar.conf
```

**Capturado el 2026-11-30:** `web/robots.txt` (67 bytes) y `web/sitemap.php`
(2492 bytes) presentes, propiedad `www-data:www-data`, fecha 2026-11-26 20:42;
`sitemap.xml=404`; `grep` de `sitemap|robots` en `med.origen.ar.conf` sin
resultados. Confirma la causa: no hay directiva nginx para `/sitemap.xml`.
S2 queda evidenciado, pero **no firmado por el asistente**.

## 3bis. Intento 1 — rollback ejecutado el 2026-11-30

Se aplicó `try_files /sitemap.php =404;`, `nginx -t` pasó y se recargó nginx.
La verificación 4.3 dio:

```
HTTP/2 200
content-type: application/octet-stream
http=200
urlset=1
url=1
x_default=1
robots=200
OK: 4220 comprobaciones.
```

No coincidió con lo esperado. Los tres contadores en `1` y el
`content-type: application/octet-stream` indican que se sirvió el **código
fuente** de `sitemap.php` como estático: el `<urlset>` está en la línea 49 del
archivo, `<url>` en la 54 y `hreflang="x-default"` en la 64, una línea cada
uno. El responsable ejecutó el rollback (§5) y `nginx -t` volvió a pasar;
`/sitemap.xml` quedó en `404`, su estado previo.

La firma S1…S4 cubría esa directiva. La directiva revisada (`rewrite ... last`)
es distinta: requiere la firma S5 antes de volver a aplicar.

## 4. Procedimiento

### 4.1 Backup

```bash
TS=$(date +%Y%m%d_%H%M%S)
sudo cp -p /etc/nginx/sites-enabled/med.origen.ar.conf /root/seo02_med.origen.ar.conf.bak.$TS
sudo nginx -t
```

### 4.2 Aplicar

Insertar la directiva de la sección 2 en el bloque HTTPS (por ejemplo,
después de `# Bloquear el acceso directo a /api ...`). Luego:

```bash
sudo nginx -t
sudo systemctl reload nginx
```

### 4.3 Verificación

```bash
LOG=/root/seo02_post_$(date +%Y%m%d_%H%M%S).log
{
  curl -sS -D - -o /tmp/seo02_sitemap.xml -w 'http=%{http_code}\n' https://med.origen.ar/sitemap.xml | grep -iE '^(HTTP/|content-type:|http=)'
  echo -n 'urlset='; grep -o '<urlset' /tmp/seo02_sitemap.xml | wc -l
  echo -n 'url='; grep -o '<url>' /tmp/seo02_sitemap.xml | wc -l
  echo -n 'x_default='; grep -o 'hreflang="x-default"' /tmp/seo02_sitemap.xml | wc -l
  echo -n 'php_source='; grep -c '^<\?php' /tmp/seo02_sitemap.xml
  curl -sS -o /dev/null -w 'robots=%{http_code}\n' https://med.origen.ar/robots.txt
  php tests/run.php
} 2>&1 | tee "$LOG"
```

Esperado: `http=200`, `content-type: application/xml; charset=UTF-8`,
`urlset=1`, `url=30`, `x_default=30`, `php_source=0`, `robots=200`,
`OK: 4220 comprobaciones`. `php_source=1` o `content-type:
application/octet-stream` significan que se sirvió el fuente: rollback
inmediato. `grep -o ... | wc -l` cuenta ocurrencias, no líneas.

## 5. Rollback

```bash
sudo cp -p /root/seo02_med.origen.ar.conf.bak.$TS /etc/nginx/sites-enabled/med.origen.ar.conf
sudo nginx -t && sudo systemctl reload nginx
```

Tras el rollback, `/sitemap.xml` vuelve a `404` (estado previo documentado).

## 6. Firmas

| # | Comprobación | Firma |
|---|---|---|
| S1 | Autorizo la directiva de la sección 2 en `med.origen.ar.conf` | X |
| S2 | Confirmo que `web/sitemap.php` está publicado en el VPS | X |
| S3 | Autorizo `systemctl reload nginx` en la ventana acordada | X |
| S4 | Ejecuté la verificación 4.3 y guardé el log sin secretos | X |
| S5 | Autorizo la directiva revisada `rewrite ^ /sitemap.php last;` tras el rollback del intento 1 | X |

**No ejecutar ningún comando de la sección 4 mientras S5 esté sin firmar.**
S1…S4 quedan como registro del intento 1, ya revertido. S5 quedó firmada con
`X` y cubre la directiva vigente.

## 7. Resultado final (2026-11-30)

Intento 2 aplicado bajo S5: `nginx -t` OK y `systemctl reload nginx` OK. La
verificación 4.3 devolvió `http=200`,
`content-type: application/xml; charset=UTF-8`, `urlset=1`, `url=30`,
`x_default=30`, `php_source=0`, `robots=200` y `OK: 4220 comprobaciones`.

**SEO-02 queda cerrado en producción.** La directiva vigente es
`rewrite ^ /sitemap.php last;`; el sitemap se ejecuta por FastCGI y publica las
30 canónicas con `x-default`. Evidencia: `docs/validation/logs/seo02_20261130.log`
(artefacto local ignorado por `.gitignore`) y `/root/seo02_post_v2_*.log` en el
VPS. No se tocó `.env`, PHP ni otros vhosts.
