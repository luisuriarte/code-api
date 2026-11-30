# Acta de autorización — `REMOTE_ADDR` detrás de Cloudflare en la API

> **Estado: CERRADA el 2026-11-30 (N1…N8 firmadas, C1…C6 conformes).**
> **Fecha:** 2026-11-30.
> **Responsable de firmar y ejecutar:** responsable del proyecto, con acceso al VPS.
> **Origen:** `docs/portal-clientes/checklist-h8-429-limitador.md` §8.1,
> `docs/audit/informe-final.md:44,165,183` y
> `docs/audit/problemas-detectados.md` (resolución de SEG-03).
>
> Esta acta **no autoriza** cambios en PHP, `.env`, migraciones, base de datos,
> nginx del sitio público ni del portal de clientes. Autoriza, solo si se firma,
> a corregir la interpretación de `REMOTE_ADDR` **exclusivamente en los bloques
> activos de `api.origen.ar`**. El asistente no accede al VPS.

## 1. Por qué hace falta

La evidencia de H8 (2026-11-30) mostró dos comportamientos distintos:

- **A través de Cloudflare:** 21 peticiones en paralelo llegaron desde ~13 IPs
  de borde (`104.23.x`, `172.68.x`, `172.70.x`, `172.71.x`, `162.158.x`,
  `141.101.x`). El limitador PHP calcula
  `hash(clientId + REMOTE_ADDR)` (`api/http/ApiRateLimiter.php:27-28`) y creó
  muchos archivos de estado con `count` 1–3. Nunca se alcanzó el cupo 20.
- **Directo al origen:** con la misma clave, una sola IP (`13.140.144.10`) y el
  cliente `id=1`, apareció la `429` controlada con `Retry-After: 1` y
  `error.code=rate_limit_exceeded`; el estado quedó en `count=20`.

nginx ve lo mismo que PHP: `fastcgi_param REMOTE_ADDR $remote_addr;` y
`limit_req_zone $binary_remote_addr zone=api_limit:10m rate=20r/s`
(`nginx.conf:234`). Mientras `$remote_addr` sea la IP del borde, **el cupo por
cliente no se aplica de forma efectiva detrás del CDN**. No es un fallo de
caché, permisos ni despliegue.

## 2. Cambio propuesto

### 2.1 Decisiones de alcance

1. Aplicar `set_real_ip_from` y `real_ip_header` **solo en los bloques
   `server` activos cuyo `server_name` sea `api.origen.ar`**. No aplicar en
   `med.origen.ar` ni en el portal de clientes.
2. Confiar **únicamente en los rangos oficiales publicados por Cloudflare**,
   obtenidos en el momento de la ejecución desde
   `https://www.cloudflare.com/ips-v4` y `https://www.cloudflare.com/ips-v6`.
   No hardcodear rangos, no agregar `0.0.0.0/0`, `::/0` ni la IP del VPS.
3. Usar `CF-Connecting-IP`, **no** `X-Forwarded-For`: el cliente puede agregar
   valores a XFF, mientras que `CF-Connecting-IP` lo escribe Cloudflare. Como
   la petición solo se considera confiable si la IP de origen está en los rangos
   oficiales, una conexión directa al origen con esa cabecera falsa se ignora.
4. No modificar `PORTAL_CUSTOMER_TRUSTED_PROXY_IPS` ni
   `PORTAL_CUSTOMER_REQUIRE_HTTPS`. `PORTAL_CUSTOMER_TRUSTED_PROXY_IPS` debe
   continuar **sin los rangos de Cloudflare**: la guardia HTTPS ya quedó
   verificada en SEG-05/E9 porque nginx entrega `HTTPS=on` a PHP-FPM mediante
   `fastcgi_param HTTPS $https if_not_empty;`, no porque confíe en la
   cabecera del cliente.
5. Aceptar la consecuencia sobre el limitador de nginx: `$binary_remote_addr`
   pasa a ser la IP real del cliente. Clientes detrás del mismo NAT compartirán
   el cupo de `limit_req`. El limitador PHP sigue siendo por `clientId + IP`.
6. Las pruebas directas al origen con `--resolve` seguirán usando la IP del VPS
   como sujeto; la verificación posterior de esta acta se hace **a través de
   Cloudflare**, sin `--resolve`.

### 2.2 Archivos y contenido

Crear el snippet (si no existe) con los rangos vigentes al momento de la
ejecución:

