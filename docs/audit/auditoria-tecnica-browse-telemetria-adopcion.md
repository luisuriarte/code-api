# Auditoría técnica: módulo Browse y telemetría de adopción profesional

## 1. Resumen ejecutivo

- **Estado real:** `Browse Codes` está implementado como módulo web público en `/{locale}/browse` y ficha `/{locale}/browse/{id}`. La consulta se resuelve en backend PHP (`BrowseController` → `BrowseService` → `CatalogRepository` / `UvrPublicRepository`) contra PostgreSQL por `PortalDatabase` (rol configurado `origen_med`, DSN `PORTAL_DB_DSN`). No se observó consumo de la API pública para Browse.
- **Cobertura funcional actual:** búsqueda por código/descripción, filtros por dominio/catálogo/facetas, paginación, detalle con pestañas (concepto, relaciones, valores, vigencia, traza; criterios clínicos dentro de concepto), comparación e historial en URL/JS, y visualización de UVR publicada cuando la vista pública devuelve filas. Equivalencias/correspondencias se muestran en detalle (relaciones/mapeos) solo para registros aprobados.
- **Brechas clave para adopción profesional:** no hay instrumentación de eventos de Browse (web) verificable en código; no existe métrica de usuario/organización/profesional en Browse; la búsqueda legacy `/search` usa API pero tampoco registra telemetría de adopción. Las métricas de adopción profesional web quedan **PENDIENTE DE DESARROLLO**.
- **Privacidad:** existe riesgo si se instrumenta el término `q` (puede contener datos clínicos/personales). La propuesta debe registrar solo metadatos estructurados mínimos, sin texto libre clínico.
- **No se realizaron cambios de código/SQL/DB/configuración/despliegue.** Esta auditoría es de solo lectura.

## 2. Estado y commit auditado

| Campo | Valor |
|---|---|
| Fecha de auditoría | 2026-12-17 10:19:45 -03:00 |
| Rama | `main` |
| Commit | `68c27160e79051874a4968c6a5b5e926520d1d65` |
| Commit (fecha/mensaje) | `2026-12-17 10:10:02 -0300` — `docs: add adoption metrics strategy documentation for UVR professional adoption` |
| Tracking remoto | `origin/main` (`git status --short --branch` = `## main...origin/main`) |
| Sincronización con `origin/main` | `git fetch --dry-run origin main` no devolvió salida visible (no verificable como “idéntico” más allá de tracking local; no hubo evidencia de divergencia en el dry-run). |
| Cambios locales previos | Ninguno (`git status --short --branch` sin archivos modificados). |

Documentación estratégica vigente confirmada en `docs/strategy/adopcion-profesional-uvr/`: README, plan, auditorías, diseño/especificación consulta unificada, estrategias, métricas, verificaciones UVR/equivalencias/aranceles, análisis regional/capital, modelo datos aranceles.

## 3. Alcance y metodología

**Alcance (lectura):** código portal/web (`portal/*`, `web/index.php`, `web/search.php`, `web/assets/js/browse-explorer.js`), SQL relevante (`sql/01_schema`, `sql/09_admin`, `sql/08_arquitectura`, `sql/10_portal_clientes`, verificaciones portal/oftar), documentación estratégica y auditorías previas.

**Método:** inspección estática de rutas/controladores/servicios/repositorios/vistas/JS; búsqueda (`rg`) de patrones de telemetría, auditoría, sesiones, API clients y vistas UVR; revisión de contratos SQL de tablas/vistas citadas por estrategia. No se ejecutaron consultas SQL contra DB, ni migraciones, ni pruebas contra producción.

**Limitaciones:** no verificable en DB real: existencia efectiva de tablas/vistas, permisos reales otorgados, contenido de datos, logs Nginx/producción, consumo API efectivo, eventos de analytics externos fuera del repo.

## 4. Arquitectura real de Browse

### 4.1 Separación arquitectónica (comprobada en código)

