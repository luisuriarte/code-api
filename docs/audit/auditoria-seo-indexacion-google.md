# Auditoría SEO e indexación en Google Search Console

**Sitio auditado:** `https://med.origen.ar/`
**Fecha de la auditoría:** 11 de diciembre de 2026
**Alcance:** portal público (`web/`, `portal/`), rutas legacy Docs/UVR, sitemap, robots, configuración Nginx del repositorio y respuestas HTTP observadas en producción.
**Estado:** diagnóstico y propuesta. **No se modificó código, base de datos, configuración Nginx ni contenido de producción.**

---

## 1. Resumen ejecutivo

El sitio tiene una base sólida: tres idiomas con URL propia (`/es-AR/`, `/en/`, `/pt-BR/`), `canonical` y `hreflang` recíprocos en las páginas del portal, `robots.txt` abierto, sitemap declarado, `noindex` en áreas privadas y datos estructurados en DENTAR, OFTAR y en el detalle de Browse.

Los problemas relevantes no están en el contenido sino en **la coexistencia de dos modelos de URL** y en **la divergencia entre `.htaccess` y la configuración Nginx**:

1. **Docs y UVR** usan `/{ruta}?lang={locale}` como canónica, pero el menú y el pie enlazan `/{locale}/docs` y `/{locale}/uvr`, que responden **302** hacia la forma con `?lang=`. Cada clic de navegación pasa por una redirección.
2. **`/search` responde 404 en producción**, aunque `search.php` existe, `.htaccess` lo reescribe y el propio archivo se sirve en `/search.php`. La configuración Nginx del repositorio solo reescribe `sitemap.xml`; Docs y UVR funcionan por un fallback del `Router`, pero `/search` quedó fuera de ese fallback.
3. **Los 404 que no resuelven locale (por ejemplo `/foo` y `/search`) canonizan a la home** (`https://med.origen.ar/`), lo que envía una señal incorrecta y enmascara enlaces rotos.
4. **El buscador y los filtros de Browse son indexables y se autocalifican como canónicos** (`?q=`, `?domain=`, `?catalog=`, filtros, `?page=`, `?limit=`), lo que abre una superficie de URLs de bajo valor y alto consumo de rastreo.
5. **Variantes de caja y barra final devuelven 200** (`/es-AR`, `/es-ar/`, `/ES-AR/`; en prueba local, también la barra final en fichas) con canonical correcto, pero sin redirección: son duplicados que dependen exclusivamente de la canonicalización.
6. **Los `.php` de las páginas públicas son accesibles directamente** (`/docs.php`, `/uvr.php`, `/search.php`, `/sitemap.php`), generando duplicados y un sitemap alternativo.

Ninguno de estos hallazgos exige borrar páginas ni aplicar `noindex` de forma indiscriminada. La corrección es de ruteo, canonicalización y consolidación.

---

## 2. Método y evidencia

Se combinaron tres fuentes:

- **Lectura del código:** `web/.htaccess`, `web/index.php`, `web/sitemap.php`, `web/robots.txt`, `web/docs.php`, `web/uvr.php`, `web/search.php`, `portal/Router.php`, `portal/View.php`, `portal/Config.php`, `portal/i18n/I18n.php`, `portal/Views/layouts/{main,admin}.php`, `portal/Views/partials/{nav-links,footer}.php`, `portal/Controllers/BrowseController.php`, `portal/Controllers/{Home,Dentar,Oftar,About,Contact,ServiceRequest,CommercialOperations}Controller.php`, `portal-clientes/Views/layouts/customer.php` y `web_server/nginx/med.origen.ar.conf`.
- **Sondeo HTTP en producción** el 11/12/2026 con `curl`: estado, `Location`, `Content-Type`, `canonical`, `meta robots`, `hreflang`, `html lang`.
- **Sondeo local** con el servidor embebido de PHP para aislar comportamiento del router sin depender de Nginx.

No se usó el export de Search Console porque no está versionado en el repositorio. La sección 6 explica cómo leer los avisos sin confundir exclusiones esperadas con errores.

---

## 3. Arquitectura de rutas e idiomas

### 3.1 Modelo actual

| Grupo | Patrón canónico | Implementación |
|---|---|---|
| Portal | `/{locale}/{sección}` (`/es-AR/browse`) | `portal/Router.php`, layout `main.php` |
| Docs | `/docs?lang={locale}` | `web/docs.php`, redirección desde `/{locale}/docs` |
| UVR | `/uvr?lang={locale}` | `web/uvr.php`, redirección desde `/{locale}/uvr` |
| Buscador | `/search` | `web/search.php` (`noindex,follow`) |
| Sitemap | `/sitemap.xml` | rewrite a `sitemap.php` |
| Privadas | `/admin/*`, `/operaciones/*`, `/portal-clientes/*` | layouts con `noindex` o guardia de sesión |

### 3.2 Idiomas

`I18n::SUPPORTED = ['es-AR', 'en', 'pt-BR']` y `DEFAULT_LOCALE = 'es-AR'` (`portal/i18n/I18n.php:25-26`). Las páginas del portal emiten:

- `html lang` con el locale.
- `canonical` con el prefijo de idioma.
- `hreflang` recíproco para los tres idiomas y `x-default` a `es-AR`.

