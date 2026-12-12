# Implementación SEO — Fases 1 y 2

**Rama:** `fix/seo-indexation-phase-1-2`
**Fecha:** 11/12/2026 (implementación) · **revisión final:** 12/12/2026
**Estado:** implementado y verificado en local con servidor PHP embebido; el
snippet Nginx fue probado por el usuario en Nginx real y reportó funcionamiento
normal. Commit final: `26079a9`. El despliegue de la rama y el reenvío de
sitemap no se confirman en este informe.
**Referencia:** `docs/audit/auditoria-seo-indexacion-google.md`

> **Estado Git:** el commit `26079a9` contiene la implementación, las
> correcciones de revisión y la corrección final del 500 de `/search` (ver §16).
> Este informe refleja además la prueba del snippet en Nginx real reportada por
> el usuario. No consta push ni merge realizados desde este entorno.

Este documento registra la implementación de las fases 1 y 2 del plan SEO. No
modifica contenido editorial, datos clínicos, autenticación, permisos, API
pública, Invoice Ninja, FreeScout ni la configuración Nginx activa.

---

## 1. Alcance, límites y estado de despliegue

- Se trabajó solo sobre la rama `fix/seo-indexation-phase-1-2`, creada desde `main`.
- El commit final de código es `26079a9`.
- Desde este entorno no se ejecutó ningún despliegue, reinicio de servicio,
  migración SQL ni cambio en PostgreSQL/catálogos.
- `web_server/nginx/med.origen.ar.conf` **no se modificó en el repositorio**. La
  propuesta vive en `web_server/nginx/seo-phase-1-2.conf`. El usuario reportó
  haber probado el snippet en Nginx real con funcionamiento normal; desde este
  entorno no se instaló, recargó ni validó con `nginx -t`.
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
| `portal/Views/layouts/main.php` | `113726443205df5b33d2a49903f2c3a44c582af21a5204f1ef9157876c6f210a` | `8ae9cd472f365bf4948f9ba52f0c3e15adb181d4e014884579738de22fa71336` |
| `portal/Controllers/BrowseController.php` | `cd055cb85cb3e2f78a0b96ba4d9684b1b8a3e632d6b47891ed2e4acbdb9b3a83` | `0b3f3ed7bd522cb6333389c3a3551c8f9710fb1299200b8224edd69a014f9723` |
| `portal/Controllers/CommercialOperationsController.php` | `d02d4288f7acf679cce2c9f76eeca9a8980c22ef424a8581235ef3d78a254b72` | `5b8f2db9cde42e343c9463b46d3c127627e216eba454acff88e1ef7d45b87eff` |
| `portal/Views/partials/nav-links.php` | `9bc40e7eafa1df06ea9b9c7a4cc7d473024243b1ece7a80abba815ddda7c8729` | `50ba1af8b63de1b98665fa44332b95f5bfba615a82bdcd56684eab11228eadf5` |
| `portal/Views/partials/footer.php` | `70ecedabc3d96052e83d4b2b262d989ae431259005bf31c71128e748ac9ee6fa` | `8bff9c20423eba0a69328e36c30c0ceca5fe1b12686e9e0bac58115eb0251998` |
| `web/docs.php` | `fe6c0d55826e6340ed03b95725fc92c16f79a537fcf9e952003494fa32933a58` | `6edb842f423def22ed3b66d9a6eebe02ecfab8407a9c71c5be1d7f29c41e06e7` |
| `web/uvr.php` | `366c2854fd096785d9c6d115545eb9e3aec91059e8e0a76da2cfe7a2f8b8824a` | `997439cac852a2ce636820d2f179d31baa5f55819bfdf0fca7b234d05b72c11f` |
| `web/search.php` | `bc40900227eaa0c67665f926630858492943a8551eacb1c5f312ffeeb54d403d` | `266f917a19461cf2a1673d550abe7b226072bbb09ebc7c5ca8b732c4e165b0e0` |
| `web/sitemap.php` | `15fe27ef694db1d11e6e0287b3b0282b941814f84b5af61aa5e5e893ad39c23a` | `29ca8039e7cdfbce5599ee8c19fe83c8698b6f0bde9c5ae7650aa0bf9f59a43b` |
| `web/.htaccess` | `934e58900486604f17c000b6b7c0c672ed8d8d3a64ec12d7148fbd63426d7a95` | `682c13cc9fa9c4cda21ab1155737a962d263989b86cdb68f5d2d15b4d08a56ca` |
| `tests/run.php` | `903ff64147d722e69067c91c6318eab07bd056917daf75602e7d8dd4ffc4b15b` | `643951091b636d1133c7e222feeb8a9683a9f0912b5af58daed240b84d10ba31` |