- Browse web usa backend PHP del portal y repositorios PDO directos: `BrowseController` llama a `BrowseService` (`portal/Controllers/BrowseController.php:24-89`), `BrowseService` llama `CatalogRepository`/`UvrPublicRepository` (`portal/Services/BrowseService.php:33-197`).
- Conexión DB del portal: `PortalDatabase::connection()` crea PDO con `PORTAL_DB_DSN/PORTAL_DB_USER/PORTAL_DB_PASS` y `statement_timeout` (`portal/Repositories/PortalDatabase.php:18-59`, `portal/Config.php:34-42`). Usuario por defecto `origen_med`.
- El navegador no conecta a PostgreSQL: JS solo hace `fetch` al mismo endpoint web con `?fragment=detail|results` (`web/assets/js/browse-explorer.js:150-190`, `874-963`, `1396-1572`).
- No se encontró uso de API pública en Browse: `BrowseService` no usa `ApiClient`; la API pública se usa en buscador legacy `/search` (`web/search.php:15-16,63-67`, llama `ApiClient::search()` y `GET /v1/search` por comentario/código).

**Conclusión:** la implementación actual respeta la separación “Browse -> backend portal -> PostgreSQL”. La API pública queda como canal externo/legacy separado (`/search`), no como intermediaria de Browse.

## 5. Mapa de rutas, controladores, servicios y repositorios

| Capa | Componente | Responsabilidad comprobada | Evidencia |
|---|---|---|---|
| Entrada web | `web/index.php` | Front controller; bootstrap y dispatch del router | `web/index.php:10-16` |
| Router | `portal/Router.php` | Normaliza locale/rutas; enruta `/browse` y `/browse/{id}`; mantiene `/search` standalone; `/docs`/`uvr` legacy/localized | `portal/Router.php:69-173,176-251` |
| Controlador | `portal/Controllers/BrowseController.php` | Valida params, arma estado, ejecuta búsqueda/detalle, fragmentos HTML, SEO/canonical/robots/404 | `portal/Controllers/BrowseController.php:19-373` |
| Servicio | `portal/Services/BrowseService.php` | Normaliza dominios/catálogos/filtros, rate limit de búsqueda con `q`, cache en memoria, orquesta search/detail/compare/facets, carga UVR publicada en detalle | `portal/Services/BrowseService.php:15-393` |
| Repositorio catálogo | `portal/Repositories/CatalogRepository.php` | Whitelist dominios/catálogos/filtros; búsqueda SQL (UNION/chunks), conteo relaciones, detalle, secciones (concepto/relaciones/valores/vigencia/traza), resolución equivalencias/mapeos | `portal/Repositories/CatalogRepository.php:18-3435` |
| Repositorio UVR pública | `portal/Repositories/UvrPublicRepository.php` | Consulta solo vistas públicas UVR (`v_os_uvr_prestacion_public`, `v_os_uvr_valuation_public`) con parámetros PDO; filtra dx; dedup/orden/limit 5 | `portal/Repositories/UvrPublicRepository.php:22-184` |
| DB portal | `portal/Repositories/PortalDatabase.php` | PDO read-only expected, timeout por `set_config('statement_timeout')`, errores genéricos | `portal/Repositories/PortalDatabase.php:18-70` |
| Rate limit | `portal/Services/RateLimiter.php` | Límite por sesión/acción | `portal/Services/RateLimiter.php:11-40` |
| Sesión | `portal/Services/Session.php` | Sesión `origen_portal` cookie HttpOnly/SameSite Lax | `portal/Services/Session.php:10-49` |
| Vista | `portal/Views/browse.php` + `partials/browse/*` | Formulario, filtros, chips, panel resultados/detalle, tabs, JSON-LD | `portal/Views/browse.php:17-405`, `partials/browse/context.php:1-220`, `results.php`, `detail.php` |
| JS | `web/assets/js/browse-explorer.js` | UX progresiva: fetch fragments, history/compare/tab/rel-view, cache cliente, retry UI; sin tracking/analytics | `web/assets/js/browse-explorer.js:1-190,520-1575` |
| Buscador legacy | `web/search.php` | Búsqueda por API pública `/v1/search` con `q`, `domains`, `lang`; noindex | `web/search.php:15-121,218-387` |

## 6. Flujo completo de búsqueda