Docs y UVR emiten el mismo esquema, pero con `?lang=` en lugar de prefijo. **La reciprocidad se cumple en ambos modelos; el problema es que conviven y los enlaces internos usan el modelo que redirige.**

### 3.3 Coexistencia de `.htaccess` y Nginx

`web/.htaccess:13-15` reescribe `/docs`, `/uvr` y `/search` a sus `.php`. La configuración Nginx (`web_server/nginx/med.origen.ar.conf:44-51`) **solo** reescribe `/sitemap.xml`; el resto entra por `try_files ... /index.php`. Por eso:

- `/docs` y `/uvr` funcionan: `Router::dispatch()` tiene un fallback explícito (`portal/Router.php:38-46`).
- `/search` **no** funciona: no está en ese fallback.

Esta es la causa raíz del 404 de `/search` y de la exposición directa de los `.php`.

---

## 4. Matriz de URLs y clasificación

Clasificación usada:

- **A — indexable:** URL canónica que debe indexarse.
- **B — pública alternativa a consolidar:** responde 200 o 302, pero no debe competir como canónica; debe redirigir o quedar subordinada por canonical/`noindex`.
- **C — privada o funcional:** no debe indexarse; `noindex`, login o exclusión técnica.

### 4.1 Portal

| URL | Estado observado | Canonical observado | Clase | Acción propuesta |
|---|---|---|---|---|
| `/` | 302 → `/es-AR/` | — | B | Decidir política: 302 con negociación de idioma o 301 a `es-AR`. Hoy ignora `Accept-Language`. |
| `/es-AR/`, `/en/`, `/pt-BR/` | 200 | sí mismo | A | Mantener. |
| `/es-AR` | 200 | `/es-AR/` | B | 301 a `/es-AR/`. |
| `/es-ar/`, `/ES-AR/` | 200 | `/es-AR/` | B | 301 a la forma canónica. |
| `/es-AR/dentar`, `/oftar`, `/browse`, `/about`, `/contact`, `/terminos`, `/privacidad`, `/solicitud` | 200 | sí mismo | A | Mantener. |
| `/{locale}/nope` | 404 | sí mismo | C | Correcto; revisar solo la plantilla 404 (ver 5.3). |
| `/foo` | 404 | `https://med.origen.ar/` | C | Corregir: un 404 no debe canonizar a la home. |

### 4.2 Docs y UVR

| URL | Estado observado | Canonical observado | Clase | Acción propuesta |
|---|---|---|---|---|
| `/docs` | 200 | `/docs?lang=es-AR` | A/B | Mantener como canónica o migrar a `/{locale}/docs`. |
| `/docs?lang=es-AR`, `?lang=en`, `?lang=pt-BR` | 200 | sí mismo | A | Mantener. |
| `/docs?lang=es` | 200 | `/docs?lang=es-AR` | B | 301 a `?lang=es-AR` o rechazar el alias. |
| `/docs?lang=fr` | 200 | `/docs?lang=es-AR` | B | 301/404; no servir español en una URL con locale inválido. |
| `/es-AR/docs`, `/en/docs`, `/pt-BR/docs` | 302 → `/docs?lang=…` | — | B | Enlaces internos deben apuntar directo a la canónica, o migrar la ruta y usar 301. |
| `/docs.php` | 200 | `/docs?lang=es-AR` | B | 301 a `/docs`. |
| `/uvr`, `/uvr?lang=…` | 200 | `?lang=…` | A | Igual que Docs. |
| `/{locale}/uvr` | 302 → `/uvr?lang=…` | — | B | Igual que Docs. |
| `/uvr.php` | 200 | `/uvr?lang=es-AR` | B | 301 a `/uvr`. |

### 4.3 Browse

| URL | Estado observado | Canonical observado | Clase | Acción propuesta |
|---|---|---|---|---|
| `/es-AR/browse` | 200 | sí mismo | A | Mantener como hub indexable. |
| `/es-AR/browse?q=infarto` | 200, resultados renderizados en servidor | sí mismo (incluye `q`) | B | `noindex,follow` + canonical al hub, salvo páginas de aterrizaje curadas. |
| `/es-AR/browse?domain=…&catalog=…` | 200 | sí mismo | B | Igual que `?q=`. |
| `/es-AR/browse?page=2` | 200 | sí mismo (incluye `page`) | B | Canonical al hub o `noindex,follow`; no generar hreflang por página. |
| `/es-AR/browse?limit=50` | 200 | sí mismo (incluye `limit`) | B | Quitar `limit` de la canonical. |
| `/es-AR/browse?foo=bar` | 200 | `/es-AR/browse` | A/B | Correcto: parámetros desconocidos se ignoran. |
| `/es-AR/browse?focus=snomed%3A123` | 200 | `/es-AR/browse/snomed%3A123` | A | Correcto: consolida en URL estable. |
| `/es-AR/browse/snomed%3A123` | 200 | sí mismo | A | Candidata a indexación; hoy no está en el sitemap. |
| `/es-AR/browse/snomed%3A123?tab=relations` | 200 | sin `tab` | A | Correcto. |
| `/es-AR/browse/snomed%3A123/` | 200 | sin barra final | B | 301 a la forma sin barra. |
| `/es-AR/browse/123` | 200 | `/es-AR/browse` | B | **Soft 404**: devolver 404 o 301 al hub. |

