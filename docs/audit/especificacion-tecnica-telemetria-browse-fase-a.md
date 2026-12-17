# Especificación técnica: telemetría Browse Fase A

> Nota de estado: las secciones 5 a 19 registran el análisis y las propuestas evaluadas durante Fase A. La sección **“Especificación P1 cerrada técnicamente — pendiente de aprobación operativa”** constituye la decisión técnica definitiva y prevalece sobre cualquier opción anterior (por ejemplo, cookies de telemetría, `session_key` persistente, `query_fingerprint` o ventanas fijas de deduplicación). Con la instrucción de implementación de P1 recibida posteriormente se ejecutó el código y las migraciones descritos en la sección 15. La implementación **no** equivale a instalación en producción: siguen pendientes la aprobación operativa, la retención definitiva y el resto de decisiones de la sección 14.

## 1. Resumen ejecutivo

- **Objetivo:** definir una especificación técnica (no implementación) para medir utilización profesional del módulo Browse (`/{locale}/browse`) con telemetría mínima, verificable, privacy-first y compatible con la arquitectura actual.
- **Base confirmada en código (HEAD):** Browse es público. Resuelve en backend PHP (`BrowseController` -> `BrowseService` -> `CatalogRepository` / `UvrPublicRepository`) contra PostgreSQL local vía `PortalDatabase` (PDO, `PORTAL_DB_*`, `statement_timeout`). No usa API pública; `/search` legacy sí usa `ApiClient`/`/v1/search` y está separado.
- **Brecha principal:** no existe telemetría persistente de Browse (búsqueda/ficha/UVR/equivalencias/valores). Solo hay mecanismos técnicos no analíticos: cache en memoria 60s y rate limit por sesión en acción `browse` cuando hay `q`.
- **Recomendación P0/P1 (cerrada en la sección final):** instrumentar en backend (servicio/recorder/repositorio dedicado) cuatro eventos definitivos: `browse.search_executed`, `browse.search_rejected`, `browse.search_failed` y `browse.item_opened`, sin cookies persistentes ni identificadores de visitante; con dedupe técnico por operación, sin `q`, sin IP/UA crudos y sin bloquear respuestas. JS no es fuente de verdad.
- **Privacidad:** prohibido persistir `q` o texto clínico libre. Registrar solo metadatos estructurados permitidos (catálogo, acción, resultado, IDs técnicos de operación y de elemento de catálogo, canal, timestamps). Sin `query_fingerprint`, sin cookies de telemetría y sin identificadores persistentes de búsqueda.
- **Equivalencias:** el código público filtra `review_status='approved'` en mapeos/relaciones; no se observan validaciones de vigencia (`valid_from/valid_to`) ni de “destino activo/publicado” en consultas públicas. `os_prestacion_codigo` y `os_oftar_nomenclador_match` no son usados por Browse PHP.
- **No se modificó código, SQL, configuración ni base de datos.** En esta revisión solo se actualiza este documento.

## 2. Estado del repositorio y commit

| Campo | Valor |
|---|---|
| Fecha de análisis | 2026-12-17 (última verificación en cierre: 10:37:29 -03:00) |
| Rama | `main` |
| Tracking | `origin/main` (`## main...origin/main`; sin indicador `ahead`/`behind` en `git status -sb`) |
| Commit analizado (HEAD) | `b8f95b55bde24eadf878a1ca8e48d327e732e619` |
| Mensaje HEAD | `docs: add technical audit documentation for Browse telemetry Phase A` |
| Working tree | Sin modificaciones locales al inicio; al cierre solo el documento Fase A actualizado |

Referencias estratégicas revisadas: `docs/strategy/adopcion-profesional-uvr/metricas-adopcion.md`, `especificacion-tecnica-consulta-unificada.md`, `auditoria-busqueda-profesional.md`, `diseno-consulta-unificada.md`.

## 3. Auditoría de la auditoría anterior

**Documento auditado:** `docs/audit/auditoria-tecnica-browse-telemetria-adopcion.md` (declara commit auditado `68c27160e79051874a4968c6a5b5e926520d1d65`).

| Afirmación auditoría anterior | Verificación en código actual (HEAD 6d43ea0) | Resultado |
|---|---|---|
| Browse público en `/{locale}/browse` y `/{locale}/browse/{id}` | `portal/Router.php:224-245` | Confirmado |
| Flujo Controller -> Service -> Repos/UVR | `portal/Controllers/BrowseController.php:24-89`; `portal/Services/BrowseService.php:33-197` | Confirmado |
| DB local por PDO/PortalDatabase; no browser->DB | `portal/Repositories/PortalDatabase.php:18-70`; `portal/Config.php:34-42`; JS usa `fetch` a `?fragment=` (`web/assets/js/browse-explorer.js:150-190,1396-1572`) | Confirmado |
| No API pública en Browse; `/search` legacy usa API | No `ApiClient` en BrowseService; `web/search.php:15-16,63-67` | Confirmado |
| Cache 60s y rate limit por sesión cuando hay `q` | `portal/Services/BrowseService.php:21,66-103`; `portal/Services/RateLimiter.php:11-40` | Confirmado |
| UVR solo vistas públicas, excluye dx, limit 5 | `portal/Repositories/UvrPublicRepository.php:25-38,45-184` | Confirmado |
| Relaciones/mapeos públicos solo `approved` | `portal/Repositories/CatalogRepository.php:3039,3091,3182,3235,3144-3271` | Confirmado |
| No telemetría/trackers | `rg` sin `gtag/matomo/plausible/umami/trackEvent` en web/portal/resources; JS sin tracking | Confirmado |
| `os_customer.audit_log` existe en SQL, sin uso Browse | `sql/10_portal_clientes/V5.001__os_customer_identity.up.sql:162+`; sin referencias Browse | Confirmado (uso real NO VERIFICABLE) |
| Brecha equivalencias: sin vigencia/activo destino explícita | Ver sección 14 | Confirmado como brecha observable en código |

**Discrepancias/precisiones:**
- **Commit:** la auditoría anterior declara `68c2716...`; la primera versión de esta especificación usó `6d43ea0...` y el cierre usa HEAD `b8f95b5...` (que incorpora la especificación Fase A). El código Browse inspeccionado coincide con la auditoría en los tres estados.
- **Precisión:** `os_customer.audit_log` no aparece integrado a Browse (confirmado por ausencia en código). Existencia/datos reales en DB siguen NO VERIFICABLES.
- **Precisión:** el filtro `approved` existe; la ausencia de vigencia/activo en SQL público se confirma por falta de predicados en consultas de `CatalogRepository` (no prueba controles externos en DB).

## 4. Arquitectura actual de Browse

### 4.1 Componentes

| Capa | Archivo | Evidencia | Responsabilidad |
|---|---|---|---|
| Front controller | `web/index.php` | 10-16 | Bootstrap y dispatch |
| Router | `portal/Router.php` | 176-251 | Rutas públicas; mapea `/browse` y `/browse/{id}` |
| Controlador | `portal/Controllers/BrowseController.php` | 19-189,193-373 | Params/normalización, fragment mode, SEO/canonical/robots/404, render |
| Servicio | `portal/Services/BrowseService.php` | 15-112,115-197,252-393 | Límites, rate limit, cache, orquestación, UVR en detalle |
| Repo catálogo | `portal/Repositories/CatalogRepository.php` | 515-555,577-760,2407-2515,2995-3315,3385-3435 | Whitelist, SQL search/detail/relations/values/counts |
| Repo UVR | `portal/Repositories/UvrPublicRepository.php` | 22-184 | Solo vistas públicas UVR, matching por ids/códigos alternos |
| DB | `portal/Repositories/PortalDatabase.php` | 18-70 | PDO `PORTAL_DB_*`, `statement_timeout` |
| Rate limit | `portal/Services/RateLimiter.php` | 11-40 | Contador por sesión+acción |
| Sesión | `portal/Services/Session.php` | 12-49 | Cookie `origen_portal` HttpOnly/SameSite Lax |
| JS | `web/assets/js/browse-explorer.js` | 150-190,874-963,1396-1572 | UX fragmentos/history/compare; sin analítica |