1. **Entrada:** `/es-AR/browse` o `/es-AR/browse/{id}` (router). (`portal/Router.php:224-245`).
2. **Controller parsea estado:** `q`, `domain/domain[]`, `catalog/catalog[]`, filtros (`family,type,category,status,version,validity`), `page`, `limit`, `focus`, `tab`, `rel_view`, `compare`, `history`, `fragment`. (`BrowseController.php:37-63,193-289`).
3. **Normalización:** dominios/catálogos/filtros por whitelist en `BrowseService`/`CatalogRepository`; `__all__` se descarta. (`BrowseController.php:216-239`, `BrowseService.php:307-320`, `CatalogRepository.php:308-377`).
4. **Ejecución búsqueda:** si no es fragmento `detail`, `BrowseService::search()` aplica límites, valida combinaciones dominio/catálogo, exige DB disponible, aplica rate limit solo cuando hay `q`, usa cache en memoria 60s y consulta `CatalogRepository::search()`. (`BrowseService.php:33-112`).
5. **SQL búsqueda:** `CatalogRepository::search()` normaliza término/idioma, determina dominios efectivos, usa búsqueda por chunks para “Todos” o UNION resuelto; obtiene filas paginadas (+1 para has_more), hidrata resultados y agrega `relation_count` por lote para items OS catalog. (`CatalogRepository.php:577-760`, `515-555`).
6. **Detalle:** si hay `focus` y no es fragmento `results`, `BrowseService::detail()` busca item (`CatalogRepository::find()`), carga secciones (`detailSections()`), calcula códigos alternos desde identificadores y consulta UVR publicada. (`BrowseService.php:115-197`).
7. **Render:** respuesta completa o fragmento `browse-results-fragment` / `browse-fragment`; 404 real para ficha inválida/inexistente en ruta detalle. (`BrowseController.php:65-189`).
8. **UX JS:** intercepta clicks/cambios, pide fragmentos, mantiene URL con `history.pushState`, reintenta fetch y muestra estado stale; no envía eventos de analítica. (`web/assets/js/browse-explorer.js:874-963,1396-1572`).

## 7. Resolución de prestaciones y equivalencias

### 7.1 Prestaciones/catálogos

- Dominios soportados (whitelist): `snomed, cie10, anmat, laboratorio, vacunas, odontologia, prestaciones, programas, imagenes, nomenclador, vademecum, loinc, oftar`. (`CatalogRepository.php:20-24`).
- Catálogos publicados admitidos por Browse: DENTAR/OFTAR y nomencladores fuente (`dentar-pr/dx`, `oftar-pr/dx`, `nomenclador-odontologico-ar`, `nomenclador-oftalmologico-cao-ar`, `nomenclador-oftalmologico-regional-ar`). (`CatalogRepository.php:35-59`; vista `browse.php:20-35`).
- Búsqueda/detalle soporta OS catalog y fuentes nativas por ramas SQL/whitelist de tablas. (`CatalogRepository.php:1004-1165, 2008-2390, 2407+`).

### 7.2 Equivalencias / relaciones

