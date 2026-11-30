# Acta de autorización — Etapa 6B: prueba HTTP de solo lectura y vinculación comercial

> **Estado: AUTORIZADA y CERRADA EN PRUEBA el 2026-11-29.**
> Se realizaron llamadas `GET /api/v1/clients` con token de prueba y se creó una
> vinculación explícita en la base de prueba. **No se escribió en Invoice Ninja
> ni se usaron credenciales productivas.**
> **Fecha:** 2026-11-29.
> **Autorizado por:** responsable del proyecto (confirmación en sesión).
> **Relación:** continúa la Etapa 6 (`acta-autorizacion-etapa-6.md`) y la
> validación `docs/audit/validacion-integral-fases-1-2-invoice-ninja.md`.
> No debe confundirse con la Etapa 7 existente (`acta-autorizacion-etapa-7.md`),
> que corresponde a servicios y habilitaciones.

## 1. Autorización requerida

Texto propuesto para firma del responsable:

> Autorizo la **Etapa 6B — prueba HTTP de solo lectura y vinculación comercial**
> únicamente sobre la base de prueba aislada `origen_codes_portal_clientes` del
> VPS, con un token **de prueba** de Invoice Ninja. No autorizo el token real,
> llamadas de escritura, creación de clientes/contactos/presupuestos/facturas/
> pagos, cambios en producción, catálogos, API pública, `/admin`, Nginx,
> PHP-FPM, FreeScout ni sitio público.
>
> La vinculación entre organizaciones e identificadores de Invoice Ninja debe
> ser **explícita y revisada por un administrador**. Queda prohibida la
> vinculación automática y el uso del correo como único criterio de identidad.
>
> No se autoriza commit, push ni deploy adicional sin acta separada.

## 2. Estado previo verificado

| Elemento | Resultado real |
|---|---|
| Migraciones V12.001/V12.002 en `origen_codes_portal_clientes` | `up` y `verify` correctos, `status_length = 32`, 0 hallazgos |
| Rollback | Ensayado en entorno aislado PostgreSQL 16.4; `verify_rollback` sin hallazgos y reinstalación correcta |
| Suite funcional en VPS | 46 comprobaciones, 0 fallos (PostgreSQL 18.6) |
| Backup 1 | `15455ac4224fd96b3cc5cb3ce5f2ce595ab41cbfd68519b34275a85d0016692b` |
| Backup 2 | `555703fadf6287563af7f0075172968de35945fa84ee44a7a188ab9eef28becb` |
| Llamadas HTTP a Invoice Ninja | **Ninguna hasta la fecha** |
| Producción | Intacta |

## 3. Alcance habilitado una vez firmada

1. Configurar en el `.env` del VPS solo estas variables:
   `PORTAL_CUSTOMER_IN_MODE=http`,
   `PORTAL_CUSTOMER_IN_ALLOW_TEST_CALLS=true`,
   `PORTAL_CUSTOMER_IN_TOKEN=<token de prueba>`,
   `PORTAL_CUSTOMER_IN_BASE_URL=https://gestion.uriarte.ar`,
   `PORTAL_CUSTOMER_IN_API_PREFIX=/api/v1`,
   `PORTAL_CUSTOMER_IN_TIMEOUT=8`,
   `PORTAL_CUSTOMER_IN_RETRIES=1`.
2. Verificar que el gateway queda en modo HTTP sin imprimir el token:
   `mode=http` y `httpEnabled=true`.
3. Ejecutar búsquedas de solo lectura por CUIT/CUIL, razón social y correo.
4. Registrar candidatos, estados (`exact`, `probable`, `needs_review`) y motivos.
5. Crear vínculos **solo** tras revisión humana desde `/admin`, con
   `admin_actor_user_id`, `matched_by` y `match_confidence` explícitos.
6. Verificar eventos en `invoice_ninja_link_event`, `audit_log` y
   `invoice_ninja_duplicate_review`.

### 3.1 Dos familias de variables: no mezclarlas