Archivos nuevos:

| Archivo | Estado |
|---|---|
| `web_server/nginx/seo-phase-1-2.conf` | propuesta; probada por el usuario en Nginx real (no instalada desde este entorno). SHA-256 final `74acfc92c1a1767b0345d7945702c8b462f411f8130ffe5caa198a5261ebef29` |
| `docs/audit/implementacion-seo-fase-1-2.md` | este informe (hash no autorreferenciado) |

Los hashes «modificado» corresponden al árbol tras la revisión final del
12/12/2026. Si se vuelve a editar un archivo, su hash deja de ser válido.

---

## 3. Respaldo y rollback

- Respaldo completo en `C:\Users\luis\AppData\Local\Temp\opencode\seo-backup`
  (18 archivos inspeccionados, incluidos los 11 que finalmente no se tocaron).
- Rollback de código: `git revert 26079a9` (revierte implementación, correcciones
  y fix final) o restaurar archivos desde el respaldo. Para un rollback parcial,
  revertir el archivo puntual desde `26079a9^`.
- Rollback de Nginx: el usuario reportó haber probado el snippet; si quedó
  incluido, el rollback es quitar el `include` y recargar. Desde este entorno no
  se instaló ni se recargó Nginx.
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

**403/500 (revisión final):** no se alteró autenticación, permisos ni el
manejador de errores.

- `GET /admin` sobre HTTP sin TLS responde **403 real**, `Content-Type:
  text/plain` y cuerpo «El panel de administración requiere HTTPS.» No emite
  canonical, `hreflang`, sitemap ni `og:url`, y no se convierte en 200.
- `GET /admin/login` responde 200 con el layout de administración y
  `meta robots="noindex, nofollow"`; no es indexable y no lleva canonical.
- Un **500 sintético** (excepción no capturada tras el bootstrap) responde
  **500**, sin canonical, sin `hreflang`, sin `og:url` y sin plantilla
  dedicada. No se rediseñó ese manejador en esta fase; se documenta como
  pendiente de producto, sin tocar autenticación.
- El 404 conserva el layout integrado y el 500 no se enmascara como 200.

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
- La página mantiene `noindex,follow`, **sin canonical**, sin `hreflang` ni
  `x-default`, y sin `SearchAction` en datos estructurados. Un canonical a una
  URL `noindex` es contradictorio y se omitió.
- El selector de idioma no enlaza a `/{locale}/search` (esa ruta no existe):
  permanece en `/search` y cambia el idioma con `?lang=`, conservando `q`,
  `domains` y `limit`. Es una ruta funcional `noindex`, no un duplicado
  indexable.
- `GET /search?lang=en` responde 200 con `Content-Language: en`; no redirige ni
  genera canonical.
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
- **Búsquedas internas** (`?q=`): `noindex,follow` y **sin canonical**; el
  `limit` no interviene porque no se emite canonical.
- **Filtros, facetas y paginación:** `noindex,follow` y **sin canonical** ni
  `hreflang`. No se consolida una variante `noindex` hacia el hub ni hacia otra
  variante.
- **`limit`:** en el hub indexable se excluye del canonical (`?limit=50`
  canoniza a la misma ruta sin `limit`). En variantes `noindex` no hay canonical.
- **`hreflang`:** se omite en variantes `noindex`; no se publican alternates
  hacia URLs no equivalentes.
- **Ficha con error transitorio** (repositorio/API no disponible): responde 200
  con `noindex,follow` y sin canonical, para no indexar una ficha vacía.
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
  URL, **solo en páginas indexables**.
