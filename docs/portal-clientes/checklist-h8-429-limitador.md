# Checklist H8 — verificación en vivo de `429` + `Retry-After`

> **Estado: EJECUTADO el 2026-11-30 con `429` conforme en el origen.**
> **Fecha:** 2026-11-30.
> **Origen:** `docs/portal-clientes/checklist-doc08-cierre-etapa13.md:121`
> (H8) e `informe-final.md:44,164,166` (SEG-03).
>
> No se cambiaron nginx, PHP ni `.env`. La rotación de la clave del cliente de
> prueba se ejecutó bajo acta firmada
> `acta-autorizacion-h8-rotacion-clave-prueba.md` (R1…R4). El asistente no
> accedió al VPS; el responsable ejecutó las pruebas y aportó la salida.

## 1. Qué se quiere demostrar

Que un cliente autenticado que excede su cupo recibe del front controller:

- estado HTTP `429`,
- cabecera `Retry-After: 1`,
- cuerpo con `error.code: rate_limit_exceeded` (`Response::error()` anida
  `code` dentro de `error`, no `error` como cadena),
- sin `5xx` ni fuga de la clave en logs o respuestas.

## 2. Dos limitadores distintos

| Capa | Configuración | Señal |
|---|---|---|
| nginx | `limit_req zone=api_limit burst=40 nodelay; limit_req_status 429;` en `location /` de `api.origen.ar.conf` | `429` **sin** `Retry-After` |
| PHP | `ApiRateLimiter::hit()` en `api/index.php:231`, ventana fija de 1 s, sujeto `hash(clientId + REMOTE_ADDR)` | `429` **con** `Retry-After: 1` y `error_code=rate_limit_exceeded` |

H8 exige el comportamiento de **PHP**. Por eso hay que llegar al cupo del
cliente **antes** de llegar al `burst` de nginx. Si el cupo del cliente es
mayor que el `burst`, la prueba daría un `429` de nginx y no demostraría H8.

Otras precauciones:

- La API tiene `fastcgi_cache` para `GET` exitosos. Se usa
  `X-No-Cache: 1` (`fastcgi_cache_bypass $http_x_no_cache`) y un query
  distinto por petición para evitar `HIT`.
- El sujeto del limitador es el `id` del cliente + `REMOTE_ADDR`, no
  `X-Forwarded-For`. No hace falta falsificar cabeceras.
- El contador se reinicia cada segundo; se espera al cambio de segundo para
  empezar con ventana limpia.

## 3. Evidencia previa (solo lectura, sin secretos)

```bash
cd /var/www/html/origen.ar/code-api
ls -ld var var/api-rate 2>/dev/null || echo 'api_rate_dir=absent'
sudo -u www-data test -w var/api-rate 2>/dev/null && echo 'api_rate_writable=yes' || echo 'api_rate_writable=no'
test -r /root/.origen_api_key && echo 'test_keyfile_present=yes' || echo 'test_keyfile_present=no'
test -r /var/lib/postgresql/.origen_api_key && echo 'alt_keyfile_present=yes' || echo 'alt_keyfile_present=no'
sudo nginx -T 2>/dev/null | grep -nE 'limit_req_zone|limit_req_status|limit_req '
sudo -u postgres psql -d origen_codes -Atc "SELECT id, institution_name, rate_limit_per_second FROM public.api_clients WHERE institution_name = 'OFTAR · Verificación Browse/API' AND is_active = TRUE;"
sudo tail -n 50 /var/log/nginx/api.origen.ar.error.log | grep -i 'rate limiter' || echo 'no_recent_rate_limiter_errors'
```

No imprimir el contenido de los archivos de clave ni el DSN. La consulta SQL
devuelve solo id, nombre y cupo.

**Capturado el 2026-11-30:** `var` y `var/api-rate` propiedad
`www-data:www-data`, `api_rate_writable=yes`; ambas claves de prueba legibles
(sin imprimir su contenido); `limit_req_zone $binary_remote_addr
zone=api_limit:10m rate=20r/s` en `nginx.conf:234`, con `burst=40 nodelay` en
`api.origen.ar.conf:270` y `:433`; cliente de verificación `id=1`,
`rate_limit_per_second=20`; sin errores recientes del limitador en
`api.origen.ar.error.log`.