| Familia | Código | Uso | Estado documentado |
|---|---|---|---|
| `INVOICE_NINJA_*` | `portal/Config.php`, `InvoiceNinjaCatalogService` | Catálogo del sitio web | `.env.example` lo documenta; Etapa 13 declara `ALLOW_LIVE_CALLS=true` con token real |
| `PORTAL_CUSTOMER_IN_*` | `portal-clientes/Config.php`, gateway comercial | Etapa 6B | El responsable agregó el bloque a su copia de `.env.example`; cambio local sin commitear, no realizado por esta etapa |

**No reutilizar `INVOICE_NINJA_API_TOKEN`.** Si ese valor es el token real del catálogo,
usarlo aquí violaría esta acta. La Etapa 6B exige un **token de prueba distinto** en
`PORTAL_CUSTOMER_IN_TOKEN`. No modificar ninguna variable `INVOICE_NINJA_*`, en
particular `INVOICE_NINJA_ALLOW_LIVE_CALLS`.

### 3.2 Campos reales verificados en la instalación

Sondeo de solo lectura `GET /api/v1/clients` con token de prueba
(`/root/etapa6b_campos_*.log`):

| Parámetro | Resultado con valor de prueba | Interpretación |
|---|---|---|
| `tax_id` | 1 fila; 0 con valor falso en sondeo anterior | Filtra; alias eficaz del fiscal |
| `vat_number` | 1 fila | Filtra; el CUIT está aquí en este tenant |
| `id_number` | 0 filas con el CUIT | El CUIT **no** está en `id_number` |
| `number` | 1 fila | Filtra por número interno |
| `name`, `legal_name`, `email` | 1 fila cada uno | Filtran |
| `filter` | 0 con CUIT; 1 con número, nombre y correo | Búsqueda amplia, no fiscal |

La respuesta contiene `id`, `number`, `id_number`, `vat_number`, `name`,
`display_name` y `contacts[].email`. **No contiene** `tax_id_normalized` ni
`legal_name`, que `InvoiceNinjaGateway::collect()` leía antes: los candidatos
salían con `client_id` válido pero metadatos vacíos.

Corrección **implementada en local y autorizada por el responsable** (sin
commit ni deploy):

- `InvoiceNinjaGateway::search()` consulta `id_number` y `vat_number` para el
  fiscal (en los dos formatos, con y sin guiones), `name` para razón social y
  `number` como criterio explícito. Sigue usando solo `get('/clients')`.
- `collect()` lee `vat_number`/`id_number`, `name`/`display_name` y `number`,
  y guarda `number_candidate` además de los metadatos existentes.
- `MockInvoiceNinjaTransport` habla los campos reales de la API y acepta
  aliases históricos; `CommercialLinkService::searchClients()` propaga
  `number` y rechaza valores mayores a 64 caracteres.
- Se eliminó `curl_close()` en `HttpInvoiceNinjaTransport` (aviso `Deprecated`
  de PHP 8.5). No cambia el método HTTP ni los headers.
- `tests/run.php` y `tests/functional_postgres.php` cubren los campos nuevos.

