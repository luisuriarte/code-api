# Acta de autorización — Evolución M6: hash de credenciales de la API propia (`V11.001`)

> **Estado (2026-11-30): FIRMADA (D1…D10); EJECUCIÓN EN CURSO CON DESVÍO.**
> `V11.001 up` se aplicó en `origen_codes` sin que existiera el backup previo
> exigido por D2: el `pg_dump` falló por `Permission denied` al escribir en
> `/root`. El responsable autorizó hacer un backup inmediato; se registró como
> **post-cambio**, no como backup previo. **Falta la rotación de prueba para
> cerrar M6.**
> **Fecha del borrador:** 2026-11-29. **Firma:** 2026-11-30.
> **Autorizado por:** responsable del proyecto.
> **Relación:** continuación de la Etapa 8 (`acta-autorizacion-etapa-8.md`),
> cierre condicionado `SEG-02` de `docs/audit/informe-final.md:43`.

## 1. Alcance propuesto

Migrar el almacenamiento de las credenciales de la API propia (`/v1`,
`public.api_clients`) de texto plano a `SHA-256(clave + NUL + API_KEY_PEPPER)`,
manteniendo la lectura de las claves legacy por compatibilidad.

**Este cambio apunta a la base operativa `origen_codes`, no a una base de
prueba.** Es la única base que contiene `public.api_clients` (excepción ya
documentada en la Etapa 8, punto 4.2, y en
`docs/portal-clientes/arquitectura-credenciales-api.md`). Por eso requiere una
autorización explícita y separada: ninguna autorización de las Etapas 5 a 13
cubre esta ejecución.

Quedan **fuera** de esta propuesta:

- Las migraciones `V5.001` a `V10.002`, que no se ejecutan en `origen_codes`.
- `V10.002__origen_med_no_superuser`: cambio cluster-wide, prohibido reejecutar.
- Cualquier escritura en Invoice Ninja, FreeScout, Nginx o PHP-FPM salvo la
  recarga de PHP necesaria para que `API_KEY_PEPPER` esté disponible.
- Scopes, expiración, último uso, medición de consumo ni cola de notificaciones.
- Commit, push o deploy: el responsable decide cuándo y cómo se registran.

## 2. Estado real del código (preparado, no ejecutado)

| Artefacto | Estado |
|---|---|
| `sql/10_portal_clientes/V11.001__api_key_hash.up.sql` | Preparado. Guarda de base exacta `origen_codes`; agrega `key_prefix VARCHAR(12)` y `key_hash VARCHAR(64)`, deja `api_key` nullable, sin backfill y con privilegios por objeto (`up.sql:21-59`). |
| `sql/10_portal_clientes/V11.001__api_key_hash.down.sql` | Preparado. Revierte solo si no hay filas con `api_key IS NULL`; si las hay, emite `NOTICE` y no toca columnas (`down.sql:27-49`). |
| `api/http/ApiKeyHash.php` | `enabled()` lee `API_KEY_PEPPER`; `of()` calcula `sha256(clave . "\0" . pepper)`; `prefix()` toma 12 caracteres; `columnsAvailable()` detecta la columna por `information_schema` y cachea por conexión. |
| `api/http/ApiKeyAuthenticator.php:66-95` | Doble lectura: primero `key_prefix` + `key_hash`, después `api_key` legacy. No revela qué camino autenticó. |
| `portal-clientes/Services/ApiCredentialService.php:61-89,148-177` | Creación y rotación escriben hash cuando hay pepper y columnas. La rotación con hash pone `api_key = NULL`, con lo que la clave anterior deja de autenticar también por la vía legacy. |
| `.env.example:40` | Documenta `API_KEY_PEPPER=` sin valor real. |
| `tests/run.php:4471,4550-4567` | Regresiones estáticas de hash, doble lectura, artefactos SQL y documentación del pepper. |
| `sql/10_portal_clientes/README.md:40-41,52,59` | Marca `V11.001` como preparada, fuera de las dos secuencias de migración y sin autorización. |

