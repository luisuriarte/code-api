# Anexo 6B-2 — Validación ampliada de matching y campos reales de Invoice Ninja

> **Estado: BORRADOR. PENDIENTE DE AUTORIZACIÓN Y DE EJECUCIÓN.**
> No se realizó ninguna llamada HTTP nueva, no se escribió en Invoice Ninja, no
> se ejecutó SQL contra ninguna base y no se marcaron comprobaciones como
> aprobadas. El asistente no verifica el VPS.
> **Fecha del borrador:** 2026-11-30.
> **Relación:** extiende la Etapa 6B (`acta-autorizacion-etapa-6b-invoice-ninja.md`,
> cerrada en prueba el 2026-11-29) sin modificarla. Responde a los riesgos
> residuales de `docs/audit/informe-final.md:178-179` y a la recomendación
> pendiente de `docs/audit/revision-correctiva-fases-1-2-invoice-ninja.md:123`.

## 1. Objetivo y alcance

Ampliar la evidencia de la Etapa 6B con **4 organizaciones ficticias de
prueba**, usando el mismo gateway de solo lectura y un token **de prueba
distinto**. Se valida:

1. **Matching comercial (`/portal-clientes`):** que los criterios `tax_id`,
   `legal_name`, `number` y `email` producen los estados y motivos esperados
   (`exact`, `none`, `needs_review`) contra la versión instalada de Invoice Ninja.
2. **Campos reales de la respuesta:** qué claves trae efectivamente
   `GET /api/v1/clients` (identificadores, contactos, moneda, periodicidad,
   impuestos y `custom_value1..4`), sin inventar valores ni copiarlos al código.

**No se habilita** `INVOICE_NINJA_CLIENT_MATCHING` (gobierna el flujo público y
pertenece a la familia `INVOICE_NINJA_*`, no a este anexo). No se crean vínculos
nuevos salvo el punto A6. No se modifica ninguna variable `INVOICE_NINJA_*`, en
particular `INVOICE_NINJA_ALLOW_LIVE_CALLS`.

## 2. Autorizaciones a marcar por el responsable

| # | Decisión | Valor propuesto | Autorizado |
|---|---|---|---|
| A1 | Base | Solo `origen_codes_portal_clientes` (prueba). Nunca `origen_codes` | X |
| A2 | Token | `PORTAL_CUSTOMER_IN_TOKEN` con token **de prueba**, distinto de `INVOICE_NINJA_API_TOKEN`; nunca impreso ni versionado | X |
| A3 | Llamadas | Solo `GET /api/v1/clients`, con los parámetros ya usados en 6B. Sin `POST`/`PUT`/`PATCH`/`DELETE` | X |
| A4 | Muestreo | Exactamente 4 organizaciones ficticias (A…D), listadas en §4.1, precargadas por el responsable en la instancia de prueba | X |
| A5 | Modo | `mode=http`, `allow_test=true`, `httpEnabled=true` comprobados sin mostrar el token | X |
| A6 | Vínculos | **No crear vínculos nuevos**; solo observar estados. Si se quiere vincular otra organización, requiere autorización explícita adicional | X |
| A7 | Backup | Backup verificado de la base de prueba (los hashes de 6B siguen vigentes o se registran nuevos) | X |
| A8 | Registro | Salidas sin secretos; los datos son ficticios. Guardar en `/root/anexo6b2_*.log` y transcribir en este anexo | X |
| A9 | Entrega | Sin commit, push, deploy ni cambios en producción por el asistente; el responsable decide | X |
| A10 | Carga de fixtures | El responsable creó manualmente los 5 clientes ficticios en I.N. (ya hechos) y crea las 4 organizaciones en la base de prueba; el 6.º cliente preexistente no se modifica. Escritura suya, no cubierta por A3 | X |

**Sin A1, A2, A3, A4 y A10 marcadas, no se ejecuta nada.** A3 sigue limitando a
`GET` las llamadas del asistente y del script de sondeo; A10 autoriza únicamente
la carga manual de datos ficticios por el responsable.

## 3. Estado previo que se reutiliza