```bash
sudo bash -c '
set -euo pipefail
out=/etc/nginx/snippets/cloudflare-realip.conf
tmp="$(mktemp)"
{
  echo "# Cloudflare IP ranges - generado $(date -u +%Y-%m-%dT%H:%M:%SZ)"
  curl -fsS https://www.cloudflare.com/ips-v4 | awk "{print \"set_real_ip_from \" \$0 \";\"}"
  curl -fsS https://www.cloudflare.com/ips-v6 | awk "{print \"set_real_ip_from \" \$0 \";\"}"
  echo "real_ip_header CF-Connecting-IP;"
} > "$tmp"
n="$(grep -c "^set_real_ip_from " "$tmp" || true)"
[ "$n" -ge 20 ]
grep -q "^real_ip_header CF-Connecting-IP;$" "$tmp"
sudo install -o root -g root -m 0644 "$tmp" "$out"
rm -f "$tmp"
'
```

`awk` se usa en lugar de `sed` porque la última línea de los listados de
Cloudflare no termina con salto de línea: con `sed`, la última directiva IPv4
quedaba pegada a la primera IPv6 y `real_ip_header` pegado a la última IPv6.
nginx lo acepta, pero el acta exige **una directiva por línea**.

En **cada bloque `server` activo** de
`/etc/nginx/sites-enabled/api.origen.ar.conf`, agregar dentro del bloque:

```nginx
include snippets/cloudflare-realip.conf;
```

No editar `api.origen.ar.conf.bak.*` ni ningún archivo `med.origen.ar.conf`.

**Ejecución del 2026-11-30:** la primera ventana completó precondiciones y
backup pero no aplicó el cambio (§3bis). La aplicación real se hizo entre las
12:44 y 12:46 (§3ter): snippet creado, `include` insertado, `nginx -t` y
`reload` correctos. C1 y C4 ya son conformes; C5 queda pendiente.

## 3. Precondiciones (solo lectura)

```bash
cd /etc/nginx

echo '--- modulo realip ---'
nginx -V 2>&1 | grep -o -- '--with-http_realip_module' || echo 'realip_module=missing'

echo '--- bloques activos de la API ---'
sudo nginx -T 2>/dev/null | grep -nE 'server_name[[:space:]]+api\.origen\.ar|include snippets/cloudflare-realip.conf|set_real_ip_from|real_ip_header'

echo '--- estado actual de nginx ---'
sudo nginx -t 2>&1 | tail -n 5

echo '--- rangos oficiales actuales (cantidad) ---'
printf 'ipv4='; curl -fsS https://www.cloudflare.com/ips-v4 | grep -c .
printf 'ipv6='; curl -fsS https://www.cloudflare.com/ips-v6 | grep -c .

echo '--- egreso del VPS visto por Cloudflare ---'
curl -fsS https://www.cloudflare.com/cdn-cgi/trace | sed -n 's/^ip=//p' | tr -d '\r'
```

**Detener si:**

- `realip_module=missing` (no se puede aplicar el cambio);
- no aparece exactamente un `server_name api.origen.ar` activo o aparecen
  directivas `real_ip*` previas que no sean las de esta acta;
- `nginx -t` da errores (los 4 avisos históricos por `server_name` duplicado
  se registran, pero no son errores);
- los archivos de rangos están vacíos o `curl` falla.

Antes de tocar nada, guardar backup con marca de tiempo:

```bash
TS="$(date +%Y%m%d_%H%M%S)"
sudo cp -a /etc/nginx/sites-enabled/api.origen.ar.conf \
  "/root/api.origen.ar.conf.pre-realip.$TS"
sudo nginx -T > "/root/nginx-T.pre-realip.$TS.txt" 2>&1
[ -e /etc/nginx/snippets/cloudflare-realip.conf ] &&
  sudo cp -a /etc/nginx/snippets/cloudflare-realip.conf \
    "/root/cloudflare-realip.conf.pre.$TS"
echo "backup_ts=$TS"
```

## 3bis. Evidencia capturada antes de aplicar (2026-11-30)

| # | Evidencia | Resultado |
|---|---|---|
| P1 | Módulo `realip` | `--with-http_realip_module` presente |
| P2 | Bloques con `server_name api.origen.ar` | 4 entradas en `nginx -T` (líneas 241, 249, 404 y 412) y 4 avisos de `conflicting server name`; queda pendiente mapear cada línea a su archivo antes de editar |
| P3 | `nginx -t` | Sin errores; solo los 4 avisos históricos por `server_name` duplicado |
| P4 | Rangos oficiales | `ipv4=15`, `ipv6=7` |
| P5 | Egreso del VPS visto por Cloudflare | `2a02:c207:2335:4071::1` (IPv6) |
| P6 | Backup | `backup_ts=20261130_114812` |
| P7 | C2 — guardia HTTPS | `spoof_http=200`, `spoof_https=200`; `trusted_proxy_ips=127.0.0.1` sin rangos de Cloudflare |
| P8 | Línea base C4 | 21 × `200`, 17 IPs de borde, `state=missing`; sin `429`, tal como corresponde mientras `REMOTE_ADDR` siga siendo la IP del borde |
| P9 | C5 — sin efectos colaterales | `api_unauth=401`, `sitio=200`, `sitemap=200`, `no_rate_limiter_errors` |