Verificación local ya ejecutada: `php tests/run.php` → `OK: 4220 comprobaciones`.
Eso comprueba el código y los artefactos, **no la migración en la base**.

## 3. Decisiones que el responsable debe autorizar explícitamente

| # | Decisión | Valor propuesto | Autorizado |
|---|---|---|---|
| D1 | Base objetivo | Únicamente `origen_codes`, con guarda de `current_database()` en `up` y `down` | X |
| D2 | Backup previo | `pg_dump -Fc` de `origen_codes` con hash SHA-256 registrado antes de cualquier `ALTER TABLE` | X |
| D3 | Pepper | Valor aleatorio nuevo en `API_KEY_PEPPER` del `.env` del servidor; nunca versionado, nunca impreso, nunca reutilizado | X |
| D4 | Ventana y rotación | Ventana acordada por el responsable el 2026-11-30. Única credencial a rotar: la de prueba `OFTAR · Verificación Browse/API` (`api_client_id=1`); la clave nueva se entrega desde el portal por el responsable, sin imprimirla | X |
| D5 | Compatibilidad temporal | Sin backfill: las claves legacy siguen en `api_key` y se leen por doble lectura hasta su rotación | X |
| D6 | Revocación de claves rotadas | La rotación con hash pone `api_key = NULL`; la clave anterior deja de ser válida de inmediato | X |
| D7 | Recarga de PHP | `php8.5-fpm` recargado tras configurar el pepper, antes de crear/rotar credenciales | X |
| D8 | Rollback | Solo con revisión humana; si hay claves nuevas, la guarda impide revertir y no se fuerza | X |
| D9 | Alcance comercial | Sin escrituras en Invoice Ninja ni cambios en catálogos, `/admin` ni sitio público | X |
| D10 | Registro | Sin commit, push ni deploy por el asistente; el responsable decide | X |

**D1…D10 firmadas el 2026-11-30.** La sección 4 queda autorizada; no se
autorizan acciones fuera de `origen_codes`, la variable `API_KEY_PEPPER`, la
recarga de `php8.5-fpm` ni la credencial de prueba `id=1`.

## 4. Procedimiento propuesto (solo tras autorización)

1. **Preflight de solo lectura** en `origen_codes`: confirmar `current_database()`,
   existencia de `public.api_clients`, columnas actuales, cantidad de filas
   activas y cantidad de filas con `api_key IS NULL`. No imprimir claves.
2. **Backup** `pg_dump -Fc` y registro de su hash SHA-256.
3. **Configurar `API_KEY_PEPPER`** en el `.env` del servidor y recargar PHP.
   Verificar solo que la variable está presente y no vacía; nunca mostrar su valor.
4. **Aplicar `V11.001__api_key_hash.up.sql`** en una única transacción.
5. **Verificación `SELECT`-only** posterior:
   - `key_prefix` y `key_hash` existen y son nullable.
   - `api_key` es nullable.
   - Ninguna fila tiene `key_hash` sin `key_prefix`, ni viceversa.
   - El número de filas activas es idéntico al del preflight.
   - Los privilegios de `origen_admin` sobre la tabla y la secuencia son los previstos.
   - Las salidas se limitan a conteos, tipos, booleanos y hashes truncados.
6. **Prueba HTTP acotada** contra `/v1`: una clave legacy existente sigue
   devolviendo `200`; una clave inexistente devuelve `401`; se registra solo
   `status`, `error_code` y un hash de la clave enviada.
7. **Rotación autorizada** de una credencial de prueba: la clave nueva devuelve
   `200`; la anterior devuelve `401`; `api_key` queda `NULL` y `key_prefix`/
   `key_hash` poblados para esa fila. Sin imprimir secretos.
8. **Registro** de hash del backup, fecha y hora de ejecución, conteos,
   resultados HTTP y hash truncado de las credenciales en `docs/validation/logs/`.

## 5. Criterios de aborto y rollback