## 4. Decisión antes de ejecutar

Sea `L` = `rate_limit_per_second` del cliente y `B` = `burst` de nginx.

- Si `L + 1 <= B`: se puede probar con `N = L + 1` peticiones. Sin cambios.
- Si `L + 1 > B`: **detener**. El `429` sería de nginx. No aumentar el
  `burst` ni la tasa sin acta; proponer un cliente de prueba con cupo bajo
  en acta separada.
- Si `api_rate_writable=no`: el limitador **falla abierto**; no se puede
  demostrar H8. Requiere acta para permisos, no se corrige aquí.
- Si no hay clave de prueba legible: requiere acta separada. No se genera
  ni se imprime una clave nueva.

`L = 20`, `B = 40` → `L + 1 = 21 <= 40`. **No hace falta cambiar nginx ni la
base.** `N` elegido: **21**. El `429` de nginx empezaría en la petición 41;
el de PHP debe aparecer en la 21.

## 5. Ejecución (solo tras la decisión de la sección 4)

La clave se lee en silencio siguiendo el patrón ya usado en
`arquitectura-credenciales-api.md`: `API_KEY="$(sudo cat /root/.origen_api_key | tr -d '\r\n')"`.
**No se imprime**. Ajustar `N` al valor decidido.

```bash
cd /var/www/html/origen.ar/code-api
API_KEY="$(sudo cat /root/.origen_api_key | tr -d '\r\n')"
LOG=/root/h8_429_$(date +%Y%m%d_%H%M%S).log
N=21
{
  S=$(date +%S)
  while [ "$(date +%S)" = "$S" ]; do :; done
  echo "start=$(date +%s.%N) n=$N"
  for i in $(seq 1 "$N"); do
    code=$(curl -sS -o /tmp/h8_body_$i.json -D /tmp/h8_head_$i.txt -w '%{http_code}' \
      -H "X-API-Key: $API_KEY" -H 'X-No-Cache: 1' -H "X-H8-Probe: h8-$i" \
      "https://api.origen.ar/v1/domains?h8=$i")
    retry=$(grep -i '^retry-after:' /tmp/h8_head_$i.txt | tr -d '\r' | awk '{print $2}')
    xcache=$(grep -i '^x-cache-status:' /tmp/h8_head_$i.txt | tr -d '\r' | awk '{print $2}')
    printf 'req=%02d t=%s code=%s x_cache=%s retry_after=%s\n' "$i" "$(date +%s.%N)" "$code" "${xcache:--}" "${retry:--}"
    if [ "$code" = "429" ]; then
      echo -n 'body='; grep -o '"code":"[^"]*"' /tmp/h8_body_$i.json | head -n 1
    fi
  done
  echo "end=$(date +%s.%N)"
} 2>&1 | tee "$LOG"
unset API_KEY
```

## 5bis. Intento 1 (no concluyente)

Ejecutado el 2026-11-30 con el comando secuencial de la sección 5. Resultado:
21 respuestas `200`, todas con `x_cache=BYPASS`, **sin `429`**. Los `t` van de
`1796046931.247` a `1796046934.391`: 1,37 s, repartidos en cuatro ventanas
(5, 8, 6 y 2 peticiones). El cupo es 20 por segundo, así que nunca se alcanzó.
No es un fallo del limitador; es la latencia secuencial (~130–390 ms por
petición). C3, C4 y C5 quedan sin aprobar. No se cambió nada en el VPS.

Corrección: disparar las 21 peticiones en paralelo (`xargs -P 21`) justo tras
el cambio de segundo. `burst=40 nodelay` admite las 21 en nginx; el `flock()`
del limitador las serializa en PHP.

### Intento 2 (tampoco concluyente)