### 4.4 Funcionales y privadas

| URL | Estado observado | Señal | Clase | Acción propuesta |
|---|---|---|---|---|
| `/search` | **404** | `noindex` no llega a emitirse | C | Restaurar ruta en Nginx o retirarla con 301/410. |
| `/search.php` | 200 | `noindex,follow` | C | 301 a `/search` una vez restaurada, o bloquear el `.php`. |
| `/sitemap.xml` | 200 XML | — | A (técnica) | Mantener y declarar en `robots.txt`. |
| `/sitemap.php` | 200 XML | sin canonical | B | 301 a `/sitemap.xml`. |
| `/robots.txt` | 200 | permite todo + sitemap | A (técnica) | Mantener. |
| `/admin/login` | 200 | `noindex, nofollow` | C | Correcto. |
| `/admin` | 302 → login | — | C | Correcto. |
| `/operaciones/*` | 302 → login | layout `main` sin `noindex` | C | Correcto por la guardia; agregar `noindex` como defensa en profundidad. |
| `/portal-clientes/es-AR/` | 302 → login | `noindex, nofollow` en layout | C | Correcto. |
| `/api` | 404 | — | C | Correcto: la API vive en `api.origen.ar`. |
| `/googlee71fffe7ac922803.html` | 200 | — | A (técnica) | Conservar: verificación de Google. |

---

## 5. Hallazgos priorizados

### 5.1 SEO-01 (P0) — `/` redirige siempre a español e ignora el idioma del navegador

**Evidencia:** `portal/Router.php:64-67` fuerza `Location: /es-AR/` antes de resolver idioma. `I18n::resolve()` sí contempla `Accept-Language` (`portal/i18n/I18n.php:172-213`), pero el router no lo consulta para `/`.

**Impacto:** un usuario angloparlante o lusoparlante que entra por la raíz aterriza en español. Para SEO no impide la indexación de `/en/` ni `/pt-BR/`, pero contradice la política de no redirigir indiscriminadamente a español y desperdicia la señal de idioma del navegador.

**Propuesta:**

- Resolver el locale con `I18n::resolve()` (o `fromAcceptLanguage`) y redirigir a `/{locale}/`.
- Mantener **302** (no 301): la respuesta depende de la cabecera y no es una URL permanente única.
- Conservar `Vary: Accept-Language, Cookie`, ya presente en `web/index.php:14`.
- Si se decide una única entrada, documentarlo y usar 301; pero entonces debe cambiarse el requisito de no redirección indiscriminada.

**Prueba:** `curl -H "Accept-Language: en-US" -I https://med.origen.ar/` debe devolver `/en/`; `pt-BR` debe devolver `/pt-BR/`; sin cabecera, `/es-AR/`.

---

### 5.2 SEO-02 (P0) — `/search` está roto en producción

**Evidencia:**

- `web/.htaccess:15` reescribe `^search/?$` a `search.php`.
- `web_server/nginx/med.origen.ar.conf:44-51` solo reescribe `/sitemap.xml`; todo lo demás va a `index.php`.
- `portal/Router.php:38-46` tiene fallback solo para `/docs` y `/uvr`.
- Producción: `/search` → **404** con canonical a la home; `/search.php` → **200** con `noindex,follow`.

**Impacto:** la página de búsqueda pública no existe en la URL anunciada. Si Search Console conserva impresiones o enlaces externos a `/search`, se convierten en 404. Además, el 404 canonicaliza a la home, lo que oculta el problema.

**Propuesta (elegir una):**

1. **Restaurar la ruta (recomendado):** agregar en Nginx `location = /search { rewrite ^ /search.php last; }` o incluir `/search` en el fallback del `Router`. Mantener `noindex,follow` y excluirla del sitemap (ya está excluida).
2. **Retirar la página:** 301 de `/search` a `/es-AR/browse` (o a la home) y 410 de `/search.php`. No dejar un 404 indefinido.

En cualquiera de las dos, agregar 301 de `/search.php` a `/search` para eliminar el duplicado.

**Prueba:** `/search` debe devolver 200 con `noindex,follow` y canonical propio; `/search.php` debe devolver 301.

---

### 5.3 SEO-03 (P0) — los 404 canonizan a la home

**Evidencia:** `Router::notFound()` usa `currentPath = '/'` por defecto (`portal/Router.php:848-862`). El layout `main.php:49` arma `canonical` como `baseUrl . currentPath`. Producción: `/foo` y `/search` devuelven 404 con `<link rel="canonical" href="https://med.origen.ar/">`.

**Impacto:** un 404 con canonical a la home puede ser tratado como una versión duplicada de la home. Es una señal contradictoria: el código HTTP dice “no existe” y el canonical dice “esto es la home”. También impide detectar enlaces rotos en auditorías.

**Propuesta:**

- En la plantilla `errors/404.php` (o en el layout cuando el estado sea 404), **omitir el canonical** o usar la URL solicitada como canonical propio.
- Agregar `<meta name="robots" content="noindex">` en la respuesta 404 (refuerzo, no sustituto del 404).
- No reutilizar `main.php` sin condicionar canonical/hreflang/OG para 404.
- Opcional: `X-Robots-Tag: noindex` a nivel de respuesta 404.