| Elemento | Evidencia de 6B |
|---|---|
| Migraciones `V12.001`/`V12.002` en prueba | `up`/`verify` correctos, 0 hallazgos |
| Campos fiscales | El CUIT está en `vat_number`; `id_number` no lo contiene en este tenant. `name`/`display_name` y `number` filtran (`acta 6B:74-91`) |
| Corrección aplicada | `InvoiceNinjaGateway::search()` consulta `id_number` y `vat_number`, `name` y `number`; `collect()` lee los campos reales |
| Casos ya cubiertos | Org 7 (`VAL-CUIT`): 4 búsquedas + revisión por correo. Org 12 (`VAL-NLK`): `link_id=3`, `matched_by=tax_id`, hash `546de1fa9f6f` |
| Suite | Local y VPS: `OK: 4220 comprobaciones`; funcional `49/0` |
| Producción | Intacta; token real solo en la familia `INVOICE_NINJA_*` del catálogo (Etapa 13) |

## 4. Muestreo ficticio y matriz de casos

### 4.1 Datos ficticios a cargar por el responsable

**Son datos de prueba, no clientes reales.** El dominio `.example.test` está
reservado y no enruta correo. Crear solo en la instancia designada como de
prueba por la Etapa 6B (`gestion.uriarte.ar`) y en la base
`origen_codes_portal_clientes`. **Nunca** en producción. Los CUITs fueron
validados con `Cuit::isValid()` (`src/Commercial/Cuit.php:41-57`); el único
inválido es el de entrada del caso C4.

**Organizaciones en la base de prueba del portal (4):**

| Org | Razón social ficticia | `tax_id_cuit` | Correo de contacto | Nº de cliente esperado |
|---|---|---|---|---|
| A | Clínica Aurora Ficticia S.R.L. | `30-31110000-5` | `facturacion@aurora.example.test` | `FIN-AUR-001` |
| B | Centro Médico Beta Ficticio S.A. | `30-31110004-8` | `contacto@beta.example.test` | sin coincidencia |
| C | Instituto Diagnóstico Ficticio S.R.L. | `30-31110005-6` | `informes@diag.example.test` | `FIN-DIAG-001` / `FIN-DIAG-002` |
| D | Laboratorio Delta Ficticio S.A. | `30-31110009-9` | `admin@delta.example.test` | `FIN-DELTA-001` |

**Clientes creados para este anexo en Invoice Ninja (5):**

| # | `name` | `number` | `vat_number` | `id_number` | Contacto |
|---|---|---|---|---|---|
| 1 | Clínica Aurora Ficticia S.R.L. | `FIN-AUR-001` | `30-31110000-5` | vacío | `facturacion@aurora.example.test` |
| 2 | Beta Servicios Ficticios S.A. | `FIN-BET-001` | vacío | vacío | `contacto@beta.example.test` |
| 3 | Instituto Diagnóstico Ficticio S.R.L. | `FIN-DIAG-001` | `30-31110005-6` | vacío | `informes@diag.example.test` |
| 4 | Instituto Diagnóstico Ficticio S.R.L. | `FIN-DIAG-002` | `33-31110003-9` | vacío | `informes2@diag.example.test` |
| 5 | Laboratorio Delta Ficticio S.A. | `FIN-DELTA-001` | vacío | `30-31110009-9` | `admin@delta.example.test` |

El cliente 2 tiene nombre distinto al de la organización B a propósito: así la
búsqueda por razón social no coincide y solo el correo produce `needs_review`.
Los clientes 3 y 4 comparten razón social para forzar la ambigüedad. El cliente
5 guarda el CUIT en `id_number` para ejercitar ese campo alternativo.

**Cliente preexistente en el tenant (6.º, no creado para este anexo):**

| `name` | `number` | `vat_number` | `id_number` | Contacto |
|---|---|---|---|---|
| Test de Origen Salud Codes | `FIN-ORG-001` | `30-12345678-1` | vacío | `test_salud@origen.ar` |