La primera lectura de `trusted_proxy_ips` se hizo desde `/etc/nginx` y falló
(`.env` no existe allí); la repetición desde
`/var/www/html/origen.ar/code-api` dio `127.0.0.1`. N1…N8 figuran firmadas en
§6, pero la sección 2 todavía no se aplicó. **C1 no se marca conforme: no se
creó el snippet ni se insertó el `include`.** C4 queda como línea base, no como
comprobación aprobada.

## 3ter. Aplicación del 2026-11-30 12:44

- Mapeo: `nginx -T` líneas 241 y 249 → `api.origen.ar.conf` (activo); líneas
  404 y 412 → `api.origen.ar.conf.bak.20261122155423` (**no editado**).
- Se creó `/etc/nginx/snippets/cloudflare-realip.conf` y se insertó
  `include snippets/cloudflare-realip.conf;` antes de cada `server_name
  api.origen.ar;` del archivo activo. El `.bak` quedó intacto.
- `nginx -t` → `syntax is ok` / `test is successful`, con los 4 avisos
  históricos por `server_name` duplicado; `systemctl reload nginx` correcto.
- C1 parcial (12:44): el `include` aparecía en las líneas 241 y 250 y los
  rangos en 331–351, pero la última línea de cada listado no tenía salto de
  línea: dos directivas quedaron pegadas en 345 y 351. nginx lo interpretó.
- **C1 conforme (12:46):** snippet regenerado con `awk`; `nginx -t` →
  `syntax is ok` / `test is successful`, con los 4 avisos históricos;
  `systemctl reload nginx` correcto. `nginx -T` muestra el `include` en 241 y
  250, **22** líneas `set_real_ip_from` en 331–352 y
  `real_ip_header CF-Connecting-IP;` en 353, una directiva por línea. El `.bak`
  sigue sin directivas `real_ip*`.
- **C4 conforme:** `client_ip=2a02:c207:2335:4071::1` y
  `expected_hash=e9e1a46d87844bb679cbaa84bd9c361626cc1d87865582e8edf7d48a6c566237`.
  21 peticiones en paralelo por Cloudflare entre
  `1796053649.183528938` y `1796053649.407891850`: 20 × `200` y 1 × `429`
  (`req=07`) con `retry_after=1` y `"code":"rate_limit_exceeded"`.
  `state={"window":1796053649,"count":20}`. `edge_ips` incluye las 17 IPs de
  borde más `2a02:c207:2335:4071::1`: el access log ya registra la IP real del
  cliente, prueba de que `real_ip_header CF-Connecting-IP` está activo. Sin
  `5xx`. Log: `/root/h8cf_<marca de tiempo>.log`.
- **C5 conforme (post-cambio):** `spoof_http=200`, `spoof_https=200`,
  `api_unauth=401`, `sitio=200`, `sitemap=200` y `no_rate_limiter_errors`.
  La guardia HTTPS del portal sigue intacta y no hay `5xx` ni errores nuevos.

## 4. Verificación posterior

Recargar solo si `nginx -t` terminó sin errores:

```bash
sudo nginx -t && sudo systemctl reload nginx
```

### C1 — Configuración efectiva

```bash
sudo nginx -T 2>/dev/null | grep -nE 'server_name[[:space:]]+api\.origen\.ar|include snippets/cloudflare-realip.conf|set_real_ip_from|real_ip_header'
```

Esperado: el `include` aparece solo en los bloques de `api.origen.ar`; no
aparece en `med.origen.ar` ni en el `.bak`.

### C2 — Guardia HTTPS del portal intacta (SEG-05/E9)

```bash
curl -sS -o /dev/null -w 'spoof_http=%{http_code}\n' \
  -H 'X-Forwarded-Proto: http' \
  https://med.origen.ar/portal-clientes/es-AR/login
curl -sS -o /dev/null -w 'spoof_https=%{http_code}\n' \
  -H 'X-Forwarded-Proto: https' \
  https://med.origen.ar/portal-clientes/es-AR/login
echo -n 'trusted_proxy_ips='
grep -E '^PORTAL_CUSTOMER_TRUSTED_PROXY_IPS=' .env | sed 's/^[^=]*=//'
```