**Prueba:** `/foo` debe devolver 404, `noindex`, sin canonical a `/`; `/{locale}/nope` debe conservar su propio canonical o ninguno.

---

### 5.4 SEO-04 (P0) — Docs/UVR: canónica con `?lang=` vs enlaces internos con prefijo

**Evidencia:**

- `web/docs.php:40`: `canonical = /docs?lang={locale}`.
- `web/uvr.php:34`: `canonical = /uvr?lang={locale}`.
- `portal/Views/partials/nav-links.php:28-29` y `footer.php:9-10`: enlazan `/{locale}/docs` y `/uvr?lang={locale}` (el menú usa prefijo para Docs y query para UVR: inconsistente entre sí).
- `portal/Router.php:100-104`: `/{locale}/docs` → 302 a `/docs?lang={locale}`.
- `web/sitemap.php:28-39`: publica `?lang=` para Docs/UVR.
- Producción: `/es-AR/docs` → 302 → `/docs?lang=es-AR`.

**Impacto:** cada clic del menú pasa por una redirección; Google descubre Docs por enlaces que redirigen, no por enlaces directos. El sitemap y los enlaces internos no coinciden con el patrón del resto del portal. A largo plazo, convivir con dos modelos multiplica las variantes y complica hreflang.

**Propuesta:**

- **Objetivo recomendado:** migrar Docs y UVR a `/{locale}/docs` y `/{locale}/uvr`, con canonical propio, hreflang por prefijo y 301 desde `/docs?lang=*` y `/uvr?lang=*`. Es el mismo modelo que el resto del portal y elimina la excepción.
- **Interino de bajo riesgo:** cambiar menú y pie para que enlacen directamente `/docs?lang={locale}` y `/uvr?lang={locale}`, y convertir en 301 los 302 de `/{locale}/docs` y `/{locale}/uvr`. Así se elimina el salto sin migrar la página.
- No mezclar ambos modelos en el mismo menú (hoy Docs usa prefijo y UVR usa query).

**Prueba:** cada enlace del menú debe resolver en **un solo salto** a una URL 200 cuyo canonical sea el mismo; el sitemap debe listar exactamente esa URL.

---

### 5.5 SEO-05 (P1) — buscador y filtros de Browse indexables y autocanónicos

**Evidencia:** `portal/Controllers/BrowseController.php:97-102` incluye `q`, `domain`, `catalog`, filtros, `page` y `limit` en la canonical. Producción: `/es-AR/browse?q=infarto` responde 200, renderiza resultados en servidor (≈136 KB) y se canonicaliza a sí mismo. `?page=2` y `?limit=50` también se autocanonizan.

**Impacto:** Google puede rastrear e indexar combinaciones de búsqueda y filtros. Son páginas de bajo valor, potencialmente infinitas y con contenido duplicado entre combinaciones. Compiten con el hub `/browse` y consumen presupuesto de rastreo.

**Propuesta:**

- Para `q`, `domain`, `catalog`, filtros, `page` y `limit`: `noindex,follow` + canonical a `/{locale}/browse` (o a una landing curada cuando exista).
- Mantener indexable solo `/{locale}/browse` y, si se decide, un conjunto pequeño de landings editoriales (por ejemplo, por dominio) con contenido propio.
- No emitir `hreflang` para variantes filtradas: hoy `main.php:50-53` genera alternates a partir de `currentPath`, que en Browse incluye la query.
- Mantener el comportamiento actual de `?focus=` (consolida en `/{locale}/browse/{clave}`) porque es una URL estable y semántica.
- Si se quiere conservar paginación indexable, canonicalizar cada página a sí misma pero sin `limit` y con `noindex` en páginas > 1; la opción más simple y segura es `noindex,follow` para todas las variantes con query.

**Prueba:** `?q=`, `?page=2`, `?limit=50` deben devolver `noindex,follow` y canonical al hub; el hub debe seguir 200 indexable.

---

### 5.6 SEO-06 (P1) — `limit` contamina la canonical

**Evidencia:** `BrowseController.php:97` incluye `limit` en `contentKeys`; `?limit=50` produce canonical `?limit=50`.

**Impacto:** `limit` es una preferencia de presentación, no contenido. Genera una familia de canónicas duplicadas.

**Propuesta:** quitar `limit` de `contentKeys`. Si se aplica SEO-05, el problema desaparece porque todas las variantes quedan subordinadas al hub.

**Prueba:** `?limit=50` debe canonizar a `/es-AR/browse` (o al hub con los filtros de contenido, sin `limit`).

---

### 5.7 SEO-07 (P1) — detalle inválido de Browse devuelve 200 (soft 404)

**Evidencia:** `portal/Router.php:136-147` deriva `browse/{id}` a `BrowseController::detail()`. Si la clave no valida (`BrowseService::normalizeResultKey()` en `portal/Services/BrowseService.php:322-331`), `focus` queda vacío y se renderiza el listado con 200. Producción: `/es-AR/browse/123` → 200, canonical `/es-AR/browse`.

