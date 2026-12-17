# Especificación técnica: telemetría Browse Fase A

## 1. Resumen ejecutivo

- **Objetivo:** definir una especificación técnica (no implementación) para medir utilización profesional del módulo Browse (`/{locale}/browse`) con telemetría mínima, verificable, privacy-first y compatible con la arquitectura actual.
- **Base confirmada en código (HEAD):** Browse es público. Resuelve en backend PHP (`BrowseController` -> `BrowseService` -> `CatalogRepository` / `UvrPublicRepository`) contra PostgreSQL local vía `PortalDatabase` (PDO, `PORTAL_DB_*`, `statement_timeout`). No usa API pública; `/search` legacy sí usa `ApiClient`/`/v1/search` y está separado.
- **Brecha principal:** no existe telemetría persistente de Browse (búsqueda/ficha/UVR/equivalencias/valores). Solo hay mecanismos técnicos no analíticos: cache en memoria 60s y rate limit por sesión en acción `browse` cuando hay `q`.
- **Recomendación P0/P1:** instrumentar en backend (servicio/recorder/repositorio dedicado) eventos mínimos `browse.search_executed` y `browse.item_opened`, con dedupe, sin `q`, sin IP/UA crudos y sin bloquear respuestas. JS no es fuente de verdad.
- **Privacidad:** prohibido persistir `q` o texto clínico libre. Registrar solo metadatos estructurados (catálogo, acción, resultado, IDs técnicos, canal, timestamps, identificadores seudonimizados solo si se aprueba).
- **Equivalencias:** el código público filtra `review_status='approved'` en mapeos/relaciones; no se observan validaciones de vigencia (`valid_from/valid_to`) ni de “destino activo/publicado” en consultas públicas. `os_prestacion_codigo` y `os_oftar_nomenclador_match` no son usados por Browse PHP.
- **No se modificó código, SQL, configuración ni base de datos.** Solo se crea este documento.

## 2. Estado del repositorio y commit

| Campo | Valor |
|---|---|
| Fecha de análisis | 2026-12-17 (hora local observada en sesión: 10:19:45 -03:00) |
| Rama | `main` |
| Tracking | `origin/main` (`## main...origin/main`) |
| Commit analizado (HEAD) | `6d43ea06a48b0c16591b6a2bf210030761129bab` |
| Mensaje HEAD | `docs: add technical audit documentation for Browse module and adoption telemetry` |
| Working tree | Limpio al inicio y al cierre de esta tarea |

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
- **Commit:** la auditoría anterior declara `68c2716...`; el HEAD actual `6d43ea0...` agrega ese documento. El código Browse inspeccionado coincide con la auditoría.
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

## 5. Taxonomía de eventos propuesta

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

## 6. Modelo de sesiones anónimas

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

## 8. Política de privacidad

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

## 9. Política de retención

| Dataset | Retención propuesta | Justificación | Estado |
|---|---|---|---|
| Eventos detallados Browse | 180 días | Operación/depuración métricas | Pendiente aprobación |
| Agregados diarios/mensuales | 24-36 meses | Tendencias/reportes | Pendiente aprobación |
| Identificadores sesión anónima | 30 días desde última actividad | Recurrencia aproximada | Pendiente aprobación |
| Logs técnicos de telemetría | 30-90 días | Diagnóstico | Pendiente aprobación |
| `os_admin.audit_log` | Política propia de seguridad | Distinto alcance | Fuera de alcance |

No implementar retención en esta fase.

## 10. Modelo conceptual de almacenamiento

No DDL. Propuesta conceptual (separada de catálogos y de audit logs):

- `telemetry_browse_event` (append-only): `id`, `occurred_at_utc`, `event_name`, `event_version`, `channel`, `request_id`, `session_key` nullable, `actor_type` nullable P2+, `actor_key` nullable P2+, `organization_key` nullable P2+, `locale`, `route_kind`, `result_status`, `item_key` nullable, `catalog_code` nullable, `domain_code` nullable, `query_fingerprint` nullable, `metadata_json` allowlisted.
- `telemetry_browse_daily_agg`: fecha, canal, evento, catálogo, result_status, conteos, sesiones únicas aproximadas.

Reglas: sin FK bloqueante a catálogos clínicos; sin payload libre; schema validado para `metadata_json`; índices conceptuales por fecha/evento/catálogo/item/sesión; partición mensual futura si volumen lo exige.

## 11. Arquitectura de registro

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

## 12. Métricas y fórmulas de cálculo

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

## 13. Reglas de deduplicación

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

## 16. Plan de pruebas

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

## 17. Priorización P0/P1/P2/P3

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

## 19. Decisiones que requieren aprobación

1. Cookie anónima separada (`origen_browse_sid`) vs modo sin cookie (sin recurrencia).
2. Retención: 180 días detalle, 24-36 meses agregados (propuesta).
3. Ubicación de almacenamiento y rol DB de mínimo privilegio.
4. Definición formal verificable de “profesional” y “organización activa”.
5. Permitir pseudonimización de usuario autenticado en Browse (solo con base legal/política).
6. Registrar `cache_hit=true` (recomendado: sí).
7. Incluir `error_query`/rate-limited como estados (recomendado: sí, separado).

## 20. Conclusiones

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