CUIT verificado con `Cuit::isValid()`. Se conserva tal cual: **no renombrar,
borrar ni modificar** ninguno de sus campos, porque puede ser el cliente ya
vinculado en la Etapa 6B (hash `546de1fa9f6f`). Su correo usa el dominio real
`origen.ar`; no se usa en ningún caso C1…C8 y el sondeo es solo `GET`, por lo que
no se envía correo. Ninguno de los ocho casos usa su CUIT, número ni razón
social, así que no altera los resultados esperados.

### 4.2 Matriz de casos a ejecutar

Los `id` reales de organización los asigna la base de prueba: registrar el
mapeo A…D → `id` en E3.

| Caso | Org | Criterio | Entrada | Esperado |
|---|---|---|---|---|
| C1 | A | `tax_id` | `30-31110000-5` | `exact` / `matched_by=tax_id`, 1 candidato (cliente 1) |
| C2 | A | `legal_name` | Clínica Aurora Ficticia S.R.L. | `exact` / `matched_by=legal_name`, mismo cliente 1 |
| C3 | A | `number` | `FIN-AUR-001` | `exact` / `matched_by=number`, mismo cliente 1 |
| C4 | D | `tax_id` con CUIT inválido | `30-31110009-0` | `invalid_cuit`, sin llamada HTTP |
| C5 | B | `tax_id` | `30-31110004-8` | `none`, 0 candidatos (ningún cliente tiene ese CUIT) |
| C6 | B | `email` | `contacto@beta.example.test` | `needs_review` / `email_only_match`, cliente 2, sin auto-link, con `review_id` |
| C7 | C | `legal_name` | Instituto Diagnóstico Ficticio S.R.L. | `needs_review`, 2 candidatos (clientes 3 y 4), sin auto-link |
| C8 | D | `tax_id` | `30-31110009-9` | `exact` / `matched_by=tax_id` vía `id_number`, cliente 5, `vat_number` vacío |

**Controles separados** (no cuentan dentro del muestreo de 4 ni de los 8 casos):
- La organización 7 `VAL-CUIT` ya tiene vínculo `active` de la Etapa 6B;
  cualquier intento de vínculo debe devolver `organization_already_linked`.
- El 6.º cliente (`FIN-ORG-001`, CUIT `30-12345678-1`) es control de no
  regresión: una búsqueda por ese CUIT debe devolver 1 candidato, sin crear
  vínculo ni modificar el cliente.

Registrar para cada caso: `status`, `reason`, cantidad de candidatos,
`matched_by`, hash opaco del `client_id`, `review_id` si aplica, y si se creó o
no un vínculo. Si un caso no puede ejecutarse, escribir **no ejecutado**; no
marcarlo como conforme.

## 5. Inventario de campos reales

Solo nombres y forma de los valores. **No transcribir datos personales ni razones
sociales reales** al documento; usar conteos (`presente`/`ausente`,
`no vacío`/`vacío`).

| Campo | A verificar en la respuesta | Si está ausente |
|---|---|---|
| `id`, `number` | siempre presentes, tipo texto | Hallazgo: revisar mapeo |
| `id_number`, `vat_number` | cuál contiene el CUIT en este tenant | Documentar; el correo nunca es prueba de identidad |
| `name`, `display_name` | presente; cuál usa `collect()` | Texto neutral en la vista |
| `contacts[].email` | lista; usada solo como revisión | Sin coincidencia por correo |
| `currency_code` / `currency_id` | presente y no vacío | No mostrar importes ni moneda inventada |
| Campos de periodicidad / impuestos / `custom_value1..4` | nombres exactos que devuelve la versión instalada | La UI conserva el texto neutral ya implementado (`informe-final.md:179`) |

```text
Fecha/hora del sondeo:
Claves observadas en la respuesta (solo nombres):
Claves ausentes esperadas:
Tasa de vacíos (currency, custom_value1..4):
¿Se mostró algún importe o moneda no provistos por la API? sí / no
```

## 6. Procedimiento sugerido (sin secretos)