- **Fuentes en código:** `os_concept_mapping` + `os_terminology_system` + `os_catalog_identifier` (mapeos terminológicos) y `os_catalog_relation` (relaciones entre items de catálogo). (`CatalogRepository.php:2995-3310`).
- **Filtro de aprobación:** ambas consultas de relaciones públicas usan `AND m.review_status = 'approved'` / `AND r.review_status = 'approved'`. (`CatalogRepository.php:3039,3091,3182,3235`).
- **Clase de relación:** `itemRelationsByClass()` separa `terminological` y `clinical`; la vista renderiza bloques/clases y badges de tipo/rol/revisión. (`CatalogRepository.php:3144-3271`; `partials/browse/detail/relations.php:8-205`).
- **No exactitud 1:1 forzada:** tipos incluyen `equivalent`, `narrower`, `broader`, `related` y otros literales; la UI muestra etiqueta por tipo, no los colapsa como “equivalente exacto”. (`partials/browse/context.php:200-270`; `detail/relations.php:120-205`).
- **Estados no aprobados:** la proyección pública clasificada solo trae `approved`. La lista legacy sin proyección existe como compatibilidad, pero la ruta principal usada por `detailSections()` es `itemRelationsByClass()` (con fallback solo si no hay proyección). (`CatalogRepository.php:2407-2515,3144-3271`).
- **`os_prestacion_codigo` / `os_oftar_nomenclador_match`:** no aparecen referenciados en código PHP del portal Browse; sí aparecen en SQL de carga/verificación/mapeo OFTAR y en estrategia. Estado en Browse: **NO IMPLEMENTADO/NO USADO directamente** (evidencia de ausencia en `portal/*` por búsqueda). SQL de esquema/carga sí existe en repo. (`sql/03_oftar/nomencladores_oftar_mapping.sql:38-61`, `sql/06_nomencladores/04_sync_catalog_y_prestaciones.sql:316-377`).
- **Agrupación en resultados:** no se observó agrupación por prestación canónica en `search()`; resultados son items individuales. `relation_count` solo cuenta `os_concept_mapping` por item (no `os_catalog_relation`, no canonicidad). (`CatalogRepository.php:515-555, 670-760`).

**Brecha vs reglas conceptuales:** el código sí evita publicar relaciones no aprobadas en la proyección clasificada. Sin embargo, no se observa lógica explícita de “vigencia” para equivalencias (solo `review_status=approved`) ni validación de “prestación destino activa” en SQL de relaciones/mapeos; tampoco distinción de “correspondencia utilizable” por tipo más allá de mostrar tipo. Esto queda **PARCIAL/NO VERIFICABLE** según dato real de tablas.

## 8. Recuperación y publicación de UVR

- **Servicio/repositorio:** `BrowseService::detail()` carga UVR publicada con `UvrPublicRepository::publishedForItem($itemId,$catalog,$externalCode,$alternateCodes)`. (`BrowseService.php:155-197`).
- **Fuente SQL:** solo vistas públicas `public.v_os_uvr_prestacion_public` y `public.v_os_uvr_valuation_public`. (`UvrPublicRepository.php:25-28,131-170`).
- **Publicación/vigencia:** la vista/vigencia se delega a la vista pública (`g.published_at IS NOT NULL` y joins de UVR published/approved según SQL de creación de vista legacy; vista transversal también filtra publicados). El repo no recalcula publicación, solo consulta vistas. (`sql/08_arquitectura/uvr_publicacion_legacy_browse.sql:21-90`, `uvr_elegibilidad_catalogos.sql:53-114`).
- **Resolución por prestación canónica/códigos alternos:** admite `item_id` y `external_code` y alternos (identificadores). Excluye catálogos dx (`dentar-dx`, `oftar-dx`). (`UvrPublicRepository.php:37-129`).
- **Múltiples valoraciones:** ordena por `published_at DESC, valuation_id DESC` y limita a 5. (`UvrPublicRepository.php:148-171`).
- **Presentación:** bloque UVR en detalle (resumen + tabla valores) muestra componentes trabajo/gasto/responsabilidad, total UVR, vigencia, versión/perfil y opcional importe referencial con moneda; notas “referencial/estimativo/no contractual”. (`partials/browse/detail.php:67-129`, `partials/browse/detail/uvr.php:11-77`, `partials/browse/detail/values.php:7-66`, `context.php:309-323`).
- **Sin UVR:** muestra mensaje “sin valoración publicada/vigente” o vacío de valores según bloque. (`detail.php:235-241`, `values.php:11-13`).
- **No publicadas:** no hay consultas a tablas base UVR para público; solo vistas públicas. Por diseño de código, no debería mostrar draft/review no publicado. **Comprobado en código**, no en datos vivos.

## 9. Recuperación de aranceles, si existe

- **Existe (parcial):** “Valores” lee `os_fee_schedule`/`os_fee_item`/`os_pricing_unit` vía `CatalogRepository::itemValues()` (solo lectura, tabla-exists guard). (`CatalogRepository.php:3385-3435`; vista `partials/browse/detail/values.php`).
- **Naturaleza:** se presenta como valores/aranceles de referencia del nomenclador (nota de vigencia/actualización por nomenclador). No hay modelo contractual por financiador/plan/convenio en Browse.
- **Brechas:** no hay financiador, convenio, plan, cobertura, coseguro, autorización, ni separación contractual. Fase 6 pendiente según estrategia.

