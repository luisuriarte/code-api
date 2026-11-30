# Acta de autorización — retiro del vhost `.bak` y corrección de `tools/rotar_clave_api.sh`

> **Estado: CERRADA el 2026-11-30** (B1…B5 y K1…K5 firmadas; A.3 y K.3
> conformes). No se ejecutó ningún rollback. El asistente no accedió al VPS.
> **Fecha del borrador:** 2026-11-30.
> **Responsable de firmar y ejecutar:** responsable del proyecto, con acceso al VPS.
> **Origen:** `docs/portal-clientes/checklist-seg10-proxy-hsts-csp.md` §E5b/E5c;
> `docs/portal-clientes/checklist-h8-429-limitador.md` §8.3;
> `docs/portal-clientes/acta-autorizacion-cloudflare-real-ip.md` §7.
>
> Son dos ventanas **independientes**: la sección A (nginx) y la sección K
> (script de rotación). Firmar una **no autoriza** la otra; cada una tiene sus
> propias firmas, verificación y rollback. El asistente no accede al VPS.
> No se autorizan cambios en PostgreSQL, `.env`, PHP, el portal de clientes ni
> el sitio público. Tampoco se autoriza rotar credenciales en esta ventana.

## A. Retiro de `api.origen.ar.conf.bak.20261122155423` de `sites-enabled`

### A.1 Situación

El 2026-11-30, `sudo nginx -T` mostró cuatro bloques con
`server_name api.origen.ar`:

| Línea | Archivo |
|---|---|
| 241, 249 | `/etc/nginx/sites-enabled/api.origen.ar.conf` (activo, con `include snippets/cloudflare-realip.conf;`) |
| 404, 412 | `/etc/nginx/sites-enabled/api.origen.ar.conf.bak.20261122155423` (cargado, ignorado por duplicado) |

`nginx -t` termina con `syntax is ok` / `test is successful`, pero emite avisos
`conflicting server name "api.origen.ar" ... ignored` en 80 y 443. El `.bak`
quedó intacto durante SEG-10 y Cloudflare por decisión documentada: no se edita
ni se retira sin acta.

### A.2 Cambio propuesto

**Mover** el `.bak` fuera de `sites-enabled`, conservándolo como evidencia; no
borrarlo. El archivo activo y el snippet de Cloudflare no se modifican.

Precondiciones (solo lectura):

```bash
cd /etc/nginx
TS="$(date +%Y%m%d_%H%M%S)"
echo "backup_ts=$TS"
sudo nginx -T > "/root/nginx-T.pre-retire-bak.$TS.txt" 2>&1
sudo nginx -T 2>/dev/null | awk '
  /^# configuration file/ { file = $0 }
  /server_name[[:space:]]+api\.origen\.ar/ { print NR ": " file " -> " $0 }
'
ls -l /etc/nginx/sites-enabled/api.origen.ar.conf.bak.20261122155423
grep -R "api.origen.ar.conf.bak" /etc/nginx 2>/dev/null || true
sudo cp -p /etc/nginx/sites-enabled/api.origen.ar.conf \
  "/root/api.origen.ar.conf.pre-retire-bak.$TS"
```

Esperado: el mapeo sigue mostrando las cuatro líneas; ningún archivo de
configuración referencia al `.bak` por nombre; el archivo activo existe. Si el
mapeo cambia o aparece una referencia, **detener**.

Aplicación:

```bash
TS="<marca guardada en la precondición>"
sudo mv /etc/nginx/sites-enabled/api.origen.ar.conf.bak.20261122155423 \
  "/root/api.origen.ar.conf.bak.20261122155423.retired.$TS"
sudo nginx -t && sudo systemctl reload nginx
sudo nginx -T > "/root/nginx-T.post-retire-bak.$TS.txt" 2>&1
```

No se toca `/etc/nginx/snippets/cloudflare-realip.conf`. Si `nginx -t` falla,
ejecutar el rollback de A.4 antes de cualquier otra acción.

### A.3 Verificación posterior