**Impacto:** cualquier URL `/browse/{cualquier-cosa}` responde 200. Google puede descubrir un espacio infinito de soft 404; la canonical al hub mitiga pero no corrige el estado.

**Propuesta:** si la clave no valida o el detalle no existe, devolver **404** (o 301 al hub si se prefiere preservar el flujo de usuario). No renderizar el listado con 200 en una ruta de detalle.

**Prueba:** `/es-AR/browse/123` → 404; `/es-AR/browse/snomed%3A123` → 200.

---

### 5.8 SEO-08 (P1) — duplicados por caja y barra final sin redirección

**Evidencia:** `I18n::canonical()` compara en minúsculas (`portal/i18n/I18n.php:120-122`), por lo que `/es-ar/` y `/ES-AR/` resuelven a `es-AR` y devuelven **200** con canonical a `/es-AR/`. El router no normaliza barra final: `/es-AR` devuelve 200 en producción; en la prueba local, `/es-AR/browse/snomed%3A123/` también devuelve 200 con canonical sin barra.

**Impacto:** son duplicados que dependen solo de la canonical. Si Google ignora o tarda en consolidar, compiten entre sí. Además, cada variante es una URL rastreable más.

**Propuesta:**

- Redirigir con **301** las variantes de caja a la forma canónica.
- Definir una política de barra final: el portal ya usa sin barra para secciones y con barra para la home (`/es-AR/`). Redirigir `/es-AR` a `/es-AR/` y `/{locale}/{sección}/` a `/{locale}/{sección}`.
- No cambiar las URLs canónicas actuales; solo normalizar las variantes.

**Prueba:** matriz de 8 variantes debe devolver 301 a la canónica, y la canónica 200.

---

### 5.9 SEO-09 (P1) — alias de idioma en Docs/UVR devuelven 200

**Evidencia:** `/docs?lang=es` devuelve 200 con `html lang=es-AR` y canonical `?lang=es-AR`; `/docs?lang=fr` devuelve 200 con español y canonical `?lang=es-AR`. `messages.es.yaml` existe pero no se carga: `I18n::translator()` solo recorre `SUPPORTED` (`portal/i18n/I18n.php:230`).

**Impacto:** URLs con locale inválido sirven contenido en otro idioma con 200. Son duplicados y pueden confundir a usuarios que comparten el enlace.

**Propuesta:**

- 301 de `?lang=es` a `?lang=es-AR`.
- Para locales no soportados: 301 al locale por defecto o 404; no servir 200.
- Eliminar o renombrar `portal/translations/messages.es.yaml` (872 claves ausentes respecto de `es-AR`, no se usa). Si se quiere soportar `es` como alias, mapearlo explícitamente y documentarlo.

**Prueba:** `?lang=es` → 301; `?lang=fr` → 301/404; `?lang=en` y `?lang=pt-BR` → 200.

---

### 5.10 SEO-10 (P2) — sitemap: cobertura, `lastmod` y `.php` alternativo

**Evidencia:** `web/sitemap.php` publica 33 URLs (11 rutas × 3 idiomas, con `/solicitud` habilitada), sin `lastmod`. Incluye `?lang=` para Docs/UVR y no incluye detalles de Browse. `/sitemap.php` responde 200 con el mismo XML.

**Impacto:** la falta de `lastmod` reduce la señal de frescura. La cobertura es correcta para el estado actual, pero no refleja el contenido de mayor valor (fichas de conceptos). `/sitemap.php` es un duplicado técnico.

**Propuesta:**

- Agregar `lastmod` cuando exista una fecha confiable por página (no inventarla).
- 301 de `/sitemap.php` a `/sitemap.xml`.
- Si se aprueba indexar fichas de Browse, evaluar un sitemap segmentado (portal + fichas) con límites y canonical estable; no incluirlas mientras SEO-05/07 no estén resueltos.
- Validar el XML contra el esquema y enviarlo en Search Console.

**Prueba:** `/sitemap.xml` válido, 33 URLs, todas 200 y con canonical coincidente; `/sitemap.php` → 301.

---

### 5.11 SEO-11 (P2) — `Content-Language` ausente en el portal y traducción muerta

**Evidencia:** `web/docs.php:22`, `web/uvr.php:23` y `web/search.php:24` envían `Content-Language`. Las páginas del portal (`web/index.php`) no. `messages.es.yaml` no se carga (`I18n.php:230`), pero existe y tiene 872 claves menos que `es-AR`.

**Impacto:** bajo. `html lang` y `hreflang` ya comunican idioma. El riesgo real es editar `messages.es.yaml` creyendo que se publica.

**Propuesta:**

- Agregar `Content-Language: {locale}` en `web/index.php` después de resolver el locale.
- Eliminar `messages.es.yaml` o documentarlo como archivo histórico; no usarlo como fuente de traducción.
- Mantener `es-AR` como única variante de español público.

**Prueba:** `curl -I /en/` debe devolver `Content-Language: en`; el archivo eliminado no debe romper `I18n::translator()`.

---

### 5.12 SEO-12 (P2) — datos estructurados incompletos en home y páginas institucionales