### 4.2 Flujo real

```mermaid
flowchart TD
    A[Browser /{locale}/browse] --> B[web/index.php]
    B --> C[portal/Router.php]
    C --> D[BrowseController::explorer]
    D -->|q/domain/catalog/filtros/page/focus/tab/fragment| E[BrowseService]
    E -->|q no vacía| RL[RateLimiter::hit browse]
    E -->|TTL 60s| MC[(Cache proceso)]
    E --> F[CatalogRepository]
    E -->|detail| G[UvrPublicRepository]
    F --> H[(PostgreSQL origen_med)]
    G --> H
    D --> I[Views HTML/fragment]
    I --> J[browse-explorer.js fetch fragment=results/detail]
    J --> D
```

### 4.3 Implicancias para telemetría

- El backend conoce el resultado semántico (ok/no_results/error, item, counts UVR/valores/relaciones): debe ser fuente de verdad.
- `fragment=results/detail` son recargas parciales: sin reglas de dedupe inflan métricas.
- `RateLimiter` usa sesión PHP ya iniciada (`portal/bootstrap.php`): hay base técnica anónima, no identidad profesional.
- Errores de repositorio se enmascaran como `RepositoryException`/`error_query`: la telemetría debe registrar solo códigos estables, nunca SQL.

## 5. Taxonomía de eventos evaluada en Fase A (histórica; la taxonomía definitiva P1 está en la sección final)

### 5.1 Principios

- Registrar acciones confirmadas por backend, no clicks crudos.
- Separar solicitud/ejecución/resultado.
- No registrar `q` ni parámetros libres; solo `has_q` y buckets/flags.
- Dedupe por `request_id` + tipo + objeto + ventana.
- Emisión best-effort: falla de telemetría no altera respuesta.

### 5.2 Eventos evaluados

| Evento | Decisión | Finalidad | Momento exacto | Capa | Campos mínimos | Opcionales | Dedupe | Privacidad | Indicadores |
|---|---|---|---|---|---|---|---|---|---|
| `browse.search_executed` | P1 incluir | Medir búsqueda ejecutada | Después de validar y ejecutar consulta (ok/no_results/error/rate_limited/not_configured/invalid_*) antes de render | `BrowseService::search()` | `event_name,event_version,occurred_at,channel=web_browse,request_id,session_key,locale,route_kind=list,action=search,result_status,result_count_bucket,page,limit,catalog_count,domain_count,has_q,has_filters,cache_hit` | `catalog_codes[]` normalizados, `domain_codes[]`, `filter_keys[]` presentes (sin valores), `query_fingerprint` (hash de params estructurados sin `q`), `response_ms_bucket` | Idempotencia por `request_id+event_name`; opcional suprimir repetición idéntica sesión+fingerprint+page en <30s | **Prohibido `q`**; no IP/UA; no payload | Búsquedas ejecutadas, con/sin resultados, por catálogo/dominio |
| `browse.results_viewed` | P2 no inicial | Distinguir render de lista | Tras render exitoso | Controller/vista | base + `render_mode=full|fragment_results` | `items_visible_count` | Alto riesgo duplicado por paginación/fragmentos | Sin `q` | Vistas de resultados |
| `browse.item_opened` | P1 incluir | Medir apertura de ficha | Cuando `BrowseService::detail()` retorna item (`ok=true`) | `BrowseService::detail()` | `event_name,occurred_at,channel,request_id,session_key,locale,route_kind=detail,action=detail_view,result_status=ok,item_key,catalog_code,domain_code,source_type,has_uvr,uvr_count,relations_count,values_count,cache_hit` | `tab` whitelist, `entry_mode` estructurado | `session_key+item_key+event_name` ventana 30 min | No `focus` crudo; usar `item_key` canónico | Fichas abiertas, prestaciones consultadas, UVR visible |
| `browse.item_not_found` | P2 opcional | Calidad de enlaces | Detalle no encontrado/404 | Service/Controller | base + `result_status=not_found,item_key_hash` | `catalog_context` normalizado | sesión+hash+5 min | Hash server-side; no input crudo | Enlaces rotos |
| `browse.equivalence_viewed` | P3 no inicial | Uso de relaciones | Acción explícita de pestaña relaciones resuelta por backend | Backend (futuro endpoint/flag) | `item_key,relations_count,relation_classes[]` | `rel_view` | sesión+item+tab 30 min | Sin datos clínicos | Consultas equivalencias |
| `browse.uvr_viewed` | P2 condicional | Interés real en UVR | Acción explícita (no carga por defecto) | Backend | `item_key,catalog_code,uvr_count` | `profile_count` | sesión+item 30 min | Sin importes personales | Consultas UVR |
| `browse.fee_viewed` | P2/P3 condicional | Interés en valores | Acción explícita pestaña valores | Backend | `item_key,catalog_code,values_count` | `currency_present` | sesión+item 30 min | Sin contexto contractual personal | Consultas arancelarias |
| `browse.catalog_selected` | P3 no inicial | UX filtro | Cambio de catálogo con búsqueda ejecutada | Service | `catalog_codes[]` | `previous_catalog_count` | Ruidoso | Minimizar | Uso de catálogos |
| `browse.comparison_used` | P3 no inicial | Uso comparación | Carga >=2 items compare | Service/Controller | `item_count,item_keys_hash,catalog_context` | - | sesión+conjunto 30 min | No listas largas crudas | Comparaciones |

### 5.3 Decisión mínima

**P1:** solo `browse.search_executed` + `browse.item_opened`.
**No P1:** tabs/clicks UI, `results_viewed` separado, comparación, selección catálogo. JS no cuenta.

### 5.4 Semántica

- **Búsqueda ejecutada:** consulta efectivamente evaluada por backend (incluye `no_results` y errores controlados tras intento). No contar validaciones rechazadas previas como ejecutada (si se desea, evento separado P2 `search_rejected`).
- **Búsqueda con resultados:** `result_status=ok` y `result_count>0`.
- **Apertura de ficha:** solo `detail ok=true` con item resuelto.
- **UVR en P1:** propiedad `has_uvr/uvr_count` en `item_opened`; evento dedicado solo con interacción explícita.
- **No contar:** refresh, retries JS, render de fragmentos que no implican nueva ejecución semántica.

## 6. Modelo de sesiones anónimas evaluado en Fase A (histórico; en P1 no se usan cookies ni visitantes persistentes)

### 6.1 Modelo recomendado

- **ID:** `browse_session_id` aleatorio (UUIDv4/128-bit CSPRNG) generado server-side.
- **Cookie propia (si se aprueba):** nombre sugerido `origen_browse_sid`, separada de `origen_portal`; HttpOnly, Secure según HTTPS, SameSite=Lax, Path=/.
- **Duración:** rolling 30 min inactividad; máxima absoluta 24 h.
- **Rotación:** al expirar/invalidar; no reutilizar.
- **Persistencia en evento:** nunca ID crudo; `session_key = HMAC_SHA256(server_secret, browse_session_id + period_salt)`.
- **Alternativa sin cookie:** no medir recurrencia; solo volumen (`session_key` nulo/efímero no persistente).
- **IP:** no identificador persistente. Solo uso transitorio ya existente para rate-limit.
- **Fingerprinting:** prohibido.

### 6.2 Qué permite / no permite

| Métrica | Con cookie anónima | Sin cookie |
|---|---:|---:|
| Volumen búsquedas/fichas | Sí | Sí |
| Sesiones aproximadas | Sí | No |
| Recurrencia aproximada navegador | Sí (limitada) | No |
| Usuario único real | No | No |
| Profesional identificado | No | No |
| Persona física | No | No |
| Organización | No (salvo login futuro) | No |

### 6.3 Limitaciones

- Sesión anónima recurrente **no** prueba misma persona física ni profesional sanitario.
- Una persona puede generar múltiples sesiones; varias personas pueden compartir dispositivo.

## 7. Identificación de usuarios y organizaciones