1. Confirmar A1…A10 y el backup (A7). Cargar las 4 organizaciones con el
   fixture `fixtures/anexo6b2_organizaciones.sql` (guard de base; reejecutable
   por `code`; **solo antes de los casos**). Repetir la comprobación de modo sin
   imprimir el token:

   ```bash
   cd /var/www/html/origen.ar/code-api
   sudo -u postgres psql -d origen_codes_portal_clientes -v ON_ERROR_STOP=1 \
     -f docs/portal-clientes/fixtures/anexo6b2_organizaciones.sql
   php -r 'require "bootstrap.php"; $g = new OrigenSalud\Commercial\InvoiceNinjaGateway(); echo $g->mode(), PHP_EOL; var_export(OrigenSalud\CustomerPortal\Config::invoiceNinjaHttpEnabled()); echo PHP_EOL;'
   ```

   La base es `origen_codes_portal_clientes`, no `_test`: la acta 6B autoriza
   esa base (`acta-autorizacion-etapa-6b-invoice-ninja.md:19,35,157`) y es la
   que tiene `V12.001`. El intento con `_test` falló con «column
   "tax_id_cuit" does not exist»; con `ON_ERROR_STOP=1` la transacción se
   abortó y **no insertó nada**. El fixture ahora verifica las columnas antes
   de insertar.

2. Tomar snapshot **antes** (solo `SELECT`):

   ```bash
   sudo -u postgres psql -d origen_codes_portal_clientes -c "SELECT organization_id, operation, result, count(*) FROM os_customer.invoice_ninja_link_event WHERE organization_id BETWEEN 13 AND 16 GROUP BY 1,2,3 ORDER BY 1,2,3;"
   sudo -u postgres psql -d origen_codes_portal_clientes -c "SELECT organization_id, action, result, count(*) FROM os_customer.audit_log WHERE organization_id BETWEEN 13 AND 16 GROUP BY 1,2,3 ORDER BY 1,2,3;"
   sudo -u postgres psql -d origen_codes_portal_clientes -c "SELECT organization_id, status, count(*) FROM os_customer.invoice_ninja_duplicate_review WHERE organization_id BETWEEN 13 AND 16 GROUP BY 1,2 ORDER BY 1,2;"
   ```

   Nota: `invoice_ninja_link_event` tiene la columna `result`, **no** `status`
   (`V12.001:201-217`).