## 10. Autenticación e identificación de usuarios

| Aspecto | Hallazgo | Evidencia | Estado |
|---|---|---|---|
| Acceso público Browse | Rutas Browse no pasan por `AdminGuard` ni auth de cliente; router público las sirve directamente. | `portal/Router.php:224-245`, admin separado en `/admin` y `/operaciones` | IMPLEMENTADO (público) |
| Sesión portal | `Session` inicia cookie `origen_portal` (HttpOnly, SameSite Lax, secure según HTTPS). Se usa para estado de sesión/rate limit. | `portal/Services/Session.php:10-49`, `portal/bootstrap.php:27` | IMPLEMENTADO |
| Identidad usuario en Browse | No se observa lectura de usuario autenticado en `BrowseController`/`BrowseService`/vistas Browse. | Búsqueda en portal Browse sin `admin.user_id`/customer user | NO IMPLEMENTADO |
| Identidad admin | Existe separado (`os_admin.session`, `admin.user_id`, audit log admin). No aplica a Browse público. | `portal/Repositories/SessionRepository.php`, `portal/Admin/AuditLogger.php`, `portal/Repositories/AuditRepository.php` | IMPLEMENTADO (otro canal) |
| Identidad cliente portal (`os_customer`) | Existen tablas/servicios de portal clientes (SQL V5+), pero no integración con Browse. | `sql/10_portal_clientes/V5.001__os_customer_identity.up.sql`, repos/service request | IMPLEMENTADO PARCIAL (otro módulo) |
| Organizaciones | Modelo `os_customer.organization`/membership y contexto admin existen; no se usan en Browse. | `V5...up.sql`, `AdminContextController.php`, `admin/layout` usa `organization_id` | PARCIAL (fuera de Browse) |
| Usuarios anónimos | Browse puede usarse sin login (no hay gate). | Router/Controller sin guard | IMPLEMENTADO |

**Respuestas solicitadas (con evidencia):**
- ¿Distinguir consulta anónima vs autenticada? **No en Browse actualmente** (no hay auth/contexto usuario en Browse). 
- ¿Identificar usuario web sin datos personales innecesarios? **No implementado en Browse**. Existe infraestructura de sesiones/IDs en otros módulos, pero no enlazada a eventos Browse.
- ¿Identificar organización? **No en Browse**. Sí existe modelo organizacional en portal clientes/admin.
- ¿Distinguir profesional de usuario genérico? **No** (no hay atributo/rol profesional en flujo Browse).
- ¿Medir uso individual y organizacional? **No verificable/No implementado** para Browse.
- ¿Qué falta? evento estructurado de Browse, identidad seudonimizada/opcional, contexto organización autorizado, definición de “profesional”, política de retención/privacidad.

## 11. Telemetría y auditoría existentes