Esperado: `spoof_http=200`, `spoof_https=200` y
`trusted_proxy_ips=127.0.0.1` (valor preexistente, sin rangos de Cloudflare).
Ejecutar desde `/var/www/html/origen.ar/code-api`: desde `/etc/nginx` no se
encuentra `.env`.

### C3 — Sujeto del limitador detrás de Cloudflare

```bash
cd /var/www/html/origen.ar/code-api
CLIENT_IP="$(curl -fsS https://www.cloudflare.com/cdn-cgi/trace | sed -n 's/^ip=//p' | tr -d '\r')"
php -r 'echo "expected_hash=", hash("sha256", "1\0" . $argv[1]), PHP_EOL;' "$CLIENT_IP"
echo "client_ip=$CLIENT_IP"
```

En la captura anterior `client_ip=2a02:c207:2335:4071::1` (egreso IPv6) y
`expected_hash=e9e1a46d87844bb679cbaa84bd9c361626cc1d87865582e8edf7d48a6c566237`.
Si en otra ventana el egreso fuera `13.140.144.10`, el hash sería
`6b8bcaf811883562b48ca3cc5b2cda0bdbd6d642eb9050ebb4d13213ef41e3b8`, ya
observado en la prueba directa de H8. Usar siempre el valor calculado en C3.

### C4 — `429` a través de Cloudflare

Usar la clave rotada del acta R1…R4, leyendo solo la primera línea del archivo.
La clave **no se imprime**. Se mantienen `X-No-Cache: 1` y un query distinto
por petición para evitar `fastcgi_cache`. Definir primero `EXPECTED_HASH` con
el valor de C3:

```bash
EXPECTED_HASH="$(php -r 'echo hash("sha256", "1\0" . $argv[1]);' "$CLIENT_IP")"
export EXPECTED_HASH
```

```bash
cd /var/www/html/origen.ar/code-api
API_KEY="$(sudo head -n 1 /root/.origen_api_key | tr -d '\r\n')"
export API_KEY
LOG=/root/h8cf_$(date +%Y%m%d_%H%M%S).log
{
  S=$(date +%S)
  while [ "$(date +%S)" = "$S" ]; do :; done
  echo "start=$(date +%s.%N)"
  seq 1 21 | xargs -P 21 -I{} sh -c '
    i="$1"
    code=$(curl -sS -o /tmp/h8cf_body_$i.json -D /tmp/h8cf_head_$i.txt -w "%{http_code}" \
      -H "X-API-Key: $API_KEY" -H "X-No-Cache: 1" -H "X-H8-Probe: h8cf-$i" \
      "https://api.origen.ar/v1/domains?h8cf=$i")
    retry=$(sed -n "s/^[Rr]etry-[Aa]fter: //p" /tmp/h8cf_head_$i.txt | tr -d "\r")
    printf "%s %s %s\n" "$code" "${retry:--}" "$(date +%s.%N)" > /tmp/h8cf_res_$i.txt
  ' sh {}
  for i in $(seq 1 21); do
    read -r code retry t < /tmp/h8cf_res_$i.txt
    printf 'req=%02d t=%s code=%s retry_after=%s\n' "$i" "$t" "$code" "$retry"
    if [ "$code" = "429" ]; then
      echo -n 'body='; grep -o '"code":"[^"]*"' /tmp/h8cf_body_$i.json | head -n 1
    fi
  done
  echo "end=$(date +%s.%N)"
  echo -n 'edge_ips='
  sudo tail -n 60 /var/log/nginx/api.origen.ar.access.log | grep 'h8cf=' | awk '{print $1}' | sort -u | tr '\n' ' '
  echo
  echo -n 'state='
  cat "var/api-rate/${EXPECTED_HASH}.json" 2>/dev/null || echo 'missing'
  echo
} 2>&1 | tee "$LOG"
unset API_KEY
```

Esperado: **20 × `200` y 1 × `429`** con `retry_after=1` y
`"code":"rate_limit_exceeded"`; una sola ventana de segundo; `edge_ips` sigue
mostrando IPs de Cloudflare (el CDN sigue activo); `state` con `count=20` para
el hash de C3. No debe aparecer un `429` de nginx: con `burst=40` las 21
peticiones caben en el limitador del proxy, así que la única denegación debe
ser la del limitador PHP.

### C5 — Sin efectos colaterales