```bash
sudo nginx -T 2>/dev/null | awk '
  /^# configuration file/ { file = $0 }
  /server_name[[:space:]]+api\.origen\.ar/ { print NR ": " file " -> " $0 }
'
sudo nginx -T 2>/dev/null | grep -nE \
  'include snippets/cloudflare-realip.conf|set_real_ip_from|real_ip_header'
curl -sS -o /dev/null -w 'api_unauth=%{http_code}\n' https://api.origen.ar/v1/domains
curl -sS -o /dev/null -w 'sitio=%{http_code}\n' https://med.origen.ar/es-AR/
curl -sS -o /dev/null -w 'sitemap=%{http_code}\n' https://med.origen.ar/sitemap.xml
curl -sS -o /dev/null -w 'spoof_http=%{http_code}\n' \
  -H 'X-Forwarded-Proto: http' https://med.origen.ar/portal-clientes/es-AR/login
curl -sS -o /dev/null -w 'spoof_https=%{http_code}\n' \
  -H 'X-Forwarded-Proto: https' https://med.origen.ar/portal-clientes/es-AR/login
sudo tail -n 200 /var/log/nginx/api.origen.ar.error.log | grep -i 'rate limiter' || echo 'no_rate_limiter_errors'
```

Esperado: solo las dos líneas del archivo activo; el `include` y las 22
directivas `set_real_ip_from` siguen presentes; `401` / `200` / `200` y
`200/200`; sin errores del limitador. Registrar la cantidad de avisos
`conflicting server name` antes y después: deben desaparecer los atribuibles al
`.bak` y no deben aparecer avisos nuevos. No se promete "cero avisos" sin
verificar el contenido completo de ambos bloques.

Transcribir en el checklist SEG-10 y en el informe final solo después de
capturada la evidencia. No se marca ninguna comprobación como aprobada de
antemano.

**Ejecución y evidencia (2026-11-30):** el responsable informó que guardó los
backups en su PC, confirmó la ejecución y aportó la salida de A.3:

- `nginx -T`: solo 2 bloques con `server_name api.origen.ar`, líneas 242 y 251,
  de `/etc/nginx/sites-enabled/api.origen.ar.conf` (symlink a
  `sites-available/api.origen.ar.conf`). Ya no aparece
  `api.origen.ar.conf.bak.20261122155423`.
- `include snippets/cloudflare-realip.conf;` en 241 y 250;
  `real_ip_header CF-Connecting-IP;` en 353: el `real_ip` sigue intacto.
- `nginx -t`: `syntax is ok` / `test is successful`, **sin los 4 avisos
  `conflicting server name` previos** (4 → 0).
- `ls -l /etc/nginx/sites-enabled/`: sin entradas `.bak`; el vhost activo es un
  symlink con fecha 2026-11-30 13:07. No se aportó un `diff` del archivo activo
  contra el backup; el responsable confirmó el estado como correcto.
- HTTP: `api_unauth=401`, `sitio=200`, `sitemap=200`, `spoof_http=200`,
  `spoof_https=200` y `no_rate_limiter_errors`.

**A.3 conforme.** No se ejecutó el rollback. El backup conservado en el PC del
responsable no fue verificado desde el asistente.

### A.4 Rollback

```bash
TS="<marca guardada en la precondición>"
sudo mv "/root/api.origen.ar.conf.bak.20261122155423.retired.$TS" \
  /etc/nginx/sites-enabled/api.origen.ar.conf.bak.20261122155423
sudo nginx -t && sudo systemctl reload nginx
sudo nginx -T > "/root/nginx-T.post-rollback-bak.$TS.txt" 2>&1
```

Tras el rollback: las cuatro líneas de `server_name api.origen.ar` vuelven a
aparecer y `nginx -t` no da errores. No se toca la clave de prueba.

### A.5 Firmas

| # | Comprobación | Firma |
|---|---|---|
| B1 | Autorizo mover el `.bak` fuera de `sites-enabled`, sin borrarlo | X |
| B2 | Confirmo el mapeo de los cuatro bloques y que ningún archivo referencia al `.bak` | X |
| B3 | Autorizo `nginx -t` y `systemctl reload nginx` | X |
| B4 | Acepto la verificación de A.3 y su transcripción documental | X |
| B5 | Acepto el rollback de A.4 si falla cualquier comprobación | X |

**B1…B5 firmadas el 2026-11-30.** Queda autorizada la sección A; no se
autorizan cambios adicionales en nginx ni en otros vhosts.