| Fuente | Evento | Canal | Identificación | Granularidad | Retención | Limitaciones | Estado |
|---|---|---|---|---|---|---|---|
| `portal/Services/BrowseService.php` cache en memoria | Cache de resultados/detalles/facetas | Web Browse backend | Ninguna | Por clave de consulta/detalle en proceso PHP | TTL 60s en memoria | No es log; se pierde al reiniciar proceso; no mide usuarios | IMPLEMENTADO (técnico) |
| `portal/Services/RateLimiter.php` + `Session` | Conteo de hits por acción en sesión (`browse`) | Web Browse | Sesión PHP anónima | Cuenta eventos por ventana para limitar requests con `q` | Ventana configurada (3600 por defecto) | Antiabuso, no telemetría analítica; no persiste histórico | IMPLEMENTADO (antiabuso) |
| `web/assets/js/browse-explorer.js` | Fetch de fragmentos/results/detail, estado UI | Navegador | Ninguna | Interacciones UI locales; requests al mismo endpoint | No persistida | No registra eventos de negocio; solo UX | IMPLEMENTADO (UX) |
| `web/search.php` | Búsqueda legacy vía API | Web legacy | No registra usuario | Query + dominios al backend/API | No persistida en repo | No telemetría; además usa API externa interna y es noindex | IMPLEMENTADO (sin telemetría) |
| `os_admin.audit_log` (`portal/Repositories/AuditRepository.php`, `portal/Admin/AuditLogger.php`) | Acciones admin (login, governance, invitaciones, relaciones, etc.) | Administración | `actor_user_id`, email, hashes IP/UA | Evento administrativo con before/after JSON | En DB (política no documentada en código) | No cubre Browse público; canal distinto | IMPLEMENTADO (admin) |
| `os_customer.audit_log` (SQL V5) | Tabla append-only para acciones portal clientes (definida en SQL) | Portal clientes (previsto) | `actor_user_id`, `organization_id`, `ip_hash`, `ua_hash`, `request_id`, `context` JSON | Evento estructurado | No documentada en repo | No se vio instrumentación Browse; existencia/datos reales no verificables | PARCIAL/NO VERIFICABLE |
| `public.api_clients` / `public.api_trial_clients` (SQL) | Registro de clientes API / trials | API externa | Institución/email normalizado/key prefix (trial) | Alta/configuración de credencial | No documentada | No prueban consumo ni consultas Browse; no son adopción profesional | IMPLEMENTADO (registro) |
| `os_governance_review/decision/request` (SQL fase4) | Gobernanza/revisión/aprobación | Gobernanza | reviewers/approvers/actor IDs | Eventos de gobernanza | No documentada | No usar como telemetría Browse/adopción profesional | IMPLEMENTADO (gobernanza) |
| Logs Nginx/servidor | No visibles en repo | Infra | IP/request line (típico) | HTTP request | No documentada | No identifican prestación/catálogo/acción semántica fiable; pueden contener query sensible | NO VERIFICABLE |

**Búsqueda de rastreadores:** no se hallaron patrones `gtag/matomo/plausible/umami/trackEvent/analytics` en `web/portal/resources` (búsqueda `rg` sin resultados).

## 12. Brechas de instrumentación

| Brecha | Detalle | Clasificación |
|---|---|---|
| Evento de búsqueda Browse | No se registra búsqueda web estructurada (q, catálogo, dominio, filtros, resultados, paginación) | NO IMPLEMENTADO |
| Evento de apertura de ficha | No se registra vista de detalle por prestación/código | NO IMPLEMENTADO |
| Evento de consulta UVR publicada | No se registra cuando se muestra/consulta UVR en ficha | NO IMPLEMENTADO |
| Evento de consulta de equivalencias/relaciones | No se registra interacción/visualización | NO IMPLEMENTADO |
| Evento de consulta de valores/aranceles | No se registra visualización de bloque valores | NO IMPLEMENTADO |
| Identidad web para métricas | No hay usuario autenticado/profesional/organización en Browse | NO IMPLEMENTADO |
| Distinción canal web/API | Existe separación arquitectónica, pero no métricas unificadas por canal | PARCIAL |
| Recurrencia | Sin eventos persistidos no se puede medir usuarios recurrentes | NO IMPLEMENTADO |
| Deduplicación de eventos | No hay esquema de evento; riesgo futuro de doble conteo por fragmentos/refresh | PENDIENTE DE DESARROLLO |
| Privacidad por diseño | No hay política técnica implementada para evitar guardar `q` clínico | PENDIENTE DE DESARROLLO |

## 13. Análisis de privacidad