- Sin canonical en páginas `noindex` (búsqueda, filtros, facetas, paginación,
  ficha con error transitorio) ni en errores 403/404/500. Un canonical hacia una
  URL `noindex` no consolida nada y se considera un defecto.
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
- Verificación local: las **30/30** URLs del sitemap respondieron `200` y su
  canonical coincidió exactamente con la URL publicada.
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
OK: 4494 comprobaciones.
```

La línea base era `OK: 4464`. Se actualizaron 6 aserciones que fijaban el
esquema `?lang=` en Docs/UVR/sitemap y se agregaron aserciones para:
alias/idiomas, `resolveEntry()`, 301 de Docs/UVR/`.php`/`?lang=` redundante,
`/search`, 404 sin canonical, omisión de canonical en todo `noindex` de Browse
y del panel comercial, sitemap localizado, navegación, Nginx propuesto y —en la
revisión final— el selector de idioma de `/search` sin rutas inexistentes.
Total: **4494**. La comprobación nueva de esta revisión final cubre la
regresión del 500 descrita en §16.

### 14.2 Lint

`php -l` sin errores en `portal/Views/layouts/main.php`, `web/search.php` y
`tests/run.php`, además de los archivos PHP modificados en la implementación.

### 14.3 Matriz HTTP local

Servidor PHP embebido emulando Nginx (`try_files` → front controller, `.php`
servidos directamente, `/sitemap.xml` → `sitemap.php`). **No es Nginx real ni
producción.** La API/DB no está configurada en local (`WEB_API_KEY` ausente), por
lo que las fichas válidas de Browse no pudieron ejercitarse con datos reales.

| Prueba | Resultado observado |
|---|---|
| `GET /` con `Accept-Language: en-US` | `302 → /en/` |
| `GET /` con `Accept-Language: pt-BR` | `302 → /pt-BR/` |
| `GET /` sin cabeceras | `302 → /es-AR/` |
| `GET /` cookie `pt-BR` + `Accept-Language: en` | `302 → /pt-BR/` (cookie manda) |
| Cabecera de `/` | `Vary: Accept-Language, Cookie` |
| `GET /es-AR/`, `/en/`, `/pt-BR/` | `200`, canonical propio, 4 alternates, `Content-Language` correcto |
| `GET /es-AR`, `/ES-AR/`, `/EN/` | `301` a la forma canónica |
| `GET /docs`, `/docs/` | `301 → /es-AR/docs` |
| `GET /docs?lang=en/es/pt/fr` | `301 → /en`, `/es-AR`, `/pt-BR`, `/es-AR` |
| `GET /docs?lang=en&x=1` | `301 → /en/docs?x=1` |
| `GET /uvr?lang=pt-BR` | `301 → /pt-BR/uvr` |
| `GET /es-AR/docs`, `/en/docs`, `/pt-BR/docs` | `200` |
| `GET /es-AR/docs?lang=en` | `301 → /es-AR/docs` |
| `GET /es-AR/uvr`, `/en/uvr`, `/pt-BR/uvr` | `200` |
| `GET /search`, `/search?q=infarto` | `200`, `noindex,follow`, **sin canonical**, sin hreflang |
| `GET /search?lang=en` | `200`, `Content-Language: en`, sin canonical |
| `GET /search?q=infarto&lang=pt-BR` | `200`, `Content-Language: pt-BR`, sin canonical |
| Enlaces del selector en `/search` | `/search?q=...&lang=es-AR|en|pt-BR`; ningún `/{locale}/search` |
| `GET /search/` | `301 → /search` |
| `GET /search.php?q=infarto` | `301 → /search?q=infarto` |
| `GET /docs.php?lang=en` | `301 → /en/docs` |
| `GET /uvr.php?lang=pt-BR` | `301 → /pt-BR/uvr` |
| `GET /sitemap.php` | `301 → /sitemap.xml` |
| `GET /sitemap.xml` | `200`, 30 URLs, sin `?lang=`; 30/30 URL con 200 y canonical exacto |
| `GET /robots.txt` | `200`, `Allow: /`, sin bloqueo de `/search`, `/docs`, `/uvr` |
| `GET /foo`, `/es-AR/nope`, `/fr/` | `404`, `noindex`, sin canonical/hreflang/`og:url` |
| `GET /es-AR/browse` | `200`, indexable, canonical propio |
| `GET /es-AR/browse?limit=50` | `200`, canonical sin `limit` |
| `GET /es-AR/browse?q=infarto&limit=50` | `200`, `noindex,follow`, **sin canonical**, sin hreflang |
| `GET /es-AR/browse?family=x&type=y&page=2` | `200`, `noindex,follow`, sin canonical |
| `GET /es-AR/browse/badkey` | `404`, `noindex` |
| Ficha con formato válido y API ausente (`snomed:12345`) | `200`, `noindex,follow` (error transitorio), sin canonical |
| `GET /admin` sin TLS | `403` real, `text/plain`, sin canonical/hreflang/sitemap |
| `GET /admin/login` | `200`, `noindex, nofollow`, sin canonical |
| `GET /__fail` (500 sintético) | `500` real, sin canonical/hreflang/`og:url` |

### 14.4 Salida HTML verificada

- `/es-AR/docs`, `/en/docs`, `/pt-BR/uvr`: canonical localizado, tres
  `hreflang` recíprocos y `x-default` a `es-AR`, sin `?lang=`.
- `/{locale}/`: canonical autorreferencial y alternates recíprocos.
- `/search?q=infarto`: `noindex,follow`, **sin canonical** y sin alternates.
- `/foo`, `/es-AR/nope`, `/fr/`: sin canonical, sin alternates, sin `og:url`,
  con `meta robots noindex`.
- `/es-AR/browse?q=infarto&limit=50`: `noindex,follow`, **sin canonical**,
  sin alternates.
- `403 /admin` y `500`: sin canonical, sin alternates, sin `og:url`.
- Nav/footer: enlaces a `/{locale}/docs` y `/{locale}/uvr`; cero `?lang=`.

---

## 15. Nginx propuesto, compatibilidad y pendientes

La propuesta está en `web_server/nginx/seo-phase-1-2.conf`, fue probada por el
usuario en Nginx real y **no se instaló desde este entorno**.
`web_server/nginx/med.origen.ar.conf` no se modificó en el repositorio.

Contenido real del snippet corregido:

- `location = /search { rewrite ^ /search.php last; }`.
  La coincidencia exacta gana sobre `location /`. El `rewrite ... last` conserva
  la query string y reevalúa locations; termina en `location ~ \.php$`, que
  sirve `search.php`. No hay bucle.
- **No** se agrega `location = /sitemap.php { return 301 /sitemap.xml; }`.
  La configuración activa ya tiene:
  `location = /sitemap.xml { rewrite ^ /sitemap.php last; }`.
  Agregar el `return 301` de `/sitemap.php` produciría el ciclo
  `/sitemap.xml → /sitemap.php → /sitemap.xml`. El 301 de `/sitemap.php`
  externo ya lo aplica `web/sitemap.php`.
- No se agregan `return` para `/docs.php` ni `/uvr.php`: el 301 lo aplica PHP
  para conservar `?lang=` y los parámetros funcionales.
- No se tocan `/api`, `/portal-clientes/`, estáticos ni archivos ocultos.

### 15.1 Compatibilidad con `med.origen.ar.conf`

| Punto | Análisis |
|---|---|
| `try_files $uri $uri/ /index.php?$query_string` | `/search` sin extensión no existe como archivo: sin el snippet cae al front controller, que requiere `search.php`. Con el snippet, la location exacta lo evita. Ambos caminos funcionan. |
| Front controller | `Router` resuelve `/search`, 301 legacy, normalización y 404 reales. El snippet es una optimización de borde, no un requisito. |
| `/search` | Location exacta + `rewrite last` conserva `q`, `domains`, `limit`. Termina en PHP-FPM sin bucle. |
| `/search.php` directo | Lo sirve `location ~ \.php$`; `search.php` responde 301 a `/search` conservando parámetros. |
| `/sitemap.xml` | La location exacta activa reescribe a `sitemap.php`; `REQUEST_URI` sigue siendo `/sitemap.xml`, por lo que no se dispara el 301 interno. |
| `/sitemap.php` directo | Lo sirve PHP y responde 301 a `/sitemap.xml`. **No** debe añadirse un `return` Nginx para esta ruta (riesgo de bucle). |
| Prioridad de locations | `location ^~ /api` sigue bloqueando; las locations exactas ganan; `location ~ \.php$` (regex) gana sobre el prefijo `/`; estáticos y ocultos no cambian. |
| Rutas localizadas | `/es-AR/...`, `/en/...`, `/pt-BR/...` no se ven afectadas: siguen entrando por `location /` y el front controller. |
| Conservación de GET | Router y scripts usan `http_build_query`/`querySuffix()`; se conservan parámetros funcionales y solo se descarta `lang` legacy al migrar. |

**Límite de la validación:** la revisión estática del par de archivos y las
pruebas con el servidor PHP embebido fueron realizadas desde este entorno. El
usuario reportó haber probado el snippet en Nginx real con funcionamiento
normal; no se adjuntó salida de `nginx -t` ni matriz de URLs, por lo que esa
evidencia queda como reporte del usuario. Desde este entorno **no se ejecutó
`nginx -t`, no se recargó Nginx y no se validó producción**.

Pendientes fuera de esta fase (sin autorización):

- Adjuntar evidencia de `nginx -t` y de las URLs verificadas en Nginx real.
- Desplegar la rama (el snippet ya fue probado por el usuario).
- Reenviar `sitemap.xml` y exportar avisos de Search Console a 7/14/28 días.
- Probar una ficha válida de Browse con API/DB configurada para confirmar
  200 indexable, canonical autorreferencial y `hreflang` (en local la API no
  estaba configurada; solo se verificó el modo de error transitorio).
- Evaluar `lastmod` y sitemap segmentado de fichas Browse.
- Evaluar un manejador/plantilla 500 dedicado (hoy no existe; no se rediseñó).
- Completar el cotejo visual/firma CIF-AR y la decisión de capítulos CIF-CY en
  corridas separadas; este cambio SEO no toca esos datos.

---

## 16. Revisión final del 12/12/2026

### 16.1 Regresión encontrada y corregida

Al eliminar el canonical de `/search` se quitaron también `$baseUrl` y
`$currentPath`. El partial `portal/Views/partials/language-switcher.php` usa
`$currentPath` cuando no recibe `$languageAlternates`, por lo que `/search`
empezó a responder **500**:

```text
I18n::alternateLinks(): Argument #1 ($currentPath) must be of type string, null given
```

Corrección incluida en `26079a9`: `web/search.php` define `$languageAlternates`
explícitamente. Como no existe `/{locale}/search`, cada enlace apunta a
`/search?...&lang={locale}`, conserva la búsqueda y no crea rutas 404. Se agregó
una aserción en `tests/run.php` para impedir que vuelva a usarse
`I18n::alternateLinks()` sobre `/search`.

### 16.2 Resultado de la revisión

- Suite: **4494 comprobaciones OK**.
- Lint: sin errores.
- Matriz HTTP local: `/search` volvió a **200** con `noindex,follow`, sin
  canonical ni hreflang; `/search?lang=en` responde 200 en inglés.
- Sitemap: 30/30 URLs con 200 y canonical exacto.
- 403 y 500 conservan su código real y no emiten canonical/hreflang/sitemap.
- No se detectaron bucles en los 301 probados ni canonical cruzada entre idiomas.

### 16.3 Dictamen

La implementación queda **técnicamente consistente en local**, el snippet fue
probado por el usuario en Nginx real con resultado normal y los cambios de
código están commiteados en `26079a9`. Queda pendiente el despliegue de la rama,
el reenvío de `sitemap.xml` y la verificación en Search Console. Desde este
entorno no se ejecutó push, merge, deploy ni reinicio de servicios.
