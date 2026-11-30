# Acta de autorización H8 — rotar la clave del cliente API de prueba

> **Estado: EJECUTADA el 2026-11-30 (R1…R4 firmadas). Cierre registrado.**
> **Fecha:** 2026-11-30.
> **Responsable de firmar y ejecutar:** responsable del proyecto, con acceso al VPS.
> **Origen:** `docs/portal-clientes/checklist-h8-429-limitador.md` §5quater e
> `informe-final.md:44,164` (SEG-03).
>
> Esta acta **no autoriza** cambios en nginx, PHP, `.env`, migraciones ni en
> otros clientes. Autoriza únicamente la rotación de la clave del cliente de
> prueba `OFTAR · Verificación Browse/API` (`id=1`) para poder verificar H8.
> El asistente no accede al VPS.
>
> **Resultado:** rotación ejecutada y H8 verificado contra el origen: 20 ×
> `200`, 1 × `429` con `Retry-After: 1` y `error.code=rate_limit_exceeded`.
> Ver §7.

## 1. Por qué hace falta

`ApiKeyAuthenticator.php:53-62` evalúa `API_INTERNAL_KEY` **antes** de consultar
la BD. La evidencia del 2026-11-30 mostró:

- `API_INTERNAL_KEY` está configurada (`internal_key_configured=yes`).
- La clave de `/root/.origen_api_key` coincide con esa clave interna: el
  limitador registró `hash("0\0" . "13.140.144.10")`, es decir `id=0`, cupo 100,
  `count=21` sin `429`.
- La misma clave, consultada por `api_key` en la BD, pertenece a `id=1` con
  `rate_limit_per_second=20`, pero esa ruta nunca se alcanza.
- La clave alternativa `/var/lib/postgresql/.origen_api_key` no pertenece a
  ningún cliente activo.

Sin una clave que autentique por BD, H8 no se puede demostrar: el cupo 20 del
cliente de prueba está siendo shadowed por la clave interna.

## 2. Cambio propuesto

Ejecutar el script ya existente en el repositorio, sin editarlo:

```bash
cd /var/www/html/origen.ar/code-api
sudo bash tools/rotar_clave_api.sh
```

Efecto:
`UPDATE public.api_clients SET api_key = encode(gen_random_bytes(32), 'hex')
WHERE institution_name = 'OFTAR · Verificación Browse/API' AND is_active = TRUE`,
y escritura de la nueva clave en `/root/.origen_api_key` con permisos 600.
La clave **no se muestra** en pantalla.

No se cambia `API_INTERNAL_KEY`; la clave anterior queda vigente solo como
clave interna de diagnóstico. No se tocan otros clientes ni el código.

## 3. Precondiciones (solo lectura)

```bash
cd /var/www/html/origen.ar/code-api
sudo -u postgres psql -d origen_codes -Atc \
  "SELECT id, count(*) FROM public.api_clients WHERE institution_name = 'OFTAR · Verificación Browse/API' AND is_active = TRUE GROUP BY id;"
ls -l tools/rotar_clave_api.sh /root/.origen_api_key
```

Esperado: exactamente un cliente activo, `1|1`; script presente. Si el `count`
no es 1, **detener**.

## 4. Verificación posterior

```bash
echo -n 'alt_key_client='
{
  printf "\\set key '%s'\n" "$(sudo cat /root/.origen_api_key | tr -d '\r\n')"
  printf "SELECT id, institution_name, rate_limit_per_second FROM public.api_clients WHERE api_key = :'key' AND is_active = TRUE;\n"
} | sudo -u postgres psql -d origen_codes -At
```

Esperado: `1|OFTAR · Verificación Browse/API|20`. Luego ejecutar las 21
peticiones en paralelo del checklist, contra el origen con
`--resolve api.origen.ar:443:13.140.144.10`. El archivo de estado esperado es
`sha256("1\0" . "13.140.144.10")` =
`6b8bcaf811883562b48ca3cc5b2cda0bdbd6d642eb9050ebb4d13213ef41e3b8`.