- **Riesgo principal:** `q` (búsqueda libre) puede contener datos clínicos, diagnósticos, nombres o identificadores indirectos. No debe almacenarse.
- **Datos potencialmente sensibles en URL actual:** `q`, `focus` (identificador técnico de prestación), `domain/catalog/filters` (pueden revelar interés clínico). Las URLs ya pueden quedar en logs de servidor/navegador; la nueva telemetría no debe empeorar esto copiando texto libre a una tabla analítica.
- **Mínimo propuesto (si se implementa en fase futura):** timestamp, canal (`web_browse`), acción enum (`search`,`detail_view`,`relations_view`,`uvr_view`,`values_view`), locale, dominio/catálogo, `focus_key` o ID interno técnico, resultado (`ok/error/no_results`), conteo de resultados (bucket), paginación, flag autenticado, user/org seudonimizados (hash con salt/pepper server-side) solo cuando exista base legal/propósito. **No** `q`, **no** IP cruda, **no** UA cruda, **no** payload clínico.
- **Separación:** métricas de producto separadas de auditoría de seguridad/admin (`os_admin.audit_log`) y de portal clientes (`os_customer.audit_log`).
- **Acceso/retención:** definir roles mínimos de lectura, retención acotada, agregación para reporting, y posibilidad de supresión/rotación de identificadores seudonimizados.
- **Proporcionalidad:** no instrumentar “todo”; empezar por eventos necesarios para métricas definidas en `metricas-adopcion.md`.

## 14. Matriz de métricas disponibles y pendientes

| Métrica (metricas-adopcion.md) | Canal | Estado | Fuente posible hoy | Brecha / nota |
|---|---|---|---|---|
| Integración API DENTAR/OFTAR | API externa | PARCIAL / NO VERIFICABLE | `api_clients`, `api_trial_clients` (registro); logs consumo API no en repo | Miden registro, no consumo efectivo por catálogo |
| Uso web DENTAR | Web Browse | PENDIENTE DE DESARROLLO | Ninguna telemetría Browse | Falta evento estructurado |
| Uso web OFTAR | Web Browse | PENDIENTE DE DESARROLLO | Ninguna telemetría Browse | Falta evento estructurado |
| Adopción profesional DENTAR/OFTAR | Web + pilotos | PENDIENTE DE DESARROLLO | Ninguna | Requiere identidad profesional y recurrencia |
| Usuarios activos plataforma | Web | PENDIENTE DE DESARROLLO | Ninguna | No confundir con `app_user` registrados |
| Usuarios recurrentes | Web | PENDIENTE DE DESARROLLO | Ninguna | Requiere ventana temporal y eventos persistidos |
| Profesionales que consultan Browse | Web | PENDIENTE DE DESARROLLO | Ninguna | Definir criterio “profesional” verificable |
| Profesionales que consultan UVR | Web | PENDIENTE DE DESARROLLO | Ninguna | Solo hay render UVR, no evento |
| Participantes en gobernanza | Gobernanza | PARCIAL / NO VERIFICABLE | `os_governance_review/decision` (SQL) | Fuente de gobernanza, no Browse; datos reales no verificados |
| Instituciones participación documentada | Documental | PENDIENTE DE VERIFICACIÓN | docs/adopción/informes + evidence refs | Fuera de telemetría runtime |

## 15. Propuesta técnica de instrumentación (no implementar)

### Principios
- Reutilizar arquitectura existente (controller/service/repository) y separación de canales.
- No tocar API pública ni usarla para Browse.
- No almacenar `q` ni texto clínico.
- Separar telemetría de producto de auditoría de seguridad.

### Dónde instrumentar (recomendado)
1. **Capa servicio (principal):** `BrowseService::search()` y `BrowseService::detail()` para eventos de negocio normalizados (canal, acción, resultado, IDs técnicos). Ventaja: cubre rutas completas y fragmentos; evita duplicar en controller.
2. **Capa controlador (complementaria mínima):** solo para contexto HTTP no semántico (locale, fragment mode, status 404) si no se quiere contaminar servicio. Evitar doble registro.
3. **No en JS como fuente primaria:** JS puede enviar ruido/duplicados y es manipulable; opcional solo como señal auxiliar si se necesita interacción de tabs, pero no para métrica oficial.

### Eventos mínimos sugeridos
- `browse_search` (cuando hay consulta ejecutada; `q_present` boolean, `q_length_bucket`, sin `q`)
- `browse_detail_view` (focus_key, catalog/domain resueltos)
- `browse_detail_not_found` (focus_key inválida/inexistente)
- `browse_uvr_visible` (focus_key, uvr_count)
- `browse_values_visible` (focus_key, values_count) — opcional
- `browse_relations_visible` (focus_key, relation_count) — opcional