| Identidad | Uso | Fuente posible | Estado actual Browse |
|---|---|---|---|
| Sesión anónima | Volumen/recurrencia aproximada | Cookie/ID aleatorio seudonimizado | NO IMPLEMENTADO |
| Usuario autenticado portal | Actividad atribuible a cuenta | `os_customer`/sesión autenticada (módulo separado) | NO IMPLEMENTADO en Browse |
| Profesional identificado/verificado | Adopción profesional | Registro profesional verificado (definición pendiente) | NO IMPLEMENTADO |
| Organización | Métricas organizacionales | `os_customer.organization` + membresía verificada | NO IMPLEMENTADO en Browse |
| Cliente API | Integración API | `api_clients`/`api_trial_clients` + logs consumo | PARCIAL (registro) |

Reglas: no reutilizar un mismo identificador para categorías distintas; no inferir profesional por catálogo/especialidad/cuenta; no inferir adopción desde API keys; `os_admin` no aplica a Browse público.

## 8. Política de privacidad (base; completada por la sección P1 final)

### 8.1 Datos prohibidos
`q`, texto libre de búsqueda, nombres, documentos, emails, teléfonos, direcciones, diagnósticos/datos clínicos de pacientes o ingresados en búsqueda, IP cruda, User-Agent crudo, cookies, tokens, API keys, secretos, payloads completos request/response.

### 8.2 Datos admisibles (mínimo necesario)

| Campo | Justificación | Obligatorio |
|---|---|---|
| `event_name`, `event_version` | Tipo/versionado | Sí |
| `occurred_at` UTC | Serie temporal | Sí |
| `channel=web_browse` | Separación de canal | Sí |
| `request_id` | Idempotencia/diagnóstico técnico | Sí |
| `session_key` seudónimo | Recurrencia aproximada | Condicional |
| `result_status` | Éxito/vacío/error | Sí |
| `catalog_code/domain_code/item_key` normalizados | Métricas DENTAR/OFTAR/UVR | Condicional |
| `has_q, has_filters, filter_keys[]` | Uso sin contenido sensible | Condicional |
| `counts` (resultados/uvr/relations/values) | Valor mostrado | Condicional |

### 8.3 Controles
Allowlist de campos; descartar claves sensibles (`q`,`query`,`term`,`email`,`name`,`document`, etc.); pseudonimización con secreto server-side; separación lógica de auditoría admin/seguridad; acceso mínimo por rol; agregación para reporting.

## 9. Política de retención (propuesta Fase A; ajustada en la sección P1 final)

| Dataset | Retención propuesta | Justificación | Estado |
|---|---|---|---|
| Eventos detallados Browse | 180 días | Operación/depuración métricas | Pendiente aprobación |
| Agregados diarios/mensuales | 24-36 meses | Tendencias/reportes | Pendiente aprobación |
| Identificadores sesión anónima | 30 días desde última actividad | Recurrencia aproximada | Pendiente aprobación |
| Logs técnicos de telemetría | 30-90 días | Diagnóstico | Pendiente aprobación |
| `os_admin.audit_log` | Política propia de seguridad | Distinto alcance | Fuera de alcance |

No implementar retención en esta fase.

## 10. Modelo conceptual de almacenamiento (propuesta Fase A; revisada en la sección P1 final)

No DDL. Propuesta conceptual (separada de catálogos y de audit logs):

- `telemetry_browse_event` (append-only): `id`, `occurred_at_utc`, `event_name`, `event_version`, `channel`, `request_id`, `session_key` nullable, `actor_type` nullable P2+, `actor_key` nullable P2+, `organization_key` nullable P2+, `locale`, `route_kind`, `result_status`, `item_key` nullable, `catalog_code` nullable, `domain_code` nullable, `query_fingerprint` nullable, `metadata_json` allowlisted.
- `telemetry_browse_daily_agg`: fecha, canal, evento, catálogo, result_status, conteos, sesiones únicas aproximadas.

Reglas: sin FK bloqueante a catálogos clínicos; sin payload libre; schema validado para `metadata_json`; índices conceptuales por fecha/evento/catálogo/item/sesión; partición mensual futura si volumen lo exige.

## 11. Arquitectura de registro (compatible con P1; confirmada en la sección final)

```mermaid
flowchart LR
    C[BrowseController] --> S[BrowseService]
    S --> R1[CatalogRepository]
    S --> R2[UvrPublicRepository]
    S --> T[BrowseTelemetryRecorder futuro]
    T --> V[Allowlist + scrubber]
    V --> P[TelemetryRepository futuro]
    P --> DB[(Almacén telemetría separado)]
    T -. error .-> L[Log técnico mínimo]
    T -. nunca bloquea .-> S
```

- **Fuente de verdad:** backend. JS no registra eventos de negocio.
- **Ubicación P1:** `BrowseService::search()` y `BrowseService::detail()`; controlador solo contexto HTTP mínimo si hace falta (404/fragment mode) sin duplicar.
- **Fallo:** `try/catch`, timeout corto, fail-open, circuit breaker simple. Ningún fallo de telemetría bloquea búsqueda/detalle/UVR.
- **Infra:** no colas/Redis/servicios externos en P1 sin justificación.

## 12. Métricas y fórmulas de cálculo (marco general; P1 final en la sección final)

Fuente: `docs/strategy/adopcion-profesional-uvr/metricas-adopcion.md`.

### 12.1 API (independiente)
| Métrica | Fórmula/definición | Fuente | Estado |
|---|---|---|---|
| Clientes API registrados | count activos/totales | `public.api_clients` | PARCIAL (registro) |
| Clientes trial registrados | count activos/vigentes | `public.api_trial_clients` | PARCIAL |
| Clientes con consumo efectivo | >=1 request API en ventana | logs consumo API | NO VERIFICABLE |
| Clientes recurrentes API | consumo en >=2 ventanas | logs consumo API | PENDIENTE |

### 12.2 Uso web Browse (futuro)
| Métrica | Fórmula | Dependencia |
|---|---|---|
| Búsquedas ejecutadas | count `search_executed` | P1 |
| Búsquedas con resultados | `search_executed` ok y result_count>0 | P1 |
| Búsquedas sin resultados | `result_status=no_results` | P1 |
| Sesiones Browse | count distinct `session_key` | P1 + cookie |
| Fichas abiertas | count `item_opened` dedup | P1 |
| Prestaciones consultadas | count distinct `item_key` | P1 |
| Consultas UVR visibles | `item_opened` con `has_uvr=true` (o evento P2) | P1 parcial |
| Consultas equivalencias/aranceles | eventos dedicados P2 | P2 |
| Catálogos utilizados | distribución por `catalog_code` | P1 |
| Comparaciones | evento `comparison_used` | P3 |

### 12.3 Adopción (requiere identidad aprobada)
| Métrica | Definición propuesta | Estado |
|---|---|---|
| Usuario activo web | usuario autenticado con >=1 evento Browse en 30 días | PENDIENTE |
| Usuario recurrente web | activo en >=2 ventanas o >=3 días/30d | PENDIENTE |
| Profesional activo | usuario verificado profesional + >=1 evento ventana | PENDIENTE |
| Profesional recurrente | profesional activo en >=2 ventanas | PENDIENTE |
| Organización activa/recurrente | organización con profesionales/usuarios activos por ventana | PENDIENTE |
| Adopción DENTAR/OFTAR | profesionales/organizaciones activas sobre `dentar-*`/`oftar-*` | PENDIENTE |

### 12.4 Gobernanza
`os_governance_review/decision/request` solo para gobernanza/revisión. Nunca adopción Browse.

## 13. Reglas de deduplicación (propuesta inicial; sustituida por la sección P1 final)

| Caso | Regla |
|---|---|
| Retry/doble submit | Idempotencia por `request_id+event_name` |
| Paginación/fragment results | Contar ejecución real; si solo cambia página, marcar `trigger=pagination` y aplicar regla separada |
| Fragment detail / refresh | Dedupe `session_key+item_key+item_opened` ventana 30 min |
| Cache hit | Registrar con `cache_hit=true` (es consulta real) |
| JS retry | JS no emite; backend idempotente |
| Comparación | Un evento por conjunto normalizado ordenado |