**Evidencia:** DENTAR y OFTAR emiten `WebPage` + `Organization` (`portal/Controllers/DentarController.php:25-38`, `OftarController.php:25-38`); Browse emite `DefinedTerm`/`DefinedTermSet` (`BrowseController.php:274-300`). Home, About, Contact y legales no emiten `Organization` ni `WebSite`.

**Impacto:** se pierde la posibilidad de asociar la marca y el sitio en los resultados enriquecidos. No es un error de indexación.

**Propuesta:**

- En Home: `Organization` (nombre, URL, logo, sameAs si existe) y `WebSite` (nombre, URL, `inLanguage`).
- En fichas de Browse: `BreadcrumbList` además de `DefinedTerm`.
- No agregar `SearchAction` hasta que `/search` funcione (SEO-02).
- Validar con Rich Results Test y el validador de Schema.org.

**Prueba:** JSON-LD válido, sin errores de propiedades obligatorias.

---

### 5.13 SEO-13 (P2) — exposición directa de `.php` y rutas alternativas

**Evidencia:** producción responde 200 en `/docs.php`, `/uvr.php`, `/search.php` y `/sitemap.php`. La regla Nginx `location ~ \.php$` (`web_server/nginx/med.origen.ar.conf:54-59`) los ejecuta directamente.

**Impacto:** duplicados técnicos y superficie innecesaria. En el caso de `/sitemap.php`, dos sitemaps válidos.

**Propuesta:**

- 301 de `/{page}.php` a la ruta pública correspondiente (`/docs.php` → `/docs`, etc.).
- O bloquear el acceso directo a los `.php` de páginas públicas y enrutar solo por el front controller, salvo `index.php` y `portal-clientes/index.php`.
- Mantener accesibles los `.php` internos que realmente se sirven por rewrite (`sitemap.php` puede quedar solo como destino interno).

**Prueba:** los `.php` públicos deben devolver 301; las rutas amigables deben seguir 200.

---

### 5.14 SEO-14 (P2) — `/operaciones/*` usa el layout público

**Evidencia:** `CommercialOperationsController` renderiza con el layout por defecto `main` (`portal/View.php:15`), que no emite `noindex`. La protección real es `AdminGuard::requireSecure()`: sin sesión, `/operaciones/commercial` responde 302 a `/admin/login` (que sí es `noindex`). Con sesión, la página es interna.

**Impacto:** bajo mientras la guardia redirija. Es una debilidad de defensa en profundidad: si una vista interna se renderiza sin sesión por un cambio futuro, quedaría indexable.

**Propuesta:** renderizar `/operaciones/*` con el layout `admin` (o agregar `noindex, nofollow` explícito). No modificar la guardia ni la lógica de permisos.

**Prueba:** sin sesión, 302 a login; con sesión, `meta robots` con `noindex, nofollow`.

---

## 6. Lectura de los avisos de Search Console

**No se debe asumir que los tres avisos son errores.** Search Console agrupa estados muy distintos: algunos son exclusiones deliberadas y otros son problemas reales. Sin el export, la siguiente tabla permite clasificarlos por su etiqueta y por la URL de muestra.

| Etiqueta habitual en GSC | ¿Es error? | URLs esperadas en este sitio | Acción |
|---|---|---|---|
| **Página con redirección** | No, si la redirección es intencional | `/` → `/es-AR/`; `/{locale}/docs` → `/docs?lang=`; `/{locale}/uvr` → `/uvr?lang=`; `/admin` → login; `/portal-clientes/…` → login | Reducir saltos y usar 301 donde la redirección sea permanente (Docs/UVR, `.php`). No “arreglar” los 302 de autenticación. |
| **Excluida por etiqueta `noindex`** | No, es deliberado | `/search` (cuando funcione), `/search.php`, `/admin/*`, `/portal-clientes/*`; tras SEO-05, variantes de Browse con query | Confirmar una por una que la exclusión es intencional. **No quitar `noindex` para “limpiar” el aviso.** |
| **Rastreada, actualmente sin indexar** | Mixto | Puede incluir variantes de caja (`/es-ar/`), `/es-AR` sin barra, `?page=`, `?limit=`, `/browse/123`, `.php` | Aplicar SEO-05/07/08/13. Si la URL ya canoniza a una página indexable, el aviso es esperado; si es un 200 autocanónico y de bajo valor, es un problema real. |
| **Duplicada: Google eligió otra canónica** | No, si la canónica elegida es la correcta | `?lang=` alias, variantes de caja, `/es-AR` vs `/es-AR/`, `?focus=` vs `/browse/{clave}` | Verificar que la canónica elegida sea la deseada. Si no, corregir la señal (301 o canonical). |
| **Soft 404** | Sí | `/es-AR/browse/123`, `/foo` (canonical a home), rutas de detalle inválidas | SEO-03 y SEO-07. |
| **No encontrada (404)** | Sí, si la URL era válida | `/search` en producción, `/cart`, enlaces externos antiguos | SEO-02 y revisión de enlaces internos. Un 404 es correcto para URLs que ya no existen; el problema es que `/search` sí debería existir. |
| **Página alternativa con etiqueta canónica** | No, si la canónica es correcta | `?lang=` alias, `?tab=`, `?foo=` | Mantener; revisar solo si la canónica elegida no es la deseada. |