3. Ejecutar los casos C1…C8 con el runner
   `fixtures/anexo6b2_run_cases.php`. Usa
   `CommercialLinkService::searchClients()`, que cubre `number` (C3) y valida
   el CUIT antes de la red (C4); **nunca** invoca `link()`. No escribe en
   Invoice Ninja, pero en la base de prueba **sí** registra un evento `search`
   y una fila de `audit_log` por caso, más una revisión en C6 y C7: eso es
   esperado y se mide en E4. Antes de buscar verifica base exacta,
   `mode=http`, tenant y organizaciones 13…16; no imprime token, correos ni
   razones sociales:

   ```bash
   cd /var/www/html/origen.ar/code-api
   php -r 'require "bootstrap.php"; require "portal/Config.php"; $c=OrigenSalud\Portal\Config::commercialAdminDatabase(); echo "dsn_present=",($c["dsn"]!==""?"yes":"no")," user_present=",($c["user"]!==""?"yes":"no")," pass_present=",($c["pass"]!==""?"yes":"no"),PHP_EOL;'
   ANEXXO6B2_ENV_FILE=/root/etapa6b_cliente.env \
     php docs/portal-clientes/fixtures/anexo6b2_run_cases.php all 2>&1 \
     | tee /root/anexo6b2_casos_$(date +%Y%m%d_%H%M%S).log
   ```

   La primera línea solo dice si están las variables, **sin imprimir valores**.
   Si `dsn_present=no`, el runner necesita el archivo de entorno seguro que el
   responsable ya usa para el sondeo 6B; se indica con
   `ANEXXO6B2_ENV_FILE=/ruta/real` (solo la ruta, nunca el token). Ese archivo
   debe contener `COMMERCIAL_ADMIN_DB_DSN` (o `PORTAL_CUSTOMER_DB_DSN`) y sus
   variables de usuario/contraseña. Se carga antes que `.env` y no lo modifica.
   Ajustá la ruta si tu archivo es otro.

   Un caso suelto: `ANEXXO6B2_ENV_FILE=/root/etapa6b_cliente.env php docs/portal-clientes/fixtures/anexo6b2_run_cases.php C1`.

   **Primer intento (2026-11-30, no contabilizado):** `mode=http` y
   `httpEnabled=true`, snapshots en 0 filas, pero el runner abortó con
   `commercial_database_unavailable` **antes** de abrir cualquier búsqueda.
   La causa fue que el bootstrap raíz no registra el autoloader de
   `OrigenSalud\Portal\`: `class_exists(Portal\Config)` devolvió `false` y
   `commercialAdminDatabase()` entregó un DSN vacío. El runner ya registra ese
   prefijo sin iniciar sesión. No se generaron eventos, auditorías ni
   revisiones; no hay nada que deshacer y C1…C8 siguen sin ejecutar.

   **Segundo intento (2026-11-30, no contabilizado):** con el autoloader
   corregido, `dsn_present=yes`, `user_present=yes` y `pass_present=yes`, pero
   `new PDO()` falló y el runner abortó antes de buscar. El runner ahora
   imprime `pdo_pgsql`, las partes no sensibles del DSN y el detalle de PDO con
   usuario/contraseña redactados. Tampoco generó eventos ni revisiones.

   **Tercer intento (2026-11-30, no contabilizado):** la conexión PDO abrió y
   las filas 13…16 existen y están `active` tanto por `psql` como por la misma
   conexión PHP. El fallo fue del guard del runner: `findOrganization()` no
   selecciona `code` (`CommercialLinkRepository.php:27-31`) y la comparación
   quedaba vacía. El guard ya consulta `code`/`status` directamente. Tampoco
   generó eventos ni revisiones.

   Reejecutar acumula eventos/revisiones; para E4 conviene correr `all` una
   sola vez. El formulario de `/admin/commercial` no envía `number` ni acepta
   un CUIT inválido, por eso no alcanza para C3/C4
   (`portal/Controllers/AdminCommercialController.php:130-136`).

   **Ejecución real del 2026-11-30:** `8/8` casos coincidentes con lo esperado;
   ver E3b. No se marca V2 como aprobada hasta completar E4…E8 y la firma de
   A1…A10.

4. Repetir las tres consultas del paso 2 y comparar: esperado **7** eventos
   `search/success` y **7** filas `commercial.client_search/success` (C4 sale
   por `invalid_cuit` antes del gateway y no registra evento) y 2 revisiones
   nuevas (`email_only_match` en org 14 y `legal_name` en org 15). Ningún
   `link_created`.

5. Revisar los logs de Invoice Ninja: solo `GET /api/v1/clients`.

   ```bash
   sudo grep '/api/v1/clients' /var/log/nginx/access.log | tail -n 120
   ```

   El runner hace 16 `GET` (4 por cada caso con CUIT, 1 por nombre, 1 por
   número, 1 por correo, 0 en C4). Cualquier `POST`/`PUT`/`PATCH`/`DELETE`
   sobre `/api/v1/clients` detiene la prueba y se reporta de inmediato. El
   `POST /api/v1/tokens` del navegador es ajeno al runner (acta 6B:209-212).

6. Controles separados (fuera de C1…C8):

   ```bash
   php -r 'require "bootstrap.php"; $r=(new OrigenSalud\Commercial\InvoiceNinjaGateway())->search(["tax_id"=>"30-12345678-1"]); echo $r["status"],"/",$r["reason"]," n=",count($r["candidates"]),PHP_EOL; foreach($r["candidates"] as $c){echo substr(hash("sha256",$c["client_id"]),0,12),PHP_EOL;}'
   sudo -u postgres psql -d origen_codes_portal_clientes -c "SELECT organization_id, status, matched_by, admin_actor_user_id FROM os_customer.invoice_ninja_client_link WHERE organization_id = 7;"
   ```

7. Repetir `php tests/run.php`. La suite funcional **no se reejecuta** sobre
   `origen_codes_portal_clientes`: su limpieza borra organizaciones `VAL-%`
   (`tests/functional_postgres.php:85-113`), que incluyen las orgs 7 y 12 de la
   Etapa 6B. Requiere una base aislada autorizada; queda como V7 parcial.

8. Paridad mock/HTTP y verificación de variables (sin red, sin secretos):

   ```bash
   php docs/portal-clientes/fixtures/anexo6b2_paridad_mock.php
   php -r 'require "bootstrap.php"; require "portal/Config.php"; $c=OrigenSalud\Portal\Config::invoiceNinja(); echo "client_matching=",($c["client_matching"]?"true":"false")," allow_live=",($c["allow_live_calls"]?"true":"false")," allow_test=",($c["allow_test_calls"]?"true":"false")," token_present=",($c["token"]!==""?"yes":"no"),PHP_EOL;'
   ```

   Guardar ambas salidas en `/root/anexo6b2_*.log`.

## 7. Matriz de decisión

| Resultado | Decisión |
|---|---|
| C1…C8 con paridad mock/HTTP, sin escrituras en Invoice Ninja y sin `link_created` | Cerrar el riesgo de matching con evidencia; **mantener** `INVOICE_NINJA_CLIENT_MATCHING=false` hasta una decisión separada. Los eventos/auditoría/revisiones del servicio son esperados |
| Divergencia en `status`, `reason` o candidatos | No habilitar matching; documentar, corregir código con commit separado y repetir el anexo |
| Respuesta con varios candidatos para un mismo fiscal | `needs_review` obligatorio; nunca auto-link |
| Campos de moneda/periodicidad/impuestos ausentes | Conservar texto neutral; no agregar valores por defecto |
| Aparece `POST`/`PUT`/`PATCH`/`DELETE` en logs de Invoice Ninja | Detener, reportar e invalidar la prueba |
| A6 no autorizada y se intentó vincular | No confirmar el vínculo; registrarlo como intento no autorizado |

## 8. Evidencia a registrar

```text
E1  fecha/hora y actor:
E2  modo=http / allow_test / httpEnabled / token_present (sin valor):
E3  mapeo A…D -> id real (fixture ejecutado por el responsable el 2026-11-30
    en origen_codes_portal_clientes: BEGIN / 2 DO / INSERT 0 4 / COMMIT):
    A -> 13   B -> 14   C -> 15   D -> 16