Criterio: 20 × `200`, 1 × `429` con `Retry-After: 1` y
`"code":"rate_limit_exceeded"`.

### Incidencia durante la ejecución (2026-11-30)

El script `tools/rotar_clave_api.sh` escribió 74 bytes en
`/root/.origen_api_key` (antes 65): `psql -Atc ... RETURNING api_key` agregó el
command tag `UPDATE 1` como segunda línea. Al usar `tr -d '\r\n'` sobre todo el
archivo, la clave quedó concatenada con ese texto y las 21 peticiones dieron
`401` (sin consumo de cupo, sin `429`). La corrección es leer solo la primera
línea con `sudo head -n 1 /root/.origen_api_key`, sin modificar el archivo ni
la BD. La verificación de identidad debe repetirse con esa misma extracción.

## 5. Rollback

La clave anterior sigue disponible como valor de `API_INTERNAL_KEY` en `.env`,
así que no se crea un archivo secreto adicional. Para restaurar:

```bash
cd /var/www/html/origen.ar/code-api
OLD_KEY="$(sed -n 's/^API_INTERNAL_KEY=//p' .env | tr -d '"\r\n')"
sudo -u postgres psql -v ON_ERROR_STOP=1 -d origen_codes -Atc \
  "UPDATE public.api_clients SET api_key = :'old' WHERE id = 1 AND institution_name = 'OFTAR · Verificación Browse/API' RETURNING id;" \
  -v old="$OLD_KEY"
printf '%s\n' "$OLD_KEY" | sudo tee /root/.origen_api_key > /dev/null
sudo chmod 600 /root/.origen_api_key
unset OLD_KEY
```

**No volver a ejecutar `tools/rotar_clave_api.sh` durante el rollback**: eso
generaría una clave nueva y anularía la restauración. Tras el rollback la clave
vuelve a ser la internal (estado previo documentado) y el archivo queda con una
sola línea. Si el valor de `.env` tiene comillas o espacios, revisar antes de
ejecutar; no imprimir `OLD_KEY`.

## 6. Firmas

| # | Comprobación | Firma |
|---|---|---|
| R1 | Autorizo rotar solo la clave de `OFTAR · Verificación Browse/API` (`id=1`) | X |
| R2 | Confirmo el cliente activo único y el script existente (§3) | X |
| R3 | Autorizo el `UPDATE` en `origen_codes` y la escritura en `/root/.origen_api_key` (600) | X |
| R4 | Acepto el rollback de la sección 5 si falla la verificación | X |

**No ejecutar `tools/rotar_clave_api.sh` mientras R1…R3 estén sin firmar.**

## 7. Ejecución y cierre (2026-11-30)

1. Precondición conforme: `1|1`; `tools/rotar_clave_api.sh` y
   `/root/.origen_api_key` presentes.
2. Rotación ejecutada: `Clave rotada y guardada en /root/.origen_api_key
   (74 bytes). No se mostró en pantalla.` El aumento de 65 a 74 bytes se debió
   al command tag `UPDATE 1` escrito como segunda línea.
3. Un primer intento usando todo el archivo devolvió 21 × `401`: la clave
   quedó concatenada con el command tag. No hubo consumo de cupo.
4. Repetido con `sudo head -n 1 /root/.origen_api_key`: 20 × `200` y 1 × `429`
   con `Retry-After: 1` y `"code":"rate_limit_exceeded"`, ventana
   `1796047474`, `state_client1={"window":1796047474,"count":20}` para
   `sha256("1\0" . "13.140.144.10")`. Sin `5xx` ni claves impresas. Log:
   `/root/h8_429_final2_<marca de tiempo>.log`.

La rotación quedó vigente; no se ejecutó el rollback. No se cambiaron nginx,
PHP ni `.env`. El asistente no accedió al VPS ni ejecutó SQL: el responsable
realizó todas las acciones y aportó la evidencia. Ver
`checklist-h8-429-limitador.md` §5 y §8.