### Identificadores
- `session_id` pseudonimizado (hash rotativo) para recurrencia anónima.
- `actor_user_id`/`organization_id` solo si hay sesión autenticada explícita y consentimiento/política aplicable (hoy no en Browse).
- `request_id` generado por request para dedupe.

### Dedupe / ruido
- Ignorar fragmentos que no cambian la acción de negocio (p. ej. `fragment=results` por paginación puede contarse como `browse_search_page`, no como nueva búsqueda).
- Dedupe por `request_id` + `action` + `focus_key` + ventana corta.
- No contar cache hit como consulta humana adicional, o contarlo con flag `cache_hit`.

### Rendimiento
- Inserción asíncrona diferida o best-effort con timeout corto; nunca bloquear respuesta de búsqueda.
- Payload pequeño, índices por fecha/canal/acción/catálogo.
- Muestrear solo si volumen lo exige (no antes de medir).

### Consultas futuras
- Agregados diarios/semanales por canal/catálogo/acción.
- Usuarios/organizaciones activas solo cuando exista identidad confiable.

## 16. Riesgos y dependencias

| Riesgo/dependencia | Impacto | Clasificación |
|---|---|---|
| Guardar `q` en telemetría | Exposición de datos clínicos/personales | Alto |
| Confundir logs HTTP con adopción profesional | Métricas falsas | Alto |
| Usar `api_clients` como “profesionales” | Sobreestimación de adopción | Alto |
| Doble conteo por fragments/paginación/cache | Métricas infladas | Medio |
| Falta de identidad profesional en Browse | No se puede medir adopción profesional individual real | Alto |
| Dependencia de vistas/DB reales no verificadas en esta auditoría | Posibles diferencias runtime | Medio |
| `itemValues()` consulta tablas fee_*; sin grants/datos puede quedar vacío | Métrica de valores incompleta | Medio / NO VERIFICABLE |
| `ALLOW_RESTRICTED_SELECTS` fijo en código asume grants | Error silencioso a listas vacías si faltan permisos | Medio |

## 17. Recomendación de implementación por etapas

### Fase A — Preparación (primero)
- Definir taxonomía de eventos y diccionario de métricas (alineado a `metricas-adopcion.md`).
- Definir criterio verificable de “usuario web”, “profesional” y “organización”.
- Definir política de privacidad/retención/seudosinimización y prohibición explícita de `q`.
- Validar permisos DB y tabla destino de telemetría (sin implementar aquí).

### Fase B — Instrumentación mínima Browse
- Registrar solo `browse_search` y `browse_detail_view` con metadatos mínimos, sin `q`.
- Incluir canal, locale, catálogo/dominio, resultado, timestamp, request_id, cache_hit.
- Asegurar dedupe y no impacto en latencia.

### Fase C — Métricas de adopción
- Agregar identidad seudonimizada (si existe login profesional) y contexto organización.
- Medir recurrencia, catálogos DENTAR/OFTAR, UVR visible/consultada.
- Separar API externa vs web.

### Fase D — Panel de seguimiento
- Agregaciones internas (no plataforma externa por defecto).
- Reportes por período/canal/catálogo con control de acceso.

## 18. Conclusiones

- Browse está implementado y es funcional como consulta web backend->PostgreSQL, con buen nivel de resolución de detalle (catálogo, identificadores, relaciones aprobadas, UVR publicada, valores de referencia cuando existen).
- No hay telemetría de adopción profesional web implementada. Las fuentes existentes (admin audit, API client registries, governance SQL) no deben usarse como proxy de adopción Browse.
- La siguiente decisión técnica debe priorizar instrumentación mínima estructurada y privacy-first, sin capturar términos de búsqueda y sin reconstruir Browse/API.

## 19. Verificación final de la auditoría

- No se modificó código de aplicación.
- No se modificó SQL.
- No se modificó base de datos.
- No se ejecutaron migraciones.
- No se desplegó nada.
- No se ejecutaron operaciones contra producción.
- Se creó únicamente el documento de auditoría solicitado: `docs/audit/auditoria-tecnica-browse-telemetria-adopcion.md`.
