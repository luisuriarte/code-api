# Implementación SEO — Fases 1 y 2

**Rama:** `fix/seo-indexation-phase-1-2`
**Fecha:** 11/12/2026
**Estado:** implementado y verificado en local. **Sin commit, sin push, sin merge y sin despliegue.**
**Referencia:** `docs/audit/auditoria-seo-indexacion-google.md`

Este documento registra la implementación de las fases 1 y 2 del plan SEO. No
modifica contenido editorial, datos clínicos, autenticación, permisos, API
pública, Invoice Ninja, FreeScout ni la configuración Nginx activa.

---

## 1. Alcance, límites y estado de despliegue

- Se trabajó solo sobre la rama `fix/seo-indexation-phase-1-2`, creada desde `main`.
- No se ejecutó ningún despliegue, reinicio de servicio, migración SQL ni cambio
  en PostgreSQL/catálogos.
- `web_server/nginx/med.origen.ar.conf` **no se modificó**. La propuesta vive en
  `web_server/nginx/seo-phase-1-2.conf` y no está incluida en el bloque activo.
- La fuente de verdad de rutas sigue siendo Nginx. `web/.htaccess` solo aplica a
  Apache y se actualizó para no servir duplicados 200 en entornos Apache.
- Los cambios son compatibles con la producción actual: el front controller
  resuelve `/search`, los 301 y los 404 sin requerir el snippet Nginx.

---

## 2. Archivos modificados y SHA-256

Original = copia previa en `C:\Users\luis\AppData\Local\Temp\opencode\seo-backup`
(o blob de `HEAD` para los dos archivos no incluidos en ese respaldo).
Modificado = archivo actual de la rama.

| Archivo | SHA-256 original | SHA-256 modificado |
|---|---|---|
| `portal/Router.php` | `7cd09e187b501644e8a9e55c3d86ece76e00e94d16b349881d6b7a1f0509642a` | `a25584a0ec09a83ff48c165df6b90c01a9aa7fa208fe0b82ced6ab55bd3592b1` |
| `portal/i18n/I18n.php` | `af92f243146faa742b1019fefe65fdb922386c06bb61e1277e3d12b053d04d27` | `cd3c186a9bf37638f548d127f0f716de258831c5ad146a2f53927d9bc5205c65` |
| `portal/Views/layouts/main.php` | `113726443205df5b33d2a49903f2c3a44c582af21a5204f1ef9157876c6f210a` | `b3848c1d72d16dcf049dce86b1dc59786092ee58f6c6e30c6f21e9e5c83b479d` |
| `portal/Controllers/BrowseController.php` | `cd055cb85cb3e2f78a0b96ba4d9684b1b8a3e632d6b47891ed2e4acbdb9b3a83` | `0b3f3ed7bd522cb6333389c3a3551c8f9710fb1299200b8224edd69a014f9723` |
| `portal/Controllers/CommercialOperationsController.php` | `d02d4288f7acf679cce2c9f76eeca9a8980c22ef424a8581235ef3d78a254b72` | `5b8f2db9cde42e343c9463b46d3c127627e216eba454acff88e1ef7d45b87eff` |
| `portal/Views/partials/nav-links.php` | `9bc40e7eafa1df06ea9b9c7a4cc7d473024243b1ece7a80abba815ddda7c8729` | `50ba1af8b63de1b98665fa44332b95f5bfba615a82bdcd56684eab11228eadf5` |
| `portal/Views/partials/footer.php` | `70ecedabc3d96052e83d4b2b262d989ae431259005bf31c71128e748ac9ee6fa` | `8bff9c20423eba0a69328e36c30c0ceca5fe1b12686e9e0bac58115eb0251998` |
| `web/docs.php` | `fe6c0d55826e6340ed03b95725fc92c16f79a537fcf9e952003494fa32933a58` | `6edb842f423def22ed3b66d9a6eebe02ecfab8407a9c71c5be1d7f29c41e06e7` |
| `web/uvr.php` | `366c2854fd096785d9c6d115545eb9e3aec91059e8e0a76da2cfe7a2f8b8824a` | `997439cac852a2ce636820d2f179d31baa5f55819bfdf0fca7b234d05b72c11f` |
| `web/search.php` | `bc40900227eaa0c67665f926630858492943a8551eacb1c5f312ffeeb54d403d` | `235f241636b0d782e728d8ae5da76f436b6ab7adaf57b1545f47ae2772521262` |
| `web/sitemap.php` | `15fe27ef694db1d11e6e0287b3b0282b941814f84b5af61aa5e5e893ad39c23a` | `29ca8039e7cdfbce5599ee8c19fe83c8698b6f0bde9c5ae7650aa0bf9f59a43b` |
| `web/.htaccess` | `934e58900486604f17c000b6b7c0c672ed8d8d3a64ec12d7148fbd63426d7a95` | `682c13cc9fa9c4cda21ab1155737a962d263989b86cdb68f5d2d15b4d08a56ca` |
| `tests/run.php` | `903ff64147d722e69067c91c6318eab07bd056917daf75602e7d8dd4ffc4b15b` | `9f679d181b8c5fe72e779604c3648f338cfd789f45ccf446f2a7df02a2c81002` |