## K. Corrección de `tools/rotar_clave_api.sh`

### K.1 Incidencia

El 2026-11-30 el script escribió 74 bytes en `/root/.origen_api_key` (antes
65): `psql -Atc ... RETURNING api_key` agregó el command tag `UPDATE 1` como
segunda línea. Al usar `tr -d '\r\n'` sobre todo el archivo, la clave quedó
concatenada con ese texto y las 21 peticiones dieron `401`. La mitigación
aplicada fue leer solo la primera línea con `sudo head -n 1`; el archivo sigue
teniendo dos líneas y el script **no se modificó**.

### K.2 Cambio propuesto

Reemplazar el contenido de `tools/rotar_clave_api.sh` por:

```bash
#!/usr/bin/env bash
# Rota la API Key del cliente de verificación OFTAR y la guarda sin mostrarla.
# Uso: sudo bash tools/rotar_clave_api.sh
set -euo pipefail

KEYFILE="/root/.origen_api_key"
CLIENTE="OFTAR · Verificación Browse/API"

# La salida de psql con RETURNING incluye el command tag "UPDATE n".
# Se valida en un archivo temporal de /root y solo se escribe la clave.
tmp="$(mktemp /root/.origen_api_key.tmp.XXXXXX)"
trap 'rm -f "$tmp"' EXIT

sudo -u postgres psql -v ON_ERROR_STOP=1 -d origen_codes -Atc \
"UPDATE public.api_clients
    SET api_key = encode(gen_random_bytes(32), 'hex')
  WHERE institution_name = '${CLIENTE}' AND is_active = TRUE
  RETURNING api_key;" > "$tmp"

key="$(head -n 1 "$tmp")"
lineas="$(grep -c . "$tmp" || true)"
if ! printf '%s' "$key" | grep -Eq '^[0-9a-f]{64}$' || [ "$lineas" -gt 2 ]; then
  printf 'Salida inesperada de psql; %s no se modificó.\n' "$KEYFILE" >&2
  exit 1
fi
if [ "$lineas" -eq 2 ] && ! sed -n '2p' "$tmp" | grep -Eq '^UPDATE [0-9]+$'; then
  printf 'Salida inesperada de psql; %s no se modificó.\n' "$KEYFILE" >&2
  exit 1
fi

printf '%s\n' "$key" > "$KEYFILE"
chmod 600 "$KEYFILE"

printf 'Clave rotada y guardada en %s (%s bytes). No se mostró en pantalla.\n' \
  "$KEYFILE" "$(wc -c < "$KEYFILE")"
```

El archivo temporal lo crea `mktemp` con permisos `600` y se borra con `trap`.
Si la salida no es una clave hexadecimal de 64 caracteres, o si hay más de dos
líneas,no se escribe `/root/.origen_api_key`: la clave vigente queda intacta.
El mensaje de error no incluye la clave.

**No se ejecuta este script en esta ventana.** La corrección evita el problema
en futuras rotaciones; no elimina la segunda línea ya presente en
`/root/.origen_api_key`, por lo que las verificaciones siguen leyendo solo la
primera línea hasta que se autorice una rotación nueva.

### K.3 Precondiciones y verificación

Antes del cambio:

```bash
cd /var/www/html/origen.ar/code-api
sha256sum tools/rotar_clave_api.sh
sudo wc -l /root/.origen_api_key
sudo sed -n '2p' /root/.origen_api_key | grep -Eq '^UPDATE [0-9]+$' && echo 'tag_presente=yes' || echo 'tag_presente=no'
```

Tras aplicar el cambio y subirlo al VPS:

```bash
cd /var/www/html/origen.ar/code-api
php tests/run.php
git diff --check
bash -n tools/rotar_clave_api.sh
sha256sum tools/rotar_clave_api.sh
API_KEY="$(sudo head -n 1 /root/.origen_api_key | tr -d '\r\n')"
curl -sS -o /dev/null -w 'api_auth=%{http_code}\n' \
  -H "X-API-Key: $API_KEY" 'https://api.origen.ar/v1/domains?limpieza=1'
unset API_KEY
```