## 14. Auditoría de equivalencias

### 14.1 Comportamiento actual verificado
- `CatalogRepository` filtra `review_status='approved'` en mapeos (`os_concept_mapping`) y relaciones (`os_catalog_relation`) (`3039,3091,3182,3235`).
- `detailSections()` usa proyección clasificada `itemRelationsByClass()`; fallback legacy solo si no existe proyección (`2407-2515,3144-3315`).
- `relationCounts()` cuenta solo `os_concept_mapping` por item (no `os_catalog_relation`, no vigencia) (`515-555`).
- UI soporta tipos `equivalent/narrower/broader/related/...` (`portal/Views/partials/browse/context.php:200-270`, `detail/relations.php`).
- `os_prestacion_codigo` y `os_oftar_nomenclador_match` no aparecen en PHP de `portal/` (búsqueda sin resultados); sí en SQL (`sql/03_oftar/nomencladores_oftar_mapping.sql`, `sql/06_nomencladores/04_sync_catalog_y_prestaciones.sql`, `sql/08_arquitectura/uvr_elegibilidad_catalogos.sql`).
- UVR usa vistas públicas publicadas y matching por códigos alternos; excluye dx (`UvrPublicRepository.php`).

### 14.2 Cumplimiento de reglas conceptuales

| Regla | Estado |
|---|---|
| No publicar draft/reviewed/proposed/rejected | Cumple en Browse por `approved` |
| `corresponding/equivalent` aprobadas utilizables | Parcial: falta vigencia y validación de destino activo/publicado |
| `narrower/broader/related` no exactas | Cumple en etiquetado UI; semántica operativa depende consumidor |
| `deprecated` histórico no activo | No visible en proyección approved |
| Vigencia `valid_from/valid_to` | No aplicada en consultas públicas mapping/relation |
| Destino activo/publicado | No aplicado explícitamente |
| Distinción `review_status`/`review_state`/`status` | Requiere mapeo explícito; no intercambiables |

### 14.3 Riesgos
- Agrupación incorrecta: no hay agrupación canónica en search (fragmentación, no fusión falsa).
- Propagación UVR incorrecta: riesgo bajo hoy (vistas UVR publicadas); mayor si se reutilizan equivalencias sin vigencia/activo en futuro.
- Confusión semántica de estados entre mecanismos.

### 14.4 Propuesta de corrección futura (no implementar)
1. Vista/consulta canónica “correspondencia publicable”: `approved` + vigencia válida + origen/destino activos/publicados.
2. Exponer solo publicables; etiquetar exacta vs parcial.
3. Unificar `relationCounts()` con misma regla.
4. No usar `os_oftar_nomenclador_match.proposed` en público.
5. Pruebas SQL/funcionales: sin vigencia, destino inactivo, deprecated, inversa, multiactivo.

## 15. Brechas y riesgos

| ID | Brecha/Riesgo | Impacto | Prioridad |
|---|---|---|---|
| B-01 | Sin eventos persistidos Browse | Sin métricas de uso | P0 |
| B-02 | Captura accidental de `q` | Exposición datos clínicos | P0 |
| B-03 | Sin identidad profesional verificada en Browse | Adopción profesional no demostrable | P0/P2 |
| B-04 | Doble conteo por fragments/paginación/refresh | Métricas infladas | P1 |
| B-05 | Equivalencias sin vigencia/activo en SQL público | Riesgo semántico | P1/P2 |
| B-06 | Confundir API clients con adopción | Métrica falsa | P0 |
| B-07 | Telemetría bloqueante | Degrada Browse | P0 |
| B-08 | Retención no aprobada | Riesgo compliance | P0 |

## 16. Plan de pruebas (base; casos P1 definitivos en la sección final)

| Caso | Esperado | Criterio aceptación |
|---|---|---|
| Búsqueda exitosa | `search_executed` ok, count>0, sin `q` | Evento único por ejecución |
| Búsqueda sin resultados | `no_results` | Sin texto buscado |
| Búsqueda error DB | `error_query`; respuesta controlada | Telemetría no bloquea |
| Ficha existente | `item_opened` ok con item_key | No duplicado en refresh corto |
| Ficha inexistente | 404 + opcional `item_not_found` | Sin PII |
| UVR visible/ausente | `has_uvr` true/false | Conteo correcto |
| Sesión anónima/recurrente | `session_key` estable en ventana | No ID crudo; no identifica persona |
| Usuario autenticado/org | claves seudónimas separadas | Sin email/PII |
| Fallo escritura telemetría | Browse responde OK | Fail-open |
| Reintento/request duplicado | idempotencia por `request_id` | Sin duplicado |
| JS deshabilitado | eventos backend igual | Fuente verdad backend |
| Navegación directa ficha | registra `item_opened` | Sin búsqueda previa |
| Concurrencia | consistente | Sin pérdida/bloqueo |
| Inyección en `q` | `q` no almacenado | Solo metadatos allowlisted |

## 17. Priorización P0/P1/P2/P3 (histórica; P1 definitivo en la sección final)

- **P0 (bloqueantes):** prohibición técnica de `q`/texto libre + allowlist; modelo de identidad separado; retención/acceso aprobados; fail-open; diccionario canal/catálogos; regla anti-mezcla API/web/gobernanza.
- **P1 (mínimo):** `search_executed` + `item_opened` backend; `request_id` + dedupe; `session_key` anónima seudónima o modo sin cookie; agregación diaria mínima.
- **P2 (adopción):** identidad autenticada/org seudónima; eventos UVR/equivalencias/valores por interacción explícita; recurrencia/activos.
- **P3 (avanzado):** comparación, embudos, paneles, cohortes, segmentación organizacional.

## 18. Plan de implementación posterior

1. Aprobar esta especificación y decisiones P0.
2. Diseñar/revisar almacenamiento separado (tabla/índices) y roles.
3. Implementar recorder+repositorio con allowlist/scrubber/fail-open.
4. Instrumentar P1 en `BrowseService` (search/detail) con pruebas.
5. Habilitar agregados/consultas P1.
6. Revisión de privacidad antes de producción.

## 19. Decisiones que requieren aprobación (lista inicial; lista definitiva en la sección final)

1. Cookie anónima separada (`origen_browse_sid`) vs modo sin cookie (sin recurrencia).
2. Retención: 180 días detalle, 24-36 meses agregados (propuesta).
3. Ubicación de almacenamiento y rol DB de mínimo privilegio.
4. Definición formal verificable de “profesional” y “organización activa”.
5. Permitir pseudonimización de usuario autenticado en Browse (solo con base legal/política).
6. Registrar `cache_hit=true` (recomendado: sí).
7. Incluir `error_query`/rate-limited como estados (recomendado: sí, separado).

## 20. Conclusiones (a la fecha de la primera especificación; véase cierre P1 al final)

- La auditoría anterior es mayormente correcta y se confirma en código actual; diferencia relevante: HEAD posterior (`6d43ea0`) por incorporación del doc auditado (`68c2716`).
- Browse puede instrumentarse en backend sin cambiar arquitectura ni exponer DB al cliente.
- La telemetría viable inmediata es uso web anónimo agregado; no prueba adopción profesional individual.
- La adopción profesional real requiere identidad verificada y reglas aprobadas.
- Riesgo principal: privacidad (`q`/texto libre) y mezcla indebida de canales/identidades.

## Anexo A. Evidencia de código