E3b casos ejecutados:      8/8, sobre 4 organizaciones (2026-11-30,
    modo=http, token_present=yes, db=origen_codes_portal_clientes;
    salida /root/anexo6b2_casos_*.log). Hash = sha256(client_id)[0:12]:
    C1 org13 exact/exact_match/1/tax_id      b3d87b71e9bd  review=-
    C2 org13 exact/exact_match/1/legal_name  b3d87b71e9bd  review=-
    C3 org13 exact/exact_match/1/number      b3d87b71e9bd  review=-
    C4 org16 error/invalid_cuit/0/-          -             review=-
    C5 org14 none/no_match/0/-               -             review=-
    C6 org14 needs_review/email_only_match/1/contact       6a47a9965c50 review=4
    C7 org15 needs_review/multiple_candidates/2/legal_name f9981c299a4f,922b45984de4 review=5
    C8 org16 exact/exact_match/1/tax_id      aa42aa6205a5  review=-
E4  eventos/auditoría después (antes: 0 filas en las 3 consultas):
    link_event org13 search/success=3; org14 search/success=2 +
    review_requested/success=1; org15 search/success=1 +
    review_requested/success=1; org16 search/success=1.
    Total: 7 search/success + 2 review_requested/success.
    audit_log: org13=3, org14=2, org15=1, org16=1 de
    commercial.client_search/success (total 7).
    duplicate_review: org14 pending=1 (review_id=4), org15 pending=1
    (review_id=5).
    Sin link_created/linked_from_review/unlinked en orgs 13…16. La consulta
    separada mostró link_created en org 7 y org 12: son los vínculos
    preexistentes de la Etapa 6B, no nuevos.