Esperado: suite local sin regresiones (registrar el número exacto que informe),
`git diff --check` sin errores, `bash -n` sin salida, hash del script distinto
al previo, `api_auth=200`, `tag_presente=yes` antes del cambio y ninguna clave
impresa. Si `api_auth` no es `200`, detener y documentar; no reintentar.

### K.4 Rollback

Restaurar el archivo anterior desde el hash/copia guardada en K.3 (o desde
git), sin tocar `/root/.origen_api_key`:

```bash
cd /var/www/html/origen.ar/code-api
sudo cp -p /root/rotar_clave_api.sh.pre.$TS tools/rotar_clave_api.sh
bash -n tools/rotar_clave_api.sh
```

Si el cambio ya se subió al VPS, restaurar también allí la copia previa. No
ejecutar el script durante el rollback: generaría una clave nueva y anularía
la vigente.

### K.5 Firmas

| # | Comprobación | Firma |
|---|---|---|
| K1 | Autorizo editar únicamente `tools/rotar_clave_api.sh` | X |
| K2 | Confirmo que no se rota la clave ni se imprime ningún secreto en esta ventana | X |
| K3 | Autorizo subir el script corregido y ejecutar `bash -n` | X |
| K4 | Acepto la verificación de K.3 y su transcripción documental | X |
| K5 | Acepto el rollback de K.4 si falla cualquier comprobación | X |

**K1…K5 firmadas el 2026-11-30.** Quedó autorizada la edición local del script
y su subida al VPS; no se autorizó ejecutarlo ni rotar credenciales.

### K.6 Registro de la edición local (2026-11-30)

- Hash SHA-256 antes: `7815BB81CB20CBE91C5C377449CB751AACB0D204D7E8ED81068C272FAAC451A1`.
- Se reemplazó `tools/rotar_clave_api.sh` por el contenido exacto de K.2; **no
  se ejecutó el script**.
- Hash SHA-256 después: `F0449C9ABCBBB050BFBA08829C8DFD345DF5B1FA203F8EE9AB348C84A756D9AC`.
- `php tests/run.php` → `OK: 4220 comprobaciones`; `git diff --check` sin errores.
- `bash -n` no está disponible en el entorno local del asistente: ejecutarlo en
  el VPS según K.3.
- No se tocó `/root/.origen_api_key`, PostgreSQL, `.env`, PHP ni nginx. El
  asistente no accedió al VPS.

### K.7 Intento de verificación en el VPS (2026-11-30)

Evidencia aportada por el responsable:

```text
sha256sum=7815bb81cb20cbe91c5c377449cb751aacb0d204d7e8ed81068c272faac451a1  tools/rotar_clave_api.sh
bash -n → sin salida (OK)
api_auth=200
```

`api_auth=200` confirma que la clave vigente autentica al leer solo la primera
línea de `/root/.origen_api_key`. En ese momento **el hash del VPS seguía siendo
el anterior** (`7815bb81…451a1`), por lo que K.3 quedó temporariamente sin
aprobar. No se rotó ninguna credencial ni se imprimió la clave.

### K.8 Verificación definitiva (2026-11-30)

Tras publicar el script corregido, el responsable aportó:

```text
sha256sum=f0449c9abcbbb050bfba08829c8dfd345df5b1fa203f8ee9ab348c84a756d9ac  tools/rotar_clave_api.sh
bash -n → sin salida (OK)
```

Coincide con el hash calculado en K.6 y `bash -n` no informa errores. **K.3
conforme.** La comprobación `api_auth=200` de K.7 sigue vigente: no se rotó la
clave en esta ventana. No se ejecutó el rollback; la versión previa del script
sigue disponible para restaurar si hiciera falta.

## Cierre

| Sección | Firmas | Ejecución | Estado |
|---|---|---|---|
| A — vhost `.bak` | B1…B5 | Ejecutada el 2026-11-30; A.3 conforme | Cerrada; rollback no ejecutado |
| K — script de rotación | K1…K5 | Publicado y verificado el 2026-11-30; hash y `bash -n` conformes | Cerrada; rollback no ejecutado |

A.3 y K.3 están conformes con la evidencia transcripta. No se rotaron
credenciales, no se imprimieron secretos y no se ejecutó ningún rollback. La
decisión de commitear o publicar correspondió al responsable.