**Regla de lectura:** un aviso de “no indexada” es una exclusión esperada si la URL redirige, tiene `noindex` o canoniza a una página válida. Es un problema real si la URL devuelve 200, se autocanoniza y tiene contenido de bajo valor o duplicado. Los **soft 404** y los **404 de URLs que deberían existir** son problemas aunque no se autocanonizen.

**Pasos para confirmar en GSC:**

1. Abrir “Páginas” y exportar la lista con la etiqueta exacta y una muestra de 10 URLs por grupo.
2. Para cada muestra, ejecutar la matriz de la sección 4 y registrar estado, canonical y `robots`.
3. Marcar cada grupo como “esperado” o “a corregir” antes de tocar código.
4. No usar “Solicitar indexación” masivamente: primero corregir las señales.

---

## 7. Plan de corrección propuesto

Sin ejecutar en esta fase. Ordenado por riesgo/beneficio.

### Fase 0 — Confirmación (sin cambios)

- Exportar los tres avisos de GSC con etiqueta y muestra de URLs.
- Confirmar que Nginx de producción es el del repositorio (`web_server/nginx/med.origen.ar.conf`).
- Congelar una línea base: `php tests/run.php` (referencia actual: `OK: 4464 comprobaciones`).

### Fase 1 — P0, correcciones de bajo riesgo

1. **404:** quitar canonical a la home y agregar `noindex` en la plantilla 404 (SEO-03).
2. **`/search`:** restaurar la ruta en Nginx o en el fallback del `Router`; 301 de `/search.php` (SEO-02).
3. **`.php` públicos:** 301 de `/docs.php`, `/uvr.php`, `/sitemap.php` a sus rutas amigables (SEO-13).
4. **Docs/UVR:** unificar enlaces internos en un solo modelo y convertir en 301 los 302 de `/{locale}/docs` y `/{locale}/uvr` si se mantiene `?lang=` (SEO-04).
5. **`/`:** resolver idioma por `Accept-Language` manteniendo 302 (SEO-01).

### Fase 2 — P1, consolidación

6. **Browse:** `noindex,follow` + canonical al hub para `q`, filtros, `page` y `limit`; quitar `limit` de la canonical (SEO-05/06).
7. **Detalle inválido:** 404 o 301 (SEO-07).
8. **Normalización:** 301 de caja y barra final (SEO-08).
9. **Alias de idioma:** 301 de `?lang=es` y rechazo de locales inválidos (SEO-09).

### Fase 3 — P2, mejora continua

10. Migrar Docs/UVR a `/{locale}/…` con 301 desde `?lang=` (SEO-04, objetivo).
11. `lastmod` y sitemap segmentado si se aprueba indexar fichas (SEO-10).
12. `Content-Language`, limpieza de `messages.es.yaml` (SEO-11).
13. `Organization`/`WebSite`/`BreadcrumbList` (SEO-12).
14. `noindex` de defensa en profundidad para `/operaciones/*` (SEO-14, ver 5.14 y 4.4).

### Fase 4 — Reindexación controlada

- Enviar el sitemap corregido; inspeccionar 6–8 URLs representativas.
- Monitorear durante 4 semanas: “Páginas” por estado, clics/impresiones de `/browse`, 404 en logs, solicitudes de Googlebot a `?q=`, `?page=`, `.php`.
- Revertir solo con evidencia: no cambiar `noindex` ni borrar páginas por un aviso aislado.

---

## 8. Pruebas necesarias antes de publicar

### 8.1 Pruebas automatizadas existentes

- `php tests/run.php` debe seguir en verde (línea base: 4464 comprobaciones).
- Agregar, cuando se implemente, aserciones para:
  - 404 sin canonical a la home.
  - `/search` 200 con `noindex,follow`.
  - `?limit=50` sin `limit` en canonical.
  - `/browse/123` 404.
  - 301 de `/es-AR` y `/es-ar/` a `/es-AR/`.

### 8.2 Matriz HTTP mínima

| Prueba | Esperado |
|---|---|
| `GET /` con `Accept-Language: en-US` | 302 a `/en/` |
| `GET /es-AR` | 301 a `/es-AR/` |
| `GET /es-ar/` y `/ES-AR/` | 301 a `/es-AR/` |
| `GET /es-AR/docs` | 301 directo a la canónica de Docs (un solo salto) |
| `GET /docs?lang=es` | 301 a `?lang=es-AR` |
| `GET /docs?lang=fr` | 301 o 404, nunca 200 en español |
| `GET /search` | 200, `noindex,follow`, canonical propio |
| `GET /search.php` | 301 a `/search` |
| `GET /sitemap.php` | 301 a `/sitemap.xml` |
| `GET /foo` | 404, sin canonical a `/` |
| `GET /es-AR/browse/123` | 404 o 301 al hub |
| `GET /es-AR/browse/snomed%3A123` | 200, canonical propio |
| `GET /es-AR/browse?q=infarto` | 200, `noindex,follow`, canonical al hub |
| `GET /es-AR/browse?limit=50` | canonical sin `limit` |
| `GET /es-AR/browse?page=2` | `noindex,follow` o canonical al hub |
| `GET /es-AR/browse/snomed%3A123/` | 301 sin barra final |

### 8.3 Pruebas de hreflang