E5  claves presentes / ausentes: no se repitió el inventario en esta ejecución;
    se reutiliza el verificado en el acta 6B §3.2 (id, number, id_number,
    vat_number, name, display_name, contacts[].email; ausentes
    tax_id_normalized y legal_name). No se transcriben valores reales.
E6  métodos HTTP: 16 GET /api/v1/clients entre 09:49:27 y 09:49:34 del
    2026-11-30, con User-Agent vacío (curl), parámetros id_number, vat_number,
    name, number y email. 0 escrituras del runner en esa ventana. El log
    /var/log/nginx/gestion.uriarte.ar.access.log también registra POST y PUT
    /api/v1/clients entre 09:04 y 09:18 con User-Agent Mozilla: son las altas
    manuales de clientes hechas por el responsable, anteriores al sondeo y
    ajenas al runner (mismo criterio que acta 6B:209-212).
    Control 6.º cliente: exact/exact_match n=1, hash 546de1fa9f6f.
    Org 7: link active, matched_by=manual, admin_actor_user_id=2 (sin cambio).
E7  php tests/run.php: OK: 4220 comprobaciones (VPS y local).
    Suite funcional (49 comprobaciones): no reejecutada en este anexo.
E8  ruta del log sin secretos: /root/anexo6b2_casos_20261130_094927.log
E9  paridad mock/HTTP: 8/8 (misma salida en local y VPS), sin red ni escrituras.
    Log: /root/anexo6b2_cierre_*.log.
E10 variables INVOICE_NINJA_* (familia del catálogo, distinta de
    PORTAL_CUSTOMER_IN_*): client_matching=false, allow_live=true,
    allow_test=false, token_present=yes. Estado preexistente declarado en la
    Etapa 13; no fue modificado por el asistente. El sondeo 6B usó solo la
    familia PORTAL_CUSTOMER_IN_* con allow_test=true.
```

## 9. Verificación y cierre

| # | Comprobación | Estado |
|---|---|---|
| V1 | A1…A10 marcadas y fixture de las 4 organizaciones ejecutado en prueba | Ejecutado: A1…A10 firmadas con `X` por el responsable el 2026-11-30; fixture con `INSERT 0 4` |
| V2 | C1…C8 ejecutados o marcados como “no ejecutados” sin excepción | Ejecutado: 8/8 (E3b) |
| V3 | Paridad mock/HTTP documentada caso por caso | Ejecutado: 8/8 en local y VPS (E9) |
| V4 | Solo `GET /api/v1/clients` en logs de Invoice Ninja | Ejecutado en la ventana del runner: 16 GET, 0 escrituras. El log incluye POST/PUT manuales previos del navegador (E6) |
| V5 | `INVOICE_NINJA_*` y `INVOICE_NINJA_CLIENT_MATCHING` sin cambios | Ejecutado (E10): `client_matching=false`; `allow_live=true` y `token_present=yes` son estado preexistente de la Etapa 13, no cambios de este anexo |
| V6 | Sin vínculos nuevos (salvo A6) y producción intacta | Ejecutado: 0 `link_created` en orgs 13…16; org 7/12 preexistentes; producción intacta |
| V7 | Suites en verde y evidencia sin secretos | Parcial: `php tests/run.php` OK (4220); suite funcional no reejecutada porque su limpieza afecta orgs `VAL-%`; logs sin secretos |
| V8 | Riesgos `informe-final.md:178-179` actualizados con el resultado | Ejecutado: ver §6 del informe final |

**Estado:** ejecución técnica completa y conforme en C1…C8, con evidencia
E3b…E10. V1, V2, V3, V4, V5, V6 y V8 están ejecutados. Queda **únicamente V7
como reserva operativa**: la suite estática está en verde (4220 comprobaciones),
pero la suite funcional no se reejecutó porque su limpieza afecta a las orgs
`VAL-%` de la Etapa 6B. El anexo queda **cerrado en prueba con esa reserva**;
para darlo por cerrado sin reservas hace falta autorizar y ejecutar la suite
funcional en una base aislada. La firma de A1…A10 corresponde al responsable.