Archivos nuevos:

| Archivo | Estado |
|---|---|
| `web_server/nginx/seo-phase-1-2.conf` | propuesta, no instalada |
| `docs/audit/implementacion-seo-fase-1-2.md` | este informe |

---

## 3. Respaldo y rollback

- Respaldo completo en `C:\Users\luis\AppData\Local\Temp\opencode\seo-backup`
  (18 archivos inspeccionados, incluidos los 11 que finalmente no se tocaron).
- Rollback de código: restaurar los archivos de la tabla desde el respaldo o con
  `git checkout -- <archivo>` (los cambios no están commiteados).
- Rollback de Nginx: no hay nada que revertir; el snippet no se incluyó.
- Rollback de datos: no aplica; no hubo SQL ni cambios de catálogo.

---

## 4. 404 reales y páginas de error

**Antes:** `Router::notFound()` renderizaba el 404 con `currentPath = '/'`, por lo
que el layout emitía `canonical` a la home, `hreflang` y `og:url`. Un 404 podía
además devolver 200 en fichas inválidas de Browse.

**Después:**

- `Router::notFound()` acepta el locale y la ruta solicitada, responde `404` y
  marca `isErrorPage = true` + `pageRobots = noindex`.
- `main.php` omite `canonical`, `hreflang`, `x-default` y `og:url` cuando
  `isErrorPage` es verdadero, y no emite `hreflang` en páginas `noindex`.
- El 404 conserva el layout integrado (header, navegación y footer).
- `Content-Language` se emite también en el 404.
- No hay redirección automática a `/`, ni canonical a la home, ni alta en sitemap.
- Browse inválido/inexistente devuelve 404 real desde el controlador.

**403/500:** no se alteró la lógica. El layout `admin` mantiene
`noindex, nofollow`; el panel comercial ahora declara `noindex, nofollow` de
forma explícita en su `viewData`. Las páginas de error siguen integradas.

---

## 5. `/search`

**Antes:** `/search` no estaba en el fallback del Router y en producción daba
404. `/search.php` era la única URL 200, con `noindex,follow`.

**Después:**

- `/search` se resuelve por el enrutamiento real (fallback del `Router`, que
  requiere `web/search.php` sin depender de un rewrite Nginx).
- `/search.php` responde `301` a `/search` conservando los parámetros
  (`q`, `domains`, `limit`, etc.).
- `/search/` responde `301` a `/search`.
- La página mantiene `noindex,follow`, canonical propio (`/search`), sin
  `hreflang` ni `x-default`, y sin `SearchAction` en datos estructurados.
- No se cambió la lógica de búsqueda ni el contrato de la API.

---

## 6. Docs canónicas

**Antes:** `canonical` y alternates con `?lang=`; `/{locale}/docs` redirigía a
`/docs?lang=`; `/docs.php` devolvía 200; los enlaces internos mezclaban ambos
modelos.

**Después:**

- Canonical autorreferencial `https://med.origen.ar/{locale}/docs`.
- `/{locale}/docs` responde 200 con `Content-Language` y su propio idioma.
- `/docs` y `/docs/` responden `301` a `/{locale}/docs`.
- `/docs?lang=es` → `301 /es-AR/docs`; `?lang=pt` → `/pt-BR/docs`;
  `?lang=fr` → locale por defecto; `?lang=en&x=1` conserva `x=1`.
- `/docs.php` (con o sin `?lang=`) responde `301` a la ruta localizada.
- Alternates recíprocos y `x-default` a `es-AR`.
- Nav, footer y cross-link a UVR usan rutas localizadas, sin `?lang=`.

---

## 7. UVR canónicas

Mismo modelo que Docs:

- Canonical autorreferencial `https://med.origen.ar/{locale}/uvr`.
- `/{locale}/uvr` responde 200 en `es-AR`, `en` y `pt-BR`.
- `/uvr` y `/uvr/` → `301` a la ruta localizada.
- `/uvr?lang=pt-BR` → `301 /pt-BR/uvr`; `?lang=pt` → `/pt-BR/uvr`;
  `?lang=fr` → locale por defecto.
- `/uvr.php` → `301` a la ruta localizada.
- Alternates recíprocos y `x-default` a `es-AR`.

---

## 8. Entrada única `/`