- Router: `portal/Router.php:224-245`
- Controller: `portal/Controllers/BrowseController.php:19-189,193-373`
- Service: `portal/Services/BrowseService.php:15-112,115-197,252-393`
- Catálogo: `portal/Repositories/CatalogRepository.php:515-555,577-760,2407-2515,2995-3315,3385-3435`
- UVR: `portal/Repositories/UvrPublicRepository.php:22-184`
- DB/Config: `portal/Repositories/PortalDatabase.php:18-70`, `portal/Config.php:34-42`
- Sesión/Rate limit: `portal/Services/Session.php:12-49`, `portal/Services/RateLimiter.php:11-40`
- JS: `web/assets/js/browse-explorer.js:150-190,874-963,1396-1572`
- Legacy search API: `web/search.php:15-16,63-121`
- Audit admin: `portal/Repositories/AuditRepository.php:17-65`, `portal/Admin/AuditLogger.php:17-75`
- SQL: `sql/10_portal_clientes/V5.001__os_customer_identity.up.sql:162+`, `sql/09_admin/crear_tabla_api_trial_clients.sql:11+`, `sql/08_arquitectura/fase4_gobernanza.sql`, `sql/08_arquitectura/uvr_publicacion_legacy_browse.sql`, `sql/08_arquitectura/uvr_elegibilidad_catalogos.sql`

## Anexo B. Separación de canales

```mermaid
flowchart TB
    subgraph Web[Canal Web Browse]
      U[Usuario navegador] --> B[/Browse/]
      B --> P[Portal PHP]
      P --> DB[(PostgreSQL)]
      P -.futuro.-> T[(Telemetría Browse)]
    end
    subgraph API[Canal API externa]
      C[Cliente API] --> A[/v1 o /fhir/]
      A --> APIB[Backend API]
      APIB --> DB
      APIB -.futuro.-> AL[(Logs consumo API)]
    end
    subgraph Gov[Gobernanza]
      G1[Revisores/admin] --> ADM[Admin/operaciones]
      ADM --> GDB[(os_governance_* / os_admin.audit_log)]
    end
    T x-- no mezclar --x AL
    T x-- no mezclar --x GDB
```

## Especificación P1 cerrada técnicamente — pendiente de aprobación operativa

Esta sección cierra técnicamente Fase A y prevalece sobre las alternativas evaluadas en secciones anteriores. P1 significa **instrumentación mínima de uso agregado de Browse**, no adopción profesional individual y no analítica de visitantes.

**Distinción entre cierre técnico y aprobación operativa:** el contenido técnico está cerrado y listo para revisión, pero **no está autorizada su implementación**. La sección 14 mantiene decisiones pendientes (retención, almacenamiento, credencial/rol, esquema, códigos, categorías que cuentan como prestación, roles de acceso y procedimientos de eliminación). No se debe iniciar la implementación hasta que esas decisiones sean aprobadas formalmente. Los informes y reportes deben conservar la misma distinción: P1 permite saber qué catálogos, tipos de elemento y funciones de Browse se consultan; **no permite afirmar cuántos profesionales adoptaron Origen Salud**.

### 1. Decisiones técnicas cerradas

- Browse continúa siendo público; no se exige registro, autenticación, matrícula, especialidad ni organización.
- No se implementan cookies de telemetría en P1. Quedan excluidos `origen_browse_sid` y cualquier identificador persistente de visitante.
- No se implementa fingerprinting, seguimiento entre sitios, identificación probabilística, IP persistente ni User-Agent como identificador.
- No se almacena `q`, texto libre, datos clínicos, información diagnóstica, datos personales innecesarios, tokens, contraseñas, claves API ni cookies de autenticación.
- Se registran cuatro eventos backend únicamente: `browse.search_executed`, `browse.search_rejected`, `browse.search_failed` y `browse.item_opened`.
- La fuente de verdad es el backend. JavaScript no registra eventos de negocio.
- La arquitectura conceptual es `BrowseController -> BrowseService -> BrowseTelemetryRecorder -> Repositorio de telemetría`; si en implementación existe un componente equivalente, se usa ese componente sin imponer nombres nuevos.
- El repositorio reutiliza el **patrón** de conexión existente del portal (PDO + `statement_timeout` por configuración), pero con una **credencial dedicada** y privilegio mínimo de escritura solo sobre el almacén de telemetría. No usa la credencial de solo lectura `PortalDatabase`/`origen_med` ni amplía sus privilegios; no usa la API pública.
- La telemetría es fail-open: si falla, Browse sigue funcionando con normalidad.
- P1 mide eventos/operaciones agregadas; no mide usuarios únicos, visitantes recurrentes ni profesionales identificados.

### 2. Eventos definitivos

| Evento | Finalidad | Momento exacto de generación | Categoría |
|---|---|---|---|
| `browse.search_executed` | Medir búsquedas efectivamente procesadas por backend, con o sin resultados | Después de superar normalización y validaciones previas, y después de obtener el resultado del repositorio o de la caché interna, inmediatamente antes de devolver la respuesta de `BrowseService::search()` | Operación ejecutada |
| `browse.search_rejected` | Medir solicitudes rechazadas antes de ejecutar búsqueda | En el punto exacto donde `BrowseService::search()` decide no continuar por validación, configuración o límite, antes de consultar repositorio/caché | Solicitud rechazada |
| `browse.search_failed` | Medir búsquedas intentadas que no pudieron completarse por error técnico | Cuando se ha intentado ejecutar la búsqueda y ocurre una excepción/error que impide completarla, antes de devolver el resultado controlado | Operación fallida |
| `browse.item_opened` | Medir apertura efectiva de una ficha de **elemento de catálogo** (prestación, procedimiento, diagnóstico, medicamento, anatomía u otro concepto) | Después de que `BrowseService::detail()` resuelve un item existente y completa sus secciones/UVR pública, antes de devolver la respuesta | Operación ejecutada |

Reglas semánticas:

- `search_executed` incluye `outcome=ok` con resultados y `outcome=no_results` sin resultados.
- `search_rejected` no se contabiliza nunca como búsqueda ejecutada.
- `search_failed` no se contabiliza nunca como búsqueda ejecutada ni como rechazo de validación.
- `item_opened` solo se genera si la ficha existe y se resolvió efectivamente. Las fichas inexistente/inválidas no generan evento P1.
- `item_opened` cuenta aperturas de **elementos de catálogo**, no necesariamente prestaciones. La categoría se toma del campo normalizado `kind` ya producido por `CatalogRepository` (por ejemplo `medical_procedure`, `dental_procedure`, `imaging_procedure`, `nomenclator_procedure`, `os_catalog_item`, `procedure`, `diagnosis`, `medication`, `loinc_observation`, `lab_test`, `vaccine`, `program`, `commercial_drug`, `fsn`/`synonym`/`other`). Solo se registra si está en la lista permitida; nunca se infiere del texto.
- Una búsqueda servida desde caché cuenta como `search_executed` con `cache_hit=true`: hubo una operación de consulta del usuario, aunque no se ejecutara SQL nuevo.
- El rate limit actual de `BrowseService` devuelve un código genérico `error_query`; en la futura instrumentación debe clasificarse en el punto de decisión como `search_rejected` con `reason_code=rate_limited`, no inferirse del texto genérico devuelto a la vista.

Códigos controlados iniciales propuestos:

- `reason_code` para rechazos: `invalid_domain`, `invalid_catalog`, `invalid_combination`, `not_configured`, `rate_limited`.
- `error_code` para fallos: `error_query` o código estable equivalente definido en implementación.
- `outcome`: `ok`, `no_results`, `rejected`, `failed`, `opened`.

No se registran mensajes de excepción, SQL, stack traces ni textos de error provenientes de PostgreSQL o PHP.

### 3. Campos permitidos

Campos comunes permitidos:

| Campo | Uso | Justificación |
|---|---|---|
| `event_id` | Identificador técnico del registro | Generado en backend; identifica el registro persistido, no es clave de deduplicación ni identifica visitantes |
| `event_name` | Tipo de evento | Diferencia ejecutado/rechazado/fallido/ficha |
| `event_version` | Versión del esquema | Evolución controlada sin romper métricas |
| `occurred_at_utc` | Fecha/hora UTC | Evolución temporal y agregados |
| `channel` | Valor fijo `web_browse` | Separa Browse de API, admin y gobernanza |
| `request_id` | Identificador efímero por solicitud HTTP | Deduplicación técnica de reintentos dentro de una misma operación |
| `operation_id` | Identificador efímero por operación backend | Distinción entre operaciones dentro de una misma solicitud |
| `locale` | Idioma solicitado | Contexto estructural de consulta |
| `outcome` | Resultado controlado | Cálculo de ejecutadas/vacías/rechazadas/fallidas/abiertas |