21 peticiones en paralelo, todas dentro de `1796047004.160526933`–
`1796047004.307939838`, todas `200`, sin `retry_after`. Se cumplió C5, pero
no C3/C4. Hipótesis a descartar antes de seguir: (a) respuestas servidas por
`fastcgi_cache` sin ejecutar PHP; (b) el `flock()`/`fopen()` falla y
`ApiRateLimiter::degraded()` permite todo; (c) el usuario de PHP-FPM no puede
escribir `var/api-rate`; (d) el código desplegado en el VPS no incluye el
cableado del limitador. No se cambió nada en el VPS.

### Diagnóstico posterior al intento 2

- `/tmp/h8b_head_21.txt`: `HTTP/2 200`, `x-cache-status: BYPASS`,
  `cache-control: no-store`. Descartada (a).
- `var/api-rate`: decenas de `.json`, muchos con `window=1796047004` y
  `count` entre 1 y 3, pero con **hashes distintos**. Descartada (b): no hay
  errores `api rate limiter: no se pudo ...` en nginx ni en systemd.
- `api/index.php:22,231` contiene el `use` y la llamada a
  `ApiRateLimiter::hit()`. Descartada (d) en el front controller.
- Procesos PHP-FPM: mezcla de `www-data:www-data` y uid/gid `82`. Los archivos
  de estado quedaron propiedad `www-data:www-data`, así que hubo escritura.
- El directorio `/var/www/html/origen.ar/code-api` del VPS **no es repo Git**
  (`fatal: not a git repository`), así que no se pudo comparar revisión.

**Causa raíz (2026-11-30):** el `access log` muestra que las 21 peticiones
llegaron desde ~13 IPs distintas de Cloudflare (`104.23.x`, `172.68.x`,
`172.70.x`, `172.71.x`, `162.158.x`, `141.101.x`). El sitio está detrás de
Cloudflare, así que `REMOTE_ADDR` es la IP del borde, no la del cliente. El
`ApiRateLimiter.php` desplegado coincide con el del repositorio y calcula
`hash(clientId + REMOTE_ADDR)`; cada borde Reinicia su propio contador. El
`limit_req_zone $binary_remote_addr` de nginx tiene el mismo problema.

No es un fallo de permisos, caché ni despliegue. Es un **hallazgo de diseño**:
el cupo por cliente no se aplica de forma efectiva a través del CDN. No se
cambió nada en el VPS. H8 sigue sin aprobar; para demostrar el mecanismo se
propone una prueba directa al origen con `--resolve` (sección 5ter).

## 5ter. Prueba directa al origen (sin pasar por Cloudflare)

Primero una sola petición para confirmar que el origen responde:

```bash
API_KEY="$(sudo cat /root/.origen_api_key | tr -d '\r\n')"
curl -sS -o /dev/null -D - --resolve api.origen.ar:443:13.140.144.10 \
  -H "X-API-Key: $API_KEY" -H 'X-No-Cache: 1' \
  'https://api.origen.ar/v1/domains?h8c=probe' \
  | grep -iE '^(HTTP/|server:|x-cache-status:|content-type:)'
unset API_KEY
```

Si responde `200`, repetir la prueba de 21 peticiones en paralelo con
`--resolve api.origen.ar:443:13.140.144.10` añadido a cada `curl`. Así
`REMOTE_ADDR` es la IP del VPS para todas y el sujeto del limitador es único.

Esto demuestra **el mecanismo en el origen**, no el comportamiento a través de
Cloudflare. El hallazgo del CDN queda registrado aparte y su corrección
(`set_real_ip_from` / `real_ip_header` u otra decisión) requiere acta: cambia
la interpretación de `REMOTE_ADDR` y puede afectar a otras capas.

### Intento 3 — directo al origen (no concluyente)

Sonda previa: `--resolve api.origen.ar:443:13.140.144.10` → `HTTP/2 200`,
`server: nginx/1.28.3`, `x-cache-status: BYPASS`.

21 peticiones en paralelo contra el origen, todas en
`1796047227.164540185`–`1796047227.373006964`, todas `200`, `BYPASS`, con
`remote_addrs=13.140.144.10` (una sola IP). Sigue sin aparecer `429`.

