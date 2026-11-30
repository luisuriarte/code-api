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