La documentación oficial de Invoice Ninja
(https://invoiceninja.github.io/docs/user-guide/clients, actualizada 2026-04-20)
confirma tres identificadores de cliente: `id` (autogenerado, usado por la API),
`number` (autogenerado, configurable en *Settings > Generated Numbers*) e
`id_number` (campo estándar para el número del cliente en otro sistema). También
define `vat_number` como campo de IVA y `custom_value1..4` como campos
personalizados; en plantillas se referencian como `$client.custom1..4` y
`$contact.custom1..4`. Los correos de contactos se consideran auténticos para el
portal, pero eso no los convierte en identidad de la organización: se mantiene la
regla de revisión humana cuando el correo es el único criterio.

Decisión propuesta (sin escribir en Invoice Ninja): usar `id` como clave opaca
del vínculo; aceptar `id_number` y `vat_number` como identificadores fiscales,
priorizando `id_number` cuando exista; usar `name` para razón social y `number`
como criterio explícito opcional; `email` solo con revisión; `filter` solo como
búsqueda amplia, nunca como prueba de identidad. Poblar `id_number` con el CUIT
sería una escritura en Invoice Ninja y requiere acta separada.

## 4. Alcance prohibido

- Token real o credenciales productivas; reutilizar `INVOICE_NINJA_API_TOKEN`.
- Modificar `INVOICE_NINJA_*`, especialmente `INVOICE_NINJA_ALLOW_LIVE_CALLS`.
- Métodos HTTP distintos de `GET /clients`.
- Creación o modificación de clientes, contactos, facturas, pagos o servicios en
  Invoice Ninja.
- Vinculación automática; coincidencia solo por correo sin revisión.
- Cambios en producción, catálogos, API pública, `/admin`, Nginx, PHP-FPM,
  FreeScout o sitio público.
- Commit, push o deploy sin acta separada.

## 5. Procedimiento de ejecución

1. Confirmar backup verificado de la base de prueba antes de configurar el token.
2. Escribir las variables en `.env` con permisos restringidos; **no pegar el
   token en actas, logs, comandos ni repositorio**.
3. Comprobar modo efectivo sin red:

   ```bash
   cd /var/www/html/origen.ar/code-api
   php -r 'require "bootstrap.php"; $g = new OrigenSalud\Commercial\InvoiceNinjaGateway(); echo $g->mode(), PHP_EOL; var_export(OrigenSalud\CustomerPortal\Config::invoiceNinjaHttpEnabled()); echo PHP_EOL;'
   ```

4. Repetir cada búsqueda con `MockInvoiceNinjaTransport` y con el transporte
   HTTP; comparar `status`, `reason` y `candidates`.
5. Revisar los logs de Invoice Ninja: solo debe aparecer `GET /api/v1/clients`.
   Cualquier `POST`, `PUT`, `PATCH` o `DELETE` detiene la prueba.
6. Revisar en PostgreSQL:

   ```bash
   sudo -u postgres psql -d origen_codes_portal_clientes -c \
     "SELECT operation, status, result, count(*) FROM os_customer.invoice_ninja_link_event GROUP BY 1,2,3 ORDER BY 1;"
   ```

7. Solo después de la revisión humana, vincular manualmente desde `/admin`.
8. Almacenar las salidas sin datos personales reales en
   `docs/validation/logs/` y completar la sección 6.

## 6. Resultado de la ejecución

**EJECUTADA Y VERIFICADA EN PRUEBA.** No se marcó como aprobada ninguna
comprobación no ejecutada.

| Comprobación | Resultado real |
|---|---|
| Modo HTTP activo con token de prueba | Ejecutado: `mode=http`, `allow_test=true`, `token_present=yes`, `httpEnabled=true` |
| Conectividad `GET /api/v1/clients` | Ejecutado: `ok=true`, `status=200`, `filas=0` con CUIT ficticio |
| Búsqueda por CUIT/CUIL | Ejecutada en VPS con cliente de prueba: `exact / exact_match`, 1 candidato, `matched_by=tax_id` |
| Búsqueda por razón social | Ejecutada en VPS: `exact / exact_match`, 1 candidato, `matched_by=legal_name` |
| Búsqueda por número de cliente | Ejecutada en VPS: `exact / exact_match`, 1 candidato, `matched_by=number` |
| Búsqueda por correo → `needs_review` | Ejecutada en VPS: `needs_review / email_only_match`, 1 candidato, `matched_by=contact`, `review_id=3`. No auto-link |
| Unicidad del candidato | Las cuatro búsquedas devolvieron el mismo `client_id` hasheado (`546de1fa9f6f`) |
| Solo `GET /clients` en logs de Invoice Ninja | Verificado: los únicos `/api/v1/clients` son `GET` con `vat_number`, `id_number`, `name`, `number` y `email`. El tráfico `curl/` restante es un escáner a otras rutas, sin escrituras |
| Vínculos creados manualmente con actor admin | Ejecutado: organización 12 (`VAL-NLK`), `link_id=3`, `matched_by=tax_id`, `confidence=manual`, `admin_actor_user_id=2`, hash de cliente `546de1fa9f6f` |
| Eventos y auditoría registrados | Org 7: `search/success=4` + `review_requested/success=1` (antes 2, después 7). Org 12: `search/success=5`, `review_requested/success=1`, `link_created/success=1`; auditoría `commercial.client_search/success=5` y `commercial.link_created/success=1` |
| Corrección de mapeo de campos | Parche aplicado en VPS; los cuatro criterios devolvieron metadatos correctos |
| Suite estática tras el cambio | Local y VPS: `OK: 4220 comprobaciones`. La primera ejecución en VPS marcó 4 fallas de traducciones; sin cambios en esos archivos, la re-ejecución pasó limpia |
| Suite funcional tras el cambio | Ejecutada en local y VPS: `49 comprobaciones, 0 fallos` |
| Producción intacta | Confirmado: no se usaron credenciales productivas, token real ni la base `origen_codes`; todas las operaciones fueron sobre `origen_codes_portal_clientes` y `gestion.uriarte.ar` en modo prueba |

Logs del sondeo: `/root/etapa6b_probe_<fecha>_<hora>.log`,
`/root/etapa6b_campos_<fecha>_<hora>.log` y
`/root/etapa6b_admin_<fecha>_<hora>.log`.

La organización 7 (`VAL-CUIT`) ya tenía un vínculo `active` creado por la suite
funcional con otro cliente (hash `3caea010e054`, `matched_by=manual`). El intento
de vinculación sobre ella devolvió correctamente `organization_already_linked`;
no se desvinculó nada. Por autorización del responsable se usó la organización
12 (`VAL-NLK`), que no tenía vínculo activo.

**Hallazgo de configuración resuelto:** `COMMERCIAL_ADMIN_DB_DSN` /
`PORTAL_CUSTOMER_DB_DSN` del `.env` del VPS apuntaban a
`origen_codes_portal_clientes_test`, mientras el acta autoriza
`origen_codes_portal_clientes`. Durante el sondeo se inyectó una conexión
explícita a la base autorizada sin modificar `.env`. El responsable informó
después que corrigió el DSN comercial en el VPS; no fue verificado por el
asistente, por instrucción expresa del responsable.

El aviso `Deprecated: curl_close()` apareció en la ejecución original del VPS.
Fue eliminado en el código y el parche quedó aplicado tanto en local como en el
VPS. No afectó el resultado (`status=200`).

La salida del log de Nginx incluye `POST /api/v1/tokens` desde el navegador,
correspondiente a la creación manual del token de prueba por el responsable
(User-Agent Mozilla); no fue generado por el script de sondeo, cuyo tráfico es
solo `GET /api/v1/clients` con User-Agent `curl/`.

El parche de código se aplicó en el VPS y las verificaciones se re-ejecutaron
allí. Los commits los realizó el responsable (`3228621`, `4523455`); el asistente
no hizo commit, push ni deploy.

## 7. Condición de cierre

La Etapa 6B **se cerró en entorno de prueba** al verificarse: backup previo,
modo HTTP activo con token de prueba, búsquedas de solo lectura sin escrituras,
vínculo explícito auditado, ningún token real usado y producción intacta.
Cualquier escritura no autorizada en Invoice Ninja invalidaría la prueba y
exigiría reporte inmediato; no ocurrió. No implica despliegue en producción.

**Continuación preparada (no autorizada ni ejecutada):** el anexo
`anexo-6b-validacion-matching-campos.md` propone ampliar el muestreo con
4 organizaciones ficticias y confirmar los campos reales de la versión
instalada, siempre con `GET` y token de prueba. No modifica esta acta ni
habilita el matching público.