**Causa del intento 3:** el estado de la ventana es un único archivo
`70e8cd69…169.json` con `{"window":1796047227,"count":21}`. Ese `hash` coincide
con `sha256("0\0" . "13.140.144.10")`, es decir **cliente sintético `id=0`**,
no con `id=1`. `API_INTERNAL_KEY` está configurada (`internal_key_configured=yes`)
y se evalúa en `ApiKeyAuthenticator.php:53-62` antes de la BD, con cupo 100.
Aunque la consulta por `api_key` devuelve `1|OFTAR · Verificación Browse/API|20`,
esa ruta nunca se alcanza para esta clave: el cupo real era 100, no 20.

Segundo hallazgo de configuración: la clave de `/root/.origen_api_key` duplica
la clave interna de diagnóstico, por lo que el límite del cliente `id=1` queda
sin efecto para esa clave. Se prueba con la clave alternativa del fixture
(`/var/lib/postgresql/.origen_api_key`, sección 5quater). H8 sigue sin aprobar.

## 5quater. Prueba con la clave del fixture original

Verificar primero qué cliente autentica esa clave, sin imprimirla:

```bash
{
  printf "\\set key '%s'\n" "$(sudo cat /var/lib/postgresql/.origen_api_key | tr -d '\r\n')"
  printf "SELECT id, institution_name, rate_limit_per_second FROM public.api_clients WHERE api_key = :'key' AND is_active = TRUE;\n"
} | sudo -u postgres psql -d origen_codes -At
```

Si devuelve `id=1` con cupo 20, repetir las 21 peticiones en paralelo contra
el origen usando `ALT_KEY` en lugar de `API_KEY` y prefijo `h8d=`. El archivo
de estado esperado es `sha256("1\0" . "13.140.144.10")` =
`6b8bcaf811883562b48ca3cc5b2cda0bdbd6d642eb9050ebb4d13213ef41e3b8`.

Si vuelve a autenticar como `id=0`, detener: no hay clave de BD disponible
sin generar una nueva, y eso requiere acta separada.

### Intento 4 — clave alternativa del fixture

La consulta por `api_key` usando `/var/lib/postgresql/.origen_api_key` devolvió
**cero filas**: esa clave no pertenece a ningún `api_client` activo. No hay una
clave de BD disponible que no sea la `API_INTERNAL_KEY`. Para autenticar como
`id=1` (cupo 20) hace falta rotar la clave del cliente de prueba, lo cual es un
`UPDATE` en `origen_codes` y requiere acta. Ver
`docs/portal-clientes/acta-autorizacion-h8-rotacion-clave-prueba.md`.

### Intento 5 — rotación ejecutada, extracción de clave incorrecta

Bajo acta firmada R1…R4 se rotó la clave del cliente `id=1`. El archivo
`/root/.origen_api_key` pasó de 65 a 74 bytes: el `RETURNING` de psql añadió
`UPDATE 1` como segunda línea. Al concatenar ambas líneas la clave quedó
inválida: 21 respuestas `401`, sin `429` y sin consumo de cupo. No es un fallo
del limitador. Se repite la prueba leyendo solo la primera línea del archivo.

### Intento 6 — conforme (origen, cliente `id=1`)

Con `API_KEY="$(sudo head -n 1 /root/.origen_api_key | tr -d '\r\n')"`, 21
peticiones en paralelo contra el origen con
`--resolve api.origen.ar:443:13.140.144.10`:

```
start=1796047474.007975041
req=01 … req=16  code=200  retry_after=-
req=17 t=1796047474.395166199 code=429 retry_after=1
body="code":"rate_limit_exceeded"
req=18 … req=21  code=200  retry_after=-
end=1796047474.253116509
state_client1={"window":1796047474,"count":20}
```

20 respuestas `200`, una `429` con `Retry-After: 1` y
`"code":"rate_limit_exceeded"` dentro de `error`, todas dentro del segundo
`1796047474`. El estado quedó
frenado en `count=20` para `sha256("1\0" . "13.140.144.10")`, con lo que se
confirma que la clave autenticó como cliente `id=1` (cupo 20) y no como el
sintético `id=0`. No se transcribió por separado la consulta `key_client`:
la identidad queda acreditada por el hash del archivo de estado. La etiqueta
`req=17` no indica orden de llegada, porque `xargs -P 21` genera las peticiones
en paralelo; el criterio es 20 permitidas y 1 denegada.