Campos permitidos para búsqueda:

| Campo | Uso | Justificación |
|---|---|---|
| `has_q` | Booleano que indica si existió término de búsqueda | Mide uso de búsqueda por texto sin registrar texto |
| `has_filters` | Booleano | Mide uso de filtros sin registrar valores |
| `filter_keys[]` | Nombres de filtros normalizados | Mide qué tipos de filtro se usan; nunca valores |
| `catalog_codes[]` | Códigos de catálogo permitidos | Distribución DENTAR/OFTAR/nomencladores |
| `domain_codes[]` | Códigos de dominio permitidos | Solo cuando corresponda y estén en whitelist |
| `result_count` | Entero con cantidad devuelta | Distingue resultados/vacío sin texto |
| `page` | Entero | Contexto de paginación; no contenido |
| `limit` | Entero dentro de límites permitidos | Contexto técnico |
| `cache_hit` | Booleano | Distingue operación servida desde caché |
| `reason_code` | Código controlado de rechazo | Solo en `search_rejected` |
| `error_code` | Código controlado de fallo | Solo en `search_failed` |

Campos permitidos para ficha:

| Campo | Uso | Justificación |
|---|---|---|
| `item_key` | Identificador técnico normalizado del elemento de catálogo (`result_key`/`id`) | Elementos consultados; se deriva de claves normalizadas ya existentes, no de texto libre |
| `item_kind` | Categoría normalizada del elemento (`kind` del repositorio), sujeta a lista permitida | Permite distinguir prestaciones de diagnósticos, anatomía y otros conceptos; evita contar toda ficha como prestación |
| `item_domain` | Dominio normalizado (`domain` del repositorio), sujeto a lista permitida | Contexto estructurado del elemento; no contiene texto libre |
| `catalog_code` | Catálogo resuelto | Distribución por catálogo |

**Regla única de identificadores e idempotencia:**

- `event_id`: UUIDv4 generado en backend al persistir; identificador técnico del registro (clave primaria). No interviene en la deduplicación.
- `operation_id`: UUIDv4 generado en backend al **iniciar cada operación lógica** en `BrowseService`. Se reutiliza solo dentro de esa operación para todos sus eventos y **nunca se reutiliza entre solicitudes**.
- `request_id`: UUIDv4 generado en backend al recibir la solicitud HTTP. Es correlación efímera; una solicitud puede contener varias operaciones. **No forma parte de la clave de unicidad.**
- Única restricción de unicidad: `UNIQUE (event_name, operation_id)`. La escritura usa `INSERT ... ON CONFLICT (event_name, operation_id) DO NOTHING`. No existen otras reglas de deduplicación.
- Ninguno de estos identificadores se deriva del cliente, de cookies, de IP ni del texto de búsqueda; no se usan para medir visitantes ni recurrencia.

### 4. Campos prohibidos

Prohibido en P1, sin excepción:

- `q`, `query`, `term`, texto libre de búsqueda y cualquier derivado del texto de búsqueda.
- `query_fingerprint`, hashes de parámetros de búsqueda, hashes de `q` o identificadores estables derivados de consultas.
- Nombres, documentos, emails, teléfonos, direcciones.
- Diagnósticos, datos clínicos de pacientes o datos clínicos introducidos en búsqueda.
- IP cruda o persistente; User-Agent crudo.
- Cookies, cookies de autenticación, tokens, contraseñas, claves API, secretos.
- URL completa o `request_uri` sin sanear (puede contener `q`).
- Mensajes de error crudos, excepciones, SQL, stack traces.
- Valores libres de filtros.
- `session_key`, identificador de sesión persistente, identificador de visitante, profesional, usuario u organización.
- Cualquier campo no incluido explícitamente en la lista permitida.

El recorder debe rechazar o descartar campos no autorizados antes de persistir. No debe recibir texto libre.

### 5. Arquitectura propuesta

```mermaid
flowchart LR
    C[BrowseController] --> S[BrowseService]
    S --> O1[search / detail operation]
    O1 --> E{Resultado backend}
    E -->|ejecutada| R[BrowseTelemetryRecorder]
    E -->|rechazada| R
    E -->|fallida| R
    R --> V[Validación allowlist + rechazo de texto libre]
    V --> TR[Repositorio de telemetría]
    TR --> DB[(Almacén separado)]
    R -. fallo .-> LOG[Log técnico sin PII]
    R -. fail-open .-> S
```

Compatibilidad con código real:

- `BrowseController` ya recibe y normaliza parámetros (`q/domain/catalog/filters/page/focus/tab/fragment`) y decide vista/fragmento.
- `BrowseService::search()` contiene los puntos reales de validación, rate limit, caché, ejecución y error; es el lugar correcto para `search_executed`, `search_rejected` y `search_failed`.
- `BrowseService::detail()` contiene el punto real donde el item existe y se resuelve; es el lugar correcto para `item_opened`.
- No existe actualmente un recorder ni repositorio de telemetría; se proponen como componentes nuevos en futura implementación.
- Evidencia de acceso actual: `PortalDatabase` usa `PORTAL_DB_USER` (por defecto `origen_med`) y está documentada como conexión de **solo lectura** (`portal/Repositories/PortalDatabase.php`, `portal/Config.php`). Las migraciones (`sql/08_arquitectura/uvr_publicacion_legacy_browse.sql`, `uvr_transversal_prestaciones.sql`, `uvr_elegibilidad_catalogos.sql`) revocan escritura a `origen_med` y le conceden solo `SELECT` sobre vistas públicas; `origen_admin` tiene privilegios propios en `os_admin` y no acceso a catálogos (`portal/Repositories/AdminDatabase.php`, `sql/09_admin/fase1_identidad.sql`). Por tanto **no puede asumirse** que las credenciales actuales permiten escribir telemetría.
- El repositorio de telemetría debe usar una configuración de conexión **dedicada** (por ejemplo `PORTAL_TELEMETRY_DB_DSN` / `PORTAL_TELEMETRY_DB_USER` / `PORTAL_TELEMETRY_DB_PASS`), replicando el patrón PDO + `statement_timeout`. El rol debe tener `INSERT` (y `USAGE`/`SELECT` sobre secuencia si aplica) **únicamente** sobre el almacén de telemetría; sin `SELECT` sobre catálogos, UVR, `os_admin`, `os_customer` ni gobernanza.
- La verificación efectiva de privilegios debe realizarse en un entorno de prueba con `has_table_privilege` / `has_sequence_privilege`; esta revisión es documental y **no verifica permisos reales en producción**. No se ampliarán los privilegios de `origen_med` ni de otros roles funcionales para telemetría.
- No se usa `ApiClient`, `/v1/*`, `/fhir/*` ni ningún servicio externo.
- No se acopla a tablas funcionales de catálogos, prestaciones, UVR ni a `os_admin.audit_log` / `os_customer.audit_log`.
- No se introducen Redis, colas ni servicios externos en P1 sin justificación técnica demostrable; la escritura directa best-effort es suficiente para el mínimo inicial.

Comportamiento del recorder:

- Recibe solo estructuras permitidas.
- Valida lista blanca de eventos y campos.
- Rechaza texto libre y campos sensibles.
- Dedupe técnico por la restricción única `UNIQUE (event_name, operation_id)`; `request_id` solo correlaciona la solicitud.
- Persiste de forma append-only.
- Nunca lanza excepciones hacia `BrowseService`.
- Registra fallos internos solo como log técnico mínimo sin PII.
- Mantiene separación de responsabilidades: `BrowseService` decide qué ocurrió; recorder valida y persiste; repositorio solo escribe.

### 6. Deduplicación

P1 no usa ventanas fijas de 30 minutos, cookies ni fingerprinting para deduplicar.