**Antes:** `/` siempre redirigía a `/es-AR/`, ignorando la preferencia del
navegador.

**Después:**

- Nuevo `I18n::resolveEntry()`: cookie explícita → `Accept-Language` → locale
  configurado → `es-AR`.
- `/` responde `302` (el destino depende de cabeceras/cookie) y emite
  `Vary: Accept-Language, Cookie`.
- No se persiste la elección del navegador como cookie: solo se respeta para la
  petición.
- Canonical autorreferencial por idioma en `/{locale}/`; sin canonical cruzada.
- Los alternates siguen siendo rastreables porque `/` es un 302, no un bloqueo.

---

## 9. Normalización de variantes

Se normalizan solo variantes realmente equivalentes:

- Caja del locale: `/ES-AR/` → `301 /es-AR/`; `/EN/` → `/en/`.
- Alias: `/es` → `/es-AR/`; `/pt` → `/pt-BR/`; `en-US` → `en`.
- Barra final de locale: `/es-AR` → `301 /es-AR/`.
- Barra final de sección: `/es-AR/docs/` → `301 /es-AR/docs`.
- `/search/` → `301 /search`.
- La query funcional se conserva; solo se descarta el `lang` legacy al migrar.
- No se normalizan mayúsculas de secciones ni parámetros funcionales.

---

## 10. Browse

- **Hub** (`/{locale}/browse`): indexable, canonical propio.
- **Ficha válida** (`/{locale}/browse/{clave}`): indexable, canonical propio,
  `hreflang` recíproco.
- **Ficha inválida o inexistente:** `404` real con `noindex`, sin canonical a
  otra ficha ni al catálogo, y sin redirección automática. No se evaluó ningún
  301 porque no hay equivalencia clínica comprobada.
- **Búsquedas internas** (`?q=`): `noindex,follow`, canonical propio sin el
  parámetro `limit`.
- **Filtros, facetas y paginación:** `noindex,follow`; el canonical conserva
  solo parámetros de contenido y nunca `limit`.
- **`limit`:** se excluye siempre del canonical (`?limit=50` canoniza a la misma
  ruta sin `limit`).
- **`hreflang`:** se omite en variantes `noindex`; no se publican alternates
  hacia URLs no equivalentes.
- Las fichas clínicas válidas **no** reciben `noindex` global.

---

## 11. Idiomas válidos, alias e inválidos

- Válidos: `es-AR`, `en`, `pt-BR`.
- Alias existentes: `es` → `es-AR`, `pt` → `pt-BR`; `en-*` → `en`.
- `?lang=` legacy en Docs/UVR se convierte en `301` a la ruta localizada.
- Un locale inválido (`fr`, `es-MX`, etc.) no genera una URL indexable: responde
  `404` con `noindex` y sin canonical incorrecta.
- No se tocaron traducciones ni migraciones.

---

## 12. Canonical y hreflang

- Canonical autorreferencial, absoluto y HTTPS, coherente con el idioma de la
  URL.
- Sin canonical cruzada entre idiomas.
- `hreflang` recíproco para `es-AR`, `en`, `pt-BR` y `x-default` a `es-AR`.
- Sin `hreflang` en 404, páginas `noindex`, redirecciones o rutas inexistentes.
- Docs/UVR construyen sus propios alternates sobre la ruta localizada; no usan
  `I18n::alternateLinks()` sobre la ruta legacy.
- No se crearon equivalencias artificiales.

---

## 13. Sitemap y robots.txt

- `sitemap.xml` publica 30 URLs: 3 locales × 10 rutas (33 si
  `Config::serviceRequestLinkEnabled()` habilita `/solicitud`).
- Docs/UVR pasan de `?lang=` a `/{locale}/docs` y `/{locale}/uvr`.
- Se eliminaron las URLs reemplazadas y no indexables.
- `/search` no se incluye (es `noindex`).
- `/sitemap.php` responde `301` a `/sitemap.xml`.
- `robots.txt` no bloquea `/search`, `/docs`, `/uvr` ni `/browse`; no se
  introdujeron bloqueos generales.
- No se agregó `lastmod` en esta fase.

---

## 14. Pruebas ejecutadas

### 14.1 Suite automatizada

```text
php tests/run.php
OK: 4492 comprobaciones.
```

La línea base era `OK: 4464`. Se actualizaron 6 aserciones que fijaban el
esquema `?lang=` en Docs/UVR/sitemap (mismo número de comprobaciones) y se
agregaron 28 aserciones nuevas para: alias/idiomas, `resolveEntry()`, 301 de
Docs/UVR/`.php`/`?lang=` redundante, `/search`, 404 sin canonical, `noindex` de
Browse y del panel comercial, sitemap localizado, navegación y Nginx propuesto.
Total: 4492.