Log del VPS: `/root/h8_429_final2_<marca de tiempo>.log` (guardado con `tee`;
sin secretos). No se imprimieron claves ni apareció `5xx`.

## 6. Criterios de aceptación

| # | Comprobación | Estado |
|---|---|---|
| C1 | `api_rate_writable=yes` y sin errores recientes del limitador | Ejecutado: `yes`, sin errores |
| C2 | `L` conocido y `L + 1 <= B`; `N` elegido sin cambiar nginx ni la BD | Ejecutado: `L=20`, `B=40`, `N=21` |
| C3 | `L` peticiones en `200` y una en `429` | Ejecutado: 20 `200`, 1 `429`; `count=20` |
| C4 | `429` incluye `Retry-After: 1` y `"code":"rate_limit_exceeded"` | Ejecutado: `retry_after=1`, cuerpo conforme |
| C5 | Todas las peticiones quedan dentro de un mismo segundo (`t`) y `x_cache=BYPASS` | Ejecutado: ventana `1796047474`; `X-No-Cache: 1` en las 21; `BYPASS` verificado en los intentos 1–3 (no capturado en el 6) |
| C6 | Sin `5xx`, sin clave impresa y log guardado sin secretos | Ejecutado: sin `5xx`; `/root/h8_429_final2_*.log` |
| C7 | Evidencia transcrita en este checklist y en `informe-final.md` | Ejecutado |

Si C3 falla porque el `429` aparece antes o después, no se marca aprobado:
se revisa la ventana, la caché o el `burst` de nginx. Intentos 1–5: C3/C4 sin
aprobar; ver §5bis y §5ter. En el intento 6 la denegación cayó en la etiqueta
`req=17` porque las peticiones se lanzaron en paralelo.

## 7. Alcance

Genera tráfico real contra la API; el cupo del cliente se consume durante
**1 segundo**. No se modificaron nginx, PHP ni `.env`. Sí se rotó la clave del
cliente de prueba en `origen_codes`, bajo acta R1…R4, para poder autenticar
como `id=1`. La prueba se hizo contra el origen (`--resolve`), no a través de
Cloudflare; el comportamiento detrás del CDN queda como reserva. El asistente
no accedió al VPS y solo transcribió la evidencia aportada.

## 8. Reservas registradas

1. **CDN — cerrada el 2026-11-30:** en la prueba original por Cloudflare,
   `REMOTE_ADDR` era la IP del borde y varió entre ~13 direcciones, por lo que
   el cupo PHP por cliente y el `limit_req` de nginx por `$binary_remote_addr`
   quedaban divididos. Bajo acta firmada N1…N8 se aplicó `real_ip` solo a
   `api.origen.ar` con los rangos oficiales y `CF-Connecting-IP`. Verificación:
   `real_ip_header` activo en nginx, `state.count=20` para el hash del cliente
   real `2a02:c207:2335:4071::1` y `429` con `Retry-After: 1` también **a través
   de Cloudflare**, sin `5xx` ni afectación del portal. Ver
   `acta-autorizacion-cloudflare-real-ip.md` §3ter y §7.
2. **Clave interna:** la clave anterior de `/root/.origen_api_key` duplicaba
   `API_INTERNAL_KEY` y autenticaba como `id=0` (cupo 100), shadowing el cupo
   del cliente `id=1`. Ya resuelta por la rotación del acta R1…R4.
3. **Script de rotación — cerrada el 2026-11-30:** `tools/rotar_clave_api.sh`
   redirigía la salida completa de `psql -Atc ... RETURNING api_key`, que incluye
   el command tag `UPDATE 1` como segunda línea. Bajo
   `acta-autorizacion-limpieza-vhost-y-rotacion.md` §K (K1…K5 firmadas) se corrigió
   para escribir solo la primera línea; se publicó y verificó con hash
   `f0449c9abcbbb050bfba08829c8dfd345df5b1fa203f8ee9ab348c84a756d9ac` y
   `bash -n` sin errores, sin rotar credenciales. Ver §K.8 del acta.