| Situación | Tratamiento P1 |
|---|---|
| Solicitud HTTP | Cada solicitud tiene `request_id` efímero generado en backend. No identifica persona ni visita recurrente y no es clave de dedupe. |
| Operación backend | Cada operación lógica se inicia en `BrowseService` con un `operation_id` UUIDv4 propio, generado en backend. Un `request_id` puede contener varias operaciones. |
| Reintento técnico interno | Si el mismo `event_name + operation_id` se emite más de una vez, `UNIQUE (event_name, operation_id)` garantiza un solo registro. |
| Recarga de página | Nueva solicitud HTTP y nueva operación: nuevos `request_id` y `operation_id`. Cuenta como nueva operación; no se suprime por ventana temporal. |
| Navegación directa a ficha | Cuenta como `item_opened` si la ficha se resolvió, con `item_kind` permitido. |
| Fragmento `results`/`detail` | Cuenta solo si el backend ejecutó la operación correspondiente, con su propio `operation_id`. No se inventa una interacción humana adicional. |
| Fallo y reintento del recorder | La idempotencia se aplica solo con `UNIQUE (event_name, operation_id)` (`ON CONFLICT DO NOTHING`). `event_id` se genera tras la inserción exitosa. |
| Refresh automático/reintento JS | No se dedupe por identidad de visitante; solo por la operación técnica ya registrada. Si es una solicitud nueva, cuenta como nueva operación. |

Qué se cuenta:

- Una operación backend confirmada por evento, deduplicada técnicamente.

Qué no se cuenta:

- Solicitudes rechazadas dentro de `search_executed`.
- Errores técnicos dentro de `search_executed`.
- Reintentos internos duplicados de la misma operación.
- Usuarios, visitantes, profesionales ni organizaciones.

Limitación: P1 mide operaciones, no personas ni interacciones humanas únicas. Una recarga legítima cuenta como operación nueva; una sola persona puede generar muchas operaciones y muchas personas pueden compartir navegador. Esto debe declararse en todo reporte.

### 7. Privacidad

- Minimización por lista permitida; cualquier dato no autorizado se descarta antes de persistir.
- No se registra `q`, texto clínico, diagnósticos, datos personales ni valores libres de filtros.
- No se registran IP, User-Agent, cookies, tokens ni secretos.
- No se usan cookies de telemetría, fingerprinting, hashes de búsqueda ni identificadores persistentes de visitante.
- `request_id`/`operation_id` son efímeros y no sirven para seguimiento entre solicitudes.
- No se crean perfiles profesionales ni se vincula Browse con identidad civil, matrícula, especialidad u organización en P1.
- El almacén de telemetría debe ser lógicamente separado de catálogos, UVR, auditoría de seguridad y gobernanza.
- El acceso a eventos detallados debe estar restringido a roles operativos autorizados; el reporting usa agregados sin datos individuales.
- La telemetría no debe incluir consentimiento ni preferencias personales en P1 porque no identifica personas.

### 8. Retención propuesta

Hipótesis iniciales, pendientes de aprobación formal:

| Clase | Retención propuesta | Finalidad |
|---|---:|---|
| Eventos detallados de Browse | Hasta 180 días | Depuración, verificación de métricas y Tendencias de corto plazo |
| Métricas agregadas | Hasta 24 meses | Evolución temporal y reportes agregados |
| Logs técnicos de fallo de telemetría | 30-90 días | Diagnóstico operativo sin PII |

Reglas:

- La política de eventos operativos de Browse no se aplica automáticamente a logs de seguridad ni registros administrativos.
- `os_admin.audit_log` y `os_customer.audit_log` conservan sus propias políticas y finalidades; no se reutilizan como telemetría de producto.
- La gobernanza (`os_governance_*`) conserva su finalidad de revisión/aprobación.
- Al vencer retención: eliminar eventos detallados o anonimizarlos de forma irreversible; conservar solo agregados ya calculados si fueron aprobados.
- Los agregados no deben permitir reconstruir eventos individuales ni patrones de búsqueda derivados de texto.
- Debe auditarse el acceso a eventos detallados: quién consulta, cuándo y para qué finalidad operativa.

### 9. Métricas disponibles en P1

| Métrica | Fórmula sobre eventos P1 | Límite de interpretación |
|---|---|---|
| Búsquedas ejecutadas | `count(browse.search_executed)` dedup por operación | Incluye con y sin resultados; no cuenta rechazos ni fallos |
| Búsquedas con resultados | `count(search_executed where outcome='ok' and result_count>0)` | No implica usuario ni profesional |
| Búsquedas sin resultados | `count(search_executed where outcome='no_results')` | No revela qué se buscó |
| Solicitudes rechazadas | `count(browse.search_rejected)` por `reason_code` | No son consultas efectivas |
| Búsquedas fallidas | `count(browse.search_failed)` por `error_code` | No son consultas efectivas ni rechazos de validación |
| Aperturas de ficha | `count(browse.item_opened)` dedup por `UNIQUE(event_name, operation_id)` | Operaciones de ficha de elementos de catálogo, no personas |
| Elementos de catálogo consultados | `count(distinct item_key)` en `item_opened`, sobre `item_kind` permitido | Incluye prestaciones y otros conceptos; no profesional |
| Prestaciones consultadas | `count(distinct item_key)` en `item_opened` **solo si** `item_kind` está en la lista permitida de prestaciones | No contar diagnósticos, anatomía, medicamentos ni otros conceptos como prestaciones |
| Distribución por tipo de elemento | `count(item_opened) group by item_kind` (y `item_domain`) | Solo categorías normalizadas y permitidas |
| Catálogos consultados | `count(distinct catalog_codes)` y distribución por código | Solo códigos permitidos |
| Evolución temporal | Agrupar eventos por fecha/hora, canal y tipo | Series de operaciones |
| Distribución por catálogo | `count(eventos) group by catalog_code` | No mezclar con API ni gobernanza |

La lista permitida de prestaciones debe aprobarse explícitamente. Como punto de partida, solo `medical_procedure`, `dental_procedure`, `imaging_procedure` y `nomenclator_procedure`; `procedure` (CIE-10) y `os_catalog_item` requieren confirmación porque su categoría depende del catálogo. Cualquier otro `kind` se reporta como "otro elemento de catálogo", nunca como prestación.

Distinciones obligatorias:

- **Evento:** registro persistido de una operación backend.
- **Operación:** acción ejecutada/rechazada/fallida dentro de `BrowseService`.
- **Solicitud HTTP:** transporte que puede contener una o más operaciones.
- **Métrica agregada:** resultado calculado a partir de eventos, sin identificar personas.

No se definen usuarios únicos, visitantes recurrentes ni profesionales recurrentes en P1. Estas métricas permiten saber **qué catálogos, prestaciones y funciones de Browse se consultan**; no permiten afirmar cuántos profesionales adoptaron Origen Salud. Esa distinción debe mantenerse en todos los informes de métricas.

### 10. Limitaciones

- No se puede medir personas únicas ni recurrencia de visitantes.
- No se puede afirmar adopción profesional individual.
- No se puede distinguir profesional de usuario genérico.
- No se puede medir organizaciones activas.
- No se puede saber si dos operaciones provinieron de la misma persona.
- No se puede identificar el origen humano real de una recarga o de una navegación automatizada sin señales explícitas adicionales.
- No se debe comparar directamente volumen de eventos Browse con consumo API ni con participación en gobernanza.
- Las métricas por catálogo muestran uso agregado de Browse, no adopción clínica validada.
- Una ficha abierta no siempre es una prestación: sin `item_kind` permitido solo puede reportarse como "elemento de catálogo consultado".
- Los informes deben distinguir expresamente "uso de Browse" de "adopción profesional"; P1 no mide profesionales adoptados.

### 11. Pruebas futuras