- Abortar antes del paso 4 si falla el preflight, si no hay backup verificado o
  si `API_KEY_PEPPER` no está configurado.
- Abortar antes de rotar si la clave legacy de prueba no autentica con `200`.
- No revertir si existen filas con `api_key IS NULL`: la guarda de `down.sql`
  está diseñada para omitir la reversión y avisar. Forzarla destruiría
  credenciales nuevas y está prohibido sin autorización adicional.
- Ante cualquier anomalía: detener, no reintentar, documentar y reportar al
  responsable.

## 6. Resultado de la ejecución

### 6.1 Evidencia recibida el 2026-11-30

```text
ts=20261130_132933
preflight=origen_codes|api_clients|1|0
pg_dump=ERROR: could not open output file
        /root/origen_codes.pre-m6.20261130_132933.dump: Permission denied
sha256sum=No such file or directory
columnas_antes=api_key|character varying|NO
pepper=presente
V11.001 up=BEGIN/DO/ALTER TABLE/COMMENT x3/DO/COMMIT
columnas_despues=api_key|character varying|YES
                key_hash|character varying|YES
                key_prefix|character varying|YES
conteos=1|0|0
legacy=200
inexistente=401
```

`pepper=presente` solo confirma que `API_KEY_PEPPER` existe y no está vacío; no
se imprimió su valor. La migración se aplicó en la base exacta `origen_codes` y
no hubo backfill: 1 fila activa, 0 filas con `key_hash` sin `key_prefix` y 0 con
`key_prefix` sin `key_hash`. La lectura legacy y el rechazo de clave inexistente
siguieron funcionando.

### 6.2 Desvío registrado

El backup previo exigido por D2 **no existe**: `pg_dump` no pudo escribir en
`/root` y `sha256sum` no encontró el archivo. El procedimiento debió detenerse
antes de `ALTER TABLE` según el §5, pero se continuó. No hay backup *anterior* a
la migración; por decisión del responsable se hizo un **backup inmediato
post-cambio**, documentado como tal y no como backup previo:

```text
archivo=/tmp/origen_codes.post-m6.20261130_133215.dump
sha256sum=08ebcd3785c5c9e1ba021c552049123c82969d73179d6213f1cd8c0ef0bc83d0
```

No se ejecutó rollback: no había nada que restaurar y la migración no
destruyó datos.

### 6.3 Estado de comprobaciones

| Comprobación | Resultado |
|---|---|
| Autorización D1…D10 | Conforme (firmadas el 2026-11-30) |
| Backup previo y hash SHA-256 | **No conforme**: `pg_dump` falló; no hay archivo ni hash |
| Backup inmediato post-cambio y hash SHA-256 | Conforme; `/tmp/origen_codes.post-m6.20261130_133215.dump`, SHA-256 `08ebcd37…0bc83d0` |
| `API_KEY_PEPPER` configurado sin valor versionado | Conforme (solo presencia verificada) |
| `V11.001 up` aplicado en `origen_codes` | Conforme (transacción completada) |
| Verificación `SELECT`-only | Conforme para columnas, nulabilidad y conteos; privilegios no verificados |
| Clave legacy autentica `200` | Conforme |
| Clave inexistente devuelve `401` | Conforme |
| Rotación de prueba: nueva `200` / anterior `401` | Pendiente |
| Sin secretos en logs ni en el repositorio | Conforme hasta ahora |
| Suite estática tras el cambio | Pendiente de ejecutar en local |
| Suite funcional tras el cambio | No ejecutada; no reiniciar `VAL-%` sin ventana separada |

## 7. Condición de cierre

M6 se considerará cerrada solo cuando el responsable autorice las decisiones D1
a D10, se registren las evidencias de la sección 6 y se confirme que la API
pública sigue funcionando con claves legacy y con al menos una clave rotada a
hash. La ejecución de `V11.001` **no implica** despliegue de otros cambios ni
autoriza operaciones comerciales. Cualquier rotación de credenciales reales sin
acuerdo previo invalida la prueba y exige reporte inmediato.