Para cada URL canónica:

- Los tres `hreflang` deben devolver 200.
- Cada alternate debe enlazar de vuelta a los otros dos y a sí mismo.
- `x-default` debe apuntar a `es-AR`.
- No debe haber `hreflang` en URLs con `?q=`, `?page=` o `?limit=`.
- `html lang` debe coincidir con el `hreflang` de la URL.

### 8.4 Pruebas de datos estructurados

- Rich Results Test en home, DENTAR, OFTAR y una ficha de Browse.
- Sin errores de propiedades obligatorias; `DefinedTerm` con `inDefinedTermSet` y `url` correctos.
- `BreadcrumbList` coherente con la ruta.

### 8.5 Pruebas de producción y logs

- Tasa de 404 antes/después (Nginx access log), separando Googlebot.
- Solicitudes de Googlebot a `?q=`, `?page=`, `?limit=`, `.php` y variantes de caja.
- Estado de “Páginas” en GSC a 7, 14 y 28 días.
- Verificar que no se hayan perdido impresiones en `/browse` por un `noindex` demasiado amplio.

---

## 9. Riesgos y criterios de rollback

| Cambio | Riesgo | Mitigación / rollback |
|---|---|---|
| `noindex` en variantes de Browse | Perder impresiones de landings no previstas | Aplicar solo a URLs con query; revisar GSC a 7 días; rollback quitando el `noindex` en el controlador. |
| Migrar Docs/UVR a `/{locale}/…` | Enlaces externos y sitemap desactualizados | 301 permanentes desde `?lang=`; mantener ambos durante 90 días; monitorear 404. |
| 301 de caja/barra | Cadenas de redirección si se combinan mal | Probar la matriz completa; una sola redirección por URL. |
| `/` con negociación de idioma | Caché/CDN sirviendo idioma equivocado | Mantener `Vary: Accept-Language`; validar en Nginx/CDN antes de publicar. |
| 301 de `.php` | Romper integraciones que llaman al `.php` | Buscar referencias en logs antes; excluir endpoints internos. |

---

## 10. Anexo: evidencia observada (11/12/2026)

| URL | Estado | Canonical | Robots |
|---|---|---|---|
| `https://med.origen.ar/` | 302 → `/es-AR/` | — | — |
| `https://med.origen.ar/es-AR/` | 200 | `https://med.origen.ar/es-AR/` | — |
| `https://med.origen.ar/es-ar/` | 200 | `https://med.origen.ar/es-AR/` | — |
| `https://med.origen.ar/ES-AR/` | 200 | `https://med.origen.ar/es-AR/` | — |
| `https://med.origen.ar/docs` | 200 | `https://med.origen.ar/docs?lang=es-AR` | — |
| `https://med.origen.ar/docs?lang=es` | 200 | `https://med.origen.ar/docs?lang=es-AR` | — |
| `https://med.origen.ar/docs?lang=fr` | 200 | `https://med.origen.ar/docs?lang=es-AR` | — |
| `https://med.origen.ar/es-AR/docs` | 302 → `/docs?lang=es-AR` | — | — |
| `https://med.origen.ar/docs.php` | 200 | `https://med.origen.ar/docs?lang=es-AR` | — |
| `https://med.origen.ar/search` | 404 | `https://med.origen.ar/` | — |
| `https://med.origen.ar/search.php` | 200 | `https://med.origen.ar/search.php` | `noindex,follow` |
| `https://med.origen.ar/sitemap.php` | 200 | — | — |
| `https://med.origen.ar/es-AR/browse?q=infarto` | 200 | `…/browse?q=infarto` | — |
| `https://med.origen.ar/es-AR/browse?limit=50` | 200 | `…/browse?limit=50` | — |
| `https://med.origen.ar/es-AR/browse?page=2` | 200 | `…/browse?page=2` | — |
| `https://med.origen.ar/es-AR/browse?focus=snomed%3A123` | 200 | `…/browse/snomed%3A123` | — |
| `https://med.origen.ar/es-AR/browse/123` | 200 | `…/browse` | — |
| `https://med.origen.ar/foo` | 404 | `https://med.origen.ar/` | — |
| `https://med.origen.ar/admin/login` | 200 | — | `noindex, nofollow` |
| `https://med.origen.ar/portal-clientes/es-AR/` | 302 → login | — | `noindex, nofollow` |

---

## 11. Conclusión

La indexación del portal no está “rota” de forma general: las páginas principales tienen canonical y hreflang correctos y las áreas privadas están excluidas. El trabajo pendiente es de **consistencia**:

- una sola forma canónica por página (Docs/UVR y `.php` son la excepción actual);
- un solo modelo de idioma en los enlaces internos;
- 404 correctos y sin canonical a la home;
- buscador y filtros fuera del índice;
- normalización de variantes por redirección, no solo por canonical.

Priorizar P0 (404, `/search`, Docs/UVR, `/`) resuelve la mayor parte del ruido observado sin tocar contenido ni eliminar páginas. Las fases posteriores consolidan y mejoran, pero no son bloqueantes para la indexación actual.

---

**Responsable de la revisión:** pendiente de asignación.
**Fecha de implementación:** pendiente de autorización.
**Cambios realizados en esta fase:** ninguno.