| Caso | Resultado esperado |
|---|---|
| Búsqueda exitosa con resultados | Un `browse.search_executed`, `outcome=ok`, `result_count>0`; sin `q` |
| Búsqueda exitosa sin resultados | Un `browse.search_executed`, `outcome=no_results`; sin texto buscado |
| Solicitud rechazada por parámetro inválido | `browse.search_rejected` con `reason_code` controlado; no `search_executed` |
| Rate limit | `browse.search_rejected` con `reason_code=rate_limited`; no `search_executed` |
| Error interno de repositorio | `browse.search_failed` con `error_code` controlado; no mensaje crudo |
| Apertura de ficha existente | Un `browse.item_opened` con `item_key` e `item_kind` normalizados y permitidos |
| Apertura de ficha no prestación | Se registra como elemento de catálogo; no se contabiliza en "prestaciones consultadas" |
| Recarga de ficha | Nueva solicitud con nuevos `request_id` y `operation_id`; cuenta como nueva apertura, sin dedupe por ventana |
| Reintento técnico interno | Solo un evento persistido para el mismo `event_name + operation_id` |
| Generación de identificadores | `event_id`, `request_id` y `operation_id` generados en backend; `operation_id` distinto entre solicitudes; ninguno derivado del cliente |
| Fallo del repositorio de telemetría | Browse responde normalmente; no se propagan excepciones; se registra log técnico sin PII |
| Privilegios de base de datos | El rol dedicado solo escribe en telemetría; `origen_med` no obtiene privilegios nuevos; verificado en entorno de prueba |
| Ausencia de JavaScript | Eventos backend se generan igual, porque JS no es fuente de verdad |
| Ausencia de cookies de telemetría | El sistema funciona y no crea ni lee cookies nuevas |
| Intento de registrar `q` | El campo es rechazado/descartado; no aparece en almacén ni logs |
| Intento de registrar información clínica | No se persiste; allowlist bloquea campos libres |
| Intento de registrar IP o User-Agent | No se persisten; no se usan como identificadores |
| Evento duplicado | Idempotencia técnica evita duplicado de la misma operación |
| Consultas concurrentes | Eventos consistentes; sin bloqueo de Browse ni pérdida por falla de telemetría |

### 12. Dependencias

- Aprobación formal de la taxonomía P1, del documento y de las decisiones de la sección 14 antes de iniciar implementación.
- Aprobación de retención de 180 días para eventos detallados y 24 meses para agregados.
- Definición del almacén independiente, esquema de evento, credencial/rol dedicado y privilegios mínimos de escritura/lectura; verificación de permisos en entorno de prueba sin ampliar `origen_med`.
- Registro de `reason_code` y `error_code` estables.
- Confirmación de `item_key` canónico y de `item_kind` permitido, usando normalización ya existente en `BrowseService`/`CatalogRepository`.
- Aprobación de la lista de `item_kind` que se contabilizan como prestaciones.
- Definición de `event_id`/`request_id`/`operation_id` generados en backend y de la restricción única `UNIQUE (event_name, operation_id)`, sin uso como identificadores de visitante.
- Revisión de privacidad/legal antes de implementar.
- Entorno de prueba que no modifique producción.

### 13. Criterios de aceptación

- Browse funciona aunque la telemetría falle completamente.
- Ningún evento contiene `q`, texto libre clínico, IP, User-Agent, cookies, tokens ni datos personales.
- No se crean cookies de telemetría ni identificadores persistentes de visitante.
- `search_rejected` y `search_failed` nunca se contabilizan como búsquedas ejecutadas.
- `item_opened` se genera solo para fichas efectivamente resueltas y registra `item_kind` permitido; una ficha no prestación no se contabiliza como prestación consultada.
- La unicidad se implementa exclusivamente con `UNIQUE (event_name, operation_id)`: `event_id` es solo identificador técnico y `operation_id` se genera en backend y no se reutiliza entre solicitudes.
- Los duplicados técnicos de una misma operación no se persisten más de una vez.
- El rol de telemetría tiene solo el acceso mínimo al almacén de telemetría; no se amplían los privilegios de `origen_med`, `origen_admin` ni roles funcionales.
- Las recargas y nuevas solicitudes cuentan como nuevas operaciones; no se usan ventanas fijas para ocultarlas.
- Las métricas se pueden reproducir desde eventos permitidos y agregados.
- Los reportes indican explícitamente que miden operaciones agregadas, no personas ni profesionales, y distinguen "uso de Browse" de "adopción profesional".
- No se inicia implementación sin la aprobación formal de la sección 14.
- No se modifica API pública, catálogos, UVR, autenticación ni auditoría de seguridad.

### 14. Decisiones que todavía requieren aprobación

1. Retención final: 180 días eventos detallados y 24 meses agregados.
2. Nombre/ubicación del almacén de telemetría, credencial/rol dedicado y privilegios mínimos (`INSERT` sobre telemetría; sin acceso a catálogos/UVR/admin); verificación de permisos reales en entorno de prueba y confirmación de que `origen_med` no recibe privilegios nuevos.
3. Esquema exacto del evento y versión inicial (`event_version`).
4. Registro definitivo de `reason_code`/`error_code`.
5. Confirmación de que P1 no incluye agregados diarios hasta ver volumen real; si se incluyen, deben derivarse solo de campos permitidos.
6. Política de eliminación/anonimización y evidencia de auditoría de acceso.
7. Autorización de roles que podrán consultar eventos detallados.
8. Confirmación de que las operaciones por fragmento cuentan como operaciones backend, con la limitación ya documentada.
9. Lista definitiva de `item_kind` que se contabilizan como prestaciones (si `procedure` y `os_catalog_item` se incluyen o se reportan como otros elementos).

### 15. Implementación P1 ejecutada (agregado posterior)

La instrucción de implementación recibida después del cierre documental autorizó el código P1. La sección 14 **no** queda totalmente resuelta: se implementaron las decisiones funcionales definidas por la instrucción, mientras que la retención, la instalación productiva y las decisiones aún no aprobadas siguen pendientes. Informe operativo detallado: `docs/audit/implementacion-p1-telemetria-browse.md`.

- **Arquitectura real implementada:** `BrowseController` (sin cambios) → `BrowseService` → `BrowseTelemetryRecorderInterface` → `BrowseTelemetryRecorder` → `BrowseTelemetryRepository` → PostgreSQL. Se agregó `BrowseCatalogGateway` como frontera de pruebas; en producción delega literalmente en `CatalogRepository`.
- **Eventos instrumentados:** los cuatro definitivos en `BrowseService::search()` y `BrowseService::detail()`. `results_viewed`, UVR, equivalencias, aranceles y comparación siguen fuera de P1.
- **Campos persistidos:** `event_id`, `event_name`, `event_version`, `occurred_at_utc`, `channel`, `request_id`, `operation_id`, `locale`, `outcome`, `has_q`, `has_filters`, `filter_keys`, `catalog_codes`, `domain_codes`, `result_count`, `result_status`, `page`, `page_limit`, `cache_hit`, `reason_code`, `error_code`, `item_key`, `item_kind`, `item_domain`, `catalog_code`. `page_limit` es la columna física del campo documentado `limit`.
- **Almacenamiento:** esquema separado `os_browse_telemetry`, tabla `browse_event`, migración `sql/11_browse_telemetry/V14.001__browse_telemetry.up.sql` y verificación solo lectura `V14.001__browse_telemetry.verify.sql`. Sin `DROP`, `TRUNCATE`, purga ni retención ejecutada.
- **Conexión:** `PORTAL_TELEMETRY_DB_*`, credencial dedicada, patrón PDO + `statement_timeout`; `origen_med` y `PortalDatabase` no se amplían.
- **Fail-open:** configuración ausente deshabilita la telemetría; errores de conexión, inserción o normalización se degradan sin excepciones hacia Browse y sin reintentos.
- **Pruebas ejecutadas:** `php tests/browse_telemetry.php` (22 comprobaciones) y `php tests/run.php` (4702 comprobaciones). Incluyen los cuatro eventos, privacidad, idempotencia, fail-open, integración y no alteración de resultados.
- **No implementado:** dashboard, exportaciones, endpoints nuevos, identidad profesional, organizaciones, métricas de adopción, cookies, fingerprinting ni identificadores persistentes.
- **Pendiente:** aprobación de retención, roles de lectura, lista final de `item_kind` como prestación, `procedure`/`os_catalog_item`, agregados diarios y ejecución autorizada de la migración en un entorno de pruebas.