```bash
curl -sS -o /dev/null -w 'api_unauth=%{http_code}\n' https://api.origen.ar/v1/domains
curl -sS -o /dev/null -w 'sitio=%{http_code}\n' https://med.origen.ar/es-AR/
curl -sS -o /dev/null -w 'sitemap=%{http_code}\n' https://med.origen.ar/sitemap.xml
sudo tail -n 200 /var/log/nginx/api.origen.ar.error.log | grep -i 'rate limiter' || echo 'no_rate_limiter_errors'
```

Esperado: sin `5xx`; `sitemap=200`; sin errores nuevos del limitador.

### C6 — Cierre documental

**C6 conforme:** C1…C5 están transcritos en esta acta (§3ter) y en
`docs/portal-clientes/checklist-h8-429-limitador.md` §8; la reserva se retiró de
`docs/audit/informe-final.md` y `docs/audit/problemas-detectados.md`.

## 5. Rollback

Restaurar los archivos exactos del backup y recargar:

```bash
TS="<marca guardada en la precondicion>"
sudo cp -a "/root/api.origen.ar.conf.pre-realip.$TS" \
  /etc/nginx/sites-enabled/api.origen.ar.conf
if [ -e "/root/cloudflare-realip.conf.pre.$TS" ]; then
  sudo cp -a "/root/cloudflare-realip.conf.pre.$TS" \
    /etc/nginx/snippets/cloudflare-realip.conf
else
  sudo rm -f /etc/nginx/snippets/cloudflare-realip.conf
fi
sudo nginx -t && sudo systemctl reload nginx
sudo nginx -T > "/root/nginx-T.post-rollback.$TS.txt" 2>&1
```

Tras el rollback: sin directivas `real_ip*` en la API, `nginx -t` sin errores y
la prueba por Cloudflare vuelve a repartir el cupo entre IPs de borde. No se
toca la clave rotada ni ningún dato de `origen_codes`.

## 6. Firmas

| # | Comprobación | Firma |
|---|---|---|
| N1 | Autorizo aplicar `real_ip` solo a los bloques activos de `api.origen.ar` | X |
| N2 | Acepto usar únicamente los rangos oficiales de Cloudflare y `CF-Connecting-IP` | X |
| N3 | Acepto que `limit_req` pase a contar por IP real del cliente (NAT compartido) | X |
| N4 | Confirmo el módulo `realip`, los bloques activos y el backup (§3) | X |
| N5 | Autorizo crear el snippet, editar el vhost, `nginx -t` y `systemctl reload nginx` | X |
| N6 | Confirmo que no se tocan `.env`, `PORTAL_CUSTOMER_TRUSTED_PROXY_IPS`, BD, PHP ni el portal | X |
| N7 | Acepto la verificación C1…C6 con la clave de prueba, sin imprimir secretos | X |
| N8 | Acepto el rollback de la sección 5 si falla cualquier comprobación | X |

**N1…N8 firmadas el 2026-11-30. Quedó autorizada la sección 2; no se autorizan
cambios adicionales.**

## 7. Cierre (2026-11-30)

| # | Comprobación | Estado |
|---|---|---|
| C1 | `include` solo en `api.origen.ar.conf`, 22 rangos y `real_ip_header` en líneas separadas | Conforme |
| C2 | Guardia HTTPS del portal: `200/200`, `trusted_proxy_ips=127.0.0.1` sin rangos CF | Conforme |
| C3 | Cliente real `2a02:c207:2335:4071::1`; hash `e9e1a46d…6237` | Conforme |
| C4 | 20 × `200`, 1 × `429` con `Retry-After: 1`; `state.count=20`; sin `5xx` | Conforme |
| C5 | `401` / `200` / `200` y `no_rate_limiter_errors` | Conforme |
| C6 | Evidencia transcrita y reserva retirada del informe y del registro de problemas | Conforme |

No se ejecutó el rollback; el backup `20261130_114812` sigue disponible. No se
tocaron `.env`, PostgreSQL, PHP ni el portal de clientes; el sitio público no
se modificó. El asistente no accedió al VPS ni imprimió secretos.

**Reserva de Cloudflare: CERRADA.** Quedan para ventanas separadas, sin
ejecutar aquí: retirar `api.origen.ar.conf.bak.20261122155423` de
`sites-enabled` (ya registrado en SEG-10) y corregir
`tools/rotar_clave_api.sh` (checklist H8 §8.3). El retiro del `.bak` se ejecutó
el 2026-11-30 bajo `acta-autorizacion-limpieza-vhost-y-rotacion.md` §A (B1…B5,
A.3 conforme); la corrección del script se publicó y verificó el 2026-11-30
(§K, K1…K5 firmadas, K.3 conforme).