### 14.2 Lint

`php -l` sin errores en todos los archivos PHP modificados.

### 14.3 Matriz HTTP local

Servidor embebido emulando Nginx (`try_files` → front controller, `.php`
servidos directamente, `/sitemap.xml` → `sitemap.php`).

| Prueba | Resultado observado |
|---|---|
| `GET /` con `Accept-Language: en-US` | `302 → /en/` |
| `GET /` con `Accept-Language: pt-BR` | `302 → /pt-BR/` |
| `GET /` sin cabeceras | `302 → /es-AR/` |
| `GET /es-AR`, `/es-ar/`, `/ES-AR/` | `301 → /es-AR/` |
| `GET /EN/` | `301 → /en/` |
| `GET /docs`, `/docs/` | `301 → /es-AR/docs` |
| `GET /docs?lang=en` | `301 → /en/docs` |
| `GET /docs?lang=es` | `301 → /es-AR/docs` |
| `GET /docs?lang=pt` | `301 → /pt-BR/docs` |
| `GET /docs?lang=fr` | `301 → /es-AR/docs` |
| `GET /docs?lang=en&x=1` | `301 → /en/docs?x=1` |
| `GET /uvr?lang=pt-BR` | `301 → /pt-BR/uvr` |
| `GET /es-AR/docs`, `/en/docs`, `/pt-BR/docs` | `200` |
| `GET /es-AR/docs?lang=en` | `301 → /es-AR/docs` |
| `GET /pt-BR/uvr?lang=es` | `301 → /pt-BR/uvr` |
| `GET /es-AR/uvr`, `/en/uvr`, `/pt-BR/uvr` | `200` |
| `GET /search`, `/search?q=infarto` | `200`, `noindex,follow` |
| `GET /search/` | `301 → /search` |
| `GET /search.php?q=infarto` | `301 → /search?q=infarto` |
| `GET /docs.php?lang=en` | `301 → /en/docs` |
| `GET /uvr.php?lang=pt-BR` | `301 → /pt-BR/uvr` |
| `GET /sitemap.php` | `301 → /sitemap.xml` |
| `GET /sitemap.xml` | `200`, 30 URLs, sin `?lang=` |
| `GET /foo` | `404`, `noindex`, sin canonical/hreflang/`og:url` |
| `GET /es-AR/nope` | `404`, `noindex`, sin canonical/hreflang/`og:url` |
| `GET /fr/` | `404`, `noindex`, sin canonical |
| `GET /es-AR/browse` | `200`, indexable, canonical propio |
| `GET /es-AR/browse?limit=50` | `200`, canonical sin `limit` |
| `GET /es-AR/browse?q=infarto&limit=50` | `200`, `noindex,follow`, canonical sin `limit`, sin hreflang |
| `GET /es-AR/browse/badkey` | `404`, `noindex` |

### 14.4 Salida HTML verificada

- `/es-AR/docs`, `/en/docs`, `/pt-BR/uvr`: canonical localizado, tres
  `hreflang` recíprocos y `x-default` a `es-AR`, sin `?lang=`.
- `/{locale}/`: canonical autorreferencial y alternates recíprocos.
- `/search?q=infarto`: `noindex,follow`, canonical `/search`, sin alternates.
- `/foo`, `/es-AR/nope`, `/fr/`: sin canonical, sin alternates, sin `og:url`,
  con `meta robots noindex`.
- `/es-AR/browse?q=infarto&limit=50`: `noindex,follow`, canonical
  `/es-AR/browse?q=infarto`, sin alternates.
- Nav/footer: enlaces a `/{locale}/docs` y `/{locale}/uvr`; cero `?lang=`.

---

## 15. Nginx propuesto y pendientes

La propuesta está en `web_server/nginx/seo-phase-1-2.conf` y **no se instaló**:

- `location = /search` → `rewrite ^ /search.php last;` (mejora de borde; la app
  ya funciona sin esto).
- `location = /sitemap.php` → `301 /sitemap.xml`.
- No se agregan `return` para `/docs.php` ni `/uvr.php`: el 301 lo aplica PHP
  para conservar `?lang=` y los parámetros funcionales.
- Validación prevista antes de instalar:
  `sudo nginx -t && sudo systemctl reload nginx`.

Pendientes fuera de esta fase (sin autorización):

- Exportar los avisos de Search Console y comparar a 7/14/28 días.
- Instalar el snippet Nginx y desplegar la rama.
- Reenviar `sitemap.xml`.
- Evaluar `lastmod` y sitemap segmentado de fichas Browse.
- Completar el cotejo visual/firma CIF-AR y la decisión de capítulos CIF-CY en
  corridas separadas; este cambio SEO no toca esos datos.
